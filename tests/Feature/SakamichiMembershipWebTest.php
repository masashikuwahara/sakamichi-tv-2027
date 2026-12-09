<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\Media\MembershipController;
use App\Models\{Appearance, Episode, EvidenceItem, Generation, Group, Member, MemberMembership, Program, ReviewAction};
use App\Services\Media\{MemberAliasService, MembershipService};
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SakamichiMembershipWebTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver'=>'array','cache.default'=>'array']);
        $this->withoutVite();
    }
    private function inTestDb(callable $fn): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mysql',config('database.default'));
        self::assertSame('sakamichi_tv_2027_test',DB::selectOne('SELECT DATABASE() AS db')->db);
        self::assertSame('UTC',config('app.timezone'));
        self::assertSame('UTC',date_default_timezone_get());
        self::assertSame('+00:00',DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        DB::beginTransaction();
        try { $this->seed(\Database\Seeders\SakamichiMasterSeeder::class); $fn(); }
        finally { DB::rollBack(); }
    }
    private function member(): Member
    {
        return app(MemberAliasService::class)->createMember(['canonical_name'=>'所属Web検証'.bin2hex(random_bytes(5)),'name_kana'=>null,'notes'=>null,'reason'=>'テスト']);
    }
    private function group(string $code='aoba'): Group { return Group::where('code',$code)->firstOrFail(); }
    private function evidenceInput(array $overrides=[]): array
    {
        return array_replace(['url'=>'https://example.invalid/membership/'.bin2hex(random_bytes(5)), 'source_class'=>'group_official', 'excerpt_or_note'=>'テスト根拠 <script>example</script>', 'published_at'=>'2026-12-31T23:59:00.123456','reason'=>'テスト'], $overrides);
    }
    private function evidence(): EvidenceItem { return app(MembershipService::class)->createEvidence($this->evidenceInput()); }
    private function input(Member $member,Group $g,?EvidenceItem $e,array $overrides=[]): array
    {
        return array_replace(['expected_lock_version'=>$member->fresh()->lock_version,'group_id'=>$g->id,'generation_id'=>null,'started_at'=>'2027-01-01T00:00:00.123456','ended_at'=>null,'verification_status'=>'verified','evidence_item_id'=>$e?->id,'reason'=>'所属Web検証'], $overrides);
    }
    private function open(Member $m, EvidenceItem $e): MemberMembership { return app(MembershipService::class)->createMembership($m->id,$this->input($m,$this->group(),$e)); }
    private function url(string $path): string { return 'http://localhost'.$path; }
    private function path(Member $m): string { return $this->url('/members/'.$m->id.'/memberships'); }
    private function token(): string
    {
        $token = session(MembershipController::TICKET.'.token');
        self::assertIsString($token); self::assertSame(64,strlen($token));
        return $token;
    }
    private function confirm(Member $m,string $token,array $overrides=[])
    {
        return $this->post($this->path($m).'/confirm',array_replace(['preview_token'=>$token,'intent'=>'save'],$overrides));
    }
    private function closing(Member $m,MemberMembership $row,EvidenceItem $e,array $overrides=[]): array
    {
        return array_replace(['expected_lock_version'=>$m->fresh()->lock_version,'expected_membership_lock_version'=>$row->fresh()->lock_version,'effective_at'=>'2027-07-01T00:00:00.123456','ending_evidence_item_id'=>$e->id,'reason'=>'終了Web検証'],$overrides);
    }

    public function test_lists_filters_forms_and_as_of_resolution_render(): void
    {
        $this->inTestDb(function (): void {
            $m=$this->member(); $other=$this->member(); $e=$this->evidence(); $row=$this->open($m,$e);
            $this->open($other,$e);
            $index=$this->url('/memberships?'.http_build_query(['member_id'=>$m->id,'group_id'=>$row->group_id,'verification_status'=>'verified','at'=>'2027-01-01T00:00:00.123456']));
            $this->get($index)->assertOk()->assertSee($m->canonical_name)->assertDontSee($other->canonical_name)->assertSee('確認済み所属1件')->assertSee('2027-01-01 00:00:00.123456');
            $this->get($this->url('/memberships?'.http_build_query(['member_id'=>$m->id,'at'=>'2027-01-01T00:00:00.123455'])))->assertOk()->assertSee('有効な確認済み所属なし');
            $this->get($this->url('/memberships?group_id=&member_id=&verification_status=&at='))->assertOk();
            $this->get($this->url('/memberships?at=2027-01-01T00:00'))->assertStatus(422);
            $this->get($this->url('/memberships?group_id[]=bad'))->assertStatus(422);
            $this->get($this->url('/members/'.$m->id))->assertOk()->assertSee('所属履歴登録')->assertSee(route('media.memberships.form',[$m,$row,'transfer']));
            $this->get($this->path($m).'/create')->assertOk()->assertSee('name="_token"',false)->assertSee('変更前プレビュー');
            $this->get($this->path($m).'/'.$row->id.'/update')->assertOk()->assertSee('2027-01-01T00:00:00.123456')->assertSee('name="expected_membership_lock_version"',false);
            $this->get($this->path($m).'/'.$row->id.'/transfer')->assertOk()->assertSee('移籍先グループ');
            $this->get($this->path($m).'/'.$row->id.'/graduate')->assertOk()->assertSee('卒業・所属終了日時');
        });
    }
    public function test_evidence_registration_validates_and_escapes_without_membership_write(): void
    {
        $this->inTestDb(function (): void {
            $input=$this->evidenceInput(); $before=MemberMembership::count(); $audits=ReviewAction::count();
            $this->get($this->url('/membership-evidence/create'))->assertOk()->assertSee('所属根拠登録');
            $this->post($this->url('/membership-evidence'),$input)->assertRedirect(route('media.memberships.evidence.create'))->assertSessionHas('status');
            $e=EvidenceItem::where('url',$input['url'])->firstOrFail();
            self::assertSame('membership',$e->evidence_kind->value); self::assertSame('2026-12-31 14:59:00.123456',$e->published_at->format('Y-m-d H:i:s.u'));
            self::assertSame($before,MemberMembership::count()); self::assertSame($audits+1,ReviewAction::count());
            $this->get($this->url('/membership-evidence/create'))->assertOk()->assertSee($input['excerpt_or_note'])->assertDontSee('<script>example</script>',false);
            $this->post($this->url('/membership-evidence'),array_replace($input,['url'=>'javascript:alert(1)']))->assertSessionHasErrors('url');
            self::assertSame($audits+1,ReviewAction::count());
        });
    }
    public function test_create_preview_does_not_write_and_confirm_uses_server_side_input_once(): void
    {
        $this->inTestDb(function (): void {
            $m=$this->member(); $g=$this->group(); $e=$this->evidence(); $input=$this->input($m,$g,$e); $before=ReviewAction::count();
            $this->confirm($m,str_repeat('a',64))->assertStatus(409);
            $this->post($this->path($m).'/create/preview',$input)->assertOk()->assertSee('変更前')->assertSee('変更後（予定）')->assertSee('変更を確定して保存')->assertSee('2027-01-01 00:00:00.123456');
            self::assertSame(0,$m->memberships()->count()); self::assertSame($before,ReviewAction::count()); self::assertSame(1,$m->fresh()->lock_version);
            $token=$this->token();
            // Attempt to modify group/date in confirm body; only the server-side preview payload is used.
            $this->confirm($m,$token,['group_id'=>$this->group('nogi')->id,'started_at'=>'2027-02-01T00:00'])->assertRedirect(route('media.members.show',$m));
            $row=$m->memberships()->firstOrFail(); self::assertSame($g->id,$row->group_id); self::assertSame('2026-12-31 15:00:00.123456',$row->started_at->format('Y-m-d H:i:s.u'));
            self::assertSame(2,$m->fresh()->lock_version); self::assertSame($before+2,ReviewAction::count());
            $this->confirm($m,$token)->assertStatus(409); self::assertSame(1,$m->memberships()->count());
        });
    }
    public function test_edit_preview_round_trip_and_stale_tokens_are_not_refreshed(): void
    {
        $this->inTestDb(function (): void {
            $m=$this->member(); $e=$this->evidence(); $row=$this->open($m,$e);
            $path=$this->path($m).'/'.$row->id.'/update'; $input=$this->input($m,$this->group(),$e,['expected_membership_lock_version'=>1,'ended_at'=>'2027-06-01T00:00']);
            $before=ReviewAction::count();
            $this->post($path.'/preview',array_replace($input,['ended_at'=>'2026-01-01T00:00']))->assertRedirect()->assertSessionHasErrors('ended_at');
            self::assertSame('2',(string)session()->getOldInput('expected_lock_version')); self::assertSame('1',(string)session()->getOldInput('expected_membership_lock_version'));
            $this->get($path)->assertOk()->assertSee('name="expected_lock_version" value="2"',false);
            $this->post($path.'/preview',$input)->assertOk(); $token=$this->token();
            $this->confirm($m,$token,['intent'=>'edit'])->assertRedirect()->assertSessionHas('_old_input.ended_at','2027-06-01T00:00');
            self::assertNull($row->fresh()->ended_at); self::assertSame($before,ReviewAction::count());
            $this->post($path.'/preview',$input)->assertOk(); $token=$this->token();
            app(MemberAliasService::class)->updateMember($m->id,['canonical_name'=>$m->canonical_name.'改','name_kana'=>null,'notes'=>null,'expected_lock_version'=>2,'reason'=>'並行変更']);
            $this->confirm($m,$token)->assertStatus(409);
            self::assertNull($row->fresh()->ended_at); self::assertSame(1,$row->fresh()->lock_version);
            $this->post($path.'/preview',$input)->assertStatus(409);
        });
    }
    public function test_correction_saves_and_preview_displays_internal_gap(): void
    {
        $this->inTestDb(function (): void {
            $m=$this->member(); $e=$this->evidence(); $g=$this->group();
            $first=app(MembershipService::class)->createMembership($m->id,$this->input($m,$g,$e,['ended_at'=>'2027-04-01T00:00']));
            $second=app(MembershipService::class)->createMembership($m->id,$this->input($m,$g,$e,['started_at'=>'2027-05-01T00:00']));
            $before=ReviewAction::count();
            $input=$this->input($m,$g,$e,['expected_membership_lock_version'=>$first->lock_version,'ended_at'=>'2027-03-01T00:00']);
            $path=$this->path($m).'/'.$first->id.'/update/preview';
            $this->post($path,$input)->assertOk()->assertSee('変更後の確認済み所属の空白期間')->assertSee('2027-03-01 00:00:00.000000 ～ 2027-05-01 00:00:00.000000');
            self::assertSame('2027-03-31 15:00:00.000000',$first->fresh()->ended_at->format('Y-m-d H:i:s.u'));
            $this->confirm($m,$this->token())->assertRedirect(route('media.members.show',$m));
            self::assertSame('2027-02-28 15:00:00.000000',$first->fresh()->ended_at->format('Y-m-d H:i:s.u'));
            self::assertSame(2,$first->fresh()->lock_version); self::assertSame(1,$second->fresh()->lock_version); self::assertSame(4,$m->fresh()->lock_version);
            self::assertSame($before+2,ReviewAction::count());
        });
    }

    public function test_transfer_and_graduation_confirm_preserve_identity_and_boundary(): void
    {
        $this->inTestDb(function (): void {
            $m=$this->member(); $e=$this->evidence(); $row=$this->open($m,$e); $dest=$this->group('nogi');
            $input=$this->closing($m,$row,$e,['group_id'=>$dest->id,'generation_id'=>null,'evidence_item_id'=>$e->id]);
            $before=ReviewAction::count();
            $this->post($this->path($m).'/'.$row->id.'/transfer/preview',$input)->assertOk()->assertSee('移籍')->assertSee('新規（未採番）');
            self::assertNull($row->fresh()->ended_at); self::assertSame(1,$m->memberships()->count());
            $this->confirm($m,$this->token())->assertRedirect(route('media.members.show',$m));
            $row->refresh(); $next=$m->memberships()->where('id','!=',$row->id)->firstOrFail();
            self::assertSame($row->ended_at->format('Y-m-d H:i:s.u'),$next->started_at->format('Y-m-d H:i:s.u')); self::assertSame($dest->id,$next->group_id); self::assertSame($m->id,$next->member_id); self::assertSame($before+3,ReviewAction::count());
            $close=$this->closing($m,$next,$e,['effective_at'=>'2027-12-01T00:00']);
            $this->post($this->path($m).'/'.$next->id.'/graduate/preview',$close)->assertOk();
            $this->confirm($m,$this->token())->assertRedirect(route('media.members.show',$m));
            self::assertSame('2027-11-30 15:00:00.000000',$next->fresh()->ended_at->format('Y-m-d H:i:s.u')); self::assertSame(4,$m->fresh()->lock_version); self::assertSame(2,$m->memberships()->count());
            self::assertSame($before+5,ReviewAction::count());
        });
    }
    public function test_blocked_impact_and_recheck_after_preview_prevent_save(): void
    {
        $this->inTestDb(function (): void {
            $m=$this->member(); $e=$this->evidence(); $row=$this->open($m,$e);
            $input=$this->closing($m,$row,$e,['effective_at'=>'2027-06-01T00:00']); $path=$this->path($m).'/'.$row->id.'/graduate/preview';
            $this->post($path,$input)->assertOk()->assertSee('変更を確定して保存'); $token=$this->token();
            // A new active appearance between preview and save must be detected on save.
            $p=Program::create(['canonical_name'=>'所属影響Web']);
            $first=EvidenceItem::create(['url'=>'https://example.invalid/air','source_class'=>'broadcaster','evidence_kind'=>'first_air','observed_at'=>'2027-06-01 00:00:00.000000']);
            $ep=Episode::create(['program_id'=>$p->id,'logical_episode_key'=>hash('sha256',random_bytes(16)),'first_tv_aired_at'=>'2027-05-31 15:00:00.000000','first_tv_verification'=>'confirmed','first_tv_evidence_item_id'=>$first->id]);
            $a=Appearance::create(['episode_id'=>$ep->id,'member_id'=>$m->id,'member_membership_id'=>$row->id,'appearance_type'=>'guest','verification_status'=>'confirmed','content_basis'=>'studio','approved_at'=>'2027-06-01 01:00:00.000000']);
            $before=ReviewAction::count();
            $this->confirm($m,$token)->assertRedirect()->assertSessionHasErrors('membership');
            self::assertNull($row->fresh()->ended_at); self::assertSame($before,ReviewAction::count());
            $this->post($path,$input)->assertOk()->assertSee('保存不可')->assertSee('影響する出演ID：'.$a->id)->assertDontSee('変更を確定して保存');
            $this->confirm($m,$this->token())->assertRedirect()->assertSessionHasErrors('membership');
            self::assertSame($row->id,$a->fresh()->member_membership_id); self::assertNull($row->fresh()->ended_at); self::assertSame($before,ReviewAction::count());
        });
    }
    public function test_wrong_owner_and_preview_token_scope_expiry_are_enforced(): void
    {
        $this->inTestDb(function (): void {
            $m=$this->member(); $other=$this->member(); $e=$this->evidence(); $row=$this->open($m,$e); $before=ReviewAction::count();
            $this->get($this->path($other).'/'.$row->id.'/update')->assertNotFound();
            $this->post($this->path($other).'/'.$row->id.'/graduate/preview',$this->closing($other,$row,$e))->assertNotFound();
            $this->post($this->path($other).'/create/preview',$this->input($other,$this->group(),$e))->assertOk(); $token=$this->token();
            $this->confirm($m,$token)->assertStatus(409);
            $this->confirm($other,str_repeat('f',64))->assertStatus(409);
            $ticket=session(MembershipController::TICKET); $ticket['expires']=time()-1;
            $this->withSession([MembershipController::TICKET=>$ticket])->confirm($other,$token)->assertStatus(409);
            self::assertSame(0,$other->memberships()->count()); self::assertSame($before,ReviewAction::count());
        });
    }
    public function test_overlap_wrong_generation_no_direct_write_and_local_access(): void
    {
        $this->inTestDb(function (): void {
            $m=$this->member(); $e=$this->evidence(); $row=$this->open($m,$e); $g=$this->group(); $before=ReviewAction::count();
            $this->post($this->path($m).'/create/preview',$this->input($m,$g,$e))->assertSessionHasErrors('started_at');
            $wrong=Generation::create(['group_id'=>$this->group('nogi')->id,'generation_code'=>'web'.bin2hex(random_bytes(4)),'label'=>'検証期','sort_order'=>1]);
            $this->post($this->path($m).'/create/preview',$this->input($m,$g,$e,['generation_id'=>$wrong->id]))->assertSessionHasErrors('generation_id');
            $this->post($this->path($m),$this->input($m,$g,$e))->assertNotFound();
            $this->delete($this->path($m).'/'.$row->id.'/update')->assertStatus(405);
            $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.10'])->withHeaders(['X-Forwarded-For'=>'127.0.0.1'])->get($this->url('/memberships'))->assertForbidden();
            $this->post($this->path($m).'/create/preview',$this->input($m,$g,$e))->assertForbidden();
            $this->post($this->url('/membership-evidence'),$this->evidenceInput())->assertForbidden();
            $this->withServerVariables(['REMOTE_ADDR'=>'127.0.0.1'])->get('http://example.invalid/memberships')->assertForbidden();
            self::assertSame($before,ReviewAction::count()); self::assertSame(1,$m->memberships()->count());
        });
    }
}
