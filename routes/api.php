<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\AdminController;

// Public Routes
Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login']);
});

Route::post('purchase', [TransactionController::class, 'purchase']);

// Protected Routes
Route::middleware('auth:api')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('refresh', [AuthController::class, 'refresh']);
    });
});

// Admin Routes (Protected + Admin Role)
Route::middleware(['auth:api', 'admin'])->prefix('admin')->group(function () {
    // Gateway Management
    Route::get('gateways', [AdminController::class, 'gateways']);
    Route::put('gateways/{id}/status', [AdminController::class, 'updateGatewayStatus']);
    Route::put('gateways/{id}/priority', [AdminController::class, 'updateGatewayPriority']);

    // User Management
    Route::get('users', [AdminController::class, 'users']);
    Route::post('users', [AdminController::class, 'storeUser']);
    Route::put('users/{id}', [AdminController::class, 'updateUser']);
    Route::delete('users/{id}', [AdminController::class, 'deleteUser']);

    // Product Management
    Route::get('products', [AdminController::class, 'products']);
    Route::post('products', [AdminController::class, 'storeProduct']);
    Route::put('products/{id}', [AdminController::class, 'updateProduct']);
    Route::delete('products/{id}', [AdminController::class, 'deleteProduct']);

    // Client Management
    Route::get('clients', [AdminController::class, 'clients']);
    Route::get('clients/{id}', [AdminController::class, 'showClient']);

    // Transaction Management
    Route::get('transactions', [TransactionController::class, 'index']);
    Route::get('transactions/{id}', [TransactionController::class, 'show']);
    Route::post('transactions/{id}/refund', [TransactionController::class, 'refund']);
});
