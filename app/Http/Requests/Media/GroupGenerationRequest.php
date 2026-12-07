<?php

declare(strict_types=1);

namespace App\Http\Requests\Media;

use App\Services\Media\GroupGenerationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GroupGenerationRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route middleware is the local-only boundary; the service validates the business scope.
        return true;
    }

    public function rules(): array
    {
        $create = $this->routeIs('media.groups.store', 'media.generations.store');
        $group = $this->routeIs('media.groups.*');
        $rules = [
            'reason' => ['required', 'string', 'max:2000'],
            'expected_updated_at' => $create ? ['missing'] : ['required', 'string', 'regex:/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{6}\z/'],
        ];
        if ($group) {
            return $rules + [
                'code' => $create ? ['required', 'string', Rule::in(GroupGenerationService::GROUP_CODES)] : ['missing'],
                'name' => ['required', 'string', 'max:100'],
                'color' => ['present', 'nullable', 'string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
                'active_from' => ['present', 'nullable', 'string', 'max:26'],
                'active_to' => ['present', 'nullable', 'string', 'max:26'],
                'notes' => ['present', 'nullable', 'string', 'max:10000'],
                'group_id' => ['missing'],
                'generation_code' => ['missing'],
            ];
        }
        return $rules + [
            'group_id' => $create ? ['bail', 'required', 'integer', 'min:1', Rule::exists('groups', 'id')->whereIn('code', GroupGenerationService::GROUP_CODES)] : ['missing'],
            'generation_code' => $create ? ['required', 'string', 'max:32', 'regex:/\A[a-z0-9][a-z0-9_-]*\z/'] : ['missing'],
            'label' => ['required', 'string', 'max:100'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'code' => ['missing'],
        ];
    }

    public function attributes(): array
    {
        return ['code'=>'グループコード', 'name'=>'グループ名', 'color'=>'カラー', 'active_from'=>'活動開始日時', 'active_to'=>'活動終了日時', 'notes'=>'備考', 'reason'=>'変更理由', 'expected_updated_at'=>'更新情報', 'group_id'=>'所属グループ', 'generation_code'=>'期別コード', 'label'=>'表示名', 'sort_order'=>'表示順'];
    }
}
