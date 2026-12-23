<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\{AggregationRun, AggregationResult, RuleVersion};
use App\Support\BroadcastDateTime as Time;
use Illuminate\Support\Facades\DB;

final class AggregationRunService
{
    public const SCOPES=['member_total','member_by_group','group_total','group_music'];

    public function execute(array $period,string $rule_code,array $scopes,array $filters=[]): array
    {
        $db=DB::connection();
        $key='sktv:aggregation:'.substr(hash('sha256',$db->getDatabaseName()),0,32);
        if ((int)$db->selectOne('SELECT IS_FREE_LOCK(?) AS available',[$key],false)->available!==1
            || (int)$db->selectOne('SELECT GET_LOCK(?,0) AS acquired',[$key],false)->acquired!==1) {
            throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException('集計実行中です。完了後に再度お試しください。');
        }
        try {
            return $this->saveRun($period,$rule_code,$scopes,$filters);
        } finally {
            $db->selectOne('SELECT RELEASE_LOCK(?) AS released',[$key],false);
        }
    }

    private function saveRun(array $period,string $rule_code,array $scopes,array $filters): array
    {
        $quality=array_key_exists('quality',$filters)?$filters['quality']:RankingContext::BOTH;
        if ($rule_code!=='2027-v1' || !$scopes || !array_is_list($scopes)
            || array_filter($scopes,fn($s)=>!in_array($s,self::SCOPES,true))
            || count(array_unique($scopes))!==count($scopes)
            || array_diff_key($filters,['quality'=>1,'group_id'=>1])
            || !in_array($quality,[RankingContext::BOTH,['confirmed']],true)
            || (array_key_exists('group_id',$filters) && !is_int($filters['group_id']))
            || array_diff_key($period,['from'=>1,'to'=>1])
            || !is_string($period['from']??null) || !is_string($period['to']??null)) {
            throw new \InvalidArgumentException('集計条件を確認してください。');
        }
        $from=$period['from'];
        $to=$period['to'];
        $bounds=['from'=>Time::fromJstBroadcast($from,'00:00'),'to'=>Time::fromJstBroadcast($to,'00:00')];
        if ($from<'2027-01-01' || $from>=$to) { throw new \InvalidArgumentException('集計期間が不正です。'); }
        $rule=RuleVersion::where('code',$rule_code)->firstOrFail();
        $group=null;
        if (isset($filters['group_id'])) {
            $group=\App\Models\Group::whereIn('code',GroupGenerationService::GROUP_CODES)->find($filters['group_id']);
            if (!$group) { throw new \InvalidArgumentException('対象外のグループです。'); }
        }
        $filters=['quality'=>$quality,'scopes'=>array_values(array_intersect(self::SCOPES,$scopes))];
        if ($group) { $filters+=['group_id'=>$group->id,'group_name'=>$group->name]; }
        $run=new AggregationRun(['period_from'=>$bounds['from'],'period_to'=>$bounds['to'],
            'rule_version_id'=>$rule->id,'filters_json'=>$filters,'status'=>'running']);
        if (!$run->save()) { throw new \RuntimeException('集計を開始できません。'); }
        try {
            $snapshot=function () use ($run,$from,$to,$period,$bounds,$filters,$rule_code) {
                $rule=RuleVersion::where('code',$rule_code)->findOrFail($run->rule_version_id);
                $confirmedOnly=$filters['quality']===['confirmed'];
                $calc=(new AppearanceAggregator())->calculate($from,$to,true,$confirmedOnly);
                $music=(new MusicAggregator())->calculate($bounds,$confirmedOnly);
                $summary=$calc['preview'];
                $sets=['member_total'=>$summary['member_total'],'group_total'=>$summary['group_total'],
                    'member_by_group'=>array_merge([], ...array_values($summary['member_by_group'])),
                    'group_music'=>$music['rows']];
                unset($summary['member_total'],$summary['member_by_group'],$summary['group_total'],$summary['generated_jst']);
                $summary['music_counts']=array_replace(['countable'=>0,'needs_review'=>0,'excluded'=>0],
                    array_count_values(array_column($music['decisions'],'decision')));
                $manifest=AggregationManifest::canonical([
                    'format'=>1,'period_jst'=>$period,'rule_code'=>$rule_code,'rule_hash'=>$rule->definition_hash,
                    'filters'=>$filters,'summary'=>$summary,'appearance_decisions'=>$calc['decisions'],
                    'music_decisions'=>$music['decisions'],
                    'inputs'=>(new AggregationManifest())->inputs($calc['decisions'],$music['decisions'],$from,$to),
                ]);
                $hash=AggregationManifest::fingerprint($manifest);
                $counts=[];
                foreach ($filters['scopes'] as $scope) {
                    $counts[$scope]=count($sets[$scope]);
                    foreach ($sets[$scope] as $row) {
                        $key=implode(':',[$scope,$row['group_id']??0,$row['member_id']??0]);
                        $result=new AggregationResult($row+['aggregation_run_id'=>$run->id,'result_key'=>$key]);
                        if (!$result->save()) { throw new \RuntimeException('集計結果を保存できません。'); }
                    }
                }
                $summary['result_counts']=$counts;
                $manifestJson=json_encode($manifest,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
                $summaryJson=json_encode($summary,JSON_THROW_ON_ERROR);
                // Keep the original snapshot and fingerprint intact. Allow for statement and binding overhead.
                $limit=(int) DB::selectOne('SELECT @@session.max_allowed_packet AS bytes_allowed',[],false)->bytes_allowed;
                $bytes=strlen($manifestJson)+strlen($summaryJson);
                if ($bytes+4096>$limit) {
                    throw new \LengthException("SKTV_PACKET_LIMIT JSON={$bytes} bytes + margin=4096 bytes, max_allowed_packet={$limit} bytes");
                }
                $done=AggregationRun::whereKey($run->id)->where('status','running')->update([
                    'status'=>'succeeded','generated_at'=>now('UTC'),'summary_json'=>$summaryJson,
                    'dataset_fingerprint'=>$hash,'input_manifest_json'=>$manifestJson
                ]);
                if ($done!==1) { throw new \RuntimeException('集計状態が変更されています。'); }
                return ['run_id'=>$run->id,'status'=>'succeeded','result_counts'=>$counts,'dataset_fingerprint'=>$hash];
            };
            if (DB::transactionLevel()!==0) { return DB::transaction($snapshot); }
            for ($attempt=0; ; $attempt++) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                try {
                    return DB::transaction($snapshot);
                } catch (\Illuminate\Database\QueryException $error) {
                    // MariaDB can reject an FK check after a concurrent parent edit.
                    // Retry all reads and writes together, never an individual insert.
                    if ($attempt!==0 || (int)($error->errorInfo[1]??0)!==1020 || DB::transactionLevel()!==0) {
                        throw $error;
                    }
                }
            }
        } catch (\Throwable $e) {
            AggregationRun::whereKey($run->id)->where('status','running')->update([
                'status'=>'failed','error_message'=>'集計を完了できませんでした。'.class_basename($e)]);
            throw $e;
        }
    }
}
