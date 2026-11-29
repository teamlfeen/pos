<?php

use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\CustomerAccountController;
use App\Http\Controllers\Api\DeliveryController;
use App\Http\Controllers\Api\InvoiceRequestController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PurchaseRequestController;
use App\Http\Controllers\Api\QuotationController;
use App\Http\Controllers\Api\RestaurantController;
use App\Http\Controllers\Api\TransferRequestController;
use App\Http\Controllers\StoreIntegrationController;
use Illuminate\Support\Facades\Route;

// إشعارات المتاجر الخارجية (زد، سلة): الرمز السري في الرابط
Route::post('/hooks/{provider}/{token}', [StoreIntegrationController::class, 'webhook'])
    ->where(['provider' => 'zid|salla', 'token' => '[A-Za-z0-9]{48}'])->middleware('throttle:240,1')->name('integrations.webhook');

// خدمة تحديث Apple Wallet (webServiceURL = /api/wallet/apple)
Route::prefix('wallet/apple/v1')->controller(\App\Http\Controllers\Wallet\AppleWalletController::class)->middleware('throttle:120,1')->group(function () {
    Route::post('/devices/{device}/registrations/{type}/{serial}', 'register')->name('wallet.apple.register');
    Route::delete('/devices/{device}/registrations/{type}/{serial}', 'unregister');
    Route::get('/devices/{device}/registrations/{type}', 'serials');
    Route::get('/passes/{type}/{serial}', 'show');
    Route::post('/log', 'log');
});

// API تطبيق الموظف (v1) — التوثيق في docs/API.md
Route::prefix('v1')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware(['auth:sanctum', 'subscribed', 'throttle:120,1'])->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        Route::get('/registers', [CatalogController::class, 'registers']);
        Route::get('/categories', [CatalogController::class, 'categories']);
        Route::get('/products', [CatalogController::class, 'products']);
        Route::get('/products/{parent}/variants', [CatalogController::class, 'variants'])->whereNumber('parent');
        Route::get('/products/barcode/{code}', [CatalogController::class, 'barcode'])->where('code', '[A-Za-z0-9_-]{1,64}');
        Route::get('/customers', [CatalogController::class, 'customers']);
        Route::get('/customers/{party}/account', [CustomerAccountController::class, 'show'])->whereNumber('party');
        Route::post('/customers/{party}/statement-link', [CustomerAccountController::class, 'statementLink'])->whereNumber('party');
        Route::post('/customers/{party}/payments', [CustomerAccountController::class, 'collect'])->whereNumber('party')->middleware('throttle:30,1');
        Route::get('/suppliers', [CustomerAccountController::class, 'suppliers']);
        Route::get('/suppliers/{party}/account', [CustomerAccountController::class, 'show'])->whereNumber('party');
        Route::get('/collections/mine', [CustomerAccountController::class, 'mine']);
        Route::get('/gift-cards/lookup', [CatalogController::class, 'giftCard']);

        Route::get('/invoice-requests', [InvoiceRequestController::class, 'index']);
        Route::post('/invoice-requests', [InvoiceRequestController::class, 'store']);
        Route::get('/invoice-requests/{invoiceRequest}', [InvoiceRequestController::class, 'show']);
        Route::post('/invoice-requests/{invoiceRequest}/cancel', [InvoiceRequestController::class, 'cancel']);

        Route::get('/quotations', [QuotationController::class, 'index']);
        Route::post('/quotations', [QuotationController::class, 'store']);
        Route::get('/quotations/{quotation}', [QuotationController::class, 'show']);
        Route::post('/quotations/{quotation}/send', [QuotationController::class, 'send']);

        Route::get('/purchase-requests/locations', [PurchaseRequestController::class, 'locations']);
        Route::get('/purchase-requests', [PurchaseRequestController::class, 'index']);
        Route::post('/purchase-requests', [PurchaseRequestController::class, 'store']);
        Route::get('/purchase-requests/{purchaseRequest}', [PurchaseRequestController::class, 'show'])->whereNumber('purchaseRequest');
        Route::post('/purchase-requests/{purchaseRequest}/cancel', [PurchaseRequestController::class, 'cancel'])->whereNumber('purchaseRequest');

        Route::get('/transfer-requests/locations', [TransferRequestController::class, 'locations']);
        Route::get('/transfer-requests/products', [TransferRequestController::class, 'products']);
        Route::get('/transfer-requests', [TransferRequestController::class, 'index']);
        Route::post('/transfer-requests', [TransferRequestController::class, 'store']);
        Route::get('/transfer-requests/{transferRequest}', [TransferRequestController::class, 'show'])->whereNumber('transferRequest');
        Route::post('/transfer-requests/{transferRequest}/cancel', [TransferRequestController::class, 'cancel'])->whereNumber('transferRequest');
        Route::post('/transfer-requests/{transferRequest}/dispatch', [TransferRequestController::class, 'dispatch'])->whereNumber('transferRequest');
        Route::post('/transfer-requests/{transferRequest}/reject', [TransferRequestController::class, 'reject'])->whereNumber('transferRequest');
        Route::post('/transfer-requests/{transferRequest}/receive', [TransferRequestController::class, 'receive'])->whereNumber('transferRequest');

        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::get('/notifications/count', [NotificationController::class, 'count']);
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
        Route::post('/notifications/{id}/read', [NotificationController::class, 'read'])->whereUuid('id');

        Route::get('/deliveries', [DeliveryController::class, 'index']);
        Route::get('/deliveries/{order}', [DeliveryController::class, 'show'])->whereNumber('order');
        Route::post('/deliveries/{order}/pickup', [DeliveryController::class, 'pickup'])->whereNumber('order');
        Route::post('/deliveries/{order}/arrived', [DeliveryController::class, 'arrived'])->whereNumber('order');
        Route::post('/deliveries/{order}/deliver', [DeliveryController::class, 'deliver'])->whereNumber('order');

        // وضع النادل: الطاولات وطلباتها، والإرسال للمطبخ (الدفع على الصندوق)
        Route::get('/restaurant', [RestaurantController::class, 'index']);
        Route::post('/restaurant/orders', [RestaurantController::class, 'store'])->middleware('throttle:60,1');
        Route::get('/restaurant/orders/{order}', [RestaurantController::class, 'show'])->whereNumber('order');
        Route::post('/restaurant/orders/{order}', [RestaurantController::class, 'update'])->whereNumber('order')->middleware('throttle:60,1');
        Route::post('/restaurant/orders/{order}/cancel', [RestaurantController::class, 'cancel'])->whereNumber('order');
        Route::post('/restaurant/requests/{tableRequest}/accept', [RestaurantController::class, 'acceptRequest'])->whereNumber('tableRequest');
        Route::post('/restaurant/requests/{tableRequest}/reject', [RestaurantController::class, 'rejectRequest'])->whereNumber('tableRequest');

        Route::get('/attendance', [AttendanceController::class, 'show']);
        Route::post('/attendance/{action}', [AttendanceController::class, 'punch'])->where('action', 'check-in|check-out');
    });
});
