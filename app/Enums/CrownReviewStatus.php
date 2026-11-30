<?php

declare(strict_types=1);

namespace App\Enums;

enum CrownReviewStatus: string
{
    case Pending = 'pending';
    case Reviewed = 'reviewed';
}
