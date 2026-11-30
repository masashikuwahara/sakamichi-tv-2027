<?php

declare(strict_types=1);

namespace App\Enums;

enum FirstTvVerification: string
{
    case Confirmed = 'confirmed';
    case Provisional = 'provisional';
    case Unknown = 'unknown';
}
