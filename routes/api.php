<?php

use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\CourierController;
use App\Http\Controllers\Api\CustomerAccountController;
use App\Http\Controllers\Api\DeliveryController;
use App\Http\Controllers\Api\DeviceSettingsController;
use App\Http\Controllers\Api\InvoiceRequestController;
use App\Http\Controllers\Api\LockerDeviceController;
use App\Http\Controllers\Api\MerchantController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PaymentLinkController;
use App\Http\Controllers\Api\SoftPosController;
use App\Http\Controllers\Api\PosController;
use App\Http\Controllers\Api\PurchaseRequestController;
use App\Http\Controllers\Api\QuotationController;
use App\Http\Controllers\Api\RestaurantController;
use App\Http\Controllers\Api\StoreOrderController;
use App\Http\Controllers\Api\TransferRequestController;
use App\Http\Controllers\Api\WorkOrderController;
use App\Http\Controllers\CustomerScreenController;
use App\Http\Controllers\DeliveryWebhookController;
use App\Http\Controllers\DesktopController;
use App\Http\Controllers\PaymentAttachmentController;
use App\Http\Controllers\PublicApi\ActivityController;
use App\Http\Controllers\PublicApi\CategoryController;
use App\Http\Controllers\PublicApi\CustomerController;
use App\Http\Controllers\PublicApi\InventoryController;
use App\Http\Controllers\PublicApi\MeController;
use App\Http\Controllers\PublicApi\ProductController;
use App\Http\Controllers\PublicApi\SalesController;
use App\Http\Controllers\PublicApi\WebhookController as PublicWebhookController;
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
Route::match(['get', 'post'], '/shipping/torod-platform', [ShippingWebhookController::class, 'platform'])
    ->middleware('throttle:240,1')->name('shipping.torod-platform-webhook');

