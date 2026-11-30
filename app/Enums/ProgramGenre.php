<?php

declare(strict_types=1);

namespace App\Enums;

enum ProgramGenre: string
{
    case Variety = 'variety';
    case NewsInfo = 'news_info';
    case Quiz = 'quiz';
    case Talk = 'talk';
    case Drama = 'drama';
    case Music = 'music';
    case Documentary = 'documentary';
    case Sports = 'sports';
    case Other = 'other';
    case Unknown = 'unknown';
}
