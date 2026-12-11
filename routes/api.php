<?php

use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\CourierController;
use App\Http\Controllers\Api\CustomerAccountController;
use App\Http\Controllers\Api\DeliveryController;
use App\Http\Controllers\Api\LockerDeviceController;
use App\Http\Controllers\Api\InvoiceRequestController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PaymentLinkController;
use App\Http\Controllers\Api\PosController;
use App\Http\Controllers\Api\PurchaseRequestController;
use App\Http\Controllers\Api\QuotationController;
use App\Http\Controllers\Api\RestaurantController;
use App\Http\Controllers\Api\TransferRequestController;
use App\Http\Controllers\Api\WorkOrderController;
use App\Http\Controllers\DeliveryWebhookController;
use App\Http\Controllers\DesktopController;
use App\Http\Controllers\PaymentAttachmentController;
use App\Http\Controllers\ShippingWebhookController;
use App\Http\Controllers\StoreIntegrationController;
use App\Http\Controllers\Wallet\AppleWalletController;
use App\Support\Brand;
use App\Support\DevicePrint;
use App\Support\StoreDomain;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// إشعارات المتاجر الخارجية (زد، سلة): الرمز السري في الرابط
// Caddy (on_demand_tls ask) يسأل قبل إصدار شهادة: 200 لنطاق مفعّل لمتجر أو لنطاق المنصة (config/brand)، وإلا 404 فلا تُصدر شهادة لنطاق غريب
Route::get('/caddy/ask', fn (Request $request) => in_array($d = StoreDomain::normalize($request->query('domain')), Brand::hosts(), true) || StoreDomain::establishmentFor($d)
    ? response('ok') : response('unknown', 404))->middleware('throttle:120,1')->name('caddy.ask');

// طلبات تطبيقات التوصيل (TAS-3065): رابط لكل حساب منصة في فرع، والتوقيع حسب طريقة الربط
Route::post('/hooks/delivery/{token}', DeliveryWebhookController::class)
    ->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:600,1')->name('delivery.webhook');

Route::post('/hooks/{provider}/{token}', [StoreIntegrationController::class, 'webhook'])
    ->where(['provider' => 'zid|salla', 'token' => '[A-Za-z0-9]{48}'])->middleware('throttle:240,1')->name('integrations.webhook');

// شحن لفين (TAS-2858): رابط واحد لحساب طرود للمنصة، والمفتاح السري للمنصة في ترويسة Authorization
Route::post('/shipping/torod-platform', [ShippingWebhookController::class, 'platform'])
    ->middleware('throttle:240,1')->name('shipping.torod-platform-webhook');

// تحديث حالة الشحنة من طرود (TAS-2845): رابط لكل شركة شحن، والمفتاح السري في ترويسة Authorization
Route::post('/shipping/torod/{carrier}', [ShippingWebhookController::class, 'torod'])
    ->wherePublicId('carrier')->middleware('throttle:240,1')->name('shipping.torod-webhook');

// رابط الدفع العام بشكل باك إقامتك (TAS-2822): التفاصيل، وفتح الجلسة، والنتيجة
Route::prefix('payments')->where(['token' => '[A-Za-z0-9_-]{43}'])->controller(PaymentLinkController::class)->middleware('throttle:60,1')->group(function () {
    Route::get('/link/{token}', 'show')->name('api.payments.link');
    Route::post('/checkout/{token}', 'checkout')->middleware('throttle:10,1')->name('api.payments.checkout');
    Route::get('/verify/{token}', 'verify')->name('api.payments.verify');
});

// جهاز الخزانة الذكية (TAS-3370): بتوكن الجهاز بلا مستخدم. الحالة وطلبات الفتح، وتأكيد الفتح، واستلام المستلم بالرمز أو QR
Route::prefix('locker')->controller(LockerDeviceController::class)->middleware('throttle:120,1')->group(function () {
    Route::get('/status', 'status');
    Route::post('/opened', 'opened');
    Route::post('/pickup', 'pickup')->middleware('throttle:20,1');
});

