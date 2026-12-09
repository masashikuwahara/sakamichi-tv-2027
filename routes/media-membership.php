<?php

declare(strict_types=1);

use App\Http\Controllers\Media\MembershipController;
use Illuminate\Support\Facades\Route;

// Loaded by routes/media.php inside web and LocalMediaOnly.
Route::get('/memberships',[MembershipController::class,'index'])->name('media.memberships.index');
Route::get('/membership-evidence/create',[MembershipController::class,'evidenceCreate'])->name('media.memberships.evidence.create');
Route::post('/membership-evidence',[MembershipController::class,'evidenceStore'])->name('media.memberships.evidence.store');
Route::get('/members/{member}/memberships/create',[MembershipController::class,'create'])->whereNumber('member')->name('media.memberships.create');
Route::post('/members/{member}/memberships/create/preview',[MembershipController::class,'previewCreate'])->whereNumber('member')->name('media.memberships.preview-create');
Route::get('/members/{member}/memberships/{membership}/{operation}',[MembershipController::class,'form'])->whereNumber('member')->whereNumber('membership')->whereIn('operation',['update','transfer','graduate'])->name('media.memberships.form');
Route::post('/members/{member}/memberships/{membership}/{operation}/preview',[MembershipController::class,'previewExisting'])->whereNumber('member')->whereNumber('membership')->whereIn('operation',['update','transfer','graduate'])->name('media.memberships.preview-existing');
Route::post('/members/{member}/memberships/confirm',[MembershipController::class,'confirm'])->whereNumber('member')->name('media.memberships.confirm');
