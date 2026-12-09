<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\MembershipPeriod as P;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SakamichiMembershipPeriodTest extends TestCase
{
    public function test_jst_utc_microseconds_and_half_open_intervals(): void
    {
        $a = P::utc('2027-01-01T00:00');
        $b = P::utc('2027-07-01T00:00:00.123456');
        $c = P::utc('2027-12-01T00:00');
        self::assertSame('2026-12-31 15:00:00.000000', $a);
        self::assertSame('2027-06-30 15:00:00.123456', $b);
        self::assertTrue(P::contains($a, $b, $a));
        self::assertFalse(P::contains($a, $b, $b));
        self::assertTrue(P::contains($b, null, $b));
        self::assertFalse(P::overlaps($a, $b, $b, null));
        self::assertTrue(P::overlaps($a, null, $b, $c));
        self::assertFalse(P::overlaps($b, $c, $a, $b));
        self::assertSame([['from_utc' => $b, 'to_utc' => $c]], P::gaps([
            ['started_at' => $c, 'ended_at' => null, 'verification_status' => 'verified'],
            ['started_at' => $a, 'ended_at' => $b, 'verification_status' => 'verified'],
            ['started_at' => $b, 'ended_at' => $c, 'verification_status' => 'pending'],
        ]));
    }

    public function test_invalid_calendar_and_extended_clock_are_rejected(): void
    {
        foreach (['2027-02-29T00:00', '2027-01-01T24:00', '2027-01-01T25:30', '2027-01-01T00:60',
            '2027-01-01', '2027-01-01T00:00Z', '2027-01-01T00:00:00.1234567', '1000-01-01T00:00'] as $invalid) {
            try { P::utc($invalid); self::fail('Accepted invalid instant: '.$invalid); }
            catch (InvalidArgumentException) { self::assertTrue(true); }
        }
    }
}
