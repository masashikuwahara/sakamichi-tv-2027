<?php

use App\Http\Controllers\Media\{AggregationController,RankingController,ExportController};
use Illuminate\Support\Facades\Route;

Route::get('/aggregations',[AggregationController::class,'index'])->name('media.aggregations.index');
Route::post('/aggregations',[AggregationController::class,'create'])->name('media.aggregations.create');
Route::get('/aggregations/{run}',[AggregationController::class,'show'])->whereNumber('run')->name('media.aggregations.show');
Route::get('/rules',[AggregationController::class,'rules'])->name('media.aggregations.rules');
Route::get('/rankings',[RankingController::class,'index'])->name('media.rankings.index');
Route::get('/rankings/{run}',[RankingController::class,'showRun'])->whereNumber('run')->name('media.rankings.show');

Route::get('/exports',[ExportController::class,'index'])->name('media.aggregations.exports');
Route::post('/exports',[ExportController::class,'create'])->name('media.aggregations.export-create');
Route::get('/exports/{export}/download',[ExportController::class,'download'])->whereNumber('export')->name('media.aggregations.download');
