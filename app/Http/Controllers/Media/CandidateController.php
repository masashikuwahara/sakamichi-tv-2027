<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Http\Controllers\Controller;
use App\Models\{Group,Member,Program,SourceDefinition};
use App\Services\Media\CandidateQueryService;
use App\Services\Media\ScheduleMatchService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class CandidateController extends Controller
{
    private const LABELS=[
        'review_status'=>['new'=>'新規','awaiting_evidence'=>'根拠待ち','accepted_confirmed'=>'確認済み採用',
            'accepted_provisional'=>'簡易採用','rejected'=>'除外','duplicate'=>'重複'],
        'quality'=>['confirmed'=>'確認済み','provisional'=>'簡易採用'],
        'medium'=>['terrestrial'=>'地上波','bs'=>'BS','cs'=>'CS'],
        'recheck'=>['yes'=>'要再照合','no'=>'再照合指定なし'],
        'membership'=>['linked'=>'出演実績に紐づく所属','possible'=>'初回時点の所属候補（実績未連携）'],
    ];

    public function __construct(private CandidateQueryService $service) {}

    public function index(Request $request)
    {
        $date=['nullable','string','date_format:Y-m-d'];
        $id=['nullable','integer','min:1','max:9223372036854775807','regex:/\A[1-9][0-9]*\z/'];
        $rules=['from'=>$date,'to'=>$date,'member_id'=>$id,'program_id'=>$id,'source_id'=>$id,'group_id'=>$id,
            'q'=>['nullable','string','max:200'],'candidate_key'=>['nullable','string','regex:/\A[!-~]{1,64}\z/'],
            'page'=>['nullable','integer','between:1,1000000'],'per_page'=>['nullable','integer','in:20,50,100']];
        foreach (self::LABELS as $name=>$map) { $rules[$name]=['nullable','string',Rule::in(array_keys($map))]; }
        $v=validator($request->query(),$rules);
        $bad=fn()=>response('検索条件を確認してください。日付は開始日から終了日までを指定できます。',422);
        if (array_diff_key($request->query(),$rules) || $v->fails()) { return $bad(); }
        $filters=array_filter($v->validated(),fn($x)=>$x!==null && $x!=='');
        if (isset($filters['from'],$filters['to']) && $filters['from']>$filters['to']) { return $bad(); }
        $groups=Group::whereIn('code',['nogi','sakura','hinata','aoba'])->orderBy('id')->pluck('name','id');
        if (isset($filters['group_id']) && !$groups->has($filters['group_id'])) { return $bad(); }
        try { $candidates=$this->service->search($filters); }
        catch (\InvalidArgumentException) { return $bad(); }
        $options=self::LABELS+[
            'member_id'=>Member::orderBy('canonical_name')->orderBy('id')->pluck('canonical_name','id'),
            'group_id'=>$groups,'program_id'=>Program::orderBy('canonical_name')->orderBy('id')->pluck('canonical_name','id'),
            'source_id'=>SourceDefinition::orderBy('code')->pluck('code','id'),'per_page'=>[20=>'20件',50=>'50件',100=>'100件'],
        ];
        return view('media.candidates.index',compact('candidates','options','filters'));
    }

    public function show(int $candidate)
    {
        $row=$this->service->detail($candidate);
        $eligibility=$row->appearance_id ? (new \App\Services\Media\AppearanceEligibilityService())->evaluate(
            $row->appearance_id,\App\Support\BroadcastDateTime::yearBounds(2027),'2027-v1') : null;
        return view('media.candidates.show',['suggestions'=>(new ScheduleMatchService())->suggest($row),'candidate'=>$row,'eligibility'=>$eligibility,
            'history'=>$this->service->history($candidate),'options'=>self::LABELS+[
                'basis'=>['studio'=>'スタジオ','location'=>'ロケ','new_vtr'=>'新規VTR','new_comment'=>'新規コメント',
                    'drama_scene'=>'ドラマ出演','voice'=>'声の出演','independent_music_segment'=>'独立した音楽コーナー',
                    'archival_only'=>'過去映像のみ','still_photo'=>'静止画のみ','name_only'=>'名前のみ','unknown'=>'不明'],
                'type'=>['regular'=>'レギュラー','guest'=>'ゲスト','pending_type'=>'形態保留'],
                'air'=>['scheduled'=>'予定','aired'=>'放送済み','cancelled'=>'中止','postponed'=>'延期','unknown'=>'不明'],
                'kind'=>['appearance'=>'出演','broadcast'=>'放送','first_air'=>'初回放送','rerun'=>'再放送','membership'=>'所属',
                    'crown'=>'冠番組','role'=>'役割','performance'=>'歌唱','other'=>'その他'],
                'role'=>['primary'=>'主根拠','supporting'=>'補足','contradicting'=>'反証','first_air'=>'初回放送','rerun'=>'再放送',
                    'membership'=>'所属','role'=>'役割','crown'=>'冠番組'],
                'sources'=>['group_official'=>'グループ公式','broadcaster'=>'放送局','program_official'=>'番組公式',
                    'epg'=>'電子番組表','official_sns'=>'公式SNS','official_video'=>'公式動画','other'=>'その他'],
            ]]);
    }

    public function manual()
    {
        return view('media.candidates.manual',['values'=>[]]);
    }

    public function storeManual(Request $request,\App\Services\Media\CandidateReviewService $service)
    {
        abort_if($request->query() || $request->isJson() || $request->allFiles(),422);
        $data=$request->except('_token');
        try {
            $candidate=$service->storeManual($data);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->view('media.candidates.manual',['values'=>array_filter($data,'is_string'),
                'errors'=>$e->validator->errors()],422);
        } catch (\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e) {
            return response()->view('media.candidates.notice',['message'=>$e->getMessage(),'id'=>null],409);
        }
        return redirect()->route('media.candidates.show',$candidate->id)->with('status','出演候補を登録しました。');
    }
}
