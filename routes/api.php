<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TopUpRequestController;
use Illuminate\Support\Facades\Route;

// حد للمحاولات لمنع تخمين كلمة المرور أو رمز التحقق
Route::middleware('throttle:6,1')->prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/verify-email', [AuthController::class, 'verifyEmail']);
    Route::post('/resend-code', [AuthController::class, 'resendCode']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::patch('/auth/profile', [AuthController::class, 'updateProfile']);

    Route::middleware('role:borrower')->group(function () {
        Route::post('/wallet/requests', [TopUpRequestController::class, 'store']);
        Route::get('/wallet/requests/my', [TopUpRequestController::class, 'my']);
        Route::post('/orders', [OrderController::class, 'store']);
        Route::get('/orders/my', [OrderController::class, 'my']);
        Route::patch('/orders/my/{id}/received', [OrderController::class, 'confirmReceived'])->whereNumber('id');
    });

    Route::middleware('role:owner')->group(function () {
        Route::get('/wallet/requests', [TopUpRequestController::class, 'index']);
        Route::patch('/wallet/requests/{id}', [TopUpRequestController::class, 'update'])->whereNumber('id');
        Route::post('/wallet/top-up', [\App\Http\Controllers\WalletController::class, 'topUp']);
        Route::get('/orders', [OrderController::class, 'index']);
        Route::get('/orders/{order}', [OrderController::class, 'show']);
        Route::patch('/orders/{id}/status', [OrderController::class, 'updateStatus'])->whereNumber('id');
        Route::patch('/orders/{order}/payment', [OrderController::class, 'updatePayment']);
    });

    Route::get('/reports/orders', [ReportController::class, 'orders']);
    Route::get('/reports/books', [ReportController::class, 'books']);
});
