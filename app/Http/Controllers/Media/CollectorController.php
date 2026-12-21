<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Models\{CollectionRun,SourceDefinition};
use App\Services\Media\CoverageReporter;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class CollectorController
{
    private const RUNS=['queued'=>'待機中','running'=>'実行中','succeeded'=>'成功','partial'=>'一部失敗','failed'=>'失敗','cancelled'=>'中止'];
    private const DAYS=['complete'=>'取得済み','complete_no_items'=>'該当なし','partial'=>'部分取得',
        'failed'=>'失敗','unavailable'=>'取得不可','not_checked'=>'未調査'];
    private const TYPES=['group_official'=>'グループ公式','broadcaster'=>'放送局','program_official'=>'番組公式',
        'epg'=>'電子番組表','official_sns'=>'公式SNS','official_video'=>'公式動画','manual'=>'手動','other'=>'その他'];

    private function filters(Request $request,array $rules): array
    {
        $query=$request->query();
        abort_if(array_diff_key($query,$rules) || validator($query,$rules)->fails(),422);
        return array_filter($query,fn($v)=>$v!==null && $v!=='');
    }

    public function index(Request $request,CoverageReporter $report)
    {
        $f=$this->filters($request,['source'=>'nullable|integer|min:1','month'=>['nullable','string','regex:/\A[1-9][0-9]{3}-(0[1-9]|1[0-2])\z/']]);
        $month=$f['month']??max('2027-01',now('Asia/Tokyo')->format('Y-m'));
        $start=new \DateTimeImmutable($month.'-01',new \DateTimeZone('Asia/Tokyo'));
        $bounds=[$start->format('Y-m-d'),$start->format('Y-m-t')];
        $sources=SourceDefinition::select('id','code','source_type','enabled','notes')
            ->withMax(['collectionRuns as last_success'=>fn($q)=>$q->where('status','succeeded')],'finished_at')
            ->withMax(['coverageDays as last_complete'=>fn($q)=>$q->whereIn('coverage_status',['complete','complete_no_items'])],'target_date_jst')
            ->withCount([
                'coverageDays as checked'=>fn($q)=>$q->whereBetween('target_date_jst',$bounds)->where('coverage_status','!=','not_checked'),
                'coverageDays as failures'=>fn($q)=>$q->whereBetween('target_date_jst',$bounds)->where('coverage_status','failed'),
            ])->orderBy('code')->get();
        $selected=isset($f['source'])?$sources->firstWhere('id',(int)$f['source']):$sources->first();
        abort_if(isset($f['source']) && !$selected,404);
        $days=$selected?$report->month($selected->id,$month):[];
        $totals=array_count_values(array_column($days,'status'));
        return view('media.coverage',compact('sources','selected','days','start','month','totals')+
            ['labels'=>self::DAYS,'types'=>self::TYPES]);
    }

    public function runs(Request $request)
    {
        $f=$this->filters($request,['source'=>'nullable|integer|min:1|exists:source_definitions,id',
            'status'=>['nullable','string',Rule::in(array_keys(self::RUNS))],
            'from'=>'nullable|date_format:Y-m-d','until'=>'nullable|date_format:Y-m-d','page'=>'integer|min:1|max:10000000']);
        abort_if(isset($f['from'],$f['until']) && $f['from']>=$f['until'],422);
        $q=CollectionRun::with('sourceDefinition:id,code')->orderByDesc('started_at')->orderByDesc('id');
        if (isset($f['source'])) { $q->where('source_definition_id',$f['source']); }
        if (isset($f['status'])) { $q->where('status',$f['status']); }
        foreach (['from'=>'>=','until'=>'<'] as $key=>$op) {
            if (isset($f[$key])) {
                $q->where('started_at',$op,(new \DateTimeImmutable($f[$key],new \DateTimeZone('Asia/Tokyo')))->setTimezone(new \DateTimeZone('UTC')));
            }
        }
        $sources=SourceDefinition::orderBy('code')->get(['id','code']);
        $rows=$q->paginate(25)->withQueryString();
        return view('media.collection-runs',compact('rows','sources','f')+['states'=>self::RUNS]);
    }

    public function runDetail(Request $request,int $run)
    {
        $this->filters($request,['page'=>'integer|min:1|max:10000000']);
        $row=CollectionRun::with('sourceDefinition:id,code')->findOrFail($run);
        $versions=$row->sourceRecordVersions()->select('id','source_record_id','version_no','first_seen_at')
            ->with(['evidenceItems:id,source_record_version_id','evidenceItems.candidateLinks:id,evidence_item_id,candidate_id'])
            ->orderBy('id')->paginate(25);
        foreach ($versions as $version) {
            $version->linkedCandidateIds=$version->evidenceItems->flatMap(
                fn($item)=>$item->candidateLinks->pluck('candidate_id')
            )->unique()->sort()->values();
        }
        return view('media.collection-runs',compact('row','versions')+['states'=>self::RUNS,'labels'=>self::DAYS]);
    }
}
