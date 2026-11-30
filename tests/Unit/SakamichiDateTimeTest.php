<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\BroadcastDateTime as Time;
use DateTime;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SakamichiDateTimeTest extends TestCase
{
    public function test_broadcast_times_cross_days_months_and_years(): void
    {
        foreach ([
            ['2026-12-31','25:30','2026-12-31 16:30:00.000000','2027-01-01 01:30:00.000000'],
            ['2026-12-31','24:00','2026-12-31 15:00:00.000000','2027-01-01 00:00:00.000000'],
            ['2027-01-31','26:15:12.123456','2027-01-31 17:15:12.123456','2027-02-01 02:15:12.123456'],
            ['2028-02-28','24:00','2028-02-28 15:00:00.000000','2028-02-29 00:00:00.000000'],
            ['2027-02-28','24:00','2027-02-28 15:00:00.000000','2027-03-01 00:00:00.000000'],
            ['2027-01-01','00:00:00.1','2026-12-31 15:00:00.100000','2027-01-01 00:00:00.100000'],
            ['2027-01-01','47:59:59.999999','2027-01-02 14:59:59.999999','2027-01-02 23:59:59.999999'],
        ] as [$date,$clock,$utc,$jst]) {
            $instant = Time::fromJstBroadcast($date, $clock);
            self::assertSame('UTC', $instant->getTimezone()->getName());
            self::assertSame($utc, Time::formatUtc($instant));
            self::assertSame($jst, Time::toJst($instant)->format('Y-m-d H:i:s.u'));
        }
    }

    public function test_year_and_month_use_half_open_jst_boundaries(): void
    {
        $year = Time::yearBounds(2027);
        self::assertSame('2026-12-31 15:00:00.000000', Time::formatUtc($year['from']));
        self::assertSame('2027-12-31 15:00:00.000000', Time::formatUtc($year['to']));
        $month = Time::monthBounds(2028, 2);
        self::assertSame('2028-01-31 15:00:00.000000', Time::formatUtc($month['from']));
        self::assertSame('2028-02-29 15:00:00.000000', Time::formatUtc($month['to']));
        self::assertEquals($year['to'], Time::monthBounds(2027, 12)['to']);
        foreach ([
            ['2026-12-31 14:59:59.999999 UTC',false],
            ['2026-12-31 15:00:00.000000 UTC',true],
            ['2027-12-31 14:59:59.999999 UTC',true],
            ['2027-12-31 15:00:00.000000 UTC',false],
        ] as [$value,$expected]) {
            $instant = new DateTimeImmutable($value);
            self::assertSame($expected, $instant >= $year['from'] && $instant < $year['to']);
        }
    }

    public function test_explicit_timezone_conversion_does_not_mutate_input(): void
    {
        $input = new DateTime('2027-01-01 01:30:00.123456+09:00');
        $before = $input->format('c.u');
        self::assertSame('2026-12-31 16:30:00.123456', Time::formatUtc($input));
        self::assertSame($before, $input->format('c.u'));
        self::assertSame('2026-12-31 16:30:00.123456', Time::formatUtc(new DateTimeImmutable('2026-12-31 11:30:00.123456-05:00')));
    }

    public function test_invalid_inputs_are_rejected(): void
    {
        $cases = [
            ['2027-02-29','12:00'], ['2027-1-01','12:00'], ['0000-01-01','12:00'],
            ['2027-01-01','48:00'], ['2027-01-01','12:60'], ['2027-01-01','12:00:60'],
            ['2027-01-01','1:00'], ['2027-01-01','12:00:00.1234567'], ['2027-01-01','12:00Z'],
        ];
        foreach ($cases as [$date,$time]) {
            try { Time::fromJstBroadcast($date,$time); self::fail('Accepted invalid input'); }
            catch (InvalidArgumentException $e) { self::assertNotSame('', $e->getMessage()); }
        }
        foreach ([fn () => Time::monthBounds(2027, 13), fn () => Time::yearBounds(999), fn () => Time::monthBounds(2027, 0)] as $invalid) {
            try { $invalid(); self::fail('Accepted invalid boundary'); }
            catch (InvalidArgumentException $e) { self::assertNotSame('', $e->getMessage()); }
        }
    }
}
