<?php

use App\Http\Controllers\BakongPaymentController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('home');
});

Route::post('/bakong/payment', [BakongPaymentController::class, 'create'])
    ->name('bakong.payment.create');

Route::post('/bakong/payment/status', [BakongPaymentController::class, 'status'])
    ->name('bakong.payment.status');
