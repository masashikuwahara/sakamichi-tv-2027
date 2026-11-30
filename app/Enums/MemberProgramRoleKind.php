<?php

declare(strict_types=1);

namespace App\Enums;

enum MemberProgramRoleKind: string
{
    case MC = 'mc';
    case Regular = 'regular';
    case RecurringCast = 'recurring_cast';
    case Other = 'other';
}
