<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\{Episode,EvidenceItem,Group,GroupPerformance,GroupPerformanceSong,Program,ReviewAction};
use App\Services\Media\Rules\CrownExclusionPolicy as Crown;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\{Rule,ValidationException};
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class MusicPerformanceService
{
    public const SOURCES=['group_official'=>'グループ公式','broadcaster'=>'放送局','program_official'=>'番組公式',
        'official_sns'=>'公式SNS','official_video'=>'公式動画'];

    private function check(bool $ok,string $msg): void
    {
        if (!$ok) { throw ValidationException::withMessages(['music'=>$msg]); }
    }

    private function record(Model $row,string $reason): void
    {
        $old=$row->exists?$row->getRawOriginal():null;
        if (!$row->saveOrFail()) { throw new \RuntimeException('保存中止'); }
        $audit=new ReviewAction(['target_type'=>$row->getTable(),'target_id'=>$row->id,'reason'=>$reason,
            'action'=>$old?'append_songs':'create','old_values'=>$old,'new_values'=>$row->refresh()->getRawOriginal()]);
        if (!$audit->saveOrFail()) { throw new \RuntimeException('監査保存中止'); }
    }

    public function save(array $input,?int $id=null): GroupPerformance
    {
        $rules=['episode_id'=>'required|integer|min:1','revision'=>'required|string|size:64',
            'songs'=>'nullable|string','reason'=>'required|string|max:2000','checked'=>'required|accepted'];
        if ($id===null) {
            $rules+=['group_id'=>'required|integer|min:1','quality'=>['required','string',Rule::in(array_keys(CandidateReviewService::QUALITY))],
                'source_class'=>['required','string',Rule::in(Crown::OFFICIAL)],
                'url'=>'required|string|max:2048|url:http,https','excerpt_or_note'=>'required|string|max:10000'];
        }
        $this->check(!array_diff_key($input,$rules),'指定できない入力があります。');
        $d=validator($input,$rules)->validate();
        foreach (['reason','excerpt_or_note'] as $field) {
            if (isset($d[$field])) {
                $this->check(preg_match('/[^\p{Z}\p{C}\s]/u',$d[$field])===1 && !preg_match('/[\p{Cc}\p{Cf}]/u',str_replace(["\r","\n"],'',$d[$field])),'理由・確認内容の空白や制御文字を確認してください。');
            }
        }
        if ($id===null) {
            $url=parse_url($d['url']);
            $this->check(!empty($url['host']) && !isset($url['user']) && !isset($url['pass']),'認証情報のない公式URLを指定してください。');
        }
        $titles=[];
        foreach (preg_split('/\R/u',$d['songs']??'') as $line) {
            $title=preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u','',$line);
            if ($title==='') { continue; }
            $this->check(mb_strlen($title)<=255 && !preg_match('/[\p{Cc}\p{Cf}]/u',$title),'曲名は制御文字を除き1曲255文字以内で入力してください。');
            $titles[]=$title;
        }
        $this->check($id===null || $titles!==[],'追記する曲名を入力してください。');
        $hint=Episode::findOrFail((int)$d['episode_id']);
        return DB::transaction(function () use ($hint,$d,$titles,$id) {
            Program::lockForUpdate()->findOrFail($hint->program_id);
            $e=Episode::lockForUpdate()->findOrFail($hint->id);
            if ($hint->program_id!==$e->program_id || $e->merged_into_episode_id ||
                !hash_equals((new EpisodeRevision())->digest([$e->id],true),$d['revision'])) {
                throw new ConflictHttpException('放送回または関連記録が変更されました。再照合してください。');
            }
            $at=$e->first_tv_aired_at;
            $this->check($at && $e->first_tv_verification->value!=='unknown' && Crown::official($e->firstTvEvidence,'first_air')
                && $e->broadcasts()->where('air_status','aired')->whereNotIn('broadcast_kind',['rerun','delayed'])
                    ->where('actual_start_at',$at->format('Y-m-d H:i:s.u'))->where('actual_end_at','>',$at->format('Y-m-d H:i:s.u'))
                    ->where('actual_end_at','<=',now('UTC'))->whereHas('channel',fn($q)=>$q->whereIn('broadcast_type',['terrestrial','bs','cs']))
                    ->whereHas('evidenceLinks',fn($l)=>$l->where('evidence_role','!=','contradicting')
                        ->whereHas('evidenceItem',fn($i)=>$i->whereIn('evidence_kind',['broadcast','first_air'])))->exists(),
                '初回の公式根拠と終了済みの局別放送実績・出典を確認してください。');
            $reason=$d['reason'];
            $order=0;
            if ($id===null) {
                $g=Group::whereIn('code',GroupGenerationService::GROUP_CODES)->lockForUpdate()->findOrFail((int)$d['group_id']);
                if ($e->groupPerformances()->where('group_id',$g->id)->lockForUpdate()->first()) {
                    throw new ConflictHttpException('このグループは同じ放送回に登録済みです。既存の記録をご確認ください。');
                }
                $proof=new EvidenceItem(['source_class'=>$d['source_class'],'evidence_kind'=>'performance','url'=>$d['url'],
                    'observed_at'=>now('UTC'),'excerpt_or_note'=>$d['excerpt_or_note']]);
                $this->record($proof,$reason);
                $p=new GroupPerformance(['episode_id'=>$e->id,'group_id'=>$g->id,'verification_status'=>$d['quality'],'evidence_item_id'=>$proof->id]);
            } else {
                $p=$e->groupPerformances()->lockForUpdate()->findOrFail($id);
                $this->check($p->lifecycle_status->value==='active' && Crown::official($p->evidenceItem,'performance')
                    && in_array($p->group->code,GroupGenerationService::GROUP_CODES,true) && $p->lock_version<4294967295,
                    '状態と歌唱の公式根拠を確認してください。');
                $order=(int)$p->songs()->max('performance_order');
                ++$p->lock_version;
            }
            $this->check($order+count($titles)<=65535,'曲順の上限を超えています。');
            $this->record($p,$reason);
            foreach ($titles as $title) {
                // Preserve title identity as in the existing fixture. No alias matching.
                $this->record(new GroupPerformanceSong(['group_performance_id'=>$p->id,'performance_order'=>++$order,
                    'song_title'=>$title,'normalized_song_title'=>$title]),$reason);
            }
            return $p;
        });
    }
}
