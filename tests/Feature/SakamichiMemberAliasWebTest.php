<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Member;
use App\Models\MemberAlias;
use App\Models\MemberMembership;
use App\Models\ReviewAction;
use App\Services\Media\MemberAliasService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SakamichiMemberAliasWebTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver'=>'array', 'cache.default'=>'array']);
        $this->withoutVite();
    }

    private function inTestTransaction(callable $test): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mysql', config('database.default'));
        self::assertSame('sakamichi_tv_2027_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        self::assertSame('UTC', config('app.timezone'));
        self::assertSame('UTC', date_default_timezone_get());
        self::assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        DB::beginTransaction();
        try {
            $this->seed(\Database\Seeders\SakamichiMasterSeeder::class);
            $test();
        } finally { DB::rollBack(); }
    }

    private function url(string $path): string { return 'http://localhost'.$path; }
    private function input(string $name): array { return ['canonical_name'=>$name, 'name_kana'=>null, 'notes'=>null, 'reason'=>'Web検証']; }
    private function makeMember(string $name, ?string $kana = null): Member
    {
        return app(MemberAliasService::class)->createMember(array_replace($this->input($name), ['name_kana'=>$kana]));
    }
    private function group(string $code = 'aoba'): Group { return Group::query()->where('code',$code)->firstOrFail(); }
    private function aliasInput(Member $member, string $alias, ?int $hint = null): array
    {
        return ['alias'=>$alias,'group_hint_id'=>$hint,'reason'=>'別名Web検証','expected_lock_version'=>$member->fresh()->lock_version];
    }
    private function path(Member $member): string { return $this->url('/members/'.$member->id); }

    public function test_list_search_filters_forms_and_membership_links(): void
    {
        $this->inTestTransaction(function (): void {
            $suffix = bin2hex(random_bytes(5));
            $a = $this->makeMember('Web花子'.$suffix, 'うぇぶはなこ'.$suffix);
            $b = $this->makeMember('Web別人'.$suffix);
            $group = $this->group();
            $alias = app(MemberAliasService::class)->createAlias($a->id,$this->aliasInput($a,'ＡＢＣ'.$suffix,$group->id));
            // Pending membership requires no evidence and is explicitly not a verified affiliation.
            MemberMembership::query()->create(['member_id'=>$a->id,'group_id'=>$group->id,'generation_id'=>null,'started_at'=>'2026-12-31 15:00:00.123456','ended_at'=>null,'verification_status'=>'pending','evidence_item_id'=>null]);
            $this->get($this->url('/members?'.http_build_query(['q'=>' ＡＢＣ'.$suffix,'sort'=>'id','per_page'=>'20'])))->assertOk()->assertSee($a->canonical_name)->assertDontSee($b->canonical_name);
            $this->get($this->url('/members?'.http_build_query(['q'=>'はなこ'.$suffix])))->assertOk()->assertSee($a->canonical_name);
            $this->get($this->url('/members?'.http_build_query(['q'=>$suffix,'group_id'=>$group->id])))->assertOk()->assertSee($a->canonical_name)->assertDontSee($b->canonical_name);
            $this->get($this->url('/members?'.http_build_query(['q'=>$suffix,'group_id'=>$this->group('nogi')->id])))->assertOk()->assertDontSee($a->canonical_name);
            $this->get($this->url('/members?'.http_build_query(['q'=>$suffix,'sort'=>'kana'])))->assertOk()->assertSee($a->canonical_name)->assertSee($b->canonical_name);
            $this->get($this->path($a))->assertOk()->assertSee('所属履歴')
                ->assertSee(route('media.memberships.create',$a))->assertSee('2027-01-01 00:00:00.123456')->assertSee('未確認')->assertSee($alias->normalized_alias);
            $this->get($this->url('/members/create'))->assertOk()->assertSee('メンバー新規登録')->assertSee('name="_token"',false);
            $this->get($this->path($a).'/edit')->assertOk()->assertSee('name="expected_lock_version"',false)->assertSee('name="_method" value="PATCH"',false);
            $this->get($this->path($a).'/aliases/create')->assertOk()->assertSee('別名登録')->assertSee('name="_token"',false);
            $this->get($this->path($a).'/aliases/'.$alias->id.'/edit')->assertOk()->assertSee($alias->normalized_alias);
            $this->get($this->url('/members?q[]=bad'))->assertStatus(422);
            $this->get($this->url('/members?group_id[]=bad'))->assertNotFound();
            $this->get($this->url('/members?'.http_build_query(['q'=>'no-match-'.$suffix])))->assertOk()->assertSee('該当するメンバーはありません');
        });
    }

    public function test_member_create_update_and_audit(): void
    {
        $this->inTestTransaction(function (): void {
            $name = 'Web登録'.bin2hex(random_bytes(5));
            $before = ReviewAction::count();
            $this->post($this->url('/members'), $this->input($name))->assertRedirect()->assertSessionHas('status');
            $member = Member::query()->where('canonical_name',$name)->firstOrFail();
            self::assertSame(1,$member->lock_version);
            $input = array_replace($this->input($name.'改'), ['notes'=>'<script>web-test</script>','expected_lock_version'=>1]);
            $this->post($this->path($member),$input+['_method'=>'PATCH'])->assertRedirect(route('media.members.show',$member))->assertSessionHas('status');
            $member->refresh();
            self::assertSame(2,$member->lock_version);
            self::assertSame($name.'改',$member->canonical_name);
            self::assertSame($before+2,ReviewAction::count());
            $this->get($this->path($member))->assertOk()->assertSee('<script>web-test</script>')->assertDontSee('<script>web-test</script>',false);
            $this->get($this->path($member).'/edit')->assertOk()->assertSee('value="2"',false);
        });
    }

    public function test_invalid_member_input_preserves_stale_version_and_conflict(): void
    {
        $this->inTestTransaction(function (): void {
            $member = $this->makeMember('競合'.bin2hex(random_bytes(5)));
            $path = $this->path($member);
            $before = ReviewAction::count();
            $input = $this->input('編集検証')+['expected_lock_version'=>1];
            $this->from($path.'/edit')->patch($path,$input+['lock_version'=>2])->assertSessionHasErrors('lock_version');
            $this->from($path.'/edit')->patch($path,array_replace($input,['canonical_name'=>'']))->assertSessionHasErrors('canonical_name');
            self::assertSame($before,ReviewAction::count());
            app(MemberAliasService::class)->updateMember($member->id,array_replace($input,['canonical_name'=>'先行更新']));
            $this->get($path.'/edit')->assertOk()->assertSee('name="expected_lock_version" value="1"',false);
            $this->patch($path,$input)->assertStatus(409)->assertSee('更新競合')->assertSee('最新情報で編集し直す');
            self::assertSame('先行更新',$member->fresh()->canonical_name);
            self::assertSame($before+1,ReviewAction::count());
        });
    }

    public function test_alias_create_edit_duplicate_and_parent_revision(): void
    {
        $this->inTestTransaction(function (): void {
            $member = $this->makeMember('別名'.bin2hex(random_bytes(5)));
            $path = $this->path($member).'/aliases';
            $before = ReviewAction::count();
            $this->post($path,$this->aliasInput($member,'ＡＢＣ'))->assertRedirect(route('media.members.show',$member));
            $alias = MemberAlias::query()->where('member_id',$member->id)->firstOrFail();
            self::assertSame('abc',$alias->normalized_alias);
            self::assertSame(2,$member->fresh()->lock_version);
            $this->from($path.'/create')->post($path,$this->aliasInput($member,'abc'))->assertSessionHasErrors('alias');
            $this->from($path.'/create')->post($path,$this->aliasInput($member,'新規')+['normalized_alias'=>'tampered'])->assertSessionHasErrors('normalized_alias');
            $this->from($path.'/create')->post($path,$this->aliasInput($member,'新規',0))->assertSessionHasErrors('group_hint_id');
            $edit = $this->aliasInput($member,'ﾔﾏﾀﾞ',$this->group()->id);
            $this->patch($path.'/'.$alias->id,$edit)->assertRedirect(route('media.members.show',$member));
            self::assertSame('ヤマダ',$alias->fresh()->normalized_alias);
            self::assertSame($this->group()->id,$alias->fresh()->group_hint_id);
            self::assertSame(3,$member->fresh()->lock_version);
            $this->patch($path.'/'.$alias->id,$edit)->assertStatus(409);
            self::assertSame($before+4,ReviewAction::count());
            self::assertSame(1,MemberAlias::query()->where('member_id',$member->id)->count());
        });
    }

    public function test_alias_form_keeps_old_parent_version_after_validation(): void
    {
        $this->inTestTransaction(function (): void {
            $member = $this->makeMember('旧版'.bin2hex(random_bytes(5)));
            $service = app(MemberAliasService::class);
            $path = $this->path($member).'/aliases';
            $input = $this->aliasInput($member,'別名候補');
            $this->from($path.'/create')->post($path,array_replace($input,['alias'=>'']))->assertSessionHasErrors('alias');
            $service->updateMember($member->id,$this->input('先行更新')+['expected_lock_version'=>1]);
            $this->get($path.'/create')->assertOk()->assertSee('name="expected_lock_version" value="1"',false);
            $before = ReviewAction::count();
            $this->post($path,$input)->assertStatus(409);
            self::assertSame(2,$member->fresh()->lock_version);
            self::assertSame(0,MemberAlias::query()->where('member_id',$member->id)->count());
            self::assertSame($before,ReviewAction::count());
        });
    }

    public function test_same_names_alias_collisions_and_wrong_owner(): void
    {
        $this->inTestTransaction(function (): void {
            $name = '同名'.bin2hex(random_bytes(5));
            $a = $this->makeMember($name);
            $b = $this->makeMember($name);
            $aliasText = '共有'.bin2hex(random_bytes(5));
            $service = app(MemberAliasService::class);
            $alias = $service->createAlias($a->id,$this->aliasInput($a,$aliasText));
            $service->createAlias($b->id,$this->aliasInput($b,$aliasText,$this->group()->id));
            $this->get($this->url('/members?'.http_build_query(['q'=>$aliasText])))->assertOk()->assertSee(route('media.members.show',$a))->assertSee(route('media.members.show',$b));
            $this->get($this->path($a))->assertOk()->assertSee('同名・別名衝突候補')->assertSee('照合キー：'.$aliasText)->assertSee('ID '.$b->id);
            $wrong = $this->path($b).'/aliases/'.$alias->id;
            $before = ReviewAction::count();
            $this->get($wrong.'/edit')->assertNotFound();
            $this->patch($wrong,$this->aliasInput($b,'不正付替'))->assertNotFound();
            self::assertSame($before,ReviewAction::count());
            self::assertSame($a->id,$alias->fresh()->member_id);
        });
    }

    public function test_local_only_no_delete_and_no_direct_membership_write(): void
    {
        $this->inTestTransaction(function (): void {
            $member = $this->makeMember('制限'.bin2hex(random_bytes(5)));
            $alias = app(MemberAliasService::class)->createAlias($member->id,$this->aliasInput($member,'制限別名'));
            $path = $this->path($member);
            $before = ReviewAction::count();
            $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.10'])->withHeaders(['X-Forwarded-For'=>'127.0.0.1'])->get($this->url('/members'))->assertForbidden();
            $this->post($this->url('/members'),$this->input('拒否'))->assertForbidden();
            $this->patch($path.'/aliases/'.$alias->id,$this->aliasInput($member,'拒否'))->assertForbidden();
            $this->withServerVariables(['REMOTE_ADDR'=>'127.0.0.1'])->get('http://example.invalid/members')->assertForbidden();
            $this->delete($path)->assertStatus(405);
            $this->delete($path.'/aliases/'.$alias->id)->assertStatus(405);
            $this->post($path.'/memberships',[])->assertNotFound();
            self::assertSame($before,ReviewAction::count());
        });
    }
}
