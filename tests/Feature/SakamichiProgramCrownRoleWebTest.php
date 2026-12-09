<?php

declare(strict_types=1);
namespace Tests\Feature;

use App\Http\Controllers\Media\ProgramCrownRoleController;
use App\Models\{Program,ProgramCrown,MemberProgramRole,Member,Group,EvidenceItem,Episode,Appearance,MemberMembership,ReviewAction};
use App\Services\Media\ProgramCrownRoleService;
use App\Support\MembershipPeriod;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SakamichiProgramCrownRoleWebTest extends TestCase
{
    protected function setUp(): void { parent::setUp(); config(['session.driver'=>'array','cache.default'=>'array']); $this->withoutVite(); }
    private function runDb(callable $f): void
    {
        self::assertTrue(app()->environment('testing')); self::assertSame('mysql',config('database.default'));
        self::assertSame('sakamichi_tv_2027_test',DB::selectOne('SELECT DATABASE() AS db')->db);
        self::assertSame('UTC',config('app.timezone')); self::assertSame('UTC',date_default_timezone_get()); self::assertSame('+00:00',DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        self::assertSame(1,(int)DB::selectOne('SELECT @@session.foreign_key_checks AS enabled')->enabled); self::assertSame(0,DB::transactionLevel());
        DB::beginTransaction(); try { $this->seed(\Database\Seeders\SakamichiMasterSeeder::class); $f(); } finally { DB::rollBack(); } self::assertSame(0,DB::transactionLevel());
    }
    private function program(): Program { return Program::create(['canonical_name'=>'冠Web'.bin2hex(random_bytes(8)),'default_genre'=>'variety'])->fresh(); }
    private function member(): Member { return Member::create(['canonical_name'=>'役割人物'.bin2hex(random_bytes(8))])->fresh(); }
    private function group(): Group { return Group::where('code','aoba')->firstOrFail(); }
    private function service(): ProgramCrownRoleService { return app(ProgramCrownRoleService::class); }
    private function ev(string $kind): EvidenceItem { return EvidenceItem::create(['url'=>'https://example.invalid/'.bin2hex(random_bytes(8)),'evidence_kind'=>$kind,'source_class'=>'program_official','observed_at'=>'2027-01-01 00:00:00.000000','excerpt_or_note'=>'Web検証'])->fresh(); }
    private function evidenceInput(array $over=[]): array { return array_replace(['url'=>'https://example.invalid/'.bin2hex(random_bytes(8)),'source_class'=>'program_official','published_at'=>'2027-01-01T00:00:00.123456','excerpt_or_note'=>'<script>web</script>','reason'=>'根拠検証'],$over); }
    private function crown(Program $p,?int $e,array $over=[]): array { return array_replace(['expected_lock_version'=>$p->lock_version,'group_id'=>$this->group()->id,'member_id'=>null,'starts_at'=>'2027-01-01T00:00:00.123456','ends_at'=>null,'verification_status'=>'verified','evidence_item_id'=>$e,'reason'=>'冠登録検証'],$over); }
    private function role(Program $p,Member $m,int $e,array $over=[]): array { return array_replace(['expected_lock_version'=>$p->lock_version,'member_id'=>$m->id,'role_kind'=>'regular','starts_at'=>'2027-01-01T00:00','ends_at'=>null,'evidence_item_id'=>$e,'reason'=>'役割検証'],$over); }
    private function review(Program $p,?int $e,string $state='reviewed'): array { return ['expected_lock_version'=>$p->lock_version,'crown_review_status'=>$state,'crown_review_evidence_id'=>$e,'reason'=>'期間全体確認']; }
    private function url(string $suffix=''): string { return 'http://localhost/crown-roles'.$suffix; }
    private function form(Program $p,string $op,?int $row=null): string { return $this->url('/'.$p->id.'/'.$op.($row===null?'':'/'.$row)); }
    private function token(): string { $t=session(ProgramCrownRoleController::TICKET.'.token'); self::assertIsString($t); self::assertSame(64,strlen($t)); return $t; }
    private function confirm(Program $p,string $t,array $over=[]) { return $this->post($this->url('/'.$p->id.'/confirm'),array_replace(['preview_token'=>$t,'intent'=>'save'],$over)); }
    private function appearance(Program $p,Member $m): Appearance
    {
        $ep=Episode::create(['program_id'=>$p->id,'logical_episode_key'=>hash('sha256',random_bytes(20)),'first_tv_aired_at'=>MembershipPeriod::utc('2027-03-01T00:00'),'first_tv_verification'=>'confirmed','first_tv_evidence_item_id'=>$this->ev('first_air')->id]);
        $membership=MemberMembership::create(['member_id'=>$m->id,'group_id'=>$this->group()->id,'started_at'=>MembershipPeriod::utc('2026-01-01T00:00'),'verification_status'=>'verified','evidence_item_id'=>$this->ev('membership')->id]);
        return Appearance::create(['episode_id'=>$ep->id,'member_id'=>$m->id,'member_membership_id'=>$membership->id,'appearance_type'=>'guest','verification_status'=>'confirmed','lifecycle_status'=>'active','content_basis'=>'studio','approved_at'=>'2027-03-01 00:00:00.000000'])->fresh();
    }
    public function test_index_forms_and_program_detail_links(): void { $this->runDb(function(): void {
        $p=$this->program(); $q=$this->program(); $m=$this->member(); $e=$this->ev('crown'); $r=$this->ev('role');
        $c=$this->service()->createCrown($p->id,$this->crown($p,$e->id)); $p->refresh();
        $role=$this->service()->createRole($p->id,$this->role($p,$m,$r->id)); $p->refresh();
        $this->get($this->url('?'.http_build_query(['q'=>$p->canonical_name,'status'=>'pending','per_page'=>20])))->assertOk()->assertSee($p->canonical_name)->assertDontSee($q->canonical_name)->assertSee('冠期間件数')->assertSee('役割件数');
        $this->get($this->url('?'.http_build_query(['q'=>$p->canonical_name,'status'=>'reviewed'])))->assertOk()->assertDontSee(route('media.programs.show',$p))->assertSee('該当番組はありません。');
        $this->get(route('media.programs.show',$p))->assertOk()->assertSee('冠属性登録')->assertSee('番組全体の冠審査')->assertSee('役割登録')->assertSee(route('media.crown-roles.edit',[$p,'crown_update',$c]))->assertSee(route('media.crown-roles.edit',[$p,'role_update',$role]));
        foreach (['crown_create','role_create','review'] as $op) { $this->get($this->form($p,$op))->assertOk()->assertSee('name="_token"',false)->assertSee('変更前プレビュー'); }
        $this->get($this->form($p,'crown_update',$c->id))->assertOk()->assertSee('2027-01-01T00:00:00.123456')->assertSee('name="expected_row_lock_version"',false)->assertSee('変更不可');
        $this->get($this->form($p,'role_update',$role->id))->assertOk()->assertSee('変更不可');
        $this->get($this->url('/evidence/crown'))->assertOk(); $this->get($this->url('/evidence/role'))->assertOk();
    }); }
    public function test_evidence_separation_validation_audit_and_escaping(): void { $this->runDb(function(): void {
        $p=$this->program(); $before=$p->getRawOriginal(); $n=ReviewAction::count(); $count=EvidenceItem::count();
        $this->post($this->url('/evidence/crown'),$this->evidenceInput())->assertRedirect(route('media.crown-roles.evidence','crown'));
        $this->post($this->url('/evidence/role'),$this->evidenceInput(['excerpt_or_note'=>'ROLE ONLY marker']))->assertRedirect(route('media.crown-roles.evidence','role'));
        $this->get($this->url('/evidence/crown'))->assertOk()->assertSee('<script>web</script>')->assertDontSee('<script>web</script>',false)->assertDontSee('ROLE ONLY marker');
        $this->get($this->url('/evidence/role'))->assertOk()->assertSee('ROLE ONLY marker');
        $this->from($this->url('/evidence/crown'))->post($this->url('/evidence/crown'),$this->evidenceInput(['url'=>'javascript:alert(1)']))->assertSessionHasErrors('url');
        $this->from($this->url('/evidence/crown'))->post($this->url('/evidence/crown'),$this->evidenceInput(['evidence_kind'=>'role']))->assertSessionHasErrors('evidence_kind');
        self::assertSame($count+2,EvidenceItem::count()); self::assertSame($n+2,ReviewAction::count()); self::assertSame($before,$p->fresh()->getRawOriginal());
    }); }
    public function test_crown_create_preview_and_confirm_uses_server_input_once(): void { $this->runDb(function(): void {
        $p=$this->program(); $e=$this->ev('crown'); $n=ReviewAction::count(); $d=$this->crown($p,$e->id);
        $this->post($this->form($p,'crown_create').'/preview',$d)->assertOk()->assertSee('変更前')->assertSee('変更後（予定）')->assertSee('変更を確定して保存'); $t=$this->token();
        self::assertSame(0,$p->crowns()->count()); self::assertSame($n,ReviewAction::count()); self::assertSame(1,$p->fresh()->lock_version);
        $this->confirm($p,$t,['group_id'=>999999,'starts_at'=>'2027-07-01T00:00'])->assertRedirect(route('media.programs.show',$p));
        $c=$p->crowns()->sole(); self::assertSame($this->group()->id,$c->group_id); self::assertSame('2026-12-31 15:00:00.123456',$c->starts_at->format('Y-m-d H:i:s.u')); self::assertSame($n+2,ReviewAction::count()); self::assertSame(2,$p->fresh()->lock_version);
        $this->confirm($p,$t)->assertStatus(409); self::assertSame(1,$p->crowns()->count());
    }); }
    public function test_review_and_crown_update_reset_review_and_preserve_versions(): void { $this->runDb(function(): void {
        $p=$this->program(); $e=$this->ev('crown'); $c=$this->service()->createCrown($p->id,$this->crown($p,$e->id)); $p->refresh();
        $this->post($this->form($p,'review').'/preview',$this->review($p,$e->id))->assertOk()->assertSee('審査済み'); $this->confirm($p,$this->token())->assertRedirect(route('media.programs.show',$p)); $p->refresh();
        self::assertSame('reviewed',$p->crown_review_status->value); self::assertSame(3,$p->lock_version);
        $d=$this->crown($p,$e->id,['expected_row_lock_version'=>1,'ends_at'=>'2027-07-01T00:00']); $url=$this->form($p,'crown_update',$c->id);
        $this->from($url)->post($url.'/preview',array_replace($d,['ends_at'=>'2027-02-30T00:00']))->assertSessionHasErrors('ends_at');
        $this->get($url)->assertOk()->assertSee('name="expected_lock_version" value="3"',false)->assertSee('name="expected_row_lock_version" value="1"',false);
        $this->post($url.'/preview',$d)->assertOk()->assertSee('未審査'); $this->confirm($p,$this->token(),['intent'=>'edit'])->assertRedirect($url)->assertSessionHas('_old_input.ends_at','2027-07-01T00:00');
        $this->post($url.'/preview',$d)->assertOk(); $this->confirm($p,$this->token())->assertRedirect(route('media.programs.show',$p));
        self::assertSame('pending',$p->fresh()->crown_review_status->value); self::assertNull($p->fresh()->crown_review_evidence_id); self::assertSame(2,$c->fresh()->lock_version); self::assertSame('2027-06-30 15:00:00.000000',$c->fresh()->ends_at->format('Y-m-d H:i:s.u'));
        $this->post($url.'/preview',$d)->assertStatus(409);
    }); }
    public function test_role_create_update_impact_without_appearance_mutation(): void { $this->runDb(function(): void {
        $p=$this->program(); $m=$this->member(); $e=$this->ev('role'); $a=$this->appearance($p,$m); $snapshot=$a->getRawOriginal(); $n=Appearance::count();
        $d=$this->role($p,$m,$e->id); $this->post($this->form($p,'role_create').'/preview',$d)->assertOk()->assertSee('既存有効出演への影響候補')->assertSee('影響する出演ID：'.$a->id)->assertSee('変更を確定して保存');
        self::assertSame(0,$p->memberRoles()->count()); $this->confirm($p,$this->token())->assertRedirect(route('media.programs.show',$p)); $p->refresh(); $r=$p->memberRoles()->sole();
        $edit=$this->role($p,$m,$e->id,['expected_row_lock_version'=>1,'ends_at'=>'2027-04-01T00:00']); $url=$this->form($p,'role_update',$r->id);
        $this->post($url.'/preview',$edit)->assertOk(); $this->confirm($p,$this->token())->assertRedirect(route('media.programs.show',$p));
        self::assertSame(2,$r->fresh()->lock_version); self::assertSame(3,$p->fresh()->lock_version); self::assertSame($n,Appearance::count()); self::assertSame($snapshot,$a->fresh()->getRawOriginal());
    }); }
    public function test_blocked_crown_impact_and_new_appearance_after_preview(): void { $this->runDb(function(): void {
        $p=$this->program(); $e=$this->ev('crown'); $this->service()->reviewCrown($p->id,$this->review($p,$e->id)); $p->refresh(); $d=$this->crown($p,$e->id); $url=$this->form($p,'crown_create');
        $this->post($url.'/preview',$d)->assertOk()->assertSee('変更を確定して保存'); $t=$this->token(); $a=$this->appearance($p,$this->member()); $n=ReviewAction::count(); $snapshot=$a->getRawOriginal();
        $this->confirm($p,$t)->assertRedirect($url)->assertSessionHasErrors('impact'); self::assertSame(0,$p->crowns()->count());
        $this->post($url.'/preview',$d)->assertOk()->assertSee('保存不可')->assertSee('影響する出演ID：'.$a->id)->assertDontSee('変更を確定して保存');
        $this->confirm($p,$this->token())->assertRedirect($url)->assertSessionHasErrors('impact'); self::assertSame($n,ReviewAction::count()); self::assertSame($snapshot,$a->fresh()->getRawOriginal());
    }); }
    public function test_token_scope_expiry_stale_and_replacement(): void { $this->runDb(function(): void {
        $p=$this->program(); $q=$this->program(); $e=$this->ev('crown'); $d=$this->crown($p,$e->id); $url=$this->form($p,'crown_create');
        $this->confirm($p,str_repeat('a',64))->assertStatus(409); $this->post($url.'/preview',$d)->assertOk(); $t=$this->token();
        $this->confirm($q,$t)->assertStatus(409); $this->confirm($p,str_repeat('b',64))->assertStatus(409);
        $this->post($url.'/preview',$d)->assertOk(); $new=$this->token(); self::assertNotSame($t,$new); $this->confirm($p,$t)->assertStatus(409);
        $ticket=session(ProgramCrownRoleController::TICKET); $ticket['expires']=time()-1; $this->withSession([ProgramCrownRoleController::TICKET=>$ticket]); $this->confirm($p,$new)->assertStatus(409);
        $this->post($url.'/preview',$d)->assertOk(); $t=$this->token(); $this->service()->reviewCrown($p->id,$this->review($p,$e->id)); $this->confirm($p,$t)->assertStatus(409);
        self::assertSame(0,$p->crowns()->count()); self::assertSame(0,$q->crowns()->count());
    }); }
    public function test_invalid_inputs_wrong_owner_direct_writes_and_local_only(): void { $this->runDb(function(): void {
        $p=$this->program(); $q=$this->program(); $m=$this->member(); $e=$this->ev('crown'); $r=$this->ev('role'); $url=$this->form($p,'crown_create'); $d=$this->crown($p,$e->id); $n=ReviewAction::count();
        $this->from($url)->post($url.'/preview',array_replace($d,['member_id'=>$m->id]))->assertSessionHasErrors('group_id');
        $this->from($url)->post($url.'/preview',array_replace($d,['evidence_item_id'=>$r->id]))->assertSessionHasErrors('evidence_item_id');
        $this->from($url)->post($url.'/preview',$d+['program_id'=>$q->id])->assertSessionHasErrors('program_id');
        self::assertSame($n,ReviewAction::count()); $c=$this->service()->createCrown($p->id,$d); $p->refresh();
        $this->from($url)->post($url.'/preview',$this->crown($p,$e->id))->assertSessionHasErrors('starts_at');
        $wrong=$this->form($q,'crown_update',$c->id); $this->get($wrong)->assertNotFound(); $this->post($wrong.'/preview',$this->crown($q,$e->id,['expected_row_lock_version'=>1]))->assertNotFound();
        $this->get($this->url('?status=bad'))->assertStatus(422); $this->get($this->url('/evidence/membership'))->assertNotFound(); $this->post($url,$d)->assertStatus(405); $this->delete($this->form($p,'crown_update',$c->id))->assertStatus(405);
        $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.10'])->withHeaders(['X-Forwarded-For'=>'127.0.0.1'])->get($this->url())->assertForbidden();
        $this->post($url.'/preview',$d)->assertForbidden(); $this->post($this->url('/evidence/role'),$this->evidenceInput())->assertForbidden();
        $this->withServerVariables(['REMOTE_ADDR'=>'127.0.0.1'])->get('http://example.invalid/crown-roles')->assertForbidden(); self::assertSame($n+2,ReviewAction::count());
    }); }
}
