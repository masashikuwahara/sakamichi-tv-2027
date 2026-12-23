<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Models\{AggregationRun,Appearance,GroupPerformance,SourceDefinition};
use App\Services\Media\AggregationManifest;
use App\Support\BroadcastDateTime as Time;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class RankingController
{
    public function index(Request $request)
    {
        return $this->render($request,null);
    }

    public function showRun(Request $request,int $run)
    {
        return $this->render($request,$run);
    }

    private function render(Request $request,?int $id)
    {
        $labels=AggregationController::LABELS;
        $v=$request->validate(['from'=>'nullable|required_with:until|date_format:Y-m-d|after_or_equal:2027-01-01',
            'until'=>'nullable|required_with:from|date_format:Y-m-d|after:from','scope'=>['nullable','string',Rule::in(array_keys($labels))],
            'group'=>'nullable|integer|min:1','page'=>'sometimes|integer|min:1|max:1000000','run'=>'nullable|integer|min:1']);
        $q=AggregationRun::where('status','succeeded')->orderByDesc('generated_at')->orderByDesc('id');
        if (isset($v['from'],$v['until'])) {
            $q->where('period_from',Time::fromJstBroadcast($v['from'],'00:00'))->where('period_to',Time::fromJstBroadcast($v['until'],'00:00'));
        }
        $history=(clone $q)->get(['id','period_from','period_to','generated_at','filters_json']);
        $id??=isset($v['run'])?(int)$v['run']:null;
        $run=$id===null?$q->first():$q->findOrFail($id);
        if (!$run) { return view('media.reports.ranking',compact('run','history','v')); }
        $available=array_intersect_key($labels,array_flip($run->filters_json['scopes']));
        $scope=$v['scope']??array_key_first($available);
        abort_unless(isset($available[$scope]),404);
        $query=$run->results()->where('scope',$scope);
        $context=new \App\Services\Media\RankingContext($run);
        $groups=$scope==='member_total'?collect($context->groups):(clone $query)->whereNotNull('group_id')->orderBy('group_id')->distinct()->pluck('group_label','group_id');
        $default=$run->filters_json['group_id']??null;
        if ($default) {
            $groups->put($default,$run->filters_json['group_name']);
            if (!$request->has('group')) { $v['group']=$default; }
        }
        if (isset($v['group'])) {
            abort_unless($groups->has((int)$v['group']),404);
            if ($scope==='member_total') {
                $query->whereIntegerInRaw('member_id',$context->memberIds((int)$v['group']));
            } else { $query->where('group_id',$v['group']); }
        }
        if ($scope==='member_by_group') { $query->orderBy('group_id'); }
        $rows=$query->orderBy('rank')->orderBy('id')->paginate(50)->withQueryString();
        $stale=$this->changed($run);
        return view('media.reports.ranking',compact('run','history','v','available','scope','groups','rows','stale','context'));
    }

    // Compare source fields only. Never recalculate ranks or replace saved rows here.
    private function changed(AggregationRun $run): bool
    {
        $m=$run->input_manifest_json;
        $period=$m['period_jst'];
        $ids=fn($model)=>$model::whereHas('episode',fn($q)=>$q->firstTvBetween($run->period_from,$run->period_to))
            ->orderBy('id')->pluck('id')->flip()->all();
        $inputs=(new AggregationManifest())->inputs($ids(Appearance::class),$ids(GroupPerformance::class),$period['from'],$period['to']);
        if (AggregationManifest::canonical($inputs)!==AggregationManifest::canonical($m['inputs'])
            || Appearance::active()->whereHas('episode',fn($q)=>$q->whereNull('first_tv_aired_at'))->count()!==$m['summary']['undated_active_all']
            || $run->ruleVersion->definition_hash!==$m['rule_hash']
            || SourceDefinition::orderBy('code')->pluck('code')->all()!==array_keys($m['summary']['complete_days'])) {
            return true;
        }
        foreach ($inputs['broadcasts'] as $b) {
            if ($b['actual_end_at'] && $b['actual_end_at']>$run->generated_at->format('Y-m-d H:i:s.u')
                && $b['actual_end_at']<=now('UTC')->format('Y-m-d H:i:s.u')) { return true; }
        }
        return false;
    }
}
