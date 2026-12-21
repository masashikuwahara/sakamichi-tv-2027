<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\{AppearanceCandidate,ReviewAction};
use App\Support\BroadcastDateTime;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class CandidateQueryService
{
    private function base(): Builder
    {
        return AppearanceCandidate::query()->select('appearance_candidates.*')
            ->with(['member','episode.program','appearance.memberMembership.group','sourceRecord.sourceDefinition'])
            ->withCount('evidenceLinks');
    }

    public function search(array $filters): LengthAwarePaginator
    {
        $q=$this->base();
        foreach (['member_id','review_status','candidate_key'] as $key) {
            if (isset($filters[$key])) { $q->where($key,$filters[$key]); }
        }
        if (isset($filters['recheck'])) {
            $filters['recheck']==='yes' ? $q->requiringRecheck() : $q->whereNull('requires_recheck_at');
        }
        if (isset($filters['q'])) {
            $pattern='%'.strtr($filters['q'],['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $q->where(fn($sub)=>$sub->whereRaw("raw_member_text LIKE ? ESCAPE '!'",[$pattern])
                ->orWhereRaw("raw_program_text LIKE ? ESCAPE '!'",[$pattern]));
        }
        if (isset($filters['program_id'])) {
            $q->whereHas('episode',fn($e)=>$e->where('program_id',$filters['program_id']));
        }
        if (isset($filters['source_id'])) {
            $q->whereHas('sourceRecord',fn($s)=>$s->where('source_definition_id',$filters['source_id']));
        }
        if (isset($filters['quality'])) {
            $q->whereHas('appearance',fn($a)=>$a->where('verification_status',$filters['quality']));
        }
        if (isset($filters['group_id'])) {
            $group=$filters['group_id'];
            if (($filters['membership']??'linked')==='linked') {
                $q->whereHas('appearance.memberMembership',fn($m)=>$m->where('group_id',$group));
            } else {
                // Possible affiliation only. No adoption or eligibility decision.
                $q->whereNull('appearance_id')->whereExists(function($s) use ($group) {
                    $s->selectRaw('1')->from('member_memberships as mm')
                        ->crossJoin('episodes as ep')->whereColumn('ep.id','appearance_candidates.episode_id')
                        ->whereColumn('mm.member_id','appearance_candidates.member_id')
                        ->where('mm.group_id',$group)->whereColumn('mm.started_at','<=','ep.first_tv_aired_at')
                        ->where(fn($m)=>$m->whereNull('mm.ended_at')->orWhereColumn('mm.ended_at','>','ep.first_tv_aired_at'));
                });
            }
        }
        $from=isset($filters['from']) ? BroadcastDateTime::formatUtc(BroadcastDateTime::fromJstBroadcast($filters['from'],'00:00')) : null;
        $end=isset($filters['to']) ? BroadcastDateTime::formatUtc(BroadcastDateTime::fromJstBroadcast($filters['to'],'24:00')) : null;
        $airings=static function($b) use ($from,$end,$filters) {
            if ($from) { $b->where('actual_start_at','>=',$from); }
            if ($end) { $b->where('actual_start_at','<',$end); }
            if (isset($filters['medium'])) {
                $b->whereHas('channel',fn($ch)=>$ch->where('broadcast_type',$filters['medium']));
            }
        };
        if ($from || $end || isset($filters['medium'])) { $q->whereHas('episode.broadcasts',$airings); }
        $q->with(['episode.broadcasts'=>function($b) use ($airings) {
            $airings($b);
            $b->with('channel')->orderBy('actual_start_at')->orderBy('id');
        }]);
        $q->addSelect(['latest_action'=>ReviewAction::select('created_at')->where('target_type','appearance_candidates')
            ->whereColumn('target_id','appearance_candidates.id')->orderByDesc('created_at')->limit(1)])
            ->withCasts(['latest_action'=>'immutable_datetime']);
        return $q->orderByDesc('id')->paginate((int)($filters['per_page']??50))->appends($filters);
    }

    public function detail(int $id): AppearanceCandidate
    {
        return $this->base()->with([
            'episode.broadcasts.channel','episode.firstTvEvidence','episode.broadcasts.evidenceLinks.evidenceItem',
            'sourceRecord.versions'=>fn($v)=>$v->orderByDesc('version_no'),
            'evidenceLinks.evidenceItem.sourceRecordVersion','appearance.evidenceLinks.evidenceItem',
            'member.memberships.group',
        ])->findOrFail($id);
    }

    public function history(int $id)
    {
        return ReviewAction::where('target_type','appearance_candidates')->where('target_id',$id)
            ->orderByDesc('created_at')->orderByDesc('id')->get(['action','created_at','reason']);
    }
}
