<?php

declare(strict_types=1);
use App\Http\Controllers\Media\ProgramCrownRoleController as C;
use Illuminate\Support\Facades\Route;

Route::name('media.crown-roles.')->prefix('crown-roles')->group(function (): void {
    Route::get('/',[C::class,'index'])->name('index');
    Route::get('/evidence/{kind}',[C::class,'evidence'])->whereIn('kind',['crown','role'])->name('evidence');
    Route::post('/evidence/{kind}',[C::class,'evidenceStore'])->whereIn('kind',['crown','role'])->name('evidence.store');
    Route::get('/{program}/{operation}',[C::class,'createForm'])->whereNumber('program')->whereIn('operation',['crown_create','role_create','review'])->name('create');
    Route::post('/{program}/{operation}/preview',[C::class,'previewCreate'])->whereNumber('program')->whereIn('operation',['crown_create','role_create','review'])->name('preview-create');
    Route::get('/{program}/{operation}/{row}',[C::class,'editForm'])->whereNumber(['program','row'])->whereIn('operation',['crown_update','role_update'])->name('edit');
    Route::post('/{program}/{operation}/{row}/preview',[C::class,'previewEdit'])->whereNumber(['program','row'])->whereIn('operation',['crown_update','role_update'])->name('preview-edit');
    Route::post('/{program}/confirm',[C::class,'confirm'])->whereNumber('program')->name('confirm');
});
