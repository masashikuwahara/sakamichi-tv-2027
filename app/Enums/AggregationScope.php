<?php

declare(strict_types=1);

namespace App\Enums;

enum AggregationScope: string
{
    case MemberTotal = 'member_total';
    case MemberByGroup = 'member_by_group';
    case GroupTotal = 'group_total';
    case GroupMusic = 'group_music';
}
