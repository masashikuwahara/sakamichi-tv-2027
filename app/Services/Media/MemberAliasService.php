<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\Group;
use App\Models\Member;
use App\Models\MemberAlias;
use App\Models\ReviewAction;
use App\Support\MemberNameNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** All member/alias writes lock the parent, share its revision, and audit atomically. */
final class MemberAliasService
{
    public function createMember(array $input): Member
    {
        $data = $this->memberData($input, true);
        return DB::transaction(function () use ($data): Member {
            // Same names are not evidence of the same person. Never merge on name.
            $member = new Member($data['values']);
            $this->persist($member);
            $this->audit($member, 'create', null, $data['reason']);
            return $member;
        });
    }

    public function updateMember(int $memberId, array $input): Member
    {
        $data = $this->memberData($input, false);
        return DB::transaction(function () use ($memberId, $data): Member {
            $member = $this->lockedMember($memberId, $data['expected_lock_version']);
            $before = $member->getRawOriginal();
            $member->fill($data['values']);
            if ($member->isDirty()) {
                $this->advance($member);
                $this->audit($member, 'update', $before, $data['reason']);
            }
            return $member;
        });
    }

    public function createAlias(int $memberId, array $input): MemberAlias
    {
        $data = $this->aliasData($input);
        return DB::transaction(function () use ($memberId, $data): MemberAlias {
            $member = $this->lockedMember($memberId, $data['expected_lock_version']);
            $this->checkHint($data['values']['group_hint_id']);
            $this->checkDuplicate($memberId, $data['values'], null);
            $alias = new MemberAlias($data['values'] + ['member_id' => $memberId]);
            $this->persist($alias);
            $before = $member->getRawOriginal();
            $this->advance($member);
            $this->audit($alias, 'create', null, $data['reason']);
            $this->audit($member, 'update', $before, $data['reason']);
            return $alias;
        });
    }

    public function updateAlias(int $memberId, int $aliasId, array $input): MemberAlias
    {
        $data = $this->aliasData($input);
        return DB::transaction(function () use ($memberId, $aliasId, $data): MemberAlias {
            $member = $this->lockedMember($memberId, $data['expected_lock_version']);
            $alias = MemberAlias::query()->where('member_id', $memberId)->lockForUpdate()->findOrFail($aliasId);
            $this->checkHint($data['values']['group_hint_id']);
            $this->checkDuplicate($memberId, $data['values'], $aliasId);
            $before = $alias->getRawOriginal();
            $alias->fill($data['values']);
            if ($alias->isDirty()) {
                $this->persist($alias);
                $parentBefore = $member->getRawOriginal();
                $this->advance($member);
                $this->audit($alias, 'update', $before, $data['reason']);
                $this->audit($member, 'update', $parentBefore, $data['reason']);
            }
            return $alias;
        });
    }

    /** Exact normalized candidate search, including canonical name/kana and aliases.
     *  Group hints never remove candidates or assert current membership. Returns all IDs,
     *  sorted, deduplicated; even a single candidate requires the later matcher/review.
     *  Full master scan is intentional for the small local dataset and binary comparison.
     *  @return list<int>
     */
    public function candidateMemberIds(string $text): array
    {
        $key = MemberNameNormalizer::normalize($text);
        $ids = [];
        foreach (Member::query()->select(['id', 'canonical_name', 'name_kana'])->lazyById(200) as $member) {
            foreach ([$member->canonical_name, $member->name_kana] as $name) {
                if ($name === null) {
                    continue;
                }
                try {
                    if (MemberNameNormalizer::normalize($name) === $key) {
                        $ids[$member->id] = true;
                    }
                } catch (InvalidArgumentException) {
                    // Legacy malformed text is not a positive match; raw data remains untouched.
                }
            }
        }
        foreach (MemberAlias::query()->where('normalized_alias', $key)->select(['id', 'member_id', 'normalized_alias'])->lazyById(200) as $alias) {
            // DB collation can match more than the exact normalized key.
            if ($alias->normalized_alias === $key) {
                $ids[$alias->member_id] = true;
            }
        }
        $result = array_keys($ids);
        sort($result, SORT_NUMERIC);
        return $result;
    }

    public function version(Member $member): int
    {
        return $member->lock_version;
    }

    private function lockedMember(int $memberId, int $expected): Member
    {
        $member = Member::query()->lockForUpdate()->findOrFail($memberId);
        if ($member->lock_version !== $expected) {
            throw new ConflictHttpException('別の操作で更新されています。再読込して編集してください。');
        }
        return $member;
    }

    private function advance(Member $member): void
    {
        if ($member->lock_version >= 4294967295) {
            throw new ConflictHttpException('更新番号の上限に達しました。管理者に確認してください。');
        }
        $member->lock_version = $member->lock_version + 1;
        $this->persist($member);
    }

