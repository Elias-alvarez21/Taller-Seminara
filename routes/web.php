<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\RepuestoController;
use Illuminate\Support\Facades\Route;

Route::get('/', [RepuestoController::class, 'index']);

Route::get('/admin/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/admin/login', [AuthController::class, 'login']);
Route::post('/admin/logout', [AuthController::class, 'logout']);

Route::middleware('auth')->group(function () {
    Route::get('/admin', function () {
        return view('admin.index');
    });
});
