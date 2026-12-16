<?php

declare(strict_types=1);

use App\Http\Controllers\Media\EpisodeController;
use Illuminate\Support\Facades\Route;

Route::get('/episodes', [EpisodeController::class,'index'])->name('media.episodes.index');
Route::get('/episodes/{episode}', [EpisodeController::class,'show'])->whereNumber('episode')->name('media.episodes.show');
