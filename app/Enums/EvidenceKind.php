<?php

declare(strict_types=1);

namespace App\Enums;

enum EvidenceKind: string
{
    case Appearance = 'appearance';
    case Broadcast = 'broadcast';
    case FirstAir = 'first_air';
    case Rerun = 'rerun';
    case Membership = 'membership';
    case Crown = 'crown';
    case Role = 'role';
    case Performance = 'performance';
    case Other = 'other';
}
