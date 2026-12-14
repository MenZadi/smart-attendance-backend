<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\QrDisplayController;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/qr-display', [QrDisplayController::class, 'page']);
Route::get('/qr-display/token', [QrDisplayController::class, 'token']);
