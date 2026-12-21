<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\{Appearance,AppearanceCandidate,Broadcast,Episode,GroupPerformance,Program,ReviewAction};
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\{Crypt,DB};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class EpisodeReconciliationService
{
    private const TYPES=['b'=>Broadcast::class,'a'=>Appearance::class,'c'=>AppearanceCandidate::class,'g'=>GroupPerformance::class];

    public function __construct(private EpisodePreviewService $preview, private EpisodeWriteService $writer,
        private EpisodeRevision $revision) {}

    private function check(bool $valid,string $message): void
    {
        if (!$valid) { throw new ConflictHttpException($message); }
    }

    public function unpack(string $ticket): array
    {
        try {
            $data=json_decode(Crypt::decryptString($ticket),true,512,JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            throw new ConflictHttpException('プレビューを再実行してください。');
        }
        $this->check(($data['scope']??null)==='episode-reconciliation-v1','確認情報が無効です。');
        return $data;
    }

    public function merge(int $source_episode_id,int $target_episode_id,array $assignments,array $conflicts,
        string $reason,string $expected_revision): array
    {
        $this->check(!$conflicts,'重複は専用レビューが必要です。');
        return $this->commit($source_episode_id,$target_episode_id,$assignments,$reason,$expected_revision,[]);
    }

    public function split(int $source_episode_id,array $assignments,array $newEpisode,string $reason,string $expected_revision): array
    {
        return $this->commit($source_episode_id,null,$assignments,$reason,$expected_revision,$newEpisode);
    }

    private function update(Model $row,string $action,string $reason): int
    {
        $old=$row->getRawOriginal();
        $column=$row instanceof AppearanceCandidate ? 'review_revision' : 'lock_version';
        $this->check($row->$column < 4294967295,'更新番号が上限に達しています。');
        $row->$column=$row->$column+1;
        if (!$row->saveOrFail()) { throw new \RuntimeException('明細を保存できません。'); }
        $audit=new ReviewAction(['target_type'=>$row->getTable(),'target_id'=>$row->id,'action'=>$action,
            'old_values'=>$old,'new_values'=>$row->refresh()->getRawOriginal(),'reason'=>$reason,'actor'=>'local_admin']);
        if (!$audit->saveOrFail()) { throw new \RuntimeException('操作履歴を保存できません。'); }
        return $audit->id;
    }

    private function commit(int $id,?int $target,array $choices,string $reason,string $ticket,array $new): array
    {
        $data=$this->unpack($ticket);
        $this->check($data['source']===$id && $data['target']===$target && $data['choices']===$choices,
            'プレビューと確定対象が異なります。');
        $reason=preg_replace('/\A[\p{Z}\s]+|[\p{Z}\s]+\z/u','',$reason);
        if (!$reason || mb_strlen($reason)>2000 || preg_match('/[\p{Cf}\p{Cc}]/u',str_replace(["\r","\n"],'',$reason))) {
            throw ValidationException::withMessages(['reason'=>'理由は1〜2000文字で入力してください。']);
        }
        $program=Episode::findOrFail($id)->program_id;
        return DB::transaction(function () use ($id,$target,$choices,$reason,$data,$program,$new) {
            Program::lockForUpdate()->findOrFail($program);
            $ids=array_values(array_filter([$id,$target]));
            sort($ids,SORT_NUMERIC);
            $parents=[];
            foreach ($ids as $key) { $parents[$key]=Episode::lockForUpdate()->findOrFail($key); }
            $source=$parents[$id];
            $this->check($source->program_id===$program && hash_equals($data['digest'],$this->revision->digest($ids,true)),
                'プレビュー後に変更がありました。再確認してください。');
            $view=$this->preview->review($id,$source->lock_version,$target,$target ? null : $choices);
            $this->check(!$view['issues'] && !array_diff_key($view['source']['rows'],$choices)
                && !array_diff_key($choices,$view['source']['rows']),'重複・未割当・関連の矛盾があります。');
            $action=$target ? 'merge' : 'split';
            $audit=[];
            if ($target) {
                $dest=$parents[$target];
                $this->check(!array_diff($choices,['move']),'統合には全件移動が必要です。');
            } else {
                $proof=$source->firstTvEvidence;
                $this->check($source->first_tv_verification->value!=='unknown' && $source->first_tv_aired_at
                    && $proof?->evidence_kind->value==='first_air' && in_array($proof->source_class->value,EpisodeWriteService::OFFICIAL,true),
                    '元の回の初回放送と公式根拠を先に確認してください。');
                $this->check(in_array($new['first_tv_verification']??null,['confirmed','provisional'],true)
                    && in_array($new['content_variant']??null,['new_revision','special','standard'],true),
                    '新しい回の初回と内容区分を確認してください。');
                $dest=$this->writer->createEpisode(['program_id'=>$program,'reason'=>$reason]+$new);
                if (!isset($new['evidence_id']) || trim((string)$new['evidence_id'])==='') {
                    $audit[]=ReviewAction::where('target_type','evidence_items')->where('target_id',$dest->first_tv_evidence_item_id)
                        ->where('action','create')->firstOrFail()->id;
                }
                $audit[]=ReviewAction::where('target_type','episodes')->where('target_id',$dest->id)->where('action','create')->firstOrFail()->id;
            }
            $reason="[$action #$id → #$dest->id] ".$reason;
            $counts=array_fill_keys(['broadcasts','appearances','appearance_candidates','group_performances'],0);
            foreach ($choices as $key=>$choice) {
                $class=self::TYPES[$key[0]];
                $row=$class::where('episode_id',$id)->lockForUpdate()->findOrFail((int)substr($key,1));
                if ($row instanceof Broadcast) {
                    $this->check($row->air_status->value!=='aired' || $row->actual_start_at!==null,'放送済みの実開始を確認してください。');
                    $this->writer->checkFirst($choice==='move' ? $dest : $source,$row);
                }
                if ($choice!=='move') { continue; }
                if (!$target && ($row instanceof Appearance || $row instanceof GroupPerformance)) {
                    foreach (['first_tv_aired_at','first_tv_verification','genre_override','content_variant','crown_override'] as $field) {
                        $this->check($source->getRawOriginal($field)===$dest->getRawOriginal($field),
                            '出演・歌唱の集計条件が変わるため再審査が必要です。');
                    }
                }
                $row->episode_id=$dest->id;
                $audit[]=$this->update($row,$action,$reason);
                $counts[$row->getTable()]++;
            }
            if ($target) { $source->merged_into_episode_id=$dest->id; }
            $audit[]=$this->update($source,$action,$reason);
            if ($target) { $audit[]=$this->update($dest,$action,$reason); }
            return ['target_episode_id'=>$dest->id,'moved_counts'=>$counts,'audit_ids'=>$audit];
        });
    }
}
