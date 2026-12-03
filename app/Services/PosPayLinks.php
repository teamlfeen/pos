<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\PayRequest;
use App\Models\User;
use App\Payments\GatewayException;
use App\Support\Countries;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * رابط الدفع من نقطة البيع (TAS-3003): تُصدر الفاتورة على حساب العميل، ويُرسل له رابط LFEEN Pay بالطرق التي اختارها الكاشير
 * (مدى، فيزا وماستركارد، Apple Pay، تابي، تمارا، من المفعّل في المتجر). الدفع عبر بوابة المتجر الإلكتروني نفسها (StorePayments)،
 * وعند تأكيده يُسجَّل سند قبض على الفاتورة في حساب مدفوعات المتجر فتُقفل تلقائيًا.
 */
class PosPayLinks
{
    /** خيارات الكاشير: وسائل البطاقة البنكية، وتابي وتمارا */
    public const CARD_BRANDS = ['mada', 'card', 'applepay'];

    public function __construct(private readonly StorePayments $payments) {}

    /** المتجر الذي تمر عبره روابط الصندوق: متجر فرعه أولًا ثم المفعّل، بشرط طريقة دفع جاهزة فيه */
    public function store(CashRegister $register): ?OnlineStore
    {
        $register->loadMissing('branch');

        return OnlineStore::where('establishment_id', $register->branch->establishment_id)
            ->orderByRaw('CASE WHEN branch_id = ? THEN 0 ELSE 1 END', [$register->branch_id])->orderByDesc('is_active')->orderBy('id')->get()
            ->first(fn (OnlineStore $s) => $this->payments->methods($s) !== []);
    }

    /** الطرق المتاحة للرابط في المتجر بترتيب صفحة الدفع @return list<array{key:string, label:string}> */
    public function options(OnlineStore $store): array
    {
        $out = [];
        foreach ($this->payments->methodTree($store) as $group) {
            foreach ($group['children'] as $c) {
                $out[] = ['key' => $c['brand'] ?? $c['method'], 'label' => $c['label']];
            }
        }

        return $out;
    }

    /** إعداد نقطة البيع: الطرق، ومدة الصلاحية، أو null إن لم يكن في المنشأة دفع إلكتروني مفعّل */
    public function forPos(CashRegister $register): ?array
    {
        $store = $this->store($register);

        return $store ? ['methods' => $this->options($store), 'hours' => LfeenPay::settings($store)['hours'], 'hoursLabel' => LfeenPay::hoursLabel(LfeenPay::settings($store)['hours'])] : null;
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
    public function create(Invoice $invoice, CashRegister $register, User $user, array $methods, string $phone): PayRequest
    {
        $store = $this->store($register) ?? throw ValidationException::withMessages(['pay_link' => __('رابط الدفع غير متاح: فعّل الدفع الإلكتروني في متجرك أولًا.')]);
        $keys = array_column($this->options($store), 'key');
        $methods = array_values(array_intersect($keys, $methods));
        if (! $methods) {
            throw ValidationException::withMessages(['pay_link.methods' => __('اختر طريقة دفع واحدة على الأقل للرابط.')]);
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
            'expires_at' => now()->addHours(LfeenPay::settings($store)['hours']),
        ]);
    }

    /** شجرة طرق الدافع مقصورة على ما اختاره الكاشير ومتاح الآن في المتجر */
    public function tree(PayRequest $req): array
    {
        $allowed = (array) $req->methods;
        $tree = array_map(fn ($g) => ['children' => array_values(array_filter($g['children'], fn ($c) => in_array($c['brand'] ?? $c['method'], $allowed, true)))] + $g,
            $this->payments->methodTree($req->store));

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
        if (! in_array($key, (array) $req->methods, true) || ! in_array($key, array_column($this->options($req->store), 'key'), true)) {
            throw ValidationException::withMessages(['payment' => __('طريقة الدفع غير متاحة الآن.')]);
        }

        return $this->payments->startInvoice($req, $method, $method === 'card' ? $brand : null, $ip);
    }

    /** رسالة الرابط غير الصالح للعميل */
    public function closedMessage(PayRequest $req): string
    {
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
        $invoice = Invoice::with('party')->find($p->invoice_id);
        if (! $invoice || $invoice->status !== 'issued' || self::open($invoice) + 0.004 < (float) $p->amount) {
            return false;
        }
        // الدفعة بدأت من رابط صالح، فتُقبل ولو انتهت صلاحيته أو ألغاه الكاشير قبل تأكيدها
        $req = self::latest($invoice);
        $register = CashRegister::with('branch.establishment')->findOrFail($invoice->cash_register_id);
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

    public function cancel(PayRequest $req): void
    {
        if ($req->state() === 'open') {
            $req->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        }
    }

    /** نص رسالة الرابط للعميل (واتساب أو رسالة نصية) */
    public static function message(PayRequest $req, string $url): string
    {
        $invoice = $req->invoice;

        return implode("\n", array_filter([
            $invoice?->party && $invoice->party->name !== $invoice->party->phone ? __('مرحبًا :name،', ['name' => $invoice->party->name]) : null,
            __('رابط دفع فاتورتك رقم :number من :store بمبلغ :amount ر.س:', ['number' => $invoice?->number, 'store' => $req->sender_name, 'amount' => number_format((float) $req->amount, 2)]),
            $url,
        ]));
    }
}
