<?php

declare(strict_types=1);

use App\Http\Controllers\Media\MemberAliasController;
use Illuminate\Support\Facades\Route;

// Included inside the existing web / LocalMediaOnly route group.
Route::get('/members', [MemberAliasController::class, 'index'])->name('media.members.index');
Route::get('/members/create', [MemberAliasController::class, 'create'])->name('media.members.create');
Route::post('/members', [MemberAliasController::class, 'store'])->name('media.members.store');
Route::get('/members/{member}/edit', [MemberAliasController::class, 'edit'])->whereNumber('member')->name('media.members.edit');
Route::get('/members/{member}', [MemberAliasController::class, 'show'])->whereNumber('member')->name('media.members.show');
Route::patch('/members/{member}', [MemberAliasController::class, 'update'])->whereNumber('member')->name('media.members.update');
Route::get('/members/{member}/aliases/create', [MemberAliasController::class, 'createAlias'])->whereNumber('member')->name('media.members.aliases.create');
Route::post('/members/{member}/aliases', [MemberAliasController::class, 'storeAlias'])->whereNumber('member')->name('media.members.aliases.store');
Route::get('/members/{member}/aliases/{alias}/edit', [MemberAliasController::class, 'editAlias'])->whereNumber('member')->whereNumber('alias')->name('media.members.aliases.edit');
Route::patch('/members/{member}/aliases/{alias}', [MemberAliasController::class, 'updateAlias'])->whereNumber('member')->whereNumber('alias')->name('media.members.aliases.update');
