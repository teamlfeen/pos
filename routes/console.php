<?php

use App\Accounting\Ledger;
use App\Accounting\LedgerAudit;
use App\Integrations\Stores\StoreSync;
use App\Models\Establishment;
use App\Models\PlatformAdmin;
use App\Models\StoreIntegration;
use App\Models\ZatcaEgsUnit;
use App\Platform\Reminders;
use App\Services\GiftCardService;
use App\Services\Loyalty;
use App\Services\PrepaymentService;
use App\Services\SmartReorder;
use App\Support\DatabaseCopier;
use App\Zatca\Reporter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

// إرسال الفواتير الموقّعة للهيئة (الإبلاغ خلال 24 ساعة) — يشتغل كل دقيقة
Artisan::command('zatca:report {--limit=50} {--invoice=}', function (Reporter $reporter) {
    // الشهادات المنتهية توقف التوقيع
    $expired = ZatcaEgsUnit::whereIn('status', ['active', 'suspended'])->where('certificate_expires_at', '<', now())->update(['status' => 'expired']);
    $r = $reporter->run((int) $this->option('limit'), $this->option('invoice') ? (int) $this->option('invoice') : null);
    $this->info("أُرسلت {$r['sent']}: مقبولة {$r['accepted']}، لم تنجح {$r['failed']}".($expired ? "، وحدات انتهت شهادتها {$expired}" : ''));
})->purpose('إبلاغ/اعتماد الفواتير المعلقة لدى هيئة الزكاة');

Schedule::command('zatca:report')->everyMinute()->withoutOverlapping();

// طلبات المنيو المجدولة تصل المطبخ قبل موعدها بمدة التحضير (TAS-2965)
Artisan::command('restaurant:release-scheduled', function (\App\Services\RestaurantOrders $orders) {
    // عروض التعديل التي انتهت مهلتها تُغلق أولًا فيصل الطلب الأصلي في موعده (TAS-3403)
    app(\App\Services\MenuOrderChanges::class)->expire();
    $n = $orders->releaseScheduled();
    if ($n) {
        $this->info("أُرسل إلى المطبخ {$n} طلب مجدول");
    }
})->purpose('إرسال طلبات المنيو المجدولة إلى المطبخ في وقت تحضيرها');
Schedule::command('restaurant:release-scheduled')->everyMinute()->withoutOverlapping();

// الخزائن الذكية (TAS-3370): تذكير قبل انتهاء الحفظ بيوم، وما انتهت مدته يصير «قيد الإرجاع» حتى سحبه
Artisan::command('courier:lockers-expire', function () {
    $r = \App\Courier\Lockers::expire();
    $this->info("reminded {$r['reminded']}, expired {$r['expired']}");
})->purpose('الخزائن الذكية: تذكير قبل انتهاء الحفظ، وإرجاع ما انتهت مدته');
Schedule::command('courier:lockers-expire')->hourly()->withoutOverlapping();
// النطاقات غير المكتملة كل 5 دقائق، والمكتملة يوميًا (تحديث حالة الشهادة دون زر، TAS-2769)
Schedule::command('domains:refresh')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('domains:refresh --all')->dailyAt('04:10')->timezone(config('app.display_timezone'));

// إعادة بناء القيود التلقائية من المستندات (آمن للتكرار)
Artisan::command('accounting:rebuild {establishment?}', function (Ledger $ledger) {
    $ids = $this->argument('establishment') ? [(int) $this->argument('establishment')] : Establishment::pluck('id')->all();
    foreach ($ids as $id) {
        $r = $ledger->rebuild($id);
        $this->info("المنشأة {$id}: رُحّل {$r['documents']} مستند — {$r['entries']} قيد");
    }
})->purpose('إعادة ترحيل القيود التلقائية لكل المستندات');

// إطفاء المصروفات المدفوعة مقدماً: قسط كل شهر يُرحَّل أول يوم فيه (ويلحق أي شهر فات)
Artisan::command('prepaid:amortize', function (PrepaymentService $service) {
    $this->info('أشهر مُطفأة: '.$service->amortizeAll());
})->purpose('إطفاء المستحق من المصروفات المدفوعة مقدماً حتى الشهر الحالي');
Schedule::command('prepaid:amortize')->dailyAt('00:10')->timezone(config('app.display_timezone'));

