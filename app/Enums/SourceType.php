<?php

declare(strict_types=1);

namespace App\Enums;

enum SourceType: string
{
    case GroupOfficial = 'group_official';
    case Broadcaster = 'broadcaster';
    case ProgramOfficial = 'program_official';
    case EPG = 'epg';
    case OfficialSNS = 'official_sns';
    case OfficialVideo = 'official_video';
    case Manual = 'manual';
    case Other = 'other';
}
