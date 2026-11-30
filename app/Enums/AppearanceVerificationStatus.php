<?php

declare(strict_types=1);

namespace App\Enums;

enum AppearanceVerificationStatus: string
{
    case Confirmed = 'confirmed';
    case Provisional = 'provisional';
}
