<?php

declare(strict_types=1);

namespace App\Enums;

enum EpisodeContentVariant: string
{
    case Standard = 'standard';
    case NewRevision = 'new_revision';
    case Special = 'special';
    case Unknown = 'unknown';
}
