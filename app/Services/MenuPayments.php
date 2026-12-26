<?php

namespace App\Services;

use App\Payments\Bnpl;
use App\Http\Controllers\LfeenPaymentController;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PayRequest;
use App\Models\RestaurantOrder;
use App\Models\TableRequest;
use App\Models\User;
use App\Payments\GatewayException;
use App\Payments\LfeenPayments\Payments as LfeenPayments;
use App\Support\BranchBrand;
use App\Support\MenuReceipt;
use App\Support\StoreDomain;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * الدفع الإلكتروني في المنيو (TAS-3389): البطاقات وApple Pay وتابي وتمارا من حساب الدفع للمنشأة (الإعدادات ← الدفع الإلكتروني)،
 * مع «الدفع في المطعم/عند الاستلام». الطرق المسموحة لكل طريقة طلب في menu_ordering[طريقة]['pay'].
 *
 * المسار: الطلب يُحفظ «unpaid» فلا يصل الكاشير، وله رابط دفع (PayRequest.table_request_id) على صفحة LFEEN Pay نفسها.
 * عند تأكيد الدفع (PosPayLinks::settle) يصير الطلب «pending» مدفوعًا ويُبلَّغ الكاشير، وعند قبوله تُصدر فاتورته تلقائيًا
 * بسطر الدفع الإلكتروني في حساب مدفوعات المتجر (فيرد المرتجع إلى الوسيلة نفسها)، ويُغلق طلب المطعم مدفوعًا بعد وصوله المطبخ.
 * الرفض يرد المبلغ إلى الوسيلة نفسها.
 */
class MenuPayments
{
    /** خيارات الدفع بترتيبها الافتراضي: البطاقات (مدى وفيزا وماستركارد وApple Pay)، ومزودو التقسيط (Bnpl)، ثم في المطعم/عند الاستلام آخرًا (TAS-3393) */
    public const KEYS = ['cards', 'tabby', 'tamara', 'mispay', 'neo', 'venue'];

    /** أعلى حد يقبله إعداد المبلغ لكل وسيلة */
    public const MAX_LIMIT = 100000;

    public const ONLINE = ['cards', 'tabby', 'tamara', 'mispay', 'neo'];

    /** حالة طلب المنيو قبل تأكيد الدفع */
    public const UNPAID = 'unpaid';

    /** مهلة الدفع بالدقائق */
    public const MINUTES = 30;

    public function __construct(private readonly PosPayLinks $links) {}

    /** عنوان «الدفع لاحقًا» حسب طريقة الطلب */
    public static function venueLabel(string $method): string
    {
        return match ($method) {
            'dine_in' => __('الدفع في المطعم'), 'delivery' => __('الدفع عند الاستلام'), default => __('الدفع عند استلام الطلب')
        };
    }

    /**
     * الافتراضي لطريقة طلب: كل الطرق الإلكترونية، و«الدفع في المطعم» إلا حين يشترط المطعم الدفع قبل التحضير لهذا النوع
     * (restaurant_pay = before)، فيُدفع إلكترونيًا مسبقًا. @return list<string>
     */
    public static function defaults(Branch $branch, string $method): array
    {
        $service = MenuOrdering::SERVICE[$method] ?? 'pickup';

        return RestaurantOrder::payFirst($branch->establishment, $service) ? self::ONLINE : self::KEYS;
    }

    /** المتجر الذي يمر عبره الدفع: حساب الدفع للمنشأة (متجر الفرع أولًا) بطريقة جاهزة */
    public function store(Branch $branch): ?OnlineStore
    {
        return app(Bookings::class)->payStore($branch->establishment, $branch->id);
    }

    /**
     * الطرق الإلكترونية الجاهزة في حساب الدفع: cards بأنواعها (mada، card، applepay)، وكل مزود تقسيط جاهز.
     *
     * @return array<string, list<string>>
     */
    public function ready(?OnlineStore $store): array
    {
        if (! $store) {
            return [];
        }
        $keys = array_column($this->links->available($store), 'key');
        $cards = array_values(array_intersect(PosPayLinks::CARD_BRANDS, $keys));

        return array_filter(['cards' => $cards] + self::bnplReady($keys));
    }

