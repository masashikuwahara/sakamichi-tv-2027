<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\SourceDefinition;
use App\Support\Media\SourceDefinitionPolicy;

/** Read-only. Bounds refer to target dates, not collection timestamps. */
final class CoverageRecoveryPlanner
{
    public function plan(SourceDefinition $source,string $from,string $to,array $statuses,int $limit): array
    {
        $settings=$source->settings_json??[];
        if (!is_array($settings) || !SourceDefinitionPolicy::validSettings($settings)
            || !SourceDefinitionPolicy::validSettings(['max_days_per_run'=>$limit])) {
            throw new \InvalidArgumentException('Invalid recovery limits.');
        }
        $limit=min($limit,$settings['max_days_per_run']??$limit);
        $allowed=['not_checked','failed','partial','complete','complete_no_items'];
        if (!$statuses || !array_is_list($statuses) || array_filter($statuses,fn($v)=>!in_array($v,$allowed,true))) {
            throw new \InvalidArgumentException('Select recovery states explicitly. Unavailable days must remain visible.');
        }
        foreach ([$from,$to] as $day) {
            if (!preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/',$day)
                || !checkdate((int)substr($day,5,2),(int)substr($day,8,2),(int)$day)) {
                throw new \InvalidArgumentException('Invalid JST date.');
            }
        }
        if ($from>$to) { throw new \InvalidArgumentException('Reversed period.'); }
        $through=min($to,now('Asia/Tokyo')->format('Y-m-d'));
        $days=[];
        $unavailable=[];
        if ($from<=$through) {
            $rows=$source->coverageDays()->whereBetween('target_date_jst',[$from,$through])
                ->orderBy('target_date_jst')->get(['target_date_jst','coverage_status']);
            $next=new \DateTimeImmutable($from,new \DateTimeZone('Asia/Tokyo'));
            $gaps=in_array('not_checked',$statuses,true);
            foreach ($rows as $row) {
                $date=$row->target_date_jst;
                $state=$row->coverage_status->value;
                if ($state==='unavailable') { $unavailable[]=$date; }
                if (count($days)>$limit) { continue; }
                if ($gaps) {
                    while ($next->format('Y-m-d')<$date && count($days)<=$limit) {
                        $days[$next->format('Y-m-d')]='not_checked';
                        $next=$next->modify('+1 day');
                    }
                    $next=$next->modify('+1 day');
                }
                if (in_array($state,$statuses,true)) { $days[$date]=$state; }
            }
            while ($gaps && $next->format('Y-m-d')<=$through && count($days)<=$limit) {
                $days[$next->format('Y-m-d')]='not_checked';
                $next=$next->modify('+1 day');
            }
        }
        return ['days'=>array_slice($days,0,$limit,true),'limit'=>$limit,'unavailable'=>$unavailable,
            'resume_from'=>array_keys($days)[$limit]??null];
    }
}
