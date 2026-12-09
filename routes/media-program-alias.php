<?php

declare(strict_types=1);

use App\Http\Controllers\Media\ProgramAliasController;
use Illuminate\Support\Facades\Route;

// Included inside the existing web / LocalMediaOnly route group.
Route::get('/programs', [ProgramAliasController::class, 'index'])->name('media.programs.index');
Route::get('/programs/create', [ProgramAliasController::class, 'create'])->name('media.programs.create');
Route::post('/programs', [ProgramAliasController::class, 'store'])->name('media.programs.store');
Route::get('/programs/{program}/edit', [ProgramAliasController::class, 'edit'])->whereNumber('program')->name('media.programs.edit');
Route::get('/programs/{program}', [ProgramAliasController::class, 'show'])->whereNumber('program')->name('media.programs.show');
Route::patch('/programs/{program}', [ProgramAliasController::class, 'update'])->whereNumber('program')->name('media.programs.update');
Route::get('/programs/{program}/aliases/create', [ProgramAliasController::class, 'createAlias'])->whereNumber('program')->name('media.programs.aliases.create');
Route::post('/programs/{program}/aliases', [ProgramAliasController::class, 'storeAlias'])->whereNumber('program')->name('media.programs.aliases.store');
Route::get('/programs/{program}/aliases/{alias}/edit', [ProgramAliasController::class, 'editAlias'])->whereNumber('program')->whereNumber('alias')->name('media.programs.aliases.edit');
Route::patch('/programs/{program}/aliases/{alias}', [ProgramAliasController::class, 'updateAlias'])->whereNumber('program')->whereNumber('alias')->name('media.programs.aliases.update');
