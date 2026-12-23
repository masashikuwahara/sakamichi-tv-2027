<?php

declare(strict_types=1);

namespace App\Services\Media\Rules;

use App\Models\MemberMembership;
use App\Support\MembershipPeriod;
use App\Support\BroadcastDateTime;
use DateTimeInterface;

/** Read only; not a full eligibility decision. Caller must supply actual first TV time. */
final class MembershipAtAirTime
{
    /** @return array{status:string,membership:?MemberMembership,candidate_ids:list<int>} */
    public function resolve(int $memberId, string|DateTimeInterface $atJst): array
    {
        $utc = is_string($atJst) ? MembershipPeriod::utc($atJst) : BroadcastDateTime::formatUtc($atJst);
        $rows = MemberMembership::query()->where('member_id', $memberId)->verified()
            ->where('started_at', '<=', $utc)
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $utc))
            ->orderBy('id')->get();
        return self::result($rows);
    }

    /** Verified membership history for one member, loaded once per batch. */
    public static function fromVerified(\Illuminate\Database\Eloquent\Collection $history,DateTimeInterface $at): array
    {
        $utc=BroadcastDateTime::formatUtc($at);
        return self::result($history->filter(fn($row)=>MembershipPeriod::contains(
            BroadcastDateTime::formatUtc($row->started_at),
            $row->ended_at ? BroadcastDateTime::formatUtc($row->ended_at) : null,$utc
        ))->values());
    }

    private static function result(\Illuminate\Database\Eloquent\Collection $rows): array
    {
        $count = $rows->count();
        return ['status' => $count === 1 ? 'one_verified_membership' : ($count === 0 ? 'none' : 'ambiguous'),
            'membership' => $count === 1 ? $rows->first() : null, 'candidate_ids' => $rows->modelKeys()];
    }
}
