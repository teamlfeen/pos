<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\LfeenPayRefund;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\PayRequest;
use App\Models\PlatformSetting;
use App\Models\StorePayout;
use App\Models\StoreWalletEntry;
use App\Models\User;
use App\Payments\Bnpl;
use App\Payments\GatewayException;
use App\Payments\HyperPay;
use App\Payments\LfeenPayments\LfeenPaymentsException;
use App\Payments\LfeenPayments\Payments as LfeenGateway;
use App\Payments\PaymentLinkException;
use App\Payments\ProviderSettlements;
use App\Payments\Tabby;
use App\Payments\Tamara;
use App\Platform\DemoStores;
use App\Platform\PaymentEnv;
use App\Support\Addons;
use App\Support\Iban;
use App\Support\StoreDomain;
use App\Support\Vehicles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * الدفع الإلكتروني في المتجر الإلكتروني (TAS-2771): البطاقات البنكية (HyperPay) ومزودو التقسيط (Bnpl: تابي وتمارا وMISpay وNEO)،
 * بحساب المنصة (المبالغ في محفظة مدفوعات المنشأة ثم تسوية دورية) أو بحساب المتجر الخاص (المبالغ له مباشرة).
 * الطلب ينتظر الدفع (pending_payment) ولا يصل التاجر حتى يتأكد الدفع من الخادم.
 */
class StorePayments
{
    /** طريقة الدفع => [الاسم للعميل، الإضافة التي تتيحها] */
    public const METHODS = ['card' => ['البطاقات البنكية', 'store_online_payment'], 'tabby' => ['تابي', 'store_bnpl'], 'tamara' => ['تمارا', 'store_bnpl'], 'mispay' => ['MISpay', 'store_bnpl'], 'neo' => ['NEO', 'store_bnpl']];

    /** الطلب المتروك بلا دفع يُغلق بعد هذه المدة (صفحة HyperPay تنتهي بعد 30 دقيقة) */
    public const EXPIRE_MINUTES = 40;

    /** صلاحية رابط الدفع /pay/{token} كما في إقامتك */
    public const LINK_MINUTES = 30;

    /** حسابات المنصة المالية لمدفوعات المتجر (account()) */
    public const SYSTEM_ACCOUNTS = ['store_wallet', 'store_card', 'store_tabby', 'store_tamara', 'store_mispay', 'store_neo'];

    /**
     * hold_days: حجز بعد اكتمال الطلب (للمرتجعات). settle_days_*: أقل مدة بين التحصيل ووصول المبلغ إلى حساب المنصة لدى كل مزود
     * (تابي تحوّل كل اثنين ويصل خلال يومي عمل؛ TAS-3089). await_*: مبالغ التقسيط لا تُتاح للتاجر إلا بعد استيراد تسوية المزود
     * التي فيها الدفعة (ProviderSettlements). عمولة تابي/تمارا الفارغة = bnpl_fee_percent.
     * mada_fee_*: رسوم بطاقات مدى ولو دُفعت بـ Apple Pay (TAS-3933)، والفارغة = رسوم البطاقات.
     */
    public const DEFAULTS = ['card_fee_percent' => 2.5, 'card_fee_fixed' => 1.0, 'mada_fee_percent' => null, 'mada_fee_fixed' => null, 'bnpl_fee_percent' => 7.0, 'bnpl_fee_fixed' => 0.0, 'fee_vat' => false, 'tabby_fee_percent' => null, 'tamara_fee_percent' => null, 'mispay_fee_percent' => null, 'neo_fee_percent' => null, 'hold_days' => 3, 'payout_weekday' => 0,
        'settle_days_card' => 2, 'settle_days_tabby' => 9, 'settle_days_tamara' => 7, 'settle_days_mispay' => 7, 'settle_days_neo' => 7, 'await_tabby' => true, 'await_tamara' => true,
        'transfer_fee_small' => 25.0, 'transfer_fee_large' => 6.0, 'transfer_fee_threshold' => 2500.0, 'vat_number' => null, 'vat_rate' => 15.0,
        'card_mode' => 'all']; // عرض البطاقات للتاجر (TAS-3098): all = «البطاقات» طريقة واحدة، each = كل نوع بخيار

    /** شبكات البطاقات كما تُحفظ في online_payments.card_network (TAS-3933) */
    public const NETWORKS = ['mada' => 'مدى', 'visa' => 'فيزا', 'master' => 'ماستركارد', 'amex' => 'أمريكان إكسبريس'];

    /** محافظ الدفع في paymentBrand، والشبكة تحتها من BIN البطاقة */
    private const WALLETS = ['APPLEPAY' => 'Apple Pay', 'GOOGLEPAY' => 'Google Pay', 'STC_PAY' => 'STC Pay'];

    /** دورات التسوية التي يختارها التاجر (TAS-3012)، والأسبوعية في يوم المنصة */
    public const CYCLES = ['daily' => 'يومية', 'weekly' => 'أسبوعية', 'monthly' => 'شهرية', 'manual' => 'عند الطلب'];

    /** سبب رفض البوابة لآخر استرداد (رسالتها كما وصلت)، ليُعرض للكاشير (TAS-3358) */
    public ?string $refundError = null;

    public function __construct(private readonly HyperPay $hyperpay) {}

    /** إعداد المنصة: العمولات ومدة الحجز ويوم التسوية ومفاتيح تابي وتمارا (مشفّرة) */
    public static function platform(): array
    {
        $s = PlatformSetting::get('store_payments') + self::DEFAULTS;
        foreach (Bnpl::keys() as $p) {
            $s[$p] ??= in_array($p, Bnpl::OFF_BY_DEFAULT, true) ? ['on' => false] : []; // مزود جديد موقوف حتى تشغّله المنصة (TAS-3613)
            $s[$p] = array_map(fn ($v) => is_string($v) && str_starts_with($v, 'enc:') ? rescue(fn () => Crypt::decryptString(substr($v, 4)), null, false) : $v, (array) ($s[$p] ?? []));
        }

        return $s;
    }

    /** إعداد طريقة في متجر: on، وmode (platform|own)، ومفاتيح الحساب الخاص */
    public static function setting(OnlineStore $store, string $method): array
    {
        return (((array) ($store->payment_settings ?? []))[$method] ?? []) + ['on' => true, 'mode' => 'platform'];
    }

    /** الطرق المتاحة للعميل الآن في هذا المتجر @return list<string> */
    public function methods(OnlineStore $store): array
    {
        return array_values(array_filter($this->configured($store), fn ($m) => self::setting($store, $m)['on'] ?? true));
    }

    /**
     * الطرق الجاهزة في حساب المتجر (إضافتها مفعّلة، ومعتمدة أو بحساب خاص، ومفاتيحها صالحة)، فيختار منها رابط نقطة البيع بإعداده المستقل (TAS-3008).
     * والطريقة التي أوقفها التاجر من سطرها في «الدفع الإلكتروني» موقوفة في كل مكان، فلا تصل إلى الكاشير ولا يُبدأ بها دفع (طلب حسن 29/12) @return list<string>
     */
    public function configured(OnlineStore $store): array
    {
        return array_values(array_filter(array_keys(self::METHODS), fn ($m) => Addons::storeOn($store, self::METHODS[$m][1])
            && (self::setting($store, $m)['on'] ?? true) && $this->allowed($store, $m) && $this->ready($store, $m)));
    }

    /** أوقف التاجر الطريقة من سطرها (بطاقات الرابط مدى وفيزا وApple Pay تتبع «البطاقة») */
    public static function switchedOffByMerchant(OnlineStore $store, string $method): bool
    {
        return ! (self::setting($store, in_array($method, ['mada', 'applepay', 'cards'], true) ? 'card' : $method)['on'] ?? true);
    }

    /** الطرق التي يضبط لها التاجر حدود المبلغ في المتجر (TAS-3393)، والدفع عند الاستلام آخرًا */
    public const RULE_KEYS = ['card', 'tabby', 'tamara', 'mispay', 'neo', 'cod'];

    /**
     * قواعد طرق الدفع في المتجر (TAS-3393): حد أدنى وأعلى لمبلغ الطلب لكل طريقة، والطريقة المختارة مسبقًا للعميل.
     *
     * @return array{limits: array<string, array{min: ?float, max: ?float}>, default: ?string}
     */
    public static function rules(OnlineStore $store): array
    {
        $r = (array) (((array) ($store->payment_settings ?? []))['rules'] ?? []);

        return ['limits' => MenuPayments::cleanLimits((array) ($r['limits'] ?? []), self::RULE_KEYS),
            'default' => in_array($r['default'] ?? null, self::RULE_KEYS, true) ? $r['default'] : null];
    }

    /**
     * الطرق التي لا تقبل هذا المبلغ بحدود التاجر، بسببها للعميل (cod باسم on_delivery كما في إتمام الطلب) @return array<string, string>
     */
    public static function limitsOff(OnlineStore $store, float $amount): array
    {
        $off = [];
        foreach (self::rules($store)['limits'] as $m => $l) {
            if (! MenuPayments::fits($l, $amount)) {
                $off[$m === 'cod' ? 'on_delivery' : $m] = $m === 'cod' ? __('متاح :limit', ['limit' => MenuPayments::limitText($l)]) : __('متاحة :limit', ['limit' => MenuPayments::limitText($l)]);
            }
        }

        return $off;
    }

    /** إيقاف التاجر للدفع عند الاستلام (TAS-3007)، بلا اعتبار لتوفر غيره */
    public static function codSwitchedOff(OnlineStore $store): bool
    {
        return ! (self::setting($store, 'cod')['on'] ?? true);
    }

    /**
     * الدفع عند الاستلام متاح للعميل (TAS-3007): ما لم يوقفه التاجر، ويبقى متاحًا رغم إيقافه
     * إن لم تكن في المتجر طريقة دفع أخرى ظاهرة للعميل، فلا يُغلق المتجر عن الطلبات.
     */
    public function cod(OnlineStore $store): bool
    {
        return ! self::codSwitchedOff($store) || ! $this->hasOnline($store);
    }

    /** في المتجر طريقة دفع إلكتروني ظاهرة للعميل الآن (بطاقة أو تابي أو تمارا أو LFEEN Pay) */
    public function hasOnline(OnlineStore $store): bool
    {
        return $this->methods($store) !== [] || app(LfeenPay::class)->forCustomers($store);
    }

    /** حساب المنصة يشترط اعتماد المتجر منها (TAS-2774)، والحساب الخاص لا يشترطه */
    public function allowed(OnlineStore $store, string $method): bool
    {
        return self::demo($store) || (self::setting($store, $method)['mode'] ?? 'platform') === 'own' || StoreApproval::approved($store);
    }

    /** للطريقة حساب صالح (مفاتيح المنصة أو المتجر) */
    public function ready(OnlineStore $store, string $method): bool
    {
        if (self::platformBlocked($store, $method)) {
            return false; // إيقاف المنصة يوقف حسابها والتجريبي، لا حساب التاجر الخاص (TAS-3203، طلب حسن 17/12)
        }
        if (self::demo($store)) {
            return true; // المحاكي جاهز دائمًا، ولا تُقرأ نتيجة فحص مفاتيح المنصة أو المتجر
        }

        // مع التحصيل عبر لفين لا تمر البطاقات بحساب المنصة مباشرة (BUG-4211): لفين وحدها، والحساب الخاص بمفاتيحه
        $direct = (self::setting($store, 'card')['mode'] ?? 'platform') === 'own' || ! $this->lfeen()->routing();

        return $method === 'card'
            ? ($direct && $this->gateway($store)->enabled()) || $this->lfeenBrands($store) !== []
            : ($this->bnpl($store, $method)->configured() && (self::keyCheck($store, $method)['ok'] ?? true)) || $this->viaLfeen($store, $method);
    }

    /**
     * أوقفت المنصة تابي أو تمارا (TAS-3203): لا تُبدأ به دفعة جديدة بحساب المنصة في أي متجر أو رابط نقطة بيع أو اشتراك،
     * أما حساب التاجر الخاص فيبقى يعمل (platformBlocked)، ويبقى استرداد الدفعات السابقة وإشعاراتها وتسوياتها كما هي.
     */
    public static function switchedOff(string $provider): bool
    {
        return Bnpl::is($provider) && ! ((self::platform()[$provider]['on'] ?? true));
    }

    /**
     * مزود جديد لم تشغّله المنصة بعد (Bnpl::OFF_BY_DEFAULT) لا يُعرض على التاجر، إلا متجرًا ربطه بحسابه الخاص من قبل (TAS-3613):
     * MISpay تقيّد الوصول بعنوان خادم المنصة، فلا يعمل حتى الحساب الخاص قبل أن تسجّله المنصة لديها.
     */
    public static function listed(OnlineStore $store, string $method): bool
    {
        return ! in_array($method, Bnpl::OFF_BY_DEFAULT, true) || ! self::switchedOff($method) || (self::setting($store, $method)['mode'] ?? 'platform') === 'own';
    }

    /** إيقاف المنصة يمس هذا المتجر: يدفع بحساب المنصة (أو المحاكي التجريبي)، أما حساب التاجر الخاص فيبقى يعمل (طلب حسن 17/12) */
    public static function platformBlocked(OnlineStore $store, string $provider): bool
    {
        return self::switchedOff($provider) && (self::demo($store) || (self::setting($store, $provider)['mode'] ?? 'platform') !== 'own');
    }

    /**
     * آخر فحص لمفاتيح تابي أو تمارا التي يستعملها المتجر (TAS-3067): حسابه الخاص أو حساب المنصة، أو null إن لم تُفحص.
     * الفحص الفاشل يحجب الطريقة عن العملاء حتى تُصحَّح المفاتيح، فلا يصل العميل إلى «تعذّر بدء الدفع».
     *
     * @return array{ok:bool, at:string, message:?string}|null
     */
    public static function keyCheck(OnlineStore $store, string $provider): ?array
    {
        $s = self::setting($store, $provider);

        return ($s['mode'] ?? 'platform') === 'own' ? ($s['checked'] ?? null) : (self::platform()[$provider]['checked'] ?? null);
    }

