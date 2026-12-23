<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Http\Controllers\Controller;
use App\Services\Media\{CandidateReviewService,CandidateQueryService};
use App\Services\Media\ScheduleMatchService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class CandidateReviewController extends Controller
{
    private const ID=['required','integer','min:1','max:9223372036854775807','regex:/\A[1-9][0-9]*\z/'];

    public function __construct(private CandidateReviewService $service,private CandidateQueryService $query) {}

    public function review(Request $request,int $candidate)
    {
        $target=null;
        if ($request->query()) {
            abort_if(array_diff_key($request->query(),['target'=>true])
                || validator($request->query(),['target'=>self::ID])->fails()
                || (int)$request->query('target')===$candidate,422);
            $target=$this->query->detail((int)$request->query('target'));
        }
        return view('media.candidates.review',['c'=>$this->query->detail($candidate),'target'=>$target,
            'reasons'=>CandidateReviewService::REASONS]);
    }

    public function hold(Request $request,int $candidate) { return $this->change($request,$candidate,'hold'); }
    public function reject(Request $request,int $candidate) { return $this->change($request,$candidate,'reject'); }
    public function markDuplicate(Request $request,int $candidate) { return $this->change($request,$candidate,'duplicate'); }

    private function change(Request $r,int $id,string $op)
    {
        $rules=['expected_revision'=>self::ID,'reason'=>'required|string|max:2000']+match($op) {
            'reject'=>['reason_code'=>'required|string','confirmed'=>'accepted'],
            'duplicate'=>['target'=>self::ID,'target_revision'=>self::ID,'confirmed'=>'accepted'],
            'hold'=>['url'=>'nullable|string','source_class'=>'nullable|string','excerpt_or_note'=>'nullable|string'],
        };
        $data=$r->except('_token');
        abort_if($r->query() || $r->isJson() || $r->allFiles() || array_diff_key($data,$rules),422);
        try {
            $v=validator($data,$rules,['reason.required'=>'理由を入力してください。','reason_code.required'=>'除外理由を選択してください。',
                'confirmed.accepted'=>'内容の確認が必要です。'])->validate();
            $rev=(int)$v['expected_revision'];
            match($op) {
                'hold'=>$this->service->hold($id,$v['reason'],$rev,array_filter(array_intersect_key($v,
                    array_flip(['url','source_class','excerpt_or_note'])),fn($x)=>$x!==null && $x!=='')),
                'reject'=>$this->service->reject($id,$v['reason_code'],$v['reason'],$rev),
                'duplicate'=>$this->service->markDuplicate($id,(int)$v['target'],(int)$v['target_revision'],$v['reason'],$rev),
            };
        } catch (ConflictHttpException|ValidationException $e) {
            return response()->view('media.candidates.notice',['id'=>$id,
                'message'=>$e instanceof ValidationException ? $e->validator->errors()->first() : $e->getMessage()],
                $e instanceof ValidationException ? 422 : 409);
        }
        return redirect()->route('media.candidates.show',$id)->with('status','候補の審査結果を保存しました。');
    }

    public function approval(int $candidate)
    {
        $c=$this->query->detail($candidate);
        abort_unless($c->review_status->value==='awaiting_evidence',409);
        $members=\App\Models\Member::orderBy('canonical_name')->orderBy('id')->get(['id','canonical_name']);
        $episodes=\App\Models\Episode::with('program:id,canonical_name')->unmerged()->orderByDesc('id')->get();
        $matches=$this->service->matches($c);
        $names=['member'=>$members->pluck('canonical_name','id'),
            'program'=>\App\Models\Program::whereIn('id',$matches['program']['candidates'])->pluck('canonical_name','id')];
        $suggestions=(new ScheduleMatchService())->suggest($c);
        $members=$members->sortBy(fn($m)=>in_array($m->id,$matches['member']['candidates'],true)?0:
            (in_array($m->id,$suggestions['memberIds']??[],true)?1:2));
        $episodes=$episodes->sortBy(fn($e)=>in_array($e->id,$suggestions['episodeIds']??[],true)?0:
            (in_array($e->program_id,$matches['program']['candidates'],true)?1:
                (in_array($e->program_id,$suggestions['programIds']??[],true)?2:3)));
        return view('media.candidates.approval',compact('c','members','episodes','matches','names','suggestions'));
    }

    public function previewApproval(Request $request,int $candidate)
    {
        return $this->processApproval($request,$candidate,false);
    }

    public function approve(Request $request,int $candidate)
    {
        return $this->processApproval($request,$candidate,true);
    }

    private function processApproval(Request $request,int $candidate,bool $save)
    {
        abort_if($request->query() || $request->isJson() || $request->allFiles(),422);
        \App\Models\AppearanceCandidate::findOrFail($candidate);
        $data=$request->except('_token');
        try {
            if (!$save) {
                return view('media.candidates.approval-preview',$this->service->previewApproval($candidate,$data));
            }
            $result=$this->service->approve($candidate,$data);
            return redirect()->route('media.candidates.show',$candidate)
                ->with('status','出演実績 #'.$result['appearance_id'].' に紐づけました。集計結果は更新していません。');
        } catch (ConflictHttpException|ValidationException $e) {
            return response()->view('media.candidates.notice',['id'=>$candidate,
                'message'=>$e instanceof ValidationException ? $e->validator->errors()->first() : $e->getMessage()],
                $e instanceof ValidationException ? 422 : 409);
        }
    }
}
