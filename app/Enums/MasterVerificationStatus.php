<?php

declare(strict_types=1);

namespace App\Enums;

enum MasterVerificationStatus: string
{
    case Verified = 'verified';
    case Pending = 'pending';
}