// التقارير المخصصة المجدولة بالبريد (TAS-3128): يوميًا وأسبوعيًا (الأحد) وشهريًا (أول الشهر)
Artisan::command('reports:send-scheduled', function (\App\Services\ScheduledReports $service) {
    $this->info('تقارير مرسلة: '.$service->sendDue());
})->purpose('إرسال التقارير المخصصة المجدولة بالبريد');
Schedule::command('reports:send-scheduled')->dailyAt('07:00')->timezone(config('app.display_timezone'));

Artisan::command('loyalty:expire', function (Loyalty $loyalty) {
    $this->info('نقاط منتهية: '.$loyalty->expire());
})->purpose('إنهاء نقاط الولاء اللي فات تاريخها');
Schedule::command('loyalty:expire')->dailyAt('00:20')->timezone(config('app.display_timezone'));

Artisan::command('loyalty:birthday', function (Loyalty $loyalty) {
    $this->info('هدايا عيد ميلاد: '.$loyalty->birthdayGifts());
})->purpose('إضافة نقاط هدية عيد الميلاد للعملاء اللي عيدهم اليوم');
Schedule::command('loyalty:birthday')->dailyAt('00:25')->timezone(config('app.display_timezone'));

Artisan::command('cashback:expire', function (\App\Services\Cashback $cashback) {
    $this->info('كاش باك منتهٍ: '.number_format($cashback->expire(), 2));
})->purpose('إنهاء دفعات الكاش باك التي فات تاريخها');
Schedule::command('cashback:expire')->dailyAt('00:22')->timezone(config('app.display_timezone'));

Artisan::command('lfeen-points:expire', function (\App\Services\LfeenPointsService $points) {
    $this->info('نقاط لفين منتهية: '.number_format($points->expire()));
})->purpose('إنهاء دفعات نقاط لفين التي فات تاريخها (TAS-3375)');
Schedule::command('lfeen-points:expire')->dailyAt('00:23')->timezone(config('app.display_timezone'));

Artisan::command('lfeen-points:settle {month? : الشهر بالصيغة 2026-11، والافتراضي الشهر الماضي}', function (\App\Services\LfeenPointsService $points) {
    $month = $this->argument('month');
    if ($month && ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
        $this->error('الشهر بالصيغة 2026-11.');

        return 1;
    }
    $this->info('تسويات نقاط لفين: '.$points->settle($month));
})->purpose('إعداد تسويات نقاط لفين الشهرية مع المتاجر (TAS-3375)');
Schedule::command('lfeen-points:settle')->monthlyOn(1, '01:10')->timezone(config('app.display_timezone'));

Artisan::command('discount-cards:renew', function (\App\Services\DiscountCards $cards) {
    $this->info('طلبات تجديد: '.$cards->renewDue());
})->purpose('طلبات تجديد بطاقات الخصم المتجددة قبل انتهائها بثلاثة أيام (TAS-3374)');
Schedule::command('discount-cards:renew')->dailyAt('09:00')->timezone(config('app.display_timezone'));

Artisan::command('gift-cards:expire', function (GiftCardService $service) {
    $this->info('بطاقات انتهت: '.$service->expire());
})->purpose('إنهاء بطاقات الهدايا اللي فات تاريخها وتحويل رصيدها لإيراد');
Schedule::command('gift-cards:expire')->dailyAt('00:25')->timezone(config('app.display_timezone'));

// الطلبيات الذكية: تنبيه يومي بالنواقص حسب المورد، أو مسودات أوامر شراء (حسب إعداد المنشأة)
Artisan::command('stock:smart-reorder {establishment?}', function (SmartReorder $service) {
    $ests = Establishment::when($this->argument('establishment'), fn ($q, $id) => $q->whereKey($id))->get();
    foreach ($ests as $est) {
        // حدود الطلب الديناميكية من سرعة البيع ومدة التوريد أولًا لمن فعّلها (TAS-3968)
        $levels = \App\Services\StockTurnover::runDaily($est);
        if ($levels) {
            $this->info("{$est->name}: حُدّث حد الطلب لـ {$levels} صنف");
        }
        [$items, $suppliers, $drafts] = $service->runDaily($est);
        $this->info("{$est->name}: {$items} صنف، {$suppliers} مورد، مسودات {$drafts}");
    }
})->purpose('الطلبيات الذكية اليومية (تنبيه أو مسودات أوامر شراء)');
Schedule::command('stock:smart-reorder')->dailyAt('07:00')->timezone(config('app.display_timezone'));

