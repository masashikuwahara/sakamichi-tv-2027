<?php

declare(strict_types=1);

use App\Http\Controllers\Media\GroupGenerationController;
use Illuminate\Support\Facades\Route;

// Included inside the existing LocalMediaOnly group in media.php (web middleware).
Route::get('/groups', [GroupGenerationController::class, 'groups'])->name('media.groups.index');
Route::get('/groups/create', [GroupGenerationController::class, 'createGroup'])->name('media.groups.create');
Route::post('/groups', [GroupGenerationController::class, 'storeGroup'])->name('media.groups.store');
Route::get('/groups/{group}/edit', [GroupGenerationController::class, 'editGroup'])->whereNumber('group')->name('media.groups.edit');
Route::get('/groups/{group}', [GroupGenerationController::class, 'showGroup'])->whereNumber('group')->name('media.groups.show');
Route::patch('/groups/{group}', [GroupGenerationController::class, 'updateGroup'])->whereNumber('group')->name('media.groups.update');
Route::get('/generations', [GroupGenerationController::class, 'generations'])->name('media.generations.index');
Route::get('/generations/create', [GroupGenerationController::class, 'createGeneration'])->name('media.generations.create');
Route::post('/generations', [GroupGenerationController::class, 'storeGeneration'])->name('media.generations.store');
Route::get('/generations/{generation}/edit', [GroupGenerationController::class, 'editGeneration'])->whereNumber('generation')->name('media.generations.edit');
Route::get('/generations/{generation}', [GroupGenerationController::class, 'showGeneration'])->whereNumber('generation')->name('media.generations.show');
Route::patch('/generations/{generation}', [GroupGenerationController::class, 'updateGeneration'])->whereNumber('generation')->name('media.generations.update');