// خدمة تحديث Apple Wallet (webServiceURL = /api/wallet/apple)
Route::prefix('wallet/apple/v1')->controller(AppleWalletController::class)->middleware('throttle:120,1')->group(function () {
    Route::post('/devices/{device}/registrations/{type}/{serial}', 'register')->name('wallet.apple.register');
    Route::delete('/devices/{device}/registrations/{type}/{serial}', 'unregister');
    Route::get('/devices/{device}/registrations/{type}', 'serials');
    Route::get('/passes/{type}/{serial}', 'show');
    Route::post('/log', 'log');
});

// API تطبيق الموظف (v1) — التوثيق في docs/API.md
Route::prefix('v1')->group(function () {
    // فحص ترخيص نسخة سطح المكتب (TAS-3110): برمز الجهاز لا بجلسة، فيعمل ولو انتهى الاشتراك ليُبلغ النسخة
    Route::post('/desktop/check', [DesktopController::class, 'check'])->middleware('throttle:30,1');
    Route::get('/desktop/update/{platform}', [DesktopController::class, 'update'])->whereIn('platform', ['win32', 'darwin'])->middleware('throttle:6,1');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/auth/two-factor', [AuthController::class, 'twoFactor'])->middleware('throttle:10,1,api-2fa');
    Route::post('/auth/two-factor/resend', [AuthController::class, 'twoFactorResend'])->middleware('throttle:6,1,api-2fa-send');
    // الجلسات (TAS-3066): تجديد الأكسس بالرفرش، وتسجيل الخروج والأجهزة المتصلة تعمل ولو انتهى الاشتراك
    Route::post('/auth/refresh', [AuthController::class, 'refresh'])->middleware('throttle:30,1');
    Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/sessions', [AuthController::class, 'sessions']);
        Route::delete('/auth/sessions', [AuthController::class, 'endOtherSessions']);
        Route::delete('/auth/sessions/{session}', [AuthController::class, 'endSession']);
    });

    Route::middleware(['auth:sanctum', 'subscribed', 'throttle:120,1'])->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/device-info', [AuthController::class, 'deviceInfo'])->middleware('throttle:10,1');

        Route::get('/registers', [CatalogController::class, 'registers']);
        Route::get('/categories', [CatalogController::class, 'categories']);
        Route::patch('/categories/{category}', [CatalogController::class, 'updateCategory']);
        Route::get('/category-icons', [CatalogController::class, 'categoryIcons']);
        Route::get('/products', [CatalogController::class, 'products']);
        Route::get('/products/{parent}/variants', [CatalogController::class, 'variants']);
        Route::get('/products/barcode/{code}', [CatalogController::class, 'barcode'])->where('code', '[A-Za-z0-9_-]{1,64}');
        Route::get('/customers', [CatalogController::class, 'customers']);
        Route::get('/customers/{party}/account', [CustomerAccountController::class, 'show']);
        Route::post('/customers/{party}/statement-link', [CustomerAccountController::class, 'statementLink']);
        Route::post('/customers/{party}/payments', [CustomerAccountController::class, 'collect'])->middleware('throttle:30,1');
        // طرق الدفع بحقولها ومرفقاتها، ورفع المرفق قبل إرسال الدفعة (TAS-2696)
        Route::get('/payment-methods', [CustomerAccountController::class, 'paymentMethods']);
        Route::post('/payment-attachments', [PaymentAttachmentController::class, 'store'])->middleware('throttle:60,1');
        Route::get('/suppliers', [CustomerAccountController::class, 'suppliers']);
        Route::get('/suppliers/{party}/account', [CustomerAccountController::class, 'show']);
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

        // موظف المعاينة: استلام السيارة وفحصها وتصويرها وتوقيع العميل وتقرير الفحص (TAS-3285)
        Route::controller(WorkOrderController::class)->prefix('work-orders')->group(function () {
            Route::get('/meta', 'meta');
            Route::get('/', 'index');
            Route::post('/', 'store')->middleware('throttle:30,1');
            Route::get('/{order}', 'show')->wherePublicId('order');
            Route::patch('/{order}', 'update')->wherePublicId('order');
            Route::post('/{order}/status', 'status')->wherePublicId('order');
            Route::post('/{order}/photos', 'photo')->wherePublicId('order')->middleware('throttle:60,1');
            Route::get('/{order}/photos/{photo}', 'photoFile')->wherePublicId('order', 'photo');
            Route::delete('/{order}/photos/{photo}', 'photoDelete')->wherePublicId('order', 'photo');
            Route::post('/{order}/sign', 'sign')->wherePublicId('order');
            Route::post('/{order}/share', 'share')->wherePublicId('order');
            Route::post('/{order}/invoice', 'invoice')->wherePublicId('order');
        });

        Route::get('/purchase-requests/locations', [PurchaseRequestController::class, 'locations']);
        Route::get('/purchase-requests', [PurchaseRequestController::class, 'index']);
        Route::post('/purchase-requests', [PurchaseRequestController::class, 'store']);
        Route::get('/purchase-requests/{purchaseRequest}', [PurchaseRequestController::class, 'show']);
        Route::post('/purchase-requests/{purchaseRequest}/cancel', [PurchaseRequestController::class, 'cancel']);

        Route::get('/transfer-requests/locations', [TransferRequestController::class, 'locations']);
        Route::get('/transfer-requests/products', [TransferRequestController::class, 'products']);
        Route::get('/transfer-requests', [TransferRequestController::class, 'index']);
        Route::post('/transfer-requests', [TransferRequestController::class, 'store']);
        Route::get('/transfer-requests/{transferRequest}', [TransferRequestController::class, 'show']);
        Route::post('/transfer-requests/{transferRequest}/cancel', [TransferRequestController::class, 'cancel']);
        Route::post('/transfer-requests/{transferRequest}/dispatch', [TransferRequestController::class, 'dispatch']);
        Route::post('/transfer-requests/{transferRequest}/reject', [TransferRequestController::class, 'reject']);
        Route::post('/transfer-requests/{transferRequest}/receive', [TransferRequestController::class, 'receive']);

        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::get('/notifications/count', [NotificationController::class, 'count']);
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
        Route::post('/notifications/{id}/read', [NotificationController::class, 'read'])->whereUuid('id');

        Route::get('/deliveries', [DeliveryController::class, 'index']);
        Route::get('/deliveries/{order}', [DeliveryController::class, 'show']);
        Route::post('/deliveries/{order}/pickup', [DeliveryController::class, 'pickup']);
        Route::post('/deliveries/{order}/arrived', [DeliveryController::class, 'arrived']);
        Route::post('/deliveries/{order}/deliver', [DeliveryController::class, 'deliver']);
        Route::post('/deliveries/{order}/receipt', [DeliveryController::class, 'receipt']);

        // شركة الشحن (TAS-3370): المسح في المحطة، وكشوف التحميل، وجولة المندوب والتسليم، ونقطة الاستلام
        Route::get('/courier', [CourierController::class, 'index']);
        Route::post('/courier/scan', [CourierController::class, 'scan']);
        Route::post('/courier/lookup', [CourierController::class, 'lookup']);
        Route::post('/courier/ping', [CourierController::class, 'ping'])->middleware('throttle:30,1');
        Route::post('/courier/manifests/{manifest}/load', [CourierController::class, 'load'])->wherePublicId('manifest');
        Route::post('/courier/manifests/{manifest}/receive', [CourierController::class, 'receive'])->wherePublicId('manifest');
        Route::post('/courier/runs/{run}/start', [CourierController::class, 'start'])->wherePublicId('run');
        Route::post('/courier/shipments/{shipment}/deliver', [CourierController::class, 'deliver'])->wherePublicId('shipment');
        Route::post('/courier/shipments/{shipment}/fail', [CourierController::class, 'fail'])->wherePublicId('shipment');

        // وضع النادل: الطاولات وطلباتها، والإرسال للمطبخ (الدفع على الصندوق)
        Route::get('/restaurant', [RestaurantController::class, 'index']);
        Route::post('/restaurant/orders', [RestaurantController::class, 'store'])->middleware('throttle:60,1');
        Route::get('/restaurant/orders/{order}', [RestaurantController::class, 'show']);
        Route::post('/restaurant/orders/{order}', [RestaurantController::class, 'update'])->middleware('throttle:60,1');
        Route::post('/restaurant/orders/{order}/cancel', [RestaurantController::class, 'cancel']);
        Route::post('/restaurant/requests/{tableRequest}/accept', [RestaurantController::class, 'acceptRequest']);
        Route::post('/restaurant/requests/{tableRequest}/reject', [RestaurantController::class, 'rejectRequest']);

        // جهاز الكاشير (TAS-3284): البيع من الجهاز، وفواتير الصندوق، والوردية، وروابط الطباعة على طابعة الجهاز (DevicePrint)
        Route::post('/pos/total', [PosController::class, 'total'])->middleware('throttle:120,1');
        Route::post('/pos/sales', [PosController::class, 'sell'])->middleware('throttle:60,1');
        Route::get('/pos/invoices', [PosController::class, 'invoices']);
        // رابط الدفع من الجهاز (TAS-3306): يُنشأ بالبيع نفسه (payments[].method=link وpay_link)، ثم حالته وإرساله وإلغاؤه
        Route::get('/pos/pay-links/{payRequest}', [PosController::class, 'payLink'])->whereNumber('payRequest');
        Route::post('/pos/pay-links/{payRequest}/send', [PosController::class, 'payLinkSend'])->whereNumber('payRequest')->middleware('throttle:20,1');
        Route::post('/pos/pay-links/{payRequest}/cancel', [PosController::class, 'payLinkCancel'])->whereNumber('payRequest');
        Route::post('/pos/pay-links/{payRequest}/expiry', [PosController::class, 'payLinkExpiry'])->whereNumber('payRequest')->middleware('throttle:20,1');
        Route::get('/print/{kind}/{key}', [PosController::class, 'print'])->whereIn('kind', array_keys(DevicePrint::KINDS))->where('key', '[a-z0-9]{20}');
        Route::get('/registers/{register}/session', [PosController::class, 'session'])->whereNumber('register');
        Route::post('/registers/{register}/session', [PosController::class, 'open'])->whereNumber('register');
        Route::post('/sessions/{session}/close', [PosController::class, 'close'])->where('session', '[a-z0-9]{20}');

        Route::get('/attendance', [AttendanceController::class, 'show']);
        Route::post('/attendance/{action}', [AttendanceController::class, 'punch'])->where('action', 'check-in|check-out');
    });
});

