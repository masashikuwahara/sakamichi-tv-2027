<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Models\{Appearance,AppearanceEvidenceLink,EvidenceItem,Group,Member,Program,ReviewAction};
use App\Services\Media\{AppearanceEligibilityService,AppearanceMutationService,CandidateReviewService as Review};
use App\Services\Media\Rules\CrownExclusionPolicy as Crown;
use App\Support\BroadcastDateTime as Time;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class AppearanceController
{
    private const WITH=['episode.program','member','memberMembership.group','memberMembership.generation'];
    private const STATES=['active'=>'有効','revoked'=>'取消済み'];
    private const DECISIONS=['countable'=>'集計対象','excluded'=>'集計対象外','needs_review'=>'確認待ち'];

    private function result(Appearance $a): array
    {
        return (new AppearanceEligibilityService())->evaluate($a->id,Time::yearBounds(2027),'2027-v1');
    }

    public function index(Request $request)
    {
        $fields=['group'=>['出演時グループ',Group::orderBy('id')->pluck('name','id')->all()],
            'member'=>['メンバー',Member::orderBy('canonical_name')->pluck('canonical_name','id')->all()],
            'program'=>['番組',Program::orderBy('canonical_name')->pluck('canonical_name','id')->all()],
            'type'=>['出演形態',Review::TYPES],'quality'=>['採用品質',Review::QUALITY],
            'status'=>['有効性',self::STATES],'decision'=>['2027年の判定',self::DECISIONS],
            'missing'=>['出演根拠',['yes'=>'公式根拠不足のみ']],'drama'=>['ジャンル',['yes'=>'ドラマのみ']]];
        $rules=['from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d','page'=>'integer|min:1|max:10000000'];
        foreach ($fields as $key=>[, $choices]) {
            $rules[$key]=['nullable','string',\Illuminate\Validation\Rule::in(array_keys($choices))];
        }
        $input=$request->query();
        abort_if(array_diff_key($input,$rules) || Validator::make($input,$rules)->fails(),422);
        $f=array_filter($input,fn($v)=>$v!==null && $v!=='');
        abort_if(isset($f['from'],$f['to']) && $f['from']>=$f['to'],422);
        $q=Appearance::with(self::WITH)->withCount('evidenceLinks')->orderByDesc('id');
        foreach (['member'=>'member_id','type'=>'appearance_type','quality'=>'verification_status','status'=>'lifecycle_status'] as $k=>$col) {
            if (isset($f[$k])) { $q->where($col,$f[$k]); }
        }
        if (isset($f['group'])) { $q->forMembershipGroup((int)$f['group']); }
        $q->whereHas('episode',function($e) use ($f) {
            if (isset($f['program'])) { $e->where('program_id',$f['program']); }
            foreach (['from'=>'>=','to'=>'<'] as $key=>$op) {
                if (isset($f[$key])) {
                    $e->where('first_tv_aired_at',$op,Time::toUtc(new \DateTimeImmutable($f[$key],new \DateTimeZone('Asia/Tokyo'))));
                }
            }
            if (isset($f['drama'])) {
                $e->where(fn($g)=>$g->where('genre_override','drama')->orWhere(fn($h)=>$h->whereNull('genre_override')
                    ->whereHas('program',fn($p)=>$p->where('default_genre','drama'))));
            }
        });
        $service=new AppearanceEligibilityService();
        $period=Time::yearBounds(2027);
        $results=[];
        if (isset($f['decision']) || isset($f['missing'])) {
            $page=(int)($f['page']??1);
            $total=0;
            $items=[];
            foreach ($q->lazy(100)->chunk(100) as $chunk) {
                $part=$chunk->all();
                $batch=$service->evaluateBatch($part,$period,'2027-v1');
                foreach ($part as $a) {
                    $r=$batch[$a->id];
                    if (isset($f['decision']) && $r['decision']!==$f['decision']) { continue; }
                    if (isset($f['missing']) && !in_array('EVIDENCE_INSUFFICIENT',$r['reason_codes'],true)) { continue; }
                    if (intdiv($total++,25)===$page-1) { $items[]=$a; $results[$a->id]=$r; }
                }
            }
            $rows=new LengthAwarePaginator($items,$total,25,$page,['path'=>$request->url()]);
        } else {
            $rows=$q->paginate(25);
            $results=$service->evaluateBatch($rows->getCollection(),$period,'2027-v1');
        }
        $rows->withQueryString();
        return view('media.appearances-index',compact('fields','rows','results','f'));
    }

    public function show(Request $request,int $id)
    {
        $a=Appearance::with([...self::WITH,'candidates','evidenceLinks.evidenceItem'])->findOrFail($id);
        $result=$this->result($a);
        $history=ReviewAction::where('target_type','appearances')->where('target_id',$id)->latest('id')->get();
        $proofs=$a->evidenceLinks->filter(fn($l)=>in_array($l->evidence_role->value,['primary','supporting'],true)
            && Crown::official($l->evidenceItem,'appearance'));
        $detached=AppearanceEvidenceLink::where('appearance_id',$id)
            ->whereRaw('NOT ('.AppearanceEvidenceLink::CONNECTED_SQL.')')->with('evidenceItem')->orderBy('id')->get();
        $lookup=null;
        if ($request->has("lookup")) {
            abort_unless(ctype_digit((string)$request->integer('lookup')) && is_scalar($request->query('lookup'))
                && (string)$request->integer('lookup')===$request->query('lookup'),422);
            $lookup=EvidenceItem::find($request->integer('lookup'));
        }
        return view('media.appearances-show',compact('a','history','result','proofs','lookup','detached'));
    }

    public function update(Request $request,int $id,AppearanceMutationService $service)
    {
        $input=$request->except('_token');
        $rules=['action'=>'required|string|in:correct,revoke,reactivate,attach,detach,reconnect','reason'=>'required|string|max:2000',
            'revision'=>'required|integer|min:1','confirm'=>'required|accepted','proof'=>'sometimes|integer|min:1',
            'type'=>'sometimes|string','quality'=>'sometimes|string','excluded'=>'sometimes|in:1'];
        abort_if($request->query() || $request->isJson() || array_diff_key($input,$rules),422);
        try {
            $d=Validator::make($input,$rules)->validate();
            $service->change($id,$d['action'],$d['reason'],(int)$d['revision'],$d);
        } catch (ConflictHttpException|ValidationException $e) {
            return response()->view('media.appearances-notice',['id'=>$id,
                'message'=>$e instanceof ValidationException?$e->validator->errors()->first():$e->getMessage()],
                $e instanceof ValidationException?422:409);
        }
        return redirect()->route('media.appearances.show',$id)->with('status','出演実績と操作履歴を保存しました。集計結果は未更新です。');
    }
}
