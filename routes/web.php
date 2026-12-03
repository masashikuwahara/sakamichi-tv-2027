<?php

use Illuminate\Support\Facades\Route;

require __DIR__.'/sakamichi-step3c-preview.php';
require __DIR__.'/media.php';

Route::get('/', function () {
    return view('welcome');
});
