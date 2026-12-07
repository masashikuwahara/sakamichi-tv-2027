<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\Generation;
use App\Models\Group;
use App\Models\ReviewAction;
use App\Support\BroadcastDateTime;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Local master writes. All modifications and their audit entries are atomic. */
final class GroupGenerationService
{
    public const GROUP_CODES = ['nogi', 'sakura', 'hinata', 'aoba'];

    /** Restore a missing supported group; never extend the four-group scope. */
    public function createGroup(array $input): Group
    {
        $data = $this->groupData($input, true);
        return DB::transaction(function () use ($data): Group {
            if (Group::query()->where('code', $data['code'])->exists()) {
                throw ValidationException::withMessages(['code' => 'このグループコードは登録済みです。']);
            }
            try {
                $group = Group::create($data['values'] + ['code' => $data['code']]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['code' => 'このグループコードは登録済みです。']);
            }
            $this->audit($group, 'create', null, $data['reason']);
            return $group;
        });
    }

    public function updateGroup(int $id, array $input): Group
    {
        $data = $this->groupData($input, false);
        return DB::transaction(function () use ($id, $data): Group {
            $group = Group::query()->lockForUpdate()->findOrFail($id);
            if (!in_array($group->code, self::GROUP_CODES, true)) {
                throw ValidationException::withMessages(['code' => '集計対象外のグループです。']);
            }
            $this->update($group, $data['values'], $data['expected_updated_at'], $data['reason']);
            return $group;
        });
    }

    public function createGeneration(int $groupId, array $input): Generation
    {
        $data = $this->generationData($input, true);
        return DB::transaction(function () use ($groupId, $data): Generation {
            // Serialize master writes for this group; database UNIQUE is the final guard.
            $group = Group::query()->lockForUpdate()->findOrFail($groupId);
            if (!in_array($group->code, self::GROUP_CODES, true)) {
                throw ValidationException::withMessages(['group_id' => '集計対象外のグループです。']);
            }
            if (Generation::query()->where('group_id', $groupId)->where('generation_code', $data['generation_code'])->exists()) {
                throw ValidationException::withMessages(['generation_code' => 'この期別コードは同じグループに登録済みです。']);
            }
            try {
                $generation = Generation::create($data['values'] + ['group_id' => $groupId, 'generation_code' => $data['generation_code']]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['generation_code' => 'この期別コードは同じグループに登録済みです。']);
            }
            $this->audit($generation, 'create', null, $data['reason']);
            return $generation;
        });
    }

    public function updateGeneration(int $groupId, int $id, array $input): Generation
    {
        $data = $this->generationData($input, false);
        return DB::transaction(function () use ($groupId, $id, $data): Generation {
            $group = Group::query()->lockForUpdate()->findOrFail($groupId);
            if (!in_array($group->code, self::GROUP_CODES, true)) {
                throw ValidationException::withMessages(['group_id' => '集計対象外のグループです。']);
            }
            $generation = Generation::query()->where('group_id', $groupId)->lockForUpdate()->findOrFail($id);
            $this->update($generation, $data['values'], $data['expected_updated_at'], $data['reason']);
            return $generation;
        });
    }

    /** Opaque version value from the UTC database timestamp; do not format as JST. */
    public function version(Model $model): string
    {
        return (string) $model->getRawOriginal('updated_at');
    }

    private function update(Model $model, array $values, string $expected, string $reason): void
    {
        $old = $this->version($model);
        if (!hash_equals($old, $expected)) {
            throw new ConflictHttpException('別の操作で更新されています。再読込して編集してください。');
        }
        $before = $model->getAttributes();
        $model->fill($values);
        if (!$model->isDirty()) {
            return;
        }
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $prior = new DateTimeImmutable($old, new DateTimeZone('UTC'));
        if ($now <= $prior) {
            $now = $prior->modify('+1 microsecond');
        }
        $model->updated_at = $now;
        $model->saveOrFail();
        $this->audit($model, 'update', $before, $reason);
    }

    private function audit(Model $model, string $action, ?array $before, string $reason): void
    {
        $model->refresh();
        ReviewAction::create([
            'target_type' => $model->getTable(),
            'target_id' => $model->getKey(),
            'action' => $action,
            'old_values' => $before,
            'new_values' => $model->getAttributes(),
            'reason' => $reason,
            'actor' => 'local_admin',
        ]);
    }

    private function groupData(array $input, bool $create): array
    {
        $data = Validator::make($input, [
            'code' => $create ? ['required', 'string', Rule::in(self::GROUP_CODES)] : ['missing'],
            'name' => ['required', 'string', 'max:100'],
            'color' => ['present', 'nullable', 'string', 'regex:/\\A#[0-9a-fA-F]{6}\\z/'],
            'active_from' => ['present', 'nullable', 'string', 'max:26'],
            'active_to' => ['present', 'nullable', 'string', 'max:26'],
            'notes' => ['present', 'nullable', 'string', 'max:10000'],
            'reason' => ['required', 'string', 'max:2000'],
            'expected_updated_at' => $create ? ['missing'] : ['required', 'string', 'regex:/\\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\\.[0-9]{6}\\z/'],
        ])->validate();
        $from = $this->jst($data['active_from'], 'active_from');
        $to = $this->jst($data['active_to'], 'active_to');
        if ($from !== null && $to !== null && $from >= $to) {
            throw ValidationException::withMessages(['active_to' => '終了日時は開始日時より後にしてください。']);
        }
        $data['values'] = [
            'name' => $data['name'], 'color' => $data['color'] ?? null,
            'active_from' => $from, 'active_to' => $to, 'notes' => $data['notes'],
        ];
        return $data;
    }

    private function generationData(array $input, bool $create): array
    {
        $data = Validator::make($input, [
            'group_id' => ['missing'],
            'generation_code' => $create ? ['required', 'string', 'max:32', 'regex:/\\A[a-z0-9][a-z0-9_-]*\\z/'] : ['missing'],
            'label' => ['required', 'string', 'max:100'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'reason' => ['required', 'string', 'max:2000'],
            'expected_updated_at' => $create ? ['missing'] : ['required', 'string', 'regex:/\\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\\.[0-9]{6}\\z/'],
        ])->validate();
        $data['values'] = ['label' => $data['label'], 'sort_order' => (int) $data['sort_order']];
        return $data;
    }

    /** Master periods are actual JST dates, not extended broadcast-clock notation. */
    private function jst(?string $value, string $field): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }
        if (preg_match('/\\A([0-9]{4}-[0-9]{2}-[0-9]{2})T((?:[01][0-9]|2[0-3]):[0-9]{2}(?::[0-9]{2}(?:\\.[0-9]{1,6})?)?)\\z/', $value, $m)) {
            try {
                return BroadcastDateTime::fromJstBroadcast($m[1], $m[2]);
            } catch (InvalidArgumentException) {
                // Fall through to validation error.
            }
        }
        throw ValidationException::withMessages([$field => '有効な日本時間の日時を指定してください。']);
    }
}
