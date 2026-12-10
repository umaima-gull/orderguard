<?php

use App\Http\Controllers\ApiOrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['apikey', 'throttle:120,1'])->group(function () {
    Route::post('/orders', [ApiOrderController::class, 'store']);
    Route::get('/orders/{externalId}', [ApiOrderController::class, 'show']);
});