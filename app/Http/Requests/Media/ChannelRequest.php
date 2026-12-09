<?php

declare(strict_types=1);

namespace App\Http\Requests\Media;

use App\Enums\BroadcastType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class ChannelRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        $create = $this->routeIs('media.channels.store');
        return [
            'code'=>$create ? ['required','string','max:64','regex:/\A[a-z0-9][a-z0-9_-]*\z/'] : ['missing'],
            'name'=>['required','string','max:150'],
            'broadcast_type'=>['required','string',Rule::in(array_column(BroadcastType::cases(), 'value'))],
            'region'=>['present','nullable','string','max:100'],
            'network_key'=>['present','nullable','string','max:64','regex:/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/'],
            'reason'=>['required','string','max:2000'],
            'expected_updated_at'=>$create ? ['missing'] : ['required','string','regex:/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{6}\z/'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $allowed = array_merge(array_keys($this->rules()), ['_token','_method']);
            foreach (array_keys($this->all()) as $key) {
                if (!in_array($key, $allowed, true)) {
                    $validator->errors()->add('input', '指定できない入力項目があります。');
                    break;
                }
            }
        });
    }

    public function attributes(): array
    {
        return ['code'=>'放送局コード','name'=>'放送局名','broadcast_type'=>'放送区分','region'=>'放送地域','network_key'=>'系列識別キー','reason'=>'変更理由','expected_updated_at'=>'更新情報'];
    }
}
