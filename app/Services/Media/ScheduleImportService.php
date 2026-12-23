<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\{CollectionRun,SourceDefinition};
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class ScheduleImportService
{
    use WritesSourceVersions, WritesScheduleCandidates;

    private const IMPORTED=true;

    /** A local monthly snapshot is not proof of complete coverage or an actual broadcast. */
    public function import(string $code,string $month,string $html,bool $save=false): array
    {
        return $this->importMany($month,[$code=>$html],$save)[$code];
    }

    /** Validate every snapshot before taking any lock or starting a write. */
    public function importMany(string $month,array $pages,bool $save=false): array
    {
        if (!app()->runningInConsole() || !app()->environment('local','testing')) {
            throw new \LogicException('LOCAL_CLI_ONLY');
        }
        if (!$pages) { throw new \InvalidArgumentException('NO_PAGES'); }
        $batches=$results=[];
        foreach ($pages as $code=>$html) {
            try {
                [$batches[$code],$results[$code]]=$this->prepare($code,$month,$html);
            } catch (\Throwable $e) {
                if (count($pages)===1) { throw $e; }
                throw new \UnexpectedValueException((string)$code,0,$e);
            }
        }
        if (!$save) { return $results; }

        $testing=app()->environment('testing');
        $db=DB::connection();
        if (!$testing && $month<'2027-01') { throw new \LogicException('PRE_2027_PREVIEW_ONLY'); }
        if ($db->getDriverName()!=='mysql' || config('app.timezone')!=='UTC'
            || (!$testing && $db->transactionLevel()!==0)) { throw new \LogicException('DB_GUARD'); }
        $state=$db->selectOne('SELECT DATABASE() AS db, @@session.time_zone AS tz, @@foreign_key_checks AS fk',[],false);
        if ($state->db!==($testing?'sakamichi_tv_2027_test':'sakamichi_tv_2027') || $state->tz!=='+00:00' || (int)$state->fk!==1) {
            throw new \LogicException('DB_GUARD');
        }
        $codes=array_keys($pages);
        sort($codes,SORT_STRING);
        $held=[];
        try {
            foreach ($codes as $code) {
                $lock='sktv:collection:'.$code;
                if ((int)$db->selectOne('SELECT IS_FREE_LOCK(?) AS available',[$lock],false)->available!==1
                    || (int)$db->selectOne('SELECT GET_LOCK(?,0) AS held',[$lock],false)->held!==1) {
                    throw new ConflictHttpException('SOURCE_BUSY');
                }
                $held[]=$lock;
            }
            return $db->transaction(function() use ($month,$pages,$batches,$results) {
                foreach ($pages as $code=>$html) {
                    $results[$code]=$this->persist($code,$month,$html,$batches[$code],$results[$code]);
                }
                return $results;
            });
        } finally {
            foreach (array_reverse($held) as $lock) {
                $db->selectOne('SELECT RELEASE_LOCK(?) AS released',[$lock],false);
            }
        }
    }

    private function prepare(string $code,string $month,string $html): array
    {
        $parser=match ($code) {
            NogiSchedule::SOURCE=>new NogiSchedule(),
            SakuraSchedule::SOURCE=>new SakuraSchedule(),
            HinataSchedule::SOURCE=>new HinataSchedule(),
            default=>throw new \InvalidArgumentException('UNKNOWN_SOURCE'),
        };
        $result=$parser->parse($html,$month);
        if ($result['warnings'] || !$result['items'] || $result['source']!==$code) {
            throw new \UnexpectedValueException('INCOMPLETE_PARSE');
        }
        $batch=[];
        $slots=0;
        foreach ($result['items'] as $entry) {
            if (!str_starts_with($entry['listing_day'],$month.'-') || !$entry['slots']) {
                throw new \UnexpectedValueException('INVALID_ENTRY');
            }
            $key=SourceVersioningService::digest(['schedule-item-v1',$code,$entry['id']]);
            if (isset($batch[$key])) { throw new \UnexpectedValueException('DUPLICATE_ENTRY'); }
            foreach ($entry['slots'] as &$raw) {
                // Explicit null clears old names when an updated listing omits them.
                $raw+=['raw_member_text'=>null,'raw_program_text'=>null,'raw_schedule_text'=>null];
            }
            unset($raw);
            $batch[$key]=$entry;
            $slots+=count($entry['slots']);
        }
        $stats=['source'=>$code,'month'=>$month,'items'=>count($batch),'slots'=>$slots,'saved'=>false];
        return [$batch,$stats];
    }

    private function persist(string $code,string $month,string $html,array $batch,array $stats): array
    {
        $source=SourceDefinition::where('code',$code)->lockForUpdate()->first();
        if (!$source || $source->code!==$code || $source->source_type->value!=='group_official'
            || $source->enabled || $source->collector_class!==null) {
            throw new \LogicException('SOURCE_NOT_MANUAL');
        }
        $run=new CollectionRun(['source_definition_id'=>$source->id,'period_from'=>$month.'-01',
            'period_to'=>(new \DateTimeImmutable($month.'-01'))->format('Y-m-t'),
            'started_at'=>now('UTC'),'status'=>'running']);
        $this->save($run);
        $counts=['items'=>count($batch),'versions_written'=>0,'candidates_upserted'=>0,
            'mode'=>'saved_schedule','file_sha256'=>hash('sha256',$html),'slots'=>$stats['slots']];
        foreach ($batch as $key=>$payload) {
            $v=$this->writeVersion($run->id,$source->id,$key,SourceVersioningService::digest($payload),$payload);
            if (!$v['changed'] && !$v['returned']) { continue; }
            $counts['versions_written']+=(int)$v['changed'];
            $counts['candidates_upserted']+=$this->sync($run,$key,$v,$payload);
        }
        // A filtered or stale file must never mark a day complete, absent, or missing.
        $run->fill(['finished_at'=>now('UTC'),'status'=>'partial','counts_json'=>$counts,
            'error_message'=>'保存済み予定表の手動取込。掲載分のみ。日別の調査完了は未判定。']);
        $this->save($run);
        return ['saved'=>true,'run_id'=>$run->id,'status'=>'partial','coverage'=>null]+$stats+$counts;
    }
}
