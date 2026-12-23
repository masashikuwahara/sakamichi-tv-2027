<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\GroupPerformance;
use App\Services\Media\Rules\CrownExclusionPolicy as Crown;

final class MusicAggregator
{
    public function calculate(array $period, bool $confirmedOnly=false): array
    {
        $rows = $decisions = [];
        $query = GroupPerformance::with(['group','evidenceItem','episode.firstTvEvidence',
            'episode.broadcasts.channel','episode.broadcasts.evidenceLinks.evidenceItem'])
            ->whereHas('episode',fn($q)=>$q->firstTvBetween($period['from'],$period['to']));
        foreach ($query->lazyById(200) as $p) {
            $e = $p->episode;
            $at = $e->first_tv_aired_at;
            $excluded = $pending = [];
            if ($p->lifecycle_status->value !== 'active') { $excluded[]='PERFORMANCE_REVOKED'; }
            if ($e->merged_into_episode_id) { $excluded[]='MERGED'; }
            if (!in_array($p->group->code,GroupGenerationService::GROUP_CODES,true)) { $excluded[]='OTHER_GROUP'; }
            if (!Crown::official($p->evidenceItem,'performance')) { $pending[]='EVIDENCE_INSUFFICIENT'; }
            if ($e->first_tv_verification->value==='unknown' || !Crown::official($e->firstTvEvidence,'first_air')) {
                $pending[]='FIRST_AIR_UNKNOWN';
            }
            $aired = $e->broadcasts->contains(fn($b)=>
                $b->air_status->value==='aired' && $b->actual_start_at==$at && $b->actual_end_at>$at
                && $b->actual_end_at<=now('UTC') && !in_array($b->broadcast_kind->value,['rerun','delayed'],true)
                && in_array($b->channel->broadcast_type->value,['terrestrial','bs','cs'],true)
                && $b->evidenceLinks->contains(fn($l)=>$l->evidence_role->value!=='contradicting'
                    && in_array($l->evidenceItem->evidence_kind->value,['broadcast','first_air'],true)));
            if (!$aired) { $pending[]='AIR_NOT_CONFIRMED'; }
            $crown = (new Crown())->evaluate($e->program_id,$e->id,$at);
            if ($crown['is_crown']===true) { $excluded[]='TARGET_CROWN'; }
            if ($crown['is_crown']===null) { $pending[]='CROWN_REVIEW_PENDING'; }
            $decision = $excluded ? 'excluded' : ($pending ? 'needs_review' : 'countable');
            if ($confirmedOnly && $decision==='countable' && $p->verification_status->value!=='confirmed') {
                $decision='filtered';
            }
            $decisions[$p->id]=['decision'=>$decision,'reason_codes'=>array_merge($excluded,$pending)];
            if ($decision!=='countable') { continue; }

            // Unique episode/group pair. Song rows never multiply the count.
            $id=$p->group_id;
            $rows[$id] ??= ['scope'=>'group_music','member_id'=>null,'group_id'=>$id,
                'group_label'=>$p->group->name,'display_name'=>$p->group->name,
                'total'=>0,'regular'=>0,'guest'=>0,'pending_type'=>0,'drama'=>0,'confirmed'=>0,'provisional'=>0];
            $rows[$id]['total']++;
            $rows[$id][$p->verification_status->value]++;
            $rows[$id]['programs'][$e->program_id]=true;
            $rows[$id]['episodes'][$e->id]=true;
        }
        return ['rows'=>(new AppearanceAggregator())->rank($rows),'decisions'=>$decisions];
    }
}
