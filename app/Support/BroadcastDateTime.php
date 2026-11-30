<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/** UTC instants and JST broadcast/calendar boundaries. No implicit timezone. */
final class BroadcastDateTime
{
    private const FORMAT = 'Y-m-d H:i:s.u';

    public static function toUtc(DateTimeInterface $instant): DateTimeImmutable
    {
        $utc = DateTimeImmutable::createFromInterface($instant)->setTimezone(new DateTimeZone('UTC'));
        $year = (int) $utc->format('Y');
        if ($year < 1000 || $year > 9999) {
            throw new InvalidArgumentException('UTC instant is outside DATETIME range.');
        }
        return $utc;
    }

    /** Date is the listing date in JST, time is HH:mm[:ss[.ffffff]], HH 00–47. */
    public static function fromJstBroadcast(string $date, string $time): DateTimeImmutable
    {
        if (!preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $date, $d)
            || (int) $d[1] < 1000 || !checkdate((int) $d[2], (int) $d[3], (int) $d[1])) {
            throw new InvalidArgumentException('Invalid JST calendar date.');
        }
        if (!preg_match('/\A([0-9]{2}):([0-9]{2})(?::([0-9]{2})(?:\.([0-9]{1,6}))?)?\z/', $time, $t)
            || (int) $t[1] > 47 || (int) $t[2] > 59 || (int) ($t[3] ?? 0) > 59) {
            throw new InvalidArgumentException('Invalid JST broadcast time.');
        }
        $hour = (int) $t[1];
        $jst = new DateTimeImmutable($date.' 00:00:00', new DateTimeZone('Asia/Tokyo'));
        if ($hour >= 24) {
            $jst = $jst->modify('+1 day');
        }
        $jst = $jst->setTime($hour % 24, (int) $t[2], (int) ($t[3] ?? 0),
            (int) str_pad($t[4] ?? '', 6, '0', STR_PAD_RIGHT));
        return self::toUtc($jst);
    }

    public static function formatUtc(DateTimeInterface $instant): string
    {
        return self::toUtc($instant)->format(self::FORMAT);
    }

    public static function toJst(DateTimeInterface $instant): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($instant)->setTimezone(new DateTimeZone('Asia/Tokyo'));
    }

    /** @return array{from: DateTimeImmutable, to: DateTimeImmutable} [from, to) UTC */
    public static function yearBounds(int $year): array
    {
        self::validateYear($year);
        $start = new DateTimeImmutable(sprintf('%04d-01-01 00:00:00', $year), new DateTimeZone('Asia/Tokyo'));
        return ['from' => self::toUtc($start), 'to' => self::toUtc($start->modify('+1 year'))];
    }

    /** @return array{from: DateTimeImmutable, to: DateTimeImmutable} [from, to) UTC */
    public static function monthBounds(int $year, int $month): array
    {
        self::validateYear($year);
        if ($month < 1 || $month > 12) {
            throw new InvalidArgumentException('Invalid month.');
        }
        $start = new DateTimeImmutable(sprintf('%04d-%02d-01 00:00:00', $year, $month), new DateTimeZone('Asia/Tokyo'));
        return ['from' => self::toUtc($start), 'to' => self::toUtc($start->modify('+1 month'))];
    }

    private static function validateYear(int $year): void
    {
        if ($year < 1000 || $year > 9999) {
            throw new InvalidArgumentException('Invalid calendar year.');
        }
    }
}
