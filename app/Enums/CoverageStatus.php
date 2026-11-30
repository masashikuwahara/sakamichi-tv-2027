<?php

declare(strict_types=1);

namespace App\Enums;

enum CoverageStatus: string
{
    case NotChecked = 'not_checked';
    case Complete = 'complete';
    case CompleteNoItems = 'complete_no_items';
    case Partial = 'partial';
    case Failed = 'failed';
    case Unavailable = 'unavailable';
}
