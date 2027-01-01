<?php

use App\Http\Controllers\AbsherController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountingController;
use App\Http\Controllers\AccountTransferController;
use App\Http\Controllers\ActivityAccessController;
use App\Http\Controllers\AddonController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\AiAssistantController;
use App\Http\Controllers\ApiAppController;
use App\Http\Controllers\ApiKeyController;
use App\Http\Controllers\AppDownloadController;
use App\Http\Controllers\AppearanceController;
use App\Http\Controllers\AppManifestController;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\Auth\DemoLoginController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\PreviewLoginController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Auth\TwoFactorSettingsController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\BranchCostController;
use App\Http\Controllers\BranchesPageController;
use App\Http\Controllers\BranchesPageSettingsController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CashbackController;
use App\Http\Controllers\CashMovementController;
use App\Http\Controllers\ChequeController;
use App\Http\Controllers\CourierMerchantController;
use App\Http\Controllers\CourierOpsController;
use App\Http\Controllers\CourierRemittanceController;
use App\Http\Controllers\CourierSetupController;
use App\Http\Controllers\CourierShipmentController;
use App\Http\Controllers\CustomerAccountController;
use App\Http\Controllers\CustomerGroupController;
use App\Http\Controllers\CustomerJoinController;
use App\Http\Controllers\CustomerScreenController;
use App\Http\Controllers\CustomerScreenDesignController;
use App\Http\Controllers\CustomFieldController;
use App\Http\Controllers\CustomReportController;
use App\Http\Controllers\DataImportController;
use App\Http\Controllers\DeliveryAppController;
use App\Http\Controllers\DeliveryOrderController;
use App\Http\Controllers\DeliveryReceiptController;
use App\Http\Controllers\DesktopController;
use App\Http\Controllers\DeveloperPortalController;
use App\Http\Controllers\DevicePrintController;
use App\Http\Controllers\DeviceSetupController;
use App\Http\Controllers\DigitalDeliveryController;
use App\Http\Controllers\DigitalGoodsController;
use App\Http\Controllers\DiningLayoutController;
use App\Http\Controllers\DiscountCardController;
use App\Http\Controllers\DiscountNetworkController;
use App\Http\Controllers\DiscountPublicController;
use App\Http\Controllers\DisplayScreenController;
use App\Http\Controllers\DomainController;
use App\Http\Controllers\DomainOwnershipController;
use App\Http\Controllers\EndOfServiceController;
use App\Http\Controllers\GiftCardController;
use App\Http\Controllers\GiftingController;
use App\Http\Controllers\GymController;
use App\Http\Controllers\GymPlanController;
use App\Http\Controllers\CommunityController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\HelpCenterController;
use App\Http\Controllers\HelpPanelController;
use App\Http\Controllers\OrderAlarmController;
use App\Http\Controllers\HrController;
use App\Http\Controllers\IconSearchController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\InfluencerController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoicePayController;
use App\Http\Controllers\InvoiceRequestController;
use App\Http\Controllers\KitchenController;
use App\Http\Controllers\KitchenStationController;
use App\Http\Controllers\LabController;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\LabelTemplateController;
use App\Http\Controllers\LabResultController;
use App\Http\Controllers\LegalRequestController;
use App\Http\Controllers\LfeenMapsController;
use App\Http\Controllers\LfeenPayController;
use App\Http\Controllers\LfeenPaymentController;
use App\Http\Controllers\LfeenPointsStatementController;
use App\Http\Controllers\LoyaltyCardController;
use App\Http\Controllers\LoyaltyController;
use App\Http\Controllers\MailAccountController;
use App\Http\Controllers\MailController;
use App\Http\Controllers\ManageController;
use App\Http\Controllers\MapLinkController;
use App\Http\Controllers\MarketerPortalController;
use App\Http\Controllers\McpController;
use App\Http\Controllers\McpOAuthController;
use App\Http\Controllers\McpUploadController;
use App\Http\Controllers\MedicalController;
use App\Http\Controllers\MedicalSetupController;
use App\Http\Controllers\MenuAccountController;
use App\Http\Controllers\MenuOrderController;
use App\Http\Controllers\MenuSettingsController;
use App\Http\Controllers\MerchantWebController;
use App\Http\Controllers\MessageCreditController;
use App\Http\Controllers\ModifierGroupController;
use App\Http\Controllers\NafathController;
use App\Http\Controllers\OAuthAppController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\OnlineOrderController;
use App\Http\Controllers\OrderLabelController;
use App\Http\Controllers\OnlinePaymentsController;
use App\Http\Controllers\ShippingController;
use App\Http\Controllers\OrderFileController;
use App\Http\Controllers\OrgDocumentController;
use App\Http\Controllers\PartyAddressController;
use App\Http\Controllers\PartyController;
use App\Http\Controllers\PartyPaymentMethodController;
use App\Http\Controllers\PartyVoucherController;
use App\Http\Controllers\PaymentAttachmentController;
use App\Http\Controllers\PaymentMethodController;
use App\Http\Controllers\PayoutAccountController;
use App\Http\Controllers\PlatformController;
use App\Http\Controllers\PlatformServiceController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\PosLockController;
use App\Http\Controllers\PosOrderController;
use App\Http\Controllers\PosReturnController;
use App\Http\Controllers\PrepaymentController;
use App\Http\Controllers\PriceCheckerController;
use App\Http\Controllers\PriceListController;
use App\Http\Controllers\PrinterController;
use App\Http\Controllers\PrintJobController;
use App\Http\Controllers\PrintTemplateController;
use App\Http\Controllers\PrivacyController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductPricingController;
use App\Http\Controllers\ProductToolsController;
use App\Http\Controllers\RawMaterialController;
use App\Http\Controllers\ProductLibraryController;
use App\Http\Controllers\ProductOrderFormController;
use App\Http\Controllers\ProductReviewController;
use App\Http\Controllers\ProductVariantController;
use App\Http\Controllers\ProductWaitlistController;
use App\Http\Controllers\PromotionController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\PurchaseRequestController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\RecallController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\RegisterSessionController;
use App\Http\Controllers\RentalController;
use App\Http\Controllers\RentalMenuController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RestaurantController;
use App\Http\Controllers\SalesPolicyController;
use App\Http\Controllers\SalesTargetController;
use App\Http\Controllers\SeasonalityController;
use App\Http\Controllers\SerialNumberController;
use App\Http\Controllers\ServiceAppointmentController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SignupController;
use App\Http\Controllers\SlowStockController;
use App\Http\Controllers\SmartReorderController;
use App\Http\Controllers\StockTurnoverController;
use App\Http\Controllers\FillDocumentController;
use App\Http\Controllers\StockBatchController;
use App\Http\Controllers\StockCountController;
use App\Http\Controllers\StockOrderController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\StoreAccountController;
use App\Http\Controllers\StoreAddonController;
use App\Http\Controllers\StoreBannerController;
use App\Http\Controllers\StoreCompareController;
use App\Http\Controllers\StoreMarketingController;
use App\Http\Controllers\StoreMarketingPublicController;
use App\Http\Controllers\StorefrontController;
use App\Http\Controllers\StoreIntegrationController;
use App\Http\Controllers\StoreMarkController;
use App\Http\Controllers\StoreMessageController;
use App\Http\Controllers\StoreOverviewController;
use App\Http\Controllers\StorePaymentController;
use App\Http\Controllers\StoreThemeController;
use App\Http\Controllers\StorePromoController;
use App\Http\Controllers\StoreReviewController;
use App\Http\Controllers\StoreWalletController;
use App\Http\Controllers\StructureController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\SupportBoxController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\TableMenuController;
use App\Http\Controllers\TailoringController;
use App\Http\Controllers\TaxController;
use App\Http\Controllers\TerminalBridgeController;
use App\Http\Controllers\TerminalChargeController;
use App\Http\Controllers\TouristController;
use App\Http\Controllers\TransferRequestController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserPreferenceController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\Wallet\WalletController;
use App\Http\Controllers\WarrantyController;
use App\Http\Controllers\WebhookController;
use App\Http\Controllers\WorkOrderController;
use App\Http\Controllers\HomeServiceController;
use App\Http\Controllers\ZatcaController;
use App\Http\Middleware\StoreGate;
use App\Http\Middleware\StoreLocale;
use App\Http\Middleware\TrackInfluencerRef;
use App\Http\Middleware\TrackStoreVisit;
use App\Models\Conversation;
use App\Models\OnlineStore;
use App\Models\PurchaseRequest;
use App\Models\TransferRequest;
use App\Payments\Bnpl;
use App\Payments\BnplSimulator;
use App\Support\DevicePrint;
use App\Support\DomainOwnership;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// رابط الدخول المباشر لحسابات المعاينة فقط (TAS-3174): موقّع بمفتاح التطبيق، ولا يقبل أي حساب آخر
Route::get('/preview/{link}/{sig}', PreviewLoginController::class)->where(['link' => '[0-9]+', 'sig' => '[a-f0-9]{40}'])->middleware('throttle:20,1')->name('preview.enter');
Route::get('/demo/{key}/{sig}', DemoLoginController::class)->where(['key' => '[a-z0-9_-]{2,30}', 'sig' => '[a-f0-9]{32}'])->middleware('throttle:20,1')->name('demo.enter');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1');
    // رمز التحقق بعد كلمة المرور (TAS-3101)
    Route::controller(TwoFactorChallengeController::class)->prefix('login/verify')->name('login.verify')->group(function () {
        Route::get('/', 'show')->defaults('guard', 'web')->name('');
        Route::post('/', 'verify')->defaults('guard', 'web')->middleware('throttle:10,1,login-2fa')->name('.submit');
        Route::post('/resend', 'resend')->defaults('guard', 'web')->middleware('throttle:6,1,login-2fa-send')->name('.resend');
    });
    // الدخول بمفتاح المرور (TAS-3783)
    Route::post('/login/passkey/options', [\App\Http\Controllers\Auth\PasskeyController::class, 'loginOptions'])->middleware('throttle:20,1,passkey-options')->name('login.passkey.options');
    Route::post('/login/passkey', [\App\Http\Controllers\Auth\PasskeyController::class, 'login'])->middleware('throttle:10,1,passkey-login')->name('login.passkey');
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'show'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:10,1')->name('password.update');
    Route::get('/invite/{token}', [PasswordResetController::class, 'showInvite'])->name('invite.show');
    Route::post('/invite', [PasswordResetController::class, 'acceptInvite'])->middleware('throttle:10,1')->name('invite.accept');
    // التسجيل على مراحل (TAS-2919): البيانات ← التحقق (الجوال والبريد في صفحة واحدة، #130) ← كلمة المرور ← طريقة الإعداد ← الإعداد
    Route::controller(SignupController::class)->prefix('signup')->name('signup')->group(function () {
        Route::get('/', 'details')->name('');
        Route::post('/', 'storeDetails')->middleware('throttle:5,1,signup')->name('.store');
        Route::get('/verification', 'verification')->name('.verification');
        Route::get('/phone', 'legacyStep')->name('.phone');
        Route::get('/email', 'legacyStep')->name('.email');
        Route::post('/phone', 'verifyPhone')->middleware('throttle:10,1,signup-code')->name('.phone.verify');
        Route::post('/phone/resend', 'resendCode')->middleware('throttle:5,1,signup-resend')->name('.phone.resend');
        Route::post('/email', 'verifyEmailCode')->middleware('throttle:10,1,signup-mail-code')->name('.email.verify');
        Route::post('/email/resend', 'resendEmail')->middleware('throttle:5,1,signup-mail')->name('.email.resend');
        Route::post('/contact', 'contact')->middleware('throttle:5,1,signup-contact')->name('.contact');
        Route::get('/verify/{token}', 'verify')->middleware('throttle:10,1,signup-link')->name('.verify');
        Route::get('/password', 'password')->name('.password');
        Route::post('/password', 'savePassword')->name('.password.save');
        Route::get('/method', 'method')->name('.method');
        Route::post('/method', 'saveMethod')->name('.method.save');
        Route::get('/setup', 'setup')->name('.setup');
        Route::post('/setup/suggest', 'suggest')->middleware('throttle:20,1,signup-ai')->name('.suggest');
        Route::post('/setup', 'complete')->middleware('throttle:5,1,signup-setup')->name('.complete');
    });
    Route::get('/en/signup', [SignupController::class, 'details'])->defaults('locale', 'en')->name('signup.en');
    // الدخول ونسيت كلمة المرور بالإنجليزية: يضبطان لغة الجلسة ثم يفتحان الصفحة نفسها
    Route::get('/en/login', fn (Request $request) => tap(redirect()->route('login'), fn () => $request->session()->put('locale', 'en')))->name('login.en');
    Route::get('/en/forgot-password', fn (Request $request) => tap(redirect()->route('password.request'), fn () => $request->session()->put('locale', 'en')))->name('password.request.en');
});