// الواجهة البرمجية العامة للتكامل (TAS-3371): مفتاح المنشأة بنطاقات وحدود، وأخطاء موحدة، وترقيم بالمؤشر، وIdempotency-Key لكل POST.
// التوثيق docs/PUBLIC_API.md
Route::prefix('public/v1')->middleware('public.api')->name('public-api.')->group(function () {
    Route::get('/me', \App\Http\Controllers\PublicApi\MeController::class)->name('me');
    Route::middleware('public.scope:products:read')->group(function () {
        Route::get('/products', [\App\Http\Controllers\PublicApi\ProductController::class, 'index'])->name('products.index');
        Route::get('/products/{product}', [\App\Http\Controllers\PublicApi\ProductController::class, 'show'])->name('products.show');
        Route::get('/categories', [\App\Http\Controllers\PublicApi\CategoryController::class, 'index'])->name('categories.index');
        Route::get('/categories/{category}', [\App\Http\Controllers\PublicApi\CategoryController::class, 'show'])->name('categories.show');
    });
    Route::middleware(['public.scope:products:write', 'public.idempotent'])->group(function () {
        Route::post('/products', [\App\Http\Controllers\PublicApi\ProductController::class, 'store'])->name('products.store');
        Route::patch('/products/{product}', [\App\Http\Controllers\PublicApi\ProductController::class, 'update'])->name('products.update');
        Route::post('/categories', [\App\Http\Controllers\PublicApi\CategoryController::class, 'store'])->name('categories.store');
        Route::patch('/categories/{category}', [\App\Http\Controllers\PublicApi\CategoryController::class, 'update'])->name('categories.update');
        Route::delete('/categories/{category}', [\App\Http\Controllers\PublicApi\CategoryController::class, 'destroy'])->name('categories.destroy');
    });
});
