<?php

declare(strict_types=1);

namespace App\Enums;

enum ContentBasis: string
{
    case Studio = 'studio';
    case Location = 'location';
    case NewVTR = 'new_vtr';
    case NewComment = 'new_comment';
    case DramaScene = 'drama_scene';
    case Voice = 'voice';
    case IndependentMusicSegment = 'independent_music_segment';
    case ArchivalOnly = 'archival_only';
    case StillPhoto = 'still_photo';
    case NameOnly = 'name_only';
    case Unknown = 'unknown';
}
