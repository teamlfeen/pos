<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\PayRequest;
use App\Models\User;
use App\Payments\GatewayException;
use App\Platform\PosControls;
use App\Support\Countries;
use App\Support\Sms;
use App\Wallet\Prepaid;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * رابط الدفع من نقطة البيع: يُرسل للعميل رابط LFEEN Pay بالطرق التي اختارها الكاشير (مدى، فيزا وماستركارد، Apple Pay، تابي، تمارا،
 * من المفعّل في المتجر)، والدفع عبر بوابة المتجر الإلكتروني نفسها (StorePayments).
 * من TAS-3017 لا تُصدر الفاتورة قبل نجاح الدفع: الطلب يُحفظ على الرابط (hold) ويُصدر عند تأكيد الدفعة (issue) بطريقة الدفع الفعلية وتفاصيلها.
 * الروابط القديمة على فاتورة صادرة (TAS-3003) تُسدد بسند قبض كما كانت.
 */
class PosPayLinks
{
    /** خيارات الكاشير: وسائل البطاقة البنكية، وتابي وتمارا */
    public const CARD_BRANDS = ['mada', 'card', 'applepay'];

    /** كل طرق الرابط بترتيبها */
    public const METHODS = [...self::CARD_BRANDS, 'tabby', 'tamara', 'mispay', 'neo'];

    /**
     * «اشترِ الآن وادفع لاحقًا» قسم مستقل عن رابط البطاقات (TAS-3180): يختار الكاشير مزودًا واحدًا، فيرسل المزود نفسه رسالة الدفع
     * إلى جوال العميل (تمارا: in-store-session، وتابي: send_hpp_link)، ولا يرسل المتجر رابطًا ولا يظهر المزود في صفحة رابط البطاقات
     */
    public const DIRECT = ['tabby', 'tamara'];

    /** مفتاح البطاقات مجمّعة: يُختار مرة ويتوسّع إلى أنواعها في الخادم (TAS-3098) */
    public const CARDS = 'cards';

    /** عرض البطاقات للتاجر والكاشير، تحدده المنصة فقط: إعداد عام (store_payments.card_mode) وضابط لكل منشأة (card_methods) */
    public const CARD_MODES = ['all' => 'البطاقات طريقة واحدة', 'each' => 'كل نوع بخيار مستقل'];

    public function __construct(private readonly StorePayments $payments) {}

    /**
     * إعداد رابط الدفع في نقطة البيع، مستقل عن إتمام طلب المتجر (TAS-3008): on (الرابط متاح للكاشير)، وmethods (الطرق المسموحة)،
     * وminutes (الصلاحية)، وsend (وسائل الإرسال)، وafter (ما بعد الدفع). المتجر بلا إعداد يأخذ ما كان في إعداد LFEEN Pay (TAS-3016).
     */
    public static function settings(OnlineStore $store): array
    {
        $lp = LfeenPay::settings($store);
        $raw = (array) (((array) ($store->payment_settings ?? []))['pos_link'] ?? []);
        $s = $raw + ['on' => true, 'methods' => self::METHODS, 'send' => $lp['send'], 'after' => $lp['pos_after']];

        return [
            // المنصة تسمح بالرابط أو تمنعه لكل المنشأة (TAS-3020)
            'on' => (bool) PosControls::value($store->establishment, 'pay_link', (bool) $s['on']),
            'methods' => array_values(array_intersect(self::METHODS, (array) $s['methods'])),
            'minutes' => LfeenPay::normalizeMinutes($raw, $lp['minutes']),
            'send' => array_values(array_intersect(LfeenPay::SENDS, (array) $s['send'])) ?: LfeenPay::SENDS,
            'after' => in_array($s['after'], LfeenPay::AFTER, true) ? $s['after'] : $lp['pos_after'],
        ];
    }

    /** البطاقات طريقة واحدة «البطاقات» (الأصل)، أو كل نوع بخيار، حسب المنصة */
    public static function cardsGrouped(?Establishment $est): bool
    {
        return PosControls::value($est, 'card_methods', StorePayments::platform()['card_mode'] ?? 'all') !== 'each';
    }

    /** يوسّع «البطاقات» إلى أنواعها @return list<string> */
    public static function expand(array $methods): array
    {
        return array_values(array_unique(array_merge(...array_map(fn ($m) => $m === self::CARDS ? self::CARD_BRANDS : [$m], array_values($methods)))));
    }

