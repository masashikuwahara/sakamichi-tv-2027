<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\{AppearanceCandidate,Episode,Member,Program};

/** Read-only suggestions. Only a current imported slot can supply the listing time. */
final class ScheduleMatchService
{
    public function suggest(AppearanceCandidate $candidate): ?array
    {
        if (!$candidate->source_record_id) { return null; }
        $record=$candidate->sourceRecord;
        $code=$record?->sourceDefinition?->code;
        if (!in_array($code,[NogiSchedule::SOURCE,SakuraSchedule::SOURCE,HinataSchedule::SOURCE],true)) {
            return null;
        }
        $version=$record->relationLoaded('versions')?$record->versions->sortByDesc('version_no')->first()
            :$record->versions()->orderByDesc('version_no')->first();
        $payload=$version?->normalized_payload;
        if (!isset($payload['id'],$payload['slots'],$payload['scheduled_utc'])
            || SourceVersioningService::digest(['schedule-item-v1',$code,$payload['id']])!==$record->item_key) {
            return null;
        }
        $raw=null;
        foreach ($payload['slots'] as $slot=>$fields) {
            $key=SourceVersioningService::digest(['schedule-candidate-v1',$record->source_definition_id,$record->item_key,$slot]);
            if ($key===$candidate->candidate_key) { $raw=$fields; break; }
        }
        if (!$raw || $record->missing_since_at) { return ['current'=>false]; }
        foreach (['raw_member_text','raw_program_text','raw_schedule_text'] as $field) {
            if (($raw[$field]??null)!==$candidate->$field) { return ['current'=>false]; }
        }
        $names=$candidate->raw_member_text;
        $parts=$names===null?[]:($code===NogiSchedule::SOURCE?explode('、',$names):[$names]);
        $people=$memberIds=[];
        $resolver=new MemberResolver();
        foreach (array_unique($parts) as $name) {
            $name=trim($name);
            if ($name==='') { continue; }
            $match=$resolver->resolve($name);
            $people[]=['name'=>$name]+$match;
            array_push($memberIds,...$match['candidates']);
        }
        $memberIds=array_values(array_unique($memberIds));
        $full=$candidate->raw_program_text;
        $titles=[$full];
        if (preg_match('/^[^「『]*[「](.+)」$/uD',$full,$m) || preg_match('/^[^「『]*『(.+)』$/uD',$full,$m)) {
            $titles[]=trim($m[1]);
        }
        $programIds=[];
        $programs=new ProgramResolver();
        foreach ($titles as $title) { array_push($programIds,...$programs->resolve($title)['candidates']); }
        $programIds=array_values(array_unique($programIds));
        $utc=$payload['scheduled_utc'];
        $episodes=Episode::unmerged()->whereIn('program_id',$programIds)
            ->where(function($q) use ($utc) {
                $q->where('first_tv_aired_at',$utc)->orWhereHas('broadcasts',function($b) use ($utc) {
                    $b->where(function($times) use ($utc) {
                        $times->where(fn($t)=>$t->where('air_status','aired')->where('actual_start_at',$utc))
                            ->orWhere(fn($t)=>$t->where('air_status','scheduled')->where('scheduled_start_at',$utc));
                    });
                });
            })->orderBy('id')->get(['id','program_id','title','episode_no']);
        return ['current'=>true,'people'=>$people,'memberIds'=>$memberIds,'programIds'=>$programIds,
            'members'=>Member::whereIn('id',$memberIds)->orderBy('id')->pluck('canonical_name','id'),
            'programs'=>Program::whereIn('id',$programIds)->orderBy('id')->pluck('canonical_name','id'),
            'title'=>$titles[1]??$full,'episodes'=>$episodes,'episodeIds'=>$episodes->modelKeys(),
            'time'=>(new \DateTimeImmutable($utc,new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Asia/Tokyo'))->format('Y/m/d H:i')];
    }
}
