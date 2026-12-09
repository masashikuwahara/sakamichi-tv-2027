<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeInterface;
use InvalidArgumentException;

/** Actual JST calendar instants, never extended broadcast clock notation. */
final class MembershipPeriod
{
    public static function utc(string $jst): string
    {
        if (!preg_match('/\A([0-9]{4}-[0-9]{2}-[0-9]{2})T((?:[01][0-9]|2[0-3]):[0-9]{2}(?::[0-9]{2}(?:\.[0-9]{1,6})?)?)\z/', $jst, $m)) {
            throw new InvalidArgumentException('Invalid JST membership instant.');
        }
        return BroadcastDateTime::formatUtc(BroadcastDateTime::fromJstBroadcast($m[1], $m[2]));
    }

    /** Arguments are canonical UTC DATETIME(6) strings; null end means open. */
    public static function overlaps(string $aStart, ?string $aEnd, string $bStart, ?string $bEnd): bool
    {
        return ($aEnd === null || $bStart < $aEnd) && ($bEnd === null || $aStart < $bEnd);
    }

    public static function contains(string $start, ?string $end, string $instant): bool
    {
        return $start <= $instant && ($end === null || $instant < $end);
    }

    /** Internal gaps between verified periods only, not proof of nonmembership. */
    public static function gaps(array $rows): array
    {
        $rows = array_values(array_filter($rows, fn (array $r): bool => $r['verification_status'] === 'verified'));
        usort($rows, fn (array $a, array $b): int => strcmp($a['started_at'], $b['started_at']));
        $gaps = [];
        $end = null;
        foreach ($rows as $i => $row) {
            if ($i > 0 && $end === null) { break; }
            if ($i > 0 && $end < $row['started_at']) {
                $gaps[] = ['from_utc' => $end, 'to_utc' => $row['started_at']];
            }
            $end = $i === 0 || $row['ended_at'] === null ? $row['ended_at'] : max($end, $row['ended_at']);
        }
        return $gaps;
    }
}