    /** سبب الفشل بلغة القارئ: رفض المزود عند بدء دفعة (نصه كما أرسله)، أو رسالة «فحص المفاتيح» */
    public static function checkReason(?array $check, string $provider): ?string
    {
        if (! $check || $check['ok'] || blank($check['message'] ?? null)) {
            return null;
        }

        return ! empty($check['auto']) ? __('رفضت :provider المفاتيح عند بدء دفعة: :reason', ['provider' => __(Bnpl::NAMES[$provider]), 'reason' => $check['message']]) : $check['message'];
    }

    /** يحفظ نتيجة فحص المفاتيح على صاحبها: المتجر بحسابه الخاص، أو المنصة (store = null) */
    public static function recordCheck(?OnlineStore $store, string $provider, bool $ok, ?string $message, bool $auto = false): void
    {
        $result = ['ok' => $ok, 'at' => now()->toIso8601String(), 'message' => $message, 'auto' => $auto];
        if ($store && (self::setting($store, $provider)['mode'] ?? 'platform') === 'own') {
            $store->refresh();
            $store->update(['payment_settings' => [$provider => ['checked' => $result] + self::setting($store, $provider)] + (array) ($store->payment_settings ?? [])]);

            return;
        }
        $all = PlatformSetting::get('store_payments');
        $all[$provider] = ['checked' => $result] + (array) ($all[$provider] ?? []);
        PlatformSetting::put('store_payments', $all);
    }

    public function lfeen(): LfeenGateway
    {
        return app(LfeenGateway::class);
    }

    /**
     * تمر الطريقة (mada | card | applepay) عبر بوابة دفع لفين (TAS-2851 المرحلة 3): بحساب المنصة، والتحصيل عبر لفين مفعّل،
     * ومنشأة المتجر مفعّلة لديها بقدرة الطريقة. الحساب الخاص بمفاتيح المتجر لا يمر عبرها، وتابي وتمارا لا تمران أبدًا (TAS-3089).
     */
    public function viaLfeen(OnlineStore $store, string $method): bool
    {
        return ! Bnpl::is($method) && ! self::demo($store)
            && (self::setting($store, 'card')['mode'] ?? 'platform') !== 'own' && $this->lfeen()->routes($store->establishment_id, $method);
    }

    /** وسائل البطاقات المفعّلة عبر لفين لهذا المتجر (فارغة إن لم يمر عبرها) @return list<string> */
    private function lfeenBrands(OnlineStore $store): array
    {
        return (self::setting($store, 'card')['mode'] ?? 'platform') === 'own' || self::demo($store) ? [] : $this->lfeen()->cardBrands($store->establishment_id);
    }

    public function gateway(OnlineStore $store): HyperPay
    {
        if (self::demo($store)) {
            return $this->hyperpay->using(['simulator' => true]); // المنشأة التجريبية (TAS-3043): بطاقات التجربة أيًا كانت مفاتيحها
        }
        $s = self::setting($store, 'card');

        return ($s['mode'] ?? 'platform') === 'own' ? $this->hyperpay->using(['token' => $s['token'] ?? null, 'entities' => (array) ($s['entities'] ?? []), 'webhook_secret' => $s['webhook_secret'] ?? null, 'live' => ! self::sandbox($store, 'card')]) : $this->hyperpay;
    }

    public function bnpl(OnlineStore $store, string $provider): Bnpl
    {
        if (self::demo($store)) {
            return Bnpl::make($provider, ['simulate' => true, 'sandbox' => true]); // محاكي تابي وتمارا للمنشأة التجريبية
        }
        $s = self::setting($store, $provider);

        return Bnpl::make($provider, ($s['mode'] ?? 'platform') === 'own' ? ['sandbox' => self::sandbox($store, $provider)] + $s : (self::platform()[$provider] ?? []));
    }

    /** متجر منشأة تجريبية (TAS-3043): الدفع فيه بالمحاكي، ومعتمد بلا طلب، ودفعاته خارج المحفظة والتسويات */
    public static function demo(OnlineStore $store): bool
    {
        return DemoStores::is($store->establishment);
    }

    /** وضع الدفعة: test للمنشأة التجريبية، وown لحساب المتجر الخاص، وplatform لحساب المنصة (المحفظة والتسويات) */
    private static function payMode(OnlineStore $store, array $s): string
    {
        return self::demo($store) ? 'test' : (($s['mode'] ?? 'platform') === 'own' ? 'own' : 'platform');
    }

    /** بيئة التجربة لحساب المتجر الخاص بهذه الطريقة: تحددها المنصة حسب نوع الحساب (PaymentEnv)، والأصل الإنتاج */
    public static function sandbox(OnlineStore $store, string $method): bool
    {
        return PaymentEnv::sandbox($store->establishment, self::setting($store, $method));
    }

    /**
     * زر Apple Pay المباشر في صفحة المنتج: يدفع على نطاق المتجر نفسه، فلا يظهر حين تمر البطاقات عبر لفين،
     * لأن Apple Pay هناك في صفحة لفين لا على نطاقنا (غير مفعّل لدى Apple مباشرة).
     */
    public function applePayDirect(OnlineStore $store): bool
    {
        return in_array('card', $this->methods($store), true) && in_array('applepay', $this->cardBrands($store), true)
            && ! $this->viaLfeen($store, 'applepay') && ! $this->viaLfeen($store, 'card') && $this->applePayDomainReady($store);
    }

    /**
     * Apple Pay على نطاق المتجر نفسه لا يعمل قبل توثيق النطاق لدى Apple (BUG-3266): يُخفى الخيار ما لم يُرفع ملف التوثيق
     * (لوحة المنصة ← Apple Pay)، إلا في المحاكي. وفي صفحة لفين (hosted) التوثيق على نطاق لفين.
     */
    public function applePayDomainReady(OnlineStore $store): bool
    {
        return $this->gateway($store)->mode() === 'simulator' || filled(PlatformSetting::get('apple_pay')['domain_file'] ?? null);
    }

    /** وسائل البطاقات (مدى، فيزا وماستركارد، Apple Pay) في بوابة المتجر، عدا ما أوقفه التاجر @return list<string> */
    public function cardBrands(OnlineStore $store): array
    {
        return array_values(array_diff($this->lfeenBrands($store) ?: $this->gateway($store)->methods(), self::brandsOff($store)));
    }

    /** وسائل البطاقات بترتيب العرض => اسمها (TAS-3772) */
    public const CARD_BRANDS = ['mada' => 'مدى', 'card' => 'فيزا وماستركارد', 'applepay' => 'Apple Pay'];

    /** الوسائل التي أوقفها التاجر من البطاقات، ويبقى إيقافه بعد أي تفعيل تلقائي (TAS-3772) @return list<string> */
    public static function brandsOff(OnlineStore $store): array
    {
        return array_values(array_intersect(array_keys(self::CARD_BRANDS), (array) (self::setting($store, 'card')['brands_off'] ?? [])));
    }

    /**
     * حالة كل وسيلة من البطاقات كما يراها التاجر (TAS-3772): on تظهر للعميل، وoff أوقفها التاجر، وwait بانتظار خطوة مع سببها.
     *
     * @return array<string, array{state: string, reason: ?string}>
     */
    public function brandStates(OnlineStore $store): array
    {
        $off = self::brandsOff($store);
        $s = self::setting($store, 'card');
        $live = in_array('card', $this->methods($store), true);
        $available = $live ? array_merge($this->cardBrands($store), $off) : [];
        // سبب عام قبل أن تعمل الطريقة كلها: الإضافة، أو إيقاف التاجر، أو ما ينقص للدفع بحساب المنصة
        $general = match (true) {
            $live => null,
            ! Addons::storeOn($store, self::METHODS['card'][1]) || ! ($s['on'] ?? true) => __('البطاقات موقوفة'),
            ($s['mode'] ?? 'platform') === 'own' => __('بيانات حسابك لدى البوابة ناقصة'),
            in_array($store->payments_status, ['rejected', 'suspended'], true) => __('أوقفتها المنصة: :reason', ['reason' => $store->payments_reason]),
            $store->payments_status === 'pending' => __('بانتظار قرار المنصة'),
            default => collect([...StoreApproval::missing($store), ...StoreApproval::lfeenSteps($store)])->pluck(0)->first() ?? __('لم تفعّلها المنصة بعد'),
        };
        $record = ($s['mode'] ?? 'platform') === 'own' ? null : $this->lfeen()->record($store->establishment_id);
        $caps = ['mada' => 'mada', 'card' => 'card', 'applepay' => 'apple_pay'];

        return collect(self::CARD_BRANDS)->map(function ($name, $b) use ($off, $live, $available, $general, $record, $caps, $store) {
            if (in_array($b, $off, true)) {
                return ['state' => 'off', 'reason' => null];
            }
            if ($live && in_array($b, $available, true)) {
                return $b === 'applepay' && ! $this->viaLfeen($store, 'applepay') && ! $this->applePayDomainReady($store)
                    ? ['state' => 'wait', 'reason' => __('بانتظار توثيق نطاق Apple Pay لدى المنصة')] : ['state' => 'on', 'reason' => null];
            }
            if ($general) {
                return ['state' => 'wait', 'reason' => $general];
            }
            $cap = $record?->registered() ? $record->capabilityStatus($caps[$b]) : null;

            return ['state' => 'wait', 'reason' => $cap && $cap !== 'active' ? __('بانتظار تفعيلها لدى لفين') : __('لم تفعّلها المنصة بعد')];
        })->all();
    }

    /**
     * ودجت تمارا الرسمي (tamara-summary) في المتجر (TAS-3070): حين تكون تمارا ظاهرة للعملاء بحساب له مفتاح عام
     * (حساب المنصة أو حساب المتجر)، بالسكربت والمفتاح العام لبيئة الحساب نفسها، أو null.
     *
     * @return array{key:string, src:string}|null
     */
    public static function tamaraWidget(OnlineStore $store): ?array
    {
        $self = app(self::class);
        $b = $self->bnpl($store, 'tamara');

        return $b instanceof Tamara && ($w = $b->widget()) && in_array('tamara', $self->methods($store), true) && ! $self->viaLfeen($store, 'tamara') ? $w : null;
    }

    /**
     * ودجت تابي الرسمي (TabbyPromo في صفحة المنتج وTabbyCard في خيار الدفع، TAS-3071): حين تكون تابي ظاهرة للعملاء
     * بحساب له مفتاح عام (حساب المنصة أو حساب المتجر)، أو null.
     *
     * @return array{key:string, merchant:string}|null
     */
    public static function tabbyWidget(OnlineStore $store): ?array
    {
        $self = app(self::class);
        $b = $self->bnpl($store, 'tabby');

        return $b instanceof Tabby && ($w = $b->widget()) && in_array('tabby', $self->methods($store), true) && ! $self->viaLfeen($store, 'tabby') ? $w : null;
    }

    /**
     * طرق «ادفع لاحقًا» غير المتاحة لهذا العميل بهذا المبلغ (فحص الأهلية قبل الدفع، TAS-3070): تظهر معطّلة بسببها.
     * بلا جوال يُعدّ مؤهلًا، وما يمر عبر بوابة دفع لفين تفحصه البوابة نفسها. @return array<string, string>
     */
    public function unavailable(OnlineStore $store, float $amount, ?string $phone, ?array $methods = null): array
    {
        $off = [];
        foreach (array_intersect(Bnpl::keys(), $methods ?? $this->methods($store)) as $m) {
            if (filled($phone) && ! $this->viaLfeen($store, $m) && $this->bnpl($store, $m)->configured() && ($why = $this->bnpl($store, $m)->rejection($amount, $phone, config('hyperpay.currency', 'SAR')))) {
                $off[$m] = $why;
            }
        }

        return $off;
    }

    /**
     * طرق الدفع للعميل شجرةً كما في إقامتك: البطاقة البنكية ← مدى / فيزا وماستركارد / Apple Pay، و«ادفع لاحقًا» ← تابي / تمارا.
     * الأب المعطّل يخفي أبناءه، والمجموعة بلا أبناء لا تظهر. on = الطرق المقصودة (افتراضيًا: الظاهرة في إتمام الطلب).
     *
     * @return list<array{key:string, label:string, children:list<array{method:string, brand:?string, label:string}>}>
     */
    public function methodTree(OnlineStore $store, ?array $on = null): array
    {
        $on ??= $this->methods($store);
        $tree = [
            ['key' => 'bank_card', 'label' => __('البطاقة البنكية'), 'children' => in_array('card', $on, true)
                ? array_values(array_filter(array_map(fn ($b) => ['method' => 'card', 'brand' => $b, 'label' => $b === 'applepay' ? 'Apple Pay' : __(OnlinePayment::METHODS[$b]), 'hosted' => $this->viaLfeen($store, $b)], $this->cardBrands($store)),
                    fn ($c) => $c['brand'] !== 'applepay' || $c['hosted'] || $this->applePayDomainReady($store))) : []],
            ['key' => 'pay_later', 'label' => __('ادفع لاحقًا'), 'children' => array_values(array_map(fn ($m) => ['method' => $m, 'brand' => null, 'label' => __(self::METHODS[$m][0]), 'hosted' => $this->viaLfeen($store, $m)],
                array_filter(Bnpl::keys(), fn ($m) => in_array($m, $on, true))))],
        ];

        return array_values(array_filter($tree, fn ($g) => $g['children'] !== []));
    }

    /**
     * شجرة صفحة الدفع (TAS-3015): مدى وفيزا/ماستركارد خيار واحد «بطاقة بنكية» (bank=true، وbrands = المسموح منهما)،
     * يعرف المتصفح علامته من أول أرقامه، وApple Pay وتابي وتمارا كما هي.
     */
    public static function unifyCards(array $tree): array
    {
        return array_map(function ($g) {
            $cards = array_values(array_filter($g['children'], fn ($c) => $c['method'] === 'card' && in_array($c['brand'], ['mada', 'card'], true)));
            if ($cards === []) {
                return $g;
            }
            $rest = array_values(array_filter($g['children'], fn ($c) => ! in_array($c, $cards, true)));
            // عبر بوابة دفع لفين (hosted): البطاقة تُدخل في صفحة لفين، وطريقة card تقبل مدى أيضًا فتُرسل علامتها مباشرة
            $hosted = collect($cards)->contains(fn ($c) => ! empty($c['hosted']));
            $brands = array_column($cards, 'brand');
            $g['children'] = [['method' => 'card', 'brand' => $hosted ? (in_array('card', $brands, true) ? 'card' : 'mada') : null, 'bank' => true, 'hosted' => $hosted, 'brands' => $brands, 'label' => __('بطاقة بنكية')], ...$rest];

            return $g;
        }, $tree);
    }