    /** مزودو التقسيط الجاهزون من قائمة الطرق: [المزود => [المزود]] @return array<string, list<string>> */
    private static function bnplReady(array $keys): array
    {
        return collect(Bnpl::keys())->mapWithKeys(fn ($k) => [$k => array_values(array_intersect([$k], $keys))])->all();
    }

    /**
     * ترتيب الطرق كما رتّبها التاجر، والدفع في المطعم/عند الاستلام آخرًا دائمًا (طلب حسن على TAS-3393) @return list<string>
     */
    public static function ordered(array $keys): array
    {
        $keys = array_values(array_unique(array_intersect(array_map('strval', $keys), self::KEYS)));

        return in_array('venue', $keys, true) ? [...array_values(array_diff($keys, ['venue'])), 'venue'] : $keys;
    }

    /**
     * حدود المبلغ لكل وسيلة (TAS-3393): مثل تابي من 200 فما فوق. القيم الفارغة أو الصفرية بلا حد، والأعلى لا يقل عن الأدنى.
     *
     * @return array<string, array{min: ?float, max: ?float}>
     */
    public static function cleanLimits(array $in, array $keys = self::KEYS): array
    {
        $out = [];
        foreach ($keys as $k) {
            $num = fn ($v) => is_numeric($v) && (float) $v > 0 ? round(min((float) $v, self::MAX_LIMIT), 2) : null;
            [$min, $max] = [$num($in[$k]['min'] ?? null), $num($in[$k]['max'] ?? null)];
            if ($min !== null && $max !== null && $max < $min) {
                $max = null;
            }
            if ($min !== null || $max !== null) {
                $out[$k] = ['min' => $min, 'max' => $max];
            }
        }

        return $out;
    }

    /** المبلغ داخل حدَّي الوسيلة */
    public static function fits(?array $limit, float $amount): bool
    {
        return ! $limit || (($limit['min'] === null || $amount + 0.005 >= $limit['min']) && ($limit['max'] === null || $amount - 0.005 <= $limit['max']));
    }

    /** نص الحد للزبون والتاجر: «من 200 ⃁» أو «حتى 5000 ⃁» أو «من 200 إلى 5000 ⃁» */
    public static function limitText(?array $limit): ?string
    {
        $f = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');

        // المبلغ ورمز العملة لا ينفصلان في آخر السطر
        return $limit ? str_replace(' ⃁', "\u{00A0}⃁", self::rawLimitText($limit, $f)) : null;
    }

    private static function rawLimitText(array $limit, \Closure $f): string
    {
        return match (true) {
            $limit['min'] !== null && $limit['max'] !== null => __('من :min إلى :max ⃁', ['min' => $f($limit['min']), 'max' => $f($limit['max'])]),
            $limit['min'] !== null => __('للطلبات من :min ⃁', ['min' => $f($limit['min'])]),
            default => __('للطلبات حتى :max ⃁', ['max' => $f($limit['max'])]),
        };
    }

