<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\{EvidenceItem, Generation, Group, Member, MemberMembership, ReviewAction};
use App\Support\MembershipPeriod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Parent member lock first, then existing membership rows by ascending ID. */
final class MembershipService
{
    private const MAX_VERSION = 4294967295;
    private const OFFICIAL = ['group_official', 'broadcaster', 'program_official', 'official_sns', 'official_video'];

    /** Manual evidence registration. Classification and source truth are human assertions, no HTTP fetch. */
    public function createEvidence(array $input): EvidenceItem
    {
        $data = Validator::make($input, [
            'id' => ['missing'], 'evidence_kind' => ['missing'], 'source_record_version_id' => ['missing'],
            'url' => ['required', 'string', 'max:2048', 'url:http,https'],
            'source_class' => ['required', 'in:group_official,broadcaster,program_official,official_sns,official_video,epg,other'],
            'excerpt_or_note' => ['required', 'string', 'max:10000'],
            'published_at' => ['present', 'nullable', 'string'],
            'reason' => ['required', 'string', 'max:2000'],
        ])->validate();
        $reason = $this->nonblank($data['reason'], 'reason');
        $note = $this->nonblank($data['excerpt_or_note'], 'excerpt_or_note');
        $url = parse_url($data['url']);
        if ($url === false || empty($url['host']) || isset($url['user']) || isset($url['pass'])) {
            $this->invalid('url', '認証情報を含まないHTTP(S) URLを指定してください。');
        }
        $published = $this->utc($data['published_at'], 'published_at');
        return DB::transaction(function () use ($data, $reason, $note, $published): EvidenceItem {
            $evidence = new EvidenceItem(['source_record_version_id' => null, 'url' => $data['url'],
                'evidence_kind' => 'membership', 'source_class' => $data['source_class'],
                'observed_at' => now('UTC')->format('Y-m-d H:i:s.u'), 'published_at' => $published, 'excerpt_or_note' => $note]);
            $this->persist($evidence);
            $this->audit($evidence, 'create', null, $reason);
            return $evidence;
        });
    }

    public function createMembership(int $memberId, array $input): MemberMembership
    {
        return $this->execute($memberId, 'create', null, $input, false)['saved'][0];
    }

    public function updateMembership(int $memberId, int $membershipId, array $input): MemberMembership
    {
        return $this->execute($memberId, 'update', $membershipId, $input, false)['saved'][0];
    }

    /** @return array{previous:MemberMembership,next:MemberMembership} */
    public function transfer(int $memberId, int $membershipId, array $input): array
    {
        $result = $this->execute($memberId, 'transfer', $membershipId, $input, false)['saved'];
        return ['previous' => $result[0], 'next' => $result[1]];
    }

    public function graduate(int $memberId, int $membershipId, array $input): MemberMembership
    {
        return $this->execute($memberId, 'graduate', $membershipId, $input, false)['saved'][0];
    }

    /** Same validation and locking as save; never writes. Overlap/errors throw ValidationException. */
    public function preview(int $memberId, string $operation, ?int $membershipId, array $input): array
    {
        return $this->execute($memberId, $operation, $membershipId, $input, true);
    }

