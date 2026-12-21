<?php

use App\Http\Controllers\Media\AppearanceController;
use Illuminate\Support\Facades\Route;

Route::controller(AppearanceController::class)->prefix('appearances')->name('media.appearances.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    Route::post('/{id}', 'update')->whereNumber('id')->name('update');
});
