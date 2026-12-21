<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\SourceDefinition;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Test-only orchestration. No HTTP, timers or background workers. */
final class OfflineRecoveryService
{
    public function recover(string $code,string $from,string $to,array $statuses,int $limit,array $observations): array
    {
        OfflineCollectionService::guard();
        $source=SourceDefinition::where('code',$code)->firstOrFail();
        OfflineCollectionService::assertSource($source);
        $db=DB::connection();
        $name='sktv:offline:recovery:'.$source->id;
        // The named lock belongs to the writer session, not to a single day transaction.
        if ((int)$db->selectOne('SELECT IS_FREE_LOCK(?) AS available',[$name],false)->available!==1
            || (int)$db->selectOne('SELECT GET_LOCK(?, 0) AS acquired',[$name],false)->acquired!==1) {
            throw new ConflictHttpException('この収集元の補完処理は実行中です。');
        }
        try {
            $source->refresh();
            OfflineCollectionService::assertSource($source);
            $plan=(new CoverageRecoveryPlanner())->plan($source,$from,$to,$statuses,$limit);
            foreach ($plan['days'] as $date=>$before) {
                $data=$observations[$date]??null;
                if (!is_array($data) || array_diff_key($data,array_flip(['outcome','items','missing']))
                    || !in_array($data['outcome']??null,['complete','partial','failed','unavailable'],true)
                    || !is_array($data['items']??[]) || !is_array($data['missing']??[])) {
                    throw new \InvalidArgumentException('Explicit fixture result required for '.$date);
                }
            }
            $runs=[];
            $skipped=[];
            foreach ($plan['days'] as $date=>$before) {
                $data=$observations[$date];
                $result=$db->transaction(function () use ($source,$date,$before,$data) {
                    $locked=SourceDefinition::lockForUpdate()->findOrFail($source->id);
                    OfflineCollectionService::assertSource($locked);
                    if ($locked->code!==$source->code || $locked->settings_json!==$source->settings_json) {
                        throw new ConflictHttpException('収集元設定が変更されました。');
                    }
                    $current=$locked->coverageDays()->where('target_date_jst',$date)->lockForUpdate()->first();
                    if (($current?->coverage_status->value??'not_checked')!==$before) { return null; }
                    return (new OfflineCollectionService())->replay($locked->code,$date,$data['outcome'],
                        $data['items']??[],$data['missing']??[]);
                });
                if ($result===null) { $skipped[]=$date; }
                else { $runs[$date]=$result; }
            }
            return $plan+['runs'=>$runs,'skipped'=>$skipped];
        } finally {
            $db->selectOne('SELECT RELEASE_LOCK(?) AS released',[$name],false);
        }
    }
}