    /** يجمع أنواع البطاقات في خيار واحد بأيقوناتها حين تكون مجمّعة @param list<array{key:string,label:string}> $options */
    public static function group(array $options, ?Establishment $est): array
    {
        if (! self::cardsGrouped($est)) {
            return $options;
        }
        $out = [];
        $cards = array_values(array_filter($options, fn ($o) => in_array($o['key'], self::CARD_BRANDS, true)));
        foreach ($options as $o) {
            if (! in_array($o['key'], self::CARD_BRANDS, true)) {
                $out[] = $o;
            } elseif ($o === $cards[0]) {
                $out[] = ['key' => self::CARDS, 'label' => __('البطاقات'), 'brands' => array_column($cards, 'key')];
            }
        }

        return $out;
    }

    /** صلاحية الرابط بالدقائق: ما اختاره الكاشير من الخيارات المسموحة (TAS-3097)، وإلا إعداد المتجر */
    public static function minutes(OnlineStore $store, ?int $minutes): int
    {
        return in_array($minutes, LfeenPay::MINUTES, true) ? $minutes : self::settings($store)['minutes'];
    }

    /** طلب «اشترِ الآن وادفع لاحقًا»: مزود واحد يرسل رسالته إلى العميل، لا رابط من المتجر */
    public static function direct(PayRequest $req): bool
    {
        return self::isDirect((array) $req->methods);
    }

    /** @param list<string> $methods */
    public static function isDirect(array $methods): bool
    {
        return count($methods) === 1 && in_array(array_values($methods)[0], self::DIRECT, true);
    }

    /** يغيّر الكاشير صلاحية رابط مفتوح من نافذته (TAS-3097): تبدأ المدة الجديدة من الآن. لا يُغيَّر رابط دفع العميل به وينتظر التأكيد */
    public function setExpiry(PayRequest $req, int $minutes): bool
    {
        if ($req->state() !== 'open' || self::paying($req) || self::direct($req) || ! in_array($minutes, LfeenPay::MINUTES, true)) { // جلسة تمارا مدتها عندها
            return false;
        }
        $req->update(['expires_at' => now()->addMinutes($minutes)]);

        return true;
    }

    /** المتجر الذي تمر عبره روابط الصندوق: متجر فرعه أولًا ثم المفعّل، بشرط طريقة مسموحة وجاهزة فيه للرابط */
    public function store(CashRegister $register): ?OnlineStore
    {
        $register->loadMissing('branch');

        return OnlineStore::where('establishment_id', $register->branch->establishment_id)
            ->orderByRaw('CASE WHEN branch_id = ? THEN 0 ELSE 1 END', [$register->branch_id])->orderByDesc('is_active')->orderBy('id')->get()
            ->first(fn (OnlineStore $s) => $this->options($s) !== []);
    }

    /**
     * الطرق الجاهزة في حساب المتجر للرابط، ولو أخفاها التاجر من إتمام طلب المتجر، بترتيب صفحة الدفع
     *
     * @return list<array{key:string, label:string}>
     */
    public function available(OnlineStore $store): array
    {
        $out = [];
        foreach ($this->payments->methodTree($store, $this->payments->configured($store)) as $group) {
            foreach ($group['children'] as $c) {
                $out[] = ['key' => $c['brand'] ?? $c['method'], 'label' => $c['label']];
            }
        }

        return $out;
    }

    /** الطرق المتاحة للكاشير: الجاهزة مما سمح به التاجر لنقطة البيع، ولا شيء إن أوقف الرابط @return list<array{key:string, label:string}> */
    public function options(OnlineStore $store): array
    {
        $s = self::settings($store);

        return $s['on'] ? array_values(array_filter($this->available($store), fn ($o) => in_array($o['key'], $s['methods'], true))) : [];
    }

    /**
     * إعداد نقطة البيع: الطرق، ومدة الصلاحية، ووسائل الإرسال المسموحة (sms.auto = ترسلها المنصة)، وما بعد الدفع (TAS-3016)،
     * أو null إن لم يكن في المنشأة دفع إلكتروني مفعّل
     */
    public function forPos(CashRegister $register): ?array
    {
        $store = $this->store($register);
        if (! $store) {
            return null;
        }
        $s = self::settings($store);
        $labels = LfeenPay::sendLabels();

        $options = $this->options($store);
        $later = fn ($o) => in_array($o['key'], self::DIRECT, true);

        return ['methods' => self::group(array_values(array_filter($options, fn ($o) => ! $later($o))), $store->establishment),
            'later' => array_values(array_filter($options, $later)), 'minutes' => $s['minutes'], 'minutesLabel' => LfeenPay::minutesLabel($s['minutes']),
            'minutesOptions' => array_map(fn ($m) => ['m' => $m, 'label' => LfeenPay::minutesLabel($m)], LfeenPay::MINUTES), 'after' => $s['after'],
            'send' => array_map(fn ($v) => ['key' => $v, 'label' => $labels[$v], 'auto' => $v === 'sms' && self::smsAuto()], $s['send'])];
    }