Artisan::command('accounting:check {establishment?} {--save : حفظ النتيجة وإشعار المحاسبين عند وجود فرق}', function () {
    $ids = $this->argument('establishment') ? [(int) $this->argument('establishment')] : Establishment::pluck('id')->all();
    $bad = 0;
    foreach ($ids as $id) {
        $this->info("المنشأة #{$id}");
        if ($this->option('save')) {
            $failed = LedgerAudit::daily(Establishment::findOrFail($id));
            $bad += count($failed);
            $this->line($failed ? '  ✗ '.implode('، ', $failed) : '  ✓ كل الفحوص سليمة');

            continue;
        }
        foreach (LedgerAudit::run($id) as $c) {
            $bad += $c['ok'] ? 0 : 1;
            $this->line(($c['ok'] ? '  ✓ ' : '  ✗ ').$c['label'].($c['diff'] !== null ? " — الدفاتر {$c['ledger']} / الفعلي {$c['actual']} / الفرق {$c['diff']}" : '').' — '.$c['note']);
        }
    }

    return $bad ? 1 : 0;
})->purpose('فحص سلامة الدفاتر: توازن القيود والمستندات بدون قيد ومطابقة حسابات المراقبة');
Schedule::command('accounting:check --save')->dailyAt('03:00')->timezone(config('app.display_timezone'));

// ربط المتاجر الخارجية: الكميات المتوفرة تُرسل إلى زد/سلة حسب SKU
Artisan::command('integrations:sync-stock', function () {
    foreach (StoreIntegration::where('status', 'connected')->where('sync_stock', true)->get() as $integration) {
        try {
            $n = app(StoreSync::class)->pushStock($integration);
            $this->info("{$integration->provider} #{$integration->id}: {$n}");
        } catch (Throwable $e) {
            $this->error("{$integration->provider} #{$integration->id}: ".$e->getMessage());
        }
    }
})->purpose('إرسال المخزون إلى المتاجر الخارجية المربوطة');
Schedule::command('integrations:sync-stock')->everyFifteenMinutes()->withoutOverlapping();

// تتبع الشحنات المفتوحة لدى شركات الشحن المربوطة آليًا (TAS-2741): كل ساعة للشحنة التي لم تُحدَّث منذ 50 دقيقة
Artisan::command('shipping:track', function (App\Services\OnlineOrderService $orders) {
    App\Models\OnlineOrder::query()->with('carrier')->whereNotNull('awb')->where('status', 'out_for_delivery')
        ->whereNotIn('shipment_status', App\Shipping\Carrier::FINAL)
        ->where(fn ($q) => $q->whereNull('tracked_at')->orWhere('tracked_at', '<', now()->subMinutes(50)))
        ->orderBy('tracked_at')->limit(200)->get()
        ->filter(fn ($o) => $o->carrier && App\Shipping\Carriers::driver($o->carrier)->automatic())
        ->each(function ($o) use ($orders) {
            try {
                $orders->track($o);
            } catch (Illuminate\Validation\ValidationException $e) {
                $this->warn($o->number.': '.collect($e->errors())->flatten()->first());
            }
        });
    // فاتورة الطلب المدفوع الذي وصلت شحنته ولم تصدر فاتورته آليًا لعدم وجود وردية مفتوحة وقتها (BUG-4955)
    App\Models\OnlineOrder::query()->whereNotNull('shipping_carrier_id')->where('status', 'out_for_delivery')->whereNotNull('delivered_at')->whereNull('invoice_id')
        ->limit(200)->get()->each(fn ($o) => $orders->autoInvoice($o));
})->purpose('تحديث حالة الشحنات من شركات الشحن');
Schedule::command('shipping:track')->hourly()->withoutOverlapping();

// «نبّهني عند التوفر» (TAS-2781): فحص احتياطي لما عاد متاحًا دون حركة مخزون (إلغاء طلب حرّر حجزًا، أو مزامنة)
Artisan::command('stock-alerts:check', function () {
    $this->info(__('أُرسل :n تنبيه', ['n' => App\Services\StockAlerts::notify()]));
})->purpose('إرسال تنبيهات التوفر لطلبات المتجر الإلكتروني');
Schedule::command('stock-alerts:check')->everyThirtyMinutes()->withoutOverlapping();

