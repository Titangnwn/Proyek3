<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CommentController;
use App\Http\Controllers\Api\MyReportController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\WeatherController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    try {
        DB::connection()->getPdo();
        $dbStatus = 'connected';
    } catch (\Throwable $e) {
        $dbStatus = 'disconnected';
    }

    return response()->json([
        'success' => $dbStatus === 'connected',
        'message' => $dbStatus === 'connected'
            ? 'Backend Bandung Siaga siap digunakan.'
            : 'Koneksi database bermasalah.',
        'data' => [
            'app' => config('app.name'),
            'database' => $dbStatus,
            'timezone' => config('app.timezone'),
            'timestamp' => now()->toIso8601String(),
        ],
    ], $dbStatus === 'connected' ? 200 : 503);
});

// Authentication & Profile API
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:auth');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth');
    Route::get('/google/config', [AuthController::class, 'googleConfig']);
    Route::post('/google', [AuthController::class, 'googleLogin'])->middleware('throttle:auth');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::put('/profile', [AuthController::class, 'updateProfile']);
        Route::put('/password', [AuthController::class, 'updatePassword']);
    });
});

// Reports API (public reads + authenticated/admin writes)
Route::prefix('reports')->group(function () {
    Route::get('/statistics', [ReportController::class, 'statistics']);
    Route::get('/map', [ReportController::class, 'map']);
    Route::get('/', [ReportController::class, 'index']);
    Route::get('/{report}', [ReportController::class, 'show'])->whereNumber('report');
    Route::get('/{report}/comments', [CommentController::class, 'index'])->whereNumber('report');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/', [ReportController::class, 'store'])->middleware('throttle:reports');
        Route::put('/{report}', [ReportController::class, 'update'])->whereNumber('report');
        Route::delete('/{report}', [ReportController::class, 'destroy'])->whereNumber('report');
        Route::patch('/{report}/status', [ReportController::class, 'updateStatus'])
            ->middleware('admin')
            ->whereNumber('report');

        Route::post('/{report}/comments', [CommentController::class, 'store'])
            ->middleware('throttle:comments')
            ->whereNumber('report');
    });
});

// Comments deletion API
Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])
    ->middleware('auth:sanctum')
    ->whereNumber('comment');

// Authenticated user's own report history API
Route::middleware('auth:sanctum')->prefix('my-reports')->group(function () {
    Route::get('/', [MyReportController::class, 'index']);
    Route::get('/{report}', [MyReportController::class, 'show'])->whereNumber('report');
});

// Administrator API
Route::middleware(['auth:sanctum', 'admin'])->prefix('admin')->group(function () {
    Route::get('/dashboard', [AdminController::class, 'dashboard']);
    Route::get('/reports', [AdminController::class, 'reports']);
    Route::patch('/reports/{report}/status', [AdminController::class, 'updateReportStatus'])->whereNumber('report');
    Route::delete('/reports/{report}', [AdminController::class, 'destroyReport'])->whereNumber('report');
    Route::get('/users', [AdminController::class, 'users']);
    Route::patch('/users/{user}/role', [AdminController::class, 'updateUserRole'])->whereNumber('user');
});

// BMKG Weather API (internal proxy + cache)
Route::prefix('weather')->group(function () {
    Route::get('/', [WeatherController::class, 'current']);
    Route::get('/forecast', [WeatherController::class, 'forecast']);
});
