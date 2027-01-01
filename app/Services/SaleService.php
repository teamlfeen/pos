<?php

namespace App\Services;

use App\Mailbox\MailService;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\GiftCard;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Location;
use App\Models\Party;
use App\Models\PaymentTerminal;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\SerialNumber;
use App\Models\TerminalTransaction;
use App\Models\User;
use App\Payments\Terminals\TerminalManager;
use App\Payments\Terminals\TerminalPaymentService;
use App\Support\DocumentNumber;
use App\Support\SalesPolicy;
use App\Support\ZatcaQr;
use App\Zatca\Invoicer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * إصدار فاتورة بيع من صندوق:
 * items:    [{product_id, unit_id?, quantity, price?, discount?}] — الكمية بوحدة البيع، والمخزون ينخصم بالوحدة الأساسية (الكمية × المعامل)
 * payments: [{method: cash|card|transfer|credit|deposit|points|cashback|gift_card, amount, payment_terminal_id?, financial_account_id?, reference?, gift_card?: رقم البطاقة, gift_card_pin?, meta?: تفاصيل الدفع الإلكتروني}]
 * extra:    preview = true يُرجع فاتورة غير محفوظة بأسطرها وإجمالياتها بلا أي أثر (رابط الدفع ينتظر الدفع قبل الإصدار، TAS-3017)،
 *           وregister_session_id لوردية الصندوق حين أُغلقت قبل تأكيد الدفع.
 */
