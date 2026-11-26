<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CashMovementController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PartyController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\StructureController;
use App\Http\Controllers\TerminalChargeController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/structure', StructureController::class)->name('structure');
    Route::get('/registers', RegisterController::class)->name('registers');
    Route::get('/cash', [CashMovementController::class, 'index'])->name('cash.index');
    Route::post('/cash', [CashMovementController::class, 'store'])->name('cash.store');
    Route::post('/terminals/{terminal}/charge', TerminalChargeController::class)->name('terminals.charge');
    Route::get('/products', ProductController::class)->name('products');
    Route::get('/parties', PartyController::class)->name('parties');
});