    private function execute(int $memberId, string $op, ?int $id, array $input, bool $preview): array
    {
        if (!in_array($op, ['create', 'update', 'transfer', 'graduate'], true) || ($op === 'create') !== ($id === null)) {
            throw new InvalidArgumentException('Invalid membership operation.');
        }
        $d = $this->validateInput($op, $input);
        return DB::transaction(function () use ($memberId, $op, $id, $d, $preview): array {
            $member = Member::query()->lockForUpdate()->findOrFail($memberId);
            $this->expect($member, $d['expected_lock_version']);
            $rows = MemberMembership::query()->where('member_id', $memberId)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $old = $id === null ? null : $rows->get($id);
            if ($id !== null && !$old) {
                throw (new ModelNotFoundException())->setModel(MemberMembership::class, [$id]);
            }
            if ($old) { $this->expect($old, $d['expected_membership_lock_version']); }
            $before = [];
            foreach ($rows as $row) { $before[$row->id] = $this->snapshot($row); }
            $after = $before;
            $changes = [];
            if ($op === 'create' || $op === 'update') {
                $values = $this->values($d);
                $this->validateValues($values);
                $key = $id ?? 0; // preview-only ID for a prospective insert
                $after[$key] = ['id' => $key] + $values;
                if ($op === 'create' || $after[$key] !== $before[$key]) { $changes[$key] = $values; }
            } else {
                $prior = $before[$id];
                if ($prior['verification_status'] !== 'verified' || $prior['ended_at'] !== null) {
                    $this->invalid('membership', '確認済み・終了日時なしの所属のみ移籍・卒業処理できます。');
                }
                $closed = $prior;
                unset($closed['id']);
                $closed['ended_at'] = $d['effective_at'];
                // Evidence on the closed interval must support both start and end; human verifies.
                $closed['evidence_item_id'] = $d['ending_evidence_item_id'];
                $this->validateValues($closed);
                $after[$id] = ['id' => $id] + $closed;
                $changes[$id] = $closed;
                if ($op === 'transfer') {
                    if ($d['group_id'] === $prior['group_id']) { $this->invalid('group_id', '移籍先は別グループを指定してください。'); }
                    $next = ['group_id' => $d['group_id'], 'generation_id' => $d['generation_id'], 'started_at' => $d['effective_at'],
                        'ended_at' => null, 'verification_status' => 'verified', 'evidence_item_id' => $d['evidence_item_id']];
                    $this->validateValues($next);
                    $after[0] = ['id' => 0] + $next;
                    $changes[0] = $next;
                }
            }
            $this->checkOverlap($after);
            $impacts = $changes === [] ? [] : $this->impacts($memberId, $before, $after, array_keys($changes));
            $report = ['operation' => $op, 'member_id' => $memberId, 'before' => array_values($before), 'after' => array_values($after),
                'verified_gaps' => MembershipPeriod::gaps($after), 'affected_appearance_ids' => $impacts,
                'affected_appearance_count' => count($impacts), 'can_save' => $impacts === []];
            if ($preview) { return $report; }
            if ($impacts !== []) { $this->invalid('membership', '既存の有効出演に影響します。再審査機能の実装後に修正してください。対象件数: '.count($impacts)); }
            $saved = [];
            if ($changes === []) { return $report + ['saved' => [$old]]; }
            $parentBefore = $member->getRawOriginal();
            foreach ($changes as $key => $values) {
                if ($key === 0) {
                    $model = new MemberMembership($values + ['member_id' => $memberId]);
                    $original = null;
                } else {
                    $model = $rows->get($key);
                    $original = $model->getRawOriginal();
                    $model->fill($values);
                    $this->advance($model);
                }
                $this->persist($model);
                $this->audit($model, $key === 0 ? 'create' : 'update', $original, $d['reason']);
                $saved[] = $model;
            }
            $this->advance($member);
            $this->persist($member);
            $this->audit($member, 'update', $parentBefore, $d['reason']);
            return $report + ['saved' => $saved];
        }, 3);
    }

    private function validateInput(string $op, array $input): array
    {
        $normal = in_array($op, ['create', 'update'], true);
        $group = $normal || $op === 'transfer';
        $rules = [
            'id' => ['missing'], 'member_id' => ['missing'], 'lock_version' => ['missing'],
            'expected_lock_version' => ['required', 'integer', 'min:1', 'max:'.self::MAX_VERSION],
            'expected_membership_lock_version' => $op === 'create' ? ['missing'] : ['required', 'integer', 'min:1', 'max:'.self::MAX_VERSION],
            'reason' => ['required', 'string', 'max:2000'],
            'group_id' => $group ? ['required', 'integer', 'min:1'] : ['missing'],
            'generation_id' => $group ? ['present', 'nullable', 'integer', 'min:1'] : ['missing'],
            'started_at' => $normal ? ['required', 'string'] : ['missing'],
            'ended_at' => $normal ? ['present', 'nullable', 'string'] : ['missing'],
            'verification_status' => $normal ? ['required', 'in:verified,pending'] : ['missing'],
            'effective_at' => $normal ? ['missing'] : ['required', 'string'],
            'evidence_item_id' => $group ? ($normal ? ['present', 'nullable', 'integer', 'min:1'] : ['required', 'integer', 'min:1']) : ['missing'],
            'ending_evidence_item_id' => $normal ? ['missing'] : ['required', 'integer', 'min:1'],
        ];
        $d = Validator::make($input, $rules)->validate();
        foreach (['expected_lock_version', 'expected_membership_lock_version', 'group_id', 'generation_id', 'evidence_item_id', 'ending_evidence_item_id'] as $key) {
            if (isset($d[$key])) { $d[$key] = (int) $d[$key]; }
        }
        foreach (['started_at', 'ended_at', 'effective_at'] as $key) {
            if (array_key_exists($key, $d)) { $d[$key] = $this->utc($d[$key], $key); }
        }
        $d['reason'] = $this->nonblank($d['reason'], 'reason');
        return $d;
    }

    private function values(array $d): array
    {
        return ['group_id' => $d['group_id'], 'generation_id' => $d['generation_id'], 'started_at' => $d['started_at'],
            'ended_at' => $d['ended_at'], 'verification_status' => $d['verification_status'], 'evidence_item_id' => $d['evidence_item_id']];
    }

    private function snapshot(MemberMembership $row): array
    {
        return ['id' => $row->id, 'group_id' => $row->group_id, 'generation_id' => $row->generation_id,
            'started_at' => $row->started_at->format('Y-m-d H:i:s.u'), 'ended_at' => $row->ended_at?->format('Y-m-d H:i:s.u'),
            'verification_status' => $row->verification_status->value, 'evidence_item_id' => $row->evidence_item_id];
    }