    /**
     * خيارات الدفع للزبون في طريقة طلب: المسموح في الإعداد مما هو جاهز الآن، بترتيب التاجر، ولكل خيار حدّاه وشعاراته
     * والافتراضي. بلا طريقة إلكترونية جاهزة يبقى «الدفع في المطعم» ولو أوقفه التاجر، حتى لا يتعطل الطلب.
     * $amount (TAS-3393) يستبعد ما خارج حدوده، فقد تفرغ القائمة: لا طريقة لهذا المبلغ.
     *
     * @return list<array{key: string, label: string, hint: ?string, min: ?float, max: ?float, limit: ?string, default: bool, icons: string}>
     */
    public function options(Branch $branch, string $method, ?array $allowed = null, ?array $ready = null, ?float $amount = null): array
    {
        $s = MenuOrdering::settings($branch)[$method] ?? [];
        $allowed = self::ordered($allowed ?? $s['pay'] ?? self::KEYS);
        $ready ??= $this->ready($this->store($branch));
        $limits = (array) ($s['limits'] ?? []);
        $out = [];
        foreach ($allowed as $k) {
            if ($k !== 'venue' && empty($ready[$k])) {
                continue;
            }
            $out[] = $this->option($k, $method, $ready);
        }
        if (! $out) {
            $out[] = $this->option('venue', $method, $ready);
            $limits = [];
        }
        $default = in_array($s['pay_default'] ?? null, array_column($out, 'key'), true) ? $s['pay_default'] : null;
        foreach ($out as $i => $o) {
            $l = $limits[$o['key']] ?? null;
            $out[$i] += ['min' => $l['min'] ?? null, 'max' => $l['max'] ?? null, 'limit' => self::limitText($l), 'default' => $o['key'] === $default];
        }

        return $amount === null ? $out : array_values(array_filter($out, fn ($o) => self::fits($limits[$o['key']] ?? null, $amount)));
    }

    /** خيار واحد بعنوانه ووصفه وشعاراته */
    private function option(string $k, string $method, array $ready): array
    {
        $cards = $ready['cards'] ?? [];
        $logos = match ($k) {
            'cards' => collect($cards)->flatMap(fn ($b) => ['mada' => ['mada'], 'card' => ['visa', 'mastercard'], 'applepay' => ['applepay']][$b] ?? [])->all(),
            'venue' => [],
            default => Bnpl::is($k) ? [$k] : [],
        };

        return match ($k) {
            'venue' => ['key' => 'venue', 'label' => self::venueLabel($method), 'hint' => null],
            'cards' => ['key' => 'cards', 'label' => in_array('applepay', $cards, true) ? __('البطاقة أو Apple Pay') : __('البطاقة البنكية'),
                'hint' => implode(__('، '), array_map(fn ($b) => __(OnlinePayment::METHODS[$b]), $cards))],
            'tabby' => ['key' => 'tabby', 'label' => __('تابي'), 'hint' => __('قسّمها على 4 دفعات بلا فوائد')],
            default => ['key' => $k, 'label' => __(Bnpl::NAMES[$k] ?? $k), 'hint' => __('قسّمها على دفعات بلا فوائد')],
        } + ['icons' => $logos ? view('store.pay-icons', ['only' => $logos, 'wrap' => false])->render() : ''];
    }

    /**
     * منيو التجزئة (TAS-2970): الدفع عبر إتمام طلب متجر الفرع نفسه، بطرقه الظاهرة فيه (card وtabby وtamara) والدفع عند الاستلام إن أتاحه.
     *
     * @return list<array{key: string, label: string, hint: ?string}>
     */
    public function retailOptions(Branch $branch, string $method, OnlineStore $store, ?float $amount = null): array
    {
        $payments = app(StorePayments::class);
        $on = $payments->methods($store);
        $ready = array_filter(['cards' => in_array('card', $on, true) ? $payments->cardBrands($store) : []] + self::bnplReady($on));
        $allowed = MenuOrdering::settings($branch)[$method]['pay'] ?? self::KEYS;
        $allowed = $payments->cod($store) ? $allowed : array_values(array_diff($allowed, ['venue']));

        return $this->options($branch, $method, $ready ? $allowed : ['venue'], $ready, $amount);
    }