    /** وسيلة الإرسال مسموحة في إعداد المتجر (تُفحص قبل حفظ الطلب على الرابط) */
    public static function checkVia(?OnlineStore $store, ?string $via): void
    {
        if ($via !== null && $store && ! in_array($via, self::settings($store)['send'], true)) { // بلا متجر يرفض hold الرابط برسالته
            throw ValidationException::withMessages(['pay_link.via' => __('وسيلة الإرسال غير متاحة في إعداد متجرك.')]);
        }
    }

    /** الرسالة النصية ترسلها المنصة (مزوّد مضبوط، أو بيئة تطوير تكتبها في السجل)، وإلا تُفتح في تطبيق الرسائل على الجهاز */
    public static function smsAuto(): bool
    {
        return Sms::available();
    }

    /**
     * يرسل الرابط بالوسيلة التي اختارها الكاشير ويسجلها: الرسالة النصية من المنصة، والباقي يتم على الجهاز
     * (واتساب يُفتح، ورمز QR يُعرض، والرابط يُنسخ). ok = false إذا فشل إرسال المنصة، فيعرض الكاشير الوسائل الأخرى.
     *
     * @return array{via: string, auto: bool, ok: bool}
     */
    public function deliver(PayRequest $req, string $via): array
    {
        self::checkVia($req->online_store_id ? OnlineStore::find($req->online_store_id) : null, $via);
        if ($req->state() !== 'open') {
            throw ValidationException::withMessages(['pay_link' => __('الرابط لم يعد بانتظار الدفع.')]);
        }
        if (self::direct($req)) {
            throw ValidationException::withMessages(['pay_link' => __('أرسل المزود رسالة الدفع إلى جوال العميل، ولا رابط من المتجر لهذا الطلب.')]);
        }
        if (in_array($via, ['sms', 'whatsapp'], true) && blank($req->phone)) {
            throw ValidationException::withMessages(['phone' => __('اكتب جوال العميل الذي يصله رابط الدفع.')]);
        }
        $auto = $via === 'sms' && self::smsAuto();
        $ok = true;
        if ($auto) {
            $url = $req->shareUrl();
            $ok = (bool) rescue(fn () => Outbox::send($req->establishment_id, (string) $req->phone, self::message($req, $url), 'pay_link'), false);
        }
        if ($ok) {
            $req->update(['sent_via' => $via, 'sent_at' => now()]);
        }

        return ['via' => $via, 'auto' => $auto, 'ok' => $ok];
    }

    /** المتبقي على الفاتورة كما في أعمار الديون (السندات غير المخصصة تُحسب على الأقدم) */
    public static function open(Invoice $invoice): float
    {
        if (! $invoice->party_id || $invoice->kind !== 'sale' || $invoice->status !== 'issued') {
            return 0.0;
        }
        $doc = collect(Aging::parties($invoice->establishment_id, 'customers', $invoice->party_id)->first()['docs'] ?? [])
            ->first(fn ($d) => $d['type'] === 'invoice' && (int) $d['id'] === (int) $invoice->id);

        return round((float) ($doc['open'] ?? 0), 2);
    }

    /** آخر رابط للفاتورة (مفتوحًا كان أو مغلقًا) */
    public static function latest(Invoice $invoice): ?PayRequest
    {
        return PayRequest::where('invoice_id', $invoice->id)->latest('id')->first();
    }

    /** العميل من الجوال إن لم يُختر عميل: الموجود بالرقم نفسه، وإلا عميل جديد باسم الرقم */
    public static function customer(int $estId, string $phone, ?string $name = null): Party
    {
        return Party::where('establishment_id', $estId)->where('is_customer', true)->where('phone', $phone)->orderBy('id')->first()
            ?? Party::create(['establishment_id' => $estId, 'kind' => 'individual', 'is_customer' => true, 'name' => filled($name) ? trim($name) : $phone, 'phone' => $phone, 'notes' => 'من رابط دفع نقطة البيع']);
    }

    /** يطبّع جوال العميل أو يرفضه */
    public static function phone(?string $raw): string
    {
        return Countries::normalize($raw) ?? throw ValidationException::withMessages(['pay_link.phone' => __('اكتب جوال العميل الذي يصله رابط الدفع.')]);
    }