    /**
     * يبدأ دفعة للطلب: رابط دفع بطريقته ثم جلسة المزود (البطاقات تهيّئ صفحة HyperPay، وتابي وتمارا رابط التحويل).
     *
     * @throws GatewayException|ValidationException
     */
    public function start(OnlineOrder $order, string $method, ?string $brand = null, ?string $ip = null, bool $configured = false): OnlinePayment
    {
        $payment = $this->createLink($order, $method, $brand, $configured);
        try {
            return $this->checkout($payment, $ip);
        } catch (PaymentLinkException $e) {
            throw $e->errorCode === 'GATEWAY_ERROR' ? new GatewayException($e->getMessage()) : ValidationException::withMessages(['payment' => $e->getMessage()]);
        }
    }

    /** حالات المزود التي تعني أن العميل لم يكمل الدفع بعد (تمارا new، وتابي CREATED) */
    public const BNPL_OPEN = ['new', 'CREATED'];

    /**
     * قبل محاولة دفع جديدة (طلب حسن #51 و#52): جلسة تابي أو تمارا السابقة التي لم يكملها العميل تُلغى لدى المزود
     * فلا يُدفع الطلب مرتين، ثم تُغلق عندنا، فتُفتح صفحة الدفع الجديدة بدل «دفعة سابقة قيد التأكيد».
     * وما أكمله العميل فعلًا يُعتمد كما هو، وما تعذّر سؤال المزود عنه يبقى ليحسمه الإشعار.
     */
    private function releaseAbandonedBnpl(OnlineOrder $order): void
    {
        $store = $order->store;
        foreach (OnlinePayment::where('online_order_id', $order->id)->whereIn('status', ['initiated', 'pending'])->get() as $p) {
            if (! Bnpl::is($p->provider) || ! $p->gateway_id || ! $store) {
                continue;
            }
            try {
                $bnpl = $this->bnpl($store, $p->provider);
                $r = $bnpl->confirm($p);
            } catch (\Throwable $e) {
                report($e);

                continue;
            }
            if ($r['status'] !== 'pending' || ! in_array($r['message'], self::BNPL_OPEN, true)) {
                $r['status'] === 'pending' || $this->apply($p, $r['status'], ['gateway_id' => $r['id'] ?? $p->gateway_id, 'result_message' => $r['message'] ? Str::limit($r['message'], 250) : null]);

                continue;
            }
            $void = method_exists($bnpl, 'void') ? $bnpl->void($p) : 'voided';
            if ($void === 'completed') {
                $this->verify($p->fresh());
            } elseif ($void === 'voided') {
                OnlinePayment::whereKey($p->id)->whereIn('status', ['initiated', 'pending'])->update(['status' => 'failed', 'result_message' => 'abandoned', 'link_expires_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /**
     * رجع العميل من صفحة الدفع دون إتمامه: تُغلق محاولاته المفتوحة، وتُلغى نية الدفع لدى لفين فلا يُدفع من تبويب قديم.
     * يُرجع null إن صار الطلب قابلًا للإلغاء، أو 'paid' أو 'pending' إن دُفع أو كانت دفعته قيد التأكيد فلا يُلغى، أو 'cancelled' إن أُلغي قبلها.
     */
    public function closeOpen(OnlineOrder $order): ?string
    {
        foreach (OnlinePayment::where('online_order_id', $order->id)->whereIn('status', ['initiated', 'pending'])->get() as $p) {
            $p = $this->verify($p);
            if (in_array($p->status, ['pending', 'paid'], true)) {
                return $p->status;
            }
            if ($p->status !== 'initiated') {
                continue;
            }
            if ($p->gateway === 'lfeen' && $p->gateway_id && ! $this->lfeen()->cancel($p)) {
                $p = $this->verify($p);
                if (in_array($p->status, ['pending', 'paid'], true)) {
                    return $p->status;
                }
            }
            $p->isFinal() || $p->update(['status' => 'failed', 'result_message' => 'cancelled', 'link_expires_at' => now()]);
        }

        return match ($order->fresh()->status) {
            'pending_payment' => null,
            'cancelled' => 'cancelled',
            default => 'paid',
        };
    }

    /**
     * رابط دفع موحّد للطلب (/pay/{token}، صلاحيته 30 دقيقة) بطريقة واحدة مقفلة عليه، كما في إقامتك.
     * رابط واحد مفتوح لكل طلب: الجديد يُنهي الأقدم، ويُرفض ما دام دفعٌ سابق قيد التأكيد لدى المزود.
     *
     * ‏$configured: الطريقة جاهزة في الحساب ولو أخفاها التاجر من إتمام الطلب (رابط نقطة البيع للطلب، TAS-4033).
     *
     * @throws ValidationException
     */
    public function createLink(OnlineOrder $order, string $method, ?string $brand = null, bool $configured = false): OnlinePayment
    {
        $store = $order->store;
        if ($order->status !== 'pending_payment') {
            throw ValidationException::withMessages(['order' => __('هذا الطلب لا ينتظر الدفع.')]);
        }
        if (! in_array($method, $configured ? $this->configured($store) : $this->methods($store), true)) {
            throw ValidationException::withMessages(['payment' => __('طريقة الدفع غير متاحة الآن.')]);
        }
        if ($method === 'card') {
            $brand = in_array($brand, $this->cardBrands($store), true) ? $brand : ($this->cardBrands($store)[0] ?? 'card');
        }
        $this->releaseAbandonedBnpl($order);
        if ($order->fresh()->status !== 'pending_payment') {
            throw ValidationException::withMessages(['order' => __('دُفع هذا الطلب بالفعل.')]);
        }
        if (OnlinePayment::where('online_order_id', $order->id)->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['payment' => __('دفعة سابقة لهذا الطلب قيد التأكيد. انتظر نتيجتها قبل محاولة أخرى.')]);
        }
        $s = self::setting($store, $method);
        $mode = self::payMode($store, $s);

        return DB::transaction(function () use ($order, $method, $brand, $mode) {
            OnlinePayment::where('online_order_id', $order->id)->where('status', 'initiated')->where('link_expires_at', '>', now())->update(['link_expires_at' => now()]);
            $payment = OnlinePayment::create([
                'establishment_id' => $order->establishment_id, 'purpose' => 'store_order', 'online_order_id' => $order->id,
                'provider' => $method === 'card' ? 'hyperpay' : $method, 'mode' => $mode,
                'method' => $method === 'card' ? $brand : $method, 'amount' => $order->payNow(), 'currency' => config('hyperpay.currency'),
                'merchant_reference' => 'SBS'.now()->format('ymd').strtoupper(Str::random(10)), 'source' => 'store', 'status' => 'initiated',
                'link_token' => rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='), 'link_expires_at' => now()->addMinutes(self::LINK_MINUTES),
            ]);
            $order->update(['payment_method' => $method, 'online_payment_id' => $payment->id]);

            return $payment;
        });
    }

    /**
     * دفعة رابط نقطة البيع (TAS-3003): مثل start لكن على فاتورة صادرة بمتبقيها، وطريقتها ما اختاره العميل من المسموح.
     *
     * @throws GatewayException|ValidationException
     */
    public function startInvoice(PayRequest $req, string $method, ?string $brand = null, ?string $ip = null): OnlinePayment
    {
        $store = $req->store;
        if (! in_array($method, $this->configured($store), true) || ($method === 'card' && ! in_array($brand, $this->cardBrands($store), true))) { // روابط نقطة البيع بإعدادها المستقل
            throw ValidationException::withMessages(['payment' => __('طريقة الدفع غير متاحة الآن.')]);
        }
        $mine = fn () => $req->invoice_id ? OnlinePayment::where('invoice_id', $req->invoice_id) : OnlinePayment::where('pay_request_id', $req->id);
        if ($mine()->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['payment' => __('دفعة سابقة لهذه الفاتورة قيد التأكيد. انتظر نتيجتها قبل محاولة أخرى.')]);
        }
        $amount = $req->due();
        if ($amount <= 0.004) {
            throw ValidationException::withMessages(['payment' => __('دُفعت هذه الفاتورة، شكرًا لك.')]);
        }
        $s = self::setting($store, $method);
        $mode = self::payMode($store, $s);
        $payment = DB::transaction(function () use ($req, $method, $brand, $amount, $mine, $mode) {
            $mine()->where('status', 'initiated')->where('link_expires_at', '>', now())->update(['link_expires_at' => now()]);

            return OnlinePayment::create([
                'establishment_id' => $req->establishment_id, 'purpose' => 'store_order', 'invoice_id' => $req->invoice_id, 'pay_request_id' => $req->id,
                'provider' => $method === 'card' ? 'hyperpay' : $method, 'mode' => $mode,
                'method' => $method === 'card' ? $brand : $method, 'amount' => $amount, 'currency' => config('hyperpay.currency'),
                'merchant_reference' => 'SBP'.now()->format('ymd').strtoupper(Str::random(10)), 'source' => 'pos', 'status' => 'initiated',
                'link_token' => rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='), 'link_expires_at' => now()->addMinutes(self::LINK_MINUTES),
            ]);
        });
        try {
            return $this->checkout($payment, $ip);
        } catch (PaymentLinkException $e) {
            throw $e->errorCode === 'GATEWAY_ERROR' ? new GatewayException($e->getMessage()) : ValidationException::withMessages(['payment' => $e->getMessage()]);
        }
    }

    /**
     * «اشترِ الآن وادفع لاحقًا» من نقطة البيع (TAS-3180): جلسة دفع بجوال العميل لدى المزود المختار، فتصله رسالة المزود برابطه هو،
     * لا رابط من المتجر (تمارا: in-store-session، وتابي: جلسة ثم send_hpp_link). الدفعة «initiated» برقم الطلب أو الدفعة (gateway_id)
     * ورقم الجلسة (checkout_id)، ويحسمها الإشعار أو المتابعة الدورية كالدفع في المتجر.
     *
     * @throws ValidationException
     */
    public function startInStore(PayRequest $req, int $minutes): OnlinePayment
    {
        $store = $req->store;
        $provider = (string) $req->methods[0];
        $name = __(self::BNPL_NAMES[$provider] ?? $provider);
        if (! in_array($provider, $this->configured($store), true)) {
            throw ValidationException::withMessages(['pay_link.methods' => __(':p غير متاحة الآن في متجرك.', ['p' => $name])]);
        }
        $s = self::setting($store, $provider);
        $payment = OnlinePayment::create([
            'establishment_id' => $req->establishment_id, 'purpose' => 'store_order', 'invoice_id' => $req->invoice_id, 'pay_request_id' => $req->id,
            'provider' => $provider, 'mode' => self::payMode($store, $s), 'method' => $provider,
            'amount' => $req->due(), 'currency' => config('hyperpay.currency'),
            'merchant_reference' => 'SBP'.now()->format('ymd').strtoupper(Str::random(10)), 'source' => 'pos', 'status' => 'initiated',
            'link_token' => rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='), 'link_expires_at' => $req->expires_at,
        ]);
        if ($reason = $this->unavailable($store, (float) $payment->amount, $req->phone, [$provider])[$provider] ?? null) {
            $payment->update(['status' => 'failed', 'result_code' => 'REJECTED', 'result_message' => Str::limit($reason, 250)]);

            throw ValidationException::withMessages(['pay_link.methods' => $reason]);
        }
        try {
            [$id, $checkout] = $this->bnpl($store, $provider)->inStore($payment, ['store_code' => $store->slug] + $this->bnplOrder($payment), $minutes);
        } catch (\Throwable $e) {
            $code = $e instanceof GatewayException ? $e->resultCode : 'ERROR';
            in_array($code, ['IN_STORE_OFF', 'REJECTED'], true) || report($e);
            if ($code === 'AUTH' && $payment->mode !== 'test') {
                self::recordCheck($payment->mode === 'own' ? $store : null, $provider, false, Str::limit($e->getMessage(), 120), true);
            }
            $payment->update(['status' => 'failed', 'result_code' => Str::limit((string) $code, 20, ''), 'result_message' => Str::limit($e->getMessage(), 250)]);

            throw ValidationException::withMessages(['pay_link.methods' => match ($code) {
                'IN_STORE_OFF' => __('الدفع داخل المتجر غير مفعّل في حساب :p. اطلب تفعيله من :p، أو اختر طريقة أخرى.', ['p' => $name]),
                'REJECTED' => $e->getMessage(), // رسالة رفض تابي للعميل
                default => __('تعذّر إرسال طلب :p الآن. حاول بعد قليل أو اختر طريقة أخرى.', ['p' => $name]),
            }]);
        }
        $payment->update(['gateway_id' => $id, 'checkout_id' => $checkout]);

        return $payment;
    }

    /** اسما مزودي «اشترِ الآن وادفع لاحقًا» في رسائل الكاشير */
    public const BNPL_NAMES = Bnpl::NAMES;

    /** دفعة «اشترِ الآن وادفع لاحقًا» من نقطة البيع (رسالة المزود للعميل) لا رابط المتجر */
    public static function inStore(OnlinePayment $p): bool
    {
        return in_array($p->provider, PosPayLinks::DIRECT, true) && $p->forPos() && filled($p->checkout_id);
    }

    /** المتجر الذي تمر عبره الدفعة: متجر الطلب، أو متجر رابط الفاتورة */
    public static function storeOf(OnlinePayment $p): ?OnlineStore
    {
        return $p->forPos() ? PosPayLinks::requestOf($p)?->store : $p->order?->store;
    }

    /**
     * يفتح جلسة المزود لرابط الدفع. يُعاد الفحص في كل استدعاء (الصلاحية، والحالة، والطلب، والطريقة، والمبلغ)،
     * والاستدعاء المكرر يعيد الجلسة نفسها.
     *
     * @throws PaymentLinkException
     */
    public function checkout(OnlinePayment $payment, ?string $ip = null): OnlinePayment
    {
        $order = $payment->order;
        $store = self::storeOf($payment);
        if ($payment->link_expires_at && $payment->link_expires_at->isPast()) {
            throw new PaymentLinkException('TOKEN_EXPIRED', __('انتهت صلاحية رابط الدفع.'), 410);
        }
        if ($payment->status !== 'initiated') {
            throw new PaymentLinkException('ALREADY_PROCESSED', __('عولج هذا الدفع من قبل.'));
        }
        if ($payment->forPos()) {
            $due = $store ? (float) PosPayLinks::requestOf($payment)?->due() : 0.0;
            if ($due <= 0.004) {
                throw new PaymentLinkException('ORDER_INVALID', __('هذه الفاتورة لا تنتظر الدفع.'));
            }
        } elseif (! $order || $order->status !== 'pending_payment') {
            throw new PaymentLinkException('ORDER_INVALID', __('هذا الطلب لا ينتظر الدفع.'));
        } else {
            $due = $order->payNow();
        }
        $method = $payment->provider === 'hyperpay' ? 'card' : $payment->provider;
        if (! in_array($method, $this->methods($store), true) || ($method === 'card' && ! in_array($payment->method, $this->cardBrands($store), true))) {
            throw $payment->method === 'applepay'
                ? new PaymentLinkException('APPLE_PAY_NOT_AVAILABLE', __('Apple Pay غير متاح الآن في هذا المتجر.'))
                : new PaymentLinkException('METHOD_DISABLED', __('طريقة الدفع غير متاحة الآن.'));
        }
        if (abs((float) $payment->amount - $due) > 0.005) {
            $payment->update(['link_expires_at' => now()]);

            throw new PaymentLinkException('AMOUNT_CHANGED', $payment->forPos() ? __('تغيّر المبلغ المتبقي على الفاتورة. افتح الدفع من جديد.') : __('تغيّر مبلغ الطلب. افتح الدفع من جديد.'));
        }
        if ($payment->checkout_id || $payment->redirect_url) {
            return $payment;
        }

        try {
            if ($payment->mode !== 'own' && $this->viaLfeen($store, $method === 'card' ? $payment->method : $method)) {
                $c = $this->cardCustomer($payment, $ip);
                $this->lfeen()->create($payment, StoreDomain::route('store.lfp.return', $payment->public_id), StoreDomain::route('store.lfp.return', ['payment' => $payment->public_id, 'cancel' => 1]),
                    ['name' => trim($c['given'].' '.$c['surname']), 'email' => $c['email'], 'phone' => $this->payerPhone($payment)], $store->title().' — '.$payment->label());
            } elseif ($method === 'card') {
                $checkout = $this->gateway($store)->prepareCheckout($payment, $this->cardCustomer($payment, $ip));
                $payment->update(['checkout_id' => $checkout['id'], 'integrity' => $checkout['integrity'], 'entity_id' => $checkout['entity']]);
            } else {
                $phone = $payment->forPos() ? (PosPayLinks::requestOf($payment)?->phone ?: PosPayLinks::requestOf($payment)?->party?->phone) : $order->customer_phone;
                if ($reason = $this->unavailable($store, (float) $payment->amount, $phone, [$method])[$method] ?? null) {
                    $payment->update(['link_expires_at' => now()]);

                    throw new PaymentLinkException('METHOD_DISABLED', $reason);
                }
                [$id, $url] = $this->bnpl($store, $method)->start($payment, $this->bnplOrder($payment));
                $payment->update(['gateway_id' => $id, 'redirect_url' => $url]);
            }
        } catch (PaymentLinkException $e) {
            throw $e;
        } catch (\Throwable $e) {
            if ($e instanceof GatewayException && $e->resultCode === 'REJECTED') {
                // رفض المزود العميلَ عند إنشاء الجلسة: نتيجة عادية لا خطأ، فلا تُبلَّغ ويرى العميل رسالة المزود (قائمة فحص تابي)
                $payment->update(['status' => 'failed', 'result_code' => 'REJECTED', 'result_message' => Str::limit($e->getMessage(), 250)]);

                throw new PaymentLinkException('METHOD_DISABLED', $e->getMessage());
            }
            report($e);
            if ($e instanceof GatewayException && $e->resultCode === 'AUTH' && $method !== 'card' && $payment->mode !== 'test') {
                // المزود رفض المفاتيح نفسها: تُحجب الطريقة حتى تُصحَّح، ويرى السببَ صاحبُ المفاتيح (المنصة أو التاجر)
                self::recordCheck($payment->mode === 'own' ? $store : null, $method, false, Str::limit($e->getMessage(), 120), true);
            }
            Log::warning('Store payment link: checkout failed', ['payment' => $payment->id, 'link' => self::fingerprint($payment->link_token)]);
            $payment->update(['status' => 'failed', 'result_code' => Str::limit((string) ($e instanceof GatewayException ? $e->resultCode : 'ERROR'), 20, ''), 'result_message' => Str::limit($e->getMessage(), 250)]);

            throw new PaymentLinkException('GATEWAY_ERROR', __('تعذّر بدء الدفع الآن. جرّب طريقة أخرى أو حاول بعد قليل.'), 502);
        }

        return $payment;
    }

    /** دفعة رابط /pay/{token} لطلب متجر، أو null */
    public static function byLink(string $token): ?OnlinePayment
    {
        return OnlinePayment::with('order.store.establishment')->where('purpose', 'store_order')->whereNull('invoice_id')->whereNull('pay_request_id')->where('link_token', $token)->first();
    }

    /** بصمة الرمز للسجل بدل الرمز نفسه (أول 8 من SHA-256) */
    public static function fingerprint(?string $token): ?string
    {
        return $token ? substr(hash('sha256', $token), 0, 8) : null;
    }

    /**
     * حالة الرابط للعرض كما في إقامتك: Pending | CheckoutCreated | Expired | Processing | Paid | Failed.
     * انتهاء الصلاحية للعرض فقط؛ جلسة فُتحت قبل الانتهاء تبقى تحت المتابعة.
     */
    public static function linkStatus(OnlinePayment $p): string
    {
        return match ($p->status) {
            'paid' => 'Paid',
            'pending' => 'Processing',
            'failed' => 'Failed',
            'expired' => 'Expired',
            default => $p->link_expires_at?->isPast() ? 'Expired' : ($p->checkout_id || $p->redirect_url ? 'CheckoutCreated' : 'Pending'),
        };
    }

    /** تفاصيل الرابط (GET api/payments/link/{token}): للقراءة فقط ولا تفتح جلسة لدى المزود */
    public function linkDetails(OnlinePayment $p): array
    {
        $order = $p->order;
        $store = $order->store;
        $status = self::linkStatus($p);
        $reason = match (true) {
            in_array($status, ['Paid', 'Processing', 'Failed'], true) => 'ALREADY_PROCESSED',
            $status === 'Expired' => 'TOKEN_EXPIRED',
            $order->status !== 'pending_payment' => 'ORDER_INVALID',
            abs((float) $p->amount - $order->payNow()) > 0.005 => 'AMOUNT_CHANGED',
            ! in_array($p->provider === 'hyperpay' ? 'card' : $p->provider, $this->methods($store), true)
                || ($p->provider === 'hyperpay' && ! in_array($p->method, $this->cardBrands($store), true)) => $p->method === 'applepay' ? 'APPLE_PAY_NOT_AVAILABLE' : 'METHOD_DISABLED',
            default => null,
        };
        $messages = ['ALREADY_PROCESSED' => __('عولج هذا الدفع من قبل.'), 'TOKEN_EXPIRED' => __('انتهت صلاحية رابط الدفع.'), 'ORDER_INVALID' => __('هذا الطلب لا ينتظر الدفع.'),
            'AMOUNT_CHANGED' => __('تغيّر مبلغ الطلب. افتح الدفع من جديد.'), 'APPLE_PAY_NOT_AVAILABLE' => __('Apple Pay غير متاح الآن في هذا المتجر.'), 'METHOD_DISABLED' => __('طريقة الدفع غير متاحة الآن.')];
        $applePay = $p->method === 'applepay' ? [
            'brand' => 'APPLEPAY', 'entityId' => $p->entity_id, 'version' => 3, 'displayName' => $store->title(), 'countryCode' => 'SA', 'currencyCode' => $p->currency,
            'supportedNetworks' => ['mada', 'masterCard', 'visa'], 'merchantCapabilities' => ['supports3DS'], 'checkAvailability' => 'canMakePayments',
        ] : null;

        return [
            'orderNumber' => $order->number, 'storeName' => $store->title(), 'amount' => round((float) $p->amount, 2), 'currencyCode' => $p->currency,
            'method' => $p->method, 'methodLabel' => $p->method === 'applepay' ? 'Apple Pay' : __(OnlinePayment::METHODS[$p->method] ?? self::METHODS[$p->method][0] ?? $p->method), 'provider' => match ($p->provider) {
                'hyperpay' => 'HyperPay', default => Bnpl::LATIN[$p->provider] ?? $p->provider
            },
            'hyperPayBrands' => $p->provider === 'hyperpay' ? (HyperPay::BRANDS[$p->method] ?? 'VISA MASTER') : null,
            'status' => $status, 'canPay' => $reason === null, 'expiresAtUtc' => $p->link_expires_at?->utc()->toIso8601ZuluString(),
            'requiredPayerFields' => [], 'applePay' => $applePay, 'unavailableReasonCode' => $reason, 'unavailableReason' => $reason ? $messages[$reason] : null,
        ];
    }

    /**
     * رجع العميل من تابي أو تمارا بنجاح ولم يُعرف الحكم بعد (تعذّر سؤال المزود مؤقتًا): الدفعة «قيد التأكيد» لا «لم تكتمل»،
     * ويحسمها الإشعار أو المتابعة كل 5 دقائق (TAS-3070).
     */
    public static function awaitConfirmation(OnlinePayment $p, string $outcome): void
    {
        if ($outcome === 'success' && $p->status === 'initiated' && $p->gateway_id && Bnpl::is($p->provider)) {
            $p->update(['status' => 'pending']);
        }
    }

    /** نتيجة البطاقة من الخادم (صفحة الرجوع أو المتابعة)، كما في دفع الاشتراك */
    public function verify(OnlinePayment $payment, ?string $bnplId = null): OnlinePayment
    {
        if ($payment->isFinal()) {
            return $payment;
        }
        $store = self::storeOf($payment);
        if (! $store) {
            return $payment;
        }
        if ($payment->gateway === 'lfeen') {
            if (! $payment->gateway_id) {
                return $payment;
            }
            try {
                $r = $this->lfeen()->status($payment);
            } catch (\Throwable $e) {
                report($e);

                return $payment;
            }
            if ($r['status'] === 'initiated') {
                // رفض لم يُنهِ الدفعة (TAS-3425): يُحفظ سببه والمحاولات الباقية، والعميل يجرّب في صفحة لفين نفسها
                $retry = ['result_code' => $r['retries_left'] !== null ? ($r['fields']['result_code'] ?? null) : null,
                    'result_message' => $r['retries_left'] !== null ? ($r['fields']['result_message'] ?? null) : null, 'retries_left' => $r['retries_left']];
                if ($payment->status === 'initiated' && $retry !== $payment->only(array_keys($retry))) {
                    OnlinePayment::whereKey($payment->id)->where('status', 'initiated')->update($retry + ['updated_at' => now()]);
                    $payment->refresh();
                }

                return $payment;
            }
            if ($r['status'] === 'pending' && $payment->status === 'pending') {
                return $payment;
            }
            if ($r['status'] === 'paid' && $payment->retries_left !== null) {
                // نجحت بعد رفض سابق: لا يبقى سبب الرفض على دفعة مدفوعة
                OnlinePayment::whereKey($payment->id)->whereNotIn('status', ['paid', 'failed', 'expired'])->update(['result_code' => null, 'result_message' => null, 'retries_left' => null]);
            }

            return $this->apply($payment, $r['status'], $r['fields']);
        }
        if ($payment->provider !== 'hyperpay') {
            try {
                $r = $this->bnpl($store, $payment->provider)->confirm($payment, $bnplId);
            } catch (\Throwable $e) {
                report($e);

                return $payment;
            }
            if ($r['status'] === 'pending' && $payment->status === 'initiated' && in_array($r['message'], self::BNPL_OPEN, true)) {
                // لم يكمل العميل الدفع لدى المزود (تراجع أو ما زال في صفحته): تبقى الدفعة مفتوحة لا «قيد التأكيد»،
                // فيعود إلى صفحة الدفع ويجرّب من جديد (طلب حسن #51)، ويبقى طلب نقطة البيع قابلًا للإلغاء من الكاشير
                return $payment;
            }
            if ($r['status'] === 'paid' && $r['amount'] !== null && abs($r['amount'] - (float) $payment->amount) > 0.005) {
                $r = ['status' => 'failed', 'message' => 'Amount mismatch'] + $r;
            }

            return $this->apply($payment, $r['status'], ['gateway_id' => $r['id'] ?? $payment->gateway_id, 'result_message' => $r['message'] ? Str::limit($r['message'], 250) : null]);
        }
        if (! $payment->checkout_id) {
            return $payment;
        }
        $gw = $this->gateway($store);
        try {
            $data = $gw->checkoutStatus($payment);
            if (str_starts_with((string) data_get($data, 'result.code'), '200.300.404')) {
                $charge = $gw->findCharge($payment);
                $code = (string) data_get($charge, 'result.code', '');
                if ($charge === null || HyperPay::classify($code) === 'pending') {
                    return $payment;
                }
                if (str_starts_with($code, '700.400.580')) {
                    return $this->apply($payment, 'expired', ['result_code' => '700.400.580']);
                }
                $data = $charge;
            }
        } catch (\Throwable $e) {
            report($e);

            return $payment;
        }

        return $this->completeCard($payment, $data);
    }

    /** نتيجة HyperPay (من الرجوع أو الـ webhook) بعد مطابقة المبلغ والعملة والمرجع */
    public function completeCard(OnlinePayment $payment, array $data): OnlinePayment
    {
        $code = (string) data_get($data, 'result.code', '');
        $status = HyperPay::classify($code);
        $amount = data_get($data, 'amount');
        $ref = data_get($data, 'merchantTransactionId');
        if ($status === 'paid' && ($amount === null || abs((float) $amount - (float) $payment->amount) > 0.005 || ($ref !== null && $ref !== $payment->merchant_reference)
            || (($cur = data_get($data, 'currency')) !== null && strtoupper((string) $cur) !== strtoupper($payment->currency)))) {
            Log::warning('Store payment: mismatched HyperPay result', ['payment' => $payment->id, 'amount' => $amount, 'ref' => $ref]);
            $status = 'failed';
        }
        if ($status === 'pending' && $payment->status === 'initiated' && ! data_get($data, 'id')) {
            return $payment;
        }

        return $this->apply($payment, $status, [
            'result_code' => Str::limit($code, 20, ''), 'result_message' => Str::limit((string) data_get($data, 'result.description', ''), 250),
            'gateway_id' => data_get($data, 'id', $payment->gateway_id), 'brand' => data_get($data, 'paymentBrand', $payment->brand),
            'last4' => data_get($data, 'card.last4Digits', $payment->last4),
            // شبكة البطاقة (TAS-3933): من العلامة، وتحت Apple Pay من BIN البطاقة
            'card_bin' => ($bin = preg_replace('/\D/', '', (string) data_get($data, 'card.bin', '')) ?: null) ? substr($bin, 0, 8) : $payment->card_bin,
            'card_network' => self::network(data_get($data, 'paymentBrand', $payment->brand), $bin ?? $payment->card_bin) ?? $payment->card_network,
            'approval_code' => Str::limit((string) (data_get($data, 'resultDetails.AuthCode') ?? data_get($data, 'resultDetails.authCode') ?? data_get($data, 'resultDetails.ApprovalCode') ?? ''), 30, '') ?: null,
        ]);
    }

    /** يطبّق النتيجة مرة واحدة: المدفوعة تفتح الطلب للتاجر وتدخل المحفظة (وضع المنصة) */
    private function apply(OnlinePayment $payment, string $status, array $fields): OnlinePayment
    {
        return DB::transaction(function () use ($payment, $status, $fields) {
            $p = OnlinePayment::whereKey($payment->id)->lockForUpdate()->first();
            if ($p->isFinal()) {
                return $p;
            }
            $p->fill(array_filter($fields, fn ($v) => $v !== null) + ['status' => $status]);
            if ($status !== 'paid') {
                $p->save();
                if (in_array($status, ['failed', 'expired'], true) && self::inStore($p)) {
                    // رفض المزود الطلب أو انتهت جلسته: يُغلق طلب نقطة البيع، فيعرف الكاشير أن العميل لم يدفع
                    PayRequest::whereKey($p->pay_request_id)->where('status', 'open')->update(['status' => 'cancelled', 'cancelled_at' => now()]);
                }

                return $p;
            }
            $p->paid_at = now();
            if ($p->mode === 'platform') {
                $f = self::feeParts($p->provider, (float) $p->amount, $p->card_network);
                [$p->fee, $p->fee_vat] = [$f['total'], $f['vat']]; // المخصوم شاملًا ضريبته، وجزء الضريبة منه
            }
            $p->save();
            if ($p->forPos()) {
                return $this->applyInvoice($p);
            }
            $order = OnlineOrder::whereKey($p->online_order_id)->lockForUpdate()->first();
            if (! in_array($order->status, OnlineOrder::UNPAID, true)) {
                // دُفع مرتين (صفحتان مفتوحتان) أو بعد إلغاء الطلب: تُسترد هذه الدفعة
                $p->update(['fee' => 0, 'fee_vat' => 0]);
                DB::afterCommit(fn () => $this->refundPayment($p, (float) $p->amount, 'دفعة لطلب '.$order->number.' '.__(OnlineOrder::STATUSES[$order->status]), 'duplicate'));

                return $p;
            }
            // «لم يكتمل الدفع» ثم وصلت الدفعة متأخرة: يعود الطلب جديدًا ويُراجع المخزون عند قبوله كباقي الطلبات
            LfeenPay::paid($order);
            $order->update(['status' => Preorders::statusAfterPayment($order), 'paid_online' => true, 'online_payment_id' => $p->id, 'payment_method' => $p->provider === 'hyperpay' ? 'card' : $p->provider, 'cancelled_at' => null, 'cancel_reason' => null, 'cancelled_by' => null]);
            // حجز السيارة بعربون (TAS-2931) يُحسب من وقت الدفع
            Vehicles::extend($order);
            // المنتجات الرقمية تُسلَّم فور تأكيد الدفع (TAS-2775)
            app(DigitalGoods::class)->deliverOrder($order);
            // ولا تجهيز ينتظره الطلب الرقمي كله (BUG-5113): يكتمل بفاتورته بعد حفظ الدفعة
            DB::afterCommit(fn () => app(OnlineOrderService::class)->digitalInvoice($order));
            // بطاقات الخصم (TAS-2984) تصدر فور الدفع
            app(DiscountCards::class)->fromOrder($order);
            // اشتراكات النادي الرياضي وتمديدها من بوابة المشتركين (TAS-3615)
            app(GymMemberships::class)->fromOrder($order);
            if ($p->mode === 'platform') {
                $label = self::label($p).' — '.$order->number;
                StoreWalletEntry::create(['establishment_id' => $p->establishment_id, 'online_payment_id' => $p->id, 'online_order_id' => $order->id, 'kind' => 'payment', 'amount' => $p->amount, 'description' => $label]);
                if ((float) $p->fee > 0) {
                    StoreWalletEntry::create(['establishment_id' => $p->establishment_id, 'online_payment_id' => $p->id, 'online_order_id' => $order->id, 'kind' => 'fee', 'amount' => -$p->fee, 'description' => $label]);
                }
            }

            return $p;
        });
    }

    /** دفعة رابط نقطة البيع: سند قبض على الفاتورة، والمبلغ في المحفظة متاحًا بعد مدة الحجز (لا توصيل ينتظره) */
    private function applyInvoice(OnlinePayment $p): OnlinePayment
    {
        $invoice = $p->invoice_id ? Invoice::whereKey($p->invoice_id)->lockForUpdate()->first() : null;
        if (! app(PosPayLinks::class)->settle($p)) {
            // سُددت الفاتورة بطريقة أخرى أو أُلغيت، أو تعذّر إصدار الطلب، قبل تأكيد الدفع: تُسترد هذه الدفعة
            $p->update(['fee' => 0, 'fee_vat' => 0]);
            $ref = $invoice?->number ?? PosPayLinks::requestOf($p)?->reference() ?? '';
            DB::afterCommit(fn () => $this->refundPayment($p, (float) $p->amount, 'دفعة لفاتورة '.$ref.' لم تعد تنتظر الدفع', 'duplicate'));

            return $p;
        }
        $invoice ??= Invoice::find($p->fresh()->invoice_id);
        if ($p->mode === 'platform') {
            $label = self::label($p).' — '.($invoice?->number ?? PosPayLinks::requestOf($p)?->reference());
            StoreWalletEntry::create(['establishment_id' => $p->establishment_id, 'online_payment_id' => $p->id, 'kind' => 'payment', 'amount' => $p->amount, 'description' => $label]);
            if ((float) $p->fee > 0) {
                StoreWalletEntry::create(['establishment_id' => $p->establishment_id, 'online_payment_id' => $p->id, 'kind' => 'fee', 'amount' => -$p->fee, 'description' => $label]);
            }
            self::refreshAvailability($p);
        }

        return $p;
    }

    /** رسوم المنصة على الدفعة شاملة ضريبتها: البطاقات بنسبة شبكتها (مدى أو غيرها، TAS-3933)، والتقسيط بنسبة مزوده */
    public static function feeFor(string $provider, float $amount, ?string $network = null): float
    {
        return self::feeParts($provider, $amount, $network)['total'];
    }

    /**
     * الرسوم وضريبتها كما يحسبها البنك: النسبة والمبلغ الثابت مقرّبين، ثم الضريبة عليهما إن كانت المنصة تضيفها (fee_vat).
     *
     * @return array{fee: float, vat: float, total: float}
     */
    public static function feeParts(string $provider, float $amount, ?string $network = null): array
    {
        [$pct, $fixed] = $provider === 'hyperpay' ? self::cardRate($network) : self::bnplRate($provider);
        $fee = round($amount * $pct / 100 + $fixed, 2);
        $vat = round($fee * self::feeVatRate() / 100, 2);

        return ['fee' => $fee, 'vat' => $vat, 'total' => round($fee + $vat, 2)];
    }

    /** نسبة الضريبة المضافة إلى رسوم الدفع (0 إن لم تفعّلها المنصة) */
    public static function feeVatRate(): float
    {
        $s = self::platform();

        return ! empty($s['fee_vat']) ? (float) $s['vat_rate'] : 0.0;
    }

    /** نص نسبة ومبلغ ثابت «2.5% + 1 ر.س» */
    private static function rateText(float $p, float $x): string
    {
        $n = fn (float $v) => rtrim(rtrim(number_format($v, 3), '0'), '.');

        return $x > 0 ? __(':p% + :x ر.س', ['p' => $n($p), 'x' => $n($x)]) : $n($p).'%';
    }

    /** « + ضريبة 15%» بعد نص الرسوم إن كانت الضريبة تُضاف إليها */
    private static function vatSuffix(): string
    {
        $v = self::feeVatRate();

        return $v > 0 ? __(' + ضريبة :v%', ['v' => rtrim(rtrim(number_format($v, 2), '0'), '.')]) : '';
    }

    /** [النسبة، والمبلغ الثابت] لبطاقة على هذه الشبكة: مدى بنسبتها إن حددتها المنصة، وإلا نسبة البطاقات */
    public static function cardRate(?string $network): array
    {
        $s = self::platform();
        $mada = $network === 'mada' && filled($s['mada_fee_percent'] ?? null);

        return [(float) $s[$mada ? 'mada_fee_percent' : 'card_fee_percent'], (float) ($mada ? ($s['mada_fee_fixed'] ?? $s['card_fee_fixed']) : $s['card_fee_fixed'])];
    }

    /** نص الرسوم «2.5% + 1 ر.س للعملية + ضريبة 15%» لشبكة بطاقة */
    public static function cardRateLabel(?string $network): string
    {
        return __(':rate للعملية', ['rate' => self::rateText(...self::cardRate($network))]).self::vatSuffix();
    }

    /** ملخص رسوم المنصة للتاجر والأدمن: مدى منفصلة إن اختلفت نسبتها عن البطاقات، والتقسيط، ثم الضريبة مرة واحدة */
    public static function feeSummary(): string
    {
        $card = __(':rate للعملية', ['rate' => self::rateText(...self::cardRate(null))]);
        $bnpl = self::rateText((float) self::platform()['bnpl_fee_percent'], (float) self::platform()['bnpl_fee_fixed']);
        $out = self::cardRate('mada') === self::cardRate(null)
            ? __('البطاقات :card، والتقسيط :b', ['card' => $card, 'b' => $bnpl])
            : __('مدى :mada، وفيزا وماستركارد :card، والتقسيط :b', ['mada' => __(':rate للعملية', ['rate' => self::rateText(...self::cardRate('mada'))]), 'card' => $card, 'b' => $bnpl]);
        $v = self::feeVatRate();

        return $v > 0 ? $out.__('، وتُضاف إليها ضريبة القيمة المضافة :v%', ['v' => rtrim(rtrim(number_format($v, 2), '0'), '.')]) : $out;
    }

    /**
     * شبكة البطاقة من علامة HyperPay (paymentBrand)، وتحت المحافظ (Apple Pay) من BIN البطاقة:
     * قائمة BIN مدى أولًا (بطاقات مدى المشتركة تبدأ بـ 4 أو 5)، ثم 4 فيزا، و51–55 و2221–2720 ماستركارد، و34 و37 أمريكان إكسبريس.
     */
    public static function network(?string $brand, ?string $bin): ?string
    {
        $byBrand = ['MADA' => 'mada', 'VISA' => 'visa', 'MASTER' => 'master', 'AMEX' => 'amex'][strtoupper((string) $brand)] ?? null;
        if ($byBrand || strlen((string) $bin) < 6) {
            return $byBrand;
        }
        $six = substr($bin, 0, 6);
        $four = (int) substr($bin, 0, 4);

        return match (true) {
            in_array($six, HyperPay::madaBins(), true) => 'mada',
            $bin[0] === '4' => 'visa',
            in_array(substr($bin, 0, 2), ['51', '52', '53', '54', '55'], true) || ($four >= 2221 && $four <= 2720) => 'master',
            in_array(substr($bin, 0, 2), ['34', '37'], true) => 'amex',
            default => null,
        };
    }

    /**
     * نوع البطاقة كما يراه التاجر والعميل (TAS-3933): «مدى»، أو «فيزا»، أو «Apple Pay (مدى)»، أو «Apple Pay» إن لم تصل الشبكة.
     * null = لا علامة ولا شبكة. $translate = false للنص العربي المحفوظ في المراجع.
     */
    public static function cardType(?string $brand, ?string $network, bool $translate = true): ?string
    {
        $t = fn (string $s) => $translate ? __($s) : $s;
        $network ??= self::network($brand, null); // دفعة قديمة بلا شبكة محفوظة: من العلامة
        $net = isset(self::NETWORKS[$network]) ? $t(self::NETWORKS[$network]) : null;
        $brand = strtoupper((string) $brand);
        if (isset(self::WALLETS[$brand])) {
            return self::WALLETS[$brand].($net ? ' ('.$net.')' : '');
        }

        return $net ?? ($brand !== '' ? $brand : null);
    }

    /**
     * رسوم المنصة على الطريقة كما تُعرض للتاجر قبل التفعيل (TAS-3771): البطاقات وApple Pay «2.5% + 1 ر.س للعملية»،
     * والتقسيط بنسبة مزوده. null = بلا رسوم من المنصة (الدفع عند الاستلام والمحفظة)
     */
    public static function feeLabel(string $method): ?string
    {
        if (in_array($method, ['card', 'applepay', 'mada', 'visa', 'master', 'stc_pay'], true)) {
            return self::cardRateLabel($method === 'mada' ? 'mada' : null);
        }

        return in_array($method, Bnpl::keys(), true) ? __(':rate للعملية', ['rate' => self::rateText(...self::bnplRate($method))]).self::vatSuffix() : null;
    }

    /** عمولة المنصة على تابي أو تمارا (لكلٍّ نسبته، وإلا نسبة التقسيط العامة) */
    public static function bnplFeePercent(string $provider): float
    {
        $s = self::platform();

        return (float) ($s[$provider.'_fee_percent'] ?? null ?: $s['bnpl_fee_percent']);
    }

    /** [النسبة، والمبلغ الثابت] للتقسيط: نسبة المزود والمبلغ الثابت العام للتقسيط (TAS-3933) */
    public static function bnplRate(string $provider): array
    {
        return [self::bnplFeePercent($provider), (float) self::platform()['bnpl_fee_fixed']];
    }

    /** مبالغ هذا المزود بحساب المنصة لا تُتاح للتاجر قبل استيراد تسويته (TAS-3089) */
    public static function awaitsSettlement(string $provider): bool
    {
        // التسوية المستوردة لمزوديها فقط (ProviderSettlements)، وغيرهم يُتاح بعد settle_days
        return isset(ProviderSettlements::PROVIDERS[$provider]) && (bool) (self::platform()['await_'.$provider] ?? true);
    }

    /**
     * موعد إتاحة مبلغ دفعة بحساب المنصة للتسوية (TAS-3089)، وnull ما دام معلّقًا بلا موعد:
     * - بعد مدة الحجز من اكتمال الطلب (رابط نقطة البيع: من الدفع، فلا توصيل ينتظره)؛
     * - وبعد وصول المبلغ من المزود: تسويته المستوردة لتابي وتمارا، وإلا أقل مدة وصول تسويته (settle_days).
     */
    public static function availableAt(OnlinePayment $p): ?Carbon
    {
        $start = $p->forPos() ? $p->paid_at : $p->released_at;
        if ($p->mode !== 'platform' || ! $start || ! $p->paid_at) {
            return null;
        }
        $s = self::platform();
        $bnpl = Bnpl::is($p->provider);
        if ($bnpl && self::awaitsSettlement($p->provider) && ! $p->provider_settled_at) {
            return null;
        }
        $arrived = $p->provider_settled_at ?? $p->paid_at->copy()->addDays((int) ($s['settle_days_'.($bnpl ? $p->provider : 'card')] ?? 7));

        return $start->copy()->addDays((int) $s['hold_days'])->max($arrived);
    }

    /** يضع موعد الإتاحة لحركات الدفعة المعلّقة بلا موعد (الدفعة ورسومها واستردادها الجزئي قبل إتاحتها) متى عُرف */
    public static function refreshAvailability(OnlinePayment $p): void
    {
        if ($at = self::availableAt($p)) {
            StoreWalletEntry::where('online_payment_id', $p->id)->whereNull('store_payout_id')->whereNull('available_at')
                ->whereIn('kind', ['payment', 'fee', 'refund', 'fee_refund'])->update(['available_at' => $at]);
        }
    }

    /** اسم الطريقة كما يراه العميل والتاجر (بلا اسم مزود البطاقات) */
    /** الاسم بالعربية كما يُحفظ في المراجع والقيود (للعرض: labelFor) */
    public static function label(OnlinePayment $p): string
    {
        return $p->provider === 'hyperpay' ? (self::cardType($p->brand, $p->card_network, false) ?? 'البطاقات البنكية') : (Bnpl::NAMES[$p->provider] ?? $p->provider);
    }

    /** اسم الطريقة بلغة العرض من المزود والعلامة (لا من نص مخزَّن بلغة وقت الدفع، TAS-3017) */
    public static function labelFor(?string $provider, ?string $brand, ?string $network = null): string
    {
        return $provider === 'hyperpay' ? (self::cardType($brand, $network) ?? __('البطاقات البنكية')) : __(Bnpl::NAMES[$provider] ?? (string) $provider);
    }

    /** الطلب اكتمل وفوتر: تبدأ مدة الحجز، ويُتاح مبلغه بعدها متى وصل من المزود (availableAt) */
    public function released(OnlineOrder $order): void
    {
        $ids = StoreWalletEntry::where('online_order_id', $order->id)->whereNull('available_at')->whereNotNull('online_payment_id')->distinct()->pluck('online_payment_id');
        foreach (OnlinePayment::whereKey($ids)->whereNull('released_at')->get() as $p) {
            $p->update(['released_at' => now()]);
            self::refreshAvailability($p);
        }
    }

    /** اسم حساب المحفظة: المدفوعات الإلكترونية من كل القنوات، بلا ذكر قناة بعينها (طلب حسن 25/12) */
    public const WALLET_NAME = 'محفظة المدفوعات الإلكترونية';

    /** للمنشأة محفظة مدفوعات إلكترونية: فيها حركة، أو لها حساب دفع عبر المنصة (فتظهر في القائمة الجانبية) */
    public static function hasWallet(?int $estId): bool
    {
        return $estId && (StoreWalletEntry::where('establishment_id', $estId)->exists()
            || \App\Models\OnlineStore::where(['establishment_id' => $estId, 'payments_status' => 'approved'])->exists());
    }

    /** hasWallet للقائمة الجانبية، مخزّن دقيقة لأنه يعمل في كل صفحة، ويُمسح حين تتغير حالة الدفع في متجر المنشأة */
    public static function hasWalletCached(?int $estId): bool
    {
        return $estId && Cache::remember('nav-wallet:'.$estId, 60, fn () => self::hasWallet($estId));
    }

    public static function forgetWallet(?int $estId): void
    {
        Cache::forget('nav-wallet:'.$estId);
    }

    /** الحساب المالي الذي تُسجَّل فيه دفعة الفاتورة: الوسيط لمدفوعات المنصة، أو حساب مستحقات المزود للحساب الخاص */
    public static function account(OnlinePayment $p): FinancialAccount
    {
        [$key, $type, $name] = match (true) {
            $p->mode === 'platform' => ['store_wallet', 'wallet', self::WALLET_NAME],
            $p->mode === 'test' => ['store_test', 'wallet', 'مدفوعات وضع التجربة'],
            $p->provider === 'hyperpay' => ['store_card', 'wallet', 'مستحقات بوابة الدفع'],
            default => ['store_'.$p->provider, 'bnpl', Bnpl::NAMES[$p->provider] ?? $p->provider],
        };

        return FinancialAccount::firstOrCreate(['establishment_id' => $p->establishment_id, 'system_key' => $key], ['type' => $type, 'name' => $name, 'is_active' => true, 'all_branches' => true]);
    }

    /** دفعة فاتورة الطلب المدفوع في المتجر */
    public static function invoicePayment(OnlineOrder $order): ?array
    {
        $p = $order->paid_online && $order->online_payment_id ? OnlinePayment::find($order->online_payment_id) : null;
        if (! $p || $p->status !== 'paid') {
            return null;
        }

        // البطاقة وآخر أرقامها ورقما العملية والموافقة على سطر الدفع (TAS-2851)، والقيد كما هو على الحساب الوسيط
        return ['method' => 'transfer', 'amount' => $order->prepaid(), 'financial_account_id' => self::account($p)->id, 'reference' => Str::limit(self::label($p).' '.$p->merchant_reference, 100, ''),
            'meta' => ['channel' => 'store'] + PosPayLinks::paymentMeta($p)];
    }

    /** إلغاء طلب مدفوع: يُسترد المبلغ من المزود، وتُعكس حركته في المحفظة */
    public function refundOrder(OnlineOrder $order, string $reason): bool
    {
        $p = $order->paid_online && $order->online_payment_id ? OnlinePayment::find($order->online_payment_id) : null;
        $left = $p ? self::refundable($p) : 0.0;
        if (! $p || $p->status !== 'paid' || $left <= 0) {
            return true;
        }

        return $this->refundPayment($p, $left, $reason);
    }

    /** الباقي للاسترداد: المدفوع ناقص المسترد وناقص المعلّق لدى لفين */
    public static function refundable(OnlinePayment $p): float
    {
        $pending = $p->gateway === 'lfeen' ? LfeenGateway::pendingRefunds($p) : 0.0;

        return round((float) $p->amount - (float) $p->refunded_amount - $pending, 2);
    }

    /** إلغاء بعض منتجات طلب مدفوع (TAS-2783): يُسترد الفرق فقط */
    public function refundPart(OnlineOrder $order, float $amount, string $reason): bool
    {
        $p = $order->paid_online && $order->online_payment_id ? OnlinePayment::find($order->online_payment_id) : null;
        $amount = $p ? round(min($amount, self::refundable($p)), 2) : 0.0;
        if (! $p || $p->status !== 'paid' || $amount <= 0) {
            return true;
        }

        return $this->refundPayment($p, $amount, $reason);
    }

    /** مرتجع فاتورة دُفعت برابط دفع من نقطة البيع (TAS-3200): يُسترد المبلغ من المزود نفسه (تابي، تمارا…) */
    public function refundReturn(OnlinePayment $p, float $amount, string $reason): bool
    {
        $amount = round($amount, 2);
        if ($p->status !== 'paid' || $amount <= 0 || $amount - self::refundable($p) > 0.004) {
            return false;
        }

        return $this->refundPayment($p, $amount, $reason, 'requested_by_customer');
    }

    private function hyperpayRefund(HyperPay $gateway, OnlinePayment $p, float $amount): bool
    {
        $ok = $gateway->refund($p, $amount);
        $this->refundError = $ok ? null : $gateway->refundError;

        return $ok;
    }

    private function refundPayment(OnlinePayment $p, float $amount, string $reason, string $code = 'other'): bool
    {
        $store = self::storeOf($p);
        $this->refundError = null;
        try {
            // لفين: الاسترداد المعلّق مقبول، وأثره في المحفظة يُسجَّل حين يصل refund.succeeded (settleLfeenRefund)
            $lfeen = $store && $p->gateway === 'lfeen' ? $this->lfeen()->refund($p, $amount, $reason, $code) : null;
            if ($lfeen && $lfeen->status === 'pending') {
                $p->update(['result_message' => Str::limit('استرداد قيد التنفيذ لدى لفين: '.$reason, 250)]);

                return true;
            }
            $ok = $store && match (true) {
                $lfeen !== null => $lfeen->status === 'succeeded',
                $p->provider === 'hyperpay' => $this->hyperpayRefund($this->gateway($store), $p, $amount),
                default => $this->bnpl($store, $p->provider)->refund($p, $amount, $reason),
            };
            if ($lfeen && $lfeen->status === 'failed') {
                $this->refundError = $lfeen->failure_message;
            }
        } catch (LfeenPaymentsException $e) {
            report($e);
            $ok = false;
            $this->refundError = $e->getMessage();
        } catch (\Throwable $e) {
            report($e);
            $ok = false;
        }
        if (! $ok) {
            Log::warning('Store payment refund failed', ['payment' => $p->id]);
            $p->update(['result_message' => Str::limit('تعذّر الاسترداد آليًا: '.$reason, 250)]);

            return false;
        }
        // تابي وتمارا: يُسجَّل ما يقول المزود إنه استُرد (فلا يتكرر مع إشعاره)، وإن تعذّر سؤاله فالمبلغ المطلوب
        if (! ($lfeen ?? null) && Bnpl::is($p->provider) && $this->syncRefund($p, $reason) !== null) {
            return true;
        }
        $this->bookRefund($p, $amount, $reason);

        return true;
    }

    /**
     * يطابق المسترد لدى تمارا مع المسجّل عندنا (TAS-3070): استرداد من بوابة شركاء تمارا يصل بإشعار order_refunded
     * فيُسجَّل فرقه في المحفظة مرة واحدة. يُرجع الفرق المسجّل، أو null إن تعذّر سؤال تمارا.
     */
    public function syncRefund(OnlinePayment $p, ?string $reason = null): ?float
    {
        $store = self::storeOf($p);
        $client = $store && Bnpl::is($p->provider) && $p->gateway !== 'lfeen' ? $this->bnpl($store, $p->provider) : null;
        $total = $client ? rescue(fn () => $client->refunded($p), null) : null;
        $reason ??= match ($p->provider) {
            'tabby' => 'استرداد من لوحة تابي',
            'tamara' => 'استرداد من بوابة تمارا',
            default => 'استرداد من لوحة '.(Bnpl::NAMES[$p->provider] ?? $p->provider),
        };
        if ($total === null) {
            return null;
        }

        return DB::transaction(function () use ($p, $total, $reason) {
            $p = OnlinePayment::whereKey($p->id)->lockForUpdate()->first();
            $diff = round(min($total, (float) $p->amount) - (float) $p->refunded_amount, 2);
            if ($p->status !== 'paid' || $diff <= 0.004) {
                return 0.0;
            }
            $this->bookRefund($p, $diff, $reason);

            return $diff;
        });
    }

    /**
     * يحسم استردادًا معلقًا لدى لفين من حدث refund.succeeded أو refund.failed (TAS-3040). مرة واحدة لكل استرداد:
     * النجاح يسجّل أثره في المحفظة، والفشل يتركه بلا أثر ويكتب السبب في الدفعة ليُعاد يدويًا.
     */
    public function settleLfeenRefund(LfeenPayRefund $refund, bool $succeeded, ?string $failure = null): void
    {
        DB::transaction(function () use ($refund, $succeeded, $failure) {
            $refund = LfeenPayRefund::whereKey($refund->id)->lockForUpdate()->first();
            if (! $refund || $refund->status !== 'pending') {
                return;
            }
            $refund->update(['status' => $succeeded ? 'succeeded' : 'failed', 'settled_at' => now(), 'failure_message' => $succeeded ? null : Str::limit((string) ($failure ?: 'failed'), 250)]);
            $p = $refund->payment;
            if ($succeeded) {
                $this->bookRefund($p, (float) $refund->amount, (string) $refund->reason);
            } else {
                $p->update(['result_message' => Str::limit('تعذّر الاسترداد لدى لفين: '.($failure ?: $refund->reason), 250)]);
            }
        });
    }

    /** أثر الاسترداد الناجح: المبلغ المسترد في الدفعة، وعكس حركتها في محفظة المتجر مع رد العمولة بنسبتها */
    private function bookRefund(OnlinePayment $p, float $amount, string $reason): void
    {
        DB::transaction(function () use ($p, $amount, $reason) {
            $p->update(['refunded_amount' => round((float) $p->refunded_amount + $amount, 2), 'refunded_at' => now()]);
            $entries = StoreWalletEntry::where('online_payment_id', $p->id)->whereIn('kind', ['payment', 'fee'])->get();
            if ($entries->isEmpty()) {
                return;
            }
            $pay = $entries->firstWhere('kind', 'payment');
            $open = $pay?->store_payout_id || ($pay?->available_at && ! $pay->available_at->isFuture());
            if (round((float) $p->amount - (float) $p->refunded_amount, 2) <= 0.004) {
                // استرداد كامل: الدفعة ورسومها تُفتح مع عكسها فيصير أثرها صفرًا، ولا تنتظر تسوية المزود
                StoreWalletEntry::whereKey($entries->pluck('id'))->whereNull('store_payout_id')->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '>', now()))->update(['available_at' => now()]);
                $at = now();
            } else {
                // استرداد جزئي: يُخصم فورًا مما أُتيح أو حُوّل، وإلا يبقى مع الدفعة حتى تُتاح (فلا يُفتح باقيها قبل وصوله من المزود)
                $at = $open ? now() : $pay?->available_at;
            }
            // العمولة لا تُحتسب على المبلغ المسترد
            $ratio = $amount / max(0.01, (float) $p->amount);
            StoreWalletEntry::create(['establishment_id' => $p->establishment_id, 'online_payment_id' => $p->id, 'online_order_id' => $p->online_order_id, 'kind' => 'refund', 'amount' => -$amount, 'available_at' => $at, 'description' => Str::limit('استرداد — '.$reason, 160, '')]);
            if ((float) $p->fee > 0) {
                StoreWalletEntry::create(['establishment_id' => $p->establishment_id, 'online_payment_id' => $p->id, 'online_order_id' => $p->online_order_id, 'kind' => 'fee_refund', 'amount' => round((float) $p->fee * $ratio, 2), 'available_at' => $at, 'description' => 'رد رسوم الدفع']);
            }
        });
    }

    /**
     * المتابعة (كل 5 دقائق): الدفعات التي لم تعد نتيجتها تُسأل، والطلب الذي لم يُدفع خلال EXPIRE_MINUTES يُغلق «لم يكتمل الدفع»
     * ويُعاد حجز العرض، ولا يصل التاجر.
     */
    public function reconcile(): int
    {
        $n = 0;
        // طلب له رابط LFEEN Pay صالح ينتظر دافعه حتى تنتهي صلاحية الرابط (TAS-2824). وطلب الموظف اليدوي يبقى مسودة «بانتظار الدفع»
        // حتى يُدفع أو يُلغى، كمسودة نقطة البيع (TAS-3956)، فيُكمل دفعه بطريقة أخرى أو برابط جديد
        OnlineOrder::with('store')->where('status', 'pending_payment')->whereNull('created_by')->where('created_at', '<=', now()->subMinutes(self::EXPIRE_MINUTES))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('pay_requests')->whereColumn('pay_requests.online_order_id', 'online_orders.id')->where('pay_requests.status', 'open')->where('pay_requests.expires_at', '>', now()))
            ->orderBy('id')->limit(200)
            ->each(function (OnlineOrder $order) use (&$n) {
                $n++;
                foreach (OnlinePayment::where('online_order_id', $order->id)->whereIn('status', ['initiated', 'pending'])->get() as $p) {
                    $p = $this->verify($p);
                    // «قيد التأكيد» لدى المزود تبقى تحت المتابعة حتى 48 ساعة (sweep أدناه)
                    if ($p->status === 'initiated') {
                        $p->update(['status' => 'expired']);
                    }
                }
                DB::transaction(function () use ($order) {
                    $o = OnlineOrder::whereKey($order->id)->lockForUpdate()->first();
                    if ($o->status === 'pending_payment') {
                        Promotions::release($o->items()->pluck('promotion_id')->all());
                        Vehicles::release($o); // السيارة المحجوزة بطلب لم يُدفع تعود متاحة (BUG-4373)
                        $o->update(['status' => 'unpaid', 'cancelled_at' => now(), 'cancel_reason' => 'لم يكتمل الدفع', 'cancelled_by' => 'customer']);
                        LfeenPay::closed($o);
                    }
                });
            });

        return $n + $this->sweep();
    }