// الواجهة العامة للمنصة: «/» للزائر صفحة رئيسية بالمزايا والأسعار، وللمستخدم لوحة المعلومات
Route::get('/', [PlatformController::class, 'home'])->name('dashboard');
Route::get('/welcome', [PlatformController::class, 'welcome'])->name('welcome');
Route::get('/en', [PlatformController::class, 'welcome'])->defaults('locale', 'en')->name('welcome.en');
// /en/welcome يحوّل إلى /en، الصفحة الأساسية بالإنجليزية (TAS-3386)
Route::permanentRedirect('/en/welcome', '/en');
Route::get('/terms', [PlatformController::class, 'terms'])->name('terms');
// شارة «صُنع بحب في لفين» أسفل كل متجر (TAS-3191): صفحة تعرّف بلفين وتدعو الزائر للاشتراك، وتحفظ المتجر الذي جاء منه
Route::get('/made-with-lfeen', [PlatformController::class, 'made'])->middleware('throttle:60,1')->name('made');
Route::get('/en/made-with-lfeen', [PlatformController::class, 'made'])->defaults('locale', 'en')->middleware('throttle:60,1')->name('made.en');
// رابط إحالة التاجر (TAS-3951): يحفظ المتجر المحيل ثم يفتح التسجيل
Route::get('/ref/{code}', [\App\Http\Controllers\ReferralController::class, 'visit'])->where('code', '[A-Za-z0-9]{4,16}')->middleware('throttle:60,1')->name('referral.visit');
// ملف توثيق نطاق Apple Pay من HyperPay، يُقدَّم على كل نطاق (TAS-2815)
Route::get('/.well-known/apple-developer-merchantid-domain-association', [Admin\StorePaymentController::class, 'applePayFile'])->name('applepay.domain-file');
Route::get('/en/terms', [PlatformController::class, 'terms'])->defaults('locale', 'en')->name('terms.en');
// خطوات تركيب أجهزة نقطة البيع (TAS-3383): عامة، يفتحها رمز QR على جوال الكاشير
Route::get('/devices-guide', [DeviceSetupController::class, 'guide'])->name('devices.guide');
Route::get('/en/devices-guide', [DeviceSetupController::class, 'guide'])->defaults('locale', 'en')->name('devices.guide.en');
// مركز المساعدة العام (TAS-3748): /help و/en/help، والتقييم بطلب واحد للغتين
foreach (['' => 'help.', 'en/' => 'help.en.'] as $prefix => $as) {
    Route::prefix($prefix.'help')->name($as)->controller(HelpCenterController::class)->group(function () use ($prefix) {
        $en = fn ($r) => $prefix ? $r->defaults('locale', 'en') : $r;
        $en(Route::get('/', 'home')->name('home'));
        $en(Route::get('/search', 'search')->middleware('throttle:60,1')->name('search'));
        $en(Route::get('/{category}', 'category')->where('category', '[a-z0-9-]+')->name('category'));
        $en(Route::get('/{category}/{article}', 'article')->where(['category' => '[a-z0-9-]+', 'article' => '[a-z0-9-]+'])->name('article'));
    });
}
// بوابة الشكاوى العامة (TAS-3766): /complaints و/en/complaints، والتقديم والتحقق والمتابعة بلا دخول
foreach (['' => 'complaints.', 'en/' => 'complaints.en.'] as $prefix => $as) {
    Route::prefix($prefix.'complaints')->name($as)->controller(ComplaintController::class)->group(function () use ($prefix) {
        $en = fn ($r) => $prefix ? $r->defaults('locale', 'en') : $r;
        $en(Route::get('/', 'create')->name('create'));
        $en(Route::post('/', 'store')->middleware('throttle:5,10')->name('store'));
        $en(Route::get('/verify', 'verifyForm')->name('verify'));
        $en(Route::post('/verify', 'verify')->middleware('throttle:10,1')->name('verify.check'));
        $en(Route::post('/verify/resend', 'resend')->middleware('throttle:5,10')->name('verify.resend'));
        $en(Route::get('/track', 'trackForm')->name('track'));
        $en(Route::post('/track', 'track')->middleware('throttle:10,1')->name('track.find'));
        $en(Route::get('/t/{token}', 'show')->where('token', '[A-Za-z0-9]{48}')->name('show'));
        $en(Route::post('/t/{token}/reply', 'reply')->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:10,1')->name('reply'));
        $en(Route::post('/t/{token}/rate', 'rate')->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:5,1')->name('rate'));
        $en(Route::get('/t/{token}/files/{message}/{n}', 'file')->where(['token' => '[A-Za-z0-9]{48}', 'message' => '\d+', 'n' => '\d'])->name('file'));
    });
}
// مجتمع تجار لفين (TAS-3768): القراءة عامة باللغتين، والكتابة لمستخدم مسجل باسم ظاهر يختاره
foreach (['' => 'community.', 'en/' => 'community.en.'] as $prefix => $as) {
    Route::prefix($prefix.'community')->name($as)->controller(CommunityController::class)->group(function () use ($prefix) {
        $en = fn ($r) => $prefix ? $r->defaults('locale', 'en') : $r;
        $en(Route::get('/', 'home')->name('home'));
        $en(Route::get('/new', 'create')->middleware('auth')->name('new'));
        $en(Route::get('/c/{category}', 'category')->where('category', '[a-z0-9-]+')->name('category'));
        $en(Route::get('/t/{topic}/{slug?}', 'show')->whereNumber('topic')->where('slug', '[^/]+')->name('topic'));
    });
}
Route::get('/community/sitemap.xml', [CommunityController::class, 'sitemap'])->name('community.sitemap');
Route::get('/community/images/{topic}/{n}', [CommunityController::class, 'image'])->whereNumber('topic')->where('n', '[0-3]')->name('community.image');
Route::middleware('auth')->prefix('community')->name('community.')->controller(CommunityController::class)->group(function () {
    Route::post('/topics', 'store')->middleware('throttle:10,10')->name('store');
    Route::post('/t/{topic}/replies', 'reply')->whereNumber('topic')->middleware('throttle:10,1')->name('reply');
    Route::post('/t/{topic}/follow', 'follow')->whereNumber('topic')->middleware('throttle:30,1')->name('follow');
    Route::post('/t/{topic}/best', 'best')->whereNumber('topic')->middleware('throttle:30,1')->name('best');
    Route::post('/like/{type}/{id}', 'like')->whereIn('type', ['topic', 'reply'])->whereNumber('id')->middleware('throttle:60,1')->name('like');
    Route::post('/report', 'report')->middleware('throttle:10,10')->name('report');
    Route::post('/profile', 'profile')->middleware('throttle:10,1')->name('profile');
});
Route::post('/help-feedback/{article}', [HelpCenterController::class, 'feedback'])->where('article', '[a-z0-9-]+')->middleware('throttle:20,1')->name('help.feedback');
// سياسة الخصوصية والكوكيز وطلب حذف البيانات
Route::get('/privacy', [PrivacyController::class, 'privacy'])->name('privacy');
Route::get('/en/privacy', [PrivacyController::class, 'privacy'])->defaults('locale', 'en')->name('privacy.en');
Route::get('/cookies', [PrivacyController::class, 'cookies'])->name('cookies');
Route::get('/en/cookies', [PrivacyController::class, 'cookies'])->defaults('locale', 'en')->name('cookies.en');
Route::get('/data-request', [PrivacyController::class, 'requestForm'])->name('data-request');
Route::get('/en/data-request', [PrivacyController::class, 'requestForm'])->defaults('locale', 'en')->name('data-request.en');
Route::post('/data-request', [PrivacyController::class, 'requestStore'])->middleware('throttle:5,1')->name('data-request.store');

// مسوقو المنصة بالعمولة (TAS-2975): الرابط ‎/r/{code}، والبوابة بدخول الجوال
Route::get('/r/{code}', [MarketerPortalController::class, 'track'])->where('code', '[A-Za-z0-9]{3,20}')->middleware('throttle:30,1')->name('marketer.ref');
Route::prefix('partner')->name('marketer.')->controller(MarketerPortalController::class)->group(function () {
    Route::get('/login', 'login')->name('login');
    Route::post('/login/code', 'sendCode')->middleware('throttle:5,1,marketer-code')->name('code');
    Route::post('/login/verify', 'verify')->middleware('throttle:10,1,marketer-verify')->name('verify');
    Route::post('/logout', 'logout')->name('logout');
    Route::get('/', 'home')->name('home');
    Route::post('/payout', 'payout')->middleware('throttle:5,1')->name('payout');
    Route::get('/join', 'join')->name('join');
    Route::post('/join', 'joinCode')->middleware('throttle:5,1,marketer-join')->name('join.code');
    Route::post('/join/verify', 'joinVerify')->middleware('throttle:10,1,marketer-join-verify')->name('join.verify');
    Route::get('/terms', 'terms')->name('terms');
    Route::get('/statement', 'statement')->name('statement');
    Route::post('/bank', 'bank')->middleware('throttle:10,1')->name('bank');
    Route::post('/previews', 'preview')->middleware('throttle:6,10')->name('previews.store');
    Route::post('/previews/{link}/stop', 'previewStop')->whereNumber('link')->name('previews.stop');
});

// لوحة مشرفي المنصة (حارس platform)
Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest:platform')->group(function () {
        Route::get('/login', [Admin\AuthController::class, 'show'])->name('login');
        Route::post('/login', [Admin\AuthController::class, 'login'])->middleware('throttle:10,1');
        Route::controller(TwoFactorChallengeController::class)->prefix('login/verify')->name('login.verify')->group(function () {
            Route::get('/', 'show')->defaults('guard', 'platform')->name('');
            Route::post('/', 'verify')->defaults('guard', 'platform')->middleware('throttle:10,1,admin-2fa')->name('.submit');
            Route::post('/resend', 'resend')->defaults('guard', 'platform')->middleware('throttle:6,1,admin-2fa-send')->name('.resend');
        });
        // دعوة مشرف جديد ليعيّن كلمة مروره (TAS-3177)
        Route::get('/invite/{admin}/{token}', [Admin\InviteController::class, 'show'])->whereNumber('admin')->name('invite.show');
        Route::post('/invite/{admin}/{token}', [Admin\InviteController::class, 'accept'])->whereNumber('admin')->middleware('throttle:10,1')->name('invite.accept');
    });
    Route::middleware(['auth:platform', 'admin.access'])->group(function () {
        Route::post('/logout', [Admin\AuthController::class, 'logout'])->name('logout');
        // أمان حساب المشرف (TAS-3101): الجوال والتحقق بخطوتين وسجل الدخول
        Route::controller(TwoFactorSettingsController::class)->prefix('security')->name('security')->group(function () {
            Route::get('/', 'admin')->name('');
            Route::post('/phone', 'adminPhone')->middleware('throttle:10,1,admin-pass')->name('.phone');
            Route::post('/two-factor', 'method')->defaults('guard', 'platform')->middleware('throttle:10,1,admin-pass')->name('.two-factor');
            Route::post('/totp', 'totpStart')->defaults('guard', 'platform')->name('.totp');
            Route::post('/totp/confirm', 'totpConfirm')->defaults('guard', 'platform')->middleware('throttle:10,1,admin-totp')->name('.totp.confirm');
            Route::post('/totp/cancel', 'totpCancel')->defaults('guard', 'platform')->name('.totp.cancel');
            Route::post('/recovery', 'recovery')->defaults('guard', 'platform')->middleware('throttle:10,1,admin-pass')->name('.recovery');
            Route::post('/devices/forget', 'forgetDevices')->defaults('guard', 'platform')->name('.devices');
        });
        Route::get('/', Admin\DashboardController::class)->name('dashboard');
        // نطاق المتاجر: الإنتاج أو التجربة أو الكل (TAS-3877)
        Route::post('/store-scope', Admin\StoreScopeController::class)->name('store-scope');
        // الصفحة الرئيسية لمساحة الإعدادات (TAS-3421)
        Route::get('/settings', Admin\SettingsController::class)->name('settings');
        Route::get('/stores', [Admin\StoreController::class, 'index'])->name('stores.index');
        Route::post('/stores', [Admin\StoreController::class, 'store'])->name('stores.store');
        Route::get('/stores/{store}', [Admin\StoreController::class, 'show'])->name('stores.show');
        Route::put('/stores/{store}/subscription', [Admin\StoreController::class, 'subscription'])->name('stores.subscription');
        Route::post('/stores/{store}/refund', [Admin\StoreController::class, 'refund'])->name('stores.refund');
        Route::post('/stores/{store}/payments', [Admin\StoreController::class, 'payment'])->name('stores.payment');
        Route::post('/stores/{store}/suspend', [Admin\StoreController::class, 'suspend'])->name('stores.suspend');
        Route::delete('/stores/{store}/desktop/{device}', [Admin\StoreController::class, 'revokeDesktop'])->name('stores.desktop.revoke');
        Route::delete('/stores/{store}/desktop', [Admin\StoreController::class, 'revokeAllDesktop'])->name('stores.desktop.revoke-all');
        Route::post('/stores/{store}/resume', [Admin\StoreController::class, 'resume'])->name('stores.resume');
        Route::post('/stores/{store}/legal', [Admin\StoreController::class, 'legal'])->name('stores.legal');
        Route::post('/stores/{store}/branch-brands', [Admin\StoreController::class, 'branchBrands'])->name('stores.branch-brands');
        Route::put('/stores/{store}/activity-access', [Admin\StoreController::class, 'activityAccess'])->name('stores.activity-access');
        Route::put('/stores/{store}/pos-controls', [Admin\StoreController::class, 'posControls'])->name('stores.pos-controls');
        Route::put('/stores/{store}/payment-env', [Admin\StoreController::class, 'paymentEnv'])->name('stores.payment-env');
        Route::post('/stores/{store}/demo/real', [Admin\StoreController::class, 'demoToReal'])->name('stores.demo-real');
        Route::delete('/stores/{store}', [Admin\StoreController::class, 'destroy'])->name('stores.destroy');
        Route::post('/stores/{store}/message-credits', [Admin\MessagingController::class, 'credit'])->name('stores.message-credits');
        // بيانات دخول المالك (TAS-3051): تعديل بسبب، ورابط تعيين كلمة المرور، وإعادة التوثيق
        Route::put('/stores/{store}/owner', [Admin\StoreController::class, 'owner'])->name('stores.owner');
        Route::post('/stores/{store}/owner/password-link', [Admin\StoreController::class, 'ownerPasswordLink'])->middleware('throttle:6,1')->name('stores.owner.password-link');
        Route::post('/stores/{store}/owner/verification', [Admin\StoreController::class, 'ownerVerification'])->middleware('throttle:6,1')->name('stores.owner.verification');
        Route::post('/sector-requests/{sectorRequest}', [Admin\StoreController::class, 'sectorRequest'])->name('sector-requests.decide');
        // تذاكر دعم التجار (TAS-2916)
        Route::controller(Admin\SupportController::class)->prefix('support')->name('support.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{conversation}', 'show')->wherePublicId('conversation')->name('show');
            Route::post('/{conversation}/reply', 'reply')->wherePublicId('conversation')->middleware('throttle:60,1')->name('reply');
            Route::put('/{conversation}', 'update')->wherePublicId('conversation')->name('update');
            Route::get('/{conversation}/files/{message}/{n}', 'file')->wherePublicId('conversation')->whereNumber(['message', 'n'])->name('file');
            Route::get('/{conversation}/poll', 'poll')->wherePublicId('conversation')->name('poll');
        });
        Route::get('/stores/{store}/legal/document', [Admin\StoreController::class, 'legalDocument'])->name('stores.legal.document');
        Route::get('/stores/{store}/legal/id-image', [Admin\StoreController::class, 'legalIdImage'])->name('stores.legal.id-image');
        Route::controller(Admin\LfeenMerchantController::class)->prefix('/stores/{store}/lfeen')->name('stores.lfeen.')->middleware('throttle:30,1')->group(function () {
            Route::post('/domains', 'addDomain')->name('domains.store');
            Route::delete('/domains/{domain}', 'deleteDomain')->name('domains.destroy');
            Route::post('/mock-review', 'mockReview')->name('mock-review');
        });
        Route::post('/store-payments/lfeen-payments/domains', [Admin\LfeenMerchantController::class, 'addPlatformDomain'])->middleware('throttle:20,1')->name('store-payments.lfeen-payments.domains.store');
        Route::delete('/store-payments/lfeen-payments/domains/{domain}', [Admin\LfeenMerchantController::class, 'deletePlatformDomain'])->name('store-payments.lfeen-payments.domains.destroy');
        // روابط المعاينة (TAS-3176)
        Route::get('/preview-links', [Admin\PreviewLinkController::class, 'index'])->name('preview-links.index');
        Route::post('/preview-links', [Admin\PreviewLinkController::class, 'store'])->middleware('throttle:10,1')->name('preview-links.store');
        Route::put('/preview-links/{link}', [Admin\PreviewLinkController::class, 'update'])->whereNumber('link')->name('preview-links.update');
        Route::get('/plans', [Admin\PlanController::class, 'index'])->name('plans.index');
        Route::post('/plans', [Admin\PlanController::class, 'store'])->name('plans.store');
        Route::put('/plans/{plan}', [Admin\PlanController::class, 'update'])->name('plans.update');
        // الخدمات الأساسية وأسعارها وخصوماتها (TAS-3498)
        Route::get('/plans/services', [Admin\CoreServiceController::class, 'index'])->name('plans.services');
        Route::put('/plans/services/settings', [Admin\CoreServiceController::class, 'settings'])->name('plans.services.settings');
        Route::put('/plans/services/{service}', [Admin\CoreServiceController::class, 'update'])->whereNumber('service')->name('plans.services.update');
        Route::get('/addons', [Admin\AddonPriceController::class, 'index'])->name('addons.index');
        Route::put('/addons', [Admin\AddonPriceController::class, 'update'])->name('addons.update');
        Route::put('/addons/{key}/fit', [Admin\AddonPriceController::class, 'fit'])->where('key', '[a-z_]+')->name('addons.fit');
        Route::put('/addons/{key}/policy', [Admin\AddonPriceController::class, 'policy'])->where('key', '[a-z_]+')->name('addons.policy');
        // خدمات المنصة (TAS-3147): طابور الطلبات المدفوعة، والخدمات وباقاتها
        Route::get('/services', [Admin\ServiceOrderController::class, 'index'])->name('services.index');
        Route::put('/services/catalog', [Admin\ServiceOrderController::class, 'services'])->name('services.catalog');
        Route::put('/services/orders/{order}', [Admin\ServiceOrderController::class, 'update'])->wherePublicId('order')->name('services.update');
        Route::get('/payments', [Admin\OnlinePaymentController::class, 'index'])->name('payments.index');
        Route::get('/payments/{payment}/invoice', [Admin\OnlinePaymentController::class, 'invoice'])->name('payments.invoice');
        Route::match(['post', 'put'], '/payments/{payment}/refund', [Admin\OnlinePaymentController::class, 'refund'])->middleware('throttle:10,1')->name('payments.refund');
        // مدفوعات المتاجر الإلكترونية وتسوياتها (TAS-2771)
        Route::get('/lfeen-points', [Admin\LfeenPointsController::class, 'index'])->name('lfeen-points.index');
        Route::put('/lfeen-points', [Admin\LfeenPointsController::class, 'update'])->name('lfeen-points.update');
        Route::post('/lfeen-points/settle', [Admin\LfeenPointsController::class, 'settle'])->middleware('throttle:10,1')->name('lfeen-points.settle');
        Route::post('/lfeen-points/settlements/{settlement}/pay', [Admin\LfeenPointsController::class, 'pay'])->whereNumber('settlement')->name('lfeen-points.pay');
        Route::get('/store-payments', [Admin\StorePaymentController::class, 'index'])->name('store-payments.index');
        Route::put('/store-payments', [Admin\StorePaymentController::class, 'update'])->name('store-payments.update');
        Route::put('/store-payments/hyperpay', [Admin\StorePaymentController::class, 'hyperpay'])->name('store-payments.hyperpay');
        Route::post('/store-payments/bnpl/{provider}/check', [Admin\StorePaymentController::class, 'bnplCheck'])->whereIn('provider', Bnpl::keys())->middleware('throttle:6,1')->name('store-payments.bnpl.check');
        Route::put('/store-payments/billing-online', [Admin\StorePaymentController::class, 'billingOnline'])->name('store-payments.billing-online');
        Route::put('/store-payments/billing-bnpl', [Admin\StorePaymentController::class, 'billingBnpl'])->name('store-payments.billing-bnpl');
        Route::post('/store-payments/hyperpay/check', [Admin\StorePaymentController::class, 'hyperpayCheck'])->middleware('throttle:6,1')->name('store-payments.hyperpay.check');
        Route::put('/store-payments/lfeen-payments', [Admin\StorePaymentController::class, 'lfeenPayments'])->name('store-payments.lfeen-payments');
        Route::post('/store-payments/lfeen-payments/webhook', [Admin\StorePaymentController::class, 'lfeenWebhook'])->middleware('throttle:10,1')->name('store-payments.lfeen-payments.webhook');
        Route::post('/store-payments/lfeen-payments/check', [Admin\StorePaymentController::class, 'lfeenPaymentsCheck'])->middleware('throttle:10,1')->name('store-payments.lfeen-payments.check');
        Route::put('/store-payments/apple-pay', [Admin\StorePaymentController::class, 'applePay'])->name('store-payments.apple-pay');
        Route::post('/store-payments/stores/{store}/review', [Admin\StorePaymentController::class, 'review'])->wherePublicId('store')->name('store-payments.review');
        Route::post('/store-payments/accounts/{store}/decide', [Admin\StorePaymentController::class, 'decideAccount'])->wherePublicId('store')->name('store-payments.account');
        Route::post('/store-payments/iban-reviews/{ibanReview}/decide', [Admin\StorePaymentController::class, 'decideIbanReview'])->wherePublicId('ibanReview')->name('store-payments.iban-review');
        Route::post('/store-payments/accounts/{store}/verify', [Admin\StorePaymentController::class, 'reverifyAccount'])->wherePublicId('store')->middleware('throttle:10,1')->name('store-payments.account.verify');
        // التحقق من الآيبان صار صفحة في «التكاملات» (TAS-3050)، والرابط القديم يحوّل إليها
        Route::permanentRedirect('/store-payments/iban-verification', '/admin/iban-verification');
        Route::get('/store-payments/accounts/{store}/certificate', [Admin\StorePaymentController::class, 'accountCertificate'])->wherePublicId('store')->name('store-payments.account.certificate');
        Route::post('/store-payments/prepare', [Admin\StorePaymentController::class, 'prepare'])->name('store-payments.prepare');
        Route::post('/store-payments/settlements', [Admin\StorePaymentController::class, 'importSettlement'])->middleware('throttle:20,1')->name('store-payments.settlements.import');
        Route::get('/store-payments/payouts/{payout}', [Admin\StorePaymentController::class, 'show'])->wherePublicId('payout')->name('store-payments.show');
        Route::post('/store-payments/payouts/{payout}/pay', [Admin\StorePaymentController::class, 'pay'])->wherePublicId('payout')->name('store-payments.pay');
        // مستند حركة في الكشف للقراءة (TAS-3426): فاتورة رابط نقطة البيع أو طلب المتجر، أو إشعار الدائن للاسترداد
        Route::get('/store-payments/payouts/{payout}/invoices/{invoice}', [Admin\StorePaymentController::class, 'invoice'])->wherePublicId('payout')->wherePublicId('invoice')->name('store-payments.invoice');
        Route::post('/store-payments/payouts/{payout}/cancel', [Admin\StorePaymentController::class, 'cancel'])->wherePublicId('payout')->name('store-payments.cancel');
        Route::get('/messaging', [Admin\MessagingController::class, 'edit'])->name('messaging.edit');
        Route::put('/messaging', [Admin\MessagingController::class, 'update'])->name('messaging.update');
        Route::get('/sms', [Admin\SmsSettingsController::class, 'edit'])->name('sms.edit');
        Route::put('/sms', [Admin\SmsSettingsController::class, 'update'])->name('sms.update');
        Route::post('/sms/test', [Admin\SmsSettingsController::class, 'test'])->middleware('throttle:5,1')->name('sms.test');
        Route::put('/sms/countries', [Admin\SmsSettingsController::class, 'countries'])->name('sms.countries');
        Route::put('/sms/own', [Admin\SmsSettingsController::class, 'own'])->name('sms.own');
        // عناوين بريد الإرسال ودخول خادم البريد (TAS-3942)
        Route::get('/mail', [Admin\MailSettingsController::class, 'edit'])->name('mail.edit');
        Route::put('/mail', [Admin\MailSettingsController::class, 'update'])->name('mail.update');
        Route::post('/mail/test', [Admin\MailSettingsController::class, 'test'])->middleware('throttle:10,1')->name('mail.test');
        // سجل الشحنات في لوحة التحكم (طلب حسن 21/12)
        Route::get('/shipments', [Admin\ShipmentsController::class, 'index'])->name('shipments.index');
        // رصيد الخدمات للمنشآت (TAS-3762): الأرصدة والحركات، والتعديل بسبب، والشحن بتحويل بنكي، والاسترداد
        Route::get('/service-wallets', [Admin\ServiceWalletController::class, 'index'])->name('service-wallets.index');
        // إحالات التجار (TAS-3951): السجل وصرف المكافآت النقدية
        Route::get('/referrals', [Admin\ReferralController::class, 'index'])->name('referrals.index');
        Route::post('/referrals/{referral}/pay', [Admin\ReferralController::class, 'pay'])->name('referrals.pay');
        Route::get('/service-wallets/{store}', [Admin\ServiceWalletController::class, 'show'])->name('service-wallets.show');
        Route::post('/service-wallets/{store}/adjust', [Admin\ServiceWalletController::class, 'adjust'])->name('service-wallets.adjust');
        Route::post('/service-wallets/{store}/entries/{entry}/refund', [Admin\ServiceWalletController::class, 'refund'])->name('service-wallets.refund');
        // الشكاوى من البوابة العامة (TAS-3766)
        Route::controller(Admin\ComplaintController::class)->prefix('complaints')->name('complaints.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{complaint}', 'show')->name('show');
            Route::post('/{complaint}/reply', 'reply')->name('reply');
            Route::put('/{complaint}', 'update')->name('update');
            Route::get('/{complaint}/files/{message}/{n}', 'file')->whereNumber(['message', 'n'])->name('file');
        });
        // مركز المساعدة (TAS-3748): الأقسام والمقالات والإحصاءات
        Route::controller(Admin\HelpCenterController::class)->prefix('help')->name('help.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/categories', 'storeCategory')->name('categories.store');
            Route::put('/categories/{category:id}', 'updateCategory')->name('categories.update');
            Route::delete('/categories/{category:id}', 'destroyCategory')->name('categories.destroy');
            Route::get('/articles/create', 'create')->name('articles.create');
            Route::post('/articles', 'store')->name('articles.store');
            Route::get('/articles/{article:id}', 'edit')->name('articles.edit');
            Route::put('/articles/{article:id}', 'update')->name('articles.update');
            Route::delete('/articles/{article:id}', 'destroy')->name('articles.destroy');
            Route::post('/articles/{article:id}/toggle', 'toggle')->name('articles.toggle');
            Route::delete('/searches/{search}', 'dismissSearch')->name('searches.destroy');
        });
        // أخبار المنصة في صندوق دعم التجار (TAS-3767)
        // مجتمع التجار (TAS-3768): الأقسام والإشراف على المواضيع والبلاغات والأعضاء
        Route::controller(Admin\CommunityController::class)->prefix('community')->name('community.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/categories', 'storeCategory')->name('categories.store');
            Route::put('/categories/{category:id}', 'updateCategory')->name('categories.update');
            Route::delete('/categories/{category:id}', 'destroyCategory')->name('categories.destroy');
            Route::get('/topics/{topic}', 'show')->whereNumber('topic')->name('topics.show');
            Route::post('/topics/{topic}/pin', 'pin')->whereNumber('topic')->name('topics.pin');
            Route::post('/topics/{topic}/close', 'close')->whereNumber('topic')->name('topics.close');
            Route::put('/topics/{topic}/move', 'move')->whereNumber('topic')->name('topics.move');
            Route::delete('/topics/{topic}', 'destroy')->whereNumber('topic')->name('topics.destroy');
            Route::post('/topics/{topic}/replies', 'reply')->whereNumber('topic')->name('topics.reply');
            Route::post('/topics/{topic}/best', 'best')->whereNumber('topic')->name('topics.best');
            Route::post('/topics/{topic}/article', 'toArticle')->whereNumber('topic')->name('topics.article');
            Route::delete('/replies/{reply}', 'destroyReply')->whereNumber('reply')->name('replies.destroy');
            Route::post('/reports/{report}/dismiss', 'dismissReport')->whereNumber('report')->name('reports.dismiss');
            Route::post('/reports/{report}/remove', 'removeReported')->whereNumber('report')->name('reports.remove');
            Route::post('/members/{member}/ban', 'ban')->whereNumber('member')->name('members.ban');
            Route::delete('/members/{member}/ban', 'unban')->whereNumber('member')->name('members.unban');
        });
        Route::controller(Admin\PlatformNewsController::class)->prefix('help/news')->name('help.news.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('/{news:id}', 'update')->name('update');
            Route::delete('/{news:id}', 'destroy')->name('destroy');
            Route::get('/{news:id}/image', 'image')->name('image');
        });
        // شحن لفين عبر حساب طرود للمنصة (TAS-2858)
        Route::get('/shipping', [Admin\ShippingSettingsController::class, 'edit'])->name('shipping.edit');
        // صفحة كل مزود وسيط (TAS-3962): بند مستقل في القائمة الجانبية لكلٍّ منها
        foreach (array_keys(\App\Shipping\Carriers::PROVIDERS) as $p) {
            Route::get('/shipping/providers/'.$p, [Admin\ShippingProvidersController::class, 'show'])->defaults('provider', $p)->name('shipping.provider.'.$p);
        }
        Route::put('/shipping', [Admin\ShippingSettingsController::class, 'update'])->name('shipping.update');
        Route::post('/shipping/check', [Admin\ShippingSettingsController::class, 'check'])->middleware('throttle:10,1')->name('shipping.check');
        Route::put('/shipping/own', [Admin\ShippingSettingsController::class, 'own'])->name('shipping.own');
        Route::put('/shipping/oto', [Admin\ShippingSettingsController::class, 'oto'])->name('shipping.oto');
        Route::post('/shipping/oto/check', [Admin\ShippingSettingsController::class, 'otoCheck'])->middleware('throttle:10,1')->name('shipping.oto-check');
        Route::post('/shipping/carriers/{carrier}/toggle', [Admin\ShippingSettingsController::class, 'toggle'])->wherePublicId('carrier')->name('shipping.toggle');
        // شركات الشحن وأسعارها للتجار (TAS-3723)
        Route::post('/shipping/rates', [Admin\ShippingSettingsController::class, 'rates'])->middleware('throttle:6,1')->name('shipping.rates');
        Route::put('/shipping/catalog/{code}', [Admin\ShippingSettingsController::class, 'catalog'])->whereIn('code', array_keys(\App\Shipping\Carriers::MATCH))->name('shipping.catalog');
        // حجز الكمية لطلبات المتاجر (TAS-2879)
        Route::get('/store-settings', [Admin\StoreSettingsController::class, 'edit'])->name('store-settings.edit');
        Route::put('/store-settings', [Admin\StoreSettingsController::class, 'update'])->name('store-settings.update');
        Route::put('/store-settings/activity-access', [Admin\StoreSettingsController::class, 'activityAccess'])->name('store-settings.activity-access');
        Route::put('/store-settings/branch-channels', [Admin\StoreSettingsController::class, 'branchChannels'])->name('store-settings.branch-channels');
        // نفاذ والتحقق من الآيبان في «التكاملات» (TAS-3050)
        Route::get('/nafath', [Admin\NafathSettingsController::class, 'edit'])->name('nafath.edit');
        Route::put('/nafath', [Admin\NafathSettingsController::class, 'update'])->name('nafath.update');
        Route::post('/nafath/ping', [Admin\NafathSettingsController::class, 'ping'])->middleware('throttle:10,1')->name('nafath.ping');
        Route::post('/nafath/test', [Admin\NafathSettingsController::class, 'test'])->middleware('throttle:5,1')->name('nafath.test');
        Route::post('/nafath/test/status', [Admin\NafathSettingsController::class, 'status'])->middleware('throttle:20,1')->name('nafath.test.status');
        Route::post('/nafath/webhook', [Admin\NafathSettingsController::class, 'webhook'])->middleware('throttle:10,1')->name('nafath.webhook');
        // رمز أبشر (TAS-3220)
        Route::get('/absher', [Admin\AbsherSettingsController::class, 'edit'])->name('absher.edit');
        Route::put('/absher', [Admin\AbsherSettingsController::class, 'update'])->name('absher.update');
        Route::post('/absher/test', [Admin\AbsherSettingsController::class, 'test'])->middleware('throttle:3,1')->name('absher.test');
        Route::get('/iban-verification', [Admin\IbanVerificationController::class, 'edit'])->name('iban-verification.edit');
        Route::put('/iban-verification', [Admin\IbanVerificationController::class, 'update'])->name('iban-verification.update');
        Route::post('/iban-verification/test', [Admin\IbanVerificationController::class, 'test'])->middleware('throttle:60,1')->name('iban-verification.test');
        // روابط إضافة المنصة في ChatGPT وClaude لأزرار الربط (TAS-3061)
        Route::get('/ai-assistants', [Admin\AiAssistantsSettingsController::class, 'edit'])->name('ai-assistants.edit');
        Route::put('/ai-assistants', [Admin\AiAssistantsSettingsController::class, 'update'])->name('ai-assistants.update');
        // نماذج الذكاء باشتراك المنصة لمساعد لفين في صندوق الدعم (TAS-4069)
        Route::get('/ai-models', [Admin\AiModelsController::class, 'edit'])->name('ai-models.edit');
        Route::put('/ai-models', [Admin\AiModelsController::class, 'update'])->name('ai-models.update');
        Route::post('/ai-models/test', [Admin\AiModelsController::class, 'test'])->middleware('throttle:10,1')->name('ai-models.test');
        Route::get('/maps', [Admin\MapsSettingsController::class, 'edit'])->name('maps.edit');
        Route::put('/maps', [Admin\MapsSettingsController::class, 'update'])->name('maps.update');
        Route::post('/maps/locate', [Admin\MapsSettingsController::class, 'locate'])->middleware('throttle:5,1')->name('maps.locate');
        Route::get('/marketers', [Admin\MarketerController::class, 'index'])->name('marketers.index');
        Route::post('/marketers', [Admin\MarketerController::class, 'store'])->name('marketers.store');
        Route::put('/marketers/settings', [Admin\MarketerController::class, 'settings'])->name('marketers.settings');
        Route::match(['post', 'put'], '/marketers/payouts/{payout}/pay', [Admin\MarketerController::class, 'payPayout'])->name('marketers.payouts.pay');
        Route::match(['post', 'put'], '/marketers/payouts/{payout}/reject', [Admin\MarketerController::class, 'rejectPayout'])->name('marketers.payouts.reject');
        Route::get('/marketers/{marketer}', [Admin\MarketerController::class, 'show'])->name('marketers.show');
        Route::put('/marketers/{marketer}', [Admin\MarketerController::class, 'update'])->name('marketers.update');
        Route::post('/marketers/{marketer}/toggle', [Admin\MarketerController::class, 'toggle'])->name('marketers.toggle');
        Route::post('/marketers/{marketer}/approve', [Admin\MarketerController::class, 'approve'])->name('marketers.approve');
        Route::match(['post', 'put'], '/marketers/{marketer}/reject', [Admin\MarketerController::class, 'reject'])->name('marketers.reject');
        Route::get('/libraries', [Admin\ProductLibraryController::class, 'index'])->name('libraries.index');
        Route::post('/libraries', [Admin\ProductLibraryController::class, 'store'])->name('libraries.store');
        Route::post('/libraries/open-food-facts', [Admin\ProductLibraryController::class, 'sync'])->middleware('throttle:6,1')->name('libraries.sync');
        Route::get('/libraries/{library}', [Admin\ProductLibraryController::class, 'show'])->name('libraries.show');
        Route::put('/libraries/{library}', [Admin\ProductLibraryController::class, 'update'])->name('libraries.update');
        Route::post('/libraries/{library}/import', [Admin\ProductLibraryController::class, 'import'])->middleware('throttle:10,1')->name('libraries.import');
        Route::post('/libraries/{library}/items', [Admin\ProductLibraryController::class, 'storeItem'])->name('libraries.items.store');
        Route::put('/libraries/{library}/items/{item}', [Admin\ProductLibraryController::class, 'updateItem'])->name('libraries.items.update');
        Route::delete('/libraries/{library}/items/{item}', [Admin\ProductLibraryController::class, 'destroyItem'])->name('libraries.items.destroy');
        // فريق المنصة: المستخدمون والأدوار والأقسام (TAS-3177)
        Route::controller(Admin\TeamController::class)->prefix('team')->name('team.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/admins', 'storeAdmin')->middleware('throttle:20,1')->name('admins.store');
            Route::put('/admins/{admin}', 'updateAdmin')->whereNumber('admin')->name('admins.update');
            Route::post('/admins/{admin}/toggle', 'toggleAdmin')->whereNumber('admin')->name('admins.toggle');
            Route::post('/admins/{admin}/invite', 'resendInvite')->whereNumber('admin')->middleware('throttle:10,1')->name('admins.invite');
            Route::post('/roles', 'storeRole')->name('roles.store');
            Route::put('/roles/{role}', 'updateRole')->whereNumber('role')->name('roles.update');
            Route::delete('/roles/{role}', 'destroyRole')->whereNumber('role')->name('roles.destroy');
            Route::post('/departments', 'storeDepartment')->name('departments.store');
            Route::put('/departments/{department}', 'updateDepartment')->whereNumber('department')->name('departments.update');
            Route::delete('/departments/{department}', 'destroyDepartment')->whereNumber('department')->name('departments.destroy');
        });
        Route::get('/data-requests', [Admin\DataRequestController::class, 'index'])->name('data-requests.index');
        Route::put('/data-requests/{dataRequest}', [Admin\DataRequestController::class, 'update'])->name('data-requests.update');
    });
});

// نسخة الويب من تطبيق الموظف (مستودع teamlfeen/pos-app، ‏build-web.sh → public/staff) — الدخول داخل التطبيق بالتوكن
Route::get('/staff', function () {
    abort_unless(is_file($index = public_path('staff/index.html')), 404, 'نسخة الويب من التطبيق غير مبنية.');

    return response()->file($index, ['Cache-Control' => 'no-cache']);
})->name('staff-app');
Route::redirect('/app', '/staff/');

// شاشة العميل على جهاز مربوط: تستطلع الحالة كل ثانية ونصف، فلها حد مستقل
Route::middleware('throttle:150,1')->group(function () {
    Route::get('/d/{token}/status', [CustomerScreenController::class, 'pairStatus'])->where('token', '[A-Za-z0-9]{40}')->name('screens.pair.status');
    Route::get('/screen/{secret}', [CustomerScreenController::class, 'screen'])->where('secret', '[A-Za-z0-9]{48}')->name('screens.show');
    Route::get('/screen/{secret}/logo', [CustomerScreenController::class, 'logo'])->where('secret', '[A-Za-z0-9]{48}')->name('screens.logo');
    Route::get('/screen/{secret}/state', [CustomerScreenController::class, 'state'])->where('secret', '[A-Za-z0-9]{48}')->name('screens.state');
    // الدفع اللاتلامسي من خلف شاشة العميل (TAS-3614): الشاشة تلتقط العملية ثم ترسل نتيجتها
    Route::post('/screen/{secret}/pay/{uuid}/claim', [CustomerScreenController::class, 'payClaim'])->where('secret', '[A-Za-z0-9]{48}')->whereUuid('uuid')->middleware('throttle:60,1')->name('screens.pay.claim');
    Route::post('/screen/{secret}/pay/{uuid}/stage', [CustomerScreenController::class, 'payStage'])->where('secret', '[A-Za-z0-9]{48}')->whereUuid('uuid')->middleware('throttle:120,1')->name('screens.pay.stage');
    Route::post('/screen/{secret}/pay/{uuid}', [CustomerScreenController::class, 'payResult'])->where('secret', '[A-Za-z0-9]{48}')->whereUuid('uuid')->middleware('throttle:60,1')->name('screens.pay.result');
    // تثبيتها تطبيقًا بملء الشاشة (TAS-3430)
    Route::get('/screen/{secret}/manifest.webmanifest', [CustomerScreenController::class, 'manifest'])->where('secret', '[A-Za-z0-9]{48}')->name('screens.manifest');
});

// شاشات العرض الإعلانية (TAS-3379) بلا دخول: الصفحة بملء الشاشة، وبياناتها كل 30 ثانية، وعامل الخدمة للعرض دون إنترنت، والشعار
Route::middleware('throttle:120,1')->where(['token' => '[A-Za-z0-9]{32}'])->controller(DisplayScreenController::class)->name('display.')->group(function () {
    Route::get('/tv/{token}', 'screen')->name('screen');
    Route::get('/tv/{token}/data', 'data')->name('data');
    Route::get('/tv/{token}/sw.js', 'worker')->name('worker');
    Route::get('/tv/{token}/logo', 'logo')->name('logo');
});
// شاشات العرض (TAS-3939): سؤال كل 5 ثوانٍ (حد أعلى لمتجر فيه شاشات كثيرة خلف عنوان واحد)، وربط التلفزيون برمز
Route::controller(DisplayScreenController::class)->name('display.')->group(function () {
    Route::get('/tv/{token}/ping', 'ping')->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:900,1,tvping')->name('ping');
    Route::get('/tv', 'pairPage')->middleware('throttle:30,1,tvpage')->name('pair');
    Route::get('/tv/pair/{secret}', 'pairStatus')->where('secret', '[A-Za-z0-9]{48}')->middleware('throttle:120,1,tvpair')->name('pair.status');
});

// النظام كله تطبيقًا مثبّتًا (TAS-3446): ملف التطبيق عام، فيُثبَّت من صفحة الدخول أيضًا
Route::get('/app.webmanifest', [AppManifestController::class, 'manifest'])->name('app.manifest');

// الرابط الموحد لشاشة العميل (TAS-3406): كود قصير يكتبه الكاشير، أو كود الصندوق يُكتب على الشاشة فيصل طلب ربط
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/cs', [CustomerScreenController::class, 'code'])->name('screens.code');
    Route::get('/cs/manifest.webmanifest', [CustomerScreenController::class, 'manifest'])->name('screens.code.manifest');
    Route::post('/cs', [CustomerScreenController::class, 'send'])->middleware('throttle:10,1,cs-pair')->name('screens.request');
    // تطبيق شاشة العميل لأندرويد برابط قصير يكتبه التاجر (TAS-3445): يفتح على الكود مباشرة، وبعد الربط يفتح وحده بعد كل تشغيل
    Route::get('/cs.apk', [CustomerScreenController::class, 'apk'])->name('screens.apk');
    // تطبيق الموظف ونقطة البيع لأندرويد برابط قصير (طلب حسن 20/12)
    Route::get('/pos.apk', [AppDownloadController::class, 'pos'])->name('apps.pos.apk');
});

// جهاز معاينة الأسعار (TAS-2902) بلا دخول: الربط برمز أو رابط QR، ثم الشاشة ونبضها والبحث بالباركود
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/pc', [PriceCheckerController::class, 'pairForm'])->name('pc.pair.form');
    Route::post('/pc', [PriceCheckerController::class, 'pair'])->middleware('throttle:10,1,pc-pair')->name('pc.pair');
    Route::get('/pc/p/{token}', [PriceCheckerController::class, 'pairLink'])->where('token', '[A-Za-z0-9]{40}')->name('pc.pair.link');
});
Route::middleware('throttle:120,1')->group(function () {
    Route::get('/pc/s/{secret}', [PriceCheckerController::class, 'screen'])->where('secret', '[A-Za-z0-9]{48}')->name('pc.screen');
    Route::get('/pc/s/{secret}/lookup', [PriceCheckerController::class, 'lookup'])->where('secret', '[A-Za-z0-9]{48}')->name('pc.lookup');
    Route::get('/pc/s/{secret}/ping', [PriceCheckerController::class, 'ping'])->where('secret', '[A-Za-z0-9]{48}')->name('pc.ping');
    Route::get('/pc/s/{secret}/logo', [PriceCheckerController::class, 'logo'])->where('secret', '[A-Za-z0-9]{48}')->name('pc.logo');
});

