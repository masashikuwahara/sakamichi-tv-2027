<?php

declare(strict_types=1);

use App\Http\Controllers\Media\ChannelController;
use Illuminate\Support\Facades\Route;

Route::get('/channels', [ChannelController::class,'index'])->name('media.channels.index');
Route::get('/channels/create', [ChannelController::class,'create'])->name('media.channels.create');
Route::post('/channels', [ChannelController::class,'store'])->name('media.channels.store');
Route::get('/channels/{channel}', [ChannelController::class,'show'])->whereNumber('channel')->name('media.channels.show');
Route::get('/channels/{channel}/edit', [ChannelController::class,'edit'])->whereNumber('channel')->name('media.channels.edit');
Route::patch('/channels/{channel}', [ChannelController::class,'update'])->whereNumber('channel')->name('media.channels.update');
