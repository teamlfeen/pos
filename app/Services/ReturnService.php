<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\CustomerGoalReward;
use App\Models\FinancialAccount;
use App\Models\GiftCard;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\OnlinePayment;
use App\Models\Product;
use App\Models\SerialNumber;
use App\Models\TerminalTransaction;
use App\Models\User;
use App\Payments\Bnpl;
use App\Payments\Terminals\TerminalManager;
use App\Support\DocumentNumber;
use App\Support\SalesPolicy;
use App\Support\ZatcaQr;
use App\Zatca\Invoicer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * مرتجع مبيعات = إشعار دائن مرتبط بالفاتورة الأصلية.
 * items: [{invoice_item_id, quantity}] · refund: {method: cash|card|transfer|credit|gift_card|bnpl|online, payment_terminal_id?, financial_account_id?, reference?}
 * online = إلى البطاقة التي دُفعت بها الفاتورة عبر رابط الدفع (TAS-3358)
 */
class ReturnService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly SaleService $sales,
    ) {}

    public function create(Invoice $original, CashRegister $register, array $data, User $user): Invoice
    {
        // قفل الفاتورة الأصلية: مرتجعان متزامنان (نقرتان أو جهازان) لا يتجاوزان الكمية المتبقية
        return DB::transaction(fn () => $this->build(Invoice::lockForUpdate()->findOrFail($original->id), $register, $data, $user));
    }

    private function build(Invoice $original, CashRegister $register, array $data, User $user): Invoice
    {
        if ($original->kind !== 'sale' || $original->status !== 'issued') {
            throw ValidationException::withMessages(['invoice' => __('لا يمكن عمل مرتجع على هذا المستند.')]);
        }
        // فاتورة عليها حصة تأمين (TAS-2979): المرفوض يُعالج في المطالبة، والمرتجع النقدي يرد للمريض ما لم يدفعه
        if ($original->payments()->where('method', 'insurance')->exists()) {
            throw ValidationException::withMessages(['invoice' => __('الفاتورة عليها حصة شركة تأمين: عالج الفرق في المطالبة بدل المرتجع.')]);
        }
        $register->loadMissing('branch', 'openSession');
        if ($register->branch->establishment_id !== $original->establishment_id) {
            abort(404);
        }
        if (! $register->openSession && ! $register->is_channel) { // صندوق القناة (فرع بلا محل) بلا وردية كما في البيع (TAS-3929)
            throw ValidationException::withMessages(['cash_register_id' => __('افتح وردية على الصندوق أولًا.')]);
        }

        $original->load('items.product', 'party', 'establishment');
        $returned = InvoiceItem::whereIn('original_item_id', $original->items->pluck('id'))
            ->selectRaw('original_item_id, SUM(quantity) as qty, SUM(line_total) as line_total, SUM(vat) as vat, SUM(discount) as discount')
            ->groupBy('original_item_id')->get()->keyBy('original_item_id');

        $lines = [];
        foreach ($data['items'] ?? [] as $row) {
            $item = $original->items->firstWhere('id', (int) ($row['invoice_item_id'] ?? 0));
            $qty = (float) ($row['quantity'] ?? 0);
            if (! $item || $qty <= 0) {
                continue;
            }
            // مدة المرتجع والاستبدال من سياسة المنشأة (TAS-2769)، وقاعدة الصنف تسبقها (TAS-3606)
            // skip_policy: استرجاع رقمي وافق عليه المتجر أو إلغاؤه لطلبه (DigitalRefunds، TAS-3960)، فالقرار قرار المالك
            if (empty($data['skip_policy']) && ($reason = SalesPolicy::returnBlock($original, (bool) ($data['exchange'] ?? false), $user, $item->product))) {
                throw ValidationException::withMessages(['invoice' => $reason]);
            }
            $before = $returned[$item->id] ?? null;
            $available = (float) $item->quantity - (float) ($before->qty ?? 0);
            if ($qty - $available > 0.0001) {
                throw ValidationException::withMessages(['items' => __('المتاح للإرجاع من «:name» هو :available.', ['name' => $item->name, 'available' => rtrim(rtrim(number_format($available, 3, '.', ''), '0'), '.')])]);
            }
            // الحصة تراكمية: قيمة كل ما أُرجع من السطر حتى الآن ناقص ما رُدّ في المرتجعات السابقة،
            // فإرجاع السطر على دفعات يرد قيمته وضريبته كاملة بلا فرق تقريب (3 × 33.33 ≠ 100)
            $ratio = min(1, ((float) ($before->qty ?? 0) + $qty) / (float) $item->quantity);
            $share = fn (string $col) => round(round((float) $item->{$col} * $ratio, 2) - (float) ($before->{$col} ?? 0), 2);
            $lines[] = [
                'item' => $item,
                'quantity' => $qty,
                'discount' => $share('discount'),
                'vat' => $share('vat'),
                'line_total' => $share('line_total'),
                'serials' => SerialNumber::parse($row['serials'] ?? []),
            ];
        }
        if (! $lines) {
            throw ValidationException::withMessages(['items' => __('اختر الأصناف المرتجعة.')]);
        }

        $total = round(array_sum(array_column($lines, 'line_total')), 2);
        $vat = round(array_sum(array_column($lines, 'vat')), 2);
        $refund = ['method' => $data['refund']['method'] ?? 'cash', 'amount' => $total, ...($data['refund'] ?? [])];
        $refund['amount'] = $total;
        if ($refund['method'] === 'credit' && ! $original->party) {
            throw ValidationException::withMessages(['refund' => __('الإرجاع على الحساب يحتاج اختيار عميل.')]);
        }
        $bnpl = self::bnplPayments($original);
        if ($refund['method'] === 'bnpl' && ! $bnpl) {
            throw ValidationException::withMessages(['refund' => __('الفاتورة غير مدفوعة بتابي أو تمارا.')]);
        }
        $cards = self::cardPayments($original);
        if ($refund['method'] === 'online' && ! array_filter($cards, fn ($c) => $c['left'] > 0)) {
            throw ValidationException::withMessages(['refund' => $cards ? __('رُدّ كل ما دُفع بالبطاقة في مرتجعات سابقة.') : __('الفاتورة غير مدفوعة ببطاقة عبر رابط الدفع.')]);
        }

        return DB::transaction(function () use ($original, $register, $lines, $total, $vat, $refund, $data, $user, $bnpl, $cards) {
            $note = Invoice::create([
                'establishment_id' => $original->establishment_id,
                'branch_id' => $register->branch_id,
                'location_id' => $data['location_id'] ?? $original->location_id,
                'cash_register_id' => $register->id,
                'register_session_id' => $register->openSession?->id,
                'party_id' => $original->party_id,
                'buyer_name' => $original->buyer_name,
                'buyer_vat_number' => $original->buyer_vat_number,
                'number' => DocumentNumber::next($original->establishment_id, $register->branch_id, 'credit_note', $register->branch->code),
                'type' => $original->type,
                'kind' => 'credit_note',
                'original_invoice_id' => $original->id,
                'status' => 'issued',
                'subtotal' => round($total - $vat, 2),
                'discount' => round(array_sum(array_column($lines, 'discount')), 2),
                'vat' => $vat,
                'total' => $total,
                'notes' => $data['reason'] ?? null,
                'user_id' => $user->id,
                'issued_at' => now(),
            ]);

            foreach ($lines as $line) {
                $item = $line['item'];
                // سطر صُرف من مستودع أو فرع آخر يرجع لمكانه، إلا لو حُدد مكان الاستلام صراحة
                $back = empty($data['location_id']) && $item->location_id ? (int) $item->location_id : (int) $note->location_id;
                $noteItem = $note->items()->create([
                    'product_id' => $item->product_id,
                    'location_id' => $back !== (int) $note->location_id ? $back : null,
                    'original_item_id' => $item->id,
                    'name' => $item->name,
                    'modifiers' => $item->modifiers,
                    'quantity' => $line['quantity'],
                    'product_unit_id' => $item->product_unit_id,
                    'unit_name' => $item->unit_name,
                    'unit_factor' => $item->unit_factor,
                    'unit_price' => $item->unit_price,
                    'discount' => $line['discount'],
                    'vat_rate' => $item->vat_rate,
                    'tax_category' => $item->tax_category,
                    'tax_exemption_code' => $item->tax_exemption_code,
                    'tax_exemption_reason' => $item->tax_exemption_reason,
                    'vat' => $line['vat'],
                    'line_total' => $line['line_total'],
                    'unit_cost' => $item->unit_cost,
                ]);
                // مكونات الإضافات (جبن إضافي…) ترجع حسب نسخة السطر وقت البيع
                if ($parts = Modifiers::parts($item->modifiers)) {
                    foreach (Product::whereIn('id', array_keys($parts))->get() as $part) {
                        $this->stock->move($back, $part, $line['quantity'] * $parts[$part->id], 'sale_return', $note, $user, (float) $part->cost, batch: ['restore_from' => $original]);
                    }
                }
                if ($item->product?->isDigital()) {
                    // المنتج الرقمي: يُلغى التسليم، والرمز لا يعود إلى المخزون إلا بقرار (restock_codes)، والملف المحمَّل لا يُرتجع
                    app(DigitalGoods::class)->returnItem($item, $line['quantity'], (bool) ($data['restock_codes'] ?? false), $user, $note, (bool) ($data['digital_force'] ?? false));
                } elseif ($item->product?->type === 'service' && DiscountCards::planFor($item->product)) {
                    // بطاقة الخصم (TAS-2984): تُلغى بطاقات الكمية المرتجعة
                    app(DiscountCards::class)->returnItem($item, (float) $line['quantity'], $user);
                } elseif ($item->product?->type === 'service' && GymMemberships::planFor($item->product)) {
                    // باقة النادي (TAS-3615): تُلغى العضوية التي أنشأها السطر، أو يُطرح التمديد الذي أضافه
                    app(GymMemberships::class)->returnItem($item, (float) $line['quantity'], $user);
                } elseif ($item->components) {
                    // الطقم: ترجع مكوناته حسب نسختها وقت البيع
                    $factor = (float) $item->unit_factor ?: 1;
                    $parts = Product::whereIn('id', array_column($item->components, 'product_id'))->get()->keyBy('id');
                    foreach ($item->components as $c) {
                        if ($part = $parts[$c['product_id']] ?? null) {
                            $this->stock->move($back, $part, $line['quantity'] * $factor * (float) $c['quantity'], 'sale_return', $note, $user, (float) $part->cost, batch: ['restore_from' => $original]);
                        }
                    }
                    $noteItem->update(['components' => $item->components]);
                } elseif ($item->product) {
                    $factor = (float) $item->unit_factor ?: 1;
                    $movement = $this->stock->move($back, $item->product, $line['quantity'] * $factor, 'sale_return', $note, $user, max(0, (float) $item->unit_cost - Modifiers::cost($item->modifiers)) / $factor, batch: ['restore_from' => $original, 'serials' => $line['serials']]);
                    if ($item->product->track_serials && ($back = SerialService::forMovement($movement))) {
                        $noteItem->update(['serials' => $back, 'serial_number' => mb_substr(implode(', ', $back), 0, 100)]);
                    }
                }
            }

            // النقاط المستبدلة على الأصل ترجع نقاط بنسبتها، والباقي بطريقة الرد المختارة
            $loyalty = app(Loyalty::class);
            $pointsBack = $original->party ? $loyalty->pointsRefundShare($original, $total) : 0;
            // وكذلك الكاش باك المستعمل يرجع كاش باك بنسبته (TAS-3373)
            $cashback = app(Cashback::class);
            $cashBack = $original->party ? min($cashback->refundShare($original, $total), round($total - $pointsBack, 2)) : 0;
            // ونقاط لفين المستبدلة ترجع نقاط لفين بنسبتها (TAS-3375)
            $lfeen = app(\App\Services\LfeenPointsService::class);
            $lfeenBack = $original->party ? min($lfeen->refundShare($original, $total), round($total - $pointsBack - $cashBack, 2)) : 0;
            // المسدَّد ببطاقة هدية يرجع لنفس البطاقة بنسبته (أو رصيد استرجاع لو انتهت)
            $giftCard = app(GiftCardService::class)->paidWith($original);
            $giftBack = $giftCard ? $this->giftShare($original, $total, $total - $pointsBack - $cashBack - $lfeenBack) : 0;
            if ($refund['method'] === 'gift_card') {
                $refund['gift_card_id'] = $giftCard; // null = رصيد استرجاع جديد
            }
            // قسيمة هدف الشراء الصادرة مع الفاتورة: تُلغى بأول مرتجع، والمستخدم منها يُخصم من الرد
            $claw = min($this->voucherClawback($original, $user), max(0, round($total - $pointsBack - $cashBack - $lfeenBack - $giftBack, 2)));
            // مكافأة «صنف مجاني» استحقتها الفاتورة ولم تُستبدل: تُلغى مثل القسيمة (TAS-3407)
            CustomerGoalReward::where('invoice_id', $original->id)->where('reward_type', 'item')->whereNull('redeemed_invoice_id')->whereNull('cancelled_at')->update(['cancelled_at' => now()]);
            // المسدَّد بتابي أو تمارا يُرد عبر المزود حسب سياسة المنشأة (TAS-3200)
            $rest = round($total - $pointsBack - $cashBack - $lfeenBack - $giftBack - $claw, 2);
            $bnplRefunds = $bnpl ? $this->bnplRefunds($original, $bnpl, $total, $rest, $refund['method'], (bool) ($data['exchange'] ?? false)) : [];
            $rest = round($rest - array_sum(array_column($bnplRefunds, 'amount')), 2);
            // المدفوع ببطاقة عبر رابط الدفع يُرد إلى البطاقة نفسها عبر البوابة (TAS-3358)
            $cardRefunds = $refund['method'] === 'online' ? $this->cardRefunds($cards, $rest) : [];
            $rest = round($rest - array_sum(array_column($cardRefunds, 'amount')), 2);
            if (in_array($refund['method'], ['bnpl', 'online'], true)) {
                $refund = ['method' => 'cash'];
            }
            $refunds = [
                ['method' => 'points', 'amount' => $pointsBack],
                ['method' => 'cashback', 'amount' => $cashBack],
                ['method' => 'lfeen_points', 'amount' => $lfeenBack],
                ['method' => 'gift_card', 'amount' => $giftBack, 'gift_card_id' => $giftCard],
                ['method' => 'voucher_clawback', 'amount' => $claw],
                ...$bnplRefunds,
                ...$cardRefunds,
                ['amount' => $rest] + $refund,
            ];
            // نير باي (BUG-5211): الحركة سجّلتها عملية الاسترداد على البطاقة، فتُربط بالإشعار ولا تتكرر
            $charged = [];
            if ($refund['method'] === 'card' && ! empty($refund['terminal_transaction'])) {
                $tx = $this->tapRefund($original, $refund['terminal_transaction'], $rest, $user);
                $refunds[count($refunds) - 1] = ['method' => 'card', 'amount' => $rest, 'payment_terminal_id' => $tx->payment_terminal_id, 'reference' => $tx->rrn,
                    'meta' => array_filter(['card_scheme' => $tx->card_scheme, 'masked_pan' => $tx->masked_pan, 'auth_code' => $tx->auth_code,
                        'terminal_transaction' => $tx->uuid, 'refund_of' => $tx->raw['refund_of'] ?? null, 'provider' => $tx->terminal->driver])];
                $charged[count($refunds) - 1] = $tx;
            }
            $this->sales->applyPayments($note, $register, $refunds, $charged, $original->party, $user, 'out', 'sale_return');
            // الاسترداد الآلي من المزود آخر خطوة: إن رفضه المزود يُلغى المرتجع كله
            foreach ([...$bnplRefunds, ...$cardRefunds] as $r) {
                if ($online = OnlinePayment::find($r['meta']['online_payment_id'] ?? 0)) {
                    $why = 'مرتجع '.$note->number.' من الفاتورة '.$original->number;
                    $gateway = app(StorePayments::class);
                    if (! $gateway->refundReturn($online, (float) $r['amount'], $why)) {
                        $label = isset($r['meta']['card_of']) ? StorePayments::labelFor($r['meta']['provider'] ?? null, $r['meta']['brand'] ?? null) : __((string) $r['meta']['label']);
                        throw ValidationException::withMessages(['refund' => $gateway->refundError
                            ? __('رفضت بوابة الدفع الاسترداد إلى :provider: :message', ['provider' => $label, 'message' => $gateway->refundError])
                            : __('تعذّر الاسترداد عبر :provider الآن. حاول مرة أخرى، أو اختر الاستبدال.', ['provider' => $label])]);
                    }
                }
            }
            $loyalty->reverseEarned($note, $original, $user);
            $cashback->reverseEarned($note, $original, $user);
            $lfeen->reverseEarned($note, $original, $user);
            app(Referrals::class)->reverse($note, $original, $user); // مكافأة الإحالة من صاحب البطاقة نفسه (TAS-2974)
            $note->zatca_qr = ZatcaQr::forInvoice($note->setRelation('establishment', $original->establishment));
            app(Invoicer::class)->issue($note); // المرحلة الثانية لو الفرع مسجّل (يستبدل QR)
            $note->save();
            $note->load('items', 'payments');
            app(RecallService::class)->markReturned($note, $user);

            return $note;
        });
    }

    /**
     * دفعات تابي وتمارا على الفاتورة (TAS-3200): رابط دفع (يُسترد آليًا من المزود)، أو تحويل مسجَّل يدويًا إلى حساب
     * «اشترِ الآن وادفع لاحقًا» (يُسجَّل الرد على الحساب نفسه وينفّذه التاجر من بوابة المزود). left = الباقي للرد.
     *
     * @return list<array{id:int, name:string, provider:?string, account_id:int, amount:float, left:float, online_payment_id:?int, reference:?string}>
     */
    public static function bnplPayments(Invoice $original): array
    {
        $pays = $original->payments()->where('method', 'transfer')->get();
        $accounts = FinancialAccount::whereIn('id', $pays->pluck('financial_account_id')->filter())->get()->keyBy('id');
        $pays = $pays->filter(fn (InvoicePayment $p) => isset(Bnpl::PROVIDERS[$p->meta['provider'] ?? '']) || ($accounts[$p->financial_account_id] ?? null)?->type === 'bnpl');
        if ($pays->isEmpty()) {
            return [];
        }
        // ما رُدّ إلى كل دفعة في مرتجعات سابقة
        $notes = Invoice::where('original_invoice_id', $original->id)->where('status', 'issued')->pluck('id');
        $back = InvoicePayment::whereIn('invoice_id', $notes)->where('method', 'transfer')->get()
            ->groupBy(fn ($p) => (int) ($p->meta['bnpl_of'] ?? 0))->map(fn ($g) => (float) $g->sum('amount'));

        return $pays->map(function (InvoicePayment $p) use ($accounts, $back) {
            $online = ($id = $p->meta['online_payment_id'] ?? null) ? OnlinePayment::find($id) : null;
            // الحساب اليدوي المسمّى باسم المزود (تابي، تمارا) يُعرض باسمه المترجم
            $provider = $p->meta['provider'] ?? $online?->provider ?? array_search(trim((string) ($accounts[$p->financial_account_id] ?? null)?->name), Bnpl::NAMES, true) ?: null;
            $provider = isset(Bnpl::PROVIDERS[$provider ?? '']) ? $provider : null;
            $left = (float) $p->amount - ($back[$p->id] ?? 0);
            if ($online) { // ما استُرد من بوابة المزود مباشرة يُحسب أيضًا
                $left = $online->status === 'paid' ? min($left, (float) $online->amount - (float) $online->refunded_amount) : 0;
            }

            return [
                'id' => $p->id,
                'name' => $provider ? __(Bnpl::NAMES[$provider]) : (($accounts[$p->financial_account_id] ?? null)?->name ?? __('اشترِ الآن وادفع لاحقًا')),
                'provider' => $provider,
                'account_id' => (int) $p->financial_account_id,
                'amount' => (float) $p->amount,
                'left' => max(0, round($left, 2)),
                'online_payment_id' => $online?->id,
                'reference' => $p->meta['reference'] ?? $p->reference,
            ];
        })->values()->all();
    }

    /**
     * دفعات البطاقة (مدى، فيزا، Apple Pay…) عبر رابط الدفع على الفاتورة (TAS-3358). left = الباقي للاسترداد لدى البوابة
     * (المدفوع ناقص المسترد وناقص المعلّق لدى لفين)، فيشمل ما رُدّ في مرتجعات سابقة وما استُرد من لوحة المتجر مباشرة.
     *
     * @return list<array{online_payment_id:int, name:string, provider:string, brand:?string, last4:?string, account_id:int, amount:float, left:float, reference:?string}>
     */
    public static function cardPayments(Invoice $original): array
    {
        return OnlinePayment::where('invoice_id', $original->id)->where('status', 'paid')->whereNotIn('provider', array_keys(Bnpl::PROVIDERS))->orderBy('id')->get()
            ->map(fn (OnlinePayment $p) => [
                'online_payment_id' => $p->id,
                'name' => StorePayments::labelFor($p->provider, $p->brand).($p->last4 ? ' •••• '.$p->last4 : ''),
                'provider' => $p->provider,
                'brand' => $p->brand,
                'last4' => $p->last4,
                'account_id' => StorePayments::account($p)->id,
                'amount' => (float) $p->amount,
                'left' => max(0, StorePayments::refundable($p)),
                'reference' => $p->merchant_reference,
            ])->values()->all();
    }

    /**
     * دفعات «شبكة» بنير باي على الفاتورة (BUG-5211): تُرد إلى البطاقة نفسها بقراءتها على شاشة العميل، لا بجهاز يدوي.
     * left = المدفوع ناقص ما استُرد منه على البطاقة.
     *
     * @return list<array{tx: TerminalTransaction, amount: float, left: float, label: ?string, masked_pan: ?string}>
     */
    public static function tapPayments(Invoice $original): array
    {
        $uuids = $original->payments->where('method', 'card')->map(fn ($p) => $p->meta['terminal_transaction'] ?? null)->filter()->values();
        if ($uuids->isEmpty()) {
            return [];
        }
        $manager = app(TerminalManager::class);

        return TerminalTransaction::with('terminal')->whereIn('uuid', $uuids)->where('type', 'purchase')->where('status', 'approved')->orderBy('id')->get()
            ->filter(fn (TerminalTransaction $tx) => $tx->terminal && $manager->runsOnApp($tx->terminal))
            ->map(function (TerminalTransaction $tx) {
                $refunded = (float) TerminalTransaction::where('raw->refund_of', $tx->uuid)->where('status', 'approved')->sum('amount');

                return ['tx' => $tx, 'amount' => (float) $tx->amount, 'left' => max(0, round((float) $tx->amount - $refunded, 2)),
                    'label' => TerminalTransaction::schemeLabel($tx->card_scheme), 'masked_pan' => $tx->masked_pan];
            })->values()->all();
    }

    /** الرد بالشبكة بعملية استرداد قبلتها شاشة العميل لهذه الفاتورة بالمبلغ نفسه ولم تُربط بمرتجع آخر */
    private function tapRefund(Invoice $original, string $uuid, float $rest, User $user): TerminalTransaction
    {
        $tx = TerminalTransaction::with('terminal')->lockForUpdate()->where('uuid', $uuid)->first();
        if (! $tx || $tx->type !== 'refund' || $tx->status !== 'approved' || $tx->user_id !== $user->id
            || $tx->source_type !== $original->getMorphClass() || (int) $tx->source_id !== $original->id) {
            throw ValidationException::withMessages(['refund' => __('استرد المبلغ على بطاقة العميل من شاشة العميل أولًا.')]);
        }
        if (abs((float) $tx->amount - $rest) > 0.004) {
            throw ValidationException::withMessages(['refund' => __('المسترد على البطاقة (:x) لا يساوي مبلغ المرتجع (:y). أعد الكميات كما كانت عند الاسترداد.', ['x' => number_format((float) $tx->amount, 2), 'y' => number_format($rest, 2)])]);
        }

        return $tx;
    }

    /** أسطر الرد إلى البطاقة: الباقي كله، بحد ما بقي للاسترداد من دفعات البطاقة بالترتيب */
    private function cardRefunds(array $cards, float $rest): array
    {
        $left = round(array_sum(array_column($cards, 'left')), 2);
        if ($rest <= 0) {
            return [];
        }
        if ($rest - $left > 0.004) {
            throw ValidationException::withMessages(['refund' => __('الباقي للرد إلى البطاقة هو :left فقط. اختر طريقة أخرى للفرق.', ['left' => number_format($left, 2)])]);
        }
        $out = [];
        foreach ($cards as $c) {
            $take = round(min($rest, $c['left']), 2);
            if ($take <= 0) {
                continue;
            }
            $rest = round($rest - $take, 2);
            $label = StorePayments::label(OnlinePayment::findOrFail($c['online_payment_id'])); // بالعربية كما يُحفظ في المراجع
            $out[] = [
                'method' => 'transfer', 'amount' => $take, 'financial_account_id' => $c['account_id'],
                'reference' => mb_substr(trim($label.' '.($c['reference'] ?? '')), 0, 100),
                'meta' => array_filter(['card_of' => $c['online_payment_id'], 'online_payment_id' => $c['online_payment_id'], 'provider' => $c['provider'], 'brand' => $c['brand'],
                    'last4' => $c['last4'], 'label' => $label, 'refund' => 'auto']),
            ];
        }

        return $out;
    }

    /**
     * أسطر رد تابي وتمارا: «bnpl» = الباقي كله عبر المزود، وإلا فحصة المزود بنسبتها من الفاتورة إن فرضتها السياسة
     * (same، أو same_or_exchange ما لم يكن استبدالًا). وany تترك الاختيار للكاشير.
     */
    private function bnplRefunds(Invoice $original, array $bnpl, float $total, float $rest, string $method, bool $exchange): array
    {
        $mode = SalesPolicy::for($original->establishment)['returns']['bnpl_refund'];
        $left = round(array_sum(array_column($bnpl, 'left')), 2);
        $names = implode(__(' و'), array_unique(array_column($bnpl, 'name')));
        if ($rest <= 0) {
            return [];
        }
        if ($method === 'bnpl') {
            if ($rest - $left > 0.004) {
                throw ValidationException::withMessages(['refund' => __('الباقي للرد عبر :provider هو :left فقط. اختر طريقة أخرى للفرق.', ['provider' => $names, 'left' => number_format($left, 2)])]);
            }
            $amount = $rest;
        } elseif ($mode === 'any' || ($exchange && $mode === 'same_or_exchange')) {
            return [];
        } else {
            $paid = array_sum(array_column($bnpl, 'amount'));
            $amount = round(min($rest, $left, $total * $paid / max(0.01, (float) $original->total)), 2);
            if ($exchange && $amount >= $rest - 0.004) {
                throw ValidationException::withMessages(['refund' => __('سياسة المنشأة: ما دُفع بـ:provider يُرد عبره فقط.', ['provider' => $names])]);
            }
        }

        $out = [];
        foreach ($bnpl as $b) {
            $take = round(min($amount, $b['left']), 2);
            if ($take <= 0) {
                continue;
            }
            $amount = round($amount - $take, 2);
            $out[] = [
                'method' => 'transfer', 'amount' => $take, 'financial_account_id' => $b['account_id'],
                'reference' => mb_substr(trim($b['name'].' '.($b['reference'] ?? '')), 0, 100),
                'meta' => array_filter(['bnpl_of' => $b['id'], 'provider' => $b['provider'], 'label' => $b['name'], 'online_payment_id' => $b['online_payment_id'], 'refund' => $b['online_payment_id'] ? 'auto' : 'manual']),
            ];
        }

        return $out;
    }

    /**
     * قسائم هدف الشراء التي أصدرتها الفاتورة: يُلغى الباقي منها (يعكس مصروف القسائم)، ويُرجع المبلغ المستخدم منها
     * ليُخصم من الرد (ناقص ما خُصم في مرتجعات سابقة لنفس الفاتورة).
     */
    private function voucherClawback(Invoice $original, User $user): float
    {
        $ids = CustomerGoalReward::where('invoice_id', $original->id)->where('reward_type', 'voucher')->whereNotNull('gift_card_id')->pluck('gift_card_id');
        if ($ids->isEmpty()) {
            return 0.0;
        }
        $cards = GiftCard::whereIn('id', $ids)->lockForUpdate()->get();
        $used = 0.0;
        foreach ($cards as $card) {
            // المستخدم = الاستخدام في الفواتير ناقص ما رجع للبطاقة من مرتجعاتها
            $used += max(0, -(float) $card->transactions()->whereIn('type', ['redeem', 'refund'])->sum('amount'));
            if (in_array($card->status, ['active'], true)) {
                app(GiftCardService::class)->cancel($card, $user, 'أُلغيت لإرجاع الفاتورة '.$original->number);
            }
        }
        $taken = (float) InvoicePayment::where('method', 'voucher_clawback')
            ->whereIn('invoice_id', Invoice::where('original_invoice_id', $original->id)->where('status', 'issued')->select('id'))->sum('amount');

        return max(0, round($used - $taken, 2));
    }

    /** نصيب بطاقة الهدية من المرتجع = نسبة المرتجع من الفاتورة × المسدد بالبطاقة (ناقص اللي رجع لها في مرتجعات سابقة) */
    private function giftShare(Invoice $original, float $total, float $cap): float
    {
        $paid = (float) $original->payments()->where('method', 'gift_card')->sum('amount');
        $back = (float) InvoicePayment::where('method', 'gift_card')
            ->whereIn('invoice_id', Invoice::where('original_invoice_id', $original->id)->where('status', 'issued')->select('id'))->sum('amount');
        $share = (float) $original->total > 0 ? round($paid * $total / (float) $original->total, 2) : 0;

        return max(0, round(min($share, $paid - $back, $cap), 2));
    }
}
