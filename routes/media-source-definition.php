<?php

declare(strict_types=1);

use App\Http\Controllers\Media\SourceDefinitionController;
use Illuminate\Support\Facades\Route;

// Included inside web / LocalMediaOnly. No execution, activation or deletion.
Route::prefix('source-definitions')->name('media.source-definitions.')->controller(SourceDefinitionController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{source}', 'show')->whereNumber('source')->name('show');
        Route::get('/{source}/edit', 'edit')->whereNumber('source')->name('edit');
        Route::patch('/{source}', 'update')->whereNumber('source')->name('update');
    });
