<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\SourceDefinition;

final class CoverageReporter
{
    /** Calendar dates in JST, including days without a stored observation. */
    public function month(int $sourceId,string $month): array
    {
        if (!preg_match('/\A[1-9][0-9]{3}-(0[1-9]|1[0-2])\z/',$month)) {
            throw new \InvalidArgumentException('Expected YYYY-MM.');
        }
        $start=new \DateTimeImmutable($month.'-01',new \DateTimeZone('Asia/Tokyo'));
        $source=SourceDefinition::findOrFail($sourceId);
        $rows=$source->coverageDays()->whereBetween('target_date_jst',[$start->format('Y-m-d'),$start->format('Y-m-t')])
            ->get()->keyBy('target_date_jst');
        $days=[];
        for ($d=1;$d<=(int)$start->format('t');$d++) {
            $date=sprintf('%s-%02d',$month,$d);
            $row=$rows->get($date);
            $days[$date]=['status'=>$row?->coverage_status->value??'not_checked',
                'run_id'=>$row?->collection_run_id,'checked_at_jst'=>$row?->checked_at?->setTimezone('Asia/Tokyo')->format('Y-m-d H:i:s')];
        }
        return $days;
    }
}
