<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Member;
use App\Models\MemberAlias;
use App\Models\ReviewAction;
use App\Services\Media\MemberAliasService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

final class SakamichiMemberAliasServiceTest extends TestCase
{
    private function inTestTransaction(callable $test): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mysql', config('database.default'));
        self::assertSame('sakamichi_tv_2027_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        self::assertSame('UTC', config('app.timezone'));
        self::assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        DB::beginTransaction();
        try {
            $this->seed(\Database\Seeders\SakamichiMasterSeeder::class);
            $test(new MemberAliasService());
        } finally {
            DB::rollBack();
        }
    }

    private function memberInput(): array
    {
        return ['canonical_name' => '検証専用'.bin2hex(random_bytes(5)), 'name_kana' => 'けんしょう',
            'notes' => null, 'reason' => '検証登録'];
    }

    private function aliasInput(int $version, string $alias, ?int $hint = null): array
    {
        return ['alias' => $alias, 'group_hint_id' => $hint, 'expected_lock_version' => $version, 'reason' => '別名検証'];
    }

    private function rejected(callable $fn, string $field): void
    {
        try {
            $fn();
            self::fail('Expected validation error: '.$field);
        } catch (ValidationException $e) {
            self::assertArrayHasKey($field, $e->errors());
        }
    }

    private function conflict(callable $fn): void
    {
        try {
            $fn();
            self::fail('Expected conflict');
        } catch (ConflictHttpException $e) {
            self::assertSame(409, $e->getStatusCode());
        }
    }

    public function test_member_create_update_audit_and_stale_version(): void
    {
        $this->inTestTransaction(function (MemberAliasService $service): void {
            $before = ReviewAction::count();
            $input = $this->memberInput();
            $member = $service->createMember($input);
            self::assertSame(1, $service->version($member));
            self::assertSame($input['canonical_name'], $member->canonical_name);
            $audit = ReviewAction::where('target_type', 'members')->where('target_id', $member->id)->latest('id')->firstOrFail();
            self::assertSame('create', $audit->action);
            self::assertNull($audit->old_values);
            self::assertSame($member->canonical_name, $audit->new_values['canonical_name']);
            $edit = array_replace($input, ['name_kana' => null, 'notes' => '更新済み', 'reason' => '修正', 'expected_lock_version' => 1]);
            $updated = $service->updateMember($member->id, $edit);
            self::assertSame(2, $updated->lock_version);
            self::assertNull($updated->name_kana);
            self::assertSame('更新済み', $updated->notes);
            $audit = ReviewAction::where('target_type', 'members')->where('target_id', $member->id)->latest('id')->firstOrFail();
            self::assertSame('update', $audit->action);
            self::assertSame('local_admin', $audit->actor);
            self::assertSame('修正', $audit->reason);
            self::assertSame('けんしょう', $audit->old_values['name_kana']);
            self::assertSame(2, (int) $audit->new_values['lock_version']);
            $this->conflict(fn () => $service->updateMember($member->id, $edit));
            $same = $service->updateMember($member->id, array_replace($edit, ['expected_lock_version' => 2]));
            self::assertSame(2, $same->lock_version);
            self::assertSame($before + 2, ReviewAction::count());
        });
    }

    public function test_same_names_and_cross_member_alias_collisions_remain_candidates(): void
    {
        $this->inTestTransaction(function (MemberAliasService $service): void {
            $input = $this->memberInput();
            $a = $service->createMember($input);
            $b = $service->createMember($input);
            self::assertNotSame($a->id, $b->id);
            self::assertSame([$a->id, $b->id], $service->candidateMemberIds($input['canonical_name']));
            $name = 'ＡＢ'.bin2hex(random_bytes(5));
            $service->createAlias($a->id, $this->aliasInput(1, $name));
            $group = Group::where('code', 'nogi')->firstOrFail();
            $service->createAlias($b->id, $this->aliasInput(1, $name, $group->id));
            self::assertSame([$a->id, $b->id], $service->candidateMemberIds($name));
            self::assertSame([], $service->candidateMemberIds('未登録'.bin2hex(random_bytes(8))));
            self::assertContains($a->id, $service->candidateMemberIds('けんしょう'));
        });
    }

