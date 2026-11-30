<?php

declare(strict_types=1);

namespace App\Enums;

enum BroadcastType: string
{
    case Terrestrial = 'terrestrial';
    case BS = 'bs';
    case CS = 'cs';
}
