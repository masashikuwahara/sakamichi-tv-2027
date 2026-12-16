<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\Episode;
use App\Support\BroadcastDateTime;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class EpisodeQueryService
{
    private function episodes(): Builder
    {
        return Episode::query()->with('program:id,canonical_name,default_genre')
            ->withCount(['broadcasts','appearances as active_people_count'=>fn($q)=>$q->where('lifecycle_status','active')]);
    }

    /** Validated filters only. Both boundaries are JST, upper boundary excluded. */
    public function search(array $filters): LengthAwarePaginator
    {
        $q = $this->episodes()->unmerged();
        foreach (['program_id','episode_no','first_tv_verification'] as $key) {
            if (isset($filters[$key])) { $q->where($key, $filters[$key]); }
        }
        foreach (['from'=>'>=', 'until'=>'<'] as $field=>$operator) {
            if (isset($filters[$field])) {
                [$date,$time] = explode('T', $filters[$field]);
                $utc = BroadcastDateTime::fromJstBroadcast($date, $time);
                $q->where('first_tv_aired_at', $operator, BroadcastDateTime::formatUtc($utc));
            }
        }
        // All predicates must hold on the same station airing.
        $where = array_intersect_key($filters, array_flip(['channel_id','air_status','broadcast_kind']));
        if ($where) { $q->whereHas('broadcasts', fn(Builder $b)=>$b->where($where)); }
        match ($filters['sort'] ?? 'newest') {
            'oldest'=>$q->orderByRaw('first_tv_aired_at IS NULL')->orderBy('first_tv_aired_at'),
            'id'=>$q->orderByDesc('id'),
            default=>$q->orderByDesc('first_tv_aired_at'),
        };
        return $q->orderBy('episodes.id')->paginate((int)($filters['per_page'] ?? 50))->appends($filters);
    }

    public function detail(int $id): Episode
    {
        return $this->episodes()->with([
            'firstTvEvidence',
            'broadcasts'=>fn($b)=>$b->orderBy('channel_id')->orderBy('id'),
            'broadcasts.channel:id,name,region,broadcast_type',
            'broadcasts.evidenceLinks.evidenceItem',
        ])->findOrFail($id);
    }
}
