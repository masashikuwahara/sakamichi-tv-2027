<?php

declare(strict_types=1);

namespace App\Services\Media;

final class ProgramResolver
{
    /** Context never removes an exact name match or resolves a collision automatically. */
    public function resolve(?string $raw_title, ?int $channel=null, ?\DateTimeInterface $date=null): array
    {
        try {
            $ids=$raw_title===null ? [] : (new ProgramAliasService())->candidateProgramIds($raw_title);
        } catch (\InvalidArgumentException) {
            $ids=[];
        }
        return ['status'=>match(count($ids)) { 0=>'not_found',1=>'match',default=>'ambiguous' },
            'candidates'=>$ids];
    }
}