// تحديث حالة الشحنة من طرود (TAS-2845): رابط لكل شركة شحن، والمفتاح السري في ترويسة Authorization
Route::match(['get', 'post'], '/shipping/torod/{carrier}', [ShippingWebhookController::class, 'torod'])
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
        Route::post('/auth/switch', [AuthController::class, 'switchUser'])->middleware('throttle:20,1');
        Route::post('/auth/pin', [AuthController::class, 'setPin'])->middleware('throttle:20,1');
        Route::get('/auth/sessions', [AuthController::class, 'sessions']);
        Route::delete('/auth/sessions', [AuthController::class, 'endOtherSessions']);
        Route::delete('/auth/sessions/{session}', [AuthController::class, 'endSession']);
    });

    Route::middleware(['auth:sanctum', 'subscribed', 'throttle:120,1'])->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/device-info', [AuthController::class, 'deviceInfo'])->middleware('throttle:10,1');
        // إعدادات جهاز التطبيق على حساب الموظف، تعود بعد إعادة التثبيت (BUG-4671)
        Route::get('/device-settings', [DeviceSettingsController::class, 'show']);
        Route::put('/device-settings', [DeviceSettingsController::class, 'update'])->middleware('throttle:30,1');
        // بطاقة الموظف في المحفظة: إشعار الطلبات الجديدة (TAS-3938)
        Route::get('/wallet-pass', [\App\Http\Controllers\Api\StaffPassController::class, 'show'])->middleware('throttle:20,1');
        Route::put('/wallet-pass', [\App\Http\Controllers\Api\StaffPassController::class, 'update'])->middleware('throttle:20,1');
        // منبّه الطلب الجديد في التطبيق: ما ينتظر الموظف وتفضيله (TAS-3945)
        Route::get('/order-alarm', [\App\Http\Controllers\Api\OrderAlarmController::class, 'show']);
        Route::put('/order-alarm', [\App\Http\Controllers\Api\OrderAlarmController::class, 'update'])->middleware('throttle:20,1');

        Route::get('/registers', [CatalogController::class, 'registers']);
        Route::get('/categories', [CatalogController::class, 'categories']);
        Route::patch('/categories/{category}', [CatalogController::class, 'updateCategory']);
        Route::get('/category-icons', [CatalogController::class, 'categoryIcons']);
        Route::get('/products', [CatalogController::class, 'products']);
        Route::get('/products/{parent}/variants', [CatalogController::class, 'variants']);
        Route::get('/products/barcode/{code}', [CatalogController::class, 'barcode'])->where('code', '[A-Za-z0-9_-]{1,64}');
        Route::get('/customers', [CatalogController::class, 'customers']);
        Route::post('/customers', [CatalogController::class, 'storeCustomer'])->middleware('throttle:30,1');
        Route::get('/customers/{party:id}/addresses', [CatalogController::class, 'customerAddresses'])->whereNumber('party');
        Route::post('/customers/{party:id}/addresses', [CatalogController::class, 'storeCustomerAddress'])->whereNumber('party')->middleware('throttle:30,1');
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

        // تطبيق «لفين — التاجر» (TAS-3384)
        Route::controller(MerchantController::class)->prefix('merchant')->group(function () {
            Route::get('/home', 'home');
            Route::get('/dashboard', 'dashboard');
            Route::get('/sales', 'sales');
            Route::get('/stock', 'stock');
            Route::get('/menu', 'menu');
            Route::post('/web-session', 'webSession')->middleware('throttle:30,1');
        });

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
        Route::get('/pos/store-orders', [PosController::class, 'storeOrders']);
        // طلب المتجر شاشةً أصلية في التطبيق (TAS-3840): التفاصيل والإجراء التالي (القبول، والجاهزية، والبوليصة، والشحنة، والتحصيل، والإلغاء)
        Route::get('/pos/store-orders/{key}', [StoreOrderController::class, 'show'])->where('key', '[a-z0-9]{20}');
        Route::post('/pos/store-orders/{key}/{action}', [StoreOrderController::class, 'action'])->where('key', '[a-z0-9]{20}')
            ->whereIn('action', ['accept', 'ready', 'ship', 'track', 'cancel-shipment', 'cancel', 'collect'])->middleware('throttle:30,1');
        // رابط الدفع من الجهاز (TAS-3306): يُنشأ بالبيع نفسه (payments[].method=link وpay_link)، ثم حالته وإرساله وإلغاؤه
        Route::get('/pos/pay-links/{payRequest}', [PosController::class, 'payLink'])->whereNumber('payRequest');
        Route::post('/pos/pay-links/{payRequest}/send', [PosController::class, 'payLinkSend'])->whereNumber('payRequest')->middleware('throttle:20,1');
        Route::post('/pos/pay-links/{payRequest}/cancel', [PosController::class, 'payLinkCancel'])->whereNumber('payRequest');
        Route::post('/pos/pay-links/{payRequest}/expiry', [PosController::class, 'payLinkExpiry'])->whereNumber('payRequest')->middleware('throttle:20,1');
        // الدفع بالبطاقة على جوال الموظف (نير باي Terminal SDK، TAS-4030): فتح العملية، ونتيجتها، وعكسها إن لم تصدر الفاتورة، والاسترداد
        Route::post('/softpos/terminals/{terminal:id}', [SoftPosController::class, 'start'])->whereNumber('terminal')->middleware('throttle:60,1');
        Route::post('/softpos/{uuid}/result', [SoftPosController::class, 'result'])->whereUuid('uuid')->middleware('throttle:60,1');
        Route::post('/softpos/{uuid}/reverse', [SoftPosController::class, 'reverse'])->whereUuid('uuid')->middleware('throttle:30,1');
        Route::post('/softpos/{uuid}/refund', [SoftPosController::class, 'refund'])->whereUuid('uuid')->middleware('throttle:20,1');
        Route::get('/printers', [PosController::class, 'printers']);
        Route::get('/print/{kind}/{key}', [PosController::class, 'print'])->whereIn('kind', array_keys(DevicePrint::KINDS))->where('key', '[a-z0-9]{20}');
        Route::get('/registers/{register}/session', [PosController::class, 'session'])->whereNumber('register');
        Route::post('/registers/{register}/session', [PosController::class, 'open'])->whereNumber('register');
        Route::post('/sessions/{session}/close', [PosController::class, 'close'])->where('session', '[a-z0-9]{20}');
        // «الأجهزة والربط» (TAS-3715): فحص الصندوق ووارديته وأجهزة الشبكة والمطبخ وشاشات العميل، وربط شاشة العميل بكودها وإرسال السلة إليها
        Route::get('/pos/diagnostics', [PosController::class, 'diagnostics'])->middleware('throttle:60,1');
        Route::get('/pos/screens', [CustomerScreenController::class, 'index']);
        Route::post('/pos/screens/claim', [CustomerScreenController::class, 'claim'])->middleware('throttle:20,1');
        Route::delete('/pos/screens/{pairing}', [CustomerScreenController::class, 'destroy']);
        Route::post('/pos/screens-push', [CustomerScreenController::class, 'push'])->middleware('throttle:240,1');

        Route::get('/attendance', [AttendanceController::class, 'show']);
        Route::post('/attendance/{action}', [AttendanceController::class, 'punch'])->where('action', 'check-in|check-out');
    });
});

