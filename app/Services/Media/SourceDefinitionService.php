<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Enums\SourceType;
use App\Models\ReviewAction;
use App\Models\SourceDefinition;
use App\Support\Media\SourceDefinitionPolicy;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Disabled source master only; never performs collection or loads a collector. */
final class SourceDefinitionService
{
    private const CONFIG_FIELDS = ['source_type', 'base_url', 'collector_class', 'settings_json'];

    public function createSource(array $input): SourceDefinition
    {
        $data = $this->data($input, true);
        return DB::transaction(function () use ($data): SourceDefinition {
            if (SourceDefinition::query()->where('code', $data['code'])->exists()) {
                $this->reject('code', 'この収集元コードは登録済みです。');
            }
            $values = $this->values($data) + ['base_url' => null, 'collector_class' => null,
                'settings_json' => null, 'notes' => null, 'enabled' => false];
            $this->validateConfiguration($data['code'], $values, self::CONFIG_FIELDS);
            $source = new SourceDefinition($values + ['code' => $data['code']]);
            try {
                $this->save($source);
            } catch (UniqueConstraintViolationException) {
                $this->reject('code', 'この収集元コードは登録済みです。');
            }
            $this->audit($source, 'create', null, $data['reason']);
            return $source;
        });
    }

    /** Partial update: omitted fields are preserved; explicit null clears nullable fields. */
    public function updateSource(int $id, array $input): SourceDefinition
    {
        $data = $this->data($input, false);
        return DB::transaction(function () use ($id, $data): SourceDefinition {
            $source = SourceDefinition::query()->lockForUpdate()->findOrFail($id);
            $old = $this->version($source);
            if (!hash_equals($old, $data['expected_updated_at'])) {
                throw new ConflictHttpException('別の操作で更新されています。再読込してください。');
            }
            $current = ['source_type' => $source->source_type->value, 'base_url' => $source->base_url,
                'collector_class' => $source->collector_class, 'settings_json' => $source->settings_json,
                'notes' => $source->notes, 'enabled' => $source->enabled];
            $values = array_replace($current, $this->values($data));
            if ($values['enabled']) {
                $this->reject('enabled', '収集機能未実装のため、無効化してから保存してください。');
            }
            $changed = [];
            foreach ($values as $key => $value) {
                // Preserve legacy settings unchanged; approved numeric maps are unordered.
                if ($key === 'settings_json' && is_array($value) && is_array($current[$key])
                    && SourceDefinitionPolicy::validSettings($value) && SourceDefinitionPolicy::validSettings($current[$key])) {
                    $a = $value; $b = $current[$key]; ksort($a); ksort($b);
                    if ($a === $b) { continue; }
                }
                if ($value !== $current[$key]) { $changed[] = $key; }
            }
            $configuration = array_values(array_intersect(self::CONFIG_FIELDS, $changed));
            if ($configuration !== []) {
                // Do not rewrite the meaning of a source already referenced by its historical data.
                foreach (['collectionRuns', 'sourceRecords', 'coverageDays'] as $relation) {
                    if ($source->{$relation}()->lockForUpdate()->first(['id']) !== null) {
                        $this->reject($configuration[0], '取得履歴等から参照されている収集元の設定は変更できません。');
                    }
                }
                $this->validateConfiguration($source->code, $values, $configuration);
            }
            if ($changed === []) { return $source; }
            $before = $this->snapshot($source);
            $source->fill(array_intersect_key($values, array_flip($changed)));
            $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $prior = new DateTimeImmutable($old, new DateTimeZone('UTC'));
            $source->updated_at = $now <= $prior ? $prior->modify('+1 microsecond') : $now;
            $this->save($source);
            $this->audit($source, 'update', $before, $data['reason']);
            return $source;
        });
    }

    public function version(SourceDefinition $source): string
    {
        return (string) $source->getRawOriginal('updated_at');
    }

    private function validateConfiguration(string $code, array $values, array $changed): void
    {
        $profile = config('media_sources.profiles', [])[$code] ?? [];
        if (!is_array($profile)) { $profile = []; }
        $type = $values['source_type'];
        $typeChanged = in_array('source_type', $changed, true);
        if (($typeChanged || in_array('base_url', $changed, true)) && $values['base_url'] !== null
            && !SourceDefinitionPolicy::allowsUrl($values['base_url'], $type, $profile)) {
            $this->reject('base_url', '許可済み収集元のHTTPS URLを指定してください。');
        }
        if (($typeChanged || in_array('collector_class', $changed, true)) && $values['collector_class'] !== null
            && !SourceDefinitionPolicy::allowsCollector($values['collector_class'], $type, $profile)) {
            $this->reject('collector_class', '許可済みCollectorを指定してください。');
        }
        if (($typeChanged || in_array('settings_json', $changed, true)) && $values['settings_json'] !== null
            && (!is_array($values['settings_json']) || !SourceDefinitionPolicy::validSettings($values['settings_json']))) {
            $this->reject('settings_json', '許可された整数設定のみ指定できます。');
        }
    }

