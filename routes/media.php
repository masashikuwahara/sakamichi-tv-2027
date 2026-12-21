<?php

declare(strict_types=1);

use App\Http\Controllers\Media\MasterHomeController;
use App\Http\Middleware\LocalMediaOnly;
use App\Support\Media\Navigation;
use Illuminate\Support\Facades\Route;

Route::middleware(LocalMediaOnly::class)->group(function (): void {
    // Supplemental entry point; '/' remains reserved for SC-01.
    Route::get('/master', [MasterHomeController::class, 'index'])->name(Navigation::MASTER_ROUTE);
    require __DIR__.'/media-group-generation.php';
    require __DIR__.'/media-member-alias.php';
    require __DIR__.'/media-membership.php';
    require __DIR__.'/media-channel.php';
    require __DIR__.'/media-program-alias.php';
    require __DIR__.'/media-crown-role.php';
    require __DIR__.'/media-source-definition.php';
    require __DIR__.'/media-episode.php';
    require __DIR__."/media-candidate.php";
    require __DIR__."/media-appearance.php";
    require __DIR__."/media-music.php";
    require __DIR__."/media-coverage.php";
    require __DIR__."/media-reports.php";
});
