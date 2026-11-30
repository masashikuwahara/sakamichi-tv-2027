<?php

declare(strict_types=1);

namespace App\Enums;

enum CrownOverride: string
{
    case Inherit = 'inherit';
    case Exclude = 'exclude';
    case Include = 'include';
}
