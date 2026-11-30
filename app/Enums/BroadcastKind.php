<?php

declare(strict_types=1);

namespace App\Enums;

enum BroadcastKind: string
{
    case Original = 'original';
    case Simulcast = 'simulcast';
    case Delayed = 'delayed';
    case Rerun = 'rerun';
    case Revised = 'revised';
    case Unknown = 'unknown';
}