// رابط الفاتورة العام (من غير دخول)
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/i/{token}', [InvoiceController::class, 'publicShow'])->where('token', '[A-Za-z0-9]{40}')->name('invoices.public');
    // الجهاز الآخر يمسح رمز الربط من نقطة البيع، فيظهر عليه رقم يختاره الكاشير
    Route::get('/d/{token}', [CustomerScreenController::class, 'pair'])->where('token', '[A-Za-z0-9]{40}')->name('screens.pair');
    // تسجيل العميل نفسه من رمز QR على شاشة العميل (رابط موقّع لكل صندوق)
    Route::get('/join/{register}', [CustomerJoinController::class, 'show'])->whereAlphaNumeric('register')->middleware('signed')->name('join');
    Route::get('/j/{register}', [CustomerJoinController::class, 'short'])->whereAlphaNumeric('register')->name('join.short');
    Route::post('/join/{register}', [CustomerJoinController::class, 'store'])->whereAlphaNumeric('register')->middleware(['signed', 'throttle:6,1,join'])->name('join.store');
    // بطاقات المحفظة: صفحة بطاقة العميل، وApple Wallet (‎.pkpass)، وGoogle Wallet، وشعار البطاقة
    Route::prefix('w/{serial}')->where(['serial' => '[A-Za-z0-9]{32}'])->controller(WalletController::class)->name('wallet.')->group(function () {
        Route::get('/', 'member')->name('member');
        Route::get('/apple', 'apple')->name('apple');
        Route::get('/google', 'google')->name('google');
        Route::get('/logo.png', 'logo')->name('logo');
        Route::get('/strip.png', 'strip')->name('strip');
        Route::get('/mark.png', 'mark')->name('mark');
        Route::get('/bg.png', 'background')->name('bg');
    });
    // تتبع شحنة شركة الشحن والتوصيل (TAS-3370): برمز الرابط في رسالة المستلم، أو برقم البوليصة وآخر أربعة أرقام من جواله
    Route::get('/sh/{token}', [CourierShipmentController::class, 'track'])->where('token', '[A-Za-z0-9]{40}')->name('shipment.track');
    Route::post('/sh/{token}/extend', [CourierShipmentController::class, 'extend'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1')->name('shipment.extend');
    Route::post('/sh/{token}/redirect', [CourierShipmentController::class, 'redirect'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1')->name('shipment.redirect');
    Route::get('/track', [CourierShipmentController::class, 'lookup'])->middleware('throttle:20,1,track')->name('shipment.lookup');
    Route::get('/g/{token}', [GiftCardController::class, 'public'])->where('token', '[A-Za-z0-9]{32}')->name('gift-cards.public');
    Route::get('/i/{token}/pdf', [InvoiceController::class, 'publicPdf'])->where('token', '[A-Za-z0-9]{40}')->name('invoices.public.pdf');
    Route::get('/q/{token}', [QuotationController::class, 'publicShow'])->where('token', '[A-Za-z0-9]{40}')->name('quotations.public');
    Route::get('/q/{token}/pdf', [QuotationController::class, 'publicPdf'])->where('token', '[A-Za-z0-9]{40}')->name('quotations.public.pdf');
    Route::get('/po/{token}', [PurchaseOrderController::class, 'publicShow'])->where('token', '[A-Za-z0-9]{40}')->name('purchase-orders.public');
    Route::get('/po/{token}/pdf', [PurchaseOrderController::class, 'publicPdf'])->where('token', '[A-Za-z0-9]{40}')->name('purchase-orders.public.pdf');
    Route::get('/st/{token}', [PartyController::class, 'publicStatement'])->where('token', '[A-Za-z0-9]{40}')->name('parties.public-statement');
    Route::get('/st/{token}/pdf', [PartyController::class, 'publicStatementPdf'])->where('token', '[A-Za-z0-9]{40}')->name('parties.public-statement.pdf');
    Route::get('/v/{token}', [PartyVoucherController::class, 'publicShow'])->where('token', '[A-Za-z0-9]{40}')->name('vouchers.public');
    // حجز موعد في مركز صيانة (رابط موقّع لكل مركز)
    Route::get('/book/{location}', [ServiceAppointmentController::class, 'publicShow'])->whereAlphaNumeric('location')->middleware('signed')->name('book.show');
    Route::post('/book/{location}', [ServiceAppointmentController::class, 'publicStore'])->whereAlphaNumeric('location')->middleware(['signed', 'throttle:6,1,book'])->name('book.store');
    // رفع صور أمر الشغل من الهاتف (رمز QR مؤقت يظهر في صفحة الأمر)
    Route::get('/wo/{token}', [WorkOrderController::class, 'uploadPage'])->where('token', '[A-Za-z0-9]{40}')->name('work-orders.upload');
    // تتبع أمر الشغل للعميل (رابط موقّع في رمز QR بإيصال الاستلام)
    Route::get('/wo/t/{order}', [WorkOrderController::class, 'track'])->wherePublicId('order')->middleware(['signed', 'throttle:30,1'])->name('work-orders.track');
    Route::post('/wo/t/{order}/warranty', [WorkOrderController::class, 'trackWarranty'])->wherePublicId('order')->middleware(['signed', 'throttle:5,1'])->name('work-orders.track.warranty');
    Route::post('/wo/{token}', [WorkOrderController::class, 'uploadStore'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:30,1')->name('work-orders.upload.store');
    // تقرير الفحص عند الاستلام للعميل (رابط يرسله موظف المعاينة، TAS-3285): الحالة والأضرار والصور والتوقيع
    Route::prefix('/wo/i/{token}')->where(['token' => '[A-Za-z0-9]{40}'])->controller(WorkOrderController::class)->middleware('throttle:60,1')->group(function () {
        Route::get('/', 'inspection')->name('work-orders.inspection');
        Route::get('/pdf', 'inspectionPdf')->middleware('throttle:10,1')->name('work-orders.inspection.pdf');
        Route::get('/p/{photo}', 'inspectionPhoto')->wherePublicId('photo')->name('work-orders.inspection.photo');
        Route::get('/sign', 'inspectionSignature')->name('work-orders.inspection.sign');
    });
    Route::post('/q/{token}/respond', [QuotationController::class, 'publicRespond'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1')->name('quotations.public.respond');
});

// تسليم المنتجات الرقمية (TAS-2775): صفحة عامة بالرمز، والتحميل برابط موقّع مؤقت
Route::prefix('dl/{token}')->where(['token' => '[A-Za-z0-9]{40}'])->controller(DigitalDeliveryController::class)->name('digital.')->group(function () {
    Route::get('/', 'show')->middleware('throttle:60,1')->name('show');
    Route::post('/open', 'open')->middleware('throttle:30,1')->name('open');
    Route::get('/file', 'download')->middleware(['signed', 'throttle:20,1'])->name('download');
});

// صور الأصناف (عامة: المتجر الإلكتروني والتطبيق)، الاسم فيه رمز عشوائي فتنكاش سنة
Route::get('/media/products/{file}', [ProductController::class, 'image'])->where('file', '[0-9]+-[a-z0-9]{10}\.webp')->name('products.image');
Route::get('/media/categories/{file}', [ProductController::class, 'categoryImage'])->where('file', '[0-9]+-[a-z0-9]{10}\.webp')->name('categories.image');
Route::get('/media/products/t/{file}', [ProductController::class, 'thumb'])->where('file', '[0-9]+-[a-z0-9]{10}\.webp')->name('products.thumb');
// فيديو الصنف (TAS-2970): عام، والاسم فيه رمز عشوائي، ويدعم الطلب الجزئي (Range)
// صور أصناف مكتبة المنتجات (TAS-2978)
Route::get('/media/library/{file}', [ProductLibraryController::class, 'image'])->where('file', '[0-9]+-[a-z0-9]{10}\.webp')->name('library.image');
Route::get('/media/products/v/{file}', [ProductController::class, 'video'])->where('file', '[0-9]+-[a-z0-9]{16}\.(mp4|webm)')->middleware('throttle:120,1')->name('products.video');

// قائمة الطاولة العامة من رمز QR (بلا دخول): العرض، والطلب (ينتظر تأكيد الكاشير أو النادل)، واستدعاء النادل وطلب الحساب
Route::prefix('t/{token}')->where(['token' => '[A-Za-z0-9]{32}'])->controller(TableMenuController::class)->name('table.')->group(function () {
    Route::get('/', 'show')->middleware('throttle:60,1')->name('menu');
    Route::get('/status', 'status')->middleware('throttle:60,1')->name('status');
    Route::post('/order', 'order')->middleware('throttle:6,1,table-order')->name('order');
    Route::post('/call', 'call')->middleware('throttle:6,1,table-call')->name('call');
});

// قائمة الفرع العامة (بلا طاولة، للعرض): للسفري ووسائل التواصل
Route::get('/maps/link', MapLinkController::class)->middleware('throttle:20,1,map-link')->name('maps.link');
Route::get('/m/{token}', [TableMenuController::class, 'branch'])->where('token', '[A-Za-z0-9][A-Za-z0-9-]{2,31}')->middleware('throttle:60,1')->name('branch.menu');
Route::post('/m/{token}/order', [TableMenuController::class, 'branchOrder'])->where('token', '[A-Za-z0-9][A-Za-z0-9-]{2,31}')->middleware('throttle:6,1,menu-order')->name('branch.menu.order');
Route::get('/m/{token}/slots', [TableMenuController::class, 'branchSlots'])->where('token', '[A-Za-z0-9][A-Za-z0-9-]{2,31}')->middleware('throttle:60,1')->name('branch.menu.slots');
Route::get('/m/{token}/status', [TableMenuController::class, 'branchStatus'])->where('token', '[A-Za-z0-9][A-Za-z0-9-]{2,31}')->middleware('throttle:60,1')->name('branch.menu.status');
// إيصال طابعة الجهاز (TAS-3284): رابط موقّع لعشر دقائق من API v1 (DevicePrint)، يفتحه تطبيق الموظف بلا جلسة ويرسمه للطابعة المدمجة
Route::get('/device-print/{kind}/{key}', DevicePrintController::class)
    ->whereIn('kind', array_keys(DevicePrint::KINDS))->where('key', '[a-z0-9]{20}')
    ->middleware(['signed', 'throttle:60,1'])->name('device-print');
Route::get('/m/{token}/o/{order}', [TableMenuController::class, 'branchReceipt'])->where(['token' => '[A-Za-z0-9][A-Za-z0-9-]{2,31}', 'order' => '[A-Za-z0-9]{20}'])->middleware('throttle:60,1')->name('branch.menu.receipt');
Route::get('/m/{token}/o/{order}/wallet/{platform}', [TableMenuController::class, 'branchWallet'])->where(['token' => '[A-Za-z0-9][A-Za-z0-9-]{2,31}', 'order' => '[A-Za-z0-9]{20}', 'platform' => 'apple|google'])->middleware('throttle:20,1')->name('branch.menu.wallet');
Route::get('/m/{token}/o/{order}/pdf', [TableMenuController::class, 'branchReceiptPdf'])->where(['token' => '[A-Za-z0-9][A-Za-z0-9-]{2,31}', 'order' => '[A-Za-z0-9]{20}'])->middleware('throttle:20,1')->name('branch.menu.receipt.pdf');
// تعديل الطلب المجدول من إيصاله (TAS-3403): طلب العميل، وقراره على عرض المطعم
Route::post('/m/{token}/o/{order}/change', [TableMenuController::class, 'branchChange'])->where(['token' => '[A-Za-z0-9][A-Za-z0-9-]{2,31}', 'order' => '[A-Za-z0-9]{20}'])->middleware('throttle:10,1')->name('branch.menu.change');
Route::post('/m/{token}/o/{order}/change/{change}/{action}', [TableMenuController::class, 'branchChangeDecide'])->where(['token' => '[A-Za-z0-9][A-Za-z0-9-]{2,31}', 'order' => '[A-Za-z0-9]{20}', 'change' => '[0-9]+', 'action' => 'accept|reject|cancel'])->middleware('throttle:20,1')->name('branch.menu.change.decide');
// منيو التأجير الإلكتروني لكل فرع (TAS-3005)
Route::prefix('rent/{token}')->where(['token' => '[A-Za-z0-9]{32}'])->controller(RentalMenuController::class)->group(function () {
    Route::get('/', 'show')->middleware('throttle:60,1')->name('rental.menu');
    Route::post('/quote', 'quote')->middleware('throttle:120,1')->name('rental.menu.quote');
    Route::post('/', 'order')->middleware('throttle:6,1,rental-order')->name('rental.menu.order');
    Route::get('/status', 'status')->middleware('throttle:60,1')->name('rental.menu.status');
});
// حساب العميل في المنيو (TAS-3157): الدخول بالجوال، وطلباته ونقاطه
Route::prefix('m/{token}/account')->where(['token' => '[A-Za-z0-9][A-Za-z0-9-]{2,31}'])->controller(MenuAccountController::class)->name('branch.menu.account')->group(function () {
    Route::get('/', 'show')->middleware('throttle:60,1');
    Route::post('/code', 'sendCode')->middleware('throttle:5,1,store-code')->name('.code');
    Route::post('/verify', 'verify')->middleware('throttle:10,1,store-verify')->name('.verify');
    Route::post('/name', 'register')->middleware('throttle:10,1,store-verify')->name('.name');
    Route::post('/logout', 'logout')->name('.logout');
    // «نبّهني عند الإتاحة» (TAS-3409) وإغلاق نافذة بطاقة الولاء
    Route::post('/notify', 'notify')->middleware('throttle:10,1,menu-notify')->name('.notify');
    Route::post('/card-seen', 'cardSeen')->middleware('throttle:20,1')->name('.card-seen');
    Route::post('/addresses', 'addresses')->middleware('throttle:30,1')->name('.addresses'); // BUG-4427
});
// خرائط لفين (TAS-3206): جذر maps.lfeen.com خريطة كل المتاجر المنشورة، وبياناتها، وخريطة الموقع
Route::middleware('throttle:60,1')->controller(LfeenMapsController::class)->name('lfeen-maps.')->group(function () {
    Route::get('/places', 'index')->middleware(StoreLocale::class)->name('index');
    Route::get('/places.json', 'places')->name('places');
    Route::get('/places/sitemap.xml', 'sitemap')->name('sitemap');
});
// صفحة الفروع العامة (TAS-3204): الفروع وبيانات تواصلها للمنشأة بلا متجر إلكتروني، وصفحة لكل فرع برمز QR
Route::middleware(['throttle:60,1', StoreLocale::class])->controller(BranchesPageController::class)->prefix('/b/{slug}')->where(['slug' => '[a-z0-9-]{3,40}'])->name('branches-page.')->group(function () {
    Route::get('/', 'show')->name('show');
    Route::get('/qr.svg', 'qr')->name('qr');
    Route::get('/poster', 'poster')->name('poster');
    Route::get('/{branch}', 'branch')->wherePublicId('branch')->name('branch');
    Route::get('/{branch}/qr.svg', 'qr')->wherePublicId('branch')->name('branch.qr');
});
Route::get('/m/{token}/logo.png', [TableMenuController::class, 'logo'])->where('token', '[A-Za-z0-9][A-Za-z0-9-]{2,31}')->middleware('throttle:60,1')->name('branch.menu.logo');
// حجز المواعيد العام (TAS-2981): صفحة الحجز لكل منشأة، وصفحة العميل لموعده (الإلغاء وإعادة الجدولة والدفع والدخول عن بعد)
Route::middleware([StoreLocale::class])->controller(BookingController::class)->name('booking.')->group(function () {
    Route::get('/booking/{establishment}', 'show')->whereAlphaNumeric('establishment')->middleware('throttle:60,1')->name('show');
    Route::post('/booking/{establishment}', 'store')->whereAlphaNumeric('establishment')->middleware('throttle:6,1,booking')->name('store');
    Route::prefix('ap/{token}')->where(['token' => '[A-Za-z0-9_-]{43}'])->group(function () {
        Route::get('/', 'manage')->middleware('throttle:60,1')->name('manage');
        Route::get('/ics', 'ics')->middleware('throttle:30,1')->name('ics');
        Route::post('/pay', 'pay')->middleware('throttle:10,1')->name('pay');
        Route::post('/cancel', 'cancel')->middleware('throttle:10,1')->name('cancel');
        Route::post('/reschedule', 'reschedule')->middleware('throttle:10,1')->name('reschedule');
    });
});
// نتيجة الفحص للمريض (TAS-2982): رابط سري، وآخر 4 أرقام من الجوال قبل العرض
Route::middleware([StoreLocale::class])->controller(LabResultController::class)->prefix('lr/{token}')->where(['token' => '[A-Za-z0-9_-]{43}'])->name('lab-result.')->group(function () {
    Route::get('/', 'show')->middleware('throttle:60,1')->name('show');
    Route::post('/', 'unlock')->middleware('throttle:6,1,lab-unlock')->name('unlock');
    Route::get('/pdf', 'pdf')->middleware('throttle:20,1')->name('pdf');
    Route::get('/files/{item}/{index}', 'file')->whereNumber(['item', 'index'])->middleware('throttle:60,1')->name('file');
});
// بطاقات الخصم العامة (TAS-2984): دليل الشبكة وصفحة الشريك وشعاره، وبطاقة العضو، وصفحة التحقق السرية للشريك
Route::middleware([StoreLocale::class])->name('discount.')->group(function () {
    Route::get('/dn/{establishment}', [DiscountPublicController::class, 'directory'])->whereAlphaNumeric('establishment')->middleware('throttle:60,1')->name('directory');
    Route::get('/dn/{establishment}/{slug}', [DiscountPublicController::class, 'partnerPage'])->whereAlphaNumeric('establishment')->where('slug', '[a-z0-9-]{1,60}')->middleware('throttle:60,1')->name('partner');
    Route::get('/dn/{establishment}/{slug}/logo', [DiscountPublicController::class, 'logo'])->whereAlphaNumeric('establishment')->where('slug', '[a-z0-9-]{1,60}')->middleware('throttle:120,1')->name('logo');
    Route::get('/dc/{token}', [DiscountPublicController::class, 'card'])->where('token', '[A-Za-z0-9]{43}')->middleware('throttle:60,1')->name('card');
    Route::post('/dc/{token}/auto-renew', [DiscountPublicController::class, 'autoRenew'])->where('token', '[A-Za-z0-9]{43}')->middleware('throttle:10,1')->name('card.auto-renew');
    Route::prefix('dv/{token}')->where(['token' => '[A-Za-z0-9]{43}'])->group(function () {
        Route::get('/', [DiscountPublicController::class, 'verify'])->middleware('throttle:60,1')->name('verify');
        Route::post('/', [DiscountPublicController::class, 'record'])->middleware('throttle:30,1')->name('record');
        Route::post('/uses/{use}/void', [DiscountPublicController::class, 'voidUse'])->whereNumber('use')->middleware('throttle:10,1')->name('void');
    });
});
// رابط توثيق البريد (TAS-3051): موقّع ومؤقت، يعمل بلا دخول
Route::get('/account/verify-email/{user}/{hash}', [AccountController::class, 'verifyEmail'])->wherePublicId('user')->middleware(['signed', 'throttle:10,1'])->name('account.verify-email');

Route::get('/media/menu/{file}', [TableMenuController::class, 'media'])->where('file', '[0-9]+-[a-z0-9]{16}\.(webp|mp4|webm)')->name('menu.media');

// حساب العميل الموحّد على المنصة (TAS-2926): «حسابي» (بياناته، وعناوينه، وطلباته في كل المتاجر، والمتاجر التي شاركها بياناته)،
// ونقل الجلسة إلى النطاقات الخاصة للمتاجر وإليها برمز لمرة واحدة
Route::middleware([StoreLocale::class])->prefix('my-account')->name('customer.')->controller(CustomerAccountController::class)->group(function () {
    Route::get('/', 'show')->name('account');
    Route::post('/login/code', 'sendCode')->middleware('throttle:5,1,store-code')->name('login.code');
    Route::post('/login/verify', 'verify')->middleware('throttle:10,1,store-verify')->name('login.verify');
    Route::post('/login/name', 'register')->middleware('throttle:10,1,store-verify')->name('login.name');
    Route::post('/logout', 'logout')->name('logout');
    Route::post('/profile', 'profile')->middleware('throttle:10,1')->name('profile');
    Route::delete('/stores/{link}', 'unlink')->whereNumber('link')->name('unlink');
    Route::delete('/addresses/{address}', 'addressDestroy')->wherePublicId('address')->name('addresses.destroy');
    Route::post('/addresses/{address}/default', 'addressDefault')->wherePublicId('address')->name('addresses.default');
    Route::get('/sso', 'sso')->middleware('throttle:30,1,store-sso')->name('sso');
    Route::get('/adopt', 'adopt')->middleware('throttle:30,1,store-sso')->name('adopt');
});

// خريطة موقع المتجر لمحركات البحث (TAS-3778): قبل مسار ملفات إثبات الملكية لأن نمطه يشمل ‎.xml
Route::get('/s/{slug}/sitemap.xml', [StorefrontController::class, 'sitemap'])->where('slug', '[a-z0-9-]{3,40}')
    ->middleware(['throttle:store', StoreGate::class])->name('store.sitemap');

// أدوات التسويق (TAS-4162): كتالوج المنتجات للمنصات الإعلانية، والروابط المختصرة، وrobots.txt لنطاق المتجر الخاص
Route::controller(StoreMarketingPublicController::class)->group(function () {
    Route::get('/s/{slug}/feed/{platform}.xml', 'feed')->where(['slug' => '[a-z0-9-]{3,40}', 'platform' => '[a-z]{1,10}'])->middleware('throttle:30,1')->name('store.feed');
    Route::get('/s/{slug}/go/{code}', 'go')->where(['slug' => '[a-z0-9-]{3,40}', 'code' => '[A-Za-z0-9-]{2,40}'])->middleware('throttle:60,1')->name('store.go');
    Route::get('/robots.txt', 'robots')->name('robots');
});

// ملف إثبات ملكية النطاق تحت رابط المتجر على نطاق المنصة (store.lfeen.com/{slug}/google1234.html، TAS-3281):
// خارج بوابة المتجر لأن المنصات تطلبه ولو كان المتجر مغلقًا أو في الصيانة
Route::get('/s/{slug}/{verifyFile}', [DomainOwnershipController::class, 'storeFile'])->where(['slug' => '[a-z0-9-]{3,40}', 'verifyFile' => DomainOwnership::FILE_PATTERN])
    ->middleware('throttle:60,1')->name('store.verify-file');

// المتجر الإلكتروني العام (بدون دخول)
Route::middleware(['throttle:store', StoreLocale::class, TrackInfluencerRef::class, StoreGate::class, TrackStoreVisit::class])->group(function () {
    Route::get('/s/{slug}', [StorefrontController::class, 'show'])->where('slug', '[a-z0-9-]{3,40}')->name('store.show');
    Route::prefix('s/{slug}')->where(['slug' => '[a-z0-9-]{3,40}'])->name('store.')->group(function () {
        Route::get('/products', [StorefrontController::class, 'products'])->name('products');
        // رابط مقروء للقسم (TAS-3778): ‎/c/{رمز القسم}-{اسمه}، والاسم للقراءة فقط
        Route::get('/c/{category}', [StorefrontController::class, 'category'])->where('category', '[a-z0-9]{20}(-[^/]{1,150})?')->name('category');
        Route::get('/p/{product}', [StorefrontController::class, 'product'])->wherePublicId('product')->name('product');
        // أي رابط منتج آخر (مقطوع عند النسخ، أو رمز بصيغة قديمة) يبقى في المتجر بدل صفحة 404 عامة (BUG-3256)
        Route::get('/p/{gone}', [StorefrontController::class, 'productGone'])->where('gone', '[^/]{1,200}')->name('product-gone');
        Route::get('/q/{product}', [StorefrontController::class, 'quick'])->wherePublicId('product')->name('quick');
        Route::get('/p/{product}/inspection', [StorefrontController::class, 'vehicleReport'])->wherePublicId('product')->name('vehicle-report');
        Route::get('/p/{product}/brochure', [StorefrontController::class, 'vehicleBrochure'])->wherePublicId('product')->name('vehicle-brochure');
        // صفحات المعرض العامة (TAS-3952): حاسبة التمويل، وطلب الشراء، وتجربة القيادة، وموعد الصيانة
        Route::get('/cars/{page}', [StorefrontController::class, 'vehiclePage'])->whereIn('page', StorefrontController::VEHICLE_PAGES)->name('vehicle-page');
        // تقييمات المنتج (TAS-2843): صفحات القائمة وصور التقييمات
        Route::get('/p/{product}/reviews', [StoreReviewController::class, 'list'])->wherePublicId('product')->name('reviews');
        Route::get('/rp/{file}', [StoreReviewController::class, 'photo'])->where('file', '[a-z0-9]{16}\.webp')->name('review-photo');
        Route::get('/cart', [StorefrontController::class, 'cart'])->name('cart');
        Route::get('/checkout', [StorefrontController::class, 'checkout'])->name('checkout');
        Route::get('/orders', [StorefrontController::class, 'orders'])->name('orders');
        Route::get('/balance', [StorefrontController::class, 'balance'])->name('balance'); // رصيدي ومكافآتي في المتجر (TAS-3369)
        // بوابة مشتركي النادي الرياضي (TAS-3615): عضويتي ورمز الدخول المتجدد والتجميد
        Route::get('/membership', [StorefrontController::class, 'membership'])->name('membership');
        Route::get('/membership/{membership}/code', [StorefrontController::class, 'membershipCode'])->where('membership', '[a-z0-9]{20}')->middleware('throttle:30,1,store-gym-code')->name('membership.code');
        Route::post('/membership/{membership}/freeze', [StorefrontController::class, 'membershipFreeze'])->where('membership', '[a-z0-9]{20}')->middleware('throttle:10,1,store-gym')->name('membership.freeze');
        Route::post('/membership/{membership}/unfreeze', [StorefrontController::class, 'membershipUnfreeze'])->where('membership', '[a-z0-9]{20}')->middleware('throttle:10,1,store-gym')->name('membership.unfreeze');
        // البوابة المستقلة (TAS-3618): الاشتراك المباشر بالباقة، والحجز داخلها
        Route::get('/membership/join/{plan}', [StorefrontController::class, 'membershipJoin'])->where('plan', '[a-z0-9]{20}')->name('membership.join');
        Route::post('/membership/join/{plan}', [StorefrontController::class, 'membershipSubscribe'])->where('plan', '[a-z0-9]{20}')->middleware('throttle:10,1,store-gym')->name('membership.subscribe');
        Route::get('/book', [StorefrontController::class, 'book'])->name('book');
        // طلب صيانة منزلية (TAS-3953): الأجهزة والخدمات، والموقع والموعد، ومعاينة السعر قبل الإرسال
        Route::get('/services', [StorefrontController::class, 'services'])->name('services');
        Route::post('/services/quote', [StorefrontController::class, 'servicesQuote'])->middleware('throttle:60,1,store-hs-quote')->name('services.quote');
        Route::post('/services', [StorefrontController::class, 'servicesStore'])->middleware('throttle:6,1,store-hs')->name('services.store');
        Route::post('/balance/top-up', [StorefrontController::class, 'topUp'])->middleware('throttle:10,1,store-topup')->name('balance.top-up'); // شحن الرصيد المدفوع مسبقًا (TAS-3372)
        Route::get('/policies', [StorefrontController::class, 'policies'])->name('policies');
        Route::get('/favorites', [StorefrontController::class, 'favorites'])->name('favorites');
        // مقارنة المنتجات و«شوهدت مؤخرًا» (TAS-2936)
        Route::get('/compare', [StorefrontController::class, 'compare'])->name('compare');
        Route::get('/recent', [StorefrontController::class, 'recent'])->name('recent');
        // مناسبات محل الهدايا (TAS-2934)
        Route::get('/occasion/{occasion}', [StorefrontController::class, 'occasion'])->where('occasion', '[a-z0-9_]{1,30}')->name('occasion');
        Route::get('/digital', [StorefrontController::class, 'digital'])->name('digital');
        Route::get('/branches', [StorefrontController::class, 'branches'])->name('branches');
        Route::post('/favorites', [StorefrontController::class, 'favorite'])->middleware('throttle:60,1,store-fav')->name('favorite');
        Route::post('/favorites/sync', [StorefrontController::class, 'syncFavorites'])->middleware('throttle:20,1,store-fav-sync')->name('favorites.sync');
        Route::post('/stock-alert', [StorefrontController::class, 'stockAlert'])->middleware('throttle:10,1,store-alert')->name('stock-alert');
        Route::post('/subscribe', [StorefrontController::class, 'subscribe'])->middleware('throttle:10,1,store-subscribe')->name('subscribe');
        Route::post('/popup-event', [StorefrontController::class, 'popupEvent'])->middleware('throttle:60,1,store-popup-event')->name('popup-event');
        Route::post('/cart/sync', [StorefrontController::class, 'syncCart'])->middleware('throttle:30,1,store-cart')->name('cart.sync');
        Route::get('/cart/restore/{token}', [StorefrontController::class, 'restoreCart'])->where('token', '[A-Za-z0-9]{32}')->name('cart.restore');
        Route::get('/search', [StorefrontController::class, 'search'])->name('search');
        Route::get('/banner/{file}', [StorefrontController::class, 'banner'])->where('file', '[a-z0-9]{16}\.webp')->name('banner');
        Route::get('/font/{file}', [StorefrontController::class, 'font'])->where('file', '[a-z0-9]{16}\.(woff2|woff|ttf|otf)')->name('font');
        Route::get('/mark/{file}', [StorefrontController::class, 'mark'])->where('file', '[a-z0-9]{16}\.webp')->name('mark');
        // البنرات الإعلانية (TAS-2838): الصورة، والنقر يمر على العدّاد ثم يحوّل، والظهور من المتصفح مرة لكل جلسة
        Route::get('/pb/{file}', [StorePromoController::class, 'image'])->where('file', '[a-z0-9]{16}\.webp')->name('promo-image');
        Route::get('/pb/go/{banner}', [StorePromoController::class, 'click'])->where('banner', '[A-Za-z0-9]{20}')->name('promo-click');
        Route::post('/pb/seen', [StorePromoController::class, 'seen'])->middleware('throttle:60,1,store-promo-seen')->name('promo-seen');
        Route::get('/cat-image/{file}', [StorefrontController::class, 'catImage'])->where('file', '[a-z0-9]{16}\.webp')->name('cat-image');
        // حالة المتجر (TAS-2920): رابط «معاينة المتجر» الموقّع للتاجر، و«أبلغني عند الافتتاح» من صفحة الصيانة
        Route::get('/preview', [StorefrontController::class, 'preview'])->name('preview');
        Route::post('/notify-open', [StorefrontController::class, 'openAlert'])->middleware('throttle:10,1,store-open-alert')->name('open-alert');
        Route::get('/mcp-preview/{change}', [StorefrontController::class, 'mcpPreview'])->wherePublicId('change')->name('mcp-preview');
        Route::get('/page/{page}', [StorefrontController::class, 'page'])->where('page', '[a-z0-9-]{1,60}')->name('page');
        // صفحات الهبوط (TAS-2977): الرابط القصير، والنقرات، والاشتراك بالجوال من قسم في الصفحة
        Route::get('/l/{code}', [StorefrontController::class, 'pageShort'])->where('code', '[a-z0-9]{6}')->name('page-short');
        Route::post('/page-event', [StorefrontController::class, 'pageEvent'])->middleware('throttle:60,1,store-page-event')->name('page-event');
        Route::post('/page-subscribe', [StorefrontController::class, 'pageSubscribe'])->middleware('throttle:10,1,store-subscribe')->name('page-subscribe');
        // صور الأقسام بحد مستقل (TAS-4253): المشهد بالتمرير وحده يحمّل حتى 150 إطارًا، فلا تستهلك حد صفحات المتجر (120 في الدقيقة)
        Route::get('/pg/{file}', [StorefrontController::class, 'pageImage'])->where('file', '[a-z0-9]{16}\.webp')->withoutMiddleware('throttle:store')->middleware('throttle:2400,1,store-media')->name('page-image');
        // مراسلة المتجر (TAS-2916): «رسائلي» للعميل المسجّل
        Route::get('/messages', [StoreMessageController::class, 'index'])->name('messages');
        Route::post('/messages', [StoreMessageController::class, 'store'])->middleware('throttle:10,1,store-msg')->name('messages.store');
        Route::get('/login', [StoreAccountController::class, 'login'])->name('login');
        Route::post('/login/code', [StoreAccountController::class, 'sendCode'])->middleware('throttle:5,1,store-code')->name('login.code');
        Route::post('/login/verify', [StoreAccountController::class, 'verify'])->middleware('throttle:10,1,store-verify')->name('login.verify');
        Route::post('/login/name', [StoreAccountController::class, 'register'])->middleware('throttle:10,1,store-verify')->name('login.name');
        Route::post('/logout', [StoreAccountController::class, 'logout'])->name('logout');
        // الحساب الموحّد (TAS-2926): «متابعة باسم…» بموافقة المشاركة، و«ليس أنا»، والدخول القادم من نطاق المنصة
        Route::post('/login/continue', [StoreAccountController::class, 'continue'])->middleware('throttle:10,1,store-verify')->name('login.continue');
        Route::post('/login/switch', [StoreAccountController::class, 'switchAccount'])->name('login.switch');
        Route::get('/sso', [StoreAccountController::class, 'sso'])->middleware('throttle:30,1,store-sso')->name('sso');
        Route::post('/profile', [StoreAccountController::class, 'profile'])->middleware('throttle:10,1')->name('profile');
        // أجهزة الحساب (TAS-3761): إزالة جهاز، والخروج من كل الأجهزة الأخرى
        Route::post('/devices/others/end', [StoreAccountController::class, 'endOtherDevices'])->middleware('throttle:10,1')->name('devices.end-others');
        // مفاتيح المرور (TAS-3783): الدخول بها من نافذة الدخول، وإدارتها من «بياناتي». مربوطة بنطاق المتجر ومنشأته
        Route::post('/login/passkey/options', [\App\Http\Controllers\StorePasskeyController::class, 'loginOptions'])->middleware('throttle:20,1,store-passkey-options')->name('login.passkey.options');
        Route::post('/login/passkey', [\App\Http\Controllers\StorePasskeyController::class, 'login'])->middleware('throttle:10,1,store-passkey-login')->name('login.passkey');
        Route::post('/passkeys/options', [\App\Http\Controllers\StorePasskeyController::class, 'options'])->middleware('throttle:20,1,store-passkey-options')->name('passkeys.options');
        Route::post('/passkeys', [\App\Http\Controllers\StorePasskeyController::class, 'store'])->middleware('throttle:10,1,store-passkey-register')->name('passkeys.store');
        Route::put('/passkeys/{passkey}', [\App\Http\Controllers\StorePasskeyController::class, 'update'])->wherePublicId('passkey')->middleware('throttle:20,1')->name('passkeys.update');
        Route::post('/passkeys/{passkey}/remove', [\App\Http\Controllers\StorePasskeyController::class, 'destroy'])->wherePublicId('passkey')->middleware('throttle:20,1')->name('passkeys.destroy');
        Route::post('/devices/{device}/end', [StoreAccountController::class, 'endDevice'])->where('device', '[A-Za-z0-9]{20}')->middleware('throttle:20,1')->name('devices.end');
        // تحويل نقاط الإحالة إلى رصيد شراء أو طلب سحب (TAS-2974)
        Route::post('/cashout', [StoreAccountController::class, 'cashout'])->middleware('throttle:10,1')->name('cashout');
        Route::post('/cashout/{cashout}/cancel', [StoreAccountController::class, 'cancelCashout'])->where('cashout', '[A-Za-z0-9]{20}')->middleware('throttle:10,1')->name('cashout.cancel');
        // دفتر عناوين العميل (TAS-2772)
        Route::get('/address-lookup', [StoreAccountController::class, 'addressLookup'])->middleware('throttle:30,1,store-addr-lookup')->name('address-lookup');
        Route::post('/addresses', [StoreAccountController::class, 'addressStore'])->middleware('throttle:30,1,store-addr')->name('addresses.store');
        Route::put('/addresses/{address}', [StoreAccountController::class, 'addressUpdate'])->wherePublicId('address')->middleware('throttle:30,1,store-addr')->name('addresses.update');
        Route::delete('/addresses/{address}', [StoreAccountController::class, 'addressDestroy'])->wherePublicId('address')->middleware('throttle:30,1,store-addr')->name('addresses.destroy');
        Route::post('/addresses/{address}/default', [StoreAccountController::class, 'addressDefault'])->wherePublicId('address')->middleware('throttle:30,1,store-addr')->name('addresses.default');
    });
    Route::post('/s/{slug}/vehicle-lead', [StorefrontController::class, 'vehicleLead'])->where('slug', '[a-z0-9-]{3,40}')->middleware('throttle:10,1')->name('store.vehicle-lead');
    Route::post('/s/{slug}/form-upload', [StorefrontController::class, 'formUpload'])->where('slug', '[a-z0-9-]{3,40}')->middleware('throttle:30,1')->name('store.form-upload');
    Route::post('/s/{slug}/quote', [StorefrontController::class, 'quote'])->where('slug', '[a-z0-9-]{3,40}')->name('store.quote');
    Route::post('/s/{slug}/order', [StorefrontController::class, 'order'])->where('slug', '[a-z0-9-]{3,40}')->withoutMiddleware('throttle:store')->middleware('throttle:store-order')->name('store.order');
    Route::post('/s/{slug}/referral', [StorefrontController::class, 'referral'])->where('slug', '[a-z0-9-]{3,40}')->withoutMiddleware('throttle:store')->middleware('throttle:store-referral')->name('store.referral');
    Route::get('/o/{token}', [StorefrontController::class, 'track'])->where('token', '[A-Za-z0-9]{40}')->name('store.track');
    // «تواصل مع المتجر» من صفحة الطلب، والمحادثة برابطها السري (TAS-2916)
    Route::get('/o/{token}/contact', [StoreMessageController::class, 'order'])->where('token', '[A-Za-z0-9]{40}')->name('store.order-contact');
    Route::post('/o/{token}/contact', [StoreMessageController::class, 'orderStore'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1,store-msg')->name('store.order-contact.store');
    Route::get('/c/{token}', [StoreMessageController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->name('store.conversation');
    Route::post('/c/{token}', [StoreMessageController::class, 'reply'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:30,1,store-msg-reply')->name('store.conversation.reply');
    Route::get('/c/{token}/f/{message}/{n}', [StoreMessageController::class, 'file'])->where('token', '[A-Za-z0-9]{40}')->whereNumber(['message', 'n'])->name('store.conversation.file');
    Route::get('/mo/{file}', [ModifierGroupController::class, 'image'])->where('file', '[0-9]+/[a-z0-9]{16}\.webp')->name('modifier-image');
    Route::get('/o/{token}/gift-photo', [StorefrontController::class, 'giftPhoto'])->where('token', '[A-Za-z0-9]{40}')->name('store.gift-photo');
    Route::get('/o/file/{token}', [StorefrontController::class, 'deliverable'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('store.deliverable');
    Route::post('/o/{token}/refund', [StorefrontController::class, 'refundRequest'])->where('token', '[A-Za-z0-9]{40}')->withoutMiddleware('throttle:store')->middleware('throttle:store-order')->name('store.refund');
    Route::post('/o/{token}/cancel', [StorefrontController::class, 'cancel'])->where('token', '[A-Za-z0-9]{40}')->withoutMiddleware('throttle:store')->middleware('throttle:store-order')->name('store.cancel');
    Route::post('/o/{token}/abandon', [StorefrontController::class, 'abandon'])->where('token', '[A-Za-z0-9]{40}')->withoutMiddleware('throttle:store')->middleware('throttle:store-order')->name('store.abandon');
    // تقييم المشتريات بعد اكتمال الطلب (TAS-2843)
    Route::get('/o/{token}/review', [StoreReviewController::class, 'form'])->where('token', '[A-Za-z0-9]{40}')->name('store.review');
    Route::post('/o/{token}/review', [StoreReviewController::class, 'save'])->where('token', '[A-Za-z0-9]{40}')->withoutMiddleware('throttle:store')->middleware('throttle:store-order')->name('store.review.save');
    Route::post('/o/{token}/note', [StorefrontController::class, 'addNote'])->where('token', '[A-Za-z0-9]{40}')->withoutMiddleware('throttle:store')->middleware('throttle:store-order')->name('store.note');
    Route::post('/o/{token}/items/cancel', [StorefrontController::class, 'cancelItems'])->where('token', '[A-Za-z0-9]{40}')->withoutMiddleware('throttle:store')->middleware('throttle:store-order')->name('store.cancel-items');
    // الدفع الإلكتروني للطلب (TAS-2771)
    Route::prefix('o/{token}/pay')->where(['token' => '[A-Za-z0-9]{40}', 'payment' => '[a-z0-9]{20,24}'])->controller(StorePaymentController::class)->name('store.pay')->group(function () {
        Route::get('/', 'page');
        Route::post('/', 'start')->withoutMiddleware('throttle:store')->middleware('throttle:store-order')->name('.start');
        Route::post('/card', 'card')->withoutMiddleware('throttle:store')->middleware('throttle:store-order')->name('.card');
        Route::get('/{payment}/result', 'result')->name('.result');
        Route::get('/{payment}/{outcome}', 'back')->whereIn('outcome', ['success', 'cancel', 'failure'])->name('.back');
    });
    // رابط الدفع الموحّد كما في باك إقامتك (TAS-2822)
    Route::prefix('pay/{token}')->where(['token' => '[A-Za-z0-9_-]{43}'])->controller(StorePaymentController::class)->name('store.link')->group(function () {
        Route::get('/', 'link');
        Route::post('/', 'linkStart')->withoutMiddleware('throttle:store')->middleware('throttle:store-order')->name('.start');
        Route::get('/result', 'linkResult')->name('.result');
    });
    // الرابط المختصر الذي يصل العميل (TAS-3099) يحوّل إلى صفحة الدفع الكاملة
    Route::get('/lp/{code}', [LfeenPayController::class, 'short'])->where('code', '[A-Za-z0-9]{8}')->withoutMiddleware('throttle:store')->middleware('throttle:30,1')->name('store.lfeen.short');
    // LFEEN Pay (TAS-2824): صفحة الدافع، وإرسال الرابط وإلغاؤه من صفحة الطلب
    Route::prefix('lp/{token}')->where(['token' => '[A-Za-z0-9_-]{43}'])->controller(LfeenPayController::class)->name('store.lfeen')->group(function () {
        Route::get('/', 'show');
        Route::post('/', 'start')->withoutMiddleware('throttle:store')->middleware('throttle:store-order')->name('.start');
        Route::post('/card', 'card')->withoutMiddleware('throttle:store')->middleware('throttle:store-order')->name('.card-start');
        // مسودة توصيل: العميل يحدد عنوانه وطريقة التوصيل قبل الدفع (TAS-4033)
        Route::post('/address', 'address')->withoutMiddleware('throttle:store')->middleware('throttle:30,1')->name('.address');
    });
    // رابط دفع فاتورة نقطة البيع (TAS-3003): نموذج البطاقة، والرجوع منه ومن تابي وتمارا
    Route::prefix('lp/{token}')->where(['token' => '[A-Za-z0-9_-]{43}', 'payment' => '[a-z0-9]{20,24}'])->controller(InvoicePayController::class)->name('store.lfeen')->group(function () {
        Route::get('/card/{payment}', 'card')->name('.card');
        Route::get('/result/{payment}', 'result')->name('.result');
        Route::get('/back/{payment}/{outcome}', 'back')->whereIn('outcome', ['success', 'cancel', 'failure'])->name('.back');
    });
    Route::post('/o/{token}/lfeen-pay', [LfeenPayController::class, 'send'])->where('token', '[A-Za-z0-9]{40}')->withoutMiddleware('throttle:store')->middleware('throttle:store-order')->name('store.lfeen.send');
    Route::post('/o/{token}/lfeen-pay/cancel', [LfeenPayController::class, 'cancel'])->where('token', '[A-Za-z0-9]{40}')->withoutMiddleware('throttle:store')->middleware('throttle:store-order')->name('store.lfeen.cancel');
    // بوابة دفع لفين (TAS-2851 المرحلة 3): الرجوع من صفحتها ثم «جارٍ التأكيد»، ومحاكاة صفحتها في وضع المحاكي
    Route::prefix('lfp')->controller(LfeenPaymentController::class)->name('store.lfp.')->group(function () {
        Route::get('/{payment}/pay', 'sheet')->where('payment', '[a-z0-9]{20,24}')->name('pay');
        Route::get('/{payment}/return', 'back')->where('payment', '[a-z0-9]{20,24}')->name('return');
        Route::get('/{payment}/status', 'status')->where('payment', '[a-z0-9]{20,24}')->withoutMiddleware('throttle:store')->middleware('throttle:40,1')->name('status');
        Route::get('/mock/{id}', 'mock')->where('id', 'pi_[a-z0-9]{20}')->name('mock');
        Route::get('/mock/{id}/verify', 'mockVerify')->where('id', 'pi_[a-z0-9]{20}')->name('mock.verify');
        Route::post('/mock/{id}', 'mockDecide')->where('id', 'pi_[a-z0-9]{20}')->withoutMiddleware('throttle:store')->middleware('throttle:store-order')->name('mock.decide');
    });
    Route::get('/o/sim/{id}', [StorePaymentController::class, 'simulate'])->where('id', BnplSimulator::pattern())->name('store.pay.simulate');
    Route::post('/o/sim/{id}', [StorePaymentController::class, 'decide'])->where('id', BnplSimulator::pattern())->name('store.pay.decide');
    Route::get('/o/sim/{id}/verify', [StorePaymentController::class, 'simulateVerify'])->where('id', BnplSimulator::pattern())->name('store.pay.simulate.verify');
    Route::post('/o/sim/{id}/verify', [StorePaymentController::class, 'simulateCheck'])->where('id', BnplSimulator::pattern())->name('store.pay.simulate.check');
});
Route::post('/payments/{provider}/notify/{store}', [StorePaymentController::class, 'storeNotify'])->whereIn('provider', Bnpl::keys())->wherePublicId('store')->middleware('throttle:120,1')->name('payments.bnpl.store-notify');
Route::post('/payments/{provider}/notify', [StorePaymentController::class, 'notify'])->whereIn('provider', Bnpl::keys())->middleware('throttle:120,1')->name('payments.bnpl.notify');
Route::post('/payments/lfeen/webhook', [LfeenPaymentController::class, 'webhook'])->middleware('throttle:240,1')->name('payments.lfeen.webhook');
Route::post('/payments/hyperpay/webhook/{store}', [StorePaymentController::class, 'hyperpayWebhook'])->wherePublicId('store')->middleware('throttle:120,1')->name('payments.store-webhook');

// إشعارات HyperPay (مشفّرة، بلا جلسة ولا CSRF)، والمحاكي المحلي (HYPERPAY_MODE=simulator)
Route::post('/nafath/callback', [NafathController::class, 'callback'])->middleware('throttle:120,1')->name('nafath.callback');
// إشعار identity.nafath.completed من موديول Lfeen Identity (TAS-3228)، موقّع بـ Lfeen-Signature
Route::post('/nafath/lfeen/webhook', [NafathController::class, 'lfeenWebhook'])->middleware('throttle:240,1')->name('nafath.lfeen.webhook');
Route::post('/payments/hyperpay/webhook', [BillingController::class, 'webhook'])->middleware('throttle:120,1')->name('payments.webhook');
Route::get('/payments/simulator/widget/{checkoutId}', [BillingController::class, 'simulatorWidget'])->where('checkoutId', '[A-Za-z0-9]{8,64}')->name('payments.simulator.widget');
Route::post('/payments/simulator/{checkoutId}/payment', [BillingController::class, 'simulatorPay'])->where('checkoutId', '[A-Za-z0-9]{8,64}')->middleware('throttle:30,1')->name('payments.simulator.pay');
Route::get('/payments/simulator/{checkoutId}/3ds', [BillingController::class, 'simulator3ds'])->where('checkoutId', '[A-Za-z0-9]{8,64}')->name('payments.simulator.3ds');
Route::post('/payments/simulator/{checkoutId}/3ds', [BillingController::class, 'simulator3dsDecide'])->where('checkoutId', '[A-Za-z0-9]{8,64}')->middleware('throttle:30,1')->name('payments.simulator.3ds.decide');
Route::post('/payments/simulator/{checkoutId}', [BillingController::class, 'simulatorSubmit'])->where('checkoutId', '[A-Za-z0-9]{8,64}')->middleware('throttle:30,1')->name('payments.simulator.submit');

// شعار المنشأة (أيقونة التبويب): عام بمعرّفها العام وبلا جلسة ولا كوكي، فلا يُنشئ طلبُ الأيقونة بلا دخول جلسةً ولا يُحوَّل إلى الدخول
Route::get('/brand/{establishment}/logo', [UserPreferenceController::class, 'brandLogo'])->where('establishment', '[a-z0-9]{20}')
    ->withoutMiddleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class, PreventRequestForgery::class])
    ->middleware('throttle:120,1')->name('brand.logo');

Route::post('/locale', [UserPreferenceController::class, 'locale'])->middleware('throttle:30,1')->name('locale');

// ربط المساعدات الذكية (TAS-2839): بيانات OAuth وتسجيل العميل والرموز وخادم MCP (بلا CSRF: طلبات آلية)، والموافقة لمن سجّل دخوله
Route::controller(McpOAuthController::class)->middleware('throttle:60,1')->group(function () {
    Route::get('/.well-known/oauth-protected-resource/{path?}', 'resource')->where('path', 'mcp|msp')->name('mcp.resource');
    Route::get('/.well-known/oauth-authorization-server/{path?}', 'metadata')->where('path', 'mcp|msp');
    Route::get('/.well-known/openid-configuration', 'metadata');
    Route::post('/oauth/register', 'register')->middleware('throttle:10,1')->name('mcp.oauth.register');
    Route::post('/oauth/token', 'token')->name('mcp.oauth.token');
    Route::post('/oauth/revoke', 'revoke')->name('mcp.oauth.revoke');
    Route::middleware('auth')->group(function () {
        Route::get('/oauth/authorize', 'authorize')->name('mcp.oauth.authorize');
        Route::post('/oauth/authorize', 'approve')->name('mcp.oauth.approve');
    });
});
// رابط الرفع المؤقت للمساعد الذكي (TAS-2913)
// صفحات الويب داخل تطبيق «لفين — التاجر» (TAS-3384): رابط لمرة واحدة يدخل بجلسة المستخدم ويفتح الصفحة
Route::get('/app/enter/{token}', [MerchantWebController::class, 'enter'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:30,1')->name('merchant.web-enter');
// بوابة المطورين العامة وملف OpenAPI (TAS-3371، المرحلة 6)
Route::get('/developers', [DeveloperPortalController::class, 'index'])->name('developer-portal');
Route::get('/developers/openapi.json', [DeveloperPortalController::class, 'openapi'])->middleware('throttle:60,1')->name('developer-portal.openapi');
// OAuth للتطبيقات الخارجية في الواجهة البرمجية العامة (TAS-3371، المرحلة 5): الرموز والإلغاء لخادم التطبيق (بلا CSRF)، والموافقة لمن سجّل دخوله
Route::controller(OAuthAppController::class)->prefix('oauth/apps')->name('oauth-apps.')->group(function () {
    Route::post('/token', 'token')->middleware('throttle:60,1')->name('token');
    Route::post('/revoke', 'revoke')->middleware('throttle:60,1')->name('revoke');
    Route::middleware(['auth', 'throttle:60,1'])->group(function () {
        Route::get('/authorize', 'authorize')->name('authorize');
        Route::post('/authorize', 'approve')->name('approve');
    });
});
Route::prefix('u/{token}')->where(['token' => '[A-Za-z0-9]{48}'])->controller(McpUploadController::class)->middleware('throttle:30,1')->name('mcp-upload.')->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('/', 'store')->name('store');
});
Route::post('/mcp', [McpController::class, 'handle'])->middleware('throttle:120,1')->name('mcp');
Route::get('/mcp', [McpController::class, 'stream']);
// ‎/msp مرادف لـ ‎/mcp: يُكتب كثيرًا في إعداد الموصل لأن النطاق msps (Hassan #124–#130)
Route::post('/msp', [McpController::class, 'handle'])->middleware('throttle:120,1')->name('mcp.alias');
Route::get('/msp', [McpController::class, 'stream']);

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    // ربط نسخة سطح المكتب بجلسة المتجر (TAS-3110): تفتحه النسخة المثبتة بعد الدخول، لأي مستخدم في متجر باشتراك فعّال
    Route::get('/desktop-link', [DesktopController::class, 'link'])->name('desktop-link');
    Route::post('/desktop-link', [DesktopController::class, 'activate'])->middleware('throttle:10,1')->name('desktop-link.activate');
    // تحميل التطبيق لكل مستخدم في المتجر (TAS-3273): من نقطة البيع والقائمة، والملف حسب نظام الجهاز
    Route::get('/desktop-app', [DesktopController::class, 'app'])->name('desktop-app');
    Route::get('/desktop-app/download/{platform?}', [DesktopController::class, 'get'])->whereIn('platform', ['win32', 'darwin'])->middleware('throttle:10,1')->name('desktop-app.download');

    Route::get('/settings/subscription', [SubscriptionController::class, 'show'])->name('subscription.show');
    Route::post('/settings/subscription/request', [SubscriptionController::class, 'request'])->name('subscription.request');
    Route::put('/settings/subscription/services', [SubscriptionController::class, 'services'])->name('subscription.services');
    Route::post('/settings/subscription/marketer', [SubscriptionController::class, 'marketer'])->middleware('throttle:10,1')->name('subscription.marketer');
    // «ادعُ تاجرًا» (TAS-3951): رابط الإحالة واختيار المكافأة والسجل
    Route::get('/settings/referrals', [\App\Http\Controllers\ReferralController::class, 'show'])->name('referrals.show');
    Route::put('/settings/referrals/reward', [\App\Http\Controllers\ReferralController::class, 'reward'])->name('referrals.reward');
    Route::delete('/settings/subscription/request', [SubscriptionController::class, 'cancelRequest'])->name('subscription.cancel-request');
    Route::post('/settings/subscription/cancel', [SubscriptionController::class, 'cancel'])->name('subscription.cancel');
    Route::delete('/settings/subscription/cancel', [SubscriptionController::class, 'withdrawCancel'])->name('subscription.withdraw-cancel');
    // الدفع الإلكتروني (HyperPay) والتجديد التلقائي: أسماؤها تحت subscription.* لتبقى متاحة بعد انتهاء الاشتراك
    Route::post('/settings/subscription/pay', [BillingController::class, 'pay'])->middleware('throttle:10,1')->name('subscription.pay');
    Route::get('/settings/subscription/pay/{payment}', [BillingController::class, 'checkout'])->name('subscription.checkout');
    Route::get('/settings/subscription/pay/{payment}/result', [BillingController::class, 'result'])->name('subscription.result');
    Route::get('/settings/subscription/pay/{payment}/back/{outcome}', [BillingController::class, 'back'])->whereIn('outcome', ['success', 'cancel', 'failure'])->name('subscription.back');
    Route::put('/settings/subscription/auto-renew', [BillingController::class, 'autoRenew'])->name('subscription.auto-renew');
    Route::get('/settings/subscription/invoices/{payment}', [BillingController::class, 'invoice'])->name('subscription.invoice');
    Route::delete('/settings/subscription/cards/{card}', [BillingController::class, 'removeCard'])->name('subscription.card.destroy');
    Route::post('/settings/subscription/pay-wallet', [BillingController::class, 'payWallet'])->middleware('throttle:10,1')->name('subscription.pay-wallet');
    // رصيد الخدمات (TAS-3762): متاح بعد انتهاء الاشتراك (EnsureSubscriptionActive) ليُشحن ويُجدَّد منه
    Route::get('/settings/service-wallet', [\App\Http\Controllers\ServiceWalletController::class, 'show'])->middleware('can:settings')->name('service-wallet.show');
    Route::post('/settings/service-wallet/transfer', [\App\Http\Controllers\ServiceWalletController::class, 'transfer'])->middleware('throttle:10,1')->name('service-wallet.transfer');
    Route::post('/settings/service-wallet/settings', [\App\Http\Controllers\ServiceWalletController::class, 'settings'])->name('service-wallet.settings');
    Route::post('/sales-targets', [SalesTargetController::class, 'store'])->middleware('can:settings')->name('sales-targets.store');
    // البحث في مكتبة الأيقونات بالاسم (طلب حسن #47)
    Route::get('/icons/search', IconSearchController::class)->middleware('throttle:120,1')->name('icons.search');
    Route::get('/cash', [CashMovementController::class, 'index'])->name('cash.index');
    Route::post('/cash', [CashMovementController::class, 'store'])->name('cash.store');
    Route::get('/cash/budget-check', [CashMovementController::class, 'budgetCheck'])->name('cash.budget-check');
    Route::post('/payment-attachments', [PaymentAttachmentController::class, 'store'])->middleware('throttle:60,1')->name('payment-attachments.store');
    Route::get('/payment-attachments/{paymentAttachment}', [PaymentAttachmentController::class, 'show'])->name('payment-attachments.show');
    Route::get('/order-files/{token}', [OrderFileController::class, 'show'])->where('token', '[A-Za-z0-9]{20,40}')->middleware('signed')->name('online-orders.file');
    Route::post('/terminals/{terminal}/charge', TerminalChargeController::class)->name('terminals.charge');
    Route::post('/terminals/{terminal:id}/bridge', [TerminalBridgeController::class, 'start'])->middleware('throttle:60,1')->name('terminals.bridge.start');
    Route::post('/terminal-transactions/{uuid}/result', [TerminalBridgeController::class, 'result'])->whereUuid('uuid')->name('terminals.bridge.result');
    Route::get('/terminal-transactions/{uuid}', [TerminalBridgeController::class, 'status'])->whereUuid('uuid')->name('terminals.bridge.status');
    Route::post('/terminal-transactions/{uuid}/cancel', [TerminalBridgeController::class, 'cancel'])->whereUuid('uuid')->name('terminals.bridge.cancel');
    Route::get('/products', [ProductController::class, 'index'])->name('products');
    // المواد الخام (طلب حسن 27/12): الأصناف المخزنية غير المعروضة للبيع في صفحة مستقلة بالنافذة والفلاتر نفسها
    Route::get('/materials', [ProductController::class, 'index'])->name('products.materials');
    // نافذة «خامة» بحقول الخامة وحدها
    Route::post('/materials', [RawMaterialController::class, 'store'])->name('products.materials.store');
    Route::put('/materials/{product}', [RawMaterialController::class, 'update'])->name('products.materials.update');
    Route::get('/products/stock-options', [ProductController::class, 'stockOptions'])->name('products.stock-options');
    Route::get('/products/relation-options', [ProductController::class, 'relationOptions'])->name('products.relation-options');
    Route::get('/products/{product}/relations', [ProductController::class, 'relations'])->name('products.relations');
    Route::post('/products', [ProductController::class, 'store'])->name('products.store');
    // مكتبة المنتجات الجاهزة في صفحة مستقلة (طلب حسن 21/12 #28)
    Route::get('/library', [ProductLibraryController::class, 'index'])->name('products.library');
    Route::get('/library/search', [ProductLibraryController::class, 'search'])->middleware('throttle:120,1')->name('products.library.search');
    Route::post('/library/items/{item}', [ProductLibraryController::class, 'adopt'])->middleware('throttle:60,1')->name('products.library.adopt');
    Route::post('/library/{library}/toggle', [ProductLibraryController::class, 'toggle'])->name('products.library.toggle');
    // أدوات صفحة المنتجات (TAS-3752): التعديل الجماعي، والتكرار، وقنوات العرض، وتتبع المنتج
    // تعديل الأسعار جماعيًا بمعاينة وجدول (TAS-3758)
    Route::get('/products/bulk/pricing', [ProductPricingController::class, 'index'])->name('products.pricing');
    Route::post('/products/bulk/pricing/preview', [ProductPricingController::class, 'preview'])->middleware('throttle:60,1')->name('products.pricing.preview');
    Route::put('/products/bulk/pricing', [ProductPricingController::class, 'save'])->middleware('throttle:30,1')->name('products.pricing.save');
    Route::post('/products/bulk', [ProductToolsController::class, 'bulk'])->middleware('throttle:30,1')->name('products.bulk');
    Route::post('/products/{product}/duplicate', [ProductToolsController::class, 'duplicate'])->middleware('throttle:30,1')->name('products.duplicate');
    Route::put('/products/{product}/channels', [ProductToolsController::class, 'channels'])->name('products.channels');
    Route::get('/products/{product}/track', [ProductToolsController::class, 'track'])->wherePublicId('product')->name('products.track');
    Route::post('/products/quick', [ProductController::class, 'quick'])->middleware('throttle:30,1')->name('products.quick');
    // «بانتظار الإتاحة» (TAS-3409)
    Route::get('/products/waitlist', [ProductWaitlistController::class, 'index'])->name('products.waitlist');
    Route::post('/products/waitlist/{product}/available', [ProductWaitlistController::class, 'available'])->whereNumber('product')->name('products.waitlist.available');
    Route::get('/products/{product}', [ProductController::class, 'show'])->wherePublicId('product')->name('products.show');
    Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
    Route::put('/products/{product}/stock', [ProductController::class, 'adjust'])->name('products.adjust');
    Route::post('/products/{product}/image', [ProductController::class, 'uploadImage'])->name('products.image.upload');
    Route::delete('/products/{product}/image', [ProductController::class, 'removeImage'])->name('products.image.remove');
    Route::post('/products/{product}/gallery', [ProductController::class, 'addGalleryImage'])->name('products.gallery.store');
    Route::put('/products/{product}/gallery', [ProductController::class, 'orderGallery'])->name('products.gallery.order');
    Route::delete('/products/{product}/gallery/{file}', [ProductController::class, 'removeGalleryImage'])->where('file', '[0-9]+-[a-z0-9]{10}\.webp')->name('products.gallery.destroy');
    Route::post('/products/{product}/video', [ProductController::class, 'storeVideo'])->middleware('throttle:20,1')->name('products.video.store');
    Route::delete('/products/{product}/video', [ProductController::class, 'removeVideo'])->name('products.video.destroy');
    Route::get('/products/{product}/order-form', [ProductOrderFormController::class, 'show'])->name('products.order-form');
    Route::put('/products/{product}/order-form', [ProductOrderFormController::class, 'update'])->name('products.order-form.update');
    Route::get('/products/{product}/variants', [ProductVariantController::class, 'show'])->name('products.variants');
    Route::put('/products/{product}/variants/options', [ProductVariantController::class, 'options'])->name('products.variants.options');
    Route::put('/products/{product}/variants', [ProductVariantController::class, 'update'])->name('products.variants.update');
    Route::put('/products/{product}/variants/size-guide', [ProductVariantController::class, 'sizeGuide'])->name('products.variants.size-guide');
    Route::put('/products/{product}/variants/image-option', [ProductVariantController::class, 'imageOption'])->name('products.variants.image-option');
    Route::post('/products/{product}/variants/images', [ProductVariantController::class, 'addImage'])->name('products.variants.images.store');
    Route::put('/products/{product}/variants/images/order', [ProductVariantController::class, 'orderImages'])->name('products.variants.images.order');
    Route::delete('/products/{product}/variants/images/{file}', [ProductVariantController::class, 'removeImage'])->where('file', '[0-9]+-[a-z0-9]{10}\.webp')->name('products.variants.images.destroy');
    Route::post('/categories', [ProductController::class, 'storeCategory'])->name('categories.store');
    Route::put('/categories/{category}', [ProductController::class, 'updateCategory'])->name('categories.update');
    Route::delete('/categories/unused', [ProductController::class, 'destroyUnusedCategories'])->name('categories.destroy-unused');
    Route::delete('/categories/{category}', [ProductController::class, 'destroyCategory'])->name('categories.destroy');

    // الأعمدة المخفية في جداول القوائم (لكل مستخدم)
    Route::post('/me/table-columns', [UserPreferenceController::class, 'columns'])->middleware('throttle:60,1')->name('me.table-columns');
    // معالج ترحيب التاجر وقائمة «ابدأ هنا» (TAS-2976): للمالك فقط
    Route::controller(OnboardingController::class)->prefix('getting-started')->name('onboarding')->group(function () {
        Route::post('/products', 'products')->name('.products');
        Route::post('/hide', 'hide')->name('.hide');
        Route::post('/{step}/skip', 'skip')->whereAlpha('step')->name('.skip');
        Route::get('/{step?}', 'show')->whereAlpha('step')->name('');
    });
    // تفضيلات المستخدم (TAS-2768): الصفحة، والحفظ السريع من أزرار الرأس
    Route::get('/preferences', [UserPreferenceController::class, 'show'])->name('preferences');
    Route::put('/preferences', [UserPreferenceController::class, 'update'])->name('preferences.update');
    Route::post('/me/preferences', [UserPreferenceController::class, 'patch'])->middleware('throttle:60,1')->name('me.preferences');
    // محتوى لوحة «تحتاج مساعدة؟» العائمة (TAS-3634): كل قسم فيها يتبع صلاحيات المستخدم وقائمته
    Route::get('/me/help', HelpPanelController::class)->middleware('throttle:60,1')->name('me.help');
    // منبّه الطلب الجديد (TAS-3945): ما ينتظر الموظف في قنوات بطاقته
    Route::get('/me/order-alarm', OrderAlarmController::class)->middleware('throttle:60,1')->name('me.order-alarm');
    // صندوق الدعم في النافذة نفسها (TAS-3767): المحادثة الفورية مع دعم لفين، ومساعد لفين، والأخبار، وعدّادات الزر
    Route::controller(SupportBoxController::class)->prefix('me/help')->name('me.help.')->group(function () {
        Route::get('/chat', 'chat')->middleware('throttle:120,1')->name('chat');
        Route::post('/chat', 'send')->middleware('throttle:30,1')->name('chat.send');
        Route::get('/poll', 'poll')->middleware('throttle:30,1')->name('poll');
        Route::post('/ask', 'ask')->middleware('throttle:30,1')->name('ask');
        Route::post('/handoff', 'handoff')->middleware('throttle:10,1')->name('handoff');
        Route::post('/news/read', 'readNews')->middleware('throttle:30,1')->name('news.read');
        Route::get('/news/{news:id}/image', 'newsImage')->name('news.image');
    });
    // «حسابي» (TAS-3051): البريد والجوال برمز تحقق، وكلمة المرور بالحالية، والخروج من الأجهزة الأخرى، وسجل التغييرات
    Route::controller(AccountController::class)->prefix('me/account')->name('me.account')->group(function () {
        Route::get('/', 'show')->name('');
        Route::post('/password', 'password')->middleware('throttle:10,1,account-pass')->name('.password');
        Route::post('/sessions', 'logoutOthers')->middleware('throttle:10,1,account-pass')->name('.logout-others');
        Route::post('/sessions/{key}/end', 'endSession')->middleware('throttle:20,1')->name('.end-session');
        Route::post('/apps/{session}/end', 'endApp')->wherePublicId('session')->middleware('throttle:20,1')->name('.end-app');
        Route::post('/verify-email', 'sendVerification')->middleware('throttle:3,1,account-verify')->name('.verification');
        // بطاقة الموظف في المحفظة (TAS-3938)
        Route::get('/wallet/{platform}', 'wallet')->whereIn('platform', ['apple', 'google'])->middleware('throttle:10,1')->name('.wallet');
        Route::post('/wallet/channels', 'walletChannels')->middleware('throttle:20,1')->name('.wallet.channels');
        Route::post('/{field}', 'request')->whereIn('field', ['email', 'phone'])->middleware('throttle:6,1,account-code')->name('.request');
        Route::post('/{field}/resend', 'resend')->whereIn('field', ['email', 'phone'])->middleware('throttle:6,1,account-code')->name('.resend');
        Route::post('/{field}/confirm', 'confirm')->whereIn('field', ['email', 'phone'])->middleware('throttle:10,1,account-confirm')->name('.confirm');
        Route::post('/{field}/cancel', 'cancel')->whereIn('field', ['email', 'phone'])->name('.cancel');
    });
    // مفاتيح المرور (TAS-3783): الإضافة والتسمية، والحذف بكلمة المرور الحالية
    Route::controller(\App\Http\Controllers\Auth\PasskeyController::class)->prefix('me/account/passkeys')->name('me.passkeys')->group(function () {
        Route::post('/options', 'options')->middleware('throttle:20,1,passkey-options')->name('.options');
        Route::post('/', 'store')->middleware('throttle:10,1,passkey-register')->name('.store');
        Route::put('/{passkey}', 'update')->wherePublicId('passkey')->middleware('throttle:20,1')->name('.update');
        Route::post('/{passkey}/remove', 'destroy')->wherePublicId('passkey')->middleware('throttle:10,1,account-pass')->name('.destroy');
    });
    // التحقق بخطوتين (TAS-3101)
    Route::controller(TwoFactorSettingsController::class)->prefix('me/account/two-factor')->name('me.two-factor')->group(function () {
        Route::post('/', 'method')->defaults('guard', 'web')->middleware('throttle:10,1,account-pass')->name('');
        Route::post('/totp', 'totpStart')->defaults('guard', 'web')->name('.totp');
        Route::post('/totp/confirm', 'totpConfirm')->defaults('guard', 'web')->middleware('throttle:10,1,account-totp')->name('.totp.confirm');
        Route::post('/totp/cancel', 'totpCancel')->defaults('guard', 'web')->name('.totp.cancel');
        Route::post('/recovery', 'recovery')->defaults('guard', 'web')->middleware('throttle:10,1,account-pass')->name('.recovery');
        Route::post('/devices/forget', 'forgetDevices')->defaults('guard', 'web')->name('.devices');
    });

    Route::controller(DataImportController::class)->prefix('imports')->name('imports.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/template/{type}.{format}', 'template')->name('template');
        Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
        Route::get('/{import}', 'show')->name('show');
        Route::put('/{import}', 'update')->name('update');
        Route::post('/{import}/run', 'run')->name('run');
        Route::delete('/{import}', 'destroy')->name('destroy');
        Route::get('/{import}/errors', 'errors')->name('errors');
    });

    Route::get('/parties', [PartyController::class, 'index'])->name('parties');
    Route::get('/customers', [PartyController::class, 'customers'])->name('customers');
    Route::get('/suppliers', [PartyController::class, 'suppliers'])->name('suppliers');
    Route::post('/parties', [PartyController::class, 'store'])->name('parties.store');
    Route::post('/parties/by-vat', [PartyController::class, 'byVat'])->middleware('throttle:30,1')->name('parties.by-vat');
    Route::post('/parties/quick', [PartyController::class, 'quick'])->middleware('throttle:30,1')->name('parties.quick');
    Route::get('/parties/address-lookup', [PartyController::class, 'addressLookup'])->middleware('throttle:60,1')->name('parties.address-lookup');
    Route::get('/parties/{party:id}/quick', [PartyController::class, 'quickShow'])->name('parties.quick.show');
    Route::put('/parties/{party:id}/quick', [PartyController::class, 'quickUpdate'])->middleware('throttle:30,1')->name('parties.quick.update');
    Route::get('/parties/{party}', [PartyController::class, 'show'])->name('parties.show');
    Route::get('/parties/{party}/photo', [PartyController::class, 'photo'])->name('parties.photo');
    Route::post('/parties/{party}/birthday-greeted', [PartyController::class, 'birthdayGreeted'])->name('parties.birthday-greeted');
    Route::put('/customers/birthday-message', [PartyController::class, 'birthdayMessage'])->name('customers.birthday-message');
    Route::put('/parties/{party}', [PartyController::class, 'update'])->name('parties.update');
    Route::get('/parties/{party}/wallet-card', [WalletController::class, 'partyCard'])->name('parties.wallet-card');
    Route::post('/parties/{party}/statement-link', [PartyController::class, 'shareStatement'])->name('parties.statement-link');
    Route::delete('/parties/{party}/statement-link', [PartyController::class, 'revokeStatement'])->name('parties.statement-link.revoke');
    Route::post('/parties/{party}/addresses', [PartyAddressController::class, 'store'])->name('parties.addresses.store');
    Route::put('/parties/{party}/addresses/{address}', [PartyAddressController::class, 'update'])->name('parties.addresses.update');
    Route::delete('/parties/{party}/addresses/{address}', [PartyAddressController::class, 'destroy'])->name('parties.addresses.destroy');
    Route::post('/parties/{party}/payment-methods', [PartyPaymentMethodController::class, 'store'])->name('parties.payment-methods.store');
    Route::put('/parties/{party}/payment-methods/{method}', [PartyPaymentMethodController::class, 'update'])->name('parties.payment-methods.update');
    Route::delete('/parties/{party}/payment-methods/{method}', [PartyPaymentMethodController::class, 'destroy'])->name('parties.payment-methods.destroy');
    Route::post('/parties/{party}/payments', [PartyController::class, 'payment'])->name('parties.payment');
    Route::get('/vouchers', [PartyVoucherController::class, 'index'])->name('vouchers.index');
    Route::post('/vouchers', [PartyVoucherController::class, 'store'])->name('vouchers.store');
    Route::get('/vouchers/open-docs/{party:id}', [PartyVoucherController::class, 'openDocs'])->name('vouchers.open-docs');
    Route::get('/vouchers/{voucher}', [PartyVoucherController::class, 'show'])->name('vouchers.show');
    Route::post('/vouchers/{voucher}/cancel', [PartyVoucherController::class, 'cancel'])->name('vouchers.cancel');
    Route::get('/cheques', [ChequeController::class, 'index'])->name('cheques.index');
    Route::post('/cheques/books', [ChequeController::class, 'storeBook'])->name('cheques.books.store');
    Route::post('/cheques/books/{book}/toggle', [ChequeController::class, 'toggleBook'])->name('cheques.books.toggle');
    Route::post('/cheques/receive', [ChequeController::class, 'receive'])->name('cheques.receive');
    Route::get('/cheques/{cheque}/print', [ChequeController::class, 'print'])->name('cheques.print');
    Route::post('/cheques/{cheque}/collect', [ChequeController::class, 'collect'])->name('cheques.collect');
    Route::post('/cheques/{cheque}/represent', [ChequeController::class, 'represent'])->name('cheques.represent');
    Route::post('/cheques/{cheque}/bounce', [ChequeController::class, 'bounce'])->name('cheques.bounce');
    Route::post('/parties/{party}/loyalty', [LoyaltyController::class, 'adjust'])->name('parties.loyalty');
    Route::post('/parties/{party}/cashback', [CashbackController::class, 'adjust'])->name('parties.cashback');

    Route::get('/pos', [PosController::class, 'index'])->name('pos');
    Route::post('/pos/sale', [PosController::class, 'store'])->name('pos.store');
    // القفل التلقائي بعد الخمول (TAS-3280)
    Route::post('/pos/lock', [PosLockController::class, 'lock'])->name('pos.lock');
    Route::post('/pos/unlock', [PosLockController::class, 'unlock'])->middleware('throttle:20,1')->name('pos.unlock');
    // الأصناف المثبتة في شريط «الأكثر استخدامًا» (TAS-3111)
    Route::put('/pos/favorites', [PosController::class, 'favorites'])->middleware(['can:settings', 'throttle:30,1'])->name('pos-favorites.update');
    Route::get('/pos/pay-links', [PosController::class, 'payLinks'])->name('pos.pay-links.index');
    Route::get('/pos/pay-links/{payRequest}', [PosController::class, 'payLinkStatus'])->name('pos.pay-links.show');
    Route::post('/pos/pay-links/{payRequest}/send', [PosController::class, 'payLinkSend'])->middleware('throttle:20,1')->name('pos.pay-links.send');
    Route::post('/pos/pay-links/{payRequest}/cancel', [PosController::class, 'payLinkCancel'])->name('pos.pay-links.cancel');
    Route::post('/pos/pay-links/{payRequest}/resume', [PosController::class, 'payLinkResume'])->name('pos.pay-links.resume');
    Route::post('/pos/pay-links/{payRequest}/discard', [PosController::class, 'payLinkDiscard'])->name('pos.pay-links.discard');
    Route::post('/pos/pay-links/{payRequest}/expiry', [PosController::class, 'payLinkExpiry'])->middleware('throttle:20,1')->name('pos.pay-links.expiry');
    Route::post('/pos/orders/{quotation}/invoice', [PosOrderController::class, 'invoice'])->middleware('throttle:60,1')->name('pos.orders.invoice');
    Route::post('/pos/preorders', [PurchaseRequestController::class, 'pos'])->middleware('throttle:30,1')->name('pos.preorders.store');
    Route::post('/pos/approve', [PosController::class, 'approve'])->name('pos.approve');
    Route::post('/pos/below-cost', [PosController::class, 'belowCost'])->middleware('throttle:240,1')->name('pos.below-cost');
    Route::post('/pos/cash', [PosController::class, 'cash'])->middleware('throttle:30,1')->name('pos.cash');
    Route::post('/pos/voids', [PosController::class, 'voids'])->middleware('throttle:60,1')->name('pos.voids');
    Route::get('/pos/display', [PosController::class, 'display'])->name('pos.display');
    // ربط شاشة عميل على جهاز آخر برمز QR ورقم يختاره الكاشير
    Route::get('/pos/screens', [CustomerScreenController::class, 'index'])->name('pos.screens');
    Route::post('/pos/screens', [CustomerScreenController::class, 'create'])->middleware('throttle:20,1')->name('pos.screens.create');
    Route::get('/pos/screens/{pairing}', [CustomerScreenController::class, 'show'])->name('pos.screens.show');
    Route::post('/pos/screens/claim', [CustomerScreenController::class, 'claim'])->middleware('throttle:20,1')->name('pos.screens.claim');
    Route::post('/pos/screens/{pairing}/confirm', [CustomerScreenController::class, 'confirm'])->middleware('throttle:20,1')->name('pos.screens.confirm');
    Route::delete('/pos/screens/{pairing}', [CustomerScreenController::class, 'destroy'])->name('pos.screens.destroy');
    Route::post('/pos/screens-push', [CustomerScreenController::class, 'push'])->middleware('throttle:240,1')->name('pos.screens.push');
    Route::get('/pos/promo-code', [PosController::class, 'promoCode'])->middleware('throttle:30,1')->name('pos.promo-code');
    Route::get('/pos/signups', [PosController::class, 'signups'])->name('pos.signups');
    Route::get('/pos/goal', [PosController::class, 'goal'])->name('pos.goal');
    Route::get('/pos/availability/{product:id}', [PosController::class, 'availability'])->name('pos.availability');
    Route::post('/pos/{register}/library/{item}', [PosController::class, 'libraryProduct'])->middleware('throttle:60,1')->name('pos.library');
    Route::post('/pos/{register}/products', [PosController::class, 'quickProduct'])->middleware('throttle:30,1')->name('pos.products.quick');
    Route::get('/pos/ping', [PosController::class, 'ping'])->name('pos.ping');
    Route::post('/pos/{register}/offline-numbers', [PosController::class, 'offlineNumbers'])->middleware('throttle:30,1')->name('pos.offline-numbers');
    // إعداد الأجهزة على هذا الجهاز (TAS-3383): عند أول فتح لنقطة البيع ومن قائمتها، وصفحة اختبار الطابعة لمن يبيع
    Route::get('/pos/devices', [DeviceSetupController::class, 'index'])->name('pos.devices');
    Route::get('/pos/devices/test/{printer}', [DeviceSetupController::class, 'test'])->wherePublicId('printer')->name('pos.devices.test');
    // موقع التوصيل من الخريطة داخل تطبيق الموظف (TAS-3695): الخريطة نفسها في نقطة البيع، والنتيجة تُرسل إلى التطبيق
    Route::get('/pos/map-pick', [PosController::class, 'mapPick'])->name('pos.map-pick');
    Route::get('/pos/parties/{party:id}/addresses', [PosController::class, 'addresses'])->name('pos.addresses');
    Route::post('/pos/parties/{party:id}/addresses', [PosController::class, 'addressStore'])->middleware('throttle:30,1')->name('pos.addresses.store');
    // وضع المطعم: طلبات الطاولات والسفري والتوصيل من نقطة البيع، وتذكرة المطبخ، وشاشة المطبخ
    Route::controller(RestaurantController::class)->prefix('restaurant')->name('restaurant.')->group(function () {
        Route::get('/orders', 'orders')->name('orders');
        Route::post('/orders', 'store')->middleware('throttle:120,1')->name('orders.store');
        Route::put('/orders/{order}', 'update')->middleware('throttle:120,1')->name('orders.update');
        Route::post('/orders/{order}/cancel', 'cancel')->name('orders.cancel');
        Route::post('/orders/{order}/deliver', 'deliver')->name('orders.deliver');
        Route::get('/orders/{order}/bill', 'bill')->name('orders.bill');
        Route::get('/orders/{order}/pager', 'pager')->name('orders.pager');
        Route::post('/sold-out', 'soldOut')->name('sold-out');
        Route::post('/requests/{tableRequest}/accept', 'acceptRequest')->wherePublicId('tableRequest')->name('requests.accept');
        Route::post('/requests/{tableRequest}/reject', 'rejectRequest')->wherePublicId('tableRequest')->name('requests.reject');
        // تعديل الطلبات المجدولة من المنيو (TAS-3403)
        Route::get('/requests/{tableRequest}/change', 'changeForm')->wherePublicId('tableRequest')->name('requests.change.form');
        Route::post('/requests/{tableRequest}/change', 'proposeChange')->wherePublicId('tableRequest')->middleware('throttle:30,1')->name('requests.change');
        Route::post('/changes/{change}/{action}', 'decideChange')->whereNumber('change')->whereIn('action', ['accept', 'reject', 'cancel'])->name('changes.decide');
        Route::get('/tickets/{ticket}/print', 'ticket')->name('tickets.print');
    });
    // ملصقات الطلب (TAS-3948): ملصق لكل كوب وعلبة بترقيم «1 من 4» وباركود الطلب
    Route::controller(OrderLabelController::class)->name('order-labels.')->group(function () {
        Route::get('/restaurant/orders/{order}/labels', 'order')->name('order');
        Route::get('/restaurant/tickets/{ticket}/labels', 'ticket')->name('ticket');
        Route::get('/invoices/{invoice}/labels', 'invoice')->name('invoice');
        Route::get('/online-orders/{order}/labels', 'online')->wherePublicId('order')->name('online');
    });
    // طلبات تطبيقات التوصيل (TAS-3065): شاشة واحدة لكل المنصات في الفرع
    Route::controller(DeliveryOrderController::class)->prefix('restaurant/delivery')->name('restaurant.delivery.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/feed', 'feed')->name('feed');
        Route::post('/pause', 'pause')->name('pause');
        Route::post('/{order}/accept', 'accept')->wherePublicId('order')->name('accept');
        Route::post('/{order}/reject', 'reject')->wherePublicId('order')->name('reject');
        Route::post('/{order}/ready', 'ready')->wherePublicId('order')->name('ready');
        Route::post('/{order}/complete', 'complete')->wherePublicId('order')->name('complete');
        Route::post('/{order}/cancel', 'cancel')->wherePublicId('order')->name('cancel');
        Route::post('/{order}/link', 'link')->wherePublicId('order')->name('link');
    });
    Route::controller(KitchenController::class)->prefix('kitchen')->name('kitchen.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/feed', 'feed')->name('feed');
        Route::post('/tickets/{ticket}', 'update')->name('tickets.update');
        Route::post('/tickets/{ticket}/cancel', 'cancelOrder')->name('tickets.cancel');
        Route::post('/stale/close', 'closeStale')->name('stale.close');
        Route::post('/scan', 'scan')->middleware('throttle:120,1')->name('scan');
        Route::post('/sold-out', 'soldOut')->name('sold-out');
    });
    Route::get('/pos/invoices', [PosController::class, 'invoices'])->name('pos.invoices');
    Route::get('/pos/returns/lookup', [PosReturnController::class, 'lookup'])->name('pos.returns.lookup');
    Route::post('/pos/returns', [PosReturnController::class, 'store'])->name('pos.returns.store');
    Route::post('/pos/returns/{invoice}/tap', [TerminalBridgeController::class, 'refund'])->middleware('throttle:30,1')->name('pos.returns.tap');

    // البريد (TAS-2689): الوارد والمرسل وسلاسل الرد، وإرسال المستندات من بريد المنشأة أو الفرع
    Route::controller(MailController::class)->group(function () {
        Route::get('/mail', 'index')->name('mail.index');
        Route::get('/mail/{message}', 'show')->wherePublicId('message')->name('mail.show');
        Route::post('/mail/{message}/reply', 'reply')->wherePublicId('message')->middleware('throttle:30,1')->name('mail.reply');
        Route::post('/mail/{message}/retry', 'retry')->wherePublicId('message')->name('mail.retry');
        Route::get('/mail/{message}/files/{n}', 'file')->wherePublicId('message')->whereNumber('n')->name('mail.file');
        Route::post('/invoices/{invoice}/email', 'invoice')->middleware('throttle:30,1')->name('invoices.email');
        Route::post('/quotations/{quotation}/email', 'quotation')->middleware(['can:quote', 'throttle:30,1'])->name('quotations.email');
        Route::post('/purchase-orders/{purchaseOrder}/email', 'purchaseOrder')->middleware(['can:purchase', 'throttle:30,1'])->name('purchase-orders.email');
        Route::post('/parties/{party}/email', 'statement')->middleware('throttle:30,1')->name('parties.email');
    });

    // المراسلة (TAS-2916): صندوق رسائل العملاء (إضافة messages) وتذاكر دعم المنصة
    Route::controller(InboxController::class)->prefix('inbox')->name('inbox.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
        Route::put('/settings', 'settings')->name('settings');
        Route::post('/templates', 'templateStore')->name('templates.store');
        Route::put('/templates/{template}', 'templateUpdate')->wherePublicId('template')->name('templates.update');
        Route::delete('/templates/{template}', 'templateDestroy')->wherePublicId('template')->name('templates.destroy');
        Route::get('/{conversation}', 'show')->wherePublicId('conversation')->name('show');
        Route::post('/{conversation}/reply', 'reply')->wherePublicId('conversation')->middleware('throttle:60,1')->name('reply');
        Route::post('/{conversation}/assign', 'assign')->wherePublicId('conversation')->name('assign');
        Route::post('/{conversation}/close', 'close')->wherePublicId('conversation')->name('close');
        Route::post('/{conversation}/reopen', 'reopen')->wherePublicId('conversation')->name('reopen');
        Route::get('/{conversation}/files/{message}/{n}', 'file')->wherePublicId('conversation')->whereNumber(['message', 'n'])->name('file');
    });
    Route::controller(SupportController::class)->prefix('support')->name('support.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
        Route::get('/{conversation}', 'show')->wherePublicId('conversation')->name('show');
        Route::post('/{conversation}/reply', 'reply')->wherePublicId('conversation')->middleware('throttle:30,1')->name('reply');
        Route::post('/{conversation}/close', 'close')->wherePublicId('conversation')->name('close');
        Route::get('/{conversation}/files/{message}/{n}', 'file')->wherePublicId('conversation')->whereNumber(['message', 'n'])->name('file');
    });

    Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::get('/invoices/{invoice}/print', [InvoiceController::class, 'print'])->name('invoices.print');
    Route::post('/invoices/{invoice}/reprinted', [InvoiceController::class, 'reprinted'])->name('invoices.reprinted');
    Route::post('/invoices/{invoice}/free-items', [InvoiceController::class, 'freeItems'])->middleware(['can:free-items', 'throttle:60,1'])->name('invoices.free-items');
    Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::get('/invoices/{invoice}/release-slip', [InvoiceController::class, 'releaseSlip'])->name('invoices.release-slip');
    Route::post('/invoices/{invoice}/release-slip/deliver', [InvoiceController::class, 'deliverRelease'])->name('invoices.release-deliver');
    // سند استلام العميل (TAS-2757)
    Route::post('/invoices/{invoice}/receipt', [DeliveryReceiptController::class, 'store'])->name('invoices.receipt.store');
    Route::get('/invoices/{invoice}/receipt', [DeliveryReceiptController::class, 'print'])->name('invoices.receipt');
    Route::get('/invoices/{invoice}/receipt/sign', [DeliveryReceiptController::class, 'sign'])->name('invoices.receipt.sign');
    Route::post('/invoices/{invoice}/receipt/sign', [DeliveryReceiptController::class, 'saveSign'])->middleware('throttle:30,1')->name('invoices.receipt.save');
    Route::post('/invoices/{invoice}/receipt/reset', [DeliveryReceiptController::class, 'reset'])->name('invoices.receipt.reset');
    Route::get('/invoices/{invoice}/receipt/file/{kind}', [DeliveryReceiptController::class, 'file'])->whereIn('kind', ['signature', 'photo'])->name('invoices.receipt.file');
    Route::get('/invoices/{invoice}/zatca.xml', [ZatcaController::class, 'xml'])->name('invoices.zatca-xml');
    Route::post('/invoices/{invoice}/zatca/resubmit', [ZatcaController::class, 'resubmit'])->name('invoices.zatca-resubmit');
    Route::post('/invoices/{invoice}/returns', [InvoiceController::class, 'storeReturn'])->name('invoices.returns');

    Route::get('/my-notifications/{id}', function (Request $request, string $id) {
        $n = $request->user()->notifications()->findOrFail($id);
        $n->markAsRead();

        return redirect(match ($n->data['ref_type'] ?? null) {
            'purchase_request' => route('purchase-requests.show', PurchaseRequest::findOrFail($n->data['ref_id'])),
            'transfer_request' => route('transfer-requests.show', TransferRequest::findOrFail($n->data['ref_id'])),
            'invoice_request' => route('invoice-requests.index'),
            'smart_reorder' => route('smart-reorder.index'),
            'ledger_audit' => route('accounting.home'),
            'subscription' => route('subscription.show'),
            'addon' => route('addons.index'),
            'service_wallet' => route('service-wallet.show'),
            'legal' => route('structure').'#legal',
            'payout_account' => route('structure').'#payout-account',
            'conversation' => ($cv = Conversation::find($n->data['ref_id'])) && $cv->establishment_id === $request->user()->establishment_id ? route('inbox.show', $cv) : route('inbox.index'),
            'support' => ($cv = Conversation::find($n->data['ref_id'])) && $cv->establishment_id === $request->user()->establishment_id ? route('support.show', $cv) : route('support.index'),
            'shipping' => route('shipping.index'),
            // رد جديد على موضوع يتابعه في مجتمع التجار (TAS-3768)
            'community_reply' => ($tp = \App\Models\CommunityTopic::find($n->data['ref_id'])) ? \App\Services\Community::topicUrl($tp) : route('community.home'),
            'store_payments' => ($st = OnlineStore::find($n->data['ref_id'])) && $st->establishment_id === $request->user()->establishment_id ? route('online-stores.payments', $st) : route('dashboard'),
            // طلب المنيو و«الطلب جاهز» (BUG-3557): نقطة البيع على صندوق فرع الطلب (المفتوح أولًا) ونافذة الطاولات والطلبات مفتوحة
            'table_request', 'restaurant_order' => PosController::restaurantUrl($request->user(), $n->data['ref_type'], (int) ($n->data['ref_id'] ?? 0)),
            default => route('dashboard'),
        });
    })->whereUuid('id')->name('my-notifications.open');
    Route::post('/my-notifications/read-all', function (Request $request) {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    })->name('my-notifications.read-all');
    // البطاقات الحية في لوحة التحكم (TAS-3769): زر التحديث يجلب البطاقة وحدها
    Route::get('/dashboard/live/{card}', [App\Http\Controllers\DashboardController::class, 'live'])->whereIn('card', App\Services\StoreLiveCards::CARDS)->middleware(['can:sell', 'throttle:60,1'])->name('dashboard.live');
    Route::prefix('online-orders')->name('online-orders.')->middleware('can:sell')->controller(OnlineOrderController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/new', 'create')->name('create');
        Route::post('/', 'manualStore')->name('store');
        Route::post('/manual/preview', 'manualPreview')->middleware('throttle:120,1')->name('manual.preview');
        Route::get('/{order}', 'show')->wherePublicId('order')->name('show');
        Route::post('/{order}/invoice', 'invoice')->wherePublicId('order')->name('invoice');
        Route::post('/{order}/pay-draft', 'payDraft')->wherePublicId('order')->name('pay-draft');
        Route::post('/{order}/refunds/{refund}/{decision}', 'refundDecide')->wherePublicId('order')->whereNumber('refund')->whereIn('decision', ['approve', 'reject'])->name('refunds.decide');
        Route::post('/{order}/deliverables', 'deliverableStore')->wherePublicId('order')->name('deliverables.store');
        Route::delete('/{order}/deliverables/{deliverable}', 'deliverableDestroy')->wherePublicId('order')->whereNumber('deliverable')->name('deliverables.destroy');
        Route::post('/{order}/{action}', 'action')->wherePublicId('order')->whereIn('action', ['accept', 'ready', 'dispatch', 'assign', 'deliver', 'complete', 'cancel', 'relocate', 'ship', 'track', 'cancel-shipment'])->name('action');
        Route::get('/{order}/shipping-label', 'label')->wherePublicId('order')->name('shipping-label');
        Route::get('/{order}/pick-list', 'pickList')->wherePublicId('order')->name('pick-list');
        Route::get('/{order}/shipping-quotes', 'quotes')->wherePublicId('order')->name('shipping-quotes');
        Route::post('/{order}/lfeen-pay', [LfeenPayController::class, 'merchantSend'])->wherePublicId('order')->name('lfeen-pay');
        Route::post('/{order}/lfeen-pay/{payRequest}/cancel', [LfeenPayController::class, 'merchantCancel'])->wherePublicId('order')->whereNumber('payRequest')->name('lfeen-pay.cancel');
        Route::get('/drivers', 'drivers')->name('drivers');
        Route::post('/preorders/{product}/arrive', 'arrive')->wherePublicId('product')->name('preorders.arrive');
        Route::post('/drivers/{driver}/settle', 'settle')->wherePublicId('driver')->middleware('can:manage-cash')->name('drivers.settle');
    });
    // طلبات المنيو (TAS-3924): طلبات المطعم بأنواعها، والإجراء التالي، و«طلب جديد» على طاولة أو بالهاتف
    Route::prefix('menu-orders')->name('menu-orders.')->middleware('can:sell')->controller(MenuOrderController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/requests/{tableRequest}/{action}', 'request')->wherePublicId('tableRequest')->whereIn('action', ['accept', 'reject'])->name('requests');
        Route::get('/tracking', 'tracking')->name('tracking');
        Route::get('/board', 'board')->name('board');
        Route::get('/{order}/timeline', 'timeline')->wherePublicId('order')->name('timeline');
        Route::post('/{order}/{action}', 'action')->wherePublicId('order')->whereIn('action', ['deliver', 'complete', 'cancel'])->name('action');
    });
    // أوامر الشغل للورش (إضافة workshop)
    // الصيانة المنزلية (TAS-3953): الإعداد وأمر الضمان (تحت إضافة الورشة باسم work-orders.*)
    Route::controller(HomeServiceController::class)->prefix('work-orders/home')->name('work-orders.home')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'create')->name('.create');
        Route::put('/', 'save')->name('.save');
        Route::post('/{order}/warranty', 'warranty')->wherePublicId('order')->name('.warranty');
    });
    Route::controller(WorkOrderController::class)->prefix('work-orders')->name('work-orders.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{order}/tailor', 'tailorCard')->wherePublicId('order')->name('tailor');
        Route::get('/{order}', 'show')->wherePublicId('order')->name('show');
        Route::put('/{order}', 'update')->wherePublicId('order')->name('update');
        Route::post('/{order}/status', 'status')->wherePublicId('order')->name('status');
        Route::post('/{order}/invoice', 'invoice')->wherePublicId('order')->name('invoice');
        Route::post('/{order}/photos', 'photo')->wherePublicId('order')->name('photos.store');
        Route::get('/{order}/photos/{photo}', 'photoFile')->wherePublicId('order', 'photo')->name('photos.show');
        Route::delete('/{order}/photos/{photo}', 'photoDelete')->wherePublicId('order', 'photo')->name('photos.destroy');
        Route::get('/{order}/print', 'print')->wherePublicId('order')->name('print');
        Route::get('/{order}/label', 'label')->wherePublicId('order')->name('label');
        Route::post('/{order}/upload-link', 'uploadLink')->wherePublicId('order')->name('upload-link');
        Route::get('/{order}/approval', 'approval')->wherePublicId('order')->name('approval');
        Route::post('/{order}/approval', 'approve')->wherePublicId('order')->name('approve');
        Route::put('/terms', 'terms')->name('terms');
        Route::get('/print-settings', 'printSettings')->name('print-settings');
        Route::put('/print-settings', 'printSettingsSave')->name('print-settings.save');
        Route::get('/{order}/report', 'report')->wherePublicId('order')->name('report');
    });
    // محلات الخياطة: مقاسات العميل وقوالب القطع (تحت إضافة الورشة باسم work-orders.*)
    Route::controller(TailoringController::class)->prefix('work-orders/tailoring')->name('work-orders.')->group(function () {
        Route::put('/templates', 'templates')->name('tailoring.templates');
        Route::get('/customers/{party}', 'measurements')->wherePublicId('party')->name('measurements');
        Route::post('/customers/{party}', 'store')->wherePublicId('party')->name('measurements.store');
        Route::put('/measurements/{measurement}', 'update')->wherePublicId('measurement')->name('measurements.update');
        Route::delete('/measurements/{measurement}', 'destroy')->wherePublicId('measurement')->name('measurements.destroy');
    });
    // الهدايا والورد (إضافة gifting، TAS-2934): جدول التوصيل، والإعدادات، وبطاقة الإهداء، وصورة التسليم
    Route::controller(GiftingController::class)->prefix('gifting')->name('gifting.')->group(function () {
        Route::middleware('can:settings')->group(function () {
            Route::get('/settings', 'settings')->name('settings');
            Route::put('/settings', 'save')->name('settings.save');
        });
        Route::middleware('can:sell')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/orders/{order}/card', 'card')->wherePublicId('order')->name('card');
            Route::post('/orders/{order}/photo', 'photo')->wherePublicId('order')->name('photo');
            Route::delete('/orders/{order}/photo', 'removePhoto')->wherePublicId('order')->name('photo.destroy');
            Route::get('/orders/{order}/photo', 'photoFile')->wherePublicId('order')->name('photo.file');
        });
    });
    // حجز المواعيد (إضافة appointments، TAS-2981): التقويم، والخدمات ومقدموها وسياسة الحجز
    Route::controller(AppointmentController::class)->prefix('appointments')->name('appointments.')->group(function () {
        Route::middleware('can:settings')->prefix('setup')->name('setup')->group(function () {
            Route::get('/', 'setup')->name('');
            Route::put('/settings', 'saveSettings')->name('.settings');
            Route::post('/services', 'storeService')->name('.services.store');
            Route::put('/services/{service}', 'updateService')->wherePublicId('service')->name('.services.update');
            Route::delete('/services/{service}', 'destroyService')->wherePublicId('service')->name('.services.destroy');
            Route::post('/providers', 'storeProvider')->name('.providers.store');
            Route::put('/providers/{provider}', 'updateProvider')->wherePublicId('provider')->name('.providers.update');
            Route::delete('/providers/{provider}', 'destroyProvider')->wherePublicId('provider')->name('.providers.destroy');
            Route::post('/providers/{provider}/time-off', 'storeTimeOff')->wherePublicId('provider')->name('.time-off.store');
            Route::delete('/time-off/{timeOff}', 'destroyTimeOff')->whereNumber('timeOff')->name('.time-off.destroy');
        });
        Route::middleware('can:sell')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/slots', 'slots')->name('slots');
            Route::post('/', 'store')->name('store');
            Route::post('/{appointment}/status', 'status')->wherePublicId('appointment')->name('status');
            Route::post('/{appointment}/reschedule', 'reschedule')->wherePublicId('appointment')->name('reschedule');
            Route::post('/{appointment}/cancel', 'cancel')->wherePublicId('appointment')->name('cancel');
            Route::post('/{appointment}/remind', 'remind')->wherePublicId('appointment')->name('remind');
            Route::post('/{appointment}/receive', 'receive')->wherePublicId('appointment')->name('receive');
        });
    });
    // شركة الشحن والتوصيل (إضافة courier، TAS-3370): الشبكة بخانات الخزائن، وأنواع الشحن، وقوائم الأسعار وحاسبتها
    Route::controller(CourierSetupController::class)->middleware('can:settings')->prefix('courier')->name('courier.')->group(function () {
        Route::get('/network', 'network')->name('network.index');
        Route::post('/network', 'storePoint')->name('network.store');
        Route::get('/network/{point}', 'point')->wherePublicId('point')->name('network.show');
        Route::put('/network/{point}', 'updatePoint')->wherePublicId('point')->name('network.update');
        Route::delete('/network/{point}', 'destroyPoint')->wherePublicId('point')->name('network.destroy');
        Route::put('/network/{point}/compartments/{compartment}', 'compartment')->wherePublicId('point')->whereNumber('compartment')->name('network.compartments.update');
        Route::post('/network/{point}/deposit', 'deposit')->wherePublicId('point')->name('network.deposit');
        Route::post('/network/{point}/compartments/{compartment}/open', 'openCompartment')->wherePublicId('point')->whereNumber('compartment')->name('network.compartments.open');
        Route::post('/network/{point}/compartments/{compartment}/collect', 'collect')->wherePublicId('point')->whereNumber('compartment')->name('network.compartments.collect');
        Route::post('/network/{point}/device', 'device')->wherePublicId('point')->name('network.device');
        Route::get('/types', 'types')->name('types.index');
        Route::post('/types', 'storeType')->name('types.store');
        Route::put('/types/{type}', 'updateType')->wherePublicId('type')->name('types.update');
        Route::delete('/types/{type}', 'destroyType')->wherePublicId('type')->name('types.destroy');
        Route::get('/rates', 'rates')->name('rates.index');
        Route::post('/rates', 'storeRate')->name('rates.store');
        Route::put('/rates/{rate}', 'updateRate')->wherePublicId('rate')->name('rates.update');
        Route::delete('/rates/{rate}', 'destroyRate')->wherePublicId('rate')->name('rates.destroy');
    });
    // التجار (المرحلة 6): ربط متجر التاجر على لفين بمفتاح
    Route::controller(CourierMerchantController::class)->middleware('can:settings')->prefix('courier/merchants')->name('courier.merchants.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{link}', 'update')->wherePublicId('link')->name('update');
        Route::post('/{link}/key', 'key')->wherePublicId('link')->name('key');
        Route::delete('/{link}', 'destroy')->wherePublicId('link')->name('destroy');
    });
    // تسوية التجار (المرحلة 7): الكشوف ودفعها بقيدها
    Route::controller(CourierRemittanceController::class)->middleware('can:settings')->prefix('courier/remittances')->name('courier.remittances.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{remittance}', 'show')->wherePublicId('remittance')->name('show');
        Route::post('/{remittance}/pay', 'pay')->wherePublicId('remittance')->name('pay');
        Route::delete('/{remittance}', 'destroy')->wherePublicId('remittance')->name('destroy');
    });
    Route::controller(CourierShipmentController::class)->middleware('can:deliver')->prefix('courier/shipments')->name('courier.shipments.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{shipment}', 'show')->wherePublicId('shipment')->name('show');
        Route::post('/{shipment}/status', 'status')->wherePublicId('shipment')->name('status');
        Route::post('/{shipment}/cancel', 'cancel')->wherePublicId('shipment')->name('cancel');
        Route::post('/{shipment}/partner', 'partner')->wherePublicId('shipment')->name('partner');
        Route::get('/{shipment}/label', 'label')->wherePublicId('shipment')->name('label');
    });
    // التشغيل (المرحلة 3): المسح في المحطات وكشوف التحميل (للفرز أو التوصيل، والتحقق في الكونترولر)، والجولات والتسليم (للتوصيل)
    Route::controller(CourierOpsController::class)->prefix('courier')->name('courier.')->group(function () {
        Route::get('/scan', 'scan')->name('scan');
        Route::post('/scan', 'inbound')->name('scan.store');
        Route::get('/manifests', 'manifests')->name('manifests.index');
        Route::post('/manifests', 'storeManifest')->name('manifests.store');
        Route::get('/manifests/{manifest}', 'manifest')->wherePublicId('manifest')->name('manifests.show');
        Route::post('/manifests/{manifest}/load', 'loadManifest')->wherePublicId('manifest')->name('manifests.load');
        Route::delete('/manifests/{manifest}/shipments/{shipment}', 'unloadManifest')->wherePublicId('manifest')->wherePublicId('shipment')->name('manifests.unload');
        Route::post('/manifests/{manifest}/dispatch', 'dispatchManifest')->wherePublicId('manifest')->name('manifests.dispatch');
        Route::post('/manifests/{manifest}/receive', 'receiveManifest')->wherePublicId('manifest')->name('manifests.receive');
        Route::post('/manifests/{manifest}/close', 'closeManifest')->wherePublicId('manifest')->name('manifests.close');
        Route::get('/manifests/{manifest}/print', 'printManifest')->wherePublicId('manifest')->name('manifests.print');
        Route::middleware('can:deliver')->group(function () {
            Route::get('/runs', 'runs')->name('runs.index');
            Route::post('/runs', 'storeRun')->name('runs.store');
            Route::get('/runs/{run}', 'run')->wherePublicId('run')->name('runs.show');
            Route::post('/runs/{run}/assign', 'assign')->wherePublicId('run')->name('runs.assign');
            Route::delete('/runs/{run}/shipments/{shipment}', 'unassign')->wherePublicId('run')->wherePublicId('shipment')->name('runs.unassign');
            Route::post('/runs/{run}/start', 'startRun')->wherePublicId('run')->name('runs.start');
            Route::post('/runs/{run}/close', 'closeRun')->wherePublicId('run')->name('runs.close');
            Route::get('/runs/{run}/print', 'printRun')->wherePublicId('run')->name('runs.print');
            Route::post('/shipments/{shipment}/deliver', 'deliver')->wherePublicId('shipment')->name('shipments.deliver');
            Route::post('/shipments/{shipment}/fail', 'fail')->wherePublicId('shipment')->name('shipments.fail');
            Route::get('/shipments/{shipment}/pod/{kind}', 'pod')->wherePublicId('shipment')->whereIn('kind', ['signature', 'photo'])->name('shipments.pod');
        });
    });
    // بطاقات الخصم (إضافة discount_cards، TAS-2984): البطاقات للموظف، والشبكة والفئات والخطط للإعدادات، والتقرير
    Route::prefix('discount-cards')->name('discount-cards.')->group(function () {
        Route::get('/report', [DiscountCardController::class, 'report'])->middleware('can:reports')->name('report');
        Route::controller(DiscountNetworkController::class)->middleware('can:settings')->prefix('network')->name('network.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/categories', 'categories')->name('categories');
            Route::post('/categories', 'storeCategory')->name('categories.store');
            Route::post('/categories/starter', 'starter')->name('categories.starter');
            Route::put('/categories/{category}', 'updateCategory')->wherePublicId('category')->name('categories.update');
            Route::delete('/categories/{category}', 'destroyCategory')->wherePublicId('category')->name('categories.destroy');
            Route::get('/plans', 'plans')->name('plans');
            Route::post('/plans', 'storePlan')->name('plans.store');
            Route::put('/plans/{plan}', 'updatePlan')->wherePublicId('plan')->name('plans.update');
            Route::delete('/plans/{plan}', 'destroyPlan')->wherePublicId('plan')->name('plans.destroy');
            Route::put('/settings', 'settings')->name('settings');
            Route::prefix('{partner}')->where(['partner' => '[a-z0-9]{20}'])->group(function () {
                Route::get('/', 'show')->name('show');
                Route::put('/', 'update')->name('update');
                Route::delete('/', 'destroy')->name('destroy');
                Route::post('/token', 'token')->name('token');
                Route::post('/branches', 'storeBranch')->name('branches.store');
                Route::put('/branches/{branch}', 'updateBranch')->wherePublicId('branch')->name('branches.update');
                Route::delete('/branches/{branch}', 'destroyBranch')->wherePublicId('branch')->name('branches.destroy');
                Route::post('/benefits', 'storeBenefit')->name('benefits.store');
                Route::put('/benefits/{benefit}', 'updateBenefit')->wherePublicId('benefit')->name('benefits.update');
                Route::delete('/benefits/{benefit}', 'destroyBenefit')->wherePublicId('benefit')->name('benefits.destroy');
            });
        });
        Route::controller(DiscountCardController::class)->middleware('can:sell')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::prefix('{card}')->where(['card' => '[a-z0-9]{20}'])->group(function () {
                Route::get('/', 'show')->name('show');
                Route::put('/', 'update')->name('update');
                Route::post('/renew', 'renew')->name('renew');
                Route::post('/auto-renew', 'autoRenew')->name('auto-renew');
                Route::post('/cancel', 'cancel')->name('cancel');
                Route::get('/whatsapp', 'whatsapp')->name('whatsapp');
                Route::post('/uses/{use}/void', 'voidUse')->whereNumber('use')->middleware('can:settings')->name('uses.void');
            });
        });
    });
    // النادي الرياضي (إضافة gym، TAS-3615): المشتركون والاستقبال للموظف، والباقات والإعدادات للإعدادات
    Route::prefix('gym')->name('gym.')->group(function () {
        Route::controller(GymPlanController::class)->middleware('can:settings')->group(function () {
            Route::get('/plans', 'index')->name('plans');
            Route::post('/plans', 'store')->name('plans.store');
            Route::put('/plans/{plan}', 'update')->wherePublicId('plan')->name('plans.update');
            Route::delete('/plans/{plan}', 'destroy')->wherePublicId('plan')->name('plans.destroy');
            Route::put('/settings', 'settings')->name('settings');
            Route::put('/waiver', 'waiver')->name('waiver');
            Route::put('/catalog', 'catalog')->name('catalog');
            Route::post('/corporate', 'corporate')->name('corporate');
            Route::delete('/corporate/{group}', 'corporateRemove')->wherePublicId('group')->name('corporate.remove');
            Route::get('/portal', 'design')->name('portal.design');
            Route::post('/portal', 'look')->name('portal');
            Route::post('/portal/category', 'category')->name('portal.category');
            Route::put('/portal/theme', 'theme')->name('portal.theme');
            Route::put('/portal/features', 'features')->name('portal.features');
            Route::post('/portal/gallery', 'gallery')->name('portal.gallery');
            Route::delete('/portal/gallery/{index}', 'galleryRemove')->whereNumber('index')->name('portal.gallery.remove');
        });
        Route::get('/reports', [GymController::class, 'reports'])->middleware('can:reports')->name('reports');
        Route::controller(GymController::class)->middleware('can:sell')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/reception', 'reception')->name('reception');
            Route::post('/reception/scan', 'scan')->name('scan');
            Route::post('/reception/{membership}/checkin', 'receptionCheckin')->where('membership', '[a-z0-9]{20}')->name('reception.checkin');
            Route::get('/checkins', 'checkins')->name('checkins');
            Route::prefix('{membership}')->where(['membership' => '[a-z0-9]{20}'])->group(function () {
                Route::get('/', 'show')->name('show');
                Route::post('/freeze', 'freeze')->name('freeze');
                Route::post('/unfreeze', 'unfreeze')->name('unfreeze');
                Route::post('/compensate', 'compensate')->name('compensate');
                Route::post('/cancel', 'cancel')->name('cancel');
                Route::post('/reactivate', 'reactivate')->name('reactivate');
                Route::post('/checkin', 'manualCheckin')->name('checkin');
                Route::post('/waiver', 'acceptWaiver')->name('waiver.accept');
                Route::post('/perk', 'usePerk')->name('perk');
            });
        });
    });
    // المختبر ومركز الأشعة (إضافة lab، TAS-2982): الدليل للإعدادات، والطلبات والنتائج للموظف، والاعتماد بإجراء approve
    Route::controller(LabController::class)->prefix('lab')->name('lab.')->group(function () {
        Route::middleware('can:settings')->prefix('catalog')->name('catalog.')->group(function () {
            Route::get('/', 'catalog')->name('index');
            Route::post('/', 'storeTest')->name('store');
            Route::post('/starter', 'starter')->name('starter');
            Route::get('/{test}', 'showTest')->wherePublicId('test')->name('show');
            Route::put('/{test}', 'updateTest')->wherePublicId('test')->name('update');
            Route::put('/{test}/params', 'params')->wherePublicId('test')->name('params');
            Route::delete('/{test}', 'destroyTest')->wherePublicId('test')->name('destroy');
        });
        Route::middleware('can:sell')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('/scan', 'scan')->name('scan');
            Route::prefix('{order}')->where(['order' => '[a-z0-9]{20}'])->name('orders.')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::post('/advance', 'advance')->name('advance');
                Route::post('/deliver', 'deliver')->name('deliver');
                Route::post('/cancel', 'cancel')->name('cancel');
                Route::post('/invoice', 'invoice')->name('invoice');
                Route::get('/print', 'print')->name('print');
                Route::get('/pdf', 'pdf')->name('pdf');
                Route::get('/label', 'label')->name('label');
                Route::prefix('items/{item}')->where(['item' => '[0-9]+'])->name('items.')->group(function () {
                    Route::put('/result', 'result')->name('result');
                    Route::post('/approve', 'approve')->name('approve');
                    Route::post('/reopen', 'reopen')->name('reopen');
                    Route::post('/files', 'upload')->name('upload');
                    Route::get('/files/{index}', 'file')->whereNumber('index')->name('file');
                    Route::delete('/files/{index}', 'remove')->whereNumber('index')->name('remove');
                });
            });
        });
    });
    // المجمع الطبي والتأمين (إضافة medical، TAS-2979): الإعداد للإعدادات، والمطالبات للصندوق، والاستقبال والزيارات للموظف
    Route::prefix('medical')->name('medical.')->group(function () {
        Route::controller(MedicalSetupController::class)->group(function () {
            Route::middleware('can:settings')->prefix('setup')->name('setup.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/starter', 'starter')->name('starter');
                Route::post('/clinics', 'storeClinic')->name('clinics.store');
                Route::put('/clinics/{clinic}', 'updateClinic')->whereNumber('clinic')->name('clinics.update');
                Route::post('/doctors', 'storeDoctor')->name('doctors.store');
                Route::put('/doctors/{doctor:id}', 'updateDoctor')->whereNumber('doctor')->name('doctors.update');
                Route::post('/insurers/starter', 'insurersStarter')->name('insurers.starter');
                Route::post('/companies', 'storeCompany')->name('companies.store');
                Route::put('/companies/{company}', 'updateCompany')->whereNumber('company')->name('companies.update');
                Route::post('/companies/{company}/plans', 'storePlan')->whereNumber('company')->name('plans.store');
                Route::put('/plans/{plan}', 'updatePlan')->whereNumber('plan')->name('plans.update');
                Route::put('/nphies', 'saveNphies')->name('nphies');
            });
            Route::middleware('can:manage-cash')->prefix('claims')->name('claims.')->group(function () {
                Route::get('/', 'claims')->name('index');
                Route::post('/', 'storeClaim')->name('store');
                Route::prefix('{claim}')->where(['claim' => '[a-z0-9]{20}'])->group(function () {
                    Route::get('/', 'showClaim')->name('show');
                    Route::post('/submit', 'submit')->name('submit');
                    Route::put('/response', 'respond')->name('respond');
                    Route::post('/pay', 'pay')->name('pay');
                    Route::get('/export', 'export')->name('export');
                    Route::delete('/lines/{line}', 'removeLine')->whereNumber('line')->name('remove');
                });
            });
        });
        Route::controller(MedicalController::class)->middleware('can:sell')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('/lab/{order}/invoice', 'labInvoice')->where(['order' => '[a-z0-9]{20}'])->name('lab-invoice');
            Route::prefix('patients')->name('patients.')->group(function () {
                Route::get('/', 'patients')->name('index');
                Route::post('/', 'storePatient')->name('store');
                Route::prefix('{party}')->whereNumber('party')->group(function () {
                    Route::get('/', 'patient')->name('show');
                    Route::put('/', 'updatePatient')->name('update');
                    Route::post('/policies', 'storePolicy')->name('policies.store');
                    Route::put('/policies/{policy}', 'updatePolicy')->whereNumber('policy')->name('policies.update');
                    Route::post('/files', 'upload')->name('upload');
                    Route::get('/files/{file}', 'file')->whereNumber('file')->name('file');
                    Route::delete('/files/{file}', 'remove')->whereNumber('file')->name('remove');
                });
            });
            Route::prefix('visits/{visit}')->where(['visit' => '[a-z0-9]{20}'])->name('visits.')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::put('/clinical', 'clinical')->name('clinical');
                Route::post('/status', 'status')->name('status');
                Route::put('/policy', 'policy')->name('policy');
                Route::post('/items', 'storeItem')->name('items.store');
                Route::delete('/items/{item}', 'destroyItem')->whereNumber('item')->name('items.destroy');
                // وصفة الزيارة (TAS-2980): أدوية تُصرف من نقطة البيع
                Route::post('/drugs', 'storeDrug')->name('drugs.store');
                Route::delete('/drugs/{drug}', 'destroyDrug')->whereNumber('drug')->name('drugs.destroy');
                Route::post('/approvals', 'storeApproval')->name('approvals.store');
                Route::post('/approvals/{approval}/decide', 'decide')->whereNumber('approval')->name('approvals.decide');
                Route::post('/invoice', 'invoice')->name('invoice');
                // رسائل نفيس (TAS-3063): تُبنى من الزيارة وتُنزَّل حتى يُفعَّل الإرسال
                Route::get('/nphies/{type}', 'nphies')->whereIn('type', ['eligibility', 'priorauth', 'claim'])->name('nphies');
            });
        });
    });
    // معرض السيارات (إضافة vehicles، TAS-2931): الإعدادات قبل صفحة السيارة
    Route::controller(VehicleController::class)->prefix('vehicles')->name('vehicles.')->group(function () {
        Route::middleware('can:settings')->group(function () {
            Route::get('/settings', 'settings')->name('settings');
            Route::put('/settings/groups', 'saveGroups')->name('settings.groups');
            Route::put('/settings/features', 'saveFeatures')->name('settings.features');
            Route::put('/settings/sales', 'saveSales')->name('settings.sales');
            Route::put('/settings/sheet', 'saveSheet')->name('settings.sheet');
        });
        Route::middleware('can:stock')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/leads', 'leads')->name('leads');
            Route::get('/price-sheets', 'priceSheet')->name('price-sheets');
            Route::post('/price-sheets', 'priceSheetsOpen')->name('price-sheets.open');
            Route::get('/{product}/price-sheet', 'priceSheet')->wherePublicId('product')->name('price-sheet');
            Route::post('/{product}/price-sheet', 'priceSheetOpen')->wherePublicId('product')->name('price-sheet.open');
            Route::put('/leads/{lead}', 'leadUpdate')->wherePublicId('lead')->name('leads.update');
            Route::post('/{product}/track', 'track')->wherePublicId('product')->name('track');
            Route::get('/{product}', 'show')->wherePublicId('product')->name('show');
            Route::put('/{product}', 'update')->wherePublicId('product')->name('update');
            Route::put('/{product}/trim', 'trim')->wherePublicId('product')->name('trim');
            Route::put('/{product}/photos', 'photos')->wherePublicId('product')->name('photos');
            Route::put('/{product}/showcase', 'showcase')->wherePublicId('product')->name('showcase');
            Route::post('/{product}/view360', 'view360Add')->wherePublicId('product')->name('view360');
            Route::patch('/{product}/view360', 'view360Update')->wherePublicId('product')->name('view360.update');
            Route::put('/{product}/inspection', 'inspection')->wherePublicId('product')->name('inspection');
            Route::get('/{product}/inspection/print', 'inspectionPrint')->wherePublicId('product')->name('inspection.print');
            Route::delete('/{product}', 'destroy')->wherePublicId('product')->name('destroy');
        });
    });
    // إيجار المعدات (إضافة rental)
    Route::controller(RentalController::class)->prefix('rentals')->name('rentals.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/quote', 'quote')->name('quote');
        Route::get('/pos', 'pos')->name('pos');
        Route::get('/pos/availability', 'availability')->name('pos.availability');
        Route::get('/pos/contracts', 'posContracts')->middleware('throttle:120,1')->name('pos.contracts');
        Route::post('/pos/{register}', 'posCheckout')->wherePublicId('register')->middleware('throttle:60,1')->name('pos.checkout');
        Route::post('/pos/{register}/preview', 'posPreview')->wherePublicId('register')->middleware('throttle:240,1')->name('pos.preview');
        Route::get('/calendar', 'calendar')->name('calendar');
        Route::get('/items', 'items')->name('items');
        Route::post('/items', 'itemStore')->name('items.store');
        Route::put('/items/{item}', 'itemUpdate')->wherePublicId('item')->name('items.update');
        Route::put('/settings', 'settings')->name('settings');
        Route::put('/settings/identity', 'identitySettings')->name('settings.identity');
        Route::put('/settings/menu', 'menuSettings')->name('settings.menu');
        Route::get('/party-identity', 'partyIdentity')->name('party-identity');
        Route::get('/requests', 'requests')->name('requests');
        Route::post('/requests/{rentalRequest}/open', 'requestOpen')->wherePublicId('rentalRequest')->name('requests.open');
        Route::post('/requests/{rentalRequest}/reject', 'requestReject')->wherePublicId('rentalRequest')->name('requests.reject');
        Route::get('/{contract}', 'show')->wherePublicId('contract')->name('show');
        Route::post('/{contract}/pickup', 'pickup')->wherePublicId('contract')->name('pickup');
        Route::post('/{contract}/extend', 'extend')->wherePublicId('contract')->name('extend');
        Route::post('/{contract}/return', 'return')->wherePublicId('contract')->name('return');
        Route::post('/{contract}/cancel', 'cancel')->wherePublicId('contract')->name('cancel');
        Route::get('/{contract}/print', 'print')->wherePublicId('contract')->name('print');
    });
    // مواعيد مراكز الصيانة (تحت إضافة الورشة باسم work-orders.*)
    Route::controller(ServiceAppointmentController::class)->prefix('work-orders/appointments')->name('work-orders.')->group(function () {
        Route::get('/', 'index')->name('appointments');
        Route::post('/', 'store')->name('appointments.store');
        Route::post('/{appointment}/status', 'status')->wherePublicId('appointment')->name('appointments.status');
        Route::put('/centers/{location}', 'settings')->wherePublicId('location')->name('appointments.settings');
    });
    Route::get('/invoice-requests', [InvoiceRequestController::class, 'index'])->name('invoice-requests.index');
    Route::post('/invoice-requests', [InvoiceRequestController::class, 'store'])->name('invoice-requests.store');
    Route::post('/invoice-requests/{invoiceRequest}/accept', [InvoiceRequestController::class, 'accept'])->name('invoice-requests.accept');
    Route::post('/invoice-requests/{invoiceRequest}/reject', [InvoiceRequestController::class, 'reject'])->name('invoice-requests.reject');
    Route::post('/invoice-requests/{invoiceRequest}/cancel', [InvoiceRequestController::class, 'cancel'])->name('invoice-requests.cancel');

    Route::get('/sessions', [RegisterSessionController::class, 'index'])->name('sessions.index');
    Route::post('/registers/{register}/sessions', [RegisterSessionController::class, 'open'])->name('sessions.open');
    Route::post('/registers/{register}/lock', [RegisterSessionController::class, 'lock'])->name('registers.lock');
    Route::get('/registers/{register}/test-print', [RegisterSessionController::class, 'testPrint'])->name('registers.test-print');
    // الطباعة من الأجهزة (TAS-2886): إعداد صندوق الجهاز، وسجل النتائج، وطابور تذاكر الأقسام، وتوقيع وسيط الطباعة
    Route::controller(PrintJobController::class)->prefix('print-jobs')->name('print-jobs.')->group(function () {
        Route::get('/config', 'config')->name('config');
        Route::post('/', 'log')->middleware('throttle:120,1')->name('log');
        Route::post('/claim', 'claim')->middleware('throttle:60,1')->name('claim');
        Route::post('/{job}/result', 'result')->whereNumber('job')->name('result');
        Route::get('/qz/certificate', 'certificate')->name('qz-cert');
        Route::post('/qz/sign', 'sign')->middleware('throttle:240,1')->name('qz-sign');
    });
    Route::post('/registers/{register}/unlock', [RegisterSessionController::class, 'unlock'])->name('registers.unlock');
    Route::get('/sessions/{session}', [RegisterSessionController::class, 'show'])->name('sessions.show');
    Route::post('/sessions/{session}/close', [RegisterSessionController::class, 'close'])->name('sessions.close');
    Route::get('/sessions/{session}/report', [RegisterSessionController::class, 'report'])->name('sessions.report');
    Route::get('/sessions/{session}/report/pdf', [RegisterSessionController::class, 'report'])->name('sessions.report.pdf');

    Route::controller(PurchaseRequestController::class)->prefix('purchase-requests')->name('purchase-requests.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{purchaseRequest}', 'show')->name('show');
        Route::post('/{purchaseRequest}/approve', 'approve')->name('approve');
        Route::post('/{purchaseRequest}/reject', 'reject')->name('reject');
        Route::post('/{purchaseRequest}/cancel', 'cancel')->name('cancel');
        Route::get('/{purchaseRequest}/slip', 'slip')->name('slip');
        Route::post('/{purchaseRequest}/to-branch', 'toBranch')->name('to-branch');
        Route::post('/{purchaseRequest}/arrived', 'arrived')->name('arrived');
        Route::post('/{purchaseRequest}/delivered', 'delivered')->name('delivered');
        Route::post('/{purchaseRequest}/notify', 'notify')->middleware('throttle:10,1')->name('notify');
    });

    Route::middleware('can:purchase')->controller(PurchaseOrderController::class)->prefix('purchase-orders')->name('purchase-orders.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::get('/last-costs', 'lastCosts')->name('last-costs');
        Route::post('/', 'store')->name('store');
        Route::get('/{purchaseOrder}', 'show')->name('show');
        Route::get('/{purchaseOrder}/edit', 'edit')->name('edit');
        Route::put('/{purchaseOrder}', 'update')->name('update');
        Route::post('/{purchaseOrder}/send', 'send')->name('send');
        Route::post('/{purchaseOrder}/receive', 'receive')->name('receive');
        Route::post('/{purchaseOrder}/cancel', 'cancel')->name('cancel');
        Route::post('/{purchaseOrder}/advance', 'advance')->name('advance');
        Route::get('/{purchaseOrder}/print', 'print')->name('print');
        Route::get('/{purchaseOrder}/pdf', 'pdf')->name('pdf');
    });
    Route::controller(SeasonalityController::class)->prefix('seasonality')->name('seasonality.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/import', 'import')->name('import');
        Route::get('/{product}', 'show')->name('show');
    });
    // تعبئة المستندات والاتفاقيات (TAS-4065): رفع ملف والكتابة في مواضع الضغط، والقوالب، وPDF مدمج
    Route::controller(FillDocumentController::class)->prefix('fill-documents')->name('fill-documents.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{document}', 'show')->wherePublicId('document')->name('show');
        Route::put('/{document}', 'update')->wherePublicId('document')->name('update');
        Route::get('/{document}/file', 'file')->wherePublicId('document')->name('file');
        Route::post('/{document}/pages', 'pages')->wherePublicId('document')->name('pages');
        Route::get('/{document}/pdf', 'pdf')->wherePublicId('document')->name('pdf');
        Route::post('/{document}/save-template', 'saveTemplate')->wherePublicId('document')->name('save-template');
        Route::post('/{document}/use', 'use')->wherePublicId('document')->name('use');
        Route::delete('/{document}', 'destroy')->wherePublicId('document')->name('destroy');
    });
    Route::controller(StockTurnoverController::class)->prefix('stock-turnover')->name('stock-turnover.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/levels', 'levels')->name('levels');
        Route::post('/order', 'order')->middleware('can:purchase')->name('order');
        Route::put('/settings', 'settings')->name('settings');
    });
    Route::middleware('can:purchase')->controller(SmartReorderController::class)->prefix('smart-reorder')->name('smart-reorder.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/all', 'storeAll')->name('store-all');
        Route::post('/drafts', 'drafts')->name('drafts');
        Route::post('/assign', 'assign')->name('assign');
        Route::post('/settings', 'settings')->name('settings');
        Route::post('/{purchaseOrder}/send', 'send')->wherePublicId('purchaseOrder')->name('send');
    });
    Route::get('/purchases', [PurchaseController::class, 'index'])->name('purchases.index');
    Route::post('/purchases', [PurchaseController::class, 'store'])->name('purchases.store');
    Route::get('/purchases/{purchase}', [PurchaseController::class, 'show'])->name('purchases.show');
    Route::post('/purchases/{purchase}/returns', [PurchaseController::class, 'storeReturn'])->name('purchases.returns');
    Route::get('/purchases/{purchase}/voucher', [PurchaseController::class, 'voucher'])->name('purchases.voucher');

    Route::controller(TransferRequestController::class)->prefix('transfer-requests')->name('transfer-requests.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{transferRequest}', 'show')->name('show');
        Route::get('/{transferRequest}/print', 'print')->name('print');
        Route::get('/{transferRequest}/pdf', 'pdf')->name('pdf');
        Route::post('/{transferRequest}/dispatch', 'dispatch')->name('dispatch');
        Route::match(['post', 'put'], '/{transferRequest}/reject', 'reject')->name('reject');
        Route::post('/{transferRequest}/cancel', 'cancel')->name('cancel');
    });
    Route::get('/transfers', [StockTransferController::class, 'index'])->name('transfers.index');
    Route::post('/transfers', [StockTransferController::class, 'store'])->name('transfers.store');
    Route::get('/transfers/{transfer}', [StockTransferController::class, 'show'])->name('transfers.show');
    Route::post('/transfers/{transfer}/receive', [StockTransferController::class, 'receive'])->name('transfers.receive');
    Route::post('/transfers/{transfer}/cancel', [StockTransferController::class, 'cancel'])->name('transfers.cancel');
    Route::prefix('quotations')->name('quotations.')->middleware('can:quote')->controller(QuotationController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/preview', 'preview')->name('preview');
        Route::get('/{quotation}', 'show')->name('show');
        Route::get('/{quotation}/edit', 'edit')->name('edit');
        Route::put('/{quotation}', 'update')->name('update');
        Route::get('/{quotation}/print', 'print')->name('print');
        Route::get('/{quotation}/pdf', 'pdf')->name('pdf');
        Route::post('/{quotation}/to-order', 'toOrder')->name('to-order');
        foreach (['send', 'accept', 'reject', 'confirm', 'invoice', 'cancel', 'duplicate'] as $action) {
            Route::post('/{quotation}/'.$action, $action)->name($action);
        }
    });
    Route::prefix('gift-cards')->name('gift-cards.')->controller(GiftCardController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/promo', 'storePromo')->name('promo');
        Route::get('/lookup', 'lookup')->name('lookup');
        Route::put('/settings', 'settings')->name('settings');
        Route::get('/batch/{batch}', 'batch')->name('batch');
        Route::get('/{giftCard}', 'show')->name('show');
        Route::get('/{giftCard}/print', 'print')->name('print');
        Route::post('/{giftCard}/top-up', 'topUp')->name('top-up');
        Route::post('/{giftCard}/design', 'design')->name('design');
        Route::post('/{giftCard}/extend', 'extend')->name('extend');
        Route::post('/{giftCard}/cancel', 'cancel')->name('cancel');
    });
    Route::get('/deposits', [PrepaymentController::class, 'deposits'])->name('deposits.index');
    Route::post('/deposits', [PrepaymentController::class, 'storeDeposit'])->name('deposits.store');
    Route::match(['post', 'put'], '/deposits/{deposit}/refund', [PrepaymentController::class, 'refundDeposit'])->name('deposits.refund');
    Route::get('/deposits/{deposit}/voucher', [PrepaymentController::class, 'voucher'])->name('deposits.voucher');
    // دفع إيجار الفرع وفواتير خدماته (TAS-2865)
    Route::prefix('accounting')->middleware('can:accounting')->controller(BranchCostController::class)->group(function () {
        Route::post('/branch-lease-payments/{payment}/pay', 'payLease')->whereNumber('payment')->name('branch-lease-payments.pay');
        Route::post('/branch-utilities/{utility}/bills', 'storeBill')->wherePublicId('utility')->name('branch-utilities.bills.store');
    });
    Route::get('/accounting/lfeen-points', [LfeenPointsStatementController::class, 'index'])->middleware('can:accounting')->name('accounting.lfeen-points');
    Route::prefix('accounting/prepaid')->name('accounting.prepaids')->middleware('can:accounting')->controller(PrepaymentController::class)->group(function () {
        Route::get('/', 'prepaids');
        Route::post('/', 'storePrepaid')->name('.store');
        Route::get('/{prepaid}', 'showPrepaid')->name('.show');
        Route::post('/{prepaid}/close', 'closePrepaid')->name('.close');
    });
    Route::get('/account-transfers', [AccountTransferController::class, 'index'])->name('account-transfers.index');
    Route::post('/account-transfers', [AccountTransferController::class, 'store'])->name('account-transfers.store');
    Route::match(['post', 'put'], '/account-transfers/{transfer}/cancel', [AccountTransferController::class, 'cancel'])->name('account-transfers.cancel');
    Route::get('/account-transfers/{transfer}/voucher', [AccountTransferController::class, 'voucher'])->name('account-transfers.voucher');
    Route::get('/transfers/{transfer}/voucher/{type}', [StockTransferController::class, 'voucher'])->whereIn('type', ['issue', 'receipt'])->name('transfers.voucher');

    Route::get('/warranty', [WarrantyController::class, 'index'])->name('warranty.index');
    Route::get('/warranty-agents', [WarrantyController::class, 'agents'])->name('warranty.agents');
    Route::post('/warranty/{invoice}/items/{item}/claims', [WarrantyController::class, 'claim'])->whereNumber('item')->name('warranty.claims.store');
    Route::controller(RecallController::class)->prefix('recalls')->name('recalls.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/tracking/{product:id}', 'tracking')->name('tracking');
        Route::get('/{recall}', 'show')->name('show');
        Route::post('/{recall}/refresh', 'refresh')->name('refresh');
        Route::post('/{recall}/toggle', 'toggle')->name('toggle');
        Route::put('/{recall}/contacts/{contact}', 'contact')->name('contact');
    });
    Route::post('/warranty/agents', [WarrantyController::class, 'store'])->name('warranty.agents.store');
    Route::put('/warranty/agents/{agent}', [WarrantyController::class, 'update'])->name('warranty.agents.update');

    // الموارد البشرية — مكافأة نهاية الخدمة
    Route::prefix('hr/end-of-service')->name('hr.eos')->controller(EndOfServiceController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/accrue', 'accrue')->name('.accrue');
        Route::delete('/runs/{run}', 'destroyRun')->name('.runs.destroy');
        Route::get('/employees/{employee}/quote', 'quote')->wherePublicId('employee')->name('.quote');
        Route::post('/employees/{employee}/settle', 'settle')->wherePublicId('employee')->name('.settle');
        Route::post('/settlements/{settlement}/cancel', 'cancel')->name('.cancel');
        Route::get('/settlements/{settlement}', 'voucher')->name('.voucher');
    });

    // الموارد البشرية
    Route::prefix('hr')->name('hr.')->controller(HrController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/employees', 'store')->name('employees.store');
        Route::get('/employees/{employee}', 'show')->name('employees.show');
        Route::put('/employees/{employee}', 'update')->name('employees.update');
        Route::match(['post', 'put'], '/settings', 'settings')->name('settings');
        Route::post('/employees/{employee}/exit-visas', 'storeExitVisa')->name('exit-visas.store');
        Route::put('/exit-visas/{visa}', 'updateExitVisa')->wherePublicId('visa')->name('exit-visas.update');
        Route::match(['post', 'put'], '/exit-visas/{visa}/{action}', 'exitVisaAction')->wherePublicId('visa')->whereIn('action', ['return', 'cancel'])->name('exit-visas.action');
        Route::get('/attendance', 'attendance')->name('attendance');
        Route::post('/attendance/{employee}/punch', 'punch')->name('attendance.punch');
        Route::put('/attendance/{employee}', 'saveDay')->name('attendance.save');
        Route::get('/leaves', 'leaves')->name('leaves');
        Route::post('/leaves', 'storeLeave')->name('leaves.store');
        Route::post('/leaves/{leave}/{decision}', 'decideLeave')->name('leaves.decide');
        Route::get('/advances', 'advances')->name('advances');
        Route::post('/advances', 'storeAdvance')->name('advances.store');
        Route::match(['post', 'put'], '/advances/{advance}/repay', 'repayAdvance')->name('advances.repay');
        Route::post('/advances/{advance}/cancel', 'cancelAdvance')->name('advances.cancel');
        Route::get('/advances/{advance}/voucher', 'advanceVoucher')->name('advances.voucher');
        Route::post('/advance-types', 'saveAdvanceType')->name('advance-types.store');
        Route::put('/advance-types/{type}', 'saveAdvanceType')->name('advance-types.update');
        Route::get('/payroll', 'payroll')->name('payroll');
        Route::post('/payroll', 'generatePayroll')->name('payroll.store');
        Route::get('/payroll/{run}', 'showPayroll')->name('payroll.show');
        Route::get('/payroll/{run}/slips', 'slips')->name('payroll.slips');
        Route::put('/payroll/items/{item}', 'adjustItem')->name('payroll.items.update');
        Route::post('/payroll/{run}/{action}', 'payrollAction')->name('payroll.action');
    });

    // المحاسبة
    Route::prefix('accounting')->name('accounting.')->middleware('can:accounting')->controller(AccountingController::class)->group(function () {
        Route::get('/', 'overview')->name('home');
        Route::get('/accounts', 'chart')->name('chart');
        Route::post('/accounts', 'storeAccount')->name('accounts.store');
        Route::put('/accounts/{account}', 'updateAccount')->name('accounts.update');
        Route::get('/journal', 'journal')->name('journal');
        Route::post('/journal', 'storeEntry')->name('entries.store');
        Route::get('/journal/{entry}', 'showEntry')->name('entries.show');
        Route::get('/journal/{entry}/print', 'printEntry')->name('entries.print');
        Route::post('/journal/{entry}/reverse', 'reverseEntry')->name('entries.reverse');
        Route::get('/trial-balance', 'trialBalance')->name('trial-balance');
        Route::get('/income-statement', 'incomeStatement')->name('income');
        Route::get('/balance-sheet', 'balanceSheet')->name('balance-sheet');
        Route::get('/statement', 'statement')->name('statement');
        Route::post('/rebuild', 'rebuild')->name('rebuild');
        Route::post('/lock', 'lock')->name('lock');
        Route::get('/cost-centers', 'costCenters')->name('cost-centers');
        Route::get('/branch-profit', [BranchCostController::class, 'profit'])->name('branch-profit');
        Route::get('/budgets', [BudgetController::class, 'index'])->name('budgets');
        Route::post('/budgets', [BudgetController::class, 'store'])->name('budgets.store');
        Route::get('/budgets/{budget}', [BudgetController::class, 'show'])->name('budgets.show');
        Route::get('/budgets/{budget}/edit', [BudgetController::class, 'edit'])->name('budgets.edit');
        Route::put('/budgets/{budget}', [BudgetController::class, 'save'])->name('budgets.save');
        Route::post('/budgets/{budget}/status', [BudgetController::class, 'status'])->name('budgets.status');
        Route::post('/budgets/{budget}/control', [BudgetController::class, 'control'])->name('budgets.control');
        Route::delete('/budgets/{budget}', [BudgetController::class, 'destroy'])->name('budgets.destroy');
        Route::get('/vat', 'vat')->name('vat');
        Route::post('/vat', 'fileVat')->name('vat.file');
        Route::match(['post', 'put'], '/vat/{vatReturn}/pay', 'payVat')->name('vat.pay');
        Route::delete('/vat/{vatReturn}', 'undoVat')->name('vat.undo');
        Route::get('/assets', 'assets')->name('assets');
        Route::post('/assets', 'storeAsset')->name('assets.store');
        Route::post('/assets/depreciate', 'depreciate')->name('assets.depreciate');
        Route::delete('/assets/runs/{run}', 'deleteRun')->name('assets.runs.destroy');
        Route::get('/assets/{asset}', 'showAsset')->name('assets.show');
        Route::put('/assets/{asset}', 'updateAsset')->name('assets.update');
        Route::post('/assets/{asset}/dispose', 'disposeAsset')->name('assets.dispose');
        Route::get('/years', 'years')->name('years');
        Route::post('/years', 'closeYear')->name('years.close');
        Route::delete('/years/{year}', 'reopenYear')->name('years.reopen');
    });

    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::post('/reports/custom', [CustomReportController::class, 'store'])->name('reports.custom.store');
    Route::get('/reports/custom/{report}', [CustomReportController::class, 'show'])->name('reports.custom.show');
    Route::put('/reports/custom/{report}', [CustomReportController::class, 'update'])->name('reports.custom.update');
    Route::delete('/reports/custom/{report}', [CustomReportController::class, 'destroy'])->name('reports.custom.destroy');
    Route::get('/reports/custom/{report}/export/{format}', [CustomReportController::class, 'export'])->where('format', 'xlsx|csv|pdf')->name('reports.custom.export');
    Route::get('/reports/{key}', [ReportController::class, 'show'])->where('key', '[a-z-]+')->name('reports.show');
    Route::get('/reports/{key}/export/{format}', [ReportController::class, 'export'])->where(['key' => '[a-z-]+', 'format' => 'xlsx|csv|pdf'])->name('reports.export');

    Route::middleware('can:settings')->group(function () {
        Route::get('/promotions', [PromotionController::class, 'index'])->name('promotions.index');
        Route::get('/promotions/slow-stock', [SlowStockController::class, 'index'])->name('promotions.slow-stock');
        Route::post('/promotions/slow-stock/promote', [SlowStockController::class, 'promote'])->name('promotions.slow-stock.promote');
        Route::put('/promotions/slow-stock/settings', [SlowStockController::class, 'settings'])->name('promotions.slow-stock.settings');
        Route::post('/promotions', [PromotionController::class, 'store'])->name('promotions.store');
        Route::put('/promotions/{promotion}', [PromotionController::class, 'update'])->name('promotions.update');
        Route::post('/promotions/{promotion}/toggle', [PromotionController::class, 'toggle'])->name('promotions.toggle');
        Route::controller(InfluencerController::class)->prefix('influencers')->name('influencers.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/export', 'exportAll')->name('export-all');
            Route::post('/', 'store')->name('store');
            Route::get('/{influencer}', 'show')->name('show');
            Route::put('/{influencer}', 'update')->name('update');
            Route::post('/{influencer}/toggle', 'toggle')->name('toggle');
            Route::get('/{influencer}/export', 'export')->name('export');
            Route::post('/{influencer}/campaigns', 'storeCampaign')->name('campaigns.store');
            Route::put('/{influencer}/campaigns/{campaign}', 'updateCampaign')->name('campaigns.update');
            Route::delete('/{influencer}/campaigns/{campaign}', 'destroyCampaign')->name('campaigns.destroy');
            Route::post('/{influencer}/payouts', 'storePayout')->name('payouts.store');
            Route::delete('/{influencer}/payouts/{payout}', 'destroyPayout')->name('payouts.destroy');
        });
        Route::controller(PriceListController::class)->prefix('price-lists')->name('price-lists.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/{priceList}', 'show')->name('show');
            Route::put('/{priceList}', 'update')->name('update');
            Route::delete('/{priceList}', 'destroy')->name('destroy');
            Route::post('/{priceList}/toggle', 'toggle')->name('toggle');
            Route::post('/{priceList}/items', 'saveItem')->name('items.store');
            Route::put('/{priceList}/items/{item}', 'saveItem')->name('items.update');
            Route::delete('/{priceList}/items/{item}', 'deleteItem')->name('items.destroy');
            Route::match(['post', 'put'], '/{priceList}/bulk', 'bulk')->name('bulk');
            Route::match(['post', 'put'], '/{priceList}/assign', 'assign')->name('assign');
            Route::get('/{priceList}/print', 'print')->name('print');
            Route::get('/{priceList}/pdf', 'pdf')->name('pdf');
            Route::get('/{priceList}/export', 'export')->name('export');
        });
        Route::post('/customer-groups', [CustomerGroupController::class, 'store'])->name('customer-groups.store');
        Route::put('/customer-groups/{group}', [CustomerGroupController::class, 'update'])->name('customer-groups.update');
        Route::delete('/customer-groups/{group}', [CustomerGroupController::class, 'destroy'])->name('customer-groups.destroy');
    });
    Route::get('/labels', [LabelController::class, 'index'])->name('labels.index');
    Route::post('/labels/print', [LabelController::class, 'print'])->name('labels.print');
    Route::get('/labels/print', fn () => redirect()->route('labels.index'))->name('labels.print.get'); // تحديث صفحة الطباعة أو فتحها برابط: ترجع لصفحة الملصقات بدل 405
    Route::get('/serials', [SerialNumberController::class, 'index'])->name('serials.index');
    Route::get('/serials/{serial}', [SerialNumberController::class, 'show'])->where('serial', '[A-Za-z0-9\-_./]{1,60}')->name('serials.show');
    // المنتجات الرقمية (TAS-2775)
    Route::controller(DigitalGoodsController::class)->prefix('digital')->name('digital.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/settings', 'settings')->middleware('can:settings')->name('settings');
        Route::get('/{product}', 'show')->wherePublicId('product')->name('product');
        Route::post('/{product}/codes', 'import')->wherePublicId('product')->name('import');
        Route::post('/{product}/file', 'upload')->wherePublicId('product')->name('upload');
        Route::match(['post', 'put'], '/codes/{code}/void', 'void')->whereNumber('code')->name('void');
        Route::get('/codes/{code}', 'reveal')->whereNumber('code')->name('reveal');
        Route::match(['post', 'put'], '/deliveries/{delivery}/revoke', 'revoke')->whereNumber('delivery')->name('revoke');
        Route::post('/deliveries/{delivery}/email', 'email')->whereNumber('delivery')->middleware('throttle:20,1')->name('email');
    });
    Route::get('/invoices/{invoice}/digital', [DigitalGoodsController::class, 'voucher'])->name('invoices.digital');
    Route::get('/batches', [StockBatchController::class, 'index'])->name('batches.index');
    Route::match(['post', 'put'], '/batches/{batch}/dispose', [StockBatchController::class, 'dispose'])->name('batches.dispose');
    Route::post('/stock-planning/reorder-levels', [ProductController::class, 'autoReorder'])->name('stock-planning.reorder-levels');
    Route::get('/stock-counts', [StockCountController::class, 'index'])->name('stock-counts.index');
    Route::post('/stock-counts', [StockCountController::class, 'store'])->name('stock-counts.store');
    Route::get('/stock-counts/{count}', [StockCountController::class, 'show'])->name('stock-counts.show');
    Route::put('/stock-counts/{count}', [StockCountController::class, 'update'])->name('stock-counts.update');
    Route::post('/stock-counts/{count}/approve', [StockCountController::class, 'approve'])->name('stock-counts.approve');
    Route::post('/stock-counts/{count}/cancel', [StockCountController::class, 'cancel'])->name('stock-counts.cancel');
    Route::get('/stock-counts/{count}/print/{type}', [StockCountController::class, 'print'])->whereIn('type', ['sheet', 'report'])->name('stock-counts.print');
    Route::get('/stock-orders', [StockOrderController::class, 'index'])->name('stock-orders.index');
    Route::post('/stock-orders', [StockOrderController::class, 'store'])->name('stock-orders.store');
    Route::put('/products/{product}/components', [ProductController::class, 'components'])->name('products.components');

    // منطقة الإعدادات: سايد بار خاص، وممنوعة على اللي ما عنده صلاحية إعدادات أو مستخدمين
    Route::prefix('settings')->middleware('can:settings-area')->group(function () {
        Route::get('/home', SettingsController::class)->name('settings.home');
        Route::get('/addons', [AddonController::class, 'index'])->name('addons.index');
        Route::put('/addons/{key}', [AddonController::class, 'update'])->where('key', '[a-z_]+')->name('addons.update');
        Route::post('/addons/{key}/trial', [AddonController::class, 'trial'])->where('key', '[a-z_]+')->middleware('throttle:10,1')->name('addons.trial');
        // خدمات المنصة للتاجر (TAS-3147): الإعلان والترويج بباقات تُدفع مرة
        Route::get('/services', [PlatformServiceController::class, 'index'])->name('platform-services.index');
        Route::post('/services/{service}', [PlatformServiceController::class, 'store'])->whereNumber('service')->middleware('throttle:20,1')->name('platform-services.store');
        Route::get('/services/orders/{order}', [PlatformServiceController::class, 'show'])->wherePublicId('order')->name('platform-services.show');
        Route::delete('/services/orders/{order}', [PlatformServiceController::class, 'cancel'])->wherePublicId('order')->name('platform-services.cancel');
        // رصيد الرسائل (TAS-2883): الشحن والاستهلاك وسجل الرسائل
        Route::get('/message-credits', [MessageCreditController::class, 'show'])->middleware('can:settings')->name('message-credits.show');
        Route::put('/message-credits/alert', [MessageCreditController::class, 'alert'])->middleware('can:settings')->name('message-credits.alert');
        Route::put('/message-credits/reminders', [MessageCreditController::class, 'reminders'])->middleware('can:settings')->name('message-credits.reminders');
        Route::put('/message-credits/texts', [MessageCreditController::class, 'texts'])->middleware('can:settings')->name('message-credits.texts');
        // مزوّد الرسائل الخاص بالتاجر (TAS-3868)
        Route::put('/message-credits/provider', [MessageCreditController::class, 'provider'])->middleware('can:settings')->name('message-credits.provider');
        Route::post('/message-credits/provider/test', [MessageCreditController::class, 'providerTest'])->middleware(['can:settings', 'throttle:5,1'])->name('message-credits.provider.test');
        Route::delete('/message-credits/provider', [MessageCreditController::class, 'providerRemove'])->middleware('can:settings')->name('message-credits.provider.remove');
        // وضع المطعم: الطاولات لكل فرع
        // طوابق الصالة وأقسامها والإنشاء الجماعي (TAS-3616)، للفروع التي فيها صالة فقط
        Route::middleware('can:settings')->controller(DiningLayoutController::class)->prefix('tables')->name('restaurant.tables.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'storeTable')->name('store');
            Route::post('/bulk', 'bulk')->name('bulk');
            Route::post('/floors', 'storeFloor')->name('floors.store');
            Route::put('/floors/{floor}', 'updateFloor')->name('floors.update');
            Route::delete('/floors/{floor}', 'destroyFloor')->name('floors.destroy');
            Route::post('/sections', 'storeSection')->name('sections.store');
            Route::put('/sections/{section}', 'updateSection')->name('sections.update');
            Route::delete('/sections/{section}', 'destroySection')->name('sections.destroy');
            Route::put('/{table}', 'updateTable')->name('update');
            Route::delete('/{table}', 'destroyTable')->name('destroy');
        });
        Route::middleware('can:settings')->controller(RestaurantController::class)->prefix('tables')->name('restaurant.tables.')->group(function () {
            Route::get('/qr', 'qrCards')->name('qr');
            Route::post('/{table}/qr', 'renewQr')->name('qr.renew');
            Route::post('/qr-mode', 'qrMode')->name('qr-mode');
            Route::post('/menu-qr', 'renewMenuQr')->name('menu-qr.renew');
            Route::post('/pay-rules', 'payRules')->name('pay-rules');
            Route::post('/order-pager', 'orderPager')->name('order-pager');
            Route::post('/pos-services', 'posServices')->name('pos-services');
            Route::post('/pos-seating', 'posSeating')->name('pos-seating');
        });
        // صفحة الفروع العامة (TAS-3204): النشر والرابط والفروع الظاهرة وحسابات التواصل وساعات الدوام
        Route::middleware('can:settings')->controller(BranchesPageSettingsController::class)->prefix('branches-page')->name('branches-page-settings.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::put('/', 'update')->name('update');
            Route::put('/{branch}/hours', 'hours')->wherePublicId('branch')->name('hours');
        });
        // المنيو الإلكتروني: رابط قائمة كل فرع ورمزها، وطرق الطلب منها بشروطها
        Route::middleware('can:settings')->controller(MenuSettingsController::class)->prefix('menu')->name('menu-settings.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/layout', 'layout')->name('layout');
            Route::put('/layout', 'saveLayout')->name('layout.save');
            // زر «معاينة» داخل نموذج الحفظ (فيه _method=PUT، مراجعة TAS-2947)، فيقبل المسار الطريقتين
            Route::match(['post', 'put'], '/layout/preview', 'previewLayout')->name('layout.preview');
            Route::post('/layout/copy', 'copyLayout')->name('layout.copy');
            // تصميم المنيو (TAS-2963): القالب والألوان والخطوط والغلاف وشكل الأقسام والأصناف، بمعاينة حية
            Route::get('/design', 'design')->name('design');
            Route::put('/design', 'saveDesign')->name('design.save');
            Route::post('/design/preview', 'previewDesign')->name('design.preview');
            // شعار المتجر في وسط رموز QR (TAS-3806)
            Route::put('/qr-logo', 'qrLogo')->name('qr-logo');
            Route::put('/{branch}', 'update')->wherePublicId('branch')->name('update');
            // امتداد رابط المنيو (TAS-3044)
            Route::put('/{branch}/link', 'link')->wherePublicId('branch')->name('link');
        });
        // تطبيقات التوصيل (TAS-3065): حساب لكل منصة في كل فرع، وربط الأصناف، وتسوية المستحقات
        Route::middleware('can:settings')->controller(DeliveryAppController::class)->prefix('delivery-apps')->name('restaurant.delivery-apps.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('/links', 'link')->name('links.store');
            Route::delete('/links/{link}', 'unlink')->name('links.destroy');
            Route::put('/{channel}', 'update')->wherePublicId('channel')->name('update');
            Route::delete('/{channel}', 'destroy')->wherePublicId('channel')->name('destroy');
            Route::post('/{channel}/rotate', 'rotate')->wherePublicId('channel')->name('rotate');
            Route::post('/{channel}/settle', 'settle')->wherePublicId('channel')->name('settle');
        });
        // أقسام المطبخ: تذكرة وشاشة لكل قسم حسب تصنيف القائمة
        Route::middleware('can:settings')->controller(KitchenStationController::class)->prefix('kitchen-stations')->name('restaurant.stations.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('/skip', 'skip')->name('skip');
            Route::put('/flow', 'flow')->name('flow');
            Route::put('/main', 'main')->name('main');
            Route::put('/labels', [OrderLabelController::class, 'update'])->name('labels');
            Route::get('/labels/preview', [OrderLabelController::class, 'preview'])->name('labels.preview');
            Route::put('/{station}', 'update')->name('update');
            Route::delete('/{station}', 'destroy')->name('destroy');
        });
        // إضافات الأصناف: مجموعات خيارات بأسعار (الحجم، الإضافات، بدون…)
        Route::middleware('can:settings')->controller(ModifierGroupController::class)->prefix('modifiers')->name('restaurant.modifiers.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('/{group}', 'update')->name('update');
            Route::delete('/{group}', 'destroy')->name('destroy');
        });
        // تصميم شاشة العميل (TAS-3478): العام للمنشأة أو الخاص بفرع، بمعاينة حية
        Route::middleware('can:settings')->controller(CustomerScreenDesignController::class)->prefix('customer-screen')->name('customer-screen.')->group(function () {
            Route::get('/', 'index')->name('edit');
            Route::put('/', 'save')->name('save');
            Route::post('/preview', 'preview')->name('preview');
        });
        // قوالب ملصقات الباركود (المقاس وترتيب العناصر والعلامة التجارية والشعار، والافتراضي للمنشأة ولكل جهاز)
        Route::middleware('can:settings')->controller(LabelTemplateController::class)->prefix('print/labels')->name('label-templates.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/preview', 'preview')->name('preview');
            Route::post('/', 'store')->name('store');
            Route::put('/defaults', 'makeDefault')->name('default');
            Route::put('/registers', 'registers')->name('registers');
            Route::put('/{template}', 'update')->wherePublicId('template')->name('update');
            Route::delete('/{template}', 'destroy')->wherePublicId('template')->name('destroy');
        });
        // الطباعة والقوالب: محتوى الفاتورة المطبوعة، وقوالب لكل نوع، والافتراضي للمنشأة ولكل جهاز
        Route::middleware('can:settings')->controller(PrintTemplateController::class)->prefix('print')->name('print-templates.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/sample/{doc}/{format}', 'sample')->where('doc', '[a-z_]+')->whereIn('format', ['a4', '80', '58'])->name('sample');
            Route::put('/standard/{format}', 'updateStandard')->whereIn('format', ['a4', '80', '58'])->name('standard');
            Route::put('/defaults', 'makeDefault')->name('default');
            Route::put('/registers', 'registers')->name('registers');
            Route::put('/{template}', 'update')->wherePublicId('template')->name('update');
            Route::delete('/{template}', 'destroy')->wherePublicId('template')->name('destroy');
        });
        // وثائق المنشأة والفروع (التراخيص والشهادات ومرفقاتها، والتجديد يحفظ السجل)
        Route::middleware('can:settings')->controller(OrgDocumentController::class)->prefix('documents')->name('org-documents.')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::get('/print', 'printList')->name('print-list');
            Route::put('/{document}', 'update')->wherePublicId('document')->name('update');
            Route::post('/{document}/renew', 'renew')->wherePublicId('document')->name('renew');
            Route::delete('/{document}', 'destroy')->wherePublicId('document')->name('destroy');
            Route::get('/{document}/print', 'print')->wherePublicId('document')->name('print');
            Route::get('/{document}/files/{file}', 'file')->wherePublicId('document')->whereNumber('file')->name('file');
            Route::delete('/{document}/files/{file}', 'destroyFile')->wherePublicId('document')->whereNumber('file')->name('file.destroy');
        });
        // ربط بريد المنشأة والفروع (SMTP للإرسال وIMAP للاستقبال) وقوالب الرسائل والإرسال التلقائي
        Route::middleware('can:settings')->controller(MailAccountController::class)->prefix('mail')->name('mail-accounts.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('/templates', 'templates')->name('templates');
            Route::put('/{account}', 'update')->wherePublicId('account')->name('update');
            Route::delete('/{account}', 'destroy')->wherePublicId('account')->name('destroy');
            Route::post('/{account}/check', 'check')->wherePublicId('account')->middleware('throttle:10,1')->name('check');
            Route::post('/{account}/test', 'test')->wherePublicId('account')->middleware('throttle:10,1')->name('test');
            Route::post('/{account}/sync', 'sync')->wherePublicId('account')->middleware('throttle:10,1')->name('sync');
        });
        Route::get('/', StructureController::class)->name('structure');
        // طلب التوثيق (TAS-2958)
        Route::middleware('can:settings')->controller(LegalRequestController::class)->group(function () {
            Route::put('/legal-request', 'update')->name('legal-request.update');
            Route::get('/legal-request/document', 'document')->name('legal-request.document');
            Route::get('/legal-request/id-image', 'idImage')->name('legal-request.id-image');
        });
        // نفاذ في خطوة «الهوية» من طلب التوثيق (TAS-2961)
        Route::middleware('can:settings')->controller(NafathController::class)->group(function () {
            Route::post('/legal-request/nafath', 'start')->middleware('throttle:6,1')->name('legal-request.nafath');
            Route::get('/legal-request/nafath/{nafathRequest}', 'status')->whereNumber('nafathRequest')->middleware('throttle:40,1')->name('legal-request.nafath.status');
        });
        // رمز أبشر في خطوة «الهوية» (TAS-3220)
        Route::middleware('can:settings')->controller(AbsherController::class)->group(function () {
            Route::post('/legal-request/absher', 'send')->middleware('throttle:6,1')->name('legal-request.absher');
            Route::post('/legal-request/absher/{absherOtp}', 'verify')->whereNumber('absherOtp')->middleware('throttle:20,1')->name('legal-request.absher.verify');
        });
        // حساب التسوية للمدفوعات الإلكترونية (TAS-2953): مصدر واحد في «بيانات المنشأة» و«محفظة المدفوعات»
        Route::middleware('can:settings')->controller(PayoutAccountController::class)->group(function () {
            Route::put('/payout-account', 'update')->name('payout-account.update');
            Route::get('/payout-account/certificate', 'certificate')->name('payout-account.certificate');
        });
        Route::middleware('can:settings')->group(function () {
            Route::get('/branches', [BranchController::class, 'index'])->name('branches.index');
            Route::get('/branches/{branch}', [BranchController::class, 'show'])->wherePublicId('branch')->name('branches.show');
            Route::put('/branches/{branch}/brand', [BranchController::class, 'brand'])->wherePublicId('branch')->name('branches.brand');
            // ملكية الفرع وعقد إيجاره وخدماته (TAS-2865)
            Route::controller(BranchCostController::class)->group(function () {
                Route::put('/branches/{branch}/ownership', 'ownership')->wherePublicId('branch')->name('branches.ownership');
                Route::post('/branches/{branch}/leases', 'storeLease')->wherePublicId('branch')->name('branches.leases.store');
                Route::put('/branch-leases/{lease}', 'updateLease')->wherePublicId('lease')->name('branch-leases.update');
                Route::delete('/branch-leases/{lease}', 'destroyLease')->wherePublicId('lease')->name('branch-leases.destroy');
                Route::get('/branch-leases/{lease}/file', 'leaseFile')->wherePublicId('lease')->name('branch-leases.file');
                Route::post('/branches/{branch}/utilities', 'storeUtility')->wherePublicId('branch')->name('branches.utilities.store');
                Route::put('/branch-utilities/{utility}', 'updateUtility')->wherePublicId('utility')->name('branch-utilities.update');
                Route::delete('/branch-utilities/{utility}', 'destroyUtility')->wherePublicId('utility')->name('branch-utilities.destroy');
            });
        });
        Route::put('/establishment', [ManageController::class, 'establishment'])->name('manage.establishment');
        // النطاقات والبيع والسياسات صفحتان مستقلتان في القائمة (TAS-2769)
        Route::get('/domains', [DomainController::class, 'index'])->middleware('can:settings')->name('domains.index');
        // إثبات ملكية النطاق للمنصات الخارجية: وسم meta، وملف الجذر، وسجل TXT (TAS-3281)
        Route::middleware('can:settings')->controller(DomainOwnershipController::class)->group(function () {
            Route::get('/domain-ownership', 'index')->name('domain-ownership.index');
            Route::post('/domain-ownership', 'store')->middleware('throttle:30,1')->name('domain-ownership.store');
            Route::put('/domain-ownership/{verification}', 'update')->wherePublicId('verification')->name('domain-ownership.update');
            Route::delete('/domain-ownership/{verification}', 'destroy')->wherePublicId('verification')->name('domain-ownership.destroy');
            Route::post('/domain-ownership/{verification}/check', 'check')->wherePublicId('verification')->middleware('throttle:20,1')->name('domain-ownership.check');
        });
        // المساعدات الذكية عبر MCP (TAS-2839)
        Route::middleware('can:settings')->controller(AiAssistantController::class)->group(function () {
            Route::get('/ai-assistants', 'index')->name('ai-assistants.index');
            Route::get('/ai-assistants/status', 'status')->name('ai-assistants.status');
            Route::delete('/ai-assistants/assistant/{assistant}', 'disconnect')->where('assistant', 'chatgpt|claude')->name('ai-assistants.disconnect');
            Route::put('/ai-assistants/{grant}', 'update')->name('ai-assistants.update');
            Route::delete('/ai-assistants/{grant}', 'destroy')->name('ai-assistants.destroy');
            Route::post('/ai-assistants/changes/{change}', 'decide')->name('ai-assistants.changes');
            Route::post('/ai-assistants/pause', 'pauseAll')->name('ai-assistants.pause');
            Route::post('/ai-assistants/{grant}/pause', 'pause')->name('ai-assistants.pause-one');
        });
        Route::put('/establishment/domain', [DomainController::class, 'save'])->name('manage.domain');
        Route::post('/establishment/domain/{domain}/verify', [DomainController::class, 'verify'])->name('manage.domain.verify');
        Route::get('/establishment/domain/{domain}/status', [DomainController::class, 'status'])->middleware('throttle:30,1')->name('manage.domain.status');
        Route::put('/establishment/domain/{domain}/redirect', [DomainController::class, 'redirect'])->name('manage.domain.redirect');
        Route::delete('/establishment/domain/{domain}', [DomainController::class, 'destroy'])->name('manage.domain.destroy');
        Route::get('/sales-policies', [SalesPolicyController::class, 'index'])->middleware('can:settings')->name('sales-policies.index');
        Route::put('/sales-policies/{section}', [SalesPolicyController::class, 'update'])->whereIn('section', ['discount', 'returns', 'rounding', 'pos', 'warranty', 'preorder', 'store', 'numbering', 'day'])->name('sales-policies.update');
        Route::put('/activities/{mode}', [ManageController::class, 'activityMode'])->whereIn('mode', ['retail', 'restaurant'])->name('manage.activity-mode');
        Route::post('/activity-access/requests', [ActivityAccessController::class, 'request'])->middleware('throttle:10,1')->name('activity-access.request');
        Route::post('/activity-access/changes', [ActivityAccessController::class, 'change'])->middleware('throttle:10,1')->name('activity-access.change');
        Route::put('/establishment/sales', [ManageController::class, 'salesSettings'])->name('manage.sales-settings');
        Route::put('/establishment/invoice', [ManageController::class, 'invoiceSettings'])->name('manage.invoice-settings');
        Route::put('/establishment/delivery-receipt', [DeliveryReceiptController::class, 'settings'])->name('manage.delivery-receipt');
        Route::post('/manage/{type}', [ManageController::class, 'store'])->whereAlpha('type')->name('manage.store');
        Route::put('/manage/{type}/{id}', [ManageController::class, 'update'])->whereAlpha('type')->whereNumber('id')->name('manage.update');
        Route::get('/registers', RegisterController::class)->name('registers');
        // معاينة الأسعار للعملاء (TAS-2902): الأجهزة ورمز الربط وشاشة الترحيب
        // الطابعات وإعداد الطباعة لكل صندوق وسجل الطباعة (TAS-2886)
        Route::middleware('can:settings')->controller(PrinterController::class)->prefix('printers')->name('printers.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('/registers/{register}', 'register')->name('register');
            Route::post('/jobs/{job}/retry', 'retry')->whereNumber('job')->name('retry');
            Route::get('/{printer}/test', 'test')->wherePublicId('printer')->name('test');
            Route::put('/{printer}', 'update')->wherePublicId('printer')->name('update');
            Route::delete('/{printer}', 'destroy')->wherePublicId('printer')->name('destroy');
        });
        // شاشات العرض الإعلانية (TAS-3379): الشاشات وشرائحها، والرابط العام وتجديده
        Route::middleware('can:settings')->controller(DisplayScreenController::class)->prefix('display-screens')->name('display-screens.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
            Route::get('/{screen}', 'show')->name('show');
            Route::put('/{screen}', 'update')->name('update');
            Route::post('/{screen}/renew', 'renew')->name('renew');
            Route::post('/{screen}/pair', 'pairDevice')->middleware('throttle:20,1')->name('pair');
            Route::post('/{screen}/identify', 'identify')->middleware('throttle:30,1')->name('identify');
            Route::delete('/{screen}', 'destroy')->name('destroy');
            Route::post('/{screen}/slides', 'storeSlide')->name('slides.store');
            Route::put('/{screen}/slides/{slide}', 'updateSlide')->name('slides.update');
            Route::post('/{screen}/slides/{slide}/toggle', 'toggleSlide')->name('slides.toggle');
            Route::post('/{screen}/slides/{slide}/move', 'moveSlide')->name('slides.move');
            Route::delete('/{screen}/slides/{slide}', 'destroySlide')->name('slides.destroy');
        });
        Route::middleware('can:settings')->controller(PriceCheckerController::class)->prefix('price-checkers')->name('price-checkers.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
            Route::put('/settings', 'settings')->name('settings');
            Route::get('/{device}/status', 'status')->name('status');
            Route::post('/{device}/pair', 'reissue')->middleware('throttle:20,1')->name('reissue');
            Route::delete('/{device}', 'destroy')->name('destroy');
        });
        // تطبيق سطح المكتب (TAS-3110): التحميل برابط موقّع قصير المدة، والأجهزة المرتبطة وإبطالها
        Route::middleware('can:settings')->controller(DesktopController::class)->prefix('desktop')->name('desktop.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/download/{platform}', 'download')->whereIn('platform', ['win32', 'darwin'])->middleware(['signed', 'throttle:10,1'])->name('download');
            Route::delete('/devices/{device}', 'revoke')->name('revoke');
        });
        // الدفع الإلكتروني قسم مستقل للمنشأة (TAS-3233): يعمل بلا إضافة المتجر الإلكتروني، والحفظ عبر مسارات صفحة دفع المتجر نفسها
        Route::middleware('can:settings')->controller(OnlinePaymentsController::class)->prefix('online-payments')->name('online-payments.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::put('/addons/{key}', 'addon')->where('key', '[a-z_]+')->name('addon');
            Route::put('/methods/{method}', 'switch')->whereIn('method', OnlinePaymentsController::SWITCHES)->name('switch');
        });
        // الشحن والتوصيل قسم مستقل للمنشأة (TAS-3723): شركات المنصة بسعر التاجر، ومناطق التوصيل وشركاتها
        Route::middleware('can:settings')->controller(ShippingController::class)->prefix('shipping')->name('shipping.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/zones', 'zones')->name('zones');
            Route::put('/carriers/{carrier}', 'save')->name('carriers.update');
            Route::delete('/carriers/{carrier}', 'disable')->name('carriers.destroy');
            // حساب التاجر الخاص لدى الشركة، وشركة توصيل على لفين، والربط السابق (TAS-3760)
            Route::post('/carriers/{carrier}/check', 'check')->middleware('throttle:10,1')->name('carriers.check');
            Route::put('/courier', 'courier')->middleware('throttle:10,1')->name('courier');
            Route::put('/linked/{carrier}', 'legacy')->wherePublicId('carrier')->name('legacy');
            Route::delete('/services/{service}', 'disableService')->whereIn('service', array_keys(\App\Models\PlatformCarrier::SERVICES))->name('services.destroy');
        });
        // جاهزية الشحن الدولي (TAS-3759): رمز التنسيق الجمركي والوزن وبلد المنشأ والوصف لكل صنف يُشحن
        Route::middleware('can:settings')->controller(\App\Http\Controllers\IntlShippingController::class)->prefix('shipping/international')->name('shipping.international')->group(function () {
            Route::get('/', 'index');
            Route::get('/hs-codes', 'hs')->middleware('throttle:120,1')->name('.hs');
            Route::post('/bulk', 'bulk')->name('.bulk');
            Route::post('/import', 'import')->middleware('throttle:10,1')->name('.import');
            Route::put('/{product}', 'update')->name('.update');
        });
        // طرق الدفع بدل الحسابات المالية (TAS-2696)، والرابط القديم يحوّل إليها
        Route::get('/payment-methods', [PaymentMethodController::class, 'index'])->name('accounts');
        Route::redirect('/accounts', '/settings/payment-methods', 301);
        Route::put('/payment-methods/types/{type}', [PaymentMethodController::class, 'saveType'])->whereAlpha('type')->name('payment-methods.type');
        Route::put('/payment-methods/terminals/{terminal}', [PaymentMethodController::class, 'saveTerminal'])->name('payment-methods.terminal');
        Route::middleware('can:settings')->controller(CustomFieldController::class)->prefix('custom-fields')->name('custom-fields.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('/{customField}', 'update')->name('update');
            Route::post('/{customField}/move', 'move')->name('move');
            Route::delete('/{customField}', 'destroy')->name('destroy');
        });
        // تخصيص المظهر: رموز الألوان للفاتح والداكن، والقوالب، والتصدير والاستيراد، والخط، وCSS متقدم منقّى (TAS-2724، TAS-2732)
        Route::middleware('can:settings')->controller(AppearanceController::class)->prefix('appearance')->name('appearance.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::put('/', 'update')->name('update');
            Route::delete('/', 'reset')->name('reset');
            Route::post('/preview', 'preview')->name('preview');
            Route::get('/export', 'export')->name('export');
            Route::post('/import', 'import')->name('import');
        });
        // وضع السائح: الحد الأدنى والجنسية، والتصنيفات والأصناف التي تبقى عليها الضريبة
        Route::middleware('can:settings')->controller(TouristController::class)->prefix('tourist')->name('tourist.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::put('/', 'update')->name('update');
            Route::post('/products', 'addProducts')->name('products.add');
            Route::delete('/products/{product}', 'removeProduct')->name('products.remove');
        });
        Route::get('/taxes', [TaxController::class, 'index'])->name('taxes.index');
        Route::post('/taxes', [TaxController::class, 'store'])->name('taxes.store');
        Route::put('/taxes/pricing', [TaxController::class, 'pricing'])->name('taxes.pricing');
        Route::put('/taxes/prepayments', [TaxController::class, 'prepayments'])->name('taxes.prepayments');
        Route::put('/taxes/{taxRate}', [TaxController::class, 'update'])->wherePublicId('taxRate')->name('taxes.update');
        Route::post('/taxes/{taxRate}/default', [TaxController::class, 'makeDefault'])->name('taxes.default');
        Route::middleware('can:settings')->controller(StoreIntegrationController::class)->prefix('integrations')->name('integrations.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/{provider}', 'save')->whereIn('provider', ['zid', 'salla'])->name('save');
            Route::get('/{provider}/callback', 'callback')->whereIn('provider', ['zid', 'salla'])->name('callback');
            Route::post('/{provider}/sync', 'syncStock')->whereIn('provider', ['zid', 'salla'])->middleware('throttle:10,1')->name('sync');
            Route::post('/{provider}/products', 'importProducts')->whereIn('provider', ['zid', 'salla'])->middleware(['throttle:5,1', 'can:stock'])->name('products');
            Route::post('/{provider}/disconnect', 'disconnect')->whereIn('provider', ['zid', 'salla'])->name('disconnect');
        });
        // الواجهة البرمجية العامة (TAS-3371): مفاتيح المنشأة وسجل الطلبات
        Route::middleware('can:settings')->controller(ApiKeyController::class)->prefix('developers')->name('developers.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/requests', 'requests')->name('requests');
            Route::post('/keys', 'store')->name('keys.store');
            Route::put('/keys/{apiKey}', 'update')->wherePublicId('apiKey')->name('keys.update');
            Route::post('/keys/{apiKey}/rotate', 'rotate')->wherePublicId('apiKey')->name('keys.rotate');
            Route::post('/keys/{apiKey}/revoke', 'revoke')->wherePublicId('apiKey')->name('keys.revoke');
            Route::post('/sandbox', 'sandbox')->middleware('throttle:6,10')->name('sandbox.store');
            Route::delete('/sandbox', 'sandboxDestroy')->name('sandbox.destroy');
        });
        // التطبيقات: المتصلة بالمنشأة، وتطبيقات المطوّر (TAS-3371، المرحلة 5)
        Route::middleware('can:settings')->controller(ApiAppController::class)->prefix('developers')->name('developers.')->group(function () {
            Route::get('/apps', 'index')->name('apps.index');
            Route::post('/apps', 'store')->name('apps.store');
            Route::put('/apps/{app}', 'update')->wherePublicId('app')->name('apps.update');
            Route::post('/apps/{app}/secret', 'secret')->wherePublicId('app')->name('apps.secret');
            Route::delete('/apps/{app}', 'destroy')->wherePublicId('app')->name('apps.destroy');
            Route::post('/connections/{apiKey}/revoke', 'disconnect')->wherePublicId('apiKey')->name('connections.revoke');
        });
        // Webhooks الصادرة (TAS-3371، المرحلة 3)
        Route::middleware('can:settings')->controller(WebhookController::class)->prefix('developers')->name('developers.')->group(function () {
            Route::get('/webhooks', 'index')->name('webhooks.index');
            Route::post('/webhooks', 'store')->name('webhooks.store');
            Route::put('/webhooks/{webhook}', 'update')->wherePublicId('webhook')->name('webhooks.update');
            Route::delete('/webhooks/{webhook}', 'destroy')->wherePublicId('webhook')->name('webhooks.destroy');
            Route::post('/webhooks/{webhook}/toggle', 'toggle')->wherePublicId('webhook')->name('webhooks.toggle');
            Route::post('/webhooks/{webhook}/secret', 'secret')->wherePublicId('webhook')->name('webhooks.secret');
            Route::post('/webhooks/{webhook}/rotate', 'rotate')->wherePublicId('webhook')->name('webhooks.rotate');
            Route::post('/webhooks/{webhook}/test', 'test')->wherePublicId('webhook')->middleware('throttle:20,1')->name('webhooks.test');
            Route::get('/deliveries', 'deliveries')->name('deliveries');
            Route::post('/deliveries/{delivery}/resend', 'resend')->wherePublicId('delivery')->middleware('throttle:30,1')->name('deliveries.resend');
        });
        Route::middleware('can:settings')->controller(OnlineOrderController::class)->group(function () {
            Route::get('/online-stores', 'stores')->name('online-stores.index');
            // قسم المتجر في الإعدادات (TAS-2954): نظرة عامة بالحالة والجاهزية وأقسام المتجر
            Route::get('/online-stores/overview', [StoreOverviewController::class, 'show'])->name('online-stores.overview');
            Route::get('/online-stores/stock-alerts', 'stockAlerts')->name('online-stores.stock-alerts');
            // مشتركو العروض من النوافذ المنبثقة (TAS-2833)
            Route::get('/online-stores/subscribers', 'subscribers')->name('online-stores.subscribers');
            Route::delete('/online-stores/subscribers/{subscriber}', 'unsubscribe')->whereNumber('subscriber')->name('online-stores.subscribers.destroy');
            // السلال المتروكة (TAS-2754)
            Route::get('/online-stores/abandoned-carts', 'abandonedCarts')->name('online-stores.carts');
            Route::put('/online-stores/{store}/cart-recovery', 'cartRecovery')->name('online-stores.cart-recovery');
            Route::post('/online-stores/abandoned-carts/{cart}/remind', 'remindCart')->whereNumber('cart')->middleware('throttle:30,1')->name('online-stores.carts.remind');
        });
        // تقييمات المنتجات (TAS-2843): المراجعة والنشر والإخفاء والرد، وإعدادات كل متجر
        Route::middleware('can:settings')->controller(ProductReviewController::class)->prefix('online-stores')->name('online-stores.reviews')->group(function () {
            Route::get('/reviews', 'index');
            Route::put('/{store}/reviews', 'settings')->name('.settings');
            Route::post('/reviews/{review}/status', 'status')->wherePublicId('review')->name('.status');
            Route::post('/reviews/{review}/reply', 'reply')->wherePublicId('review')->name('.reply');
            Route::get('/reviews/{review}/photo', 'photo')->wherePublicId('review')->name('.photo');
        });
        // البنرات الإعلانية لكل متجر (TAS-2838)
        Route::middleware('can:settings')->controller(StoreBannerController::class)->prefix('online-stores/{store}/banners')->name('online-stores.banners')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store')->name('.store');
            Route::put('/{banner}', 'update')->wherePublicId('banner')->name('.update');
            Route::delete('/{banner}', 'destroy')->wherePublicId('banner')->name('.destroy');
            Route::post('/{banner}/toggle', 'toggle')->wherePublicId('banner')->name('.toggle');
            Route::post('/{banner}/reset', 'resetStats')->wherePublicId('banner')->name('.reset');
        });
        // محفظة مدفوعات المتجر الإلكتروني وتسوياتها (TAS-2771)
        Route::middleware('can:settings')->controller(StoreWalletController::class)->group(function () {
            Route::get('/online-stores/wallet', 'index')->name('online-stores.wallet');
            Route::put('/online-stores/wallet/account', [PayoutAccountController::class, 'update'])->name('online-stores.wallet.account');
            Route::get('/online-stores/wallet/payouts/{payout}', 'payout')->wherePublicId('payout')->name('online-stores.wallet.payout');
            Route::get('/online-stores/payouts', 'payouts')->name('online-stores.payouts');
            Route::put('/online-stores/payouts/cycle', 'cycle')->name('online-stores.payouts.cycle');
            Route::post('/online-stores/payouts/request', 'requestPayout')->middleware('throttle:5,1')->name('online-stores.payouts.request');
        });
        // أدوات التسويق والتحليلات (TAS-4162)
        Route::middleware('can:settings')->controller(StoreMarketingController::class)->prefix('online-stores/{store}/marketing')->name('online-stores.marketing')->group(function () {
            Route::get('/', 'show');
            Route::put('/tools/{tool}', 'saveTool')->where('tool', '[a-z0-9_]+')->name('.tool');
            Route::put('/tools/{tool}/toggle', 'toggleTool')->where('tool', '[a-z0-9_]+')->name('.toggle');
            Route::post('/tools/{tool}/test', 'testTool')->where('tool', '[a-z0-9_]+')->middleware('throttle:10,1')->name('.test');
            Route::put('/events', 'saveEvents')->name('.events');
            Route::put('/catalog', 'saveCatalog')->name('.catalog');
            Route::post('/links', 'saveLink')->name('.links.store');
            Route::put('/links/{link}', 'saveLink')->whereNumber('link')->name('.links.update');
            Route::delete('/links/{link}', 'deleteLink')->whereNumber('link')->name('.links.destroy');
            Route::post('/spends', 'saveSpend')->name('.spends.store');
            Route::delete('/spends/{spend}', 'deleteSpend')->whereNumber('spend')->name('.spends.destroy');
        });
        // مقارنة المنتجات و«شوهدت مؤخرًا» (TAS-2936)
        Route::middleware('can:settings')->controller(StoreCompareController::class)->group(function () {
            Route::get('/online-stores/{store}/compare', 'edit')->name('online-stores.compare');
            Route::put('/online-stores/{store}/compare', 'update')->name('online-stores.compare.update');
        });
        Route::middleware('can:settings')->controller(OnlineOrderController::class)->group(function () {
            Route::post('/online-stores', 'saveStore')->name('online-stores.store');
            Route::put('/online-stores/{store}', 'saveStore')->name('online-stores.update');
            Route::get('/online-stores/{store}/design', 'design')->name('online-stores.design');
            // صفحة الصيانة وحالة المتجر (TAS-2920)
            Route::get('/online-stores/{store}/maintenance', 'maintenance')->name('online-stores.maintenance');
            Route::put('/online-stores/{store}/maintenance', 'saveMaintenance')->name('online-stores.maintenance.update');
            Route::put('/online-stores/{store}/design', 'saveDesign')->name('online-stores.design.update');
            Route::put('/online-stores/{store}/design/device', 'designDevice')->name('online-stores.design.device');
            // شارات ذيل المتجر والعلامات التجارية (TAS-2962)
            Route::post('/online-stores/{store}/badges', [StoreMarkController::class, 'saveBadge'])->name('online-stores.badges.store');
            Route::put('/online-stores/{store}/badges/{badge}', [StoreMarkController::class, 'saveBadge'])->whereNumber('badge')->name('online-stores.badges.update');
            Route::post('/online-stores/{store}/badges/{badge}/action', [StoreMarkController::class, 'badgeAction'])->whereNumber('badge')->name('online-stores.badges.action');
            Route::post('/online-stores/{store}/brands', [StoreMarkController::class, 'saveBrand'])->name('online-stores.brands.store');
            Route::put('/online-stores/{store}/brands/{brand}', [StoreMarkController::class, 'saveBrand'])->whereNumber('brand')->name('online-stores.brands.update');
            Route::post('/online-stores/{store}/brands/{brand}/move', [StoreMarkController::class, 'moveBrand'])->whereNumber('brand')->name('online-stores.brands.move');
            Route::post('/online-stores/{store}/pages', 'savePage')->name('online-stores.pages.store');
            Route::put('/online-stores/{store}/pages/{page}', 'savePage')->name('online-stores.pages.update');
            Route::delete('/online-stores/{store}/pages/{page}', 'deletePage')->name('online-stores.pages.destroy');
            // محرر الصفحات بالأقسام (TAS-2837): المعاينة الفورية ورفع الصور قبل الحفظ
            Route::get('/online-stores/{store}/pages/{page}/edit', 'editPage')->name('online-stores.pages.edit');
            Route::post('/online-stores/{store}/pages/preview', 'previewPage')->name('online-stores.pages.preview');
            Route::post('/online-stores/{store}/pages/image', 'pageImage')->middleware('throttle:30,1')->name('online-stores.pages.image');
            Route::post('/online-stores/{store}/pages/frames', 'pageFrames')->middleware('throttle:40,1')->name('online-stores.pages.frames');
            Route::post('/online-stores/{store}/zones', 'saveZone')->name('online-stores.zones.store');
            Route::put('/online-stores/{store}/zones/{zone}', 'saveZone')->name('online-stores.zones.update');
            Route::delete('/online-stores/{store}/zones/{zone}', 'deleteZone')->name('online-stores.zones.destroy');
        });
        // متجر إضافات المتجر الإلكتروني وشركات الشحن (TAS-2741)
        // المحرر المرئي للمتجر والثيمات (TAS-3757): نسخ مسمّاة من التصميم، تُحرَّر مسودتها وتُعايَن ثم تُنشر
        Route::middleware('can:settings')->controller(StoreThemeController::class)->prefix('online-stores/{store}')->name('online-stores.')->group(function () {
            Route::get('/editor/{theme?}', 'editor')->wherePublicId('theme')->name('editor');
            Route::get('/themes', 'index')->name('themes.index');
            Route::post('/themes', 'store')->name('themes.store');
            Route::put('/themes/{theme}', 'update')->wherePublicId('theme')->name('themes.update');
            Route::delete('/themes/{theme}', 'destroy')->wherePublicId('theme')->name('themes.destroy');
            Route::post('/themes/{theme}/duplicate', 'duplicate')->wherePublicId('theme')->name('themes.duplicate');
            Route::post('/themes/{theme}/publish', 'publish')->wherePublicId('theme')->name('themes.publish');
            Route::put('/themes/{theme}/settings', 'save')->wherePublicId('theme')->middleware('throttle:60,1')->name('themes.save');
            Route::post('/themes/{theme}/draft', 'draft')->wherePublicId('theme')->middleware('throttle:240,1')->name('themes.draft');
            Route::post('/themes/{theme}/versions/{version}/restore', 'restore')->wherePublicId('theme')->whereNumber('version')->name('themes.restore');
        });
        Route::middleware('can:settings')->controller(StoreAddonController::class)->prefix('online-stores/{store}')->name('online-stores.')->group(function () {
            Route::get('/addons', 'index')->name('addons');
            Route::get('/payments', 'payments')->name('payments');
            // صفحة الشحن للمتجر صارت «الإعدادات ← الشحن والتوصيل» (TAS-3760): الرابط القديم يحوّل إليها
            Route::get('/shipping', 'shipping')->name('shipping');
            Route::put('/addons/{key}', 'toggle')->where('key', '[a-z_]+')->name('addons.update');
            Route::post('/carriers', 'saveCarrier')->name('carriers.store');
            Route::put('/carriers/{carrier}', 'saveCarrier')->name('carriers.update');
            Route::delete('/carriers/{carrier}', 'deleteCarrier')->name('carriers.destroy');
            Route::post('/carriers/{carrier}/check', 'checkCarrier')->name('carriers.check');
            Route::put('/payments/cod', 'saveCod')->name('payments.cod');
            Route::put('/payments/rules', 'saveRules')->name('payments.rules');
            Route::post('/payments/{method}/check', 'checkPayment')->whereIn('method', Bnpl::keys())->middleware('throttle:10,1')->name('payments.check');
            Route::put('/payments/card/brands/{brand}', 'saveBrand')->whereIn('brand', array_keys(\App\Services\StorePayments::CARD_BRANDS))->name('payments.brand');
            Route::put('/payments/{method}', 'savePayment')->whereIn('method', ['card', ...Bnpl::keys()])->name('payments.update');
            Route::post('/payments/approval', 'requestApproval')->name('payments.approval');
            Route::put('/lfeen-pay', 'saveLfeenPay')->name('lfeen-pay.update');
            Route::put('/pos-link', 'savePosLink')->name('pos-link.update');
        });
        Route::get('/loyalty', [LoyaltyController::class, 'index'])->name('loyalty.index');
        Route::put('/loyalty', [LoyaltyController::class, 'update'])->name('loyalty.update');
        Route::put('/loyalty/cashback', [CashbackController::class, 'update'])->name('loyalty.cashback');
        Route::put('/loyalty/referral', [LoyaltyController::class, 'referral'])->name('loyalty.referral');
        Route::match(['post', 'put'], '/loyalty/cashouts/{cashout}/pay', [LoyaltyController::class, 'payCashout'])->name('loyalty.cashouts.pay');
        Route::match(['post', 'put'], '/loyalty/cashouts/{cashout}/reject', [LoyaltyController::class, 'rejectCashout'])->name('loyalty.cashouts.reject');
        Route::get('/loyalty/card', [LoyaltyCardController::class, 'index'])->name('loyalty.card');
        Route::put('/loyalty/card', [LoyaltyCardController::class, 'update'])->name('loyalty.card.update');
        Route::post('/loyalty/goals', [LoyaltyController::class, 'saveGoal'])->name('loyalty.goals.store');
        Route::put('/loyalty/goals/{key}', [LoyaltyController::class, 'saveGoal'])->name('loyalty.goals.update');
        Route::delete('/loyalty/goals/{key}', [LoyaltyController::class, 'destroyGoal'])->name('loyalty.goals.destroy');
        Route::post('/loyalty/tiers', [LoyaltyController::class, 'saveTier'])->name('loyalty.tiers.store');
        Route::put('/loyalty/tiers/{key}', [LoyaltyController::class, 'saveTier'])->name('loyalty.tiers.update');
        Route::delete('/loyalty/tiers/{key}', [LoyaltyController::class, 'destroyTier'])->name('loyalty.tiers.destroy');
        Route::put('/loyalty/rates', [LoyaltyController::class, 'rates'])->name('loyalty.rates');
        Route::post('/loyalty/boosts', [LoyaltyController::class, 'saveBoost'])->name('loyalty.boosts.store');
        Route::put('/loyalty/boosts/{key}', [LoyaltyController::class, 'saveBoost'])->name('loyalty.boosts.update');
        Route::delete('/loyalty/boosts/{key}', [LoyaltyController::class, 'destroyBoost'])->name('loyalty.boosts.destroy');
        Route::get('/zatca', [ZatcaController::class, 'index'])->name('zatca.index');
        Route::post('/zatca/branches/{branch}', [ZatcaController::class, 'prepare'])->name('zatca.prepare');
        Route::post('/zatca/egs/{egs}/otp', [ZatcaController::class, 'otp'])->name('zatca.otp');
        Route::post('/zatca/egs/{egs}/checks', [ZatcaController::class, 'checks'])->name('zatca.checks');
        Route::post('/zatca/egs/{egs}/activate', [ZatcaController::class, 'activate'])->name('zatca.activate');
        Route::post('/zatca/egs/{egs}/{action}', [ZatcaController::class, 'state'])->whereIn('action', ['deactivate', 'reactivate', 'reset'])->name('zatca.state');
        Route::post('/zatca/run', [ZatcaController::class, 'run'])->name('zatca.run');
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::post('/users/{user}/invite', [UserController::class, 'invite'])->name('users.invite');
        Route::get('/roles', [UserController::class, 'roles'])->name('roles.index');
        Route::post('/roles', [UserController::class, 'storeRole'])->name('roles.store');
        Route::put('/roles/{role}', [UserController::class, 'updateRole'])->name('roles.update');
        Route::delete('/roles/{role}', [UserController::class, 'destroyRole'])->name('roles.destroy');
    });
});

// ملف إثبات ملكية النطاق في جذر نطاق المنشأة الخاص (shop.mystore.com/google1234.html، TAS-3281)؛ على نطاق المنصة 404
Route::get('/{verifyFile}', [DomainOwnershipController::class, 'file'])->where('verifyFile', DomainOwnership::FILE_PATTERN)
    ->middleware('throttle:60,1')->name('domain-verify-file');