    /**
     * ينشئ رابط الدفع للفاتورة بعد إصدارها (في معاملة البيع نفسها). الرابط السابق المفتوح يُلغى.
     *
     * @param  list<string>  $methods
     *
     * @throws ValidationException
     */
    public function create(Invoice $invoice, CashRegister $register, User $user, array $methods, string $phone, ?int $minutes = null): PayRequest
    {
        [$store, $methods] = $this->allowed($register, $methods);
        if (array_intersect($methods, self::DIRECT)) {
            throw ValidationException::withMessages(['pay_link.methods' => __('«اشترِ الآن وادفع لاحقًا» متاح عند البيع من نقطة البيع فقط.')]);
        }
        $amount = self::open($invoice);
        if ($amount <= 0.004) {
            throw ValidationException::withMessages(['pay_link' => __('لا مبلغ متبقيًا على هذه الفاتورة.')]);
        }
        PayRequest::where('invoice_id', $invoice->id)->where('status', 'open')->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        $est = $register->branch->establishment;

        return PayRequest::create([
            'establishment_id' => $invoice->establishment_id, 'online_store_id' => $store->id, 'invoice_id' => $invoice->id,
            'token' => rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='), 'source' => 'merchant', 'user_id' => $user->id,
            'sender_name' => Str::limit(trim(($est->brand_name ?: $est->name).($register->branch->name ? ' – '.$register->branch->name : '')), 120, ''),
            'methods' => $methods, 'phone' => $phone, 'amount' => $amount, 'status' => 'open',
            'expires_at' => now()->addMinutes(self::minutes($store, $minutes)),
        ]);
    }

    /**
     * طلب نقطة البيع على رابط دفع دون إصدار الفاتورة (TAS-3017): تُحسب الفاتورة كما ستصدر (بلا رقم ولا مخزون ولا قيد)،
     * ويُحفظ الطلب على الرابط ليُصدر عند نجاح الدفع.
     *
     * @param  list<string>  $methods
     *
     * @throws ValidationException
     */
    public function hold(CashRegister $register, array $data, User $user, array $extra, ?array $food, array $methods, ?string $phone, ?int $minutes = null, ?array $cart = null): PayRequest
    {
        [$store, $methods] = $this->allowed($register, $methods);
        $preview = app(SaleService::class)->create($register, $data, $user, $extra + ['preview' => true]);
        $amount = round((float) $preview->total, 2);
        if ($amount <= 0.004) {
            throw ValidationException::withMessages(['pay_link' => __('لا مبلغ للدفع بالرابط.')]);
        }
        $est = $register->branch->establishment;
        unset($data['payments'], $data['pay_link'], $data['approval_token'], $data['enforce_discount_limit']);
        $req = PayRequest::create([
            'establishment_id' => $est->id, 'online_store_id' => $store->id, 'cash_register_id' => $register->id, 'party_id' => $data['party_id'] ?? null,
            'token' => rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='), 'source' => 'merchant', 'user_id' => $user->id,
            'sender_name' => Str::limit(trim(($est->brand_name ?: $est->name).($register->branch->name ? ' – '.$register->branch->name : '')), 120, ''),
            'methods' => $methods, 'phone' => $phone, 'amount' => $amount, 'status' => 'open',
            'expires_at' => now()->addMinutes(self::minutes($store, $minutes)),
            'sale' => [
                'client_uuid' => $extra['client_uuid'] ?? null, 'data' => $data, 'extra' => array_diff_key($extra, ['client_uuid' => 1]), 'food' => $food,
                'cart' => $cart, // سلة نقطة البيع كما كانت، لتُستعاد إن لم يكتمل الدفع (TAS-3279)
                'session_id' => $register->openSession?->id, 'approved_by' => $preview->discount_approved_by,
                'subtotal' => (float) $preview->subtotal, 'discount' => (float) $preview->discount, 'vat' => (float) $preview->vat, 'total' => $amount,
                'lines' => $preview->items->map(fn ($i) => ['name' => $i->name, 'sku' => (string) $i->product_id, 'quantity' => (float) $i->quantity,
                    'price' => round((float) $i->line_total / max(0.001, (float) $i->quantity), 2), 'line_total' => (float) $i->line_total])->values()->all(),
            ],
        ]);
        $req->update(['sale' => ['reference' => 'PL-'.$register->branch->code.'-'.str_pad((string) $req->id, 6, '0', STR_PAD_LEFT)] + $req->sale]);
        if (self::direct($req)) {
            try {
                $this->payments->startInStore($req, self::minutes($store, $minutes));
            } catch (\Throwable $e) {
                $req->update(['status' => 'cancelled', 'cancelled_at' => now(), 'draft_closed_at' => now()]); // لم تصل العميلَ رسالة: لا طلب معلّق، والسلة ما زالت أمام الكاشير

                throw $e;
            }
            $req->update(['sent_via' => $req->methods[0], 'sent_at' => now()]);
        }

        return $req;
    }

    /** طلب سابق بالمعرّف نفسه من الجهاز (الرد ضاع أو مزامنة مكررة) */
    public static function byUuid(int $registerId, string $uuid): ?PayRequest
    {
        return $uuid === '' ? null : PayRequest::where('cash_register_id', $registerId)->where('sale->client_uuid', $uuid)->latest('id')->first();
    }

