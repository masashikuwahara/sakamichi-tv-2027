<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\{AppearanceCandidate, Episode};
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\{ConflictHttpException, UnprocessableEntityHttpException};

final class EpisodePreviewService
{
    private function snapshot(int $id): array
    {
        $e=Episode::with(['program','mergedEpisodes','broadcasts.channel','broadcasts.evidenceLinks',
            'broadcasts.reruns','appearances.member','appearances.evidenceLinks',
            'groupPerformances.group','groupPerformances.songs'])->findOrFail($id);
        if ($e->merged_into_episode_id) {
            throw new ConflictHttpException('統合済みです。統合先を開いてください。');
        }
        $candidates=AppearanceCandidate::with('evidenceLinks')->where('episode_id',$id)
            ->orWhereIn('appearance_id',$e->appearances->modelKeys())->get();
        $rows=$warnings=[];
        $add=static function ($key,$label,$proofs,$unique=null,$parent=null) use (&$rows) {
            $rows[$key]=compact('label','proofs','unique','parent');
        };
        foreach ($e->broadcasts as $b) {
            $at=($b->actual_start_at ?? $b->scheduled_start_at)?->setTimezone('Asia/Tokyo')->format('Y/m/d H:i') ?? '日時未定';
            $kind=['original'=>'初回','simulcast'=>'同時放送','delayed'=>'遅れ放送','rerun'=>'再放送','revised'=>'再編集','unknown'=>'不明'][$b->broadcast_kind->value];
            $state=['scheduled'=>'予定','aired'=>'放送済み','cancelled'=>'中止','postponed'=>'延期','unknown'=>'不明'][$b->air_status->value];
            $add("b$b->id" ,"局別放送 #$b->id ".$b->channel->name." $at $kind ／ $state".($b->rerun_of_broadcast_id?" 元放送 #$b->rerun_of_broadcast_id":""),
                $b->evidenceLinks->pluck('evidence_item_id')->all(),'b'.$b->broadcast_key,
                $b->rerun_of_broadcast_id ? 'b'.$b->rerun_of_broadcast_id : null);
            if ($b->reruns->contains(fn($r)=>$r->episode_id!==$id)) { $warnings[]="放送 #$b->id に他の回の再放送が関連しています。"; }
        }
        foreach ($e->appearances as $a) {
            $add("a$a->id","出演 #$a->id ".$a->member->canonical_name.($a->lifecycle_status->value==='revoked'?'（取消済み）':''),
                $a->evidenceLinks->pluck('evidence_item_id')->all(),'a'.$a->member_id);
        }
        foreach ($candidates as $c) {
            $add("c$c->id","出演候補 #$c->id ".$c->raw_member_text.($c->appearance_id?" 出演 #$c->appearance_id":"").($c->source_record_id?" 出典レコード #$c->source_record_id":''),
                $c->evidenceLinks->pluck('evidence_item_id')->all(),null,$c->appearance_id ? 'a'.$c->appearance_id : null);
            if ($c->episode_id!==$id) { $warnings[]="候補 #$c->id の放送回と出演の関連を再確認してください。"; }
        }
        foreach ($e->groupPerformances as $g) {
            $add("g$g->id","歌唱 #$g->id ".$g->group->name.'（'.$g->songs->count().'曲）'.($g->lifecycle_status->value==='revoked'?'取消済み':''),
                array_filter([$g->evidence_item_id]),'g'.$g->group_id);
        }
        foreach ($rows as $item) {
            if ($item['parent'] && !isset($rows[$item['parent']])) { $warnings[]=$item['label'].' の参照先が別の回にあります。'; }
        }
        if ($e->mergedEpisodes->isNotEmpty()) { $warnings[]='統合元あり。多段参照を確認してください。'; }
        return compact('e','rows','warnings');
    }

    public function review(int $id, ?int $version=null, ?int $target=null, ?array $choices=null): array
    {
        return DB::transaction(function () use ($id,$version,$target,$choices) {
            $source=$this->snapshot($id);
            $e=$source['e'];
            if ($version!==null && $version!==$e->lock_version) {
                throw new ConflictHttpException('放送回が更新されています。画面を開き直してください。');
            }
            $other=null;
            $issues=$source['warnings'];
            if ($target!==null) {
                $other=$this->snapshot($target);
                $t=$other['e'];
                if ($id===$target || $t->program_id!==$e->program_id) {
                    throw new UnprocessableEntityHttpException('同じ番組の別の放送回を指定してください。');
                }
                $issues=array_merge($issues,$other['warnings']);
                $keys=[];
                foreach ($other['rows'] as $r) {
                    if ($r['unique']!==null) { $keys[$r['unique']]=$r['label']; }
                }
                foreach ($source['rows'] as $r) {
                    if (isset($keys[$r['unique']])) { $issues[]='重複レビュー　'.$r['label'].' ↔ '.$keys[$r['unique']]; }
                }
                foreach (['first_tv_aired_at'=>'初回日時','first_tv_verification'=>'初回確認状態',
                    'first_tv_evidence_item_id'=>'初回根拠','content_variant'=>'内容区分','genre_override'=>'ジャンル',
                    'crown_override'=>'冠指定','crown_override_evidence_item_id'=>'冠根拠'] as $key=>$label) {
                    if ($e->getRawOriginal($key)!==$t->getRawOriginal($key)) { $issues[]=$label.'が異なります。'; }
                }
            }
            if ($choices!==null) {
                if (array_diff_key($choices,$source['rows'])) { throw new UnprocessableEntityHttpException('対象外の明細です。'); }
                foreach ($source['rows'] as $key=>$r) {
                    if (!in_array($choices[$key]??null,['keep','move'],true)) { $issues[]=$r['label'].' が未割当です。'; }
                    elseif ($r['parent'] && ($choices[$r['parent']]??null)!==$choices[$key]) {
                        $issues[]=$r['label'].' と参照先の割り当てが一致しません。';
                    }
                }
                if (!in_array('move',$choices,true) || !in_array('keep',$choices,true)) { $issues[]='元の回と新しい回の両方に明細を割り当ててください。'; }
            }
            $targets=Episode::unmerged()->where('program_id',$e->program_id)->where('id','<>',$id)->orderByDesc('id')->get(['id','title','episode_no','first_tv_aired_at']);
            $ticket=null;
            if (!$issues && ($other || $choices!==null)) {
                $digest=(new EpisodeRevision())->digest(array_filter([$id,$target]));
                $ticket=\Illuminate\Support\Facades\Crypt::encryptString(json_encode([
                    'scope'=>'episode-reconciliation-v1','source'=>$id,'target'=>$target,
                    'choices'=>$choices ?? array_fill_keys(array_keys($source['rows']),'move'),'digest'=>$digest,
                ],JSON_THROW_ON_ERROR));
            }
            return compact('ticket','targets','source','other','issues','choices');
        });
    }
}
