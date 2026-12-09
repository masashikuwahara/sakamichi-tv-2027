<?php

declare(strict_types=1);

namespace App\Http\Requests\Media;

use Illuminate\Foundation\Http\FormRequest;

final class MemberAliasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // LocalMediaOnly protects the route; service validates writes.
    }

    public function rules(): array
    {
        $alias = $this->routeIs('media.members.aliases.*');
        $createMember = $this->routeIs('media.members.store');
        $common = [
            'id' => ['missing'], 'member_id' => ['missing'], 'lock_version' => ['missing'],
            'group_id' => ['missing'], 'generation_id' => ['missing'], 'normalized_alias' => ['missing'],
            'created_at' => ['missing'], 'updated_at' => ['missing'],
            'reason' => ['required', 'string', 'max:2000'],
            'expected_lock_version' => $createMember ? ['missing'] : ['required', 'integer', 'min:1', 'max:4294967295'],
        ];
        if ($alias) {
            return $common + [
                'alias' => ['required', 'string', 'max:100'],
                'group_hint_id' => ['present', 'nullable', 'integer', 'min:1'],
                'canonical_name' => ['missing'], 'name_kana' => ['missing'], 'notes' => ['missing'],
            ];
        }
        return $common + [
            'canonical_name' => ['required', 'string', 'max:100'],
            'name_kana' => ['present', 'nullable', 'string', 'max:100'],
            'notes' => ['present', 'nullable', 'string', 'max:10000'],
            'alias' => ['missing'], 'group_hint_id' => ['missing'],
        ];
    }

    public function attributes(): array
    {
        return ['canonical_name'=>'正式氏名', 'name_kana'=>'ふりがな', 'notes'=>'備考', 'alias'=>'別名', 'group_hint_id'=>'グループヒント', 'reason'=>'変更理由', 'expected_lock_version'=>'更新バージョン'];
    }
}