class SaleService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly PaymentRecorder $payments,
        private readonly TerminalPaymentService $terminals,
    ) {}

    public function create(CashRegister $register, array $data, User $user, array $extra = []): Invoice
    {
        $register->loadMissing('branch.establishment', 'openSession');
        $est = $register->branch->establishment;

        if (! $register->is_active) {
            throw ValidationException::withMessages(['cash_register_id' => __('الصندوق موقوف.')]);
        }
        $sessionId = $register->openSession?->id ?? ($extra['register_session_id'] ?? null);
        unset($extra['register_session_id']);
        $preview = (bool) ($extra['preview'] ?? false);
        unset($extra['preview']);
        // صندوق القناة (TAS-3923) بلا وردية: فواتير طلبات المتجر والمنيو في فرع بلا محل
        if (! $sessionId && ! $register->is_channel) {
            throw ValidationException::withMessages(['cash_register_id' => __('افتح وردية على الصندوق أولًا.')]);
        }

        $party = isset($data['party_id']) ? Party::where('establishment_id', $est->id)->findOrFail($data['party_id']) : null;
        $type = Tax::invoiceType($est, $party, $data['type'] ?? null);
        if ($type === 'standard' && $party?->kind === 'company') {
            if ($gaps = Tax::buyerGaps($party)) {
                throw ValidationException::withMessages(['party_id' => __('فاتورة «:name» ضريبية (B2B) لأنه شركة، وينقص ملفه: :gaps.', ['name' => $party->name, 'gaps' => implode(__('، و'), $gaps)])]);
            }
        } elseif ($type === 'standard' && ! ($party?->vat_number || ! empty($data['buyer_vat_number']))) {
            throw ValidationException::withMessages(['party_id' => __('الفاتورة الضريبية تحتاج عميل له رقم ضريبي.')]);
        }

        // فاتورة السائح: مبسطة، وبلا ضريبة على السلع غير المستثناة (TouristSales)
        $tourist = TouristSales::buyer($est, $data['tourist'] ?? null);
        if ($tourist && $type === 'standard') {
            throw ValidationException::withMessages(['tourist' => __('فاتورة السائح مبسطة: لا تُصدر لعميل شركة أو بفاتورة ضريبية.')]);
        }

        $priceList = PriceLists::resolve($est->id, $party, (int) $register->branch_id, ! empty($data['price_list_id']) ? (int) $data['price_list_id'] : null);
        // فاتورة بدون اتصال: العروض تُحسب بوقت البيع على الجهاز، والإجمالي لازم يطابق اللي دفعه العميل
        // كود الخصم: يُرفض الكود الخطأ أو المنتهي بدل تجاهله (بيع بدون اتصال يُحسب بوقت البيع)
        $code = Promotions::normalize($data['promo_code'] ?? null);
        if ($code && ! empty($data['enforce_discount_limit']) && ! SalesPolicy::for($est)['discounts']['codes']) {
            throw ValidationException::withMessages(['promo_code' => __('كود الخصم غير متاح في نقطة البيع (سياسات البيع).')]);
        }
        if ($code && ($err = Promotions::byCode($est->id, (int) $register->branch_id, $code, $extra['offline_at'] ?? null)[1])) {
            throw ValidationException::withMessages(['promo_code' => $err]);
        }
        // استبدال مكافأة «صنف مجاني» (TAS-3407): السطر بسعر صفر، ولا تسري عليه فحوص الخصم والحد الأدنى والخسارة
        $data['items'] = array_values(CustomerGoals::claim($party, array_values($data['items'] ?? [])));
        $lines = $this->lines($est, $data['items'], (int) $register->branch_id, $priceList, $extra['offline_at'] ?? null, $code, Loyalty::tierPromotion($party, $est), (bool) $tourist);
        if ($code && ($oc = $this->orderCode) && ! in_array($oc['promotion']->id, array_column($lines, 'promotion_id'), true)) {
            $p = $oc['promotion'];
            throw ValidationException::withMessages(['promo_code' => $oc['base'] > 0 && $p->min_total
                ? __('كود الخصم «:code» لفاتورة من :min :cur، والمشمول في السلة :total :cur.', ['cur' => \App\Support\Currency::text($est->currency), 'code' => $p->code, 'min' => number_format($p->min_total, 2), 'total' => number_format($oc['base'], 2)])
                : __('كود الخصم «:code» لا يشمل أصناف السلة.', ['code' => $p->code])]);
        }
        if ($code && ($oc = $this->orderCode)) { // سطر الكود في الإيصال وA4 (TAS-3702)
            // بأساس سطر «الخصم» في الإجماليات (قبل الضريبة): السعر الشامل يُقسم على نسبة سطره
            $off = round(array_sum(array_map(fn ($l) => $l['promotion_id'] === $oc['promotion']->id
                ? $l['promotion_discount'] / ($est->prices_include_vat && ! $l['tourist_free'] ? 1 + (float) $l['vat_rate'] / 100 : 1) : 0, $lines)), 2);
            $extra['meta'] = array_merge($extra['meta'] ?? [], ['promo_code' => ['id' => $oc['promotion']->id, 'code' => $oc['promotion']->code, 'name' => $oc['promotion']->name, 'discount' => $off]]);
        }
        $free = array_filter(array_map(fn ($i) => $i['goal_reward_id'] ?? null, $data['items']));
        foreach ($free as $k => $id) {
            $lines[$k]['customer_goal_reward_id'] = (int) $id;
        }
        [$paidItems, $paidLines] = [array_values(array_diff_key($data['items'], $free)), array_values(array_diff_key($lines, $free))];
        if ($tourist) {
            TouristSales::assertMinimum($est, $lines);
            $extra['meta'] = array_merge($extra['meta'] ?? [], ['tourist' => $tourist]);
            $data['buyer_name'] ??= $tourist['name'];
        }
        $total = round(array_sum(array_column($lines, 'line_total')), 2);
        if (isset($data['expected_total']) && abs($total - (float) $data['expected_total']) > 0.009) {
            throw ValidationException::withMessages(['expected_total' => __('الإجمالي تغيّر عند المزامنة (:device على الجهاز، :now الآن).', ['device' => number_format((float) $data['expected_total'], 2), 'now' => number_format($total, 2)])]);
        }
        // نقطة البيع: خصم فوق حد الكاشير يحتاج موافقة مدير (قبل خصم الشبكة)
        $approval = ! empty($data['enforce_discount_limit'])
            ? app(PosApprovalService::class)->check($register, $user, $paidItems, $paidLines, $data['approval_token'] ?? null)
            : null;
        if (! empty($data['enforce_discount_limit']) && ! $approval) {
            self::assertMinPrices($paidItems, $paidLines);
        }
        if (! empty($data['enforce_discount_limit'])) {
            self::assertNoDiscount($paidItems, $paidLines);
            self::assertDiscountsShown($est, $paidItems);
        }
        // البيع بأقل من التكلفة حسب اختيار المالك (TAS-3045)
        $belowMode = BelowCost::mode($est);
        if ($belowMode !== 'allow' && ($below = BelowCost::lines($paidLines))) {
            // المنع: الكاشير بحد خصم لا يبيع بخسارة إلا بموافقة مدير، والمالك والمدير بلا حد يتجاوزانه
            if ($belowMode === 'block' && ! $approval && PosApprovalService::limit($user) !== null) {
                throw ValidationException::withMessages(['items' => BelowCost::message($below[0]).' '.($below[0]['discounted']
                    ? __('قلّل الخصم أو اطلب موافقة مدير.') : __('البيع بخسارة ممنوع في إعدادات المنشأة: اطلب من المدير تعديل السعر أو الموافقة.'))]);
            }
            // التنبيه: الواجهة ترسل below_cost_ok=false أولًا ثم true بعد تأكيد الكاشير (ولا يُفرض على من لا يرسله: المزامنة والقنوات الأخرى)
            if ($belowMode === 'warn' && empty($data['offline_at']) && array_key_exists('below_cost_ok', $data) && ! $data['below_cost_ok']) {
                throw ValidationException::withMessages(['below_cost' => BelowCost::messages($below)]);
            }
        }
        $payments = $this->normalizePayments($data['payments'] ?? [], $total, $party, $est->id);
        // الخصم من تأمين عقد الإيجار: من إرجاع العقد فقط وبحد رصيده (Rentals::return)
        $security = array_sum(array_map(fn ($p) => $p['method'] === 'rental_security' ? $p['amount'] : 0, $payments));
        if ($security > 0 && $security - (float) ($extra['rental_security'] ?? 0) > 0.004) {
            throw ValidationException::withMessages(['payments' => __('الخصم من التأمين من إرجاع عقد الإيجار فقط.')]);
        }
        unset($extra['rental_security']);
        // حصة شركة التأمين (TAS-2979): من فاتورة الزيارة أو الفحص فقط (Medical::invoice) وبالمبلغ المحسوب، ومعها حساب الشركة
        $insured = array_filter($payments, fn ($p) => $p['method'] === 'insurance');
        if ($insured && (count($insured) > 1 || abs(array_sum(array_column($insured, 'amount')) - (float) ($extra['insurance'] ?? -1)) > 0.004
            || empty(reset($insured)['meta']['payer_party_id']))) {
            throw ValidationException::withMessages(['payments' => __('حصة التأمين تُحسب من الزيارة أو طلب الفحص فقط.')]);
        }
        unset($extra['insurance']);
        if (! empty($extra['custody_account_id'])) {
            // نقد يحصّله المندوب: يدخل حساب عهدته بدل درج الصندوق
            $payments = array_map(fn ($p) => $p['method'] === 'cash' ? $p + ['custody_account_id' => (int) $extra['custody_account_id']] : $p, $payments);
        }
        $locationId = $data['location_id'] ?? $register->location_id;
        $lines = $this->releaseLocations($est->id, (int) $locationId, array_values($data['items']), $lines);
        $lines = $this->fulfilments(array_values($data['items']), $lines);
        if ($preview) {
            return $this->previewInvoice($est, $register, $party, $type, $lines, $total, $approval, $data);
        }
        if (in_array('delivery', array_column($lines, 'fulfilment'), true)) {
            // التوصيل لعنوان العميل: يُحفظ في الفاتورة ليظهر في ورقة الفسح
            if (! $party) {
                throw ValidationException::withMessages(['party_id' => __('التوصيل يحتاج إلى عميل: اختر العميل أولًا.')]);
            }
            // العنوان المختار والمنفذ من نافذة الدفع (TAS-2911)، وبلا اختيار العنوان الافتراضي
            $extra['meta'] = ($extra['meta'] ?? []) + ['delivery' => PosDelivery::resolve($party, $est->id, (int) $register->branch_id, $data['delivery'] ?? [])];
        }
        $allowNegative = (bool) ($est->settings['allow_negative_stock'] ?? false);
        $free = app(FreeItems::class)->resolve($est->id, $data['free'] ?? []); // الإضافات المجانية من الخامات (TAS-3965)
        if (! $allowNegative) {
            // الكمية المحجوزة لأوامر بيع أخرى ما تنباع من الرف (لكل مكان صرف على حدة)
            foreach (collect($lines)->groupBy(fn ($l) => $l['location_id'] ?? (int) $locationId) as $from => $group) {
                Reservations::assertAvailable((int) $from, $group->all(), $extra['quotation_id'] ?? null, $extra['online_order_id'] ?? null);
            }
        }

        // الشبكة المربوطة: نخصم من الجهاز قبل إصدار الفاتورة، ولو رُفضت ما تنصدر
        $charged = [];
        foreach ($payments as $i => $p) {
            if ($p['method'] !== 'card') {
                continue;
            }
            $terminal = $this->payments->terminal($register, $p['payment_terminal_id'] ?? null);
            if ($terminal->isIntegrated()) {
                if (! empty($extra['offline_at'])) {
                    // ما نخصم من بطاقة العميل بعد ما راح — بيع بدون اتصال على جهاز مربوط يُسجَّل يدويًا
                    throw ValidationException::withMessages(['payments' => __('لا يُستخدم جهاز الشبكة المربوط في البيع دون اتصال.')]);
                }
                $tx = app(TerminalManager::class)->bridged($terminal)
                    ? $this->bridged($terminal, $register, $p, $user, $charged)
                    : $this->terminals->charge($terminal, $register, $p['amount'], $user);
                if ($tx->status !== 'approved') {
                    $this->voidCharged($charged);
                    throw ValidationException::withMessages(['payments' => __('عملية الشبكة لم تكتمل: :message', ['message' => $tx->message ?: $tx->status])]);
                }
                $payments[$i]['reference'] = $tx->rrn;
                // نوع البطاقة ورقمها المقنّع ورمز الموافقة في الدفعة نفسها (TAS-4030)، فتظهر في الفاتورة وطباعتها
                $payments[$i]['meta'] = array_filter(['card_scheme' => $tx->card_scheme, 'masked_pan' => $tx->masked_pan, 'auth_code' => $tx->auth_code,
                    'terminal_transaction' => $tx->uuid, 'provider' => $terminal->driver]) + ($p['meta'] ?? []);
                $charged[$i] = $tx;
            }
        }

        return DB::transaction(function () use ($register, $est, $party, $type, $lines, $total, $payments, $charged, $locationId, $allowNegative, $data, $user, $extra, $approval, $code, $sessionId, $free) {
            // حد استخدام العروض: يُحجز داخل المعاملة نفسها فلا يتجاوزه بيعان متزامنان
            Promotions::consume(array_column($lines, 'promotion_id'), array_column(array_filter($lines, fn ($l) => $l['promotion_locked']), 'promotion_id'));
            $invoice = Invoice::create([
                'establishment_id' => $est->id,
                'branch_id' => $register->branch_id,
                'location_id' => $locationId,
                'cash_register_id' => $register->id,
                'register_session_id' => $sessionId,
                'party_id' => $party?->id,
                'price_list_id' => collect($lines)->pluck('price_list_id')->filter()->first(),
                'buyer_name' => $data['buyer_name'] ?? $party?->name,
                'buyer_vat_number' => $data['buyer_vat_number'] ?? $party?->vat_number,
                // الرقم المطبوع على فاتورة بيعت دون اتصال (BUG-5335)، وإلا التالي في سلسلة الفرع
                'number' => $extra['number'] ?? DocumentNumber::next($est->id, $register->branch_id, 'invoice', $register->branch->code),
                'type' => $type,
                'kind' => 'sale',
                'status' => 'issued',
                'subtotal' => round(array_sum(array_column($lines, 'net')), 2),
                'discount' => round(array_sum(array_column($lines, 'discount')), 2),
                'vat' => round(array_sum(array_column($lines, 'vat')), 2),
                'total' => $total,
                'notes' => $data['notes'] ?? null,
                'user_id' => $user->id,
                'discount_approved_by' => $approval?->approver_id,
                'issued_at' => now(),
                // المؤثر (TAS-2848): من طلب المتجر، أو من كوده في نقطة البيع
                'influencer_id' => Influencers::attribute($est, $code),
                ...array_diff_key($extra, ['custody_account_id' => 1]),
            ]);
            if ($approval) {
                app(PosApprovalService::class)->consume($approval, $invoice->id);
            }

            $made = []; // رقم السطر في الطلب => سطر الفاتورة، للإضافات المجانية
            foreach ($lines as $li => $line) {
                $product = $line['product'];
                unset($line['product'], $line['net'], $line['list_price'], $line['price_locked'], $line['promotion_locked'], $line['tourist_free'], $line['form']);
                if ($line['warranty_months']) {
                    $line['warranty_ends_on'] = ($invoice->issued_at ?? now())->timezone(config('app.display_timezone'))->addMonthsNoOverflow($line['warranty_months'])->toDateString();
                }
                $item = $invoice->items()->create($line);
                $made[$li] = $item->id;
                $from = $line['location_id'] ?? $locationId; // سطر يُصرف من مستودع أو فرع آخر (ورقة فسح)
                $this->deductModifierParts($from, $line['modifiers'] ?? null, (float) $line['quantity'], $invoice, $user, $allowNegative);
                if ($product->isDigital()) {
                    // المنتج الرقمي: رمز من مخزون الرموز أو ترخيص أو رابط تحميل، داخل معاملة الفاتورة (TAS-2775)
                    app(DigitalGoods::class)->deliverItem($invoice, $item, $product, $user);

                    continue;
                }
                // خطة بطاقة الخصم (TAS-2984): تصدر بطاقات العضوية باسم عميل الفاتورة
                if ($product->type === 'service' && DiscountCards::planFor($product)) {
                    app(DiscountCards::class)->fromSale($invoice, $item, $product, $user);

                    continue;
                }
                // باقة النادي الرياضي (TAS-3615): اشتراك جديد للمشترك أو تمديد عضويته القائمة في الفئة نفسها
                if ($product->type === 'service' && GymMemberships::planFor($product)) {
                    app(GymMemberships::class)->fromSale($invoice, $item, $product, $user);

                    continue;
                }
                if ($product->isBundle() || $product->isMade()) {
                    // الطقم والمحضَّر عند البيع يخصمان مكوناتهما (والتكلفة تدخل القيد من حركاتها)، والمحضَّر بلا وصفة لا حركة له
                    $swapped = Modifiers::replaced($line['modifiers'] ?? null); // خامة حل محلها خيار (حليب الشوفان بدل الطازج) لا تُخصم
                    foreach ($product->components as $c) {
                        if (in_array($c->id, $swapped, true)) {
                            continue;
                        }
                        $this->stock->move($from, $c, -$line['quantity'] * (float) $line['unit_factor'] * $product->perUnit($c), 'sale', $invoice, $user, (float) $c->cost, $allowNegative);
                    }

                    continue;
                }
                $movement = $this->stock->move($from, $product, -$line['quantity'] * (float) $line['unit_factor'], 'sale', $invoice, $user, (float) $product->cost, $allowNegative,
                    $product->track_serials ? ['serials' => $line['serials'] ?? []] : null);
                // القطع اللي انباعت فعلًا (المختارة أو الأقدم) تنحفظ على السطر للفاتورة والضمان
                if ($product->track_serials && ($sold = SerialService::forMovement($movement))) {
                    $item->update(['serials' => $sold, 'serial_number' => mb_substr(implode(', ', $sold), 0, 100)]);
                }
            }

            if ($free) {
                app(FreeItems::class)->issue($invoice, array_map(fn ($f) => ['invoice_item_id' => $made[$f['line']] ?? null] + $f, $free), $user);
            }
            // استلام الطلب المسبق (TAS-3661) قبل الدفعات، فيُخصم عربونه هو أولًا
            app(PurchaseRequestService::class)->collect($invoice, isset($data['preorder_id']) ? (int) $data['preorder_id'] : null, $invoice->items()->pluck('product_id')->all());
            $this->applyPayments($invoice, $register, $payments, $charged, $party, $user, 'in', 'sale');
            app(Loyalty::class)->earn($invoice, $user);
            app(Cashback::class)->earn($invoice, $user);
            app(LfeenPointsService::class)->earn($invoice, $user);
            CustomerGoals::redeem($invoice);
            app(CustomerGoals::class)->check($invoice, $user);

            $invoice->zatca_qr = ZatcaQr::forInvoice($invoice->setRelation('establishment', $est));
            app(Invoicer::class)->issue($invoice); // المرحلة الثانية لو الفرع مسجّل (يستبدل QR)
            $invoice->save();
            DeliveryReceipts::auto($invoice); // سند استلام العميل حين يتطلبه إعداد المنشأة (TAS-2757)
            // إرسال الفاتورة بالبريد للعميل إن فُعّل في إعدادات البريد وله بريد (بعد اكتمال الحفظ)
            DB::afterCommit(fn () => $invoice->party_id && app(MailService::class)->auto('invoice', $invoice));

            return $invoice->load('items', 'payments');
        });
    }

    /** فاتورة غير محفوظة بأسطرها وإجمالياتها كما ستصدر (لا رقم ولا مخزون ولا قيد) */
    private function previewInvoice($est, CashRegister $register, ?Party $party, string $type, array $lines, float $total, $approval, array $data): Invoice
    {
        $invoice = new Invoice([
            'establishment_id' => $est->id, 'branch_id' => $register->branch_id, 'cash_register_id' => $register->id, 'party_id' => $party?->id,
            'type' => $type, 'kind' => 'sale', 'notes' => $data['notes'] ?? null, 'discount_approved_by' => $approval?->approver_id,
            'subtotal' => round(array_sum(array_column($lines, 'net')), 2), 'discount' => round(array_sum(array_column($lines, 'discount')), 2),
            'vat' => round(array_sum(array_column($lines, 'vat')), 2), 'total' => $total,
        ]);

        return $invoice->setRelation('items', collect($lines)->map(fn ($l) => new InvoiceItem(array_intersect_key($l, array_flip(['product_id', 'name', 'quantity', 'unit_price', 'discount', 'promotion_id', 'promotion_name', 'promotion_discount', 'vat', 'line_total'])))));
    }

    /** مكونات الإضافات المخزنية (جبن إضافي ← شريحة جبن): تُخصم بكميتها عن كل وحدة مبيعة وبتكلفتها في نسخة السطر */
    private function deductModifierParts(int $locationId, ?array $mods, float $quantity, Invoice $invoice, User $user, bool $allowNegative): void
    {
        if (! $parts = Modifiers::parts($mods)) {
            return;
        }
        foreach (Product::whereIn('id', array_keys($parts))->get() as $part) {
            $this->stock->move($locationId, $part, -$quantity * $parts[$part->id], 'sale', $invoice, $user, (float) $part->cost, $allowNegative);
        }
    }

    /**
     * مكان الصرف لكل سطر (items[].location_id): فارغ أو موقع الفاتورة = null، وغيره لازم يكون
     * مكانًا فعالًا في المنشأة — العميل يستلمه من هناك بورقة فسح.
     */
    private function releaseLocations(int $establishmentId, int $invoiceLocationId, array $items, array $lines): array
    {
        $ids = collect($items)->pluck('location_id')->filter()->map(fn ($id) => (int) $id)->reject(fn ($id) => $id === $invoiceLocationId)->unique();
        $valid = $ids->isEmpty() ? collect() : Location::where('is_active', true)->whereIn('id', $ids)
            ->whereHas('branch', fn ($b) => $b->where('establishment_id', $establishmentId))->pluck('id');
        if ($ids->diff($valid)->isNotEmpty()) {
            throw ValidationException::withMessages(['items' => __('مكان الصرف غير موجود أو موقوف.')]);
        }
        foreach ($lines as $i => &$line) {
            $from = (int) ($items[$i]['location_id'] ?? 0);
            $line['location_id'] = $from && $from !== $invoiceLocationId ? $from : null;
        }

        return $lines;
    }

    /**
     * طريقة الاستلام لكل سطر (items[].fulfilment، TAS-2903): الآن = null، وغيرها لازم يكون متاحًا للصنف.
     * الصنف الذي لا يُستلم الآن (توصيل فقط مثلًا) يأخذ أول طريقة متاحة له.
     */
    private function fulfilments(array $items, array $lines): array
    {
        foreach ($lines as $i => &$line) {
            $ways = $line['product']->fulfilmentOptions();
            $way = $items[$i]['fulfilment'] ?? null;
            if ($way && $way !== 'now' && ! in_array($way, $ways, true)) {
                throw ValidationException::withMessages(['items' => __('«:name» لا يُتاح له «:way».', ['name' => $line['name'], 'way' => __(Product::FULFILMENTS[$way] ?? $way)])]);
            }
            $way = $way && $way !== 'now' ? $way : ($ways && ! in_array('now', $ways, true) ? $ways[0] : null);
            $line['fulfilment'] = $way === 'now' ? null : $way;
        }

        return $lines;
    }

    /** تسعير الأسطر بنفس قواعد نقطة البيع (العروض والضريبة وسعر الفرع) — لعرض السعر */
    /**
     * أقل سعر بيع للصنف: السعر المعدّل يدويًا أو بعد الخصم اليدوي لا ينزل تحته (لكل وحدة أساسية).
     * السعر الرسمي وقوائم الأسعار والعروض يضبطها المالك، فلا تُفحص.
     */
    /** الصنف بسعر نهائي لا يقبل خصمًا يدويًا في نقطة البيع (العرض الترويجي التلقائي مستقل عنه) */
    public static function assertNoDiscount(array $items, array $lines): void
    {
        foreach ($lines as $k => $l) {
            if (($l['product']->no_discount ?? false) && (float) ($items[$k]['discount'] ?? 0) > 0.004) {
                throw ValidationException::withMessages(['items' => __('«:name» بسعر نهائي لا يقبل الخصم.', ['name' => $l['name']])]);
            }
        }
    }

    /**
     * أزرار الخصم المخفية في سياسات البيع (TAS-3702): بلا خصم سطر ولا فاتورة يُرفض الخصم اليدوي، إلا السطر بسعر مثبّت من طلب أو أمر بيع،
     * والكود المخفي يُرفض (يُفحص قبل حساب الأسطر في create)
     */
    public static function assertDiscountsShown($est, array $items): void
    {
        $shown = SalesPolicy::for($est)['discounts'];
        if ($shown['line'] || $shown['invoice']) {
            return;
        }
        foreach ($items as $item) {
            if ((float) ($item['discount'] ?? 0) > 0.004 && (! isset($item['price']) || $item['price'] === null)) {
                throw ValidationException::withMessages(['items' => __('الخصم اليدوي غير متاح في نقطة البيع (سياسات البيع).')]);
            }
        }
    }

    public static function assertMinPrices(array $items, array $lines): void
    {
        foreach ($lines as $k => $l) {
            $min = (float) ($l['product']->min_price ?? 0);
            $item = $items[$k] ?? [];
            $manual = isset($item['price']) && $item['price'] !== null;
            $discount = (float) ($item['discount'] ?? 0);
            if ($min <= 0 || (! $manual && $discount <= 0)) {
                continue;
            }
            $baseQty = max(0.0001, $l['quantity'] * $l['unit_factor']);
            $unit = ($l['quantity'] * $l['list_price'] - $discount) / $baseQty;
            if ($unit < $min - 0.005) {
                throw ValidationException::withMessages(['items' => __('«:name» بأقل من أقل سعر بيع: :price والحد :min — عدّل السعر أو الخصم.', ['name' => $l['name'], 'price' => number_format($unit, 2), 'min' => number_format($min, 2)])]);
            }
        }
    }

    /**
     * فحص السلة قبل الدفع (TAS-3219): الأسطر التي صافي وحدتها تحت تكلفتها بتسعير البيع نفسه (قائمة العميل، والعروض، وكود الخصم،
     * ومستوى الولاء)، بفهارسها في السلة، فتعلّمها نقطة البيع قبل فتح نافذة الدفع. blocked = الإعداد «منع» والمستخدم بحد خصم.
     *
     * @return array{mode: string, blocked: bool, lines: list<array{index: int, message: string, net: float, cost: float, discounted: bool}>}
     */
    public function belowCostPreview(CashRegister $register, array $data, User $user): array
    {
        $est = $register->branch->establishment;
        $mode = BelowCost::mode($est);
        if ($mode === 'allow' || empty($data['items'])) {
            return ['mode' => $mode, 'blocked' => false, 'lines' => []];
        }
        $party = isset($data['party_id']) ? Party::where('establishment_id', $est->id)->find($data['party_id']) : null;
        $priceList = PriceLists::resolve($est->id, $party, (int) $register->branch_id, ! empty($data['price_list_id']) ? (int) $data['price_list_id'] : null);
        $code = Promotions::normalize($data['promo_code'] ?? null);
        if ($code && Promotions::byCode($est->id, (int) $register->branch_id, $code)[1]) {
            $code = null;
        }
        $tourist = (bool) TouristSales::buyer($est, $data['tourist'] ?? null);
        $lines = $this->lines($est, array_values($data['items']), (int) $register->branch_id, $priceList, null, $code, Loyalty::tierPromotion($party, $est), $tourist);
        $out = [];
        foreach ($lines as $i => $l) {
            if ($row = BelowCost::lines([$l])[0] ?? null) {
                $out[] = ['index' => $i, 'message' => BelowCost::message($row), 'net' => $row['net'], 'cost' => $row['cost'], 'discounted' => $row['discounted']];
            }
        }

        return ['mode' => $mode, 'blocked' => $mode === 'block' && $out && PosApprovalService::limit($user) !== null, 'lines' => $out];
    }

    /** كود خصم الفاتورة في آخر حساب للأسطر: العرض وأساس الأصناف المشمولة (لرسالة الحد الأدنى) */
    private ?array $orderCode = null;

    public function priceLines($est, array $items, int $branchId, ?PriceList $list = null, $at = null, ?string $code = null): array
    {
        return $this->lines($est, $items, $branchId, $list, $at, $code);
    }

    /** @return list<array<string, mixed>> */
    private function lines($est, array $items, int $branchId, ?PriceList $list = null, $at = null, ?string $code = null, ?Promotion $tier = null, bool $tourist = false): array
    {
        if (! $items) {
            throw ValidationException::withMessages(['items' => __('أضف صنفًا واحدًا على الأقل.')]);
        }
        $products = Product::with('taxRate', 'units', 'branchPrices', 'components', 'modifierGroups')->where('establishment_id', $est->id)->where('is_active', true)
            ->whereIn('id', array_column($items, 'product_id'))->get()->keyBy('id');
        // استدعاء مفتوح بإيقاف البيع (عيب مصنعي/سلامة)
        if ($blocked = RecallService::blocking($est->id, $products->values())) {
            $p = $products[array_key_first($blocked)];
            throw ValidationException::withMessages(['items' => __('«:name» عليه استدعاء مفتوح (:recall) — البيع موقوف حتى يُغلق الاستدعاء.', ['name' => $p->name, 'recall' => $blocked[$p->id]])]);
        }
        $running = Promotions::running($est->id, $branchId, $at, $code);
        $raw = [];
        $touristOut = $tourist ? TouristSales::excludedIds($est->id) : [];
        if ($tier) {
            $running->push($tier); // خصم مستوى العميل (بلا رقم عرض)
        }

        $lines = [];
        foreach ($items as $item) {
            $product = $products[$item['product_id']] ?? null;
            $qty = (float) ($item['quantity'] ?? 0);
            if (! $product) {
                throw ValidationException::withMessages(['items' => __('صنف غير موجود أو موقوف.')]);
            }
            if ($qty <= 0) {
                throw ValidationException::withMessages(['items' => __('كمية «:name» غير صحيحة.', ['name' => $product->name])]);
            }
            if ($product->isBundle() && $product->components->isEmpty()) {
                throw ValidationException::withMessages(['items' => __('الطقم «:name» بدون مكونات — حددها من الأصناف ← المكونات.', ['name' => $product->name])]);
            }
            $unit = null;
            if (! empty($item['unit_id'])) {
                $unit = $product->units->firstWhere('id', (int) $item['unit_id']);
                if (! $unit) {
                    throw ValidationException::withMessages(['items' => __('وحدة «:name» غير صحيحة.', ['name' => $product->name])]);
                }
            }
            $factor = $unit ? (float) $unit->factor : 1.0;
            $base = (float) $product->salePrice($unit, $branchId);
            $manual = isset($item['price']) && $item['price'] !== null;
            // قائمة الأسعار (جملة/شركات) تغيّر السعر الرسمي؛ السعر اليدوي (أو المثبّت من عرض سعر) يبقى كما هو
            $listed = ! $manual && $list ? $list->priceFor($product, $unit, $qty, $base) : null;
            // الإضافات (الحجم، جبن إضافي…) تزيد سعر الوحدة الرسمي، والسعر اليدوي هو السعر النهائي للسطر
            // طلب المتجر يحمل نسخة خياراته وقت الطلب (modifier_lines)، فتُنقل إلى الفاتورة كما هي ولو تغيّر إعداد الخيارات بعده
            $mods = isset($item['modifier_lines']) ? array_values((array) $item['modifier_lines'])
                : Modifiers::resolve($product, array_key_exists('modifiers', $item) ? (array) ($item['modifiers'] ?? []) : null);
            // نموذج طلب المنتج (TAS-2924): خيارات الحقول المسعّرة والخدمات الإضافية والمستعجل تُحسب هنا فقط، والنسبة من السعر الرسمي قبل الزيادات
            $form = isset($item['modifier_lines']) ? ($item['form_snapshot'] ?? null) : null;
            if (! isset($item['modifier_lines']) && array_key_exists('form', $item)) {
                [$formMods, $form] = OrderForms::resolve($product, is_array($item['form']) ? $item['form'] : null, (float) ($listed['price'] ?? $base), (bool) ($item['form_strict'] ?? false), $item['form_files'] ?? null);
                $mods = array_merge($mods, $formMods);
            }
            $extra = Modifiers::extra($mods);
            $price = $manual ? (float) $item['price'] : ($listed['price'] ?? $base) + $extra;
            $listId = $listed ? $list->id : ($manual && ! empty($item['price_list_id']) ? (int) $item['price_list_id'] : null);
            $discount = (float) ($item['discount'] ?? 0);
            if ($discount < 0 || $discount > $qty * $price) {
                throw ValidationException::withMessages(['items' => __('خصم «:name» أكبر من قيمة السطر.', ['name' => $product->name])]);
            }
            // العرض الترويجي تلقائي على السعر الرسمي (السعر المعدّل يدويًا ما ياخذ عرض)، ومع الخصم اليدوي ما يتجاوز قيمة السطر
            $promo = $manual || ($listed && ! $list->with_promotions) ? ['promotion' => null, 'discount' => 0.0] : Promotions::best($running, $product, $qty, $price, $factor);
            if (! empty($item['locked_promotion']['id'])) {
                // عرض ترويجي مثبّت من عرض السعر (يبقى حتى لو انتهى العرض الترويجي)
                $promo = ['promotion' => (object) ['id' => (int) $item['locked_promotion']['id'], 'name' => (string) $item['locked_promotion']['name']], 'discount' => (float) $item['locked_promotion']['discount']];
            }
            $promoDiscount = round(min($promo['discount'], max(0, $qty * $price - $discount)), 2);
            $tax = Tax::forSale($product, $est);
            $calc = Pricing::line($qty, $price, $discount + $promoDiscount, $tax['vat_rate'], (bool) $est->prices_include_vat);
            // السائح: السلعة غير المستثناة بسعرها قبل الضريبة، ونسبة صفرية برمز التصدير
            $touristFree = $tourist && $tax['tax_category'] === 'S' && $tax['vat_rate'] > 0 && ! isset($touristOut[$product->id]);
            if ($touristFree) {
                $tax = ['vat_rate' => 0.0, 'tax_category' => 'Z', 'tax_exemption_code' => TouristSales::EXEMPTION_CODE, 'tax_exemption_reason' => TouristSales::EXEMPTION_REASON];
                $calc = ['vat' => 0.0, 'line_total' => $calc['net']] + $calc;
            }

            // خصم الفاتورة بكود (TAS-3702): يُحسب بعد الأسطر كلها على السطر المشمول بلا عرض آخر ولا سعر يدوي ولا سعر نهائي
            $raw[] = ['qty' => $qty, 'price' => $price, 'discount' => $discount, 'vat_rate' => $tax['vat_rate'], 'tourist_free' => $touristFree,
                'order_ok' => $promoDiscount <= 0 && ! $manual && empty($item['locked_promotion']['id']) && ! $product->no_discount && ! ($listed && ! $list->with_promotions), 'product' => $product];
            $lines[] = [
                'product' => $product,
                'product_id' => $product->id,
                'name' => $product->name,
                // وصف السطر (من عرض السعر) أو وصف الصنف: يظهر تحت الاسم في الفاتورة
                'description' => mb_substr(trim((string) ($item['description'] ?? '')) ?: trim((string) $product->description), 0, 500) ?: null,
                'quantity' => $qty,
                'product_unit_id' => $unit?->id,
                'unit_name' => $unit?->name ?? Product::unitLabel($product->unit),
                'unit_factor' => $factor,
                'list_price' => $price,
                'base_price' => $listId ? (float) ($item['base_price'] ?? $base + $extra) : null,
                'price_list_saving' => $listId ? round(max(0, $qty * ((float) ($item['base_price'] ?? $base + $extra) - $price)), 2) : 0,
                'modifiers' => $mods ?: null,
                'form' => $form,
                'price_list_id' => $listId,
                'price_locked' => isset($item['price']) && $item['price'] !== null && empty($item['locked_promotion']['id']),
                'unit_price' => $calc['unit_price'],
                'discount' => $calc['discount'],
                'promotion_id' => $promoDiscount > 0 ? $promo['promotion']->id : null,
                'promotion_name' => $promoDiscount > 0 ? $promo['promotion']->name : null,
                'promotion_discount' => $promoDiscount,
                'promotion_locked' => $promoDiscount > 0 && ! empty($item['locked_promotion']['id']),
                ...$tax,
                'vat' => $calc['vat'],
                'line_total' => $calc['line_total'],
                'unit_cost' => round(($product->deductsComponents() ? $product->bundleCost() : (float) $product->cost) * $factor + Modifiers::cost($mods), 4), // تكلفة وحدة البيع مع مكونات الإضافات
                // الطقم: نسخة المكونات وقت البيع (للمرتجع)
                'components' => $product->isBundle() ? $product->components->map(fn ($c) => ['product_id' => $c->id, 'name' => $c->name, 'quantity' => round($product->perUnit($c), 6)])->values()->all() : null,
                'net' => $calc['net'],
                'tourist_free' => $touristFree,
                // نسخة الضمان وقت البيع
                'warranty_months' => $product->hasWarranty() ? (int) $product->warranty_months : null,
                'warranty_by' => $product->hasWarranty() ? ($product->warranty_by ?: 'store') : null,
                'warranty_agent_id' => $product->hasWarranty() && $product->warranty_by === 'agent' ? $product->warranty_agent_id : null,
                'warranty_ends_on' => $product->hasWarranty() ? now(config('app.display_timezone'))->addMonthsNoOverflow((int) $product->warranty_months)->toDateString() : null,
                'serial_number' => isset($item['serial_number']) ? (mb_substr(trim((string) $item['serial_number']), 0, 100) ?: null) : null,
                'serials' => $product->track_serials ? (SerialNumber::parse($item['serials'] ?? ($item['serial_number'] ?? null)) ?: null) : null,
            ];
        }
        $order = $running->first(fn ($p) => $p->code && $p->isOrder());
        $this->orderCode = $order ? ['promotion' => $order, 'base' => 0.0] : null;
        if ($order) {
            $bases = [];
            foreach ($raw as $k => $r) {
                if ($r['order_ok'] && $order->appliesTo($r['product'])) {
                    $bases[$k] = round(max(0, $r['qty'] * $r['price'] - $r['discount']), 2);
                }
            }
            $this->orderCode['base'] = round(array_sum($bases), 2);
            foreach ($order->orderShares($bases) as $k => $share) {
                $r = $raw[$k];
                $calc = Pricing::line($r['qty'], $r['price'], $r['discount'] + $share, $r['vat_rate'], (bool) $est->prices_include_vat);
                if ($r['tourist_free']) {
                    $calc = ['vat' => 0.0, 'line_total' => $calc['net']] + $calc;
                }
                $lines[$k] = array_merge($lines[$k], ['unit_price' => $calc['unit_price'], 'discount' => $calc['discount'], 'promotion_id' => $share > 0 ? $order->id : null,
                    'promotion_name' => $share > 0 ? $order->name : null, 'promotion_discount' => $share, 'vat' => $calc['vat'], 'line_total' => $calc['line_total'], 'net' => $calc['net']]);
            }
        }

        return $lines;
    }

    /** يتحقق من المجموع: الشبكة والتحويل والآجل ما يزيدون عن الإجمالي، والنقد ممكن يزيد (الباقي للعميل) */
    public const METHODS = ['cash', 'card', 'transfer', 'credit', 'deposit', 'points', 'cashback', 'lfeen_points', 'gift_card', 'rental_security', 'insurance'];

    /** يتحقق من البطاقة ورصيدها (مجموع المبالغ لو تكررت نفس البطاقة) — الخصم الفعلي بقفل داخل المعاملة */
    private function giftCard(array $p, ?int $establishmentId, array $all): int
    {
        if (! $establishmentId) {
            throw ValidationException::withMessages(['payments' => __('بطاقة الهدية غير معروفة.')]);
        }
        $service = app(GiftCardService::class);
        $card = ! empty($p['gift_card_id']) && empty($p['gift_card'])
            ? GiftCard::where('establishment_id', $establishmentId)->findOrFail($p['gift_card_id'])
            : $service->find($establishmentId, $p['gift_card'] ?? null, $p['gift_card_pin'] ?? null);
        if ($problem = GiftCardService::problem($card)) {
            throw ValidationException::withMessages(['payments' => $card->maskedCode().': '.$problem]);
        }
        $same = array_sum(array_map(fn ($o) => ($o['method'] ?? null) === 'gift_card' && GiftCard::normalize($o['gift_card'] ?? '') === $card->code ? round((float) $o['amount'], 2) : 0, $all));
        if (max($same, (float) $p['amount']) - (float) $card->balance > 0.004) {
            throw ValidationException::withMessages(['payments' => __('رصيد البطاقة :code هو :balance فقط.', ['code' => $card->maskedCode(), 'balance' => number_format((float) $card->balance, 2)])]);
        }

        return $card->id;
    }

    public function normalizePayments(array $payments, float $total, ?Party $party, ?int $establishmentId = null): array
    {
        // رابط الدفع (TAS-3003) يغطي المتبقي بعد الدفعات الأخرى، فمبلغه يُحسب هنا لا من الشاشة
        foreach ($payments as $i => $p) {
            if (! empty($p['link'])) {
                $others = array_sum(array_map(fn ($o) => empty($o['link']) ? round((float) ($o['amount'] ?? 0), 2) : 0, $payments));
                $payments[$i]['amount'] = round(max(0, $total - $others), 2);
            }
        }
        $payments = array_values(array_filter($payments, fn ($p) => round((float) ($p['amount'] ?? 0), 2) > 0));
        if (! $payments && $total > 0) {
            throw ValidationException::withMessages(['payments' => __('أضف طريقة الدفع.')]);
        }

        $nonCash = 0;
        $cash = 0;
        foreach ($payments as &$p) {
            unset($p['custody_account_id']); // يُحدد من الخدمة فقط (عهدة المندوب)، مو من الطلب
            $p['amount'] = round((float) $p['amount'], 2);
            if (! in_array($p['method'] ?? null, self::METHODS, true)) {
                throw ValidationException::withMessages(['payments' => __('طريقة دفع غير معروفة.')]);
            }
            if ($p['method'] === 'gift_card') {
                $p['gift_card_id'] = $this->giftCard($p, $establishmentId ?? $party?->establishment_id, $payments);
            }
            // تاريخ استحقاق البيع على الحساب (TAS-2950): من اليوم إلى سنتين، وبدونه يُحسب من مدة السداد
            $due = $p['method'] === 'credit' && filled($p['due_date'] ?? null) ? (string) $p['due_date'] : null;
            unset($p['due_date']);
            if ($due !== null) {
                $today = now(config('app.display_timezone'))->toDateString();
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) || ! checkdate((int) substr($due, 5, 2), (int) substr($due, 8, 2), (int) substr($due, 0, 4))
                    || $due < $today || $due > now(config('app.display_timezone'))->addYears(2)->toDateString()) {
                    throw ValidationException::withMessages(['payments' => __('تاريخ الاستحقاق يكون من اليوم وحتى سنتين.')]);
                }
                $p['due_date'] = $due;
            }
            // المرجع حسب إعداد طريقة الدفع إن تحقق منها الكونترولر (PaymentMethods::check)، وإلا إجباري كما كان
            if ($p['method'] === 'transfer' && empty($p['reference']) && ! array_key_exists('attachment_ids', $p)) {
                throw ValidationException::withMessages(['payments' => __('اكتب رقم التحويل.')]);
            }
            $p['method'] === 'cash' ? $cash += $p['amount'] : $nonCash += $p['amount'];
        }
        unset($p);

        if ($nonCash - $total > 0.009) {
            throw ValidationException::withMessages(['payments' => __('مبالغ الشبكة والتحويل والآجل أكبر من الإجمالي.')]);
        }
        if ($cash + $nonCash - $total < -0.009) {
            throw ValidationException::withMessages(['payments' => __('المدفوع أقل من الإجمالي (:total).', ['total' => number_format($total, 2)])]);
        }

        // الآجل المسدَّد برابط دفع (TAS-3003) لا يخضع لحد الائتمان: العميل يدفعه الآن من الرابط
        $credit = array_sum(array_map(fn ($p) => $p['method'] === 'credit' ? $p['amount'] : 0, $payments));
        $limited = array_sum(array_map(fn ($p) => $p['method'] === 'credit' && empty($p['link']) ? $p['amount'] : 0, $payments));
        if ($credit > 0) {
            // رابط برمز QR أو منسوخ بلا جوال (TAS-3361): الآجل هنا معاينة الحجز فقط، والفاتورة تصدر بعد الدفع بتحويل لا يحتاج عميلًا
            if (! $party && $limited > 0) {
                throw ValidationException::withMessages(['payments' => __('البيع الآجل يحتاج اختيار عميل.')]);
            }
            if ($limited > 0 && (float) $party->credit_limit > 0 && (float) $party->balance + $limited > (float) $party->credit_limit) {
                throw ValidationException::withMessages(['payments' => __('تجاوز حد الائتمان للعميل (:limit).', ['limit' => number_format((float) $party->credit_limit, 2)])]);
            }
        }

        $deposit = array_sum(array_map(fn ($p) => $p['method'] === 'deposit' ? $p['amount'] : 0, $payments));
        if ($deposit > 0) {
            $available = app(PrepaymentService::class)->available($party);
            if (! $party || $deposit - $available > 0.004) {
                throw ValidationException::withMessages(['payments' => $party ? __('رصيد العربون للعميل :amount فقط.', ['amount' => number_format($available, 2)]) : __('الخصم من العربون يحتاج اختيار العميل.')]);
            }
        }

        $points = array_sum(array_map(fn ($p) => $p['method'] === 'points' ? $p['amount'] : 0, $payments));
        if ($points > 0) {
            app(Loyalty::class)->pointsFor($party, $points, $total, $party ? Establishment::find($party->establishment_id) : new Establishment);
        }

        $cashback = array_sum(array_map(fn ($p) => $p['method'] === 'cashback' ? $p['amount'] : 0, $payments));
        if ($cashback > 0) {
            app(Cashback::class)->check($party, $cashback, $total, $party ? Establishment::find($party->establishment_id) : new Establishment);
        }

        $lfeen = array_sum(array_map(fn ($p) => $p['method'] === 'lfeen_points' ? $p['amount'] : 0, $payments));
        if ($lfeen > 0) {
            app(LfeenPointsService::class)->check($party, $lfeen, $total);
        }

        // الباقي يُخصم من النقد المستلم
        $change = round($cash + $nonCash - $total, 2);
        foreach ($payments as &$p) {
            if ($change > 0 && $p['method'] === 'cash') {
                $p['tendered'] = $p['amount'];
                $take = min($change, $p['amount']);
                $p['amount'] = round($p['amount'] - $take, 2);
                $change = round($change - $take, 2);
            }
        }
        unset($p);

        return array_values(array_filter($payments, fn ($p) => $p['amount'] > 0 || isset($p['tendered'])));
    }

    /** @param array<int, TerminalTransaction> $charged */
    public function applyPayments($doc, CashRegister $register, array $payments, array $charged, ?Party $party, User $user, string $direction, string $category): void
    {
        $paid = 0;
        $tendered = 0;
        foreach ($payments as $i => $p) {
            $tendered += $p['tendered'] ?? $p['amount'];
            if ($p['amount'] <= 0) {
                continue;
            }
            $movementId = null;
            $label = $doc->number;

            if ($p['method'] === 'credit') {
                // فحص الحد قبل البيع قرأ الرصيد بلا قفل: بيعان آجلان متزامنان لنفس العميل لا يتجاوزان حده (والرابط خارج الحد كما في normalizePayments)
                if ($direction === 'in' && empty($p['link'])) {
                    $locked = Party::lockForUpdate()->find($party->id);
                    if ((float) $locked->credit_limit > 0 && (float) $locked->balance + $p['amount'] - (float) $locked->credit_limit > 0.004) {
                        throw ValidationException::withMessages(['payments' => __('تجاوز حد الائتمان للعميل (:limit).', ['limit' => number_format((float) $locked->credit_limit, 2)])]);
                    }
                }
                $party->increment('balance', $direction === 'in' ? $p['amount'] : -$p['amount']);
                // الآجل يستحق في التاريخ المختار عند الدفع، وإلا بعد مدة السداد في ملف العميل، وإلا المدة الافتراضية في الإعداد (TAS-2950)، وإلا يوم الفاتورة
                if ($direction === 'in' && $doc instanceof Invoice && ! $doc->due_date) {
                    $days = (int) $party->payment_terms_days ?: (int) (SalesPolicy::for($party->establishment)['pos']['credit_days'] ?? 0);
                    $doc->forceFill(['due_date' => $p['due_date'] ?? ($doc->issued_at ?? now())->copy()->timezone(config('app.display_timezone'))->addDays($days)->toDateString()])->saveQuietly();
                }
            } elseif ($p['method'] === 'deposit') {
                if ($direction !== 'in') {
                    throw ValidationException::withMessages(['payments' => __('الرد إلى العربون غير متاح — أعد المبلغ نقدًا أو إلى حساب العميل.')]);
                }
                app(PrepaymentService::class)->consume($doc, $party, (float) $p['amount'], $user);
            } elseif ($p['method'] === 'gift_card') {
                $p['gift_card_id'] = ($direction === 'in'
                    ? app(GiftCardService::class)->redeem($doc, (int) $p['gift_card_id'], (float) $p['amount'], $user)
                    : app(GiftCardService::class)->refund($doc, $p['gift_card_id'] ?? null, (float) $p['amount'], $user))->id;
            } elseif ($p['method'] === 'rental_security') {
                // من تأمين عقد الإيجار المحصّل سابقًا: لا حركة صندوق، والقيد في الفاتورة (التزام التأمين مقابل الذمة)
                if ($direction !== 'in') {
                    throw ValidationException::withMessages(['payments' => __('طريقة دفع غير صحيحة.')]);
                }
            } elseif ($p['method'] === 'insurance') {
                // حصة شركة التأمين: ذمة على حساب الشركة بدل المريض، والقيد في الفاتورة
                if ($direction !== 'in') {
                    throw ValidationException::withMessages(['payments' => __('طريقة دفع غير صحيحة.')]);
                }
                Party::whereKey($p['meta']['payer_party_id'])->where('establishment_id', $doc->establishment_id)->increment('balance', $p['amount']);
            } elseif ($p['method'] === 'voucher_clawback') {
                // خصم قسيمة هدف الشراء المستخدمة من رد المرتجع: لا حركة صندوق، والقيد في الإشعار
                if ($direction !== 'out') {
                    throw ValidationException::withMessages(['payments' => __('طريقة دفع غير صحيحة.')]);
                }
            } elseif ($p['method'] === 'points') {
                $direction === 'in'
                    ? app(Loyalty::class)->redeem($doc, $party, (float) $p['amount'], $user)
                    : app(Loyalty::class)->refund($doc, $party, (float) $p['amount'], $user);
            } elseif ($p['method'] === 'cashback') {
                $direction === 'in'
                    ? app(Cashback::class)->redeem($doc, $party, (float) $p['amount'], $user)
                    : app(Cashback::class)->refund($doc, $party, (float) $p['amount'], $user);
            } elseif ($p['method'] === 'lfeen_points') {
                $direction === 'in'
                    ? app(LfeenPointsService::class)->redeem($doc, $party, (float) $p['amount'], $user)
                    : app(LfeenPointsService::class)->refund($doc, $party, (float) $p['amount'], $user);
            } elseif (isset($charged[$i])) {
                $movement = CashMovement::find($charged[$i]->cash_movement_id);
                $movement->update(['source_type' => $doc->getMorphClass(), 'source_id' => $doc->id, 'party_id' => $party?->id, 'category' => $category]);
                $charged[$i]->update(['source_type' => $doc->getMorphClass(), 'source_id' => $doc->id]);
                $movementId = $movement->id;
                $p['payment_terminal_id'] = $charged[$i]->payment_terminal_id;
                PaymentMethods::persist($movement, $p);
            } else {
                $movementId = $this->payments->record($register, $direction, $p, $category, $user, $doc, $party?->id, $label)->id;
            }

            if ($p['method'] === 'card' && empty($p['payment_terminal_id'])) {
                $p['payment_terminal_id'] = null;
            }

            $doc->payments()->create([
                'cash_movement_id' => $movementId,
                'method' => $p['method'],
                'amount' => $p['amount'],
                'payment_terminal_id' => $p['method'] === 'card' ? $p['payment_terminal_id'] : null,
                'financial_account_id' => $p['method'] === 'transfer' ? $p['financial_account_id'] : null,
                'reference' => $p['reference'] ?? null,
                'gift_card_id' => $p['method'] === 'gift_card' ? $p['gift_card_id'] : null,
            ] + (isset($p['meta']) ? ['meta' => $p['meta']] : []));
            if ($p['method'] !== 'credit') {
                $paid += $p['amount'];
            }
        }

        $total = abs((float) $doc->total);
        $doc->paid = round($paid, 2);
        $doc->change_due = max(0, round($tendered - $total, 2));
        $doc->payment_status = $paid + 0.009 >= $total ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid');
    }

    /** لو فشلت دفعة شبكة ثانية بعد ما انخصمت الأولى: نسجّل الأولى كمعلّقة للإلغاء اليدوي */
    /**
     * جهاز محلي أو SoftPOS من شاشة العميل: المتصفح أو الشاشة أرسل المبلغ للجهاز قبل الإصدار، والفاتورة تعتمد على تلك العملية
     * بشرط أن تكون مقبولة، وللجهاز والصندوق والمبلغ نفسه، ولم تُربط بمستند آخر.
     *
     * @param  array<int, TerminalTransaction>  $charged
     */
    private function bridged(PaymentTerminal $terminal, CashRegister $register, array $p, User $user, array $charged): TerminalTransaction
    {
        $uuid = $p['terminal_transaction'] ?? null;
        $tx = $uuid ? TerminalTransaction::where('uuid', $uuid)->first() : null;
        $used = collect($charged)->pluck('id')->contains($tx?->id);
        if (! $tx || $used || $tx->payment_terminal_id !== $terminal->id || $tx->cash_register_id !== $register->id
            || $tx->user_id !== $user->id || $tx->source_id !== null || abs((float) $tx->amount - (float) $p['amount']) > 0.004) {
            throw ValidationException::withMessages(['payments' => __('أرسل مبلغ الشبكة إلى الجهاز وانتظر الموافقة قبل الإصدار.')]);
        }

        return $tx;
    }

    private function voidCharged(array $charged): void
    {
        foreach ($charged as $tx) {
            $tx->update(['message' => trim($tx->message.' — تحتاج إلغاء/استرداد من الجهاز (الفاتورة لم تصدر)')]);
        }
    }
}
