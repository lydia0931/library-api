<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

// ---------- بدون تسجيل دخول ----------
Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/verify-email', [AuthController::class, 'verifyEmail']);
Route::post('/auth/resend-code', [AuthController::class, 'resendCode']);
Route::post('/auth/login', [AuthController::class, 'login']);

// ---------- يحتاج token ----------
Route::middleware('auth:sanctum')->group(function () {

    // الحساب
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::patch('/auth/profile', [AuthController::class, 'updateProfile']);

    // المستعير
    Route::post('/orders', [OrderController::class, 'store']);
    Route::get('/orders/my', [OrderController::class, 'my']);

    // صاحب المكتبة
    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{id}', [OrderController::class, 'show']);
    Route::patch('/orders/{id}/status', [OrderController::class, 'updateStatus']);
    Route::patch('/orders/{id}/payment', [OrderController::class, 'updatePayment']);

    // التقارير (طلب إضافي: احذفي هالسطرين وسطر الـ use إذا بدك تشيليها)
    Route::get('/reports/orders', [ReportController::class, 'orders']);
    Route::get('/reports/books', [ReportController::class, 'books']);
});