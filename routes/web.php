<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AdminLcpController;
use App\Http\Controllers\RepuestoController;
use Illuminate\Support\Facades\Route;

Route::get('/', [RepuestoController::class, 'index']);

Route::get('/admin/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/admin/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::post('/admin/logout', [AuthController::class, 'logout']);

Route::middleware('auth')->group(function () {
    Route::get('/admin', [AdminLcpController::class, 'index']);
    Route::post('/admin/lcp/download', [AdminLcpController::class, 'download'])->name('admin.lcp.download');
    Route::post('/admin/lcp/import', [AdminLcpController::class, 'import'])->name('admin.lcp.import');
    Route::post('/admin/lcp/schedule', [AdminLcpController::class, 'saveSchedule'])->name('admin.lcp.schedule');
});
