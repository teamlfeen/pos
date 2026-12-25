<?php

namespace App\Providers;

use App\Models\CashMovement;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\StockTransfer;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Accounting\Ledger::class);
        // اسم قسم التجهيز حسب النشاط في النصوص المترجمة (TAS-3925)
        $this->app->extend('translator', function ($t, $app) {
            $p = new \App\Support\PrepTranslator($app['translation.loader'], $t->getLocale());
            $p->setFallback($t->getFallback());

            return $p;
        });
        $this->app->scoped(\App\PublicApi\Webhooks::class);
        // throttle:N,M بعدّاد لكل مسار (BUG-3999). ربط بالحاوية لا alias، فيبقى withoutMiddleware(ThrottleRequests::class) في الاختبارات يعطّله
        $this->app->bind(\Illuminate\Routing\Middleware\ThrottleRequests::class, \App\Http\Middleware\ThrottlePerRoute::class);
        // @vite يضيف نسخة CSS بلا طبقات للمحركات القديمة (WebView أجهزة الكاشير، BUG-4064)
        $this->app->singleton(\Illuminate\Foundation\Vite::class, \App\Support\LegacyVite::class);
    }

    public function boot(): void
    {
        \App\Support\PrepStation::set(null); // لا يبقى سياق قسم التجهيز من طلب سابق في العملية نفسها
        \App\Support\PrepStation::useVenue(null);
        // الروابط المولَّدة على نطاق منصة (لوحة المنصة، المتجر…) لصفحة لا يخدمها تُبنى بنطاق غرضها (BUG-3857)
        \Illuminate\Support\Facades\URL::formatHostUsing(\App\Http\Middleware\PlatformHosts::linkRoot(...));
        // ترقيم الصفحات بأزرار مستديرة بالأبيض والأسود في اللوحة ولوحة المنصة (طلب حسن 21/12)، والمتجر يبقى على ترقيمه بألوان قالبه
        \Illuminate\Pagination\Paginator::defaultView('pagination.lfeen');

        // حساب التجربة (TAS-3182): إشعارات مستخدميه تبقى داخل النظام، ولا يخرج منها بريد ولا رسالة
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Notifications\Events\NotificationSending::class,
            fn ($e) => $e->channel === 'database' || ! ($e->notifiable instanceof User && \App\Platform\Sandbox::user($e->notifiable)) ? null : false);

        // عناوين الإرسال من لوحة المنصة (TAS-3942): المستمع يضبط From وReply-To حسب الغرض، والناقل يختار دخول SMTP حسب المرسل
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSending::class, function ($e): void {
            \App\Support\MailSenders::apply($e->message, $e->data);
        });
        \Illuminate\Support\Facades\Mail::extend('lfeen', fn () => new \App\Mail\PlatformTransport((string) config('mail.lfeen_fallback')));
        if (! in_array(config('mail.default'), ['array', 'lfeen'], true)) {
            config(['mail.lfeen_fallback' => config('mail.default'), 'mail.mailers.lfeen' => ['transport' => 'lfeen'], 'mail.default' => 'lfeen']);
        }

        // التسعير حسب الخدمة (TAS-3498): إضافة صندوق أو مستخدم أو فرع أو إزالته أثناء الفترة المدفوعة تُطابق بنود الفاتورة القادمة
        // جسم بلا قيمة مُرجعة: المستمع الذي يُرجع false يوقف بقية مستمعي الحدث (كإخراج المستخدم الموقوف من التطبيق وبطاقة المحفظة في User::booted)
        $charges = function (?int $estId): void {
            if ($estId) {
                \Illuminate\Support\Facades\DB::afterCommit(fn () => rescue(fn () => \App\Platform\ExtraCharges::sync($estId)));
            }
        };
        foreach (['created', 'deleted', 'restored'] as $event) {
            \App\Models\CashRegister::{$event}(fn ($r) => $charges(\App\Models\Branch::withTrashed()->whereKey($r->branch_id)->value('establishment_id')));
            \App\Models\Branch::{$event}(fn ($b) => $charges($b->establishment_id));
        }
        User::created(fn ($u) => $charges($u->is_active ? $u->establishment_id : null));
        User::updated(fn ($u) => $charges($u->wasChanged('is_active') ? $u->establishment_id : null));
        User::deleted(fn ($u) => $charges($u->establishment_id));

        // قواعد التاريخ المقارنة باليوم: رسالة واضحة بدل «… مساويًا لـ today أو قبله» (TAS-3072)
        foreach (['before' => 'يجب أن يكون :attribute قبل اليوم.', 'before_or_equal' => 'يجب ألا يكون :attribute بعد اليوم.', 'after' => 'يجب أن يكون :attribute بعد اليوم.', 'after_or_equal' => 'يجب ألا يكون :attribute قبل اليوم.'] as $rule => $today) {
            \Illuminate\Support\Facades\Validator::replacer($rule, function (string $message, string $attribute, string $r, array $parameters, $validator) use ($today) {
                $date = $parameters[0] ?? '';
                if ($date === 'today') {
                    return __($today, ['attribute' => $validator->getDisplayableAttribute($attribute)]);
                }

                return str_replace(':date', strtotime($date) ? $date : $validator->getDisplayableAttribute($date), $message);
            });
        }
        // توكن تطبيق الموظف لا يعمل لمستخدم موقوف (TAS-3066)
        \Laravel\Sanctum\Sanctum::authenticateAccessTokensUsing(fn ($token, bool $valid) => $valid && ($token->tokenable?->is_active ?? true));
        // الهندية والبنغالية: النص غير المترجم يُعرض بالإنجليزية لا بالعربية
        // معاملات المسار المربوطة بالمعرّف العام (HasPublicId) بدل whereNumber
        \Illuminate\Routing\Route::macro('wherePublicId', function (string ...$names) {
            /** @var \Illuminate\Routing\Route $this */
            return $this->where(array_fill_keys($names, '[a-z0-9]{20}'));
        });
        // صفحة قديمة من ذاكرة المتصفح تطلب ملفات بناء سابق: إن فشل تحميل التنسيق أو السكربت يُعاد تحميل الصفحة مرة واحدة كل دقيقة
        $retry = "var k='vite-retry',t=+sessionStorage.getItem(k)||0;if(Date.now()-t>60000){sessionStorage.setItem(k,Date.now());location.reload()}";
        \Illuminate\Support\Facades\Vite::useStyleTagAttributes(['onerror' => $retry]);
        \Illuminate\Support\Facades\Vite::useScriptTagAttributes(['onerror' => $retry]);
        \Illuminate\Support\Facades\Lang::handleMissingKeysUsing(fn ($key, $replace, $locale) => in_array($locale, ['hi', 'bn'], true) ? __($key, [], 'en') : $key);
        // المتجر الإلكتروني العام: التصفح وحساب السلة بحد واسع، وإرسال الطلب بحد ضيق — كل واحد بمفتاحه
        \Illuminate\Support\Facades\RateLimiter::for('store', fn ($r) => \Illuminate\Cache\RateLimiting\Limit::perMinute(120)->by('store|'.$r->ip()));
        // فحص بطاقة العميل في صفحة الدفع (TAS-2974): حد مستقل لا يزاحم إرسال الطلب، ويمنع تخمين الأرقام
        \Illuminate\Support\Facades\RateLimiter::for('store-referral', fn ($r) => \Illuminate\Cache\RateLimiting\Limit::perMinute(15)->by('store-referral|'.$r->ip()));
        \Illuminate\Support\Facades\RateLimiter::for('store-order', fn ($r) => \Illuminate\Cache\RateLimiting\Limit::perMinute(6)->by('store-order|'.$r->ip()));
        Relation::enforceMorphMap([
            'rental_contract' => \App\Models\RentalContract::class,
            'invoice' => Invoice::class,
            'purchase' => Purchase::class,
            'transfer' => StockTransfer::class,
            'stock_order' => \App\Models\StockOrder::class,
            'stock_batch' => \App\Models\StockBatch::class,
            'cash_movement' => CashMovement::class,
            'account_transfer' => \App\Models\AccountTransfer::class,
            'stock_count' => \App\Models\StockCount::class,
            'payroll_run' => \App\Models\PayrollRun::class,
            'register_session' => \App\Models\RegisterSession::class,
            'financial_account' => \App\Models\FinancialAccount::class,
            'stock_movement' => \App\Models\StockMovement::class,
            'establishment' => \App\Models\Establishment::class,
            'journal_entry' => \App\Models\JournalEntry::class,
            'fiscal_year' => \App\Models\FiscalYear::class,
            'employee_advance' => \App\Models\EmployeeAdvance::class,
            'fixed_asset' => \App\Models\FixedAsset::class,
            'depreciation_run' => \App\Models\DepreciationRun::class,
            'vat_return' => \App\Models\VatReturn::class,
            'eos_run' => \App\Models\EosRun::class,
            'eos_settlement' => \App\Models\EosSettlement::class,
            'customer_deposit' => \App\Models\CustomerDeposit::class,
            'loyalty_transaction' => \App\Models\LoyaltyTransaction::class,
            'cashback_transaction' => \App\Models\CashbackTransaction::class,
            'prepaid_expense' => \App\Models\PrepaidExpense::class,
            'branch_utility_bill' => \App\Models\BranchUtilityBill::class,
            'purchase_order' => \App\Models\PurchaseOrder::class,
            'purchase_order_advance' => \App\Models\PurchaseOrderAdvance::class,
            'prepaid_amortization' => \App\Models\PrepaidAmortization::class,
            'gift_card' => \App\Models\GiftCard::class,
            'point_cashout' => \App\Models\PointCashout::class,
            'gift_card_transaction' => \App\Models\GiftCardTransaction::class,
            'user' => User::class,
            'party' => \App\Models\Party::class,
            'data_import' => \App\Models\DataImport::class,
            'cost_revaluation' => \App\Models\CostRevaluation::class,
            'quotation' => \App\Models\Quotation::class,
            'insurance_claim' => \App\Models\InsuranceClaim::class,
            'medical_visit' => \App\Models\MedicalVisit::class,
            'lab_order' => \App\Models\LabOrder::class,
            'cod_remittance' => \App\Models\CodRemittance::class,
            'lfeen_settlement' => \App\Models\LfeenSettlement::class,
            'service_wallet_entry' => \App\Models\ServiceWalletEntry::class,
        ]);

        // Webhooks الصادرة (TAS-3371): الأحداث بعد حفظ المعاملة
        \App\PublicApi\Webhooks::listen();

        // الترحيل المحاسبي التلقائي بعد حفظ المعاملة
        foreach ([Invoice::class, Purchase::class, CashMovement::class, \App\Models\PayrollRun::class, \App\Models\FinancialAccount::class, \App\Models\FixedAsset::class, \App\Models\PrepaidAmortization::class, \App\Models\PurchaseOrderAdvance::class, \App\Models\GiftCardTransaction::class, \App\Models\CodRemittance::class] as $model) {
            $model::saved(fn ($m) => \App\Accounting\Ledger::queue($m));
        }
        \App\Models\StockMovement::created(fn ($m) => \App\Accounting\Ledger::queue($m));
        // بطاقات المحفظة تتحدث مع كل حركة نقاط أو رصيد، ومع تغيّر حالة بطاقة الهدية أو صلاحيتها
        \App\Models\LoyaltyTransaction::created(fn ($t) => \App\Models\WalletPass::refreshFor($t->party));
        \App\Models\CashbackTransaction::created(fn ($t) => \App\Models\WalletPass::refreshFor($t->party));
        \App\Models\GiftCardTransaction::created(fn ($t) => \App\Models\WalletPass::refreshFor($t->card));
        \App\Models\GiftCard::updated(fn ($c) => $c->wasChanged(['status', 'expires_on', 'recipient_name']) ? \App\Models\WalletPass::refreshFor($c) : null);
        // بطاقة العميل مركز خدمة (TAS-3364): رصيد بطاقاته وحالة آخر طلب ورصيده وآخر فاتورة، ورسالة شاشة القفل عند تغيّر الطلب
        \App\Models\GiftCardTransaction::created(fn ($t) => \App\Models\WalletPass::refreshFor($t->card?->party));
        \App\Models\GiftCard::saved(fn ($c) => $c->party_id && ($c->wasRecentlyCreated || $c->wasChanged(['status', 'expires_on', 'party_id'])) ? \App\Models\WalletPass::refreshFor($c->party) : null);
        \App\Models\Party::updated(fn ($p) => $p->wasChanged('balance') ? \App\Models\WalletPass::refreshFor($p) : null);
        Invoice::created(fn ($i) => $i->party_id && $i->kind === 'sale' ? \App\Models\WalletPass::refreshFor($i->party) : null);
        \App\Models\OnlineOrder::saved(function ($o) {
            if ($o->party_id && isset(\App\Models\OnlineOrder::STATUSES[$o->status]) && ! in_array($o->status, \App\Models\OnlineOrder::UNPAID, true) && ($o->wasRecentlyCreated || $o->wasChanged('status'))) {
                \App\Models\WalletPass::refreshFor($o->party, \App\Wallet\CustomerHub::notice($o->number, $o->status === 'completed' && $o->fulfilment === 'delivery' ? __('سُلّم') : $o->statusLabel()));
            }
        });
        \App\Models\WorkOrder::saved(function ($o) {
            if ($o->party_id && ($o->wasRecentlyCreated || $o->wasChanged('status'))) {
                \App\Models\WalletPass::refreshFor($o->party, \App\Wallet\CustomerHub::notice($o->number, __(\App\Models\WorkOrder::STATUSES[$o->status] ?? $o->status)));
            }
        });

        // على نطاق متجر خاص لا يُحمَّل سجل من منشأة أخرى (المستخدم يُفحص في EnsureDomainUser لتسجيل خروجه برسالة)
        \Illuminate\Support\Facades\Event::listen('eloquent.retrieved: *', function (string $event, array $models) {
            $est = \App\Support\StoreDomain::current();
            $m = $models[0] ?? null;
            if (! $est || ! $m instanceof \Illuminate\Database\Eloquent\Model || $m instanceof User) {
                return;
            }
            $owner = $m instanceof \App\Models\Establishment ? $m->getKey() : $m->getAttribute('establishment_id');
            abort_if($owner !== null && (int) $owner !== $est->id, 404);
        });

        // كل صلاحية = Gate باسمها، والقرار من دور المستخدم
        foreach (Role::keys() as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }
        // وإجراءات سجل الصلاحيات (@can('invoices.print')) — تُقرأ عند الطلب لأن المسارات لم تُحمَّل بعد هنا
        Gate::before(fn (User $user, string $ability) => str_contains($ability, '.') && isset(\App\Support\Permissions::pages()[strtok($ability, '.')])
            ? $user->canAction($ability) : null);
        Gate::define('settings-area', fn (User $user) => $user->hasPermission('settings') || $user->hasPermission('users'));
    }
}
