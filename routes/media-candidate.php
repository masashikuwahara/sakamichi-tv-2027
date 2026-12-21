<?php

declare(strict_types=1);

use App\Http\Controllers\Media\CandidateController;
use Illuminate\Support\Facades\Route;

Route::get('/candidates',[CandidateController::class,'index'])->name('media.candidates.index');
Route::get('/candidates/{candidate}',[CandidateController::class,'show'])->whereNumber('candidate')->name('media.candidates.show');

Route::get('/candidates/manual',[CandidateController::class,'manual'])->name('media.candidates.manual');
Route::post('/candidates/manual',[CandidateController::class,'storeManual'])->name('media.candidates.store-manual');
Route::controller(\App\Http\Controllers\Media\CandidateReviewController::class)
    ->prefix('candidates/{candidate}')->whereNumber('candidate')->name('media.candidates.')->group(function(): void {
        Route::get('/review','review')->name('review');
        Route::get('/approval','approval')->name('approval');
        Route::post('/approval-preview','previewApproval')->name('approval-preview');
        Route::post('/approve','approve')->name('approve');
        Route::post('/hold','hold')->name('hold');
        Route::post('/reject','reject')->name('reject');
        Route::post('/mark-duplicate','markDuplicate')->name('duplicate');
    });
