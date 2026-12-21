<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Http\Requests\Media\EpisodeWriteRequest;
use App\Models\EvidenceItem;
use App\Services\Media\EpisodeWriteService;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Program;
use App\Services\Media\EpisodeQueryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class EpisodeController extends Controller
{
    private const LABELS = [
        'first_tv_verification'=>['confirmed'=>'確認済み','provisional'=>'簡易採用','unknown'=>'未確認'],
        'air_status'=>['scheduled'=>'予定','aired'=>'放送済み','cancelled'=>'中止','postponed'=>'延期','unknown'=>'不明'],
        'broadcast_kind'=>['original'=>'初回','simulcast'=>'同時放送','delayed'=>'遅れ放送','rerun'=>'再放送','revised'=>'再編集','unknown'=>'不明'],
    ];

    private const DETAIL = [
        'genres'=>['variety'=>'バラエティ','news_info'=>'ニュース・情報','quiz'=>'クイズ','talk'=>'トーク','drama'=>'ドラマ','music'=>'音楽','documentary'=>'ドキュメンタリー','sports'=>'スポーツ','other'=>'その他','unknown'=>'不明'],
        'sources'=>['group_official'=>'グループ公式','broadcaster'=>'放送局','program_official'=>'番組公式','epg'=>'電子番組表','official_sns'=>'公式SNS','official_video'=>'公式動画','other'=>'その他'],
        'evidence'=>['appearance'=>'出演','broadcast'=>'放送','first_air'=>'初回放送','rerun'=>'再放送','membership'=>'所属','crown'=>'冠番組','role'=>'役割','performance'=>'歌唱','other'=>'その他'],
        'roles'=>['primary'=>'主根拠','supporting'=>'補足','contradicting'=>'反証','first_air'=>'初回放送','rerun'=>'再放送','membership'=>'所属','role'=>'役割','crown'=>'冠番組'],
    ];

    public function __construct(private readonly EpisodeQueryService $service) {}

    public function index(Request $request)
    {
        $date = ['nullable','string','date_format:Y-m-d\TH:i','regex:/\A(?:1[0-9]{3}|[2-9][0-9]{3})-/'];
        $id = ['nullable','integer','min:1'];
        $rules = [
            'program_id'=>$id, 'channel_id'=>$id, 'episode_no'=>['nullable','string','max:64'],
            'from'=>$date, 'until'=>$date, 'page'=>['nullable','integer','between:1,1000000'],
            'per_page'=>['nullable','integer','in:20,50,100'],
            'sort'=>['nullable','string','in:newest,oldest,id'],
        ];
        foreach (self::LABELS as $key=>$values) {
            $rules[$key] = ['nullable','string',Rule::in(array_keys($values))];
        }
        $v = Validator::make($request->query(), $rules);
        $invalid = fn()=>response('検索条件を確認してください。終了日時は開始日時より後を指定してください。',422);
        if (array_diff_key($request->query(), $rules) || $v->fails()) { return $invalid(); }
        $filters = array_filter($v->validated(), static fn($x)=>$x !== null && $x !== '');
        if (isset($filters['from'],$filters['until']) && $filters['from'] >= $filters['until']) { return $invalid(); }
        try { $episodes = $this->service->search($filters); }
        catch (\InvalidArgumentException) { return $invalid(); }
        $options = self::LABELS + [
            'program_id'=>Program::orderBy('canonical_name')->orderBy('id')->pluck('canonical_name','id'),
            'channel_id'=>Channel::orderBy('name')->orderBy('id')->pluck('name','id'),
            'sort'=>['newest'=>'初回が新しい順','oldest'=>'初回が古い順','id'=>'登録ID降順'],
            'per_page'=>[20=>'20件',50=>'50件',100=>'100件'],
        ];
        return view('media.episodes.index',compact('episodes','filters','options'));
    }

    public function show(int $episode)
    {
        return view('media.episodes.show',['episode'=>$this->service->detail($episode),'options'=>self::LABELS + self::DETAIL]);
    }

    public function create() { return $this->form(null,false,null); }
    public function edit(int $episode) { return $this->form($episode,false,null); }
    public function createBroadcast(int $episode) { return $this->form($episode,true,null); }
    public function editBroadcast(int $episode,int $broadcast) { return $this->form($episode,true,$broadcast); }

    private function form(?int $id,bool $airing,?int $bid)
    {
        $episode=$id===null ? null : $this->service->detail($id);
        abort_if($episode?->merged_into_episode_id!==null,409,'統合済みの放送回です。');
        $broadcast=$bid===null ? null : $episode->broadcasts->firstWhere('id',$bid);
        abort_if($bid!==null && !$broadcast,404);
        $target=$this->formUrl($id,$airing,$bid);
        $options=self::LABELS+self::DETAIL;
        $options['programs']=$id===null ? Program::orderBy('canonical_name')->get(['id','canonical_name']) : [];
        $options['channels']=$airing ? Channel::orderBy('name')->get(['id','name','region']) : [];
        $proofs=EvidenceItem::query()->whereIn('evidence_kind',$airing?['broadcast','rerun']:['first_air'])
            ->when(!$airing,fn($q)=>$q->whereIn('source_class',EpisodeWriteService::OFFICIAL))
            ->latest('id')->limit(50)->get(['id','evidence_kind','source_class','excerpt_or_note']);
        return view('media.episodes.form',compact('episode','broadcast','airing','options','proofs','target'));
    }

    private function formUrl(?int $id,bool $airing,?int $bid): string
    {
        if (!$airing) { return $id===null ? route('media.episodes.create') : route('media.episodes.edit',$id); }
        return $bid===null ? route('media.episodes.broadcasts.create',$id)
            : route('media.episodes.broadcasts.edit',[$id,$bid]);
    }

    public function store(EpisodeWriteRequest $request)
    {
        return $this->write($request,null,false,null);
    }

    public function update(EpisodeWriteRequest $request,int $episode)
    {
        return $this->write($request,$episode,false,null);
    }

    public function storeBroadcast(EpisodeWriteRequest $request,int $episode)
    {
        return $this->write($request,$episode,true,null);
    }

    public function updateBroadcast(EpisodeWriteRequest $request,int $episode,int $broadcast)
    {
        return $this->write($request,$episode,true,$broadcast);
    }

    private function write(EpisodeWriteRequest $request,?int $id,bool $airing,?int $bid)
    {
        $service=app(EpisodeWriteService::class);
        $target=$this->formUrl($id,$airing,$bid);
        $data=$request->payload();
        try {
            $row=match (true) {
                $id===null=>$service->createEpisode($data),
                !$airing=>$service->updateEpisode($id,$data),
                $bid===null=>$service->createBroadcast($id,$data),
                default=>$service->updateBroadcast($id,$bid,$data),
            };
        } catch (ValidationException $e) {
            return redirect($target)->withErrors($e->errors())->withInput($request->retryInput($target));
        } catch (ConflictHttpException) {
            return response()->view('media.master.conflict',['reloadUrl'=>$target],409);
        }
        return redirect()->route('media.episodes.show',$id ?? $row->id)
            ->with('status',$airing ? '局別放送を保存しました。' : '放送回を保存しました。');
    }
}
