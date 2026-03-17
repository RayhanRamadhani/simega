<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\ListTaskController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ChatbotController;

// Semua routes, baik publik maupun dilindungi
Route::middleware('throttle:api')->group(function () {
    // Public routes
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('/login', [UserController::class, 'login']);
        Route::post('/register', [UserController::class, 'store']);
        Route::post('/verify-otp', [UserController::class, 'verifyOtp']);
        Route::post('/resend-otp', [UserController::class, 'resendOtp']); // Pindahkan ke sini
    });

    // Protected routes
    Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function () {
        // User routes
        Route::post('/logout', [UserController::class, 'logout']);
        Route::get('/profile', [ProfileController::class, 'show']); // Add GET endpoint
        Route::put('/profile', [ProfileController::class, 'update']);
        Route::post('/profile/photo', [ProfileController::class, 'uploadPhoto']);
        
        // Dashboard route
        Route::get('/dashboard', [DashboardController::class, 'index']);
        
        // Task routes (resource controller approach)
        Route::resource('task', TaskController::class)->except(['create', 'edit']);
        Route::patch('/task/{task}/toggle-priority', [TaskController::class, 'togglePriority']);
        Route::patch('/task/{task}/toggle-status', [TaskController::class, 'toggleStatus']);
        
        // List task routes as nested resources
        Route::get('/task/{task}/list', [ListTaskController::class, 'index']);
        Route::post('/task/{task}/list', [ListTaskController::class, 'store']);
        Route::get('/list/{list}', [ListTaskController::class, 'show']);
        Route::put('/list/{list}', [ListTaskController::class, 'update']);
        Route::delete('/list/{list}', [ListTaskController::class, 'destroy']);
        Route::patch('/list/{list}/toggle-status', [ListTaskController::class, 'toggleStatus']);
        
        // Payment routes
        Route::post('/payment/process', [PaymentController::class, 'process']); // singular
        Route::get('/transaction', [PaymentController::class, 'getTransactions']); // singular
        Route::get('/transaction/{id}', [PaymentController::class, 'getTransaction']); // consistent parameter
    });

    // Chatbot dengan throttle yang lebih ketat
    Route::middleware(['auth:sanctum', 'throttle:20,1'])->group(function () {
        Route::post('/chatbot', [ChatbotController::class, 'chat']);
        Route::get('/chatbot/history', [ChatbotController::class, 'getHistory']);
        Route::delete('/chatbot/history', [ChatbotController::class, 'clearHistory']); // Tambahkan ini
    });

    // Payment callback from Midtrans (no auth required)
    Route::post('/payment/callback', [PaymentController::class, 'callback']);
});