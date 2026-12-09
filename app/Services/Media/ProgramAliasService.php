<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Enums\ProgramGenre;
use App\Models\Program;
use App\Models\ProgramAlias;
use App\Models\ReviewAction;
use App\Support\ProgramNameNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Program identity is a fixed ID. Crown review is owned by STEP 3-C-07. */
final class ProgramAliasService
{
    public function createProgram(array $input): Program
    {
        $data = $this->programData($input, true);
        return DB::transaction(function () use ($data): Program {
            $program = new Program($data['values'] + ['crown_review_status' => 'pending', 'crown_review_evidence_id' => null]);
            $this->persist($program);
            $this->audit($program, 'create', null, $data['reason']);
            return $program;
        });
    }

    public function updateProgram(int $programId, array $input): Program
    {
        $data = $this->programData($input, false);
        return DB::transaction(function () use ($programId, $data): Program {
            $program = $this->lockedProgram($programId, $data['expected_lock_version']);
            // Default genre changes alter inherited episode genres. Until a reviewed
            // correction workflow exists, protect every inheriting episode (even pending).
            if ($program->default_genre->value !== $data['values']['default_genre'] &&
                $program->episodes()->whereNull('genre_override')->lockForUpdate()->first(['episodes.id']) !== null) {
                throw ValidationException::withMessages(['default_genre' => '標準ジャンルを継承する放送回があるため変更できません。']);
            }
            $before = $program->getRawOriginal();
            $program->fill($data['values']);
            if ($program->isDirty()) {
                $this->advance($program);
                $this->audit($program, 'update', $before, $data['reason']);
            }
            return $program;
        });
    }

    public function createAlias(int $programId, array $input): ProgramAlias
    {
        $data = $this->aliasData($input);
        return DB::transaction(function () use ($programId, $data): ProgramAlias {
            $program = $this->lockedProgram($programId, $data['expected_lock_version']);
            $this->checkDuplicate($programId, $data['values']['normalized_alias'], null);
            $alias = new ProgramAlias($data['values'] + ['program_id' => $programId]);
            $this->persistAlias($alias);
            $before = $program->getRawOriginal();
            $this->advance($program);
            $this->audit($alias, 'create', null, $data['reason']);
            $this->audit($program, 'update', $before, $data['reason']);
            return $alias;
        });
    }

    public function updateAlias(int $programId, int $aliasId, array $input): ProgramAlias
    {
        $data = $this->aliasData($input);
        return DB::transaction(function () use ($programId, $aliasId, $data): ProgramAlias {
            $program = $this->lockedProgram($programId, $data['expected_lock_version']);
            $alias = ProgramAlias::query()->where('program_id', $programId)->lockForUpdate()->findOrFail($aliasId);
            $this->checkDuplicate($programId, $data['values']['normalized_alias'], $aliasId);
            $before = $alias->getRawOriginal();
            $alias->fill($data['values']);
            if ($alias->isDirty()) {
                $this->persistAlias($alias);
                $parentBefore = $program->getRawOriginal();
                $this->advance($program);
                $this->audit($alias, 'update', $before, $data['reason']);
                $this->audit($program, 'update', $parentBefore, $data['reason']);
            }
            return $alias;
        });
    }

    /** Exact normalized candidates, not final identification. @return list<int> */
    public function candidateProgramIds(string $text): array
    {
        $key = ProgramNameNormalizer::normalize($text);
        $ids = [];
        foreach (Program::query()->select(['id', 'canonical_name'])->lazyById(200) as $program) {
            try {
                if (ProgramNameNormalizer::normalize($program->canonical_name) === $key) {
                    $ids[$program->id] = true;
                }
            } catch (InvalidArgumentException) {
                // Invalid legacy text is not a positive match.
            }
        }
        foreach (ProgramAlias::query()->where('normalized_alias', $key)->select(['id', 'program_id', 'normalized_alias'])->lazyById(200) as $alias) {
            if ($alias->normalized_alias === $key) {
                $ids[$alias->program_id] = true;
            }
        }
        $result = array_keys($ids);
        sort($result, SORT_NUMERIC);
        return $result;
    }

    public function version(Program $program): int
    {
        return $program->lock_version;
    }

    private function lockedProgram(int $id, int $expected): Program
    {
        $program = Program::query()->lockForUpdate()->findOrFail($id);
        if ($program->lock_version !== $expected) {
            throw new ConflictHttpException('別の操作で更新されています。再読込して編集してください。');
        }
        return $program;
    }

    private function advance(Program $program): void
    {
        if ($program->lock_version >= 4294967295) {
            throw new ConflictHttpException('更新番号の上限に達しました。');
        }
        $program->lock_version++;
        $this->persist($program);
    }

    private function checkDuplicate(int $programId, string $key, ?int $exclude): void
    {
        $q = ProgramAlias::query()->where('program_id', $programId)->where('normalized_alias', $key);
        if ($exclude !== null) {
            $q->where('id', '<>', $exclude);
        }
        // Match the physical UNIQUE constraint's collation, not only binary equality.
        if ($q->lockForUpdate()->first(['id']) !== null) {
            $this->duplicate();
        }
    }

    private function duplicate(): never
    {
        throw ValidationException::withMessages(['alias' => '同じ番組の正規化別名（DB照合順序上の同値を含む）は登録済みです。']);
    }

    private function persistAlias(ProgramAlias $alias): void
    {
        try {
            $this->persist($alias);
        } catch (UniqueConstraintViolationException) {
            $this->duplicate();
        }
    }

    private function persist(Model $model): void
    {
        if (!$model->saveOrFail()) {
            throw new RuntimeException('保存処理が中断されました。');
        }
    }

    private function audit(Model $model, string $action, ?array $before, string $reason): void
    {
        $model->refresh();
        $this->persist(new ReviewAction([
            'target_type' => $model->getTable(), 'target_id' => $model->getKey(),
            'action' => $action, 'old_values' => $before, 'new_values' => $model->getRawOriginal(),
            'reason' => $reason, 'actor' => 'local_admin',
        ]));
    }

    private function allowOnly(array $input, array $allowed): void
    {
        foreach (array_keys($input) as $key) {
            if (!in_array($key, $allowed, true)) {
                throw ValidationException::withMessages([(string) $key => '指定できない項目です。']);
            }
        }
    }

    private function programData(array $input, bool $create): array
    {
        $this->allowOnly($input, ['canonical_name', 'default_genre', 'notes', 'reason', 'expected_lock_version']);
        $data = Validator::make($input, [
            'canonical_name' => ['required', 'string', 'max:255'],
            'default_genre' => ['required', 'string', Rule::in(array_column(ProgramGenre::cases(), 'value'))],
            'notes' => ['present', 'nullable', 'string', 'max:10000'],
            'reason' => ['required', 'string', 'max:2000'],
            'expected_lock_version' => $create ? ['missing'] : ['required', 'integer', 'min:1', 'max:4294967295'],
        ])->validate();
        $data['values'] = [
            'canonical_name' => $this->displayName($data['canonical_name'], 'canonical_name'),
            'default_genre' => $data['default_genre'], 'notes' => $data['notes'],
        ];
        $data['reason'] = $this->reason($data['reason']);
        if (!$create) {
            $data['expected_lock_version'] = (int) $data['expected_lock_version'];
        }
        return $data;
    }

    private function aliasData(array $input): array
    {
        $this->allowOnly($input, ['alias', 'reason', 'expected_lock_version']);
        $data = Validator::make($input, [
            'alias' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:2000'],
            'expected_lock_version' => ['required', 'integer', 'min:1', 'max:4294967295'],
        ])->validate();
        $display = $this->displayName($data['alias'], 'alias');
        $data['values'] = ['alias' => $display, 'normalized_alias' => ProgramNameNormalizer::normalize($display)];
        $data['expected_lock_version'] = (int) $data['expected_lock_version'];
        $data['reason'] = $this->reason($data['reason']);
        return $data;
    }

    private function displayName(string $value, string $field): string
    {
        $trimmed = preg_replace('/\A[\p{Z}\s]+|[\p{Z}\s]+\z/u', '', $value);
        try {
            if ($trimmed === null || preg_match('/[\p{Cc}\p{Cf}]/u', $trimmed) === 1) {
                throw new InvalidArgumentException();
            }
            ProgramNameNormalizer::normalize($trimmed);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([$field => '有効な番組名・別名を入力してください。']);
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