// السلة المتروكة (TAS-2754): تعليم السلال بلا نشاط بعد مدة كل متجر، ثم التذكير التلقائي إن فعّله التاجر
Artisan::command('carts:abandon', function () {
    [$marked, $sent] = App\Services\StoreCarts::sweep();
    $this->info(__('سلال متروكة جديدة: :m، وتذكيرات: :s', ['m' => $marked, 's' => $sent]));
})->purpose('تعليم السلال المتروكة في المتجر الإلكتروني وإرسال التذكير التلقائي');
Schedule::command('carts:abandon')->everyFifteenMinutes()->withoutOverlapping();

// خانات الزيارات الحية في لوحة التحكم (TAS-3769) لا تلزم بعد يومين
Artisan::command('store-stats:prune-live', function () {
    $this->info(__('حُذفت :n خانة زيارات حية قديمة', ['n' => App\Services\StoreStats::pruneLive()]));
})->purpose('حذف خانات الزيارات الحية القديمة من إحصاءات المتجر');
Schedule::command('store-stats:prune-live')->dailyAt('04:35')->timezone(config('app.display_timezone'));

// طلب تقييم المشتريات (TAS-2843): رسالة نصية بعد اكتمال الطلب بالمدة التي يضبطها التاجر، مرة لكل طلب
Artisan::command('reviews:request', function () {
    $this->info(__('أُرسل :n طلب تقييم', ['n' => app(App\Services\ProductReviews::class)->sendRequests()]));
})->purpose('إرسال رسائل طلب تقييم المنتجات بعد اكتمال طلبات المتجر الإلكتروني');
Schedule::command('reviews:request')->everyThirtyMinutes()->withoutOverlapping();

// نقل قاعدة SQLite القديمة إلى القاعدة الحالية (MySQL): المخطط من الترحيلات ثم البيانات كما هي
Artisan::command('db:import-sqlite {path : ملف database.sqlite} {--fresh : تشغيل migrate:fresh على القاعدة الحالية أولًا} {--force}', function () {
    $to = DB::connection();
    $from = DatabaseCopier::sqlite($this->argument('path'));
    if ($to->getDriverName() === 'sqlite' && realpath($to->getDatabaseName()) === realpath($from->getDatabaseName())) {
        $this->error('المصدر والهدف القاعدة نفسها.');

        return 1;
    }
    if (! $this->option('force') && ! $this->confirm("ستُمسح كل البيانات في {$to->getDatabaseName()} ({$to->getDriverName()}) وتُستبدل ببيانات الملف. متابعة؟")) {
        return 1;
    }
    if ($this->option('fresh')) {
        $this->call('migrate:fresh', ['--force' => true]);
    }
    $copier = new DatabaseCopier($from, $to);
    [, $extra] = $copier->migrationGap();
    if ($extra) {
        $this->warn('ترحيلات أحدث في الهدف فقط (أعمدتها الجديدة تأخذ القيم الافتراضية): '.count($extra));
    }
    $counts = $copier->copy(progress: fn ($t, $n) => $this->line("  {$t}: {$n}"));
    $bad = array_filter($counts, fn ($c) => $c[0] !== $c[1]);
    foreach ($bad as $t => [$a, $b]) {
        $this->error("  ✗ {$t}: المصدر {$a} / الهدف {$b}");
    }
    $this->info(($bad ? '✗' : '✓').' نُقل '.array_sum(array_column($counts, 1)).' صفًا من '.count($counts).' جدولًا.');

    return $bad ? 1 : 0;
})->purpose('نقل بيانات ملف SQLite إلى القاعدة الحالية (مثل MySQL) مع مطابقة عدد الصفوف');

// مشرف المنصة (/admin): ينشئه أو يغيّر كلمة مروره
Artisan::command('platform:admin {email} {--name=مشرف المنصة} {--password=}', function () {
    $password = $this->option('password') ?: Str::password(14, symbols: false);
    $admin = PlatformAdmin::query()->updateOrCreate(['email' => $this->argument('email')], ['name' => $this->option('name'), 'password' => $password, 'is_active' => true]);
    $this->info('المشرف: '.$admin->email.($this->option('password') ? '' : '  كلمة المرور: '.$password));
})->purpose('إنشاء مشرف للمنصة أو تغيير كلمة مروره');

