<?php

declare(strict_types=1);

namespace App\Enums;

enum AppearanceType: string
{
    case Regular = 'regular';
    case Guest = 'guest';
    case PendingType = 'pending_type';
}
