<?php

declare(strict_types=1);

namespace App\Http\Requests\Media;

use App\Enums\ProgramGenre;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class ProgramAliasRequest extends FormRequest
{
    public function authorize(): bool { return true; } // LocalMediaOnly + service checks.

    public function rules(): array
    {
        $alias = $this->routeIs('media.programs.aliases.*');
        $create = $this->routeIs('media.programs.store');
        $common = [
            'id'=>['missing'],'program_id'=>['missing'],'lock_version'=>['missing'],
            'normalized_alias'=>['missing'],'crown_review_status'=>['missing'],'crown_review_evidence_id'=>['missing'],
            'created_at'=>['missing'],'updated_at'=>['missing'],
            'reason'=>['required','string','max:2000'],
            'expected_lock_version'=>$create ? ['missing'] : ['required','integer','min:1','max:4294967295'],
        ];
        return $common + ($alias ? [
            'alias'=>['required','string','max:255'],'canonical_name'=>['missing'],'default_genre'=>['missing'],'notes'=>['missing'],
        ] : [
            'canonical_name'=>['required','string','max:255'],
            'default_genre'=>['required','string',Rule::in(array_column(ProgramGenre::cases(),'value'))],
            'notes'=>['present','nullable','string','max:10000'],'alias'=>['missing'],
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $allowed = array_merge(array_keys($this->rules()), ['_token','_method']);
            foreach (array_keys($this->all()) as $key) {
                if (!in_array($key,$allowed,true)) {
                    $validator->errors()->add('input','指定できない入力項目があります。');
                    break;
                }
            }
        });
    }

    public function attributes(): array
    {
        return ['canonical_name'=>'正式番組名','default_genre'=>'標準ジャンル','notes'=>'備考','alias'=>'別名','reason'=>'変更理由','expected_lock_version'=>'更新バージョン'];
    }
}