    /**
     * @param  list<string>  $methods
     * @return array{0: OnlineStore, 1: list<string>}
     */
    private function allowed(CashRegister $register, array $methods): array
    {
        $store = $this->store($register) ?? throw ValidationException::withMessages(['pay_link' => __('رابط الدفع غير متاح: فعّل الدفع الإلكتروني في متجرك أولًا.')]);
        $methods = array_values(array_intersect(array_column($this->options($store), 'key'), self::expand($methods)));
        if (! $methods) {
            throw ValidationException::withMessages(['pay_link.methods' => __('اختر طريقة دفع واحدة على الأقل للرابط.')]);
        }
        if (array_intersect($methods, self::DIRECT) && count($methods) > 1) {
            throw ValidationException::withMessages(['pay_link.methods' => __('«اشترِ الآن وادفع لاحقًا» مستقل عن رابط البطاقات: اختر مزودًا واحدًا فقط.')]);
        }

        return [$store, $methods];
    }

    /** رابط نقطة البيع الذي بدأت منه الدفعة */
    public static function requestOf(OnlinePayment $p): ?PayRequest
    {
        return $p->pay_request_id ? PayRequest::find($p->pay_request_id) : ($p->invoice_id ? PayRequest::where('invoice_id', $p->invoice_id)->latest('id')->first() : null);
    }

