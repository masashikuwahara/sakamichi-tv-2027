<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\SourceDefinition;

final class RecoveryPreview
{
    public const LABELS=['not_checked'=>'未調査','failed'=>'失敗','partial'=>'部分取得',
        'complete'=>'取得済み','complete_no_items'=>'該当なし'];

    public function inspect(array $input): array
    {
        $rules=['source'=>['required','string','regex:/\A[a-z0-9][a-z0-9_-]{0,63}\z/'],
            'from'=>'required|string|date_format:Y-m-d','to'=>'required|string|date_format:Y-m-d',
            'states'=>'required|array|list|min:1|max:5','states.*'=>'required|string|distinct:strict',
            'limit'=>['required','regex:/\A(?:[1-9]|[12][0-9]|3[01])\z/']];
        if (array_diff_key($input,array_flip(['source','from','to','states','limit']))
            || !is_string($input['limit']??null) || validator($input,$rules)->fails()) {
            throw new \InvalidArgumentException('収集元・期間・対象状態・上限（1～31日）を確認してください。');
        }
        $source=SourceDefinition::where('code',$input['source'])->first();
        if (!$source || $source->code!==$input['source']) {
            throw new \InvalidArgumentException('指定された収集元が見つかりません。');
        }
        try {
            $plan=(new CoverageRecoveryPlanner())->plan($source,$input['from'],$input['to'],$input['states'],(int)$input['limit']);
        } catch (\InvalidArgumentException $e) {
            throw new \InvalidArgumentException('日付の順序、対象状態、収集元設定を確認してください。');
        }
        return ['source'=>$source->code,'enabled'=>$source->enabled,'from'=>$input['from'],'to'=>$input['to'],
            'today'=>now('Asia/Tokyo')->format('Y-m-d'),'states'=>$input['states']]+$plan;
    }
}
