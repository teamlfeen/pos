<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CashMovementController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceRequestController;
use App\Http\Controllers\PartyController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\RegisterSessionController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\StructureController;
use App\Http\Controllers\TerminalChargeController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1');
});

// رابط الفاتورة العام (من غير دخول)
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/i/{token}', [InvoiceController::class, 'publicShow'])->where('token', '[A-Za-z0-9]{40}')->name('invoices.public');
    Route::get('/i/{token}/pdf', [InvoiceController::class, 'publicPdf'])->where('token', '[A-Za-z0-9]{40}')->name('invoices.public.pdf');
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

    Route::get('/pos', [PosController::class, 'index'])->name('pos');
    Route::post('/pos/sale', [PosController::class, 'store'])->name('pos.store');

    Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::get('/invoices/{invoice}/print', [InvoiceController::class, 'print'])->name('invoices.print');
    Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::post('/invoices/{invoice}/returns', [InvoiceController::class, 'storeReturn'])->name('invoices.returns');

    Route::get('/invoice-requests', [InvoiceRequestController::class, 'index'])->name('invoice-requests.index');
    Route::post('/invoice-requests', [InvoiceRequestController::class, 'store'])->name('invoice-requests.store');
    Route::post('/invoice-requests/{invoiceRequest}/accept', [InvoiceRequestController::class, 'accept'])->name('invoice-requests.accept');
    Route::post('/invoice-requests/{invoiceRequest}/reject', [InvoiceRequestController::class, 'reject'])->name('invoice-requests.reject');
    Route::post('/invoice-requests/{invoiceRequest}/cancel', [InvoiceRequestController::class, 'cancel'])->name('invoice-requests.cancel');

    Route::get('/sessions', [RegisterSessionController::class, 'index'])->name('sessions.index');
    Route::post('/registers/{register}/sessions', [RegisterSessionController::class, 'open'])->name('sessions.open');
    Route::get('/sessions/{session}', [RegisterSessionController::class, 'show'])->name('sessions.show');
    Route::post('/sessions/{session}/close', [RegisterSessionController::class, 'close'])->name('sessions.close');

    Route::get('/purchases', [PurchaseController::class, 'index'])->name('purchases.index');
    Route::post('/purchases', [PurchaseController::class, 'store'])->name('purchases.store');
    Route::get('/transfers', [StockTransferController::class, 'index'])->name('transfers.index');
    Route::post('/transfers', [StockTransferController::class, 'store'])->name('transfers.store');
});
