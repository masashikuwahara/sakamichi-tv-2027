<?php

declare(strict_types=1);

namespace App\Enums;

enum EvidenceRole: string
{
    case Primary = 'primary';
    case Supporting = 'supporting';
    case Contradicting = 'contradicting';
    case FirstAir = 'first_air';
    case Rerun = 'rerun';
    case Membership = 'membership';
    case Role = 'role';
    case Crown = 'crown';
}
