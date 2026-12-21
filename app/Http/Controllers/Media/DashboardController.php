<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Models\{AggregationRun,AppearanceCandidate,CollectionRun,CoverageDay,Group,SourceDefinition};
use App\Services\Media\GroupGenerationService;
use App\Support\BroadcastDateTime as Time;
use Illuminate\Http\Request;

final class DashboardController
{
    public function index(Request $request)
    {
        $query=$request->query();
        $rules=['from'=>'required_with:until|nullable|string|date_format:Y-m-d|after_or_equal:2027-01-01',
            'until'=>'required_with:from|nullable|string|date_format:Y-m-d|after:from'];
        abort_if(array_diff_key($query,$rules) || validator($query,$rules)->fails(),422,'期間を確認してください。');
        $latest=AggregationRun::where('status','succeeded')->orderByDesc('generated_at')->orderByDesc('id');
        $lastAggregationLabel=(clone $latest)->first(['generated_at'])?->generated_at?->setTimezone('Asia/Tokyo')->format('Y/m/d H:i')??'未集計';
        if (isset($query['from'],$query['until'])) {
            $latest->where('period_from',Time::fromJstBroadcast($query['from'],'00:00'))
                ->where('period_to',Time::fromJstBroadcast($query['until'],'00:00'));
        }
        $run=$latest->first();
        $from=$query['from']??$run?->period_from->setTimezone('Asia/Tokyo')->format('Y-m-d')??'2027-01-01';
        $until=$query['until']??$run?->period_to->setTimezone('Asia/Tokyo')->format('Y-m-d')??'2028-01-01';
        $scopes=$run?->filters_json['scopes']??[];
        // Each of these scopes contains the same person-episodes. Use exactly one.
        $scope=array_values(array_intersect(['group_total','member_by_group','member_total'],$scopes))[0]??null;
        $rows=$scope ? $run->results()->where('scope',$scope)->get() : collect();
        $total=$scope ? $rows->sum('total') : null;
        $grouped=in_array($scope,['group_total','member_by_group'],true);
        $groups=Group::whereIn('code',GroupGenerationService::GROUP_CODES)->get()->keyBy('code');
        $byGroup=[];
        foreach (GroupGenerationService::GROUP_CODES as $code) {
            $group=$groups->get($code);
            if (!$group) { continue; }
            $part=$rows->where('group_id',$group->id);
            $byGroup[]=['id'=>$group->id,'name'=>$part->first()?->group_label??$group->name,
                'total'=>$part->isEmpty()?null:$part->sum('total')];
        }
        $candidates=AppearanceCandidate::whereIn('review_status',['new','awaiting_evidence'])
            ->selectRaw('review_status, COUNT(*) AS n')->groupBy('review_status')->toBase()->pluck('n','review_status');
        $recheck=AppearanceCandidate::requiringRecheck()->count();
        $lastCollectionLabel=CollectionRun::where('status','succeeded')->whereNotNull('finished_at')
            ->orderByDesc('finished_at')->first(['finished_at'])?->finished_at?->setTimezone('Asia/Tokyo')->format('Y/m/d H:i')??'成功履歴なし';
        $failures=CollectionRun::where('status','failed')->count();
        $partial=CollectionRun::where('status','partial')->count();
        $today=now('Asia/Tokyo')->toDateString();
        $end=min($until,now('Asia/Tokyo')->addDay()->toDateString());
        $days=$end>$from ? Time::fromJstBroadcast($from,'00:00')->diff(Time::fromJstBroadcast($end,'00:00'))->days : 0;
        $coverage=CoverageDay::where('target_date_jst','>=',$from)->where('target_date_jst','<',$end)
            ->selectRaw('source_definition_id, coverage_status, COUNT(*) AS n, MAX(target_date_jst) AS last_day')
            ->groupBy('source_definition_id','coverage_status')->toBase()->get()->groupBy('source_definition_id');
        $sources=SourceDefinition::orderBy('code')->get(['id','code','enabled'])->map(function($source) use ($coverage,$days,$from) {
            $data=$coverage->get($source->id,collect());
            $counts=$data->pluck('n','coverage_status')->all();
            $counts['not_checked']=$days-$data->sum('n')+($counts['not_checked']??0);
            $date=$data->firstWhere('coverage_status','unavailable')?->last_day??$data->max('last_day')??$from;
            return ['id'=>$source->id,'code'=>$source->code,'enabled'=>$source->enabled,'month'=>substr($date,0,7),'counts'=>$counts];
        });
        return view('media.dashboard',compact('run','from','until','scope','scopes','rows','total','grouped','byGroup',
            'candidates','recheck','failures','partial','today','days','sources','lastCollectionLabel','lastAggregationLabel'));
    }
}