// المنصة: تنبيه المالك بالبريد وفي الجرس قبل انتهاء التجربة أو الاشتراك بـ 3 أيام (مرة لكل تاريخ انتهاء)
Artisan::command('platform:remind', function () {
    $this->info('تنبيهات الانتهاء: '.app(Reminders::class)->expiring());
    $this->info('تنبيهات الإضافات: '.\App\Platform\AddonLedger::remind()); // TAS-2882
})->purpose('تنبيه أصحاب المتاجر قبل انتهاء التجربة أو الاشتراك أو اشتراك إضافة');
Schedule::command('platform:remind')->dailyAt('09:00')->timezone(config('app.display_timezone'));

// الدفع الإلكتروني: التجديد التلقائي من البطاقة المحفوظة مع إعادة المحاولة، ومتابعة الدفعات التي لم تعد نتيجتها
Artisan::command('billing:renew', function () {
    $billing = app(\App\Payments\Billing::class);
    // رصيد الخدمات أولًا (TAS-3762): الشحن التلقائي تحت الحد، وتنبيه الانخفاض قبل التجديد
    $w = \App\Platform\ServiceBalance::watch($billing);
    $r = $billing->renewDue();
    $this->info('التجديد التلقائي: نجح '.$r['renewed'].'، ولم ينجح '.$r['failed'].'. الدفعات المتابعة: '.$billing->reconcile().'. رصيد الخدمات: شحن تلقائي '.$w['topped'].'، وتنبيه '.$w['alerted']);
})->purpose('تجديد الاشتراكات والإضافات من رصيد الخدمات والبطاقات المحفوظة');
Schedule::command('billing:renew')->hourly()->withoutOverlapping();

// مدفوعات المتجر الإلكتروني (TAS-2771): متابعة الدفعات التي لم تعد نتيجتها وإغلاق الطلبات المتروكة بلا دفع، والتسوية الأسبوعية
Artisan::command('store-payments:reconcile', function (\App\Services\StorePayments $payments) {
    $this->info('الطلبات المتابعة: '.$payments->reconcile());
})->purpose('متابعة دفعات طلبات المتجر الإلكتروني');
Schedule::command('store-payments:reconcile')->everyTwoMinutes()->withoutOverlapping();
// بوابة دفع لفين (TAS-3546): المنشأة ذات حساب التسوية المعتمد تُسجَّل تلقائيًا متى اكتمل ما ينقصها بعد الاعتماد (بريد المالك مثلًا)
Artisan::command('lfeen-pay:enroll', function (\App\Payments\LfeenPayments\Merchants $merchants, \App\Payments\LfeenPayments\Client $client) {
    if (! $client->configured()) {
        return;
    }
    $done = \App\Models\LfeenPayMerchant::query()->where('mode', $client->mode())->whereNotNull('merchant_id')->pluck('establishment_id');
    $n = 0;
    \App\Models\Establishment::query()->whereNotIn('id', $done)
        ->whereIn('id', \App\Models\StorePayoutAccount::query()->where('status', 'approved')->select('establishment_id'))
        ->each(function (\App\Models\Establishment $est) use ($merchants, &$n) {
            if (! $merchants->missing($est)) {
                $merchants->enrollQuietly($est);
                $n++;
            }
        });
    $this->info('المنشآت المرسلة: '.$n);
})->purpose('تسجيل المنشآت المكتملة لدى بوابة دفع لفين');
Schedule::command('lfeen-pay:enroll')->hourly()->withoutOverlapping();
// كل منشأة في موعد دورتها (يومية، أو أسبوعية في يوم المنصة، أو شهرية أول الشهر؛ و«عند الطلب» من صفحة التسويات) — TAS-3012
Artisan::command('store-payouts:prepare {--force : كل المنشآت بلا انتظار موعد دورتها}', function (\App\Services\StorePayments $payments) {
    $this->info('التسويات المنشأة: '.$payments->preparePayouts(null, ! $this->option('force')));
})->purpose('إنشاء تسويات مدفوعات المتاجر المستحقة');
Schedule::command('store-payouts:prepare')->dailyAt('06:00')->timezone(config('app.display_timezone'));

