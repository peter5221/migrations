<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;

Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

// API endpoints for AJAX polling
Route::prefix('api')->group(function () {
    Route::get('/metrics', [DashboardController::class, 'metrics'])->name('api.metrics');
    Route::get('/logs', [DashboardController::class, 'logs'])->name('api.logs');
    Route::get('/logs/{id}', [DashboardController::class, 'logDetails'])->name('api.logs.details');
    Route::delete('/logs', [DashboardController::class, 'clearLogs'])->name('api.logs.clear');
    Route::post('/jobs/{uuid}/retry', [DashboardController::class, 'retryJob'])->name('api.jobs.retry');
    Route::delete('/jobs/{uuid}', [DashboardController::class, 'deleteJob'])->name('api.jobs.delete');
    Route::post('/seed-logs', [DashboardController::class, 'seedLogs'])->name('api.seed-logs');
});
