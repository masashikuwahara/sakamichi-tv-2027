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
});