// البريد (TAS-2689): جلب الرسائل الواردة لكل حساب مفعّل الاستقبال وربطها بالسلاسل والعملاء والموردين
Artisan::command('mail:sync', function (\App\Mailbox\InboxSync $inbox) {
    foreach ($inbox->syncAll() as $id => $n) {
        $this->line("#{$id}: ".($n === null ? 'خطأ' : "{$n} رسالة"));
    }
})->purpose('جلب البريد الوارد (IMAP)');
Schedule::command('mail:sync')->everyFiveMinutes()->withoutOverlapping();

// TAS-2913: حذف روابط رفع المساعد الذكي وملفاتها بعد يوم من إنشائها
Artisan::command('mcp:prune-uploads', function () {
    $this->info('روابط محذوفة: '.\App\Models\McpUpload::prune());
})->purpose('حذف روابط رفع المساعد الذكي المنتهية وملفاتها');
Schedule::command('mcp:prune-uploads')->dailyAt('04:10')->timezone(config('app.display_timezone'));

// TAS-2924: مرفقات نماذج الطلب التي لم تُربط بطلب خلال يومين تُحذف مع ملفاتها
Schedule::command('model:prune', ['--model' => [\App\Models\OrderUpload::class, \App\Models\McpCall::class, \App\Models\LfeenPaymentCall::class, \App\Models\NafathCall::class, \App\Models\AbsherOtp::class, \App\Models\ApiSession::class, \App\Models\ApiRequest::class, \App\Models\ApiIdempotencyKey::class, \App\Models\ApiWebhookDelivery::class, \App\Models\ApiEvent::class]])->dailyAt('04:20')->timezone(config('app.display_timezone'));

// التذكير الآلي للعملاء (TAS-2883): استلام المؤجَّر وإرجاعه برسالة أو اتصال آلي من رصيد الرسائل، وإعادة المحاولات
Artisan::command('reminders:send', function () {
    $this->info('التذكيرات المرسلة: '.\App\Services\AutoReminders::run());
})->purpose('إرسال التذكيرات الآلية للعملاء التي حان وقتها');
Schedule::command('reminders:send')->everyTenMinutes()->withoutOverlapping();

// حسابات المعاينة (TAS-3060): منشأة لكل نشاط بمتجر منشور وأصناف بصور وعملاء ومبيعات. الموجود يبقى كما هو
Artisan::command('demo:accounts {keys?* : مفاتيح الحسابات، وبلا مفتاح كلها} {--password=Demo@2026}', function (\App\Platform\DemoAccounts $demo) {
    $keys = $this->argument('keys') ?: array_keys(\App\Platform\DemoAccounts::profiles());
    $rows = [];
    foreach ($keys as $key) {
        $r = $demo->create($key, (string) $this->option('password'));
        $rows[] = [$key, $r['name'], $r['email'], $r['status'] === 'created' ? $this->option('password') : '(موجود)', $r['store'], \App\Platform\DemoAccounts::enterUrl($key)];
    }
    // enter = رابط الدخول المباشر إلى لوحة التحكم (TAS-3174)
    $this->table(['key', 'name', 'email', 'password', 'store', 'enter'], $rows);
})->purpose('Create one preview account per business activity, each with a published online store and sample data');

// مكتبة المنتجات الاستهلاكية في السعودية من Open Food Facts (TAS-2983): دفعات تُستأنف من حيث توقفت، ودورة تحديث كاملة كل أسبوع تقريبًا
Artisan::command('library:import-off {--pages=50 : عدد الصفحات في هذا التشغيل (100 صنف لكل صفحة)}', function (\App\Services\LibraryImport\OpenFoodFacts $off) {
    try {
        $r = $off->run(max(1, (int) $this->option('pages')));
    } catch (\Throwable $e) {
        $off->fail($e->getMessage());
        $this->error($e->getMessage());

        return 1;
    }
    $this->info(($r['done'] ? 'اكتملت الدورة' : 'يُستأنف لاحقًا من '.($r['queue'][0] ?? '').'* صفحة '.$r['page']).": أُضيف {$r['added']}، وحُدِّث {$r['updated']}، وتُخطّي {$r['skipped']}. أصناف المكتبة: {$r['items']}.");
})->purpose('Import Saudi consumer products from Open Food Facts into the product library (resumable batches)');
Schedule::command('library:import-off', ['--pages' => 40])->hourlyAt(17)->between('01:00', '06:00')->timezone(config('app.display_timezone'))->withoutOverlapping();

