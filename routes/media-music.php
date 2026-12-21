<?php

use App\Http\Controllers\Media\MusicPerformanceController;
use Illuminate\Support\Facades\Route;

Route::controller(MusicPerformanceController::class)->prefix('music-performances')->name('media.music.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    Route::post('/{id}/songs', 'append')->whereNumber('id')->name('append');
});