    /**
     * يتحقق من اختيار الزبون (null = الدفع في المطعم إن كان متاحًا) بمبلغ الطلب كاملًا ويعيد المفتاح.
     * الحدود تُفرض هنا في الخادم لا في الواجهة فقط (TAS-3393).
     */
    public function choose(Branch $branch, string $method, ?string $key, ?float $amount = null, ?array $options = null): string
    {
        $all = $options ?? $this->options($branch, $method);
        $fit = $amount === null ? $all : array_values(array_filter($all, fn ($o) => self::fits($o['min'] !== null || $o['max'] !== null ? ['min' => $o['min'], 'max' => $o['max']] : null, $amount)));
        if (! $fit) {
            throw ValidationException::withMessages(['pay' => __('لا توجد طريقة دفع متاحة لهذا المبلغ. عدّل الطلب أو تواصل مع المطعم.')]);
        }
        $keys = array_column($fit, 'key');
        $key ??= in_array('venue', $keys, true) ? 'venue' : null;
        if ($key === null || ! in_array($key, $keys, true)) {
            $o = collect($all)->firstWhere('key', $key);
            throw ValidationException::withMessages(['pay' => match (true) {
                $key === null => __('اختر طريقة الدفع.'),
                $o !== null && $o['limit'] !== null => $key === 'venue' ? __(':m متاح :limit. اختر طريقة أخرى.', ['m' => $o['label'], 'limit' => $o['limit']])
                    : __(':m متاحة :limit. اختر طريقة أخرى.', ['m' => $o['label'], 'limit' => $o['limit']]),
                default => __('طريقة الدفع غير متاحة الآن. اختر طريقة أخرى.'),
            }]);
        }

        return $key;
    }

    /**
     * رابط الدفع لطلب محفوظ «unpaid»: البطاقات إلى صفحة LFEEN Pay (تفتح بوابة الدفع مباشرة إن أمكن)، وتابي وتمارا إلى صفحة المزود.
     * تعذّر بدء تابي أو تمارا (رفض أو عطل) يُلغي الطلب فلا يبقى معلّقًا، والسبب للزبون.
     *
     * @throws ValidationException
     */
    public function start(TableRequest $req, string $key, ?string $ip = null): string
    {
        $branch = $req->branch;
        $store = $this->store($branch) ?? throw ValidationException::withMessages(['pay' => __('الدفع الإلكتروني غير متاح الآن.')]);
        $ready = $this->ready($store);
        $est = $branch->establishment;
        $c = (array) $req->contact;
        $lines = array_map(fn ($i) => ['name' => $i['name'], 'sku' => (string) $i['product_id'], 'quantity' => (float) $i['quantity'],
            'price' => round((float) $i['total'] / max(0.001, (float) $i['quantity']), 2), 'line_total' => (float) $i['total']], $req->items ?? []);
        if (($c['fee'] ?? 0) > 0) {
            $lines[] = ['name' => __('رسوم التوصيل'), 'sku' => 'delivery', 'quantity' => 1.0, 'price' => (float) $c['fee'], 'line_total' => (float) $c['fee']];
        }
        $pay = PayRequest::create([
            'establishment_id' => $est->id, 'online_store_id' => $store->id, 'table_request_id' => $req->id, 'party_id' => $req->party_id,
            'token' => rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='), 'source' => 'customer',
            'sender_name' => Str::limit(trim(BranchBrand::name($branch, $est).($branch->name ? ' – '.$branch->name : '')), 120, ''),
            'methods' => $ready[$key] ?? [], 'phone' => $c['phone'] ?? null, 'amount' => (float) $req->total, 'status' => 'open',
            'expires_at' => now()->addMinutes(self::MINUTES),
            'sale' => ['reference' => MenuReceipt::ref($req), 'vat' => round(array_sum(array_map(fn ($i) => (float) ($i['vat'] ?? 0), $req->items ?? [])), 2), 'lines' => $lines],
        ]);
        $req->update(['pay_request_id' => $pay->id]);
        if ($key === 'cards') {
            return StoreDomain::route('store.lfeen', $pay->token);
        }
        try {
            $p = $this->links->start($pay, $key, null, $ip);
        } catch (ValidationException|GatewayException $e) {
            $pay->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            $req->update(['status' => 'rejected', 'handled_at' => now()]);
            $msg = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : __('تعذّر بدء الدفع الآن. جرّب طريقة أخرى أو حاول بعد قليل.');

            throw ValidationException::withMessages(['pay' => $msg]);
        }

        return $p->redirect_url ? ($p->gateway === 'lfeen' ? LfeenPayments::checkoutUrl($p) : LfeenPaymentController::payUrl($p)) : StoreDomain::route('store.lfeen', $pay->token);
    }