    private function data(array $input, bool $create): array
    {
        $allowed = ['code', ...self::CONFIG_FIELDS, 'enabled', 'notes', 'reason', 'expected_updated_at'];
        foreach (array_keys($input) as $key) {
            if (!in_array($key, $allowed, true)) { $this->reject((string) $key, '指定できない項目です。'); }
        }
        $data = Validator::make($input, [
            'code' => $create ? ['required','string','max:64','regex:/\A[a-z0-9][a-z0-9_-]*\z/'] : ['missing'],
            'source_type' => [$create ? 'required' : 'sometimes','required','string',Rule::in(array_column(SourceType::cases(), 'value'))],
            'base_url' => ['sometimes','nullable','string','max:2048'],
            'collector_class' => ['sometimes','nullable','string','max:255'],
            'settings_json' => ['sometimes','nullable','array'],
            'enabled' => ['sometimes','boolean'],
            'notes' => ['sometimes','nullable','string','max:10000'],
            'reason' => ['required','string','max:2000'],
            'expected_updated_at' => $create ? ['missing'] : ['required','string','regex:/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{6}\z/'],
        ])->validate();
        if (array_key_exists('enabled', $data)) {
            $data['enabled'] = (bool) $data['enabled'];
            if ($data['enabled']) { $this->reject('enabled', 'STEP 4の収集機能・安全検証完了まで有効化できません。'); }
        }
        foreach (['base_url', 'collector_class', 'notes'] as $key) {
            if (array_key_exists($key, $data)) { $data[$key] = $this->clean($data[$key], $key, true); }
        }
        if (isset($data['settings_json']) && SourceDefinitionPolicy::validSettings($data['settings_json'])) {
            ksort($data['settings_json']);
        }
        $data['reason'] = $this->clean($data['reason'], 'reason', false);
        return $data;
    }

    private function values(array $data): array
    {
        return array_intersect_key($data, array_flip([...self::CONFIG_FIELDS, 'notes', 'enabled']));
    }

    private function clean(?string $value, string $field, bool $nullable): ?string
    {
        if ($nullable && $value === null) { return null; }
        $value = preg_replace('/\A[\s\p{Z}]+|[\s\p{Z}]+\z/u', '', $value ?? '');
        if ($value === null || preg_match('/[\p{Cc}\p{Cf}]/u', $value) !== 0) {
            $this->reject($field, '有効な文字列を入力してください。');
        }
        if ($value === '') {
            if ($nullable) { return null; }
            $this->reject($field, '入力は必須です。');
        }
        return $value;
    }

    private function save(SourceDefinition $source): void
    {
        if (!$source->saveOrFail()) { throw new RuntimeException('収集元の保存が中止されました。'); }
    }

    /** Avoid copying unapproved legacy URL/settings values (possibly credentials) into audit. */
    private function snapshot(SourceDefinition $source): array
    {
        $raw = $source->getAttributes();
        $profile = config('media_sources.profiles', [])[$source->code] ?? [];
        if (!is_array($profile)) { $profile = []; }
        if ($source->base_url !== null && !SourceDefinitionPolicy::allowsUrl($source->base_url, $source->source_type->value, $profile)) {
            $raw['base_url'] = ['redacted_sha256' => hash('sha256', $source->base_url)];
        }
        if ($source->settings_json !== null && (!is_array($source->settings_json) || !SourceDefinitionPolicy::validSettings($source->settings_json))) {
            $raw['settings_json'] = ['redacted_sha256' => hash('sha256', (string) $raw['settings_json'])];
        }
        return $raw;
    }

    private function audit(SourceDefinition $source, string $action, ?array $before, string $reason): void
    {
        $source->refresh();
        $audit = new ReviewAction(['target_type'=>'source_definitions','target_id'=>$source->getKey(),
            'action'=>$action,'old_values'=>$before,'new_values'=>$this->snapshot($source),
            'reason'=>$reason,'actor'=>'local_admin']);
        if (!$audit->saveOrFail()) { throw new RuntimeException('収集元監査ログの保存が中止されました。'); }
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