// الواجهة البرمجية العامة للتكامل (TAS-3371): مفتاح المنشأة بنطاقات وحدود، وأخطاء موحدة، وترقيم بالمؤشر، وIdempotency-Key لكل POST.
// التوثيق docs/PUBLIC_API.md
Route::prefix('public/v1')->middleware('public.api')->name('public-api.')->group(function () {
    Route::get('/me', MeController::class)->name('me');
    Route::middleware('public.scope:products:read')->group(function () {
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show');
        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::get('/categories/{category}', [CategoryController::class, 'show'])->name('categories.show');
    });
    Route::middleware(['public.scope:products:write', 'public.idempotent'])->group(function () {
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::patch('/products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::patch('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
    });
    // المرحلة 2: المخزون والعملاء والفواتير والطلبات الإلكترونية
    Route::controller(InventoryController::class)->group(function () {
        Route::middleware('public.scope:inventory:read')->group(function () {
            Route::get('/branches', 'branches')->name('branches.index');
            Route::get('/locations', 'locations')->name('locations.index');
            Route::get('/registers', 'registers')->name('registers.index');
            Route::get('/stock', 'index')->name('stock.index');
            Route::get('/stock/{product}', 'show')->name('stock.show');
        });
        Route::post('/stock/adjustments', 'adjust')->middleware(['public.scope:inventory:write', 'public.idempotent'])->name('stock.adjust');
    });
    Route::controller(CustomerController::class)->group(function () {
        Route::middleware('public.scope:customers:read')->group(function () {
            Route::get('/customers', 'index')->name('customers.index');
            Route::get('/customers/{customer}', 'show')->name('customers.show');
        });
        Route::middleware(['public.scope:customers:write', 'public.idempotent'])->group(function () {
            Route::post('/customers', 'store')->name('customers.store');
            Route::patch('/customers/{customer}', 'update')->name('customers.update');
            Route::post('/customers/{customer}/points', 'points')->name('customers.points');
        });
    });
    Route::controller(SalesController::class)->group(function () {
        Route::middleware('public.scope:sales:read')->group(function () {
            Route::get('/invoices', 'invoices')->name('invoices.index');
            Route::get('/invoices/{invoice}', 'invoice')->name('invoices.show');
            Route::get('/payment-methods', 'paymentMethods')->name('payment-methods');
        });
        Route::post('/invoices', 'storeInvoice')->middleware(['public.scope:sales:write', 'public.idempotent'])->name('invoices.store');
        Route::middleware('public.scope:orders:read')->group(function () {
            Route::get('/orders', 'orders')->name('orders.index');
            Route::get('/orders/{order}', 'order')->name('orders.show');
        });
        Route::middleware(['public.scope:orders:write', 'public.idempotent'])->group(function () {
            Route::post('/orders', 'storeOrder')->name('orders.store');
            Route::post('/orders/{order}/cancel', 'cancelOrder')->name('orders.cancel');
        });
    });
    // المرحلة 4: موارد الأنشطة — الحجوزات، وأوامر العمل، والشحنات، والمطعم
    Route::controller(ActivityController::class)->group(function () {
        Route::middleware('public.scope:bookings:read')->group(function () {
            Route::get('/booking-services', 'bookingServices')->name('booking-services.index');
            Route::get('/booking-services/{service}', 'bookingService')->name('booking-services.show');
            Route::get('/booking-services/{service}/availability', 'availability')->name('booking-services.availability');
            Route::get('/bookings', 'bookings')->name('bookings.index');
            Route::get('/bookings/{booking}', 'booking')->name('bookings.show');
        });
        Route::middleware(['public.scope:bookings:write', 'public.idempotent'])->group(function () {
            Route::post('/bookings', 'storeBooking')->name('bookings.store');
            Route::post('/bookings/{booking}/cancel', 'cancelBooking')->name('bookings.cancel');
            Route::post('/bookings/{booking}/reschedule', 'rescheduleBooking')->name('bookings.reschedule');
            Route::post('/bookings/{booking}/status', 'bookingStatus')->name('bookings.status');
        });
        Route::middleware('public.scope:work_orders:read')->group(function () {
            Route::get('/work-orders', 'workOrderIndex')->name('work-orders.index');
            Route::get('/work-orders/{workOrder}', 'workOrder')->name('work-orders.show');
        });
        Route::middleware(['public.scope:work_orders:write', 'public.idempotent'])->group(function () {
            Route::post('/work-orders', 'storeWorkOrder')->name('work-orders.store');
            Route::patch('/work-orders/{workOrder}', 'updateWorkOrder')->name('work-orders.update');
            Route::post('/work-orders/{workOrder}/status', 'workOrderStatus')->name('work-orders.status');
        });
        Route::middleware('public.scope:shipments:read')->group(function () {
            Route::get('/shipment-types', 'shipmentTypes')->name('shipment-types.index');
            Route::get('/service-points', 'servicePoints')->name('service-points.index');
            Route::get('/shipping-rates', 'shippingRates')->name('shipping-rates');
            Route::get('/shipments', 'shipments')->name('shipments.index');
            Route::get('/shipments/{shipment}', 'shipment')->name('shipments.show');
        });
        Route::middleware(['public.scope:shipments:write', 'public.idempotent'])->group(function () {
            Route::post('/shipments', 'storeShipment')->name('shipments.store');
            Route::post('/shipments/{shipment}/status', 'shipmentStatus')->name('shipments.status');
        });
        Route::middleware('public.scope:restaurant:read')->group(function () {
            Route::get('/dining-tables', 'tables')->name('dining-tables.index');
            Route::get('/restaurant-orders', 'restaurantOrders')->name('restaurant-orders.index');
            Route::get('/restaurant-orders/{order}', 'restaurantOrder')->name('restaurant-orders.show');
            Route::get('/kitchen-tickets', 'kitchenTickets')->name('kitchen-tickets.index');
        });
        Route::post('/kitchen-tickets/{ticket}/advance', 'advanceTicket')->middleware(['public.scope:restaurant:write', 'public.idempotent'])->name('kitchen-tickets.advance');
    });
    // المرحلة 3: نقاط استقبال Webhooks وسجل الأحداث
    Route::controller(PublicWebhookController::class)->group(function () {
        Route::middleware('public.scope:webhooks:read')->group(function () {
            Route::get('/webhooks', 'index')->name('webhooks.index');
            Route::get('/webhooks/{webhook}', 'show')->name('webhooks.show');
            Route::get('/events', 'events')->name('events.index');
            Route::get('/events/{event}', 'event')->name('events.show');
        });
        Route::middleware(['public.scope:webhooks:write', 'public.idempotent'])->group(function () {
            Route::post('/webhooks', 'store')->name('webhooks.store');
            Route::patch('/webhooks/{webhook}', 'update')->name('webhooks.update');
            Route::delete('/webhooks/{webhook}', 'destroy')->name('webhooks.destroy');
        });
    });
});
