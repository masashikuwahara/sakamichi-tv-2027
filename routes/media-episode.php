<?php

declare(strict_types=1);

use App\Http\Controllers\Media\EpisodeController;
use Illuminate\Support\Facades\Route;

Route::get('/episodes', [EpisodeController::class,'index'])->name('media.episodes.index');
Route::get('/episodes/{episode}', [EpisodeController::class,'show'])->whereNumber('episode')->name('media.episodes.show');

Route::controller(EpisodeController::class)->prefix('episodes')->name('media.episodes.')->group(function (): void {
    Route::get('/create','create')->name('create');
    Route::post('/','store')->name('store');
    Route::get('/{episode}/edit','edit')->whereNumber('episode')->name('edit');
    Route::patch('/{episode}','update')->whereNumber('episode')->name('update');
    Route::get('/{episode}/broadcasts/create','createBroadcast')->whereNumber('episode')->name('broadcasts.create');
    Route::post('/{episode}/broadcasts','storeBroadcast')->whereNumber('episode')->name('broadcasts.store');
    Route::get('/{episode}/broadcasts/{broadcast}/edit','editBroadcast')->whereNumber(['episode','broadcast'])->name('broadcasts.edit');
    Route::patch('/{episode}/broadcasts/{broadcast}','updateBroadcast')->whereNumber(['episode','broadcast'])->name('broadcasts.update');
});

Route::controller(\App\Http\Controllers\Media\EpisodeMergeController::class)
    ->prefix('episodes/{episode}')->whereNumber('episode')->name('media.episodes.')->group(function (): void {
        Route::get('/reconcile','review')->name('review');
        Route::post('/merge-preview','preview')->name('merge-preview');
        Route::post('/split-preview','splitPreview')->name('split-preview');
        Route::post('/merge','merge')->name('confirm-merge');
        Route::post('/split','split')->name('confirm-split');
    });
