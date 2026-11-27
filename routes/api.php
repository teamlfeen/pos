<?php

use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\InvoiceRequestController;
use App\Http\Controllers\Api\QuotationController;
use Illuminate\Support\Facades\Route;

// API تطبيق الموظف (v1) — التوثيق في docs/API.md
Route::prefix('v1')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        Route::get('/registers', [CatalogController::class, 'registers']);
        Route::get('/categories', [CatalogController::class, 'categories']);
        Route::get('/products', [CatalogController::class, 'products']);
        Route::get('/products/{parent}/variants', [CatalogController::class, 'variants'])->whereNumber('parent');
        Route::get('/products/barcode/{code}', [CatalogController::class, 'barcode'])->where('code', '[A-Za-z0-9_-]{1,64}');
        Route::get('/customers', [CatalogController::class, 'customers']);
        Route::get('/gift-cards/lookup', [CatalogController::class, 'giftCard']);

        Route::get('/invoice-requests', [InvoiceRequestController::class, 'index']);
        Route::post('/invoice-requests', [InvoiceRequestController::class, 'store']);
        Route::get('/invoice-requests/{invoiceRequest}', [InvoiceRequestController::class, 'show']);
        Route::post('/invoice-requests/{invoiceRequest}/cancel', [InvoiceRequestController::class, 'cancel']);

        Route::get('/quotations', [QuotationController::class, 'index']);
        Route::post('/quotations', [QuotationController::class, 'store']);
        Route::get('/quotations/{quotation}', [QuotationController::class, 'show']);
        Route::post('/quotations/{quotation}/send', [QuotationController::class, 'send']);

        Route::get('/purchase-requests/locations', [\App\Http\Controllers\Api\PurchaseRequestController::class, 'locations']);
        Route::get('/purchase-requests', [\App\Http\Controllers\Api\PurchaseRequestController::class, 'index']);
        Route::post('/purchase-requests', [\App\Http\Controllers\Api\PurchaseRequestController::class, 'store']);
        Route::get('/purchase-requests/{purchaseRequest}', [\App\Http\Controllers\Api\PurchaseRequestController::class, 'show'])->whereNumber('purchaseRequest');
        Route::post('/purchase-requests/{purchaseRequest}/cancel', [\App\Http\Controllers\Api\PurchaseRequestController::class, 'cancel'])->whereNumber('purchaseRequest');

        Route::get('/transfer-requests/locations', [\App\Http\Controllers\Api\TransferRequestController::class, 'locations']);
        Route::get('/transfer-requests/products', [\App\Http\Controllers\Api\TransferRequestController::class, 'products']);
        Route::get('/transfer-requests', [\App\Http\Controllers\Api\TransferRequestController::class, 'index']);
        Route::post('/transfer-requests', [\App\Http\Controllers\Api\TransferRequestController::class, 'store']);
        Route::get('/transfer-requests/{transferRequest}', [\App\Http\Controllers\Api\TransferRequestController::class, 'show'])->whereNumber('transferRequest');
        Route::post('/transfer-requests/{transferRequest}/cancel', [\App\Http\Controllers\Api\TransferRequestController::class, 'cancel'])->whereNumber('transferRequest');
        Route::post('/transfer-requests/{transferRequest}/dispatch', [\App\Http\Controllers\Api\TransferRequestController::class, 'dispatch'])->whereNumber('transferRequest');
        Route::post('/transfer-requests/{transferRequest}/reject', [\App\Http\Controllers\Api\TransferRequestController::class, 'reject'])->whereNumber('transferRequest');
        Route::post('/transfer-requests/{transferRequest}/receive', [\App\Http\Controllers\Api\TransferRequestController::class, 'receive'])->whereNumber('transferRequest');

        Route::get('/notifications', [\App\Http\Controllers\Api\NotificationController::class, 'index']);
        Route::get('/notifications/count', [\App\Http\Controllers\Api\NotificationController::class, 'count']);
        Route::post('/notifications/read-all', [\App\Http\Controllers\Api\NotificationController::class, 'readAll']);
        Route::post('/notifications/{id}/read', [\App\Http\Controllers\Api\NotificationController::class, 'read'])->whereUuid('id');

        Route::get('/deliveries', [\App\Http\Controllers\Api\DeliveryController::class, 'index']);
        Route::get('/deliveries/{order}', [\App\Http\Controllers\Api\DeliveryController::class, 'show'])->whereNumber('order');
        Route::post('/deliveries/{order}/pickup', [\App\Http\Controllers\Api\DeliveryController::class, 'pickup'])->whereNumber('order');
        Route::post('/deliveries/{order}/arrived', [\App\Http\Controllers\Api\DeliveryController::class, 'arrived'])->whereNumber('order');
        Route::post('/deliveries/{order}/deliver', [\App\Http\Controllers\Api\DeliveryController::class, 'deliver'])->whereNumber('order');

        Route::get('/attendance', [AttendanceController::class, 'show']);
        Route::post('/attendance/{action}', [AttendanceController::class, 'punch'])->where('action', 'check-in|check-out');
    });
});