    /**
     * دفعة مؤكدة على رابط طلب المنيو (من StorePayments::apply داخل معاملته): الطلب يصل الكاشير مدفوعًا.
     * false = لم يعد الطلب ينتظر الدفع (أُلغي، أو دُفع من قبل)، فتُسترد الدفعة.
     */
    public function paid(PayRequest $pay, OnlinePayment $p): bool
    {
        $req = TableRequest::with('branch')->whereKey($pay->table_request_id)->lockForUpdate()->first();
        if (! $req || $req->status !== self::UNPAID || $req->paid_at || $pay->status !== 'open' || abs((float) $p->amount - (float) $req->total) > 0.005) {
            return false;
        }
        $req->update(['status' => 'pending', 'paid_at' => now(), 'created_at' => now()]); // يظهر للكاشير من وقت الدفع
        $pay->update(['status' => 'paid', 'paid_at' => now()]);
        $c = (array) $req->contact;
        $title = __('طلب :m مدفوع من المنيو: :name', ['m' => MenuOrdering::requestLabel($req), 'name' => $c['name'] ?? '']);
        $what = implode(__('، '), array_map(fn ($i) => $i['quantity'].' × '.$i['name'], array_slice($req->items ?? [], 0, 4))).(count($req->items ?? []) > 4 ? '…' : '');
        DB::afterCommit(fn () => app(TableRequests::class)->arrive($req->fresh(), $title, $what));

        return true;
    }

    /** الدفعة المؤكدة على طلب المنيو، أو null */
    public static function payment(TableRequest $req): ?OnlinePayment
    {
        return $req->pay_request_id && $req->paid_at ? OnlinePayment::where(['pay_request_id' => $req->pay_request_id, 'status' => 'paid'])->latest('id')->first() : null;
    }

    /** وصف الدفع للكاشير والزبون: «مدفوع — مدى» */
    public static function paidLabel(TableRequest $req): ?string
    {
        if (! $p = self::payment($req)) {
            return null;
        }
        // اسم الوسيلة مترجمًا (StorePayments::label نص عربي مركّب للمراجع)
        $m = isset(StorePayments::BNPL_NAMES[$p->provider]) ? __(StorePayments::BNPL_NAMES[$p->provider])
            : __(OnlinePayment::METHODS[$p->method] ?? 'البطاقة البنكية').($p->brand && $p->method !== 'mada' && strcasecmp($p->brand, 'mada') ? ' ('.$p->brand.')' : '');

        return __('مدفوع إلكترونيًا — :m', ['m' => $m]);
    }

