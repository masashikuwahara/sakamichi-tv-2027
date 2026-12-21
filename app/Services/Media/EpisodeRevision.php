<?php

declare(strict_types=1);

namespace App\Services\Media;

use Illuminate\Support\Facades\DB;

final class EpisodeRevision
{
    // Use identical column sets and ID ordering for the preview and the locked recheck.
    public function digest(array $ids, bool $lock=false): string
    {
        $state=[];
        $read=static function(string $table,string $column,array $values,?string $extra=null,array $refs=[]) use (&$state,$lock) {
            $q=DB::table($table)->whereIn($column,$values)->orderBy('id');
            if ($extra) { $q->orWhereIn($extra,$refs); }
            if ($lock) { $q->lockForUpdate(); }
            return $state[$table]=$q->get();
        };
        $episodes=$read('episodes','id',$ids,'merged_into_episode_id',$ids);
        $b=$read('broadcasts','episode_id',$ids);
        $read('broadcasts','id',$b->pluck('id')->all(),'rerun_of_broadcast_id',$b->pluck('id')->all());
        $a=$read('appearances','episode_id',$ids);
        $c=$read('appearance_candidates','episode_id',$ids,'appearance_id',$a->pluck('id')->all());
        $g=$read('group_performances','episode_id',$ids);
        $read('group_performance_songs','group_performance_id',$g->pluck('id')->all());
        $proofs=$episodes->pluck('first_tv_evidence_item_id')->concat($episodes->pluck('crown_override_evidence_item_id'))
            ->concat($g->pluck('evidence_item_id'));
        foreach (['broadcast'=>$b,'appearance'=>$a,'candidate'=>$c] as $kind=>$items) {
            $links=$read($kind.'_evidence_links',$kind.'_id',$items->pluck('id')->all());
            $proofs=$proofs->concat($links->pluck('evidence_item_id'));
        }
        $read('evidence_items','id',$proofs->filter()->unique()->all());
        return hash('sha256',json_encode($state,JSON_THROW_ON_ERROR));
    }
}
