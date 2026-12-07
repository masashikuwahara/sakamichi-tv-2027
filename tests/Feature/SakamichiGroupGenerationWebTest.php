<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\Group;
use App\Models\ReviewAction;
use App\Services\Media\GroupGenerationService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SakamichiGroupGenerationWebTest extends TestCase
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
        } finally {
            DB::rollBack();
        }
    }

    private function group(string $code = 'aoba'): Group
    {
        return Group::query()->where('code', $code)->firstOrFail();
    }

    private function groupInput(): array
    {
        return ['name'=>'Web検証専用', 'color'=>'#123ABC', 'active_from'=>'2027-01-01T00:00:00.123456', 'active_to'=>null, 'notes'=>'<script>test</script>', 'reason'=>'Web検証'];
    }

    private function generationInput(Group $group): array
    {
        return ['group_id'=>$group->id, 'generation_code'=>'web_'.bin2hex(random_bytes(5)), 'label'=>'Web検証期', 'sort_order'=>15, 'reason'=>'登録検証'];
    }

    private function url(string $path): string
    {
        return 'http://localhost'.$path;
    }

    public function test_lists_details_filters_and_forms_render(): void
    {
        $this->inTestTransaction(function (): void {
            $group = $this->group();
            $data = $this->generationInput($group);
            $generation = app(GroupGenerationService::class)->createGeneration($group->id, array_diff_key($data, ['group_id'=>true]));
            $this->get($this->url('/groups?sort=name&per_page=20'))->assertOk()->assertSee('グループ管理')->assertSee($group->name)->assertSee('期別件数');
            $this->get($this->url('/groups/'.$group->id))->assertOk()->assertSee($group->name);
            $this->get($this->url('/groups/'.$group->id.'/edit'))->assertOk()->assertSee('expected_updated_at', false)->assertSee($group->getRawOriginal('updated_at'))->assertSee('name="_token"', false);
            $this->get($this->url('/groups/create'))->assertOk()->assertSee('復元対象はありません');
            $this->get($this->url('/generations?group_id='.$group->id.'&sort=label&per_page=20'))->assertOk()->assertSee($generation->label);
            $this->get($this->url('/generations?group_id='.$this->group('nogi')->id))->assertOk()->assertDontSee($generation->label);
            $this->get($this->url('/generations/'.$generation->id))->assertOk()->assertSee($generation->generation_code);
            $this->get($this->url('/generations/create?group_id='.$group->id))->assertOk()->assertSee('期別登録')->assertSee('name="_token"', false);
            $this->get($this->url('/generations/'.$generation->id.'/edit'))->assertOk()->assertSee('変更不可')->assertSee($generation->getRawOriginal('updated_at'));
        });
    }

    public function test_group_update_redirects_preserves_microseconds_and_audits(): void
    {
        $this->inTestTransaction(function (): void {
            $group = $this->group();
            $auditCount = ReviewAction::count();
            $this->post($this->url('/groups/'.$group->id), $this->groupInput() + ['_method'=>'PATCH', 'expected_updated_at'=>$group->getRawOriginal('updated_at')])
                ->assertRedirect(route('media.groups.show', $group))->assertSessionHas('status');
            $fresh = $group->fresh();
            self::assertSame('Web検証専用', $fresh->name);
            self::assertSame('2026-12-31 15:00:00.123456', $fresh->getRawOriginal('active_from'));
            self::assertSame($auditCount+1, ReviewAction::count());
            $this->get($this->url('/groups/'.$group->id))->assertOk()->assertSee('<script>test</script>')->assertDontSee('<script>test</script>', false);
            $this->get($this->url('/groups/'.$group->id.'/edit'))->assertOk()->assertSee('2027-01-01T00:00:00.123456');
        });
    }

    public function test_group_validation_conflict_and_old_version_are_safe(): void
    {
        $this->inTestTransaction(function (): void {
            $group = $this->group();
            $path = $this->url('/groups/'.$group->id);
            $old = $group->getRawOriginal('updated_at');
            $auditCount = ReviewAction::count();
            $input = $this->groupInput() + ['expected_updated_at'=>$old];
            $this->from($path.'/edit')->patch($path, array_replace($input, ['active_from'=>'2027-02-29T00:00']))->assertRedirect($path.'/edit')->assertSessionHasErrors('active_from');
            $this->from($path.'/edit')->patch($path, $input + ['code'=>'nogi'])->assertSessionHasErrors('code');
            self::assertSame($auditCount, ReviewAction::count());
            // Another valid edit occurs after the rejected request; the redisplayed form must keep the old token.
            $updated = app(GroupGenerationService::class)->updateGroup($group->id, $input);
            $this->get($path.'/edit')->assertOk()->assertSee($old)->assertDontSee($updated->getRawOriginal('updated_at'));
            $this->patch($path, array_replace($input, ['name'=>'上書き禁止']))->assertStatus(409)->assertSee('更新競合')->assertSee('最新情報で編集し直す');
            self::assertSame('Web検証専用', $group->fresh()->name);
            self::assertSame($auditCount+1, ReviewAction::count());
        });
    }

    public function test_group_restore_only_when_missing(): void
    {
        $this->inTestTransaction(function (): void {
            $group = $this->group();
            $path = $this->url('/groups');
            $auditCount = ReviewAction::count();
            $this->from($path.'/create')->post($path, $this->groupInput()+['code'=>'fifth'])->assertSessionHasErrors('code');
            $this->from($path.'/create')->post($path, $this->groupInput()+['code'=>'aoba'])->assertSessionHasErrors('code');
            self::assertSame($auditCount, ReviewAction::count());
            // Simulate missing supported code without deleting FK-referenced rows; transaction rolls back.
            DB::table('groups')->where('id', $group->id)->update(['code'=>'web_'.bin2hex(random_bytes(5))]);
            $this->get($path.'/create')->assertOk()->assertSee('復元対象コード');
            $this->post($path, $this->groupInput()+['code'=>'aoba'])->assertRedirect();
            $restored = $this->group();
            self::assertNotSame($group->id, $restored->id);
            self::assertSame($auditCount+1, ReviewAction::count());
            $this->get($path.'/'.$group->id)->assertNotFound();
        });
    }

    public function test_generation_create_edit_duplicate_and_conflict(): void
    {
        $this->inTestTransaction(function (): void {
            $group = $this->group();
            $input = $this->generationInput($group);
            $path = $this->url('/generations');
            $auditCount = ReviewAction::count();
            $this->post($path, $input)->assertRedirect();
            $generation = Generation::query()->where('group_id', $group->id)->where('generation_code', $input['generation_code'])->firstOrFail();
            $this->from($path.'/create')->post($path, $input)->assertSessionHasErrors('generation_code');
            $edit = ['label'=>'Web修正期', 'sort_order'=>16, 'reason'=>'修正検証', 'expected_updated_at'=>$generation->getRawOriginal('updated_at')];
            $update = $path.'/'.$generation->id;
            $this->from($update.'/edit')->patch($update, $edit+['group_id'=>$this->group('nogi')->id])->assertSessionHasErrors('group_id');
            $this->from($update.'/edit')->patch($update, $edit+['generation_code'=>'other'])->assertSessionHasErrors('generation_code');
            $this->patch($update, $edit)->assertRedirect(route('media.generations.show', $generation));
            $this->patch($update, $edit)->assertStatus(409);
            self::assertSame('Web修正期', $generation->fresh()->label);
            self::assertSame($group->id, $generation->fresh()->group_id);
            self::assertSame($auditCount+2, ReviewAction::count());
        });
    }

    public function test_local_only_and_no_delete_routes(): void
    {
        $this->inTestTransaction(function (): void {
            $group = $this->group();
            $auditCount = ReviewAction::count();
            $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.10'])->withHeaders(['X-Forwarded-For'=>'127.0.0.1'])->get($this->url('/groups'))->assertForbidden();
            $this->patch($this->url('/groups/'.$group->id), $this->groupInput()+['expected_updated_at'=>$group->getRawOriginal('updated_at')])->assertForbidden();
            $this->post($this->url('/generations'), $this->generationInput($group))->assertForbidden();
            $this->withServerVariables(['REMOTE_ADDR'=>'127.0.0.1'])->get('http://example.invalid/generations')->assertForbidden();
            $this->delete($this->url('/groups/'.$group->id))->assertStatus(405);
            $this->delete($this->url('/generations/1'))->assertStatus(405);
            self::assertSame($auditCount, ReviewAction::count());
        });
    }
}