    /**
     * مطابقة دورية لدفعات البطاقات احتياطًا مع الـ webhook، كما في إقامتك: أقدم من 10 دقائق وأحدث من 48 ساعة.
     * ما بقي قيد التأكيد بعد 48 ساعة يُغلق منتهيًا.
     */
    public function sweep(): int
    {
        $n = 0;
        OnlinePayment::where('purpose', 'store_order')->whereIn('status', ['initiated', 'pending'])
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('provider', 'hyperpay')->whereNotNull('checkout_id'))->orWhere(fn ($q) => $q->where('gateway', 'lfeen')->whereNotNull('gateway_id'))
                ->orWhere(fn ($q) => $q->whereIn('provider', PosPayLinks::DIRECT)->whereNotNull('checkout_id')->whereNotNull('pay_request_id')))
            ->whereBetween('created_at', [now()->subHours(48), now()->subMinutes(10)])->orderBy('id')->limit(200)
            ->each(function (OnlinePayment $p) use (&$n) {
                $n++;
                $this->verify($p);
            });
        OnlinePayment::where('purpose', 'store_order')->where('status', 'pending')->where('created_at', '<', now()->subHours(48))->update(['status' => 'expired']);

        return $n;
    }

    /** أرصدة المحفظة: المعلّق (طلبات لم تكتمل أو في مدة الحجز)، والمتاح للتسوية، وما حُوّل @return array{pending:float, available:float, paid:float} */
    public static function balances(int $estId): array
    {
        $open = StoreWalletEntry::where('establishment_id', $estId)->whereNull('store_payout_id');
        $now = now();

        return [
            'pending' => round((float) (clone $open)->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '>', $now))->sum('amount'), 2),
            'available' => round((float) (clone $open)->whereNotNull('available_at')->where('available_at', '<=', $now)->sum('amount'), 2),
            'paid' => round((float) StorePayout::where('establishment_id', $estId)->where('status', 'paid')->sum('net'), 2),
        ];
    }

    /** الحساب البنكي في دفاتر المنشأة لحساب التسوية المعتمد من المنصة (TAS-2953)، وإلا null */
    public static function payoutAccount(int $estId): ?FinancialAccount
    {
        $account = PayoutAccounts::for($estId);

        return $account?->isApproved() && $account->financial_account_id
            ? FinancialAccount::where('establishment_id', $estId)->where('type', 'bank')->where('is_active', true)->find($account->financial_account_id) : null;
    }

    /** دورة تسوية المنشأة (الافتراضية أسبوعية) */
    public static function cycle(int|Establishment $est): string
    {
        $est = $est instanceof Establishment ? $est : Establishment::find($est);
        $c = $est?->settings['payout_cycle'] ?? null;

        return isset(self::CYCLES[$c]) ? $c : 'weekly';
    }

    /** هل يحين موعد الدورة في هذا اليوم؟ (الشهرية أول كل شهر، و«عند الطلب» لا تحين تلقائيًا) */
    public static function cycleDue(string $cycle, ?Carbon $at = null): bool
    {
        $at ??= now(config('app.display_timezone'));

        return match ($cycle) {
            'daily' => true,
            'weekly' => $at->dayOfWeek === (int) self::platform()['payout_weekday'],
            'monthly' => $at->day === 1,
            default => false,
        };
    }

    /** موعد التسوية التلقائية القادم للدورة، وnull لـ«عند الطلب» */
    public static function nextRun(string $cycle, ?Carbon $from = null): ?Carbon
    {
        $d = ($from ?? now(config('app.display_timezone')))->copy()->startOfDay()->addDay();
        for ($i = 0; $cycle !== 'manual' && $i < 32; $i++, $d->addDay()) {
            if (self::cycleDue($cycle, $d)) {
                return $d;
            }
        }

        return null;
    }

    /**
     * رسوم تحويل التسوية حسب مبلغها: أقل من الحد = الرسم الأعلى، والحد فأكثر = الأقل، وضريبتها إن كان للمنصة رقم ضريبي.
     *
     * @return array{fee: float, vat: float, total: float, rate: float, vat_number: ?string}
     */
    public static function transferFee(float $amount): array
    {
        $s = self::platform();
        $fee = round((float) ($amount < (float) $s['transfer_fee_threshold'] ? $s['transfer_fee_small'] : $s['transfer_fee_large']), 2);
        $vatNo = filled($s['vat_number']) ? (string) $s['vat_number'] : null;
        $rate = $vatNo ? (float) $s['vat_rate'] : 0.0;
        $vat = round($fee * $rate / 100, 2);

        return ['fee' => $fee, 'vat' => $vat, 'total' => round($fee + $vat, 2), 'rate' => $rate, 'vat_number' => $vatNo];
    }

    /**
     * إنشاء التسويات: لكل منشأة لها رصيد متاح يزيد على رسوم التحويل وحساب استلام معتمد، تسوية «مستحقة» بكشف حركاتها،
     * ورسوم التحويل وضريبتها حركة مخصومة فيها. $due = المنشآت التي تحين دورتها اليوم فقط (الأمر اليومي).
     *
     * @return int عدد التسويات المنشأة
     */
    public function preparePayouts(?int $estId = null, bool $due = false): int
    {
        $n = 0;
        $ids = StoreWalletEntry::whereNull('store_payout_id')->whereNotNull('available_at')->where('available_at', '<=', now())
            ->when($estId, fn ($q) => $q->where('establishment_id', $estId))->distinct()->pluck('establishment_id');
        foreach ($ids as $id) {
            $cycle = self::cycle($id);
            if ($due && ! self::cycleDue($cycle)) {
                continue;
            }
            $account = PayoutAccounts::for($id);
            if (! $account?->isApproved() || ! self::payoutAccount($id) || StorePayout::where('establishment_id', $id)->where('status', 'pending')->exists()) {
                continue; // بلا حساب تسوية معتمد، أو تسوية سابقة لم تُنفّذ بعد (تُضم حركاتها الجديدة للدورة التالية)
            }
            DB::transaction(function () use ($id, $account, $cycle, &$n) {
                $entries = StoreWalletEntry::where('establishment_id', $id)->whereNull('store_payout_id')->whereNotNull('available_at')->where('available_at', '<=', now())->lockForUpdate()->get();
                $available = round((float) $entries->sum('amount'), 2);
                $t = self::transferFee($available);
                if ($available <= $t['total']) {
                    return; // المتاح لا يغطي رسوم التحويل، فيبقى للدورة التالية
                }
                $sum = fn (array $kinds) => round((float) $entries->whereIn('kind', $kinds)->sum('amount'), 2);
                $payout = StorePayout::create([
                    'establishment_id' => $id, 'number' => 'PO-'.now()->format('ymd').'-'.str_pad((string) (StorePayout::where('establishment_id', $id)->count() + 1), 3, '0', STR_PAD_LEFT),
                    'period_from' => $entries->min('created_at'), 'period_to' => now()->toDateString(),
                    'gross' => $sum(['payment']), 'fees' => -$sum(['fee', 'fee_refund']), 'shipping' => -$sum(['shipping', 'ship_void']), 'refunds' => -$sum(['refund']),
                    'transfer_fee' => $t['fee'], 'transfer_vat' => $t['vat'], 'platform_vat_number' => $t['vat_number'], 'cycle' => $cycle, 'net' => round($available - $t['total'], 2),
                    'iban' => $account->iban, 'bank_name' => $account->bank_name, 'holder' => $account->holder,
                ]);
                StoreWalletEntry::whereKey($entries->pluck('id'))->update(['store_payout_id' => $payout->id]);
                StoreWalletEntry::create(['establishment_id' => $id, 'store_payout_id' => $payout->id, 'kind' => 'transfer', 'amount' => -$t['total'], 'available_at' => now(),
                    'description' => $t['vat'] > 0 ? 'رسوم تحويل التسوية '.$payout->number.' شاملة الضريبة' : 'رسوم تحويل التسوية '.$payout->number]);
                $n++;
            });
        }

        return $n;
    }

    /**
     * إلغاء تسوية مستحقة: تعود حركاتها إلى المتاح وتُحذف رسوم تحويلها.
     * الحالة تُفحص على الصف المقفول، فلا يُلغي طلبٌ متزامن تسويةً نُفّذت للتو فيُحوَّل مبلغها مرة ثانية (BUG-4276).
     *
     * @throws ValidationException
     */
    public static function cancelPayout(StorePayout $payout): void
    {
        DB::transaction(function () use ($payout) {
            $payout = StorePayout::whereKey($payout->id)->lockForUpdate()->first();
            if ($payout?->status !== 'pending') {
                throw ValidationException::withMessages(['payout' => __('التسوية ليست مستحقة.')]);
            }
            StoreWalletEntry::where('store_payout_id', $payout->id)->where('kind', 'transfer')->delete();
            StoreWalletEntry::where('store_payout_id', $payout->id)->update(['store_payout_id' => null]);
            $payout->update(['status' => 'cancelled']);
        });
    }

    /**
     * تنفيذ التسوية بعد التحويل البنكي من المنصة: سند تحويل في دفاتر المنشأة من الحساب الوسيط إلى بنكها (الصافي)،
     * والرسوم مصروفًا على الحساب الوسيط، فيعود رصيده إلى ما لم يُسوَّ بعد.
     */
    public function markPaid(StorePayout $payout, string $reference, ?int $adminId = null): StorePayout
    {
        return DB::transaction(function () use ($payout, $reference, $adminId) {
            $p = StorePayout::whereKey($payout->id)->lockForUpdate()->first();
            if ($p->status !== 'pending') {
                throw ValidationException::withMessages(['payout' => __('التسوية ليست مستحقة.')]);
            }
            $owner = User::where('establishment_id', $p->establishment_id)->where('role', 'owner')->orderBy('id')->first();
            // السند على الحساب الذي حُوّل إليه فعلًا (آيبان التسوية)، ولو تغيّر حساب التسوية بعد إنشائها
            $bank = FinancialAccount::where('establishment_id', $p->establishment_id)->where('type', 'bank')->get()->first(fn ($a) => Iban::normalize($a->iban) === Iban::normalize($p->iban))
                ?? self::payoutAccount($p->establishment_id);
            $transfer = null;
            if ($owner && $bank) {
                $wallet = FinancialAccount::firstOrCreate(['establishment_id' => $p->establishment_id, 'system_key' => 'store_wallet'], ['type' => 'wallet', 'name' => self::WALLET_NAME, 'is_active' => true, 'all_branches' => true]);
                $transfer = app(AccountTransferService::class)->create([
                    'from_account_id' => $wallet->id, 'to_account_id' => $bank->id, 'amount' => (float) $p->net, 'fee' => round((float) $p->fees + (float) $p->shipping + (float) $p->transfer_fee + (float) $p->transfer_vat, 2),
                    'reference' => Str::limit($reference, 60, ''), 'notes' => 'تسوية مدفوعات المتجر الإلكتروني '.$p->number,
                ], $owner, true);
            }
            $p->update(['status' => 'paid', 'reference' => $reference, 'paid_at' => now(), 'paid_by' => $adminId, 'account_transfer_id' => $transfer?->id]);

            return $p;
        });
    }

    /** بيانات العميل التي تطلبها HyperPay للتحقق ثلاثي الأبعاد */
    private function cardCustomer(OnlinePayment $p, ?string $ip): array
    {
        if ($p->forPos()) {
            $party = $p->invoice?->party ?? PosPayLinks::requestOf($p)?->party;
            $parts = preg_split('/\s+/u', trim((string) $party?->name)) ?: [];
            $given = ($parts[0] ?? '') ?: 'Customer';
            $email = $party?->email ?: 'customer+'.$p->public_id.'@'.(parse_url(config('app.url'), PHP_URL_HOST) ?: 'example.com');

            return [
                'email' => Str::limit($email, 120, ''), 'given' => Str::limit($given, 48, ''), 'surname' => Str::limit(count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : $given, 48, ''),
                'street' => Str::limit(self::partyAddress($party) ?: 'Riyadh', 95, ''), 'city' => Str::limit($city = ((array) $party?->address)['city'] ?? null ?: 'Riyadh', 48, ''), 'state' => Str::limit($city, 48, ''), 'postcode' => '00000', 'ip' => $ip,
            ];
        }
        $order = $p->order;
        $parts = preg_split('/\s+/u', trim($order->customer_name)) ?: [];
        $given = $parts[0] ?? 'Customer';
        $city = $order->city ?: ($order->address_meta['city'] ?? null) ?: 'Riyadh';
        $email = $order->party?->email ?: 'customer+'.$order->public_token.'@'.(parse_url(config('app.url'), PHP_URL_HOST) ?: 'example.com');

        return [
            'email' => Str::limit($email, 120, ''), 'given' => Str::limit($given, 48, ''), 'surname' => Str::limit(count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : $given, 48, ''),
            'street' => Str::limit($order->address ?: $city, 95, ''), 'city' => Str::limit($city, 48, ''), 'state' => Str::limit($city, 48, ''),
            'postcode' => preg_match('/^\d{5}$/', (string) ($order->address_meta['postal_code'] ?? '')) ? $order->address_meta['postal_code'] : '00000', 'ip' => $ip,
        ];
    }

    /**
     * سبب رفض الدفعة للدافع: رمز HyperPay، أو رمز بوابة لفين، أو قرار التقسيط. null = لا سبب معروف.
     */
    public static function failure(OnlinePayment $p): ?string
    {
        if ($p->gateway === 'lfeen') {
            // result_code بطول 20 حرفًا، فيُقارن الرمز بعد القص (authentication_failed = 21 حرفًا)
            return match ((string) $p->result_code) {
                'card_declined', 'do_not_honor' => __('رفض البنك البطاقة. جرّب بطاقة أخرى أو تواصل مع بنكك.'),
                'insufficient_funds' => __('رصيد البطاقة لا يكفي. جرّب بطاقة أخرى.'),
                'expired_card' => __('انتهت صلاحية البطاقة.'),
                'authentication_failed', substr('authentication_failed', 0, 20) => __('لم يكتمل التحقق من البنك. حاول مرة أخرى.'),
                'bnpl_rejected' => __('لم تُعتمد عملية التقسيط. جرّب طريقة أخرى.'),
                'mismatch' => null,
                default => $p->result_message === 'cancelled' ? __('ألغيت عملية الدفع.') : ($p->status === 'expired' ? __('انتهت مهلة صفحة الدفع. ابدأ الدفع من جديد.') : null),
            };
        }
        if ($p->provider === 'hyperpay') {
            return HyperPay::message($p->result_code);
        }

        if ($p->provider === 'tabby') { // نصّا تابي المطلوبان في قائمة الفحص للإلغاء والرفض
            return $p->result_message === 'cancelled' ? __(Tabby::CANCELLED) : __(Tabby::REJECTIONS['not_available']);
        }

        return $p->result_message === 'cancelled' ? __('ألغيت عملية التقسيط.') : __('لم تُعتمد عملية التقسيط. جرّب طريقة أخرى.');
    }

    /** جوال الدافع لبوابة لفين (رابط نقطة البيع، أو العميل في طلب المتجر) */
    private function payerPhone(OnlinePayment $p): ?string
    {
        $phone = $p->forPos() ? (PosPayLinks::requestOf($p)?->phone ?: $p->invoice?->party?->phone) : $p->order?->customer_phone;

        return filled($phone) ? Str::limit((string) $phone, 20, '') : null;
    }

    /** عنوان العميل نصًا (العنوان في ملفه مصفوفة حقول) */
    private static function partyAddress(?Party $party): ?string
    {
        $parts = array_filter(array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : '', (array) $party?->address));

        return $parts ? implode('، ', $parts) : null;
    }

    /** رابط إشعارات تابي أو تمارا لحساب المتجر الخاص (TAS-3011): واحد لكل متجر ومزود، ويُتحقق من كل إشعار بسرّه */
    public static function webhookUrl(OnlineStore $store, string $provider): string
    {
        return route('payments.bnpl.store-notify', [$provider, $store]);
    }

    /** رابط الإشعارات كما يُسجَّل لدى المزود لحساب المتجر الخاص (NEO يحمل سرّ المتجر في الرابط) */
    public static function hookUrl(OnlineStore $store, string $provider): string
    {
        return Bnpl::PROVIDERS[$provider]::hookUrl(self::webhookUrl($store, $provider), self::setting($store, $provider)['webhook_secret'] ?? null);
    }

    private function notifyUrl(OnlinePayment $p): string
    {
        $store = $p->mode === 'own' ? self::storeOf($p) : null;

        return $store ? self::hookUrl($store, $p->provider) : route('payments.bnpl.notify', $p->provider);
    }

    /**
     * بيانات جلسة تابي وتمارا: البنود بسعرها قبل العرض وخصمه وإجماليها، والتوصيل شحنًا منفصلًا، وتاريخ العميل في المتجر
     * لتقييم المخاطر (risk_assessment في تمارا)، والجهاز (is_mobile) وطريقة الاستلام.
     */
    private function bnplOrder(OnlinePayment $p): array
    {
        $mobile = (bool) preg_match('/Mobi|Android|iPhone|iPad/i', (string) request()->userAgent());
        if ($p->forPos()) {
            $req = PosPayLinks::requestOf($p)->loadMissing('invoice.items.product:id,sku', 'invoice.party:id,name,phone,email,address,created_at', 'party:id,name,phone,email,address,created_at');
            $party = $req->invoice?->party ?? $req->party;
            $back = fn (string $outcome) => StoreDomain::route('store.lfeen.back', [$req->token, $p->public_id, $outcome]);
            $total = $req->invoice ? (float) $req->invoice->total : (float) $req->amount;
            $items = abs((float) $p->amount - $total) < 0.005
                ? array_map(fn ($l) => ['name' => Str::limit($l['name'], 100, ''), 'sku' => $l['sku'], 'quantity' => $l['quantity'], 'price' => $l['price'], 'total' => (float) ($l['line_total'] ?? $l['price'] * $l['quantity'])], $req->lines())
                : [['name' => 'المتبقي من الفاتورة '.$req->reference(), 'sku' => 'invoice', 'quantity' => 1.0, 'price' => (float) $p->amount]];
            $phone = $req->phone ?: $party?->phone;

            return [
                'name' => $party?->name, 'phone' => $phone, 'email' => $party?->email,
                'city' => ((array) $party?->address)['city'] ?? null, 'address' => self::partyAddress($party),
                'items' => $items, 'shipping' => 0.0, 'number' => $req->reference(), 'mobile' => $mobile, 'delivery_method' => 'In-store',
                'risk' => self::risk($p->establishment_id, (string) $phone, $party?->created_at),
                'success' => $back('success'), 'cancel' => $back('cancel'), 'failure' => $back('failure'),
                'notify' => $this->notifyUrl($p),
            ];
        }
        $order = $p->order;
        $order->loadMissing('items.product:id,sku,type', 'party:id,email,created_at', 'store:id,slug');
        $back = fn (string $outcome) => StoreDomain::route('store.pay.back', [$order->public_token, $p->public_id, $outcome]);
        $items = $order->items->map(fn ($i) => ['name' => Str::limit($i->name, 100, ''), 'sku' => (string) ($i->product?->sku ?: $i->product_id), 'quantity' => (float) $i->quantity,
            'price' => round((float) $i->line_total / max(0.001, (float) $i->quantity), 2), 'total' => (float) $i->line_total, 'discount' => (float) $i->discount,
            'promotion' => $i->promotion_name, 'digital' => (bool) $i->product?->isDigital()])->all();
        $shipping = (float) $order->delivery_fee > 0 ? round((float) $order->total - (float) $order->subtotal, 2) : 0.0;
        if ($order->pay_amount !== null) { // عربون الطلب المسبق (TAS-2878): سطر واحد بمبلغه
            [$items, $shipping] = [[['name' => ((float) $order->balance_used > 0 && ! $order->preorder ? 'باقي الطلب بعد الرصيد ' : 'عربون الطلب المسبق ').$order->number, 'sku' => 'deposit', 'quantity' => 1.0, 'price' => $order->payNow()]], 0.0];
        }

        return [
            'name' => $order->customer_name, 'phone' => $order->customer_phone, 'email' => $order->party?->email,
            'city' => $order->city ?: ($order->address_meta['city'] ?? null), 'address' => $order->address,
            'items' => $items, 'shipping' => $shipping, 'number' => $order->number, 'mobile' => $mobile, 'store_code' => $order->store?->slug,
            'delivery_method' => $order->fulfilment === 'delivery' ? 'Home Delivery' : 'Click and Collect',
            'risk' => self::risk($order->establishment_id, (string) $order->customer_phone, $order->party?->created_at, $order->id),
            'history' => self::history($order->establishment_id, (string) $order->customer_phone, $order->id),
            'success' => $back('success'), 'cancel' => $back('cancel'), 'failure' => $back('failure'),
            'notify' => $this->notifyUrl($p),
        ];
    }

    /** آخر 10 طلبات سابقة للجوال في المنشأة (order_history في تابي): التاريخ والمبلغ وطريقة الدفع والحالة */
    private static function history(int $establishmentId, string $phone, ?int $except = null): array
    {
        if ($phone === '') {
            return [];
        }

        return OnlineOrder::where('establishment_id', $establishmentId)->where('customer_phone', $phone)->when($except, fn ($q) => $q->whereKeyNot($except))
            ->whereNotIn('status', self::HISTORY_SKIP)->latest('id')->limit(10)->get(['id', 'created_at', 'total', 'status', 'paid_online'])
            ->each(fn (OnlineOrder $o) => $o->setAttribute('refunded', OnlinePayment::where('online_order_id', $o->id)->sum('refunded_amount')))
            ->map(fn (OnlineOrder $o) => ['at' => $o->created_at, 'amount' => (float) $o->total, 'method' => $o->paid_online ? 'card' : 'cod',
                'status' => match (true) {
                    $o->status === 'cancelled' => 'canceled',
                    (float) $o->getAttribute('refunded') > 0.004 => 'refunded',
                    $o->status === 'completed' => 'complete',
                    $o->status === 'new' => 'new',
                    default => 'processing',
                }])->all();
    }

    /** طلبات لا تدخل سجل المشتري: لم تكتمل أصلًا */
    private const HISTORY_SKIP = ['pending_payment', 'unpaid'];

    /** تاريخ العميل في المنشأة لتقييم المخاطر: أول ظهور، وعدد طلباته المدفوعة، وأول دفع وآخره، وطلبات آخر 24 ساعة */
    private static function risk(int $establishmentId, string $phone, mixed $since, ?int $except = null): array
    {
        $paid = OnlineOrder::where('establishment_id', $establishmentId)->where('paid_online', true)->when($except, fn ($q) => $q->whereKeyNot($except))
            ->when($phone !== '', fn ($q) => $q->where('customer_phone', $phone), fn ($q) => $q->whereRaw('1 = 0'));
        $first = (clone $paid)->min('created_at');

        return [
            'since' => collect([$since, $first])->filter()->map(fn ($d) => Carbon::parse($d))->min(), 'orders' => (clone $paid)->count(),
            'first_paid' => $first, 'last_paid' => (clone $paid)->max('created_at'), 'orders_24h' => (clone $paid)->where('created_at', '>=', now()->subDay())->count(),
        ];
    }
}
