<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/** Internal predicate helpers; column names must be fixed by the calling model. */
final class QueryTime
{
    public static function between(Builder $query, string $column, DateTimeInterface $from, DateTimeInterface $to): void
    {
        $start = BroadcastDateTime::formatUtc($from);
        $end = BroadcastDateTime::formatUtc($to);
        if ($start >= $end) {
            throw new InvalidArgumentException('Expected a non-empty half-open UTC period.');
        }
        // Bind strings, not DateTime objects: preserve DATETIME(6) precision.
        $query->where($column, '>=', $start)->where($column, '<', $end);
    }

    public static function effectiveAt(Builder $query, string $start, string $end, DateTimeInterface $instant): void
    {
        $utc = BroadcastDateTime::formatUtc($instant);
        $query->where($start, '<=', $utc)->where(static function (Builder $nested) use ($end, $utc): void {
            $nested->whereNull($end)->orWhere($end, '>', $utc);
        });
    }
}
