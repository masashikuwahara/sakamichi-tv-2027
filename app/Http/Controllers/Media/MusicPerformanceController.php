<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Models\{Episode,Group,GroupPerformance,ReviewAction};
use App\Services\Media\{EpisodeRevision,GroupGenerationService,MusicPerformanceService};
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class MusicPerformanceController
{
    private function groups()
    {
        return Group::whereIn('code',GroupGenerationService::GROUP_CODES)->orderBy('id')->get();
    }

    public function index(Request $request)
    {
        $groups=$this->groups();
        $input=$request->query();
        $rules=['group'=>'nullable|integer|min:1','page'=>'integer|min:1|max:10000000','status'=>'nullable|string|in:active,revoked'];
        abort_if(array_diff_key($input,$rules) || validator($input,$rules)->fails(),422);
        $q=GroupPerformance::with(['episode.program','group','songs'=>fn($q)=>$q->orderBy('performance_order')]);
        if ($request->filled('group')) { $q->where('group_id',$input['group']); }
        if ($request->filled('status')) { $q->where('lifecycle_status',$input['status']); }
        $rows=$q->orderByDesc('id')->paginate(25)->withQueryString();
        return view('media.music-index',compact('rows','groups'));
    }

    public function create(Request $request)
    {
        if (!$request->filled('episode_id')) {
            $episodes=Episode::unmerged()->with('program')->orderByDesc('first_tv_aired_at')->orderByDesc('id')->get();
            return view('media.music-form',compact('episodes'));
        }
        abort_if(validator($request->query(),['episode_id'=>'required|integer|min:1'])->fails(),422);
        return $this->form($request->integer('episode_id'));
    }

    public function show(int $id)
    {
        return $this->form(GroupPerformance::findOrFail($id)->episode_id,$id);
    }

    private function form(int $episodeId,?int $id=null)
    {
        $revision=(new EpisodeRevision())->digest([$episodeId]);
        $episode=Episode::with(['program','groupPerformances.group'])->findOrFail($episodeId);
        $groups=$this->groups();
        $p=$id===null?null:$episode->groupPerformances()->with(['group','evidenceItem','songs'=>fn($q)=>$q->orderBy('performance_order')])->findOrFail($id);
        $history=$p?ReviewAction::where('target_type','group_performances')->where('target_id',$id)->latest('id')->get():[];
        return view('media.music-form',compact('episode','revision','p','groups','history'));
    }

    public function store(Request $request) { return $this->write($request,null); }
    public function append(Request $request,int $id) { return $this->write($request,$id); }

    private function write(Request $request,?int $id)
    {
        abort_if($request->query() || $request->isJson() || $request->allFiles(),422);
        try {
            $p=(new MusicPerformanceService())->save($request->except('_token'),$id);
        } catch (ConflictHttpException|ValidationException $e) {
            $message=$e instanceof ValidationException?$e->validator->errors()->first():$e->getMessage();
            return response()->view('media.music-form',compact('message','id'),$e instanceof ValidationException?422:409);
        }
        return redirect()->route('media.music.show',$p->id)->with('status','歌唱別枠を保存しました。個人出演は作成していません。');
    }
}
