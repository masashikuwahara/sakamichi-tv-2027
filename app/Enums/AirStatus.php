<?php

declare(strict_types=1);

namespace App\Enums;

enum AirStatus: string
{
    case Scheduled = 'scheduled';
    case Aired = 'aired';
    case Cancelled = 'cancelled';
    case Postponed = 'postponed';
    case Unknown = 'unknown';
}