    /** تفاصيل الدفعة الإلكترونية على سطر دفع الفاتورة: الطريقة والوقت ورقم العملية والموافقة */
    public static function paymentMeta(OnlinePayment $p): array
    {
        return array_filter([
            'channel' => 'link', 'provider' => $p->provider, 'method' => $p->method, 'label' => StorePayments::label($p), 'brand' => $p->brand, 'network' => $p->card_network, 'last4' => $p->last4,
            'paid_at' => ($p->paid_at ?? now())->toIso8601String(), 'reference' => $p->merchant_reference, 'transaction' => $p->gateway_id,
            'approval' => $p->approval_code, 'online_payment_id' => $p->id,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * يصدر فاتورة الطلب المحفوظ على الرابط بعد نجاح الدفع (داخل معاملة StorePayments::apply).
     * false = لم يعد ممكنًا (أُلغي الرابط، أو تغيّر الإجمالي، أو نفد المخزون…) فتُسترد الدفعة.
     */
    private function issue(PayRequest $req, OnlinePayment $p): bool
    {
        $req = PayRequest::whereKey($req->id)->lockForUpdate()->first();
        // أُلغي الرابط قبل تأكيد الدفع (ربما دفع العميل بطريقة أخرى): لا فاتورة، والدفعة تُسترد. انتهاء الصلاحية وحده لا يمنع
        if (! $req->pendingSale() || in_array($req->status, ['paid', 'cancelled'], true)) {
            return false;
        }
        $sale = $req->sale;
        $register = CashRegister::withoutGlobalScope(CashRegister::CHANNEL)->with('branch.establishment', 'openSession')->find($req->cash_register_id);
        $user = User::find($req->user_id);
        if (! $register || ! $user || abs((float) $p->amount - (float) $req->amount) > 0.005) {
            return false;
        }
        $data = $sale['data'];
        $data['expected_total'] = (float) $req->amount;
        $data['payments'] = [[
            'method' => 'transfer', 'amount' => (float) $p->amount, 'financial_account_id' => StorePayments::account($p)->id,
            'reference' => Str::limit(StorePayments::label($p).' '.$p->merchant_reference, 100, ''), 'meta' => self::paymentMeta($p),
        ]];
        $extra = array_filter(($sale['extra'] ?? []) + ['client_uuid' => $sale['client_uuid'] ?? null, 'register_session_id' => $sale['session_id'] ?? null, 'discount_approved_by' => $sale['approved_by'] ?? null], fn ($v) => $v !== null);
        try {
            $invoice = DB::transaction(function () use ($register, $data, $user, $extra, $sale) {
                $invoice = app(SaleService::class)->create($register, $data, $user, $extra);
                Pharmacy::dispensed($invoice);
                if (! empty($sale['food']) && RestaurantOrders::on($register)) {
                    app(RestaurantOrders::class)->settle($invoice, $user, $register, $sale['food']);
                }

                return $invoice;
            });
        } catch (ValidationException $e) {
            Log::warning('POS pay link: sale could not be issued after payment', ['request' => $req->id, 'payment' => $p->id, 'errors' => $e->errors()]);
            $req->update(['status' => 'cancelled', 'cancelled_at' => now(), 'sale' => ['error' => collect($e->errors())->flatten()->first()] + $sale]);

            return false;
        }
        $req->update(['invoice_id' => $invoice->id, 'status' => 'paid', 'paid_at' => now()]);
        $p->update(['invoice_id' => $invoice->id]);

        return true;
    }

    /** شجرة طرق الدافع مقصورة على ما اختاره الكاشير ومتاح الآن في المتجر */
    public function tree(PayRequest $req): array
    {
        // صفحة الرابط للبطاقات فقط، وطلب المنيو يختار فيها تابي أو تمارا أيضًا (TAS-3389)
        $allowed = $req->table_request_id ? (array) $req->methods : array_diff((array) $req->methods, self::DIRECT);
        $tree = array_map(fn ($g) => ['children' => array_values(array_filter($g['children'], fn ($c) => in_array($c['brand'] ?? $c['method'], $allowed, true)))] + $g,
            $this->payments->methodTree($req->store, $this->payments->configured($req->store)));

        return array_values(array_filter($tree, fn ($g) => $g['children'] !== []));
    }

    /**
     * يبدأ دفع العميل بالطريقة التي اختارها من الرابط.
     *
     * @throws ValidationException|GatewayException
     */
    public function start(PayRequest $req, string $method, ?string $brand = null, ?string $ip = null): OnlinePayment
    {
        if ($req->state() !== 'open') {
            throw ValidationException::withMessages(['lfeen_pay' => $this->closedMessage($req)]);
        }
        $key = $method === 'card' ? (string) $brand : $method;
        if ((in_array($key, self::DIRECT, true) && ! $req->table_request_id) || ! in_array($key, (array) $req->methods, true) || ! in_array($key, array_column($this->available($req->store), 'key'), true)) { // الرابط المرسل يبقى بطرقه ولو غيّر التاجر الإعداد بعده
            throw ValidationException::withMessages(['payment' => __('طريقة الدفع غير متاحة الآن.')]);
        }

        return $this->payments->startInvoice($req, $method, $method === 'card' ? $brand : null, $ip);
    }

    /** رسالة الرابط غير الصالح للعميل */
    public function closedMessage(PayRequest $req): string
    {
        if ($req->appointment_id) {
            return match ($req->state()) {
                'paid' => __('دُفع العربون وحُجز موعدك، شكرًا لك.'),
                'expired' => __('انتهت مهلة الدفع. احجز الموعد من جديد.'),
                default => __('أُلغي رابط الدفع.'),
            };
        }
        if ($req->table_request_id) { // طلب المنيو (TAS-3389)
            return match ($req->state()) {
                'paid' => __('دُفع الطلب ووصل إلى المطعم، شكرًا لك.'),
                'expired' => __('انتهت مهلة الدفع. أرسل الطلب من المنيو من جديد.'),
                default => __('أُلغي رابط الدفع.'),
            };
        }
        if ($req->isTopup()) {
            return match ($req->state()) {
                'paid' => __('شُحن رصيدك، شكرًا لك.'),
                'expired' => __('انتهت مهلة الدفع. ابدأ الشحن من جديد.'),
                default => __('أُلغي رابط الدفع.'),
            };
        }

        return match ($req->state()) {
            'paid' => __('دُفعت هذه الفاتورة، شكرًا لك.'),
            'expired' => __('انتهت صلاحية رابط الدفع. اطلب من المتجر رابطًا جديدًا.'),
            default => __('أُلغي رابط الدفع.'),
        };
    }

    /**
     * دفعة مؤكدة (من StorePayments::apply داخل معاملته): سند قبض على الفاتورة في حساب مدفوعات المتجر، والرابط مدفوع.
     * false = الفاتورة لم تعد تنتظر هذا المبلغ (سُددت بطريقة أخرى أو أُلغيت)، فتُسترد الدفعة.
     */
    public function settle(OnlinePayment $p): bool
    {
        $req = self::requestOf($p);
        if ($req?->appointment_id) { // عربون موعد (TAS-2981)
            return app(Bookings::class)->paid($req, $p);
        }
        if ($req?->isTopup()) { // شحن الرصيد المدفوع مسبقًا (TAS-3372)
            return Prepaid::paid($req, $p);
        }
        if ($req?->purpose === 'menu_change') { // فرق تعديل طلب مجدول من المنيو (TAS-3403)
            return app(MenuOrderChanges::class)->paid($req, $p);
        }
        if ($req?->table_request_id) { // طلب المنيو الإلكتروني (TAS-3389)
            return app(MenuPayments::class)->paid($req, $p);
        }
        if ($req && $req->invoice_id === null) {
            return $req->pendingSale() ? $this->issue($req, $p) : false;
        }
        $invoice = Invoice::with('party')->find($p->invoice_id);
        if (! $invoice || $invoice->status !== 'issued' || self::open($invoice) + 0.004 < (float) $p->amount) {
            return false;
        }
        // الدفعة بدأت من رابط صالح، فتُقبل ولو انتهت صلاحيته أو ألغاه الكاشير قبل تأكيدها
        $req = $req ?? self::latest($invoice);
        $register = CashRegister::withoutGlobalScope(CashRegister::CHANNEL)->with('branch.establishment')->findOrFail($invoice->cash_register_id);
        $user = User::find($req?->user_id ?? $invoice->user_id) ?? throw new \RuntimeException('POS pay link without a user');
        app(PartyVoucherService::class)->create($invoice->party, $register, 'in', [
            'method' => 'transfer', 'amount' => (float) $p->amount, 'system' => true,
            'financial_account_id' => StorePayments::account($p)->id,
            'reference' => Str::limit(StorePayments::label($p).' '.$p->merchant_reference, 100, ''),
            'allocations' => [$invoice->id => (float) $p->amount],
        ], $user, 'رابط دفع — '.$invoice->number, 'link');
        $req?->update(['status' => 'paid', 'paid_at' => now()]);
        PayRequest::where('invoice_id', $invoice->id)->where('status', 'open')->update(['status' => 'cancelled', 'cancelled_at' => now()]);

        return true;
    }

    /**
     * يلغي رابطًا مفتوحًا. دفعة بدأها العميل عبر بوابة دفع لفين تُلغى لديها أولًا (TAS-2851)، فلا يدفع بعد الإلغاء.
     * false = دفع العميل أو دفعته قيد التأكيد، فيبقى الرابط حتى تُحسم.
     */
    public function cancel(PayRequest $req): bool
    {
        if ($req->status !== 'open') { // المنتهي يُلغى أيضًا: قد تبقى للعميل جلسة دفع مفتوحة عند البوابة أو المزود
            return true;
        }
        foreach ($this->attempts($req)->whereIn('status', ['initiated', 'pending'])->get() as $p) {
            $p = $this->payments->verify($p);
            if (in_array($p->status, ['pending', 'paid'], true)) {
                return false;
            }
            if ($p->status === 'initiated' && StorePayments::inStore($p)) {
                // تُلغى جلسة المزود أولًا فلا يدفع العميل من رسالته بعد الإلغاء
                if ($this->payments->bnpl($req->store, $p->provider)->void($p) !== 'voided') {
                    return false;
                }
                $p->update(['status' => 'failed', 'result_message' => 'cancelled']);
            }
            if ($p->status === 'initiated' && $p->gateway === 'lfeen' && $p->gateway_id) {
                if (! $this->payments->lfeen()->cancel($p)) {
                    $p = $this->payments->verify($p);
                    if ($p->status !== 'failed' && $p->status !== 'expired') {
                        return false;
                    }
                }
                $p->isFinal() || $p->update(['status' => 'failed', 'result_message' => 'cancelled']);
            }
        }
        // الاستعلام من البوابة يستغرق وقتًا قد يتأكد فيه الدفع وتصدر الفاتورة: لا يُكتب «ملغى» إلا على رابط ما زال مفتوحًا
        $cancelled = PayRequest::whereKey($req->id)->where('status', 'open')->update(['status' => 'cancelled', 'cancelled_at' => now()]);

        return $cancelled > 0 || $req->fresh()->status === 'cancelled';
    }

    /**
     * يجهّز مسودة «لم يتم الدفع» ليكمل الكاشير دفعها (TAS-3279): الرابط المفتوح يُلغى أولًا (ومعه جلسة المزود) فلا يدفع العميل بعدها.
     * false = دفع العميل أو دفعته قيد التأكيد، أو لم تعد مسودة (أُكملت أو حُذفت أو صدرت فاتورتها).
     */
    public function resume(PayRequest $req): bool
    {
        if (! $req->pendingSale() || $req->draft_closed_at !== null || $req->status === 'paid' || ! $this->cancel($req)) {
            return false;
        }

        return $req->fresh()->isUnpaidDraft();
    }

    /** يحذف المسودة بلا فاتورة ولا أثر (يُلغى رابطها المفتوح أولًا). false = دُفعت أو دفعتها قيد التأكيد */
    public function discard(PayRequest $req): bool
    {
        if (! $this->resume($req)) {
            return false;
        }
        $req->update(['draft_closed_at' => now()]);

        return true;
    }

    /**
     * تُغلق المسودة بفاتورتها بعد دفعها بطريقة أخرى (داخل معاملة البيع)، أو بلا فاتورة حين تُرسل برابط جديد.
     *
     * بيع بلا اتصال ($soft) دُفع فعلًا، فلا يُرفض إن أُغلقت المسودة من جهاز آخر في أثناء انقطاعه: يُسجَّل كما هو.
     *
     * @throws ValidationException أُكملت أو حُذفت من جهاز آخر
     */
    public static function closeDraft(int $id, ?Invoice $invoice, bool $soft = false): void
    {
        try {
            self::checkDraft($id, true)->update(['draft_closed_at' => now(), 'draft_invoice_id' => $invoice?->id]);
        } catch (ValidationException $e) {
            $soft || throw $e;
        }
    }

    /** @throws ValidationException لم تعد مسودة مفتوحة للإكمال */
    public static function checkDraft(int $id, bool $lock = false): PayRequest
    {
        $req = PayRequest::whereKey($id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if (! $req || ! $req->isUnpaidDraft() || $req->status !== 'cancelled') { // المسودة تُفتح أولًا (resume) فيُلغى رابطها
            throw ValidationException::withMessages(['draft_id' => __('أُكملت هذه المسودة أو حُذفت من جهاز آخر.')]);
        }

        return $req;
    }

    /** للعميل دفعة على الرابط وصلت البوابة وتنتظر التأكيد */
    public static function paying(PayRequest $req): bool
    {
        return OnlinePayment::where('status', 'pending')->where(fn ($q) => $q->where('pay_request_id', $req->id)->when($req->invoice_id, fn ($q) => $q->orWhere('invoice_id', $req->invoice_id)))->exists();
    }

    /**
     * آخر محاولة رفضها البنك أو البوابة على الرابط، ما لم تتبعها محاولة أحدث: {id, key, reason, at, ts, retrying, left}.
     * تنبّه الكاشير بأن العميل لم يستطع الدفع، وتعرض صفحة الرابط سببها بدل فتح صفحة لفين مباشرة (TAS-3361).
     * retrying = رفض لم يُنهِ دفعة لفين، والعميل يجرّب بطاقة أخرى في صفحتها نفسها (left محاولات باقية، TAS-3425).
     * key يتغير مع كل رفض، فيُنبَّه الكاشير مرة لكل رفض.
     */
    public static function lastFailure(PayRequest $req): ?array
    {
        $p = OnlinePayment::where(fn ($q) => $q->where('pay_request_id', $req->id)->when($req->invoice_id, fn ($q) => $q->orWhere('invoice_id', $req->invoice_id)))->latest('id')->first();
        // صفحة لفين لا تعيد العميل بعد الرفض، فتُسأل لفين عن المحاولة المفتوحة مرة كل 20 ثانية، احتياطًا مع الـ webhook
        if ($p && $p->gateway === 'lfeen' && $p->gateway_id && $p->status === 'initiated' && Cache::add('pl-verify:'.$p->id, 1, 20)) {
            $p = app(StorePayments::class)->verify($p);
        }
        $retrying = $p && $p->status === 'initiated' && $p->retries_left !== null;
        if (! $p || (! $retrying && $p->status !== 'failed') || $p->result_message === 'cancelled') {
            return null;
        }

        return ['id' => $p->id, 'key' => $p->id.($retrying ? '-'.$p->retries_left : ''), 'reason' => StorePayments::failure($p) ?? __('لم تكتمل عملية الدفع.'),
            'at' => $p->updated_at->timezone(config('app.display_timezone'))->format('H:i'), 'ts' => $p->updated_at->getTimestamp(),
            'retrying' => $retrying, 'left' => $retrying ? $p->retries_left : null];
    }

    /** محاولات الدفع على الرابط (على طلبه قبل الإصدار، أو على فاتورته) */
    private function attempts(PayRequest $req)
    {
        return OnlinePayment::where(fn ($q) => $q->where('pay_request_id', $req->id)->when($req->invoice_id, fn ($q) => $q->orWhere('invoice_id', $req->invoice_id)));
    }

    /** نص رسالة الرابط للعميل (واتساب أو رسالة نصية) */
    public static function message(PayRequest $req, string $url): string
    {
        $party = $req->invoice?->party ?? $req->party;
        $est = \App\Models\Establishment::find($req->establishment_id);
        $cur = \App\Support\Currency::text($est?->currency);
        $default = implode("\n", array_filter([
            $party && $party->name !== $party->phone ? __('مرحبًا :name،', ['name' => $party->name]) : null,
            $req->invoice
                ? __('رابط دفع فاتورتك رقم :number من :store بمبلغ :amount :cur:', ['cur' => $cur, 'number' => $req->invoice->number, 'store' => $req->sender_name, 'amount' => number_format((float) $req->amount, 2)])
                : __('رابط دفع طلبك رقم :number من :store بمبلغ :amount :cur، وتصلك الفاتورة بعد الدفع:', ['cur' => $cur, 'number' => $req->reference(), 'store' => $req->sender_name, 'amount' => number_format((float) $req->amount, 2)]),
            $url,
        ]));

        return \App\Support\MessageTexts::apply($est, 'pay_link', $default, [
            'name' => $party && $party->name !== $party->phone ? $party->name : __('عميلنا'), 'store' => $req->sender_name,
            'number' => $req->invoice ? $req->invoice->number : $req->reference(), 'amount' => number_format((float) $req->amount, 2).' '.$cur, 'url' => $url,
        ]);
    }
}
