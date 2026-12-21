<?php

use Illuminate\Support\Facades\Route;

require __DIR__.'/sakamichi-step3c-preview.php';
require __DIR__.'/media.php';

Route::get('/', [\App\Http\Controllers\Media\DashboardController::class, 'index'])
    ->middleware(\App\Http\Middleware\LocalMediaOnly::class)
    ->name('media.dashboard.index');