    private function checkHint(?int $id): void
    {
        if ($id !== null && !Group::query()->whereKey($id)->whereIn('code', GroupGenerationService::GROUP_CODES)->exists()) {
            throw ValidationException::withMessages(['group_hint_id' => '対象の4グループから選択してください。']);
        }
    }

    private function checkDuplicate(int $memberId, array $values, ?int $exclude): void
    {
        $q = MemberAlias::query()->where('member_id', $memberId)
            ->where('normalized_alias', $values['normalized_alias']);
        $hint = $values['group_hint_id'];
        $hint === null ? $q->whereNull('group_hint_id') : $q->where('group_hint_id', $hint);
        if ($exclude !== null) {
            $q->where('id', '<>', $exclude);
        }
        // Locking read avoids stale snapshot after waiting on the parent (InnoDB RR).
        foreach ($q->lockForUpdate()->get() as $row) {
            if ($row->normalized_alias === $values['normalized_alias']) {
                throw ValidationException::withMessages(['alias' => '同じメンバー・正規化別名・グループヒントの組み合わせは登録済みです。']);
            }
        }
    }

    private function audit(Model $model, string $action, ?array $before, string $reason): void
    {
        $model->refresh();
        $audit = new ReviewAction([
            'target_type' => $model->getTable(), 'target_id' => $model->getKey(),
            'action' => $action, 'old_values' => $before, 'new_values' => $model->getRawOriginal(),
            'reason' => $reason, 'actor' => 'local_admin',
        ]);
        $this->persist($audit);
    }

    private function persist(Model $model): void
    {
        if (!$model->saveOrFail()) {
            throw new RuntimeException('保存処理が中断されました。');
        }
    }

    private function memberData(array $input, bool $create): array
    {
        $data = Validator::make($input, [
            'id' => ['missing'], 'member_id' => ['missing'], 'group_id' => ['missing'],
            'generation_id' => ['missing'], 'lock_version' => ['missing'],
            'canonical_name' => ['required', 'string', 'max:100'],
            'name_kana' => ['present', 'nullable', 'string', 'max:100'],
            'notes' => ['present', 'nullable', 'string', 'max:10000'],
            'reason' => ['required', 'string', 'max:2000'],
            'expected_lock_version' => $create ? ['missing'] : ['required', 'integer', 'min:1', 'max:4294967295'],
        ])->validate();
        $data['values'] = [
            'canonical_name' => $this->displayName($data['canonical_name'], 'canonical_name'),
            'name_kana' => $data['name_kana'] === null ? null : $this->displayName($data['name_kana'], 'name_kana'),
            'notes' => $data['notes'],
        ];
        $data['reason'] = $this->reason($data['reason']);
        if (!$create) {
            $data['expected_lock_version'] = (int) $data['expected_lock_version'];
        }
        return $data;
    }

    private function aliasData(array $input): array
    {
        $data = Validator::make($input, [
            'id' => ['missing'], 'member_id' => ['missing'], 'normalized_alias' => ['missing'],
            'lock_version' => ['missing'],
            'alias' => ['required', 'string', 'max:100'],
            'group_hint_id' => ['present', 'nullable', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:2000'],
            'expected_lock_version' => ['required', 'integer', 'min:1', 'max:4294967295'],
        ])->validate();
        $display = $this->displayName($data['alias'], 'alias');
        $data['values'] = [
            'alias' => $display, 'normalized_alias' => MemberNameNormalizer::normalize($display),
            'group_hint_id' => $data['group_hint_id'] === null ? null : (int) $data['group_hint_id'],
        ];
        $data['expected_lock_version'] = (int) $data['expected_lock_version'];
        $data['reason'] = $this->reason($data['reason']);
        return $data;
    }

    private function displayName(string $value, string $field): string
    {
        // Strip only edge whitespace; retain original orthography and internal spacing.
        $trimmed = preg_replace('/\A[\p{Z}\s]+|[\p{Z}\s]+\z/u', '', $value);
        try {
            if ($trimmed === null || preg_match('/[\p{Cc}\p{Cf}]/u', $trimmed) === 1) {
                throw new InvalidArgumentException();
            }
            MemberNameNormalizer::normalize($trimmed);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([$field => '有効な氏名・別名を入力してください。']);
        }
        return $trimmed;
    }

    private function reason(string $value): string
    {
        $trimmed = preg_replace('/\A[\p{Z}\s]+|[\p{Z}\s]+\z/u', '', $value);
        if ($trimmed === null || $trimmed === '' || preg_match('/[\p{Cf}\x00]/u', $trimmed) === 1) {
            throw ValidationException::withMessages(['reason' => '変更理由を入力してください。']);
        }
        return $trimmed;
    }
}
