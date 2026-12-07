<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\Group;
use App\Models\ReviewAction;
use App\Services\Media\GroupGenerationService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

final class SakamichiGroupGenerationServiceTest extends TestCase
{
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
            // Existing seed is repeatable, confined to this transaction.
            $this->seed(\Database\Seeders\SakamichiMasterSeeder::class);
            $test(new GroupGenerationService());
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
        return ['name' => '検証専用名称', 'color' => '#00B4A9', 'active_from' => '2027-01-01T00:00:00.123456',
            'active_to' => null, 'notes' => '検証用', 'reason' => 'テスト更新'];
    }

    private function generationInput(): array
    {
        return ['generation_code' => 'test_'.bin2hex(random_bytes(6)), 'label' => 'テスト期', 'sort_order' => 7, 'reason' => '検証用登録'];
    }

    private function rejected(callable $fn, string $field): void
    {
        try {
            $fn();
            self::fail('Expected validation failure: '.$field);
        } catch (ValidationException $e) {
            self::assertArrayHasKey($field, $e->errors());
        }
    }

    public function test_group_update_normalizes_jst_and_writes_audit(): void
    {
        $this->inTestTransaction(function (GroupGenerationService $service): void {
            $group = $this->group();
            $version = $service->version($group);
            $before = ReviewAction::count();
            $updated = $service->updateGroup($group->id, $this->groupInput() + ['expected_updated_at' => $version]);
            self::assertSame($group->id, $updated->id);
            self::assertSame('aoba', $updated->code);
            self::assertSame('検証専用名称', $updated->name);
            self::assertSame('2026-12-31 15:00:00.123456', $updated->getRawOriginal('active_from'));
            self::assertNull($updated->active_to);
            self::assertNotSame($version, $service->version($updated));
            self::assertSame($before + 1, ReviewAction::count());
            $audit = ReviewAction::query()->where('target_type', 'groups')->where('target_id', $group->id)->latest('id')->firstOrFail();
            self::assertSame('update', $audit->action);
            self::assertSame('local_admin', $audit->actor);
            self::assertSame('テスト更新', $audit->reason);
            self::assertSame($group->name, $audit->old_values['name']);
            self::assertSame($updated->name, $audit->new_values['name']);
            try {
                $service->updateGroup($group->id, $this->groupInput() + ['expected_updated_at' => $version]);
                self::fail('Expected conflict');
            } catch (ConflictHttpException $e) {
                self::assertSame(409, $e->getStatusCode());
            }
            self::assertSame($before + 1, ReviewAction::count());
            $service->updateGroup($group->id, $this->groupInput() + ['expected_updated_at' => $service->version($updated)]);
            self::assertSame($before + 1, ReviewAction::count());
        });
    }

    public function test_group_validation_rejects_duplicate_scope_changes_and_invalid_periods(): void
    {
        $this->inTestTransaction(function (GroupGenerationService $service): void {
            $group = $this->group();
            $before = ReviewAction::count();
            $input = $this->groupInput() + ['expected_updated_at' => $service->version($group)];
            $this->rejected(fn () => $service->createGroup($this->groupInput() + ['code' => 'aoba']), 'code');
            $this->rejected(fn () => $service->createGroup($this->groupInput() + ['code' => 'fifth']), 'code');
            $this->rejected(fn () => $service->updateGroup($group->id, $input + ['code' => 'nogi']), 'code');
            $this->rejected(fn () => $service->updateGroup($group->id, array_replace($input, ['active_to' => '2026-12-31T23:59'])), 'active_to');
            $this->rejected(fn () => $service->updateGroup($group->id, array_replace($input, ['active_from' => '2027-02-29T00:00'])), 'active_from');
            $this->rejected(fn () => $service->updateGroup($group->id, array_replace($input, ['color' => '#123'])), 'color');
            $this->rejected(fn () => $service->updateGroup($group->id, array_replace($input, ['reason' => ''])), 'reason');
            self::assertSame($before, ReviewAction::count());
            self::assertSame($group->getRawOriginal(), $group->fresh()->getRawOriginal());
        });
    }

    public function test_generation_create_edit_duplicate_and_stale_update(): void
    {
        $this->inTestTransaction(function (GroupGenerationService $service): void {
            $group = $this->group();
            $input = $this->generationInput();
            $before = ReviewAction::count();
            $generation = $service->createGeneration($group->id, $input);
            self::assertSame($group->id, $generation->group_id);
            self::assertSame($input['generation_code'], $generation->generation_code);
            self::assertSame(7, $generation->sort_order);
            self::assertSame($before + 1, ReviewAction::count());
            $this->rejected(fn () => $service->createGeneration($group->id, $input), 'generation_code');
            $second = $service->createGeneration($this->group('nogi')->id, $input);
            self::assertNotSame($generation->id, $second->id);
            $version = $service->version($generation);
            $edit = ['label' => '修正期', 'sort_order' => 8, 'reason' => '表記修正', 'expected_updated_at' => $version];
            $updated = $service->updateGeneration($group->id, $generation->id, $edit);
            self::assertSame('修正期', $updated->label);
            self::assertSame(8, $updated->sort_order);
            self::assertNotSame($version, $service->version($updated));
            self::assertSame($before + 3, ReviewAction::count());
            $audit = ReviewAction::query()->where('target_type', 'generations')->where('target_id', $generation->id)->latest('id')->firstOrFail();
            self::assertSame('テスト期', $audit->old_values['label']);
            self::assertSame('修正期', $audit->new_values['label']);
            try {
                $service->updateGeneration($group->id, $generation->id, $edit);
                self::fail('Expected conflict');
            } catch (ConflictHttpException $e) {
                self::assertSame(409, $e->getStatusCode());
            }
            self::assertSame($before + 3, ReviewAction::count());
        });
    }

    public function test_generation_validation_and_wrong_group_do_not_write(): void
    {
        $this->inTestTransaction(function (GroupGenerationService $service): void {
            $group = $this->group();
            $generation = $service->createGeneration($group->id, $this->generationInput());
            $before = ReviewAction::count();
            $edit = ['label' => '修正期', 'sort_order' => 8, 'reason' => '検証', 'expected_updated_at' => $service->version($generation)];
            $this->rejected(fn () => $service->updateGeneration($group->id, $generation->id, $edit + ['group_id' => $this->group('nogi')->id]), 'group_id');
            $this->rejected(fn () => $service->updateGeneration($group->id, $generation->id, $edit + ['generation_code' => 'other']), 'generation_code');
            $this->rejected(fn () => $service->updateGeneration($group->id, $generation->id, array_replace($edit, ['sort_order' => 65536])), 'sort_order');
            try {
                $service->updateGeneration($this->group('nogi')->id, $generation->id, $edit);
                self::fail('Expected not found');
            } catch (ModelNotFoundException $e) {
                self::assertSame(Generation::class, $e->getModel());
            }
            self::assertSame($before, ReviewAction::count());
            self::assertSame($generation->getRawOriginal(), $generation->fresh()->getRawOriginal());
        });
    }
}