    public function test_alias_create_edit_duplicate_scope_and_parent_revision(): void
    {
        $this->inTestTransaction(function (MemberAliasService $service): void {
            $member = $service->createMember($this->memberInput());
            $before = ReviewAction::count();
            $alias = $service->createAlias($member->id, $this->aliasInput(1, ' ＡＢ　ﾊﾟ '));
            self::assertSame('ＡＢ　ﾊﾟ', $alias->alias);
            self::assertSame('abパ', $alias->normalized_alias);
            self::assertNull($alias->group_hint_id);
            self::assertSame(2, $member->fresh()->lock_version);
            $this->rejected(fn () => $service->createAlias($member->id, $this->aliasInput(2, 'abパ')), 'alias');
            $group = Group::where('code', 'aoba')->firstOrFail();
            $second = $service->createAlias($member->id, $this->aliasInput(2, 'abパ', $group->id));
            self::assertNotSame($alias->id, $second->id);
            self::assertSame(3, $member->fresh()->lock_version);
            $this->conflict(fn () => $service->updateAlias($member->id, $alias->id, $this->aliasInput(2, '変更')));
            $this->rejected(fn () => $service->updateAlias($member->id, $alias->id, $this->aliasInput(3, 'abパ', $group->id)), 'alias');
            $changed = $service->updateAlias($member->id, $alias->id, $this->aliasInput(3, '新別名'));
            self::assertSame('新別名', $changed->normalized_alias);
            self::assertSame(4, $member->fresh()->lock_version);
            $audit = ReviewAction::where('target_type', 'member_aliases')->where('target_id', $alias->id)->latest('id')->firstOrFail();
            self::assertSame('update', $audit->action);
            self::assertSame('abパ', $audit->old_values['normalized_alias']);
            self::assertSame('新別名', $audit->new_values['normalized_alias']);
            self::assertSame($before + 6, ReviewAction::count());
            $service->updateAlias($member->id, $alias->id, $this->aliasInput(4, '新別名'));
            self::assertSame(4, $member->fresh()->lock_version);
            self::assertSame($before + 6, ReviewAction::count());
            $this->conflict(fn () => $service->updateMember($member->id, $this->memberInput() + ['expected_lock_version' => 3]));
        });
    }

    public function test_invalid_inputs_and_wrong_owner_do_not_write(): void
    {
        $this->inTestTransaction(function (MemberAliasService $service): void {
            $input = $this->memberInput();
            $a = $service->createMember($input);
            $b = $service->createMember($input);
            $alias = $service->createAlias($a->id, $this->aliasInput(1, '別名'));
            $before = ReviewAction::count();
            $count = Member::count();
            $aliasCount = MemberAlias::count();
            $this->rejected(fn () => $service->createMember(array_replace($input, ['canonical_name' => '　'])), 'canonical_name');
            $this->rejected(fn () => $service->createMember($input + ['lock_version' => 7]), 'lock_version');
            $this->rejected(fn () => $service->createMember($input + ['group_id' => 1]), 'group_id');
            $this->rejected(fn () => $service->createMember(array_replace($input, ['reason' => '　'])), 'reason');
            $this->rejected(fn () => $service->createAlias($a->id, $this->aliasInput(2, '別名') + ['normalized_alias' => 'fake']), 'normalized_alias');
            $this->rejected(fn () => $service->createAlias($a->id, $this->aliasInput(2, '別名') + ['member_id' => $b->id]), 'member_id');
            $this->rejected(fn () => $service->createAlias($a->id, $this->aliasInput(2, str_repeat('あ', 101))), 'alias');
            $this->rejected(fn () => $service->createAlias($a->id, $this->aliasInput(2, '別名', (int) Group::max('id') + 1)), 'group_hint_id');
            try {
                $service->updateAlias($b->id, $alias->id, $this->aliasInput(1, '変更'));
                self::fail('Expected not found');
            } catch (ModelNotFoundException $e) {
                self::assertSame(MemberAlias::class, $e->getModel());
            }
            self::assertSame($before, ReviewAction::count());
            self::assertSame($count, Member::count());
            self::assertSame($aliasCount, MemberAlias::count());
            self::assertSame(2, $a->fresh()->lock_version);
            self::assertSame(1, $b->fresh()->lock_version);
            self::assertSame('別名', $alias->fresh()->alias);
        });
    }

    public function test_audit_failure_rolls_back_alias_parent_and_partial_audit(): void
    {
        $this->inTestTransaction(function (MemberAliasService $service): void {
            $member = $service->createMember($this->memberInput());
            $before = ReviewAction::count();
            $count = MemberAlias::count();
            $dispatcher = ReviewAction::getEventDispatcher();
            // Clone dispatcher to avoid leaving an injected listener in the application.
            ReviewAction::setEventDispatcher(clone $dispatcher);
            ReviewAction::creating(function (ReviewAction $audit): void {
                if ($audit->target_type === 'members' && $audit->action === 'update') {
                    throw new RuntimeException('injected audit failure');
                }
            });
            try {
                $service->createAlias($member->id, $this->aliasInput(1, '失敗検証'));
                self::fail('Expected injected failure');
            } catch (RuntimeException $e) {
                self::assertSame('injected audit failure', $e->getMessage());
            } finally {
                ReviewAction::setEventDispatcher($dispatcher);
            }
            self::assertSame($before, ReviewAction::count());
            self::assertSame($count, MemberAlias::count());
            self::assertSame(1, $member->fresh()->lock_version);
        });
    }
}