    /**
     * فاتورة الطلب المدفوع عند تسليمه (TAS-3398، داخل معاملة التسليم): أصنافه ورسوم التوصيل بسعر الطلب، وسطر الدفع الإلكتروني
     * في حساب مدفوعات المتجر بتفاصيله (فيرد المرتجع إلى الوسيلة نفسها)، ثم يُغلق طلب المطعم مدفوعًا.
     */
    public function invoice(TableRequest $req, RestaurantOrder $order, ?User $user, CashRegister $register): Invoice
    {
        self::payment($req) ?? throw ValidationException::withMessages(['request' => __('لم يُعثر على دفعة الطلب.')]);
        // الدفعة الأصلية ودفعات فرق التعديل (TAS-3403)، كل منها بصافيها بعد ما رُد منها
        $paid = OnlinePayment::whereIn('pay_request_id', PayRequest::where('table_request_id', $req->id)->select('id'))->where('status', 'paid')->orderBy('id')->get()
            ->map(fn (OnlinePayment $p) => [$p, StorePayments::refundable($p)])->filter(fn ($x) => $x[1] > 0.004)->values();
        $user ??= User::where('establishment_id', $req->establishment_id)->where('role', 'owner')->orderBy('id')->firstOrFail();
        $c = (array) $req->contact;
        $items = array_map(fn ($i) => array_filter(['product_id' => $i['product_id'], 'quantity' => $i['quantity'], 'modifiers' => $i['modifiers'] ?? null], fn ($v) => $v !== null), $req->items ?? []);
        if (($c['fee'] ?? 0) > 0) {
            $items[] = ['product_id' => OnlineOrderService::deliveryProduct($req->establishment_id)->id, 'quantity' => 1, 'price' => (float) $c['fee']];
        }
        $invoice = app(SaleService::class)->create($register, [
            'items' => $items, 'party_id' => $req->party_id, 'expected_total' => round($paid->sum(fn ($x) => $x[1]), 2),
            'notes' => mb_substr(__('طلب من المنيو (:m) :ref', ['m' => MenuOrdering::requestLabel($req), 'ref' => MenuReceipt::ref($req)]), 0, 250),
            'payments' => $paid->map(fn ($x) => [
                'method' => 'transfer', 'amount' => $x[1], 'financial_account_id' => StorePayments::account($x[0])->id,
                'reference' => Str::limit(StorePayments::label($x[0]).' '.$x[0]->merchant_reference, 100, ''), 'meta' => ['channel' => 'menu'] + PosPayLinks::paymentMeta($x[0]),
            ])->all(),
        ], $user);
        $paid->each(fn ($x) => $x[0]->update(['invoice_id' => $invoice->id]));
        $p = $paid->first()[0] ?? self::payment($req);
        PayRequest::whereKey($req->pay_request_id)->update(['invoice_id' => $invoice->id]);
        app(RestaurantOrders::class)->closePaid($order, $invoice);
        Log::info('Menu order invoiced from its online payment', ['request' => $req->id, 'invoice' => $invoice->id, 'payment' => $p->id]);

        return $invoice;
    }

    /**
     * دفع لم يكتمل (أُلغي أو رُفض) على طلب المنيو: يُلغى الطلب ورابطه فلا يبقى معلّقًا، ويعود الزبون إلى سلة المنيو
     * ليختار طريقة أخرى (طلب حسن على TAS-3389). يُرجع رابط المنيو، أو null إن لم يعد الطلب ينتظر الدفع.
     */
    public function abandon(PayRequest $pay, OnlinePayment $p): ?string
    {
        if ($pay->purpose === 'menu_change') { // فرق التعديل لم يُدفع (TAS-3403): يبقى الطلب الأصلي، والعودة إلى إيصاله
            return MenuOrderChanges::receiptUrl($pay);
        }
        $req = $pay->tableRequest;
        if (! $req || $req->status !== self::UNPAID || $req->paid_at) {
            return null;
        }
        DB::transaction(function () use ($pay, $req) {
            $pay->status === 'open' && $pay->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            $req->update(['status' => 'rejected', 'handled_at' => now()]);
        });

        // الإلغاء: «cancelled» من تابي وتمارا وبوابة لفين، و«Cancelled by user» من HyperPay
        return StoreDomain::route('branch.menu', [$req->branch->menuKey()]).'?'.http_build_query(['repay' => stripos((string) $p->result_message, 'cancel') !== false ? 'cancelled' : 'failed', 'r' => $req->public_id]);
    }

    /** رفض الطلب المدفوع: يُرد المبلغ إلى الوسيلة نفسها */
    public function refund(TableRequest $req, string $reason): void
    {
        if ($p = self::payment($req)) {
            DB::afterCommit(fn () => app(StorePayments::class)->refundReturn($p->fresh(), (float) $p->amount, $reason)
                || Log::warning('Menu order refund failed', ['request' => $req->id, 'payment' => $p->id]));
        }
    }
}
