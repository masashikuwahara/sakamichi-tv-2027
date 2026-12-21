<?php

declare(strict_types=1);

namespace App\Services\Media;

final class MemberResolver
{
    /** Context never removes an exact name match or resolves a collision automatically. */
    public function resolve(?string $raw_name, ?int $group_hint=null, ?\DateTimeInterface $date=null): array
    {
        try {
            $ids=$raw_name===null ? [] : (new MemberAliasService())->candidateMemberIds($raw_name);
        } catch (\InvalidArgumentException) {
            $ids=[];
        }
        return ['status'=>match(count($ids)) { 0=>'not_found',1=>'match',default=>'ambiguous' },
            'candidates'=>$ids];
    }
}
