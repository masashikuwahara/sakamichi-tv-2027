<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Http\Controllers\Controller;
use App\Services\Media\EpisodePreviewService;
use Illuminate\Http\Request;

final class EpisodeMergeController extends Controller
{
    public function __construct(private EpisodePreviewService $service) {}

    public function review(int $episode)
    {
        return view('media.episodes.reconcile',$this->service->review($episode));
    }

    private function inputs(Request $request, bool $split): array
    {
        $id=['required','integer','min:1','max:9223372036854775807','regex:/^[1-9][0-9]*$/D'];
        $rules=['version'=>$id]+($split ? ['choices'=>['sometimes','array']] : ['target_episode_id'=>$id]);
        abort_if($request->query() || $request->isJson() || $request->allFiles()
            || array_diff_key($request->except('_token'),$rules),422);
        $v=validator($request->all(),$rules);
        abort_if($v->fails(),422,'入力を確認してください。');
        $data=$v->validated();
        foreach ($data['choices']??[] as $value) {
            abort_unless(in_array($value,[null,'keep','move'],true),422);
        }
        return $data;
    }

    public function preview(Request $request,int $episode)
    {
        $data=$this->inputs($request,false);
        return view('media.episodes.reconcile',$this->service->review($episode,(int)$data['version'],(int)$data['target_episode_id']));
    }

    public function splitPreview(Request $request,int $episode)
    {
        $data=$this->inputs($request,true);
        return view('media.episodes.reconcile',$this->service->review($episode,(int)$data['version'],null,$data['choices']??[]));
    }

    public function merge(Request $request,int $episode)
    {
        return $this->confirm($request,$episode,false);
    }

    public function split(Request $request,int $episode)
    {
        return $this->confirm($request,$episode,true);
    }

    private function confirm(Request $request,int $episode,bool $split)
    {
        $service=app(\App\Services\Media\EpisodeReconciliationService::class);
        $allowed=['reason','ticket','confirmed','_token'];
        if ($split) { $allowed[]='new'; }
        abort_if($request->query() || $request->isJson() || $request->allFiles()
            || array_diff(array_keys($request->all()),$allowed),422);
        $rules=['ticket'=>'required|string','reason'=>'required|string|max:2000','confirmed'=>'accepted'];
        if ($split) {
            $rules['new']='required|array:identifier,title,episode_no,first_tv_verification,first_tv_aired_at,content_variant,genre_override,evidence_id,evidence_source,evidence_note,evidence_url';
        }
        try {
            $d=validator($request->all(),$rules)->validate();
            $plan=$service->unpack($d['ticket']);
            abort_if($split!==($plan['target']===null),409);
            $result=$split
                ? $service->split($episode,$plan['choices'],['checked'=>'1','notes'=>null]+$d['new'],$d['reason'],$d['ticket'])
                : $service->merge($episode,$plan['target'],$plan['choices'],[],$d['reason'],$d['ticket']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->route('media.episodes.review',$episode)->withErrors($e->errors());
        } catch (\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e) {
            return response()->view('media.episodes.conflict',['message'=>$e->getMessage()],409);
        }
        return redirect()->route('media.episodes.show',$result['target_episode_id'])
            ->with('status',($split?'分割':'統合').'を完了しました。移動した明細 '.array_sum($result['moved_counts']).' 件');
    }
}
