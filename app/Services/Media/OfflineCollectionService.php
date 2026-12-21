<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\{AppearanceCandidate,CandidateEvidenceLink,CollectionRun,CoverageDay,EvidenceItem,ReviewAction,SourceDefinition,SourceRecord};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Local fixtures only. No transport, scheduler, file access or collector activation. */
final class OfflineCollectionService
{
    public static function guard(): void
    {
        if (!app()->environment('testing') || DB::connection()->getDriverName()!=='mysql'
            || DB::selectOne('SELECT DATABASE() AS db')->db!=='sakamichi_tv_2027_test'
            || DB::selectOne('SELECT @@session.time_zone AS tz')->tz!=='+00:00') {
            throw new \LogicException('Dedicated UTC test database required.');
        }
    }

    public static function assertSource(SourceDefinition $source): void
    {
        if ($source->enabled || $source->collector_class!==null || $source->source_type->value!=='other'
            || !preg_match('/\Afixture_[a-z0-9_]+\z/',$source->code)) {
            throw new \LogicException('Disabled fixture source required.');
        }
    }

    public static function fixtureUrl(mixed $url): bool
    {
        return is_string($url) && strlen($url)<=2048 && preg_match('~\Ahttps://example\.invalid/[a-zA-Z0-9_./?&=%-]+\z~D',$url)===1;
    }

    private function key(mixed $id): string
    {
        if (!is_string($id) || !preg_match('/\A[a-zA-Z][a-zA-Z0-9_-]{0,127}\z/',$id)) {
            throw new \InvalidArgumentException('Stable fixture ID required.');
        }
        return SourceVersioningService::digest(['offline-item-v1',$id]);
    }

    private function normalize(array $item): array
    {
        if (!self::fixtureUrl($item['url']??null) || !is_array($item['slots']??null)
            || array_diff_key($item,array_flip(['id','url','slots','text'])) || !is_string($item['text']??null)
            || trim($item['text'])==='' || strlen($item['text'])>60000) {
            throw new \InvalidArgumentException('Invalid item.');
        }
        $slots=[];
        foreach ($item['slots'] as $slot=>$raw) {
            $this->key($slot);
            $fields=['raw_member_text'=>null,'raw_program_text'=>null,'raw_schedule_text'=>null];
            if (!is_array($raw) || array_diff_key($raw,$fields)) { throw new \InvalidArgumentException('Invalid candidate fields.'); }
            foreach ($raw as $k=>$v) {
                if (!is_string($v) || trim($v)==='' || strlen($v)>60000) { throw new \InvalidArgumentException('Invalid raw value.'); }
                $fields[$k]=$v;
            }
            if (!$raw) { throw new \InvalidArgumentException('Missing candidate text.'); }
            $slots[$slot]=$fields;
        }
        ksort($slots,SORT_STRING);
        return ['url'=>$item['url'],'text'=>$item['text'],'slots'=>$slots];
    }

    /** One JST day per replay. Absent IDs are not proof of disappearance. */
    public function replay(string $code,string $day,string $outcome,array $items=[],array $missing=[]): array
    {
        self::guard();
        if (validator(['day'=>$day],['day'=>'required|date_format:Y-m-d'])->fails()
            || !in_array($outcome,['complete','partial','failed','unavailable'],true)
            || ($outcome!=='complete' && $missing) || ($items && !in_array($outcome,['complete','partial'],true))) {
            throw new \InvalidArgumentException('Invalid day or coverage.');
        }
        $batch=[];
        foreach ($items as $item) {
            $key=$this->key($item['id']??null);
            $payload=$this->normalize($item);
            if (isset($batch[$key]) && $batch[$key]!==$payload) { throw new \InvalidArgumentException('Conflicting snapshots.'); }
            $batch[$key]=$payload;
        }
        $gone=[];
        foreach ($missing as $id) {
            $key=$this->key($id);
            if (isset($batch[$key])) { throw new \InvalidArgumentException('Conflicting absence.'); }
            $gone[$key]=true;
        }
        return DB::transaction(function () use ($code,$day,$outcome,$batch,$gone) {
            $source=SourceDefinition::where('code',$code)->lockForUpdate()->firstOrFail();
            self::assertSource($source);
            $run=new CollectionRun(['source_definition_id'=>$source->id,'period_from'=>$day,'period_to'=>$day,
                'started_at'=>now('UTC'),'status'=>'running']);
            $this->save($run);
            $versions=new SourceVersioningService($run->id);
            $counts=['items'=>count($batch),'versions_written'=>0,'candidates_upserted'=>0,'missing'=>0];
            foreach ($batch as $key=>$payload) {
                $r=$versions->store($source->id,$key,SourceVersioningService::digest($payload),$payload,null);
                if (!$r['changed'] && !$r['returned']) { continue; }
                $counts['versions_written']+=(int)$r['changed'];
                $counts['candidates_upserted']+=$this->sync($run,$key,$r,$payload);
            }
            foreach (array_keys($gone) as $key) {
                $record=$source->sourceRecords()->where('item_key',$key)->lockForUpdate()->firstOrFail();
                if ($record->missing_since_at!==null) { continue; }
                $record->missing_since_at=$run->started_at;
                $this->save($record);
                $counts['missing']++;
                foreach ($record->appearanceCandidates()->orderBy('id')->lockForUpdate()->get() as $c) {
                    $this->flag($c,$run,'出典の消失を確認');
                    $counts['candidates_upserted']++;
                }
            }
            $coverage=$outcome==='complete' && !$batch?'complete_no_items':$outcome;
            $status=match ($outcome) { 'complete'=>'succeeded','partial'=>'partial',default=>'failed' };
            $row=$source->coverageDays()->where('target_date_jst',$day)->lockForUpdate()->first()
                ??new CoverageDay(['source_definition_id'=>$source->id,'target_date_jst'=>$day]);
            $row->fill(['coverage_status'=>$coverage,'collection_run_id'=>$run->id,'checked_at'=>now('UTC'),'notes'=>'オフライン試験']);
            $this->save($row);
            $run->fill(['finished_at'=>now('UTC'),'status'=>$status,'counts_json'=>$counts+['coverage'=>$coverage],
                'error_message'=>$status==='succeeded'?null:'オフライン試験 / '.$coverage]);
            $this->save($run);
            return ['run_id'=>$run->id,'status'=>$status,'coverage'=>$coverage]+$counts;
        });
    }

    private function sync(CollectionRun $run,string $key,array $r,array $payload): int
    {
        $pending=[];
        foreach ($payload['slots'] as $slot=>$raw) {
            $pending[SourceVersioningService::digest(['offline-candidate-v1',$run->source_definition_id,$key,$slot])]=$raw;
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
                    'evidence_kind'=>'appearance','source_class'=>'other','observed_at'=>$run->started_at,'excerpt_or_note'=>$payload['text']]);
                $this->audit($proof,$run,'架空出典を保存');
            }
            $this->audit(new CandidateEvidenceLink(['candidate_id'=>$c->id,'evidence_item_id'=>$proof->id,
                'evidence_role'=>'supporting']),$run,'候補に架空出典を追加');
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
            'reason'=>$reason,'actor'=>'offline_fixture']));
    }

    private function save(Model $row): void
    {
        if (!$row->saveOrFail()) { throw new \RuntimeException('Offline write aborted.'); }
    }
}
