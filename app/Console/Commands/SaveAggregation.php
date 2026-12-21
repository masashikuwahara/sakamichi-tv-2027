<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Media\AggregationRunService;
use Illuminate\Console\Command;

final class SaveAggregation extends Command
{
    protected $signature='sktv:aggregate {from} {until} {--scope=*} {--save}';
    protected $description='集計履歴を新規保存（JST、開始日以上・終了日未満、--save 必須）';

    public function handle(AggregationRunService $service): int
    {
        if (!app()->environment('local','testing') || !$this->option('save')) {
            $this->error('保存には local / testing 環境と --save 指定が必要です。');
            return self::INVALID;
        }
        try {
            $r=$service->execute(['from'=>$this->argument('from'),'to'=>$this->argument('until')],
                '2027-v1',$this->option('scope') ?: AggregationRunService::SCOPES);
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());
            return self::INVALID;
        }
        $this->line('集計履歴 #'.$r['run_id'].' を保存しました。');
        foreach ($r['result_counts'] as $scope=>$count) { $this->line("$scope  $count 行"); }
        $this->line('入力識別値 '.$r['dataset_fingerprint']);
        return self::SUCCESS;
    }
}
