<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Episode;
use App\Models\EvidenceItem;
use App\Models\Member;
use App\Models\MemberProgramRole;
use App\Models\Program;
use App\Models\ProgramAlias;
use App\Models\ProgramCrown;
use App\Models\ReviewAction;
use App\Services\Media\ProgramAliasService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SakamichiProgramAliasWebTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver'=>'array','cache.default'=>'array']);
        $this->withoutVite();
    }

    private function inTestDb(callable $test): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mysql',config('database.default'));
        self::assertSame('sakamichi_tv_2027_test',DB::selectOne('SELECT DATABASE() AS db')->db);
        self::assertSame('UTC',config('app.timezone'));
        self::assertSame('UTC',date_default_timezone_get());
        self::assertSame('+00:00',DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        self::assertSame(1,(int) DB::selectOne('SELECT @@session.foreign_key_checks AS enabled')->enabled);
        self::assertSame(0,DB::transactionLevel());
        DB::beginTransaction();
        try { $test(); } finally { DB::rollBack(); }
        self::assertSame(0,DB::transactionLevel());
    }

    private function input(array $overrides=[]): array
    {
        return array_replace(['canonical_name'=>'番組Web'.bin2hex(random_bytes(8)),'default_genre'=>'variety','notes'=>null,'reason'=>'Web検証'],$overrides);
    }
    private function makeProgram(array $overrides=[]): Program { return app(ProgramAliasService::class)->createProgram($this->input($overrides)); }
    private function editInput(Program $p,array $overrides=[]): array
    {
        return array_replace(['canonical_name'=>$p->canonical_name,'default_genre'=>$p->default_genre->value,'notes'=>$p->notes,'reason'=>'訂正検証','expected_lock_version'=>$p->lock_version],$overrides);
    }
    private function aliasInput(Program $p,string $name): array { return ['alias'=>$name,'expected_lock_version'=>$p->lock_version,'reason'=>'別名検証']; }
    private function url(string $suffix=''): string { return 'http://localhost/programs'.$suffix; }
    private function path(Program $p): string { return $this->url('/'.$p->id); }
    private function episode(Program $p): Episode { return Episode::create(['program_id'=>$p->id,'logical_episode_key'=>hash('sha256',random_bytes(16))]); }
    private function audit(string $table,int $id): ReviewAction { return ReviewAction::where('target_type',$table)->where('target_id',$id)->latest('id')->firstOrFail(); }
    private function evidence(string $kind): EvidenceItem { return EvidenceItem::create(['url'=>'https://example.invalid/'.$kind,'evidence_kind'=>$kind,'source_class'=>'program_official','observed_at'=>'2027-01-01 00:00:00.000000']); }

    public function test_lists_search_filters_pagination_and_forms_render(): void
    {
        $this->inTestDb(function (): void {
            $tag=bin2hex(random_bytes(5));
            $a=$this->makeProgram(['canonical_name'=>'ＡＢ　番組'.$tag]);
            $b=$this->makeProgram(['canonical_name'=>'別番組'.$tag,'default_genre'=>'music']);
            app(ProgramAliasService::class)->createAlias($a->id,$this->aliasInput($a,'ﾊﾟﾋﾟ'.$tag));
            $ep=$this->episode($a);
            $b->crown_review_status='reviewed'; $b->crown_review_evidence_id=$this->evidence('crown')->id; $b->saveOrFail();
            $this->get($this->url('?'.http_build_query(['q'=>'ab 番組'.$tag])))->assertOk()->assertSee($a->canonical_name)->assertDontSee($b->canonical_name);
            $this->get($this->url('?'.http_build_query(['q'=>'パピ'.$tag])))->assertOk()->assertSee($a->canonical_name)->assertDontSee($b->canonical_name);
            $this->get($this->url('?q='.$tag.'&default_genre=music&crown_review_status=reviewed'))->assertOk()->assertSee($b->canonical_name)->assertDontSee($a->canonical_name);
            $this->get($this->url('?q='.$tag.'&crown_review_status=pending'))->assertOk()->assertViewHas('programs',fn($rows)=>$rows->total()===1 && (int)$rows->items()[0]->episodes_count===1 && (int)$rows->items()[0]->aliases_count===1);
            $this->get($this->url('?q='.urlencode('%'.$tag)))->assertOk()->assertSee('該当する番組はありません。');
            $this->get($this->url('?q=&default_genre=&crown_review_status=&sort=&per_page='))->assertOk();
            $this->get($this->url('/create'))->assertOk()->assertSee('番組新規登録')->assertSee('name="_token"',false);
            $this->get($this->path($a).'/edit')->assertOk()->assertSee('name="_method" value="PATCH"',false)->assertSee('name="expected_lock_version" value="2"',false);
            $this->get($this->path($a).'/aliases/create')->assertOk()->assertSee('別名登録');
            $pageTag='page'.bin2hex(random_bytes(5));
            for($i=0;$i<21;$i++) { $this->makeProgram(['canonical_name'=>$pageTag.sprintf('%02d',$i),'default_genre'=>'music']); }
            $response=$this->get($this->url('?'.http_build_query(['q'=>$pageTag,'default_genre'=>'music','crown_review_status'=>'pending','sort'=>'name','per_page'=>20])))->assertOk();
            $pages=$response->viewData('programs'); self::assertSame(21,$pages->total()); self::assertCount(20,$pages->items()); self::assertSame($pageTag.'00',$pages->items()[0]->canonical_name);
            parse_str(parse_url($pages->nextPageUrl(),PHP_URL_QUERY),$next);
            self::assertEquals(['q'=>$pageTag,'default_genre'=>'music','crown_review_status'=>'pending','sort'=>'name','per_page'=>'20','page'=>'2'],$next);
            $this->get($this->url('?'.http_build_query($next)))->assertOk()->assertViewHas('programs',fn($page)=>$page->count()===1 && $page->items()[0]->canonical_name===$pageTag.'20');
        });
    }

    public function test_create_update_audit_noop_and_escaped_output(): void
    {
        $this->inTestDb(function (): void {
            $name='<script>web'.bin2hex(random_bytes(5)).'</script>';
            $data=$this->input(['canonical_name'=>$name,'notes'=>'']); $count=ReviewAction::count();
            $response=$this->post($this->url(),$data);
            $p=Program::where('canonical_name',$name)->firstOrFail();
            $response->assertRedirect(route('media.programs.show',$p))->assertSessionHas('status');
            self::assertSame('pending',$p->crown_review_status->value); self::assertNull($p->crown_review_evidence_id); self::assertNull($p->notes); self::assertSame(1,$p->lock_version);
            $audit=$this->audit('programs',$p->id); self::assertSame('create',$audit->action); self::assertSame('local_admin',$audit->actor); self::assertSame($data['reason'],$audit->reason);
            $this->get($this->path($p))->assertOk()->assertSee($name)->assertDontSee($name,false);
            $edit=$this->editInput($p,['notes'=>'訂正','default_genre'=>'talk']);
            $this->post($this->path($p),$edit+['_method'=>'PATCH'])->assertRedirect(route('media.programs.show',$p));
            $fresh=$p->fresh(); self::assertSame(2,$fresh->lock_version); self::assertSame('talk',$fresh->default_genre->value);
            $audit=$this->audit('programs',$p->id); self::assertSame('update',$audit->action); self::assertSame('variety',$audit->old_values['default_genre']); self::assertSame('talk',$audit->new_values['default_genre']);
            $this->patch($this->path($p),$this->editInput($fresh))->assertRedirect();
            self::assertSame($fresh->getRawOriginal(),$p->fresh()->getRawOriginal());
            $this->patch($this->path($p),$edit)->assertStatus(409)->assertSee('最新情報で編集し直す');
            self::assertSame($count+2,ReviewAction::count());
        });
    }

    public function test_validation_protects_crown_and_preserves_stale_program_version(): void
    {
        $this->inTestDb(function (): void {
            $p=$this->makeProgram(); $count=ReviewAction::count(); $rows=Program::count();
            foreach (['canonical_name'=>str_repeat('番',256),'default_genre'=>'invalid','reason'=>'','crown_review_status'=>'reviewed','crown_review_evidence_id'=>1,'lock_version'=>2,'expected_lock_version'=>1] as $key=>$bad) {
                $this->from($this->url('/create'))->post($this->url(),array_replace($this->input(),[$key=>$bad]))->assertSessionHasErrors($key);
            }
            $this->from($this->url('/create'))->post($this->url(),$this->input()+['actor'=>'other'])->assertSessionHasErrors('input');
            $edit=$this->editInput($p);
            $this->from($this->path($p).'/edit')->patch($this->path($p),$edit+['crown_review_status'=>'reviewed'])->assertSessionHasErrors('crown_review_status');
            $this->from($this->path($p).'/edit')->patch($this->path($p),array_replace($edit,['canonical_name'=>'']))->assertSessionHasErrors('canonical_name');
            self::assertSame($count,ReviewAction::count()); self::assertSame($rows,Program::count());
            app(ProgramAliasService::class)->updateProgram($p->id,array_replace($edit,['canonical_name'=>'別操作更新']));
            $this->get($this->path($p).'/edit')->assertOk()->assertSee('name="expected_lock_version" value="1"',false)->assertDontSee('name="expected_lock_version" value="2"',false);
            $this->patch($this->path($p),$edit)->assertStatus(409);
            self::assertSame('別操作更新',$p->fresh()->canonical_name); self::assertSame('pending',$p->fresh()->crown_review_status->value); self::assertSame($count+1,ReviewAction::count());
        });
    }

    public function test_alias_create_edit_duplicate_noop_and_parent_version(): void
    {
        $this->inTestDb(function (): void {
            $p=$this->makeProgram(); $count=ReviewAction::count();
            $this->post($this->path($p).'/aliases',$this->aliasInput($p,'ＡＢ　ﾊﾟ！'))->assertRedirect(route('media.programs.show',$p));
            $a=$p->aliases()->firstOrFail(); self::assertSame('abパ!',$a->normalized_alias); self::assertSame(2,$p->fresh()->lock_version);
            $this->get($this->path($p).'/aliases/'.$a->id.'/edit')->assertOk()->assertSee('abパ!')->assertSee('name="expected_lock_version" value="2"',false)->assertSee('name="_method" value="PATCH"',false);
            $this->from($this->path($p).'/aliases/create')->post($this->path($p).'/aliases',$this->aliasInput($p->fresh(),'abパ!'))->assertSessionHasErrors('alias');
            $edit=$this->aliasInput($p->fresh(),'別名訂正');
            $this->patch($this->path($p).'/aliases/'.$a->id,$edit)->assertRedirect(route('media.programs.show',$p));
            self::assertSame('別名訂正',$a->fresh()->normalized_alias); self::assertSame(3,$p->fresh()->lock_version);
            $audit=$this->audit('program_aliases',$a->id); self::assertSame('update',$audit->action); self::assertSame('abパ!',$audit->old_values['normalized_alias']);
            $this->patch($this->path($p).'/aliases/'.$a->id,$this->aliasInput($p->fresh(),'別名訂正'))->assertRedirect();
            $this->patch($this->path($p).'/aliases/'.$a->id,$edit)->assertStatus(409);
            self::assertSame(3,$p->fresh()->lock_version); self::assertSame($count+4,ReviewAction::count());
        });
    }

    public function test_alias_invalid_input_keeps_old_parent_version_and_wrong_owner_rejected(): void
    {
        $this->inTestDb(function (): void {
            $p=$this->makeProgram(); $q=$this->makeProgram();
            $a=app(ProgramAliasService::class)->createAlias($p->id,$this->aliasInput($p,'別名')); $p->refresh(); $count=ReviewAction::count();
            $path=$this->path($p).'/aliases/'.$a->id;
            $this->from($path.'/edit')->patch($path,$this->aliasInput($p,''))->assertSessionHasErrors('alias');
            app(ProgramAliasService::class)->updateProgram($p->id,$this->editInput($p,['notes'=>'別操作']));
            $this->get($path.'/edit')->assertOk()->assertSee('name="expected_lock_version" value="2"',false)->assertDontSee('name="expected_lock_version" value="3"',false);
            $this->patch($path,$this->aliasInput($p,'上書き禁止'))->assertStatus(409);
            $wrong=$this->path($q).'/aliases/'.$a->id;
            $this->get($wrong.'/edit')->assertNotFound();
            $this->patch($wrong,$this->aliasInput($q,'不正変更'))->assertNotFound();
            $this->from($this->path($p).'/aliases/create')->post($this->path($p).'/aliases',$this->aliasInput($p->fresh(),'別名2')+['normalized_alias'=>'fake'])->assertSessionHasErrors('normalized_alias');
            self::assertSame($count+1,ReviewAction::count()); self::assertSame('別名',$a->fresh()->alias); self::assertSame(1,$q->fresh()->lock_version);
        });
    }

    public function test_same_names_and_alias_collisions_and_crown_role_links(): void
    {
        $this->inTestDb(function (): void {
            $tag=bin2hex(random_bytes(5)); $p=$this->makeProgram(['canonical_name'=>'同名'.$tag]); $q=$this->makeProgram(['canonical_name'=>$p->canonical_name]);
            $r=$this->makeProgram(); $s=app(ProgramAliasService::class);
            $s->createAlias($p->id,$this->aliasInput($p,'ＡＢ'.$tag)); $s->createAlias($r->id,$this->aliasInput($r,'ab'.$tag));
            $m=Member::create(['canonical_name'=>'役割Web'.$tag]);
            $e=$this->evidence('role');
            ProgramCrown::create(['program_id'=>$p->id,'member_id'=>$m->id,'group_id'=>null,'starts_at'=>'2026-12-31 15:00:00.123456','ends_at'=>null,'verification_status'=>'pending','evidence_item_id'=>null]);
            MemberProgramRole::create(['program_id'=>$p->id,'member_id'=>$m->id,'role_kind'=>'regular','starts_at'=>'2026-12-31 15:00:00.123456','ends_at'=>null,'evidence_item_id'=>$e->id]);
            $this->get($this->path($p))->assertOk()->assertSee('同名・別名衝突候補')->assertSee(route('media.programs.show',$q))->assertSee(route('media.programs.show',$r))->assertSee('冠番組属性')->assertSee('レギュラー・役割情報')->assertSee(route('media.crown-roles.create',[$p,'crown_create']))->assertSee(route('media.crown-roles.create',[$p,'review']))->assertSee(route('media.crown-roles.create',[$p,'role_create']))->assertSee($m->canonical_name)->assertSee('2027-01-01 00:00:00.123456')->assertSee('regular')->assertSee('未確認');
            $this->get($this->path($p).'/edit')->assertOk()->assertDontSee('name="crown_review_status"',false)->assertDontSee('name="crown_review_evidence_id"',false);
        });
    }

    public function test_inherited_genre_is_protected_and_rename_preserves_episode(): void
    {
        $this->inTestDb(function (): void {
            $p=$this->makeProgram(); $ep=$this->episode($p); $count=ReviewAction::count();
            // Compare complete DB-hydrated snapshots, including nullable columns.
            $beforeEpisode=$ep->fresh()->getRawOriginal();
            $this->get($this->path($p).'/edit')->assertOk()->assertSee('継承する放送回があるため変更不可')->assertSee('type="hidden" name="default_genre" value="variety"',false)->assertDontSee('<select name="default_genre"',false);
            $this->from($this->path($p).'/edit')->patch($this->path($p),$this->editInput($p,['default_genre'=>'drama']))->assertSessionHasErrors('default_genre');
            self::assertSame($count,ReviewAction::count()); self::assertSame($p->getRawOriginal(),$p->fresh()->getRawOriginal());
            self::assertSame($beforeEpisode,$ep->fresh()->getRawOriginal());
            $this->patch($this->path($p),$this->editInput($p,['canonical_name'=>'改題'.$p->id]))->assertRedirect(route('media.programs.show',$p));
            self::assertSame($beforeEpisode,$ep->fresh()->getRawOriginal()); self::assertSame('variety',$p->fresh()->default_genre->value); self::assertSame(0,$p->aliases()->count()); self::assertSame($count+1,ReviewAction::count());
        });
    }

    public function test_invalid_filters_missing_rows_local_only_and_no_direct_crown_or_delete_routes(): void
    {
        $this->inTestDb(function (): void {
            $p=$this->makeProgram(); $count=ReviewAction::count(); $rows=Program::count();
            foreach(['q[]=x','default_genre=bad','crown_review_status=bad','sort=unsafe','per_page=21','page=0'] as $query) { $this->get($this->url('?'.$query))->assertStatus(422); }
            $missing=(int)Program::max('id')+1;
            $this->get($this->url('/'.$missing))->assertNotFound(); $this->get($this->url('/not_a_number'))->assertNotFound();
            $this->get($this->url('/'.$missing.'/aliases/create'))->assertNotFound();
            $this->post($this->path($p).'/crowns',[])->assertNotFound(); $this->post($this->path($p).'/roles',[])->assertNotFound();
            $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.10'])->withHeaders(['X-Forwarded-For'=>'127.0.0.1'])->get($this->url())->assertForbidden();
            $this->post($this->url(),$this->input())->assertForbidden();
            $this->post($this->path($p).'/aliases',$this->aliasInput($p,'禁止'))->assertForbidden();
            $this->withServerVariables(['REMOTE_ADDR'=>'127.0.0.1'])->get('http://example.invalid/programs')->assertForbidden();
            $this->delete($this->path($p))->assertStatus(405);
            self::assertSame($count,ReviewAction::count()); self::assertSame($rows,Program::count()); self::assertSame(0,$p->aliases()->count());
        });
    }
}
