<?php

declare(strict_types=1);

namespace App\Http\Requests\Media;

use App\Enums\SourceType;
use App\Support\Media\SourceDefinitionPolicy;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;

final class SourceDefinitionRequest extends FormRequest
{
    private const VERSION = '/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{6}\z/';
    private const SETTINGS = ['timeout_seconds', 'min_interval_seconds', 'max_days_per_run'];

    public function authorize(): bool { return true; }

    public function rules(): array
    {
        $create = $this->routeIs('media.source-definitions.store');
        $mode = ['sometimes', 'string', Rule::in($create ? ['keep','set'] : ['keep','set','clear'])];
        return [
            'code' => $create ? ['required','string','max:64','regex:/\A[a-z0-9][a-z0-9_-]*\z/'] : ['missing'],
            'source_type' => [$create ? 'required' : 'sometimes','required','string',Rule::in(array_column(SourceType::cases(), 'value'))],
            'expected_updated_at' => $create ? ['missing'] : ['required','string','regex:'.self::VERSION],
            'reason' => ['required','string','max:2000'],
            'notes' => ['sometimes','nullable','string','max:10000'],
            'disable' => $create ? ['missing'] : ['sometimes','string','in:1'],
            'base_url_mode' => $mode,
            'collector_class_mode' => $mode,
            'settings_mode' => $mode,
            'base_url' => ['nullable','string','max:2048'],
            'collector_class' => ['nullable','string','max:255'],
            'settings' => ['nullable','array:'.implode(',', self::SETTINGS)],
            'settings.*' => ['nullable','integer','regex:/\A[1-9][0-9]{0,3}\z/'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v): void {
            $allowed = [...array_diff(array_keys($this->rules()), ['settings.*']), '_method', '_token'];
            if ($this->isJson() || $this->query() !== [] || $this->allFiles() !== []
                || array_diff(array_keys($this->all()), $allowed) !== []) {
                $v->errors()->add('input', '指定できない入力項目があります。');
            }
            if ($v->errors()->any()) { return; }
            foreach (['base_url','collector_class','settings'] as $key) {
                $set = $this->input($key.'_mode') === 'set';
                $present = $key === 'settings' ? $this->numbers() !== [] : $this->filled($key);
                if ($set !== $present || ($set && $key !== 'settings'
                    && preg_match('/[^\s\p{Z}]/u', $this->input($key) ?? '') !== 1)) {
                    $v->errors()->add($key, '設定する場合だけ「置換」を選び、新しい値を入力してください。');
                }
            }
            if (!SourceDefinitionPolicy::validSettings($this->numbers())) {
                $v->errors()->add('settings', '数値設定が範囲外です。');
            }
        }];
    }

    private function numbers(): array
    {
        $result = [];
        foreach ($this->input('settings') ?? [] as $key => $value) {
            if ($value !== null && $value !== '') { $result[$key] = (int) $value; }
        }
        return $result;
    }

    public function payload(): array
    {
        $data = $this->safe()->only(['code','source_type','reason','notes','expected_updated_at']);
        if ($this->has('disable')) { $data['enabled'] = false; }
        foreach (['base_url','collector_class','settings'] as $key) {
            $mode = $this->input($key.'_mode', 'keep');
            if ($mode === 'keep') { continue; }
            $data[$key === 'settings' ? 'settings_json' : $key] = $mode === 'clear'
                ? null : ($key === 'settings' ? $this->numbers() : $this->input($key));
        }
        return $data;
    }

    // Laravel's default validation redirect flashes the whole request. Never do that here.
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException($this->invalidForm($validator->errors()->keys()));
    }

    public function invalidForm(array $keys): RedirectResponse
    {
        $messages = [];
        foreach ($keys as $key) {
            $field = explode('.', (string) $key)[0];
            $messages[$field] = match ($field) {
                'code' => 'コードは登録済み、形式不正、または変更禁止です。',
                'reason' => '理由を改行なしで1〜2,000文字で入力してください。',
                'notes' => '備考は改行なしで10,000文字以内で入力してください。',
                'expected_updated_at' => '更新情報が不正です。詳細画面から編集し直してください。',
                'enabled' => '保存には無効化の指定が必要です。',
                'source_type' => '種別が不正、または履歴から参照されています。',
                'settings', 'settings_json' => '数値設定の操作・整数範囲・履歴の有無を確認してください。',
                'base_url', 'collector_class' => 'URL・Collectorの操作、許可設定と履歴の有無を確認してください。',
                default => '指定できない項目または操作があります。',
            };
        }
        $id = $this->route('source');
        $response = $id === null ? redirect()->route('media.source-definitions.create')
            : redirect()->route('media.source-definitions.edit', $id);
        $token = $this->input('expected_updated_at');
        return $response->withErrors($messages)->withInput($id === null ? [] : [
            'source_id' => (string) $id,
            'expected_updated_at' => is_string($token) && preg_match(self::VERSION, $token) ? $token : '',
        ]);
    }
}
