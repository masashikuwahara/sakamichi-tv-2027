<?php

declare(strict_types=1);

use App\Http\Controllers\Media\CollectorController;
use Illuminate\Support\Facades\Route;

Route::controller(CollectorController::class)->name('media.collectors.')->group(function () {
    Route::get('/collectors','index')->name('index');
    Route::get('/collection-runs','runs')->name('runs');
    Route::get('/collection-runs/{run}','runDetail')->whereNumber('run')->name('detail');
});

Route::get('/collectors/preview', \App\Http\Controllers\Media\RecoveryPreviewController::class)->name('media.collectors.preview');