    private function validateValues(array $v): void
    {
        if ($v['ended_at'] !== null && $v['started_at'] >= $v['ended_at']) { $this->invalid('ended_at', '終了日時は開始日時より後にしてください。'); }
        if (!Group::query()->whereKey($v['group_id'])->whereIn('code', GroupGenerationService::GROUP_CODES)->exists()) {
            $this->invalid('group_id', '対象の4グループから選択してください。');
        }
        if ($v['generation_id'] !== null && !Generation::query()->whereKey($v['generation_id'])->where('group_id', $v['group_id'])->exists()) {
            $this->invalid('generation_id', '期と所属グループが一致しません。');
        }
        $evidence = $v['evidence_item_id'] === null ? null : EvidenceItem::query()->find($v['evidence_item_id']);
        if ($v['evidence_item_id'] !== null && (!$evidence || $evidence->evidence_kind->value !== 'membership')) {
            $this->invalid('evidence_item_id', '所属の根拠を選択してください。');
        }
        if ($v['verification_status'] === 'verified' && (!$evidence || !in_array($evidence->source_class->value, self::OFFICIAL, true))) {
            $this->invalid('evidence_item_id', '確認済み所属には公式根拠が必要です。');
        }
    }

    private function checkOverlap(array $rows): void
    {
        $verified = array_values(array_filter($rows, fn (array $v): bool => $v['verification_status'] === 'verified'));
        foreach ($verified as $i => $a) {
            for ($j = $i + 1; $j < count($verified); $j++) {
                $b = $verified[$j];
                if (MembershipPeriod::overlaps($a['started_at'], $a['ended_at'], $b['started_at'], $b['ended_at'])) {
                    $this->invalid('started_at', '確認済み所属の期間が重複しています。');
                }
            }
        }
    }

    /** Compare matching verified identities at known first air. No automatic relinking or revocation.
     * Unknown first-air on any existing active appearance conservatively blocks changed verified history.
     * Known first-air: block change of resolved membership/group/generation, or of the linked row's
     * eligibility at that instant. Evidence-only replacement and boundary changes outside air time
     * do not change attribution. Existing inconsistent data is not silently repaired.
     */
    private function impacts(int $memberId, array $before, array $after, array $changed): array
    {
        $result = [];
        $rows = DB::table('appearances as a')->join('episodes as e', 'e.id', '=', 'a.episode_id')
            ->where('a.member_id', $memberId)->where('a.lifecycle_status', 'active')->orderBy('a.id')
            ->get(['a.id', 'a.member_membership_id', 'e.first_tv_aired_at', 'e.first_tv_verification']);
        foreach ($rows as $row) {
            $linked = (int) $row->member_membership_id;
            if ($row->first_tv_aired_at === null || $row->first_tv_verification === 'unknown') {
                foreach ($changed as $key) {
                    if ($key === $linked || ($before[$key]['verification_status'] ?? null) === 'verified' || $after[$key]['verification_status'] === 'verified') {
                        $result[] = (int) $row->id; break;
                    }
                }
                continue;
            }
            $at = (string) $row->first_tv_aired_at;
            if ($this->matches($before, $at) !== $this->matches($after, $at)
                || (in_array($linked, $changed, true) && $this->matches($after, $at) !== [$linked => [$after[$linked]['group_id'], $after[$linked]['generation_id']]])) {
                $result[] = (int) $row->id;
            }
        }
        return $result;
    }

    private function matches(array $rows, string $at): array
    {
        $matched = [];
        foreach ($rows as $key => $v) {
            if ($v['verification_status'] === 'verified' && MembershipPeriod::contains($v['started_at'], $v['ended_at'], $at)) {
                $matched[$key] = [$v['group_id'], $v['generation_id']];
            }
        }
        ksort($matched);
        return $matched;
    }

    private function utc(?string $value, string $field): ?string
    {
        if ($value === null) { return null; }
        try { return MembershipPeriod::utc($value); }
        catch (InvalidArgumentException) { $this->invalid($field, '有効なJST日時を指定してください。'); }
    }

    private function nonblank(string $value, string $field): string
    {
        $v = preg_replace('/\A[\p{Z}\s]+|[\p{Z}\s]+\z/u', '', $value);
        if ($v === null || $v === '' || preg_match('/[\p{Cf}\x00]/u', $v) === 1) { $this->invalid($field, '内容を入力してください。'); }
        return $v;
    }

    private function expect(Model $row, int $expected): void
    {
        if ($row->lock_version !== $expected) { throw new ConflictHttpException('別の操作で更新されています。再読込してください。'); }
    }

    private function advance(Model $row): void
    {
        if ($row->lock_version >= self::MAX_VERSION) { throw new ConflictHttpException('更新番号の上限に達しました。'); }
        $row->lock_version++;
    }

    private function persist(Model $row): void
    {
        if (!$row->saveOrFail()) { throw new RuntimeException('保存処理が中断されました。'); }
    }

    private function audit(Model $row, string $action, ?array $before, string $reason): void
    {
        $row->refresh();
        $this->persist(new ReviewAction(['target_type' => $row->getTable(), 'target_id' => $row->getKey(), 'action' => $action,
            'old_values' => $before, 'new_values' => $row->getRawOriginal(), 'reason' => $reason, 'actor' => 'local_admin']));
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
