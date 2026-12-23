<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Models\{Group,AggregationRun,RuleVersion};
use App\Services\Media\{GroupGenerationService,RankingContext,AggregationRunService,AppearanceAggregator,MusicAggregator};
use App\Support\BroadcastDateTime as Time;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class AggregationController
{
    public const LABELS=['member_total'=>'個人総合','member_by_group'=>'出演時所属別','group_total'=>'グループ合計','group_music'=>'グループ歌唱'];
    public const STATES=['succeeded'=>'成功','running'=>'実行中','queued'=>'待機中','failed'=>'失敗'];

    public function index(Request $request)
    {
        $request->validate(['page'=>'sometimes|integer|min:1|max:1000000']);
        return $this->form();
    }

    private function form(array $fields=[],?array $preview=null)
    {
        $runs=AggregationRun::orderByDesc('id')->paginate(20,['id','period_from','period_to','status','generated_at','summary_json','dataset_fingerprint','filters_json']);
        $groups=Group::whereIn('code',GroupGenerationService::GROUP_CODES)->orderBy('id')->pluck('name','id');
        return view('media.reports.index',compact('groups','runs','fields','preview')+['labels'=>self::LABELS,'states'=>self::STATES]);
    }

    public function create(Request $request,AggregationRunService $service)
    {
        abort_if(array_diff_key($request->all(),array_flip(['_token','from','until','rule','scopes','action','quality','group_id'])),422);
        $v=$request->validate(['from'=>'required|date_format:Y-m-d|after_or_equal:2027-01-01',
            'until'=>'required|date_format:Y-m-d|after:from','rule'=>'required|string|in:2027-v1',
            'scopes'=>'required|array|list|min:1|max:4','scopes.*'=>['required','string','distinct',Rule::in(array_keys(self::LABELS))],
            'quality'=>'sometimes|required|string|in:both,confirmed',
            'group_id'=>['nullable','integer','min:1',Rule::exists('groups','id')->whereIn('code',GroupGenerationService::GROUP_CODES)],
            'action'=>'required|string|in:preview,save']);
        $confirmedOnly=($v['quality']??'both')==='confirmed';
        $filters=['quality'=>$confirmedOnly?['confirmed']:RankingContext::BOTH];
        if (isset($v['group_id'])) { $filters['group_id']=(int)$v['group_id']; }
        $period=['from'=>$v['from'],'to'=>$v['until']];
        try {
            if ($v['action']==='preview') {
                $preview=DB::transaction(function() use ($period,$confirmedOnly) {
                    $p=(new AppearanceAggregator())->calculate($period['from'],$period['to'],false,$confirmedOnly)['preview'];
                    $m=(new MusicAggregator())->calculate(array_map(fn($s)=>Time::fromJstBroadcast($s,'00:00'),$period),$confirmedOnly);
                    return ['counts'=>$p['counts'],'pending'=>$p['pending_candidates_all'],'reasons'=>$p['reasons'],
                        'music'=>array_sum(array_column($m['rows'],'total'))];
                });
                return $this->form($v,$preview);
            }
            $r=$service->execute($period,$v['rule'],$v['scopes'],$filters);
        } catch (ConflictHttpException $e) {
            return response('集計実行中です。完了後に再度お試しください。',409);
        } catch (\Throwable $e) {
            if ($e instanceof \LengthException && str_starts_with($e->getMessage(),'SKTV_PACKET_LIMIT ')) {
                return redirect()->route('media.aggregations.index')->withErrors([
                    'run'=>'集計の保存容量が不足しています。DBの設定をご確認ください。 '.$e->getMessage(),
                ])->withInput();
            }
            report($e);
            return redirect()->route('media.aggregations.index')->withErrors(['run'=>'集計できませんでした。ルールと実行履歴をご確認ください。'])->withInput();
        }
        return redirect()->route('media.aggregations.show',$r['run_id'],303)->with('status','集計結果を保存しました。');
    }

    public function show(int $run)
    {
        return view('media.reports.show',['run'=>AggregationRun::with('ruleVersion')->findOrFail($run),
            'labels'=>self::LABELS,'states'=>self::STATES]);
    }

    public function rules()
    {
        return view('media.reports.rules',['rules'=>RuleVersion::withCount('aggregationRuns')->orderByDesc('id')->get()]);
    }
}
