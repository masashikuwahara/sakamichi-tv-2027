<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\{AppearanceCandidate,CandidateEvidenceLink,CollectionRun,EvidenceItem,ReviewAction};
use Illuminate\Database\Eloquent\Model;

trait WritesScheduleCandidates
{
    private function sync(CollectionRun $run,string $key,array $r,array $payload): int
    {
        $pending=[];
        foreach ($payload['slots'] as $slot=>$raw) {
            $pending[SourceVersioningService::digest([self::IMPORTED?'schedule-candidate-v1':'offline-candidate-v1',$run->source_definition_id,$key,$slot])]=$raw;
        }
        $current=AppearanceCandidate::where('source_record_id',$r['record_id'])->orderBy('id')->lockForUpdate()->get();
        $affected=0;
        $proof=null;
        foreach ($current as $candidate) {
            if (!isset($pending[$candidate->candidate_key])) {
                $this->flag($candidate,$run,'掲載内容から候補が消失');
                $affected++;
            }
        }
        $byKey=$current->keyBy('candidate_key');
        foreach ($pending as $candidateKey=>$raw) {
            $c=$byKey->get($candidateKey);
            if ($c) {
                $c->fill($raw);
                $this->flag($c,$run,$r['returned']?'出典の再掲載':'出典版の変更');
            } else {
                $c=new AppearanceCandidate($raw+['source_record_id'=>$r['record_id'],'candidate_key'=>$candidateKey]);
                $this->audit($c,$run,'出典から新規候補を作成');
            }
            $affected++;
            if (!$r['changed']) { continue; }
            if (!$proof) {
                $proof=new EvidenceItem(['source_record_version_id'=>$r['version_id'],'url'=>$payload['url'],
                    'evidence_kind'=>self::IMPORTED?'other':'appearance',
                    'source_class'=>self::IMPORTED?'group_official':'other','observed_at'=>$run->started_at,'excerpt_or_note'=>$payload['text']]);
                $this->audit($proof,$run,self::IMPORTED?'保存した出演予定を記録':'架空出典を保存');
            }
            $this->audit(new CandidateEvidenceLink(['candidate_id'=>$c->id,'evidence_item_id'=>$proof->id,
                'evidence_role'=>'supporting']),$run,self::IMPORTED?'候補に出演予定を追加':'候補に架空出典を追加');
        }
        return $affected;
    }

    private function flag(AppearanceCandidate $c,CollectionRun $run,string $reason): void
    {
        if ($c->review_revision>=4294967295) { throw new \OverflowException('Revision limit.'); }
        $c->review_revision++;
        $c->requires_recheck_at=$run->started_at;
        $c->recheck_reason=$reason;
        $this->audit($c,$run,$reason);
    }

    private function audit(Model $row,CollectionRun $run,string $reason): void
    {
        $before=$row->exists?$row->getRawOriginal():null;
        $this->save($row);
        $this->save(new ReviewAction(['target_type'=>$row->getTable(),'target_id'=>$row->id,'action'=>$before?'recheck':'create',
            'old_values'=>$before,'new_values'=>$row->refresh()->getRawOriginal()+['collection_run_id'=>$run->id],
            'reason'=>$reason,'actor'=>self::IMPORTED?'schedule_import':'offline_fixture']));
    }

    private function save(Model $row): void
    {
        if (!$row->saveOrFail()) { throw new \RuntimeException(self::IMPORTED?'Schedule write aborted.':'Offline write aborted.'); }
    }
}
