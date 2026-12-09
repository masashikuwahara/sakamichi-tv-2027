<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\{Appearance, Episode, EvidenceItem, Generation, Group, Member, MemberMembership, Program, ReviewAction};
use App\Services\Media\{MemberAliasService, MembershipService};
use App\Services\Media\Rules\MembershipAtAirTime;
use App\Support\MembershipPeriod;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

final class SakamichiMembershipServiceTest extends TestCase
{
    private function runInTestDb(callable $fn): void
    {
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mysql', config('database.default'));
        self::assertSame('sakamichi_tv_2027_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        self::assertSame('UTC', config('app.timezone'));
        self::assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS tz')->tz);
        DB::beginTransaction();
        try {
            $this->seed(\Database\Seeders\SakamichiMasterSeeder::class);
            $fn(new MembershipService(), new MembershipAtAirTime());
        } finally { DB::rollBack(); }
    }

    private function member(): Member
    {
        return (new MemberAliasService())->createMember(['canonical_name' => '所属検証'.bin2hex(random_bytes(5)), 'name_kana' => null, 'notes' => null, 'reason' => '検証']);
    }

    private function group(string $code = 'aoba'): Group { return Group::where('code', $code)->firstOrFail(); }

    private function evidence(MembershipService $s, string $class = 'group_official'): EvidenceItem
    {
        return $s->createEvidence(['url' => 'https://example.invalid/membership/'.bin2hex(random_bytes(5)), 'source_class' => $class,
            'excerpt_or_note' => 'テスト専用の所属期間根拠', 'published_at' => '2026-12-31T23:59', 'reason' => '根拠検証']);
    }

    private function input(int $version, int $group, ?int $evidence, array $overrides = []): array
    {
        return array_replace(['expected_lock_version' => $version, 'group_id' => $group, 'generation_id' => null,
            'started_at' => '2027-01-01T00:00', 'ended_at' => null, 'verification_status' => 'verified', 'evidence_item_id' => $evidence,
            'reason' => '所属検証'], $overrides);
    }

    private function moveInput(int $parentVersion, int $rowVersion, int $group, int $evidence, array $overrides = []): array
    {
        return array_replace(['expected_lock_version' => $parentVersion, 'expected_membership_lock_version' => $rowVersion,
            'group_id' => $group, 'generation_id' => null, 'effective_at' => '2027-07-01T00:00:00.123456',
            'ending_evidence_item_id' => $evidence, 'evidence_item_id' => $evidence, 'reason' => '移籍検証'], $overrides);
    }

    private function reject(callable $fn, string $field): void
    {
        try { $fn(); self::fail('Expected validation: '.$field); }
        catch (ValidationException $e) { self::assertArrayHasKey($field, $e->errors()); }
    }

    private function conflict(callable $fn): void
    {
        try { $fn(); self::fail('Expected conflict'); }
        catch (ConflictHttpException $e) { self::assertSame(409, $e->getStatusCode()); }
    }

    public function test_create_evidence_membership_audit_and_noop_edit(): void
    {
        $this->runInTestDb(function (MembershipService $s, MembershipAtAirTime $r): void {
            $m = $this->member(); $g = $this->group(); $e = $this->evidence($s);
            self::assertSame('membership', $e->evidence_kind->value);
            self::assertSame('2026-12-31 14:59:00.000000', $e->published_at->format('Y-m-d H:i:s.u'));
            self::assertSame('create', ReviewAction::where('target_type', 'evidence_items')->where('target_id', $e->id)->firstOrFail()->action);
            $before = ReviewAction::count();
            $input = $this->input(1, $g->id, $e->id);
            $preview = $s->preview($m->id, 'create', null, $input);
            self::assertTrue($preview['can_save']); self::assertSame([], $preview['before']);
            self::assertSame(0, MemberMembership::where('member_id', $m->id)->count());
            self::assertSame($before, ReviewAction::count());
            $row = $s->createMembership($m->id, $input);
            self::assertSame(1, $row->lock_version); self::assertSame(2, $m->fresh()->lock_version);
            self::assertSame('2026-12-31 15:00:00.000000', $row->started_at->format('Y-m-d H:i:s.u'));
            self::assertSame($row->id, $r->resolve($m->id, '2027-01-01T00:00')['membership']->id);
            self::assertSame($before + 2, ReviewAction::count());
            $edit = array_replace($input, ['expected_lock_version' => 2, 'expected_membership_lock_version' => 1]);
            $s->updateMembership($m->id, $row->id, $edit);
            self::assertSame($before + 2, ReviewAction::count()); self::assertSame(2, $m->fresh()->lock_version);
            $changed = $s->updateMembership($m->id, $row->id, array_replace($edit, ['ended_at' => '2027-06-01T00:00']));
            self::assertSame(2, $changed->lock_version); self::assertSame(3, $m->fresh()->lock_version);
            $audit = ReviewAction::where('target_type', 'member_memberships')->where('target_id', $row->id)->latest('id')->firstOrFail();
            self::assertNull($audit->old_values['ended_at']); self::assertSame('2027-05-31 15:00:00.000000', $audit->new_values['ended_at']);
            self::assertSame('local_admin', $audit->actor); self::assertSame('所属検証', $audit->reason);
            self::assertSame('none', $r->resolve($m->id, '2027-06-01T00:00')['status']);
            $this->conflict(fn () => $s->updateMembership($m->id, $row->id, $edit));
            $this->conflict(fn () => $s->updateMembership($m->id, $row->id, array_replace($edit, ['expected_lock_version' => 3])));
        });
    }

    public function test_verified_overlap_pending_and_internal_gaps(): void
    {
        $this->runInTestDb(function (MembershipService $s, MembershipAtAirTime $r): void {
            $m = $this->member(); $g = $this->group(); $other = $this->group('nogi'); $e = $this->evidence($s);
            $a = $s->createMembership($m->id, $this->input(1, $g->id, $e->id, ['ended_at' => '2027-04-01T00:00']));
            $this->reject(fn () => $s->createMembership($m->id, $this->input(2, $other->id, $e->id, ['started_at' => '2027-03-31T23:59:59.999999'])), 'started_at');
            $pending = $s->createMembership($m->id, $this->input(2, $other->id, null, ['verification_status' => 'pending']));
            self::assertSame($a->id, $r->resolve($m->id, '2027-02-01T00:00')['membership']->id);
            self::assertSame('none', $r->resolve($m->id, '2027-04-01T00:00')['status']);
            $input = $this->input(3, $other->id, $e->id, ['started_at' => '2027-05-01T00:00']);
            $preview = $s->preview($m->id, 'create', null, $input);
            self::assertSame([['from_utc' => '2027-03-31 15:00:00.000000', 'to_utc' => '2027-04-30 15:00:00.000000']], $preview['verified_gaps']);
            $b = $s->createMembership($m->id, $input);
            self::assertSame($b->id, $r->resolve($m->id, '2027-05-01T00:00')['membership']->id);
            $this->reject(fn () => $s->updateMembership($m->id, $pending->id, $this->input(4, $other->id, $e->id, ['expected_membership_lock_version' => 1])), 'started_at');
            // Direct DB fixture deliberately bypasses Service to ensure resolver fails closed on legacy overlap.
            $duplicate = MemberMembership::create(['member_id' => $m->id, 'group_id' => $g->id, 'generation_id' => null,
                'started_at' => MembershipPeriod::utc('2027-05-01T00:00'), 'ended_at' => null, 'verification_status' => 'verified', 'evidence_item_id' => $e->id]);
            $resolved = $r->resolve($m->id, '2027-05-01T00:00');
            self::assertSame('ambiguous', $resolved['status']); self::assertNull($resolved['membership']);
            self::assertSame([$b->id, $duplicate->id], $resolved['candidate_ids']);
        });
    }

    public function test_transfer_and_graduation_boundaries_preserve_identity(): void
    {
        $this->runInTestDb(function (MembershipService $s, MembershipAtAirTime $r): void {
            $m = $this->member(); $aoba = $this->group(); $nogi = $this->group('nogi'); $e = $this->evidence($s);
            $old = $s->createMembership($m->id, $this->input(1, $aoba->id, $e->id));
            $before = ReviewAction::count(); $input = $this->moveInput(2, 1, $nogi->id, $e->id);
            $preview = $s->preview($m->id, 'transfer', $old->id, $input);
            self::assertTrue($preview['can_save']); self::assertSame([], $preview['verified_gaps']);
            self::assertNull($old->fresh()->ended_at); self::assertSame($before, ReviewAction::count());
            $result = $s->transfer($m->id, $old->id, $input); $next = $result['next'];
            self::assertSame($old->id, $result['previous']->id); self::assertSame($m->id, $next->member_id);
            self::assertSame($aoba->id, $old->fresh()->group_id); self::assertSame($nogi->id, $next->group_id);
            self::assertSame('2027-06-30 15:00:00.123456', $old->fresh()->ended_at->format('Y-m-d H:i:s.u'));
            self::assertSame($old->id, $r->resolve($m->id, '2027-07-01T00:00:00.123455')['membership']->id);
            self::assertSame($next->id, $r->resolve($m->id, '2027-07-01T00:00:00.123456')['membership']->id);
            self::assertSame(3, $m->fresh()->lock_version); self::assertSame($before + 3, ReviewAction::count());
            $graduated = $s->graduate($m->id, $next->id, ['expected_lock_version' => 3, 'expected_membership_lock_version' => 1,
                'effective_at' => '2027-12-01T00:00', 'ending_evidence_item_id' => $e->id, 'reason' => '卒業検証']);
            self::assertSame(2, $graduated->lock_version); self::assertSame(4, $m->fresh()->lock_version);
            self::assertSame('none', $r->resolve($m->id, '2027-12-01T00:00')['status']);
            self::assertSame($next->id, $r->resolve($m->id, '2027-11-30T23:59:59.999999')['membership']->id);
            self::assertSame(2, MemberMembership::where('member_id', $m->id)->count());
            self::assertSame($before + 5, ReviewAction::count());
        });
    }

    public function test_invalid_evidence_generation_owner_dates_and_transfer_are_rejected(): void
    {
        $this->runInTestDb(function (MembershipService $s): void {
            $m = $this->member(); $other = $this->member(); $aoba = $this->group(); $nogi = $this->group('nogi');
            $e = $this->evidence($s); $unofficial = $this->evidence($s, 'other');
            $gen = Generation::create(['group_id' => $nogi->id, 'generation_code' => 'test'.bin2hex(random_bytes(4)), 'label' => '検証期', 'sort_order' => 1]);
            $before = ReviewAction::count(); $valid = $this->input(1, $aoba->id, $e->id);
            $this->reject(fn () => $s->createMembership($m->id, array_replace($valid, ['evidence_item_id' => null])), 'evidence_item_id');
            $this->reject(fn () => $s->createMembership($m->id, array_replace($valid, ['evidence_item_id' => $unofficial->id])), 'evidence_item_id');
            $this->reject(fn () => $s->createMembership($m->id, array_replace($valid, ['generation_id' => $gen->id])), 'generation_id');
            $this->reject(fn () => $s->createMembership($m->id, array_replace($valid, ['started_at' => '2027-02-30T00:00'])), 'started_at');
            $this->reject(fn () => $s->createMembership($m->id, array_replace($valid, ['ended_at' => '2027-01-01T00:00'])), 'ended_at');
            $this->reject(fn () => $s->createMembership($m->id, $valid + ['member_id' => $other->id]), 'member_id');
            $this->reject(fn () => $s->createEvidence(['url' => 'file:///test', 'source_class' => 'group_official', 'excerpt_or_note' => 'test', 'published_at' => null, 'reason' => 'test']), 'url');
            self::assertSame($before, ReviewAction::count()); self::assertSame(1, $m->fresh()->lock_version);
            $row = $s->createMembership($m->id, $valid);
            $this->reject(fn () => $s->transfer($m->id, $row->id, $this->moveInput(2, 1, $aoba->id, $e->id)), 'group_id');
            $this->reject(fn () => $s->transfer($m->id, $row->id, $this->moveInput(2, 1, $nogi->id, $e->id, ['effective_at' => '2027-01-01T00:00'])), 'ended_at');
            try { $s->updateMembership($other->id, $row->id, $this->input(1, $aoba->id, $e->id, ['expected_membership_lock_version' => 1])); self::fail('Expected wrong owner'); }
            catch (ModelNotFoundException $ex) { self::assertSame(MemberMembership::class, $ex->getModel()); }
            self::assertSame($before + 2, ReviewAction::count()); self::assertNull($row->fresh()->ended_at);
        });
    }

    public function test_appearance_impact_preview_blocks_attribution_change_but_allows_later_graduation(): void
    {
        $this->runInTestDb(function (MembershipService $s): void {
            $m = $this->member(); $g = $this->group(); $e = $this->evidence($s);
            $row = $s->createMembership($m->id, $this->input(1, $g->id, $e->id));
            $p = Program::create(['canonical_name' => '検証番組']);
            $first = EvidenceItem::create(['url' => 'https://example.invalid/air', 'source_class' => 'broadcaster', 'evidence_kind' => 'first_air', 'observed_at' => '2027-06-01 00:00:00.000000']);
            $ep = Episode::create(['program_id' => $p->id, 'logical_episode_key' => hash('sha256', random_bytes(16)), 'first_tv_aired_at' => MembershipPeriod::utc('2027-06-01T00:00'), 'first_tv_verification' => 'confirmed', 'first_tv_evidence_item_id' => $first->id]);
            $a = Appearance::create(['episode_id' => $ep->id, 'member_id' => $m->id, 'member_membership_id' => $row->id, 'appearance_type' => 'guest', 'verification_status' => 'confirmed', 'content_basis' => 'studio', 'approved_at' => '2027-06-01 01:00:00.000000']);
            $before = ReviewAction::count();
            $move = $this->moveInput(2, 1, $this->group('nogi')->id, $e->id, ['effective_at' => '2027-06-01T00:00']);
            $preview = $s->preview($m->id, 'transfer', $row->id, $move);
            self::assertFalse($preview['can_save']); self::assertSame([$a->id], $preview['affected_appearance_ids']); self::assertSame(1, $preview['affected_appearance_count']);
            $this->reject(fn () => $s->transfer($m->id, $row->id, $move), 'membership');
            self::assertSame($before, ReviewAction::count()); self::assertSame(2, $m->fresh()->lock_version);
            self::assertSame($row->id, $a->fresh()->member_membership_id); self::assertNull($row->fresh()->ended_at);
            $close = ['expected_lock_version' => 2, 'expected_membership_lock_version' => 1, 'effective_at' => '2027-06-01T00:00:00.000001', 'ending_evidence_item_id' => $e->id, 'reason' => '卒業'];
            self::assertTrue($s->preview($m->id, 'graduate', $row->id, $close)['can_save']);
            $s->graduate($m->id, $row->id, $close);
            self::assertSame($row->id, $a->fresh()->member_membership_id); self::assertSame('active', $a->fresh()->lifecycle_status->value);
        });
    }

    public function test_unknown_first_air_blocks_verified_change_but_revoked_does_not(): void
    {
        $this->runInTestDb(function (MembershipService $s): void {
            $m = $this->member(); $g = $this->group(); $e = $this->evidence($s);
            $row = $s->createMembership($m->id, $this->input(1, $g->id, $e->id));
            $p = Program::create(['canonical_name' => '検証番組']);
            $ep = Episode::create(['program_id' => $p->id, 'logical_episode_key' => hash('sha256', random_bytes(16))]);
            $a = Appearance::create(['episode_id' => $ep->id, 'member_id' => $m->id, 'member_membership_id' => $row->id,
                'appearance_type' => 'guest', 'verification_status' => 'confirmed', 'content_basis' => 'studio', 'approved_at' => '2027-06-01 01:00:00.000000']);
            $input = ['expected_lock_version' => 2, 'expected_membership_lock_version' => 1, 'effective_at' => '2027-12-01T00:00',
                'ending_evidence_item_id' => $e->id, 'reason' => '卒業'];
            $report = $s->preview($m->id, 'graduate', $row->id, $input);
            self::assertSame([$a->id], $report['affected_appearance_ids']);
            $this->reject(fn () => $s->graduate($m->id, $row->id, $input), 'membership');
            // Test fixture only; future AppearanceMutationService will handle actual revocation.
            $a->lifecycle_status = 'revoked'; $a->saveOrFail();
            self::assertTrue($s->preview($m->id, 'graduate', $row->id, $input)['can_save']);
            $s->graduate($m->id, $row->id, $input);
            self::assertSame('revoked', $a->fresh()->lifecycle_status->value);
            self::assertSame($row->id, $a->fresh()->member_membership_id);
        });
    }

    public function test_transfer_rolls_back_old_and_new_membership_parent_and_audits(): void
    {
        $this->runInTestDb(function (MembershipService $s): void {
            $m = $this->member(); $g = $this->group(); $e = $this->evidence($s);
            $row = $s->createMembership($m->id, $this->input(1, $g->id, $e->id));
            $before = ReviewAction::count(); $dispatcher = ReviewAction::getEventDispatcher();
            ReviewAction::setEventDispatcher(clone $dispatcher);
            ReviewAction::creating(function (ReviewAction $audit): void {
                if ($audit->target_type === 'members' && $audit->action === 'update') { throw new RuntimeException('injected membership audit failure'); }
            });
            try { $s->transfer($m->id, $row->id, $this->moveInput(2, 1, $this->group('nogi')->id, $e->id)); self::fail('Expected injected failure'); }
            catch (RuntimeException $ex) { self::assertSame('injected membership audit failure', $ex->getMessage()); }
            finally { ReviewAction::setEventDispatcher($dispatcher); }
            self::assertNull($row->fresh()->ended_at); self::assertSame(1, $row->fresh()->lock_version);
            self::assertSame(2, $m->fresh()->lock_version); self::assertSame(1, MemberMembership::where('member_id', $m->id)->count());
            self::assertSame($before, ReviewAction::count());
        });
    }
}