// تدقيق مكتبة المنتجات (TAS-3103): تطبيع أصناف المصادر المفتوحة وفحص القاعدة وتعليم المكرر، بعد دفعات الاستيراد كل يوم
Artisan::command('library:audit {--normalize : إعادة كتابة أصناف المصادر المفتوحة بالقاعدة قبل الفحص} {--library= : مفتاح مكتبة واحدة}', function (\App\Services\LibraryAudit $audit) {
    $rows = [];
    foreach (\App\Models\ProductLibrary::query()->when($this->option('library'), fn ($q, $k) => $q->where('key', $k))->orderBy('id')->get() as $library) {
        $before = $audit->stats($library);
        $changed = $this->option('normalize') && $library->source !== 'manual' ? $audit->normalize($library) : 0;
        $after = $audit->audit($library);
        $rows[] = [$library->key, $after['total'], $before['valid'].' → '.$after['valid'], $changed,
            collect($after['issues'])->filter()->map(fn ($n, $k) => "$k:$n")->join(' ')];
    }
    $this->table(['library', 'items', 'valid', 'normalized', 'issues'], $rows);
})->purpose('Normalize open-source library items, check the naming rule and flag duplicates');
Schedule::command('library:audit', ['--normalize'])->dailyAt('06:30')->timezone(config('app.display_timezone'))->withoutOverlapping();

// حجز المواعيد (TAS-2981): المواعيد التي انتهت مهلة دفع عربونها تُلغى ويتحرر وقتها
Artisan::command('appointments:expire', function () {
    $this->info('المواعيد المحررة: '.app(\App\Services\Bookings::class)->expireUnpaid());
})->purpose('إلغاء المواعيد التي لم يكتمل دفع عربونها في المهلة');
Schedule::command('appointments:expire')->everyFiveMinutes()->withoutOverlapping();

// «غير متاح حاليًا» (TAS-3409): الأصناف التي حان موعد عودتها تُتاح، ويصل إشعارها لمن ينتظرها
Artisan::command('products:back-in-stock', function () {
    $this->info('الأصناف المتاحة: '.\App\Services\BackInStock::release());
})->purpose('إتاحة الأصناف التي حان موعد عودتها وإشعار من ينتظرها');
Schedule::command('products:back-in-stock')->everyFiveMinutes()->withoutOverlapping();

// Webhooks الصادرة (TAS-3371): إعادة المحاولات المستحقة وما لم يلتقطه الطابور
Artisan::command('webhooks:retry', function (\App\PublicApi\Webhooks $webhooks) {
    $this->info('أُرسل: '.$webhooks->retryDue());
})->purpose('إعادة إرسال Webhooks المستحقة');
Schedule::command('webhooks:retry')->everyMinute()->withoutOverlapping();

Artisan::command('legacy-js:prune', function () {
    $this->info('ملفات محذوفة: '.\App\Support\LegacyScripts::prune());
})->purpose('حذف سكربتات المحركات القديمة المحوّلة التي لم تُستعمل منذ أسبوع');
Schedule::command('legacy-js:prune')->dailyAt('03:30')->timezone(config('app.display_timezone'));
// بوابة الشكاوى (TAS-3766): ما لم يُتحقق منه خلال يوم يُحذف مع مرفقاته
Artisan::command('complaints:prune', function () {
    $n = 0;
    \App\Models\Complaint::query()->where('status', 'unverified')->where('created_at', '<', now()->subHours(\App\Services\Complaints::UNVERIFIED_HOURS))->each(function ($c) use (&$n) {
        \Illuminate\Support\Facades\Storage::disk('local')->deleteDirectory('complaints/'.$c->id);
        $c->delete();
        $n++;
    });
    $this->info('حُذفت: '.$n);
})->purpose('حذف الشكاوى غير المؤكدة');
Schedule::command('complaints:prune')->dailyAt('04:10');

// إحالة التاجر (TAS-3951): الشهر المجاني يُضاف إلى اشتراك المحيل بعد انتهاء مدة ضمان المتجر المُحال
Artisan::command('referrals:grant', function () {
    $this->info('أُضيفت: '.\App\Platform\StoreReferrals::grantDue());
})->purpose('إضافة الشهور المستحقة من إحالات التجار');
Schedule::command('referrals:grant')->dailyAt('04:20');
