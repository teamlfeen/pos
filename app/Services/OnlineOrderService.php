<?php

namespace App\Services;

use App\Models\AccountTransfer;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\DigitalDelivery;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OrderEvent;
use App\Models\OnlineStore;
use App\Models\OnlineStoreZone;
use App\Models\OrderUpload;
use App\Models\Party;
use App\Models\PartyAddress;
use App\Models\Product;
use App\Models\ShippingCarrier;
use App\Models\StoreIntegration;
use App\Models\User;
use App\Notifications\StaffUpdate;
use App\Shipping\Carrier;
use App\Shipping\Carriers;
use App\Shipping\Load;
use App\Shipping\PlatformTorod;
use App\Shipping\ShipmentSource;
use App\Shipping\ShippingException;
use App\Support\Alerts;
use App\Support\Countries;
use App\Support\DocumentNumber;
use App\Support\Gifting;
use App\Support\OrderUpdates;
use App\Support\StockSites;
use App\Support\Vehicles;
use App\Wallet\Prepaid;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * طلبات المتجر الإلكتروني: العميل يطلب من الرابط العام (الدفع عند الاستلام)،
 * الفرع يقبل (يحجز الكمية) ← جاهز ← مع المندوب، والكاشير يحوّله فاتورة عند التسليم.
 * السعر والعرض يتثبّتون وقت الطلب، والفاتورة تطلع بنفس المبلغ اللي شافه العميل.
 */
class OnlineOrderService
{
    public const MAX_LINES = 50;

    public function __construct(private readonly SaleService $sales) {}

    /** @param array{name:string, phone:string, fulfilment:string, address?:?string, notes?:?string, items:list<array{product_id:int, quantity:float}>} $data */
    /** $customer = عميل المتجر المسجّل (حسابه بجواله المتحقق منه)، وإلا يُربط بالجوال أو يُنشأ */
    public function place(OnlineStore $store, array $data, ?Party $customer = null): OnlineOrder
    {
        $store->loadMissing('establishment', 'branch');
        $est = $store->establishment;
        if (! $store->is_active || ! $store->branch?->is_active) {
            throw ValidationException::withMessages(['store' => __('المتجر لا يستقبل طلبات الآن.')]);
        }
        // السلة كلها منتجات رقمية (TAS-2775): لا استلام ولا توصيل، وتُسلَّم بعد الدفع في صفحة الطلب وبالبريد
        $fulfilment = self::allDigital($store, $data['items'] ?? []) ? 'digital' : $data['fulfilment'];
        if ($fulfilment !== 'digital' && ! ($fulfilment === 'pickup' ? $store->offersPickup() : $store->delivery)) {
            throw ValidationException::withMessages(['fulfilment' => __('طريقة الاستلام غير متاحة في هذا المتجر.')]);
        }
        // التوصيل بشركة شحن (إضافة store_shipping) أو بمندوب المتجر حسب مناطقه
        $carrier = $fulfilment === 'delivery' && filled($data['carrier_id'] ?? null) ? $store->carrierFor($data['carrier_id']) : null;
        if ($fulfilment === 'delivery' && ! $carrier && ! $store->ownDelivery()) {
            throw ValidationException::withMessages(['carrier_id' => __('اختر شركة الشحن.')]);
        }
        if ($carrier && blank($data['city'] ?? null)) {
            throw ValidationException::withMessages(['city' => __('اكتب المدينة لشركة الشحن.')]);
        }
        // مدن تغطية الشركة كما حددها المتجر (TAS-3388)
        if ($carrier && ! $carrier->covers($data['city'] ?? null)) {
            throw ValidationException::withMessages(['carrier_id' => __('«:name» لا تصل إلى «:city» — اختر طريقة توصيل أخرى.', ['name' => $carrier->publicName(), 'city' => trim((string) $data['city'])])]);
        }
        $zone = $carrier ? null : $store->zoneFor($fulfilment, $data['zone_id'] ?? null);
        $pin = null;
        if ($fulfilment === 'delivery') {
            $pin = isset($data['lat'], $data['lng']) && abs((float) $data['lat']) <= 90 && abs((float) $data['lng']) <= 180
                ? [round((float) $data['lat'], 7), round((float) $data['lng'], 7)]
                : OnlineOrder::coordsFrom($data['address'] ?? null);
            if (blank($data['address'] ?? null) && ! $pin) {
                throw ValidationException::withMessages(['address' => __('اكتب عنوان التوصيل أو حدّد موقعك.')]);
            }
        }
        $phone = self::phone($data['phone']) ?? throw ValidationException::withMessages(['phone' => Countries::invalidMessage()]);
        // طريقة استلام المنتجات الرقمية يختارها العميل من الطرق التي يتيحها المتجر (BUG-5113)
        [$digitalSend, $digitalEmail] = $fulfilment === 'digital' ? self::digitalSend($store, $data) : [null, null];
        // محل الهدايا والورد (TAS-2934): موعد التسليم من نوافذ التاجر، وإجباري لطلب الهدية حسب الإعداد
        $gift = self::gift($data['gift'] ?? null, $est);
        [$deliverOn, $deliverWindow] = $fulfilment !== 'digital' && Gifting::on($est)
            ? Gifting::slot($est, $store->id, $data['deliver_on'] ?? null, $data['deliver_window'] ?? null, $gift !== null)
            : [null, null];
        // الدفع الإلكتروني (TAS-2771): الطلب ينتظر الدفع ولا يصل التاجر حتى يتأكد. وLFEEN Pay (TAS-2824): يدفعه شخص آخر من رابط يرسله العميل
        $pay = in_array($data['payment'] ?? null, [...array_keys(StorePayments::METHODS), 'lfeen_pay'], true) ? $data['payment'] : null;
        if ($pay && ! ($pay === 'lfeen_pay' ? app(LfeenPay::class)->forCustomers($store) : in_array($pay, app(StorePayments::class)->methods($store), true))) {
            throw ValidationException::withMessages(['payment' => __('طريقة الدفع غير متاحة الآن.')]);
        }
        // الدفع عند الاستلام يوقفه التاجر من «الدفع» في المتجر (TAS-3007)، إلا إن غطّى الرصيد المدفوع مسبقًا الطلب كله (يُفحص بعد الإجمالي)
        // وسلة المنتجات الرقمية لا استلام لها، فتُدفع إلكترونيًا أو من الرصيد (BUG-5129). أما خدمات «عن بُعد» فيبقى لها الدفع بعد التنفيذ
        $digitalGoods = $fulfilment === 'digital' && self::digitalGoodsOnly($store, $data['items'] ?? []);
        $noCod = ! $pay && ($digitalGoods || ! app(StorePayments::class)->cod($store));
        if ($noCod && empty($data['use_balance'])) {
            throw ValidationException::withMessages(['payment' => $digitalGoods
                ? __('المنتجات الرقمية تُدفع إلكترونيًا، فلا يتوفر لها الدفع عند الاستلام. اختر طريقة دفع إلكترونية.')
                : __('الدفع عند الاستلام غير متاح في هذا المتجر. اختر طريقة دفع أخرى.')]);
        }

        // السطر = المنتج بخياراته وملاحظته (TAS-2786): المنتج نفسه بخيارات مختلفة سطران، والخيارات تُفرض بحدودها (Modifiers::resolve)
        $items = [];
        foreach ($data['items'] ?? [] as $i) {
            $id = (int) ($i['product_id'] ?? 0);
            $qty = round((float) ($i['quantity'] ?? 0), 3);
            $mods = array_map('intval', (array) ($i['modifiers'] ?? [])); // المكرر يبقى: عدد الخيار في مجموعة allow_qty
            sort($mods);
            $note = mb_substr(trim(strip_tags((string) ($i['note'] ?? ''))), 0, 300) ?: null;
            // نموذج الطلب (TAS-2924): الحقول الإلزامية تُفرض هنا، والمرفقات تُقبل فقط مما رفعه هذا العميل ولم يُربط بطلب
            $form = is_array($i['form'] ?? null) ? $i['form'] : null;
            $key = $id.'|'.implode(',', $mods).'|'.$note.'|'.($form ? md5(json_encode($form)) : '');
            if ($id && $qty > 0) {
                $items[$key] = ['product_id' => $id, 'quantity' => ($items[$key]['quantity'] ?? 0) + $qty, 'modifiers' => $mods, 'note' => $note, 'form' => $form, 'form_strict' => true];
            }
        }
        $tokens = OrderForms::tokens($items);
        $files = OrderUpload::allowed($store, $customer, $tokens);
        foreach ($items as &$it) {
            $it['form_files'] = $files;
        }
        unset($it);
        if (! $items) {
            throw ValidationException::withMessages(['items' => __('السلة فارغة.')]);
        }
        if (count($items) > self::MAX_LINES) {
            throw ValidationException::withMessages(['items' => __('الحد :max صنف في الطلب.', ['max' => self::MAX_LINES])]);
        }
        $items = array_values($items);
        // يظهر في المتجر فقط: الأصناف المفعّلة اللي ما هي «أب» لمتغيرات ولا تحتاج دفعة/رقم تسلسلي يحدده العميل
        $sellable = self::catalogQuery($store)->whereIn('id', array_column($items, 'product_id'))->pluck('id')->all();
        if (count($sellable) !== count(array_unique(array_column($items, 'product_id')))) {
            throw ValidationException::withMessages(['items' => __('بعض الأصناف لم تعد متاحة — حدّث الصفحة.')]);
        }

        $party = $customer ?? Party::where('establishment_id', $est->id)->where('is_customer', true)->where('phone', $phone)->first();
        $code = Promotions::normalize($data['promo_code'] ?? null);
        if ($code && ($err = Promotions::byCode($est->id, (int) $store->branch_id, $code)[1])) {
            throw ValidationException::withMessages(['promo_code' => $err]);
        }
        $items = self::withGifts($store, $items, $code); // قطع «اشترِ واحصل مجانًا» تُضاف تلقائيًا (TAS-3955)
        $lines = $this->sales->priceLines($est, $items, (int) $store->branch_id, PriceLists::resolve($est->id, $party, (int) $store->branch_id) ?? PriceLists::forStore($est->id, (int) $store->branch_id), null, $code);
        // خطوة الكمية وحدّاها كالمنيو (TAS-3072): الحبة بالعدد الصحيح، والموزون بخطوته، ولو عُدّلت السلة في المتصفح
        foreach ($lines as $l) {
            $l['product']->assertOrderQuantity((float) $l['quantity']);
        }
        // الشراء المسبق (TAS-2878): المنتج المسبق لا يُفحص مخزونه بل حده، والطلب ينتظر وصوله
        $pre = Preorders::check($store, $lines, $pay);
        // حجز السيارة بعربون (TAS-2931): يُدفع العربون إلكترونيًا إن اختار العميل الدفع، وإلا يُحجز رقم الهيكل ويُحصَّل العربون في المعرض
        $carDeposit = $pay ? Vehicles::orderDeposit($est, $lines) : 0.0;
        // السيارة برقم الهيكل (TAS-2931) لا يُفحص مخزون فرع المتجر لها: الحجز يأخذ رقمًا متاحًا من أي فرع فتُنقل إليه
        $cars = array_map(fn ($l) => $l['product']->id, Vehicles::carLines($est, $lines));
        $stockLines = array_values(array_filter($lines, fn ($l) => ! Preorders::on($l['product']) && ! in_array($l['product']->id, $cars, true)));
        if ($stockLines) {
            $this->assertStock($store, $stockLines);
        }
        // فرع الاستلام الذي اختاره العميل: يغطي الطلب، أو يقبل العميل تجهيزه من أكثر من فرع
        // فرع المتجر السحابي لا يُستلم منه (TAS-2866): يختار العميل فرعًا له محل
        if ($fulfilment === 'pickup' && blank($data['pickup_branch_id'] ?? null) && $store->branch->isCloud()) {
            throw ValidationException::withMessages(['pickup_branch_id' => __('اختر فرع الاستلام.')]);
        }
        [$pickupBranch, $split] = $fulfilment === 'pickup' && filled($data['pickup_branch_id'] ?? null)
            ? $this->pickupBranch($store, $lines, (int) $data['pickup_branch_id'], (bool) ($data['split'] ?? false))
            : [null, false];

        $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);
        $min = $store->minOrderFor($zone);
        if ($subtotal + 0.004 < $min) {
            throw ValidationException::withMessages(['items' => ($zone ? __('أقل قيمة للطلب في :zone :min :cur.', ['cur' => \App\Support\Currency::text($store->establishment?->currency), 'zone' => $zone->name, 'min' => number_format($min, 2)]) : __('أقل قيمة للطلب :min :cur.', ['cur' => \App\Support\Currency::text($store->establishment?->currency), 'min' => number_format($min, 2)]))]);
        }
        $weight = $carrier?->weightFor($load = Load::of($items));
        $fee = $fulfilment === 'delivery' ? ($carrier ? $carrier->rateFor($subtotal, $weight) : $store->deliveryFeeFor($subtotal, $zone)) : 0.0;
        // شحن لفين (TAS-2858): شركة الشحن الفعلية التي اختارها العميل بسعرها الآن (لا يُقبل سعر من المتصفح)
        $courier = null;
        if ($carrier && Carriers::live($carrier)) {
            $q = Carriers::quote($carrier->setRelation('store', $store), $data['city'] ?? null, $load, $subtotal, ! $pay);
            $courier = collect($q['options'])->firstWhere('id', (string) ($data['courier_id'] ?? ''))
                ?? throw ValidationException::withMessages(['courier_id' => $q['error'] ?? __('اختر شركة الشحن.')]);
            $fee = $courier['fee'];
        }
        $feeTotal = $fee > 0 ? $this->deliveryLine($est, (int) $store->branch_id, $fee)['line_total'] : 0.0;
        // الدفع من الرصيد المدفوع مسبقًا (TAS-3372): للعميل المسجّل فقط، يُحجز عند الطلب ويُخصم بقيده عند الفوترة، والباقي بالطريقة المختارة
        $total = round($subtotal + $feeTotal, 2);
        $balanceUsed = ! empty($data['use_balance']) && $customer ? min(Prepaid::available($customer)[1], $total) : 0.0;
        if ($balanceUsed + 0.004 >= $total) {
            $pay = null; // غطّى الرصيد الطلب كله: لا دفع إلكتروني ولا تحصيل عند الاستلام
        } elseif ($noCod) {
            throw ValidationException::withMessages(['payment' => __('رصيدك لا يغطي الطلب، والدفع عند الاستلام غير متاح. اختر طريقة دفع للباقي.')]);
        }
        // حدود المبلغ لكل طريقة (TAS-3393): بما يُدفع بها بعد الرصيد، مثل تابي من 200 ⃁ فقط، فلا تكفي الواجهة وحدها
        $rest = round($total - $balanceUsed, 2);
        $limit = $rest > 0.004 && $pay !== 'lfeen_pay' ? (StorePayments::rules($store)['limits'][$pay ?? 'cod'] ?? null) : null;
        if ($limit && ! MenuPayments::fits($limit, $rest)) {
            throw ValidationException::withMessages(['payment' => $pay ? __(':m متاحة :limit. اختر طريقة أخرى.', ['m' => __(StorePayments::METHODS[$pay][0]), 'limit' => MenuPayments::limitText($limit)])
                : __('الدفع عند الاستلام متاح :limit. اختر طريقة أخرى.', ['limit' => MenuPayments::limitText($limit)])]);
        }

        return DB::transaction(function () use ($customer, $total, $balanceUsed, $store, $est, $party, $phone, $data, $fulfilment, $zone, $carrier, $courier, $weight, $pin, $items, $lines, $subtotal, $fee, $code, $pickupBranch, $split, $pay, $pre, $stockLines, $carDeposit, $gift, $deliverOn, $deliverWindow, $digitalSend, $digitalEmail) {
            // الحجز عند الطلب: طلب واحد في كل مرة للمتجر نفسه، ويُعاد فحص المتوفر داخل القفل حتى لا تُباع الكمية نفسها مرتين
            $holds = $store->reserveOn() === 'order' && ! $pre['preorder'];
            if ($holds || $pre['preorder']) {
                OnlineStore::whereKey($store->id)->lockForUpdate()->first();
                if ($holds && $stockLines) {
                    $this->assertStock($store, $stockLines);
                }
                if ($pre['preorder']) {
                    Preorders::check($store, $lines, $pay); // حد الكمية داخل القفل
                }
            }
            $loc = $this->fulfilmentLocation($store, $lines, $pickupBranch);
            // الطلب يحجز استخدام العرض (حد الاستخدام)، ويُعاد إذا أُلغي الطلب قبل فوترته
            Promotions::consume(array_column($lines, 'promotion_id'));
            $card = null;
            if ($balanceUsed > 0) {
                [$card, $available] = Prepaid::available($customer, true);
                if (! $card || $available + 0.004 < $balanceUsed) {
                    throw ValidationException::withMessages(['use_balance' => __('تغيّر رصيدك المتاح — حدّث الصفحة.')]);
                }
            }
            $party ??= Party::create([
                'establishment_id' => $est->id, 'kind' => 'individual', 'is_customer' => true,
                'name' => trim($data['name']), 'phone' => $phone, 'notes' => 'من المتجر الإلكتروني',
            ]);
            if ($digitalEmail && ! $party->email) {
                $party->update(['email' => $digitalEmail]); // يبقى في ملفه لفواتيره ومشترياته القادمة
            }
            $order = OnlineOrder::create([
                'establishment_id' => $est->id,
                'online_store_id' => $store->id,
                'branch_id' => $loc->branch_id,
                'location_id' => $loc->id,
                'party_id' => $party->id,
                'number' => DocumentNumber::next($est->id, $store->branch_id, 'online_order', $store->branch->code),
                'holds_stock' => $holds,
                'customer_name' => trim($data['name']),
                'customer_phone' => $phone,
                'fulfilment' => $fulfilment,
                'digital_send' => $digitalSend,
                'digital_email' => $digitalEmail,
                'pickup_split' => $split,
                'address' => $fulfilment === 'delivery' ? (trim((string) ($data['address'] ?? '')) ?: 'الموقع المحدد على الخريطة') : null,
                'address_meta' => $fulfilment === 'delivery' && ! empty($data['address_meta']) ? $data['address_meta'] : null,
                'lat' => $pin[0] ?? null,
                'lng' => $pin[1] ?? null,
                'zone_id' => $zone?->id,
                'zone_name' => $zone?->name,
                'eta_minutes' => $zone?->eta_minutes,
                'shipping_carrier_id' => $carrier?->id,
                'carrier_name' => $courier ? mb_substr($courier['name'], 0, 80) : $carrier?->publicName(),
                'courier_id' => $courier['id'] ?? null,
                'city' => $carrier ? trim((string) $data['city']) : null,
                'weight' => $weight,
                'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null,
                'gift' => $gift,
                'deliver_on' => $deliverOn,
                'deliver_window' => $deliverWindow,
                'promo_code' => $code && in_array(true, array_map(fn ($l) => $l['promotion_id'] !== null, $lines), true) ? $code : null,
                'influencer_id' => Influencers::attribute($est, $code, $data['ref_influencer_id'] ?? null),
                'store_page_id' => $data['ref_page_id'] ?? null, // آخر صفحة هبوط زارها العميل (TAS-2977)
                'channel' => $data['channel'] ?? null, 'attribution' => $data['attribution'] ?? null, // مصدر الطلب ورحلة العميل (TAS-4162)
                'subtotal' => $subtotal,
                'delivery_fee' => $fee,
                'total' => $total,
                'gift_card_id' => $card?->id,
                'balance_used' => $balanceUsed,
                'status' => $pay ? 'pending_payment' : ($pre['preorder'] ? 'preorder' : 'new'),
                'payment_method' => $pay,
                'preorder' => $pre['preorder'],
                'preorder_eta' => $pre['eta'],
                // العربون، أو باقي الطلب بعد الرصيد: ما يُدفع إلكترونيًا الآن
                'pay_amount' => ($dep = round($pre['deposit'] + $carDeposit, 2)) > 0 && $dep < round($total - $balanceUsed, 2) ? $dep : ($pay && $balanceUsed > 0 ? round($total - $balanceUsed, 2) : null),
            ]);
            $this->saveItems($order, $lines, array_column($items, 'note'));
            Vehicles::reserve($order, $lines);
            Referrals::attach($order, $party, $data['referral_code'] ?? null, $est); // الإحالة بالعمولة (TAS-2974)
            // المرفقات المستعملة في الأسطر تُربط بالطلب (فلا تُحذف ولا تُستعمل في طلب آخر)
            $used = collect($lines)->flatMap(fn ($l) => collect($l['form']['fields'] ?? [])->flatMap(fn ($f) => array_column($f['files'] ?? [], 'token')))->unique()->values()->all();
            if ($used) {
                OrderUpload::where('online_store_id', $store->id)->whereNull('online_order_id')->whereIn('token', $used)->update(['online_order_id' => $order->id]);
            }

            return $order;
        });
    }

    /**
     * «طلب جديد» من الموظف في طلبات المتجر (TAS-3924): بمستوى نقطة البيع، الأصناف بأسعار الفرع وقوائم الأسعار والعروض،
     * والخصم اليدوي على السطر والطلب كله في حدود صلاحية المستخدم، والاستلام أو التوصيل برسوم يحددها. لا يُفرض ظهور الصنف
     * في المتجر ولا الحد الأدنى للطلب. والدفع: عند التسليم (كأي طلب)، أو الآن بطريقة أو أكثر (عربون العميل يُخصم من فاتورته)،
     * أو رابط LFEEN Pay يرسله للعميل فينتظر الطلب الدفع. ويدخل الطلب مراحل المتجر وتصدر فاتورته عند التسليم.
     *
     * @param  array{party_id?:?int, name?:?string, phone?:?string, fulfilment:string, address?:?string, zone_id?:?int, delivery_fee?:?float, notes?:?string,
     *     items:list<array{product_id:int, unit_id?:?int, quantity:float, price?:?float, discount?:?float}>, order_discount?:?float,
     *     payment:string, payments?:list<array{method:string, amount:float, payment_terminal_id?:?int, financial_account_id?:?int, reference?:?string}>}  $data
     */
    public function placeManual(OnlineStore $store, User $user, array $data): OnlineOrder
    {
        $store->loadMissing('establishment', 'branch');
        $est = $store->establishment;
        $branchId = (int) $store->branch_id;
        $fulfilment = $data['fulfilment'] === 'delivery' ? 'delivery' : 'pickup';
        $party = filled($data['party_id'] ?? null) ? Party::where('establishment_id', $est->id)->where('is_customer', true)->find($data['party_id']) : null;
        if (filled($data['party_id'] ?? null) && ! $party) {
            throw ValidationException::withMessages(['party_id' => __('اختر العميل.')]);
        }
        $name = trim((string) ($party?->name ?? $data['name'] ?? ''));
        $phone = $party?->phone ? (self::phone($party->phone) ?? $party->phone) : (filled($data['phone'] ?? null) ? (self::phone($data['phone']) ?? throw ValidationException::withMessages(['phone' => Countries::invalidMessage()])) : null);
        if ($name === '' || ! $phone) {
            throw ValidationException::withMessages([$name === '' ? 'name' : 'phone' => __('اكتب اسم العميل وجواله، أو اختر عميلًا مسجلًا.')]);
        }
        $party ??= Party::where('establishment_id', $est->id)->where('is_customer', true)->where('phone', $phone)->first();

        [$items, $lines] = $this->manualLines($store, $user, $data, $party);
        $stockLines = array_values(array_filter($lines, fn ($l) => ! Preorders::on($l['product'])));
        if ($stockLines) {
            $this->assertStock($store, $stockLines);
        }

        $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);
        // العنوان وشركة الشحن أو مندوب المتجر ومنطقته (TAS-3956)، وفرع الاستلام من فروع مصدر المخزون.
        // ومع رابط الدفع يجوز أن يترك الموظف العنوان والتوصيل للعميل (TAS-4033): يحددهما في صفحة الدفع ثم يدفع
        if ($fulfilment === 'delivery' && self::customerAddress($data) && ! $store->delivery) {
            throw ValidationException::withMessages(['fulfilment' => __('التوصيل غير متاح في هذا المتجر.')]);
        }
        $ship = $fulfilment === 'delivery' && ! self::customerAddress($data) ? $this->manualDelivery($store, $data, $party, $items, $subtotal, true) : null;
        $zone = $ship['zone'] ?? null;
        $fee = $ship['fee'] ?? 0.0;
        [$pickupBranch, $split] = $fulfilment === 'pickup' && filled($data['pickup_branch_id'] ?? null)
            ? $this->pickupBranch($store, $lines, (int) $data['pickup_branch_id'], (bool) ($data['split'] ?? false))
            : [null, false];
        $total = round($subtotal + ($fee > 0 ? $this->deliveryLine($est, $branchId, $fee)['line_total'] : 0.0), 2);

        // الدفع الآن: عربون للعميل بطريقة أو أكثر على صندوق القناة (فرع بلا محل) أو صندوق بوردية مفتوحة في الفرع
        $payment = in_array($data['payment'] ?? null, ['later', 'now', 'link'], true) ? $data['payment'] : 'later';
        [$payments, $register] = $payment === 'now' ? $this->manualPayments($store, $data['payments'] ?? [], $total) : [[], null];
        if ($payment === 'link' && ! app(LfeenPay::class)->forStaff($store)) {
            throw ValidationException::withMessages(['payment' => __('روابط الدفع غير مفعّلة في هذا المتجر — فعّل LFEEN Pay من إعدادات الدفع.')]);
        }

        return DB::transaction(function () use ($store, $est, $user, $data, $party, $name, $phone, $fulfilment, $ship, $zone, $lines, $stockLines, $subtotal, $fee, $total, $payment, $payments, $register, $pickupBranch, $split) {
            $holds = $store->reserveOn() === 'order';
            if ($holds && $stockLines) {
                OnlineStore::whereKey($store->id)->lockForUpdate()->first();
                $this->assertStock($store, $stockLines);
            }
            $loc = $this->fulfilmentLocation($store, $lines, $pickupBranch);
            Promotions::consume(array_column($lines, 'promotion_id'));
            $party ??= Party::create([
                'establishment_id' => $est->id, 'kind' => 'individual', 'is_customer' => true,
                'name' => $name, 'phone' => $phone, 'notes' => 'من طلبات المتجر',
            ]);
            // العنوان الجديد يُحفظ في دفتر عناوين العميل ليختاره في طلبه القادم
            if ($ship && $ship['new']) {
                app(PartyAddressService::class)->save($party, 'address', $ship['new'] + ['is_default' => ! $party->deliveryAddresses()->exists()]);
            }
            $order = OnlineOrder::create([
                'establishment_id' => $est->id,
                'online_store_id' => $store->id,
                'branch_id' => $loc->branch_id,
                'location_id' => $loc->id,
                'party_id' => $party->id,
                'created_by' => $user->id,
                'number' => DocumentNumber::next($est->id, $store->branch_id, 'online_order', $store->branch->code),
                'holds_stock' => $holds,
                'customer_name' => mb_substr($name, 0, 120),
                'customer_phone' => $phone,
                'fulfilment' => $fulfilment,
                'pickup_split' => $split,
                'address' => $ship ? mb_substr($ship['address'], 0, 500) : null,
                'address_meta' => $ship['meta'] ?? null,
                'lat' => $ship['lat'] ?? null,
                'lng' => $ship['lng'] ?? null,
                'zone_id' => $zone?->id,
                'zone_name' => $zone?->name,
                'eta_minutes' => $zone?->eta_minutes,
                'shipping_carrier_id' => $ship['carrier']?->id ?? null,
                'carrier_name' => ($ship['courier'] ?? null) ? mb_substr($ship['courier']['name'], 0, 80) : ($ship['carrier'] ?? null)?->publicName(),
                'courier_id' => $ship['courier']['id'] ?? null,
                'city' => ($ship['carrier'] ?? null) ? $ship['city'] : null,
                'weight' => $ship['weight'] ?? null,
                'notes' => filled($data['notes'] ?? null) ? mb_substr(trim($data['notes']), 0, 500) : null,
                'subtotal' => $subtotal,
                'delivery_fee' => $fee,
                'total' => $total,
                'status' => $payment === 'link' ? 'pending_payment' : 'new',
                'payment_method' => $payment === 'link' ? 'lfeen_pay' : null,
            ]);
            $this->saveItems($order, $lines, []);
            if ($payments) {
                $deposits = app(PrepaymentService::class);
                foreach ($payments as $p) {
                    $deposits->receiveDeposit($register, $p + ['party_id' => $party->id, 'purpose' => 'طلب إلكتروني '.$order->number], $user);
                }
                $order->update(['deposit_paid' => round(array_sum(array_column($payments, 'amount')), 2)]);
            }
            if ($payment === 'link') {
                app(LfeenPay::class)->create($order->setRelation('store', $store), 'merchant', $user);
            }

            return $order;
        });
    }

    /**
     * دفعات «الدفع الآن» في الطلب اليدوي (نقد، شبكة بجهاز الفرع، تحويل برقمه) وصندوق قبضها: صندوق القناة (فرع بلا محل)
     * أو صندوق بوردية مفتوحة في الفرع. — [payments, register]
     *
     * @throws ValidationException
     */
    private function manualPayments(OnlineStore $store, array $rows, float $total): array
    {
        $payments = [];
        foreach ($rows as $p) {
            if (in_array($p['method'] ?? null, ['cash', 'card', 'transfer'], true) && round((float) ($p['amount'] ?? 0), 2) > 0) {
                if ($p['method'] === 'transfer' && blank($p['reference'] ?? null)) {
                    throw ValidationException::withMessages(['payments' => __('اكتب رقم التحويل.')]);
                }
                $payments[] = array_intersect_key($p, array_flip(['method', 'payment_terminal_id', 'financial_account_id', 'reference'])) + ['amount' => round((float) $p['amount'], 2)];
            }
        }
        $paid = round(array_sum(array_column($payments, 'amount')), 2);
        if (! $payments) {
            throw ValidationException::withMessages(['payments' => __('اكتب مبلغ الدفع.')]);
        }
        if ($paid - $total > 0.004) {
            throw ValidationException::withMessages(['payments' => __('المدفوع :paid أكبر من إجمالي الطلب :total.', ['paid' => number_format($paid, 2), 'total' => number_format($total, 2)])]);
        }
        $register = CashRegister::forOrders($store->branch) ?? CashRegister::with('openSession')->where('branch_id', $store->branch_id)->where('is_active', true)->whereHas('openSession')
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [(int) $store->cash_register_id])->orderBy('id')->first()
            ?? throw ValidationException::withMessages(['payments' => __('لا توجد وردية مفتوحة في :branch لقبض الدفعة — افتح الوردية أو اختر «عند التسليم».', ['branch' => $store->branch->name])]);

        return [$payments, $register];
    }

    /**
     * تأكيد دفع مسودة الطلب اليدوي (TAS-3956): طلب «رابط دفع» ينتظر الدفع يبقى مسودة حتى يُدفع، كمسودة «لم يتم الدفع» في نقطة البيع،
     * ويُكمل دفعه هنا بطريقة أخرى (نقد، شبكة، تحويل) فتُغلق روابطه المفتوحة ويصير «جديدًا» بعربونه، والباقي عند التسليم.
     *
     * @throws ValidationException
     */
    public function payDraft(OnlineOrder $order, User $user, array $rows): OnlineOrder
    {
        $order->loadMissing('store.branch');
        if ($order->status !== 'pending_payment' || ! $order->created_by) {
            throw ValidationException::withMessages(['order' => __('هذا الطلب لا ينتظر الدفع.')]);
        }
        if (OnlinePayment::where('online_order_id', $order->id)->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['payments' => __('دفعة سابقة لهذا الطلب قيد التأكيد. انتظر نتيجتها قبل محاولة أخرى.')]);
        }
        if ($order->awaitsAddress()) {
            throw ValidationException::withMessages(['payments' => __('لم يحدد العميل عنوان التوصيل بعد، فرسوم التوصيل غير معروفة. أرسل له رابط الدفع ليحدده.')]);
        }
        [$payments, $register] = $this->manualPayments($order->store, $rows, (float) $order->total);

        return DB::transaction(function () use ($order, $user, $payments, $register) {
            $o = OnlineOrder::whereKey($order->id)->lockForUpdate()->first();
            if ($o->status !== 'pending_payment') {
                throw ValidationException::withMessages(['order' => __('الطلب الآن «:status» — حدّث الصفحة.', ['status' => __(OnlineOrder::STATUSES[$o->status])])]);
            }
            LfeenPay::closed($o);
            $deposits = app(PrepaymentService::class);
            foreach ($payments as $p) {
                $deposits->receiveDeposit($register, $p + ['party_id' => $o->party_id, 'purpose' => 'طلب إلكتروني '.$o->number], $user);
            }
            $o->update(['status' => 'new', 'payment_method' => null, 'deposit_paid' => round((float) $o->deposit_paid + array_sum(array_column($payments, 'amount')), 2)]);

            return $o;
        });
    }

    /** طلب توصيل برابط دفع يترك فيه الموظف العنوان وطريقة التوصيل للعميل (TAS-4033) */
    public static function customerAddress(array $data): bool
    {
        return ($data['payment'] ?? null) === 'link' && ($data['fulfilment'] ?? null) === 'delivery' && filter_var($data['customer_address'] ?? false, FILTER_VALIDATE_BOOL);
    }

    /** أصناف الطلب المحفوظ بكمياتها بالوحدة الأساسية، لوزن الشحن */
    private static function loadItems(OnlineOrder $order): array
    {
        return $order->items->map(fn ($i) => ['product_id' => (int) $i->product_id, 'quantity' => round((float) $i->quantity * ((float) $i->unit_factor ?: 1), 3)])->all();
    }

    /** طرق التوصيل وأسعارها لعنوان العميل في صفحة الدفع، كما يراها الموظف في «طلب جديد» */
    public function customerDeliveryOptions(OnlineOrder $order, array $address): array
    {
        $order->loadMissing('store.branch', 'store.establishment', 'items', 'party');

        return $this->manualDelivery($order->store, ['new_address' => $address, 'payment' => 'link'], $order->party, self::loadItems($order), (float) $order->subtotal, false);
    }

    /**
     * العميل يحدد عنوانه وطريقة التوصيل من رابط الدفع (TAS-4033): تُحسب الرسوم في الخادم بسعرها الحقيقي (مندوب المتجر بمنطقته،
     * أو شركة شحن مفعّلة تصل إلى مدينته)، ويُحدَّث إجمالي الطلب، ويُحفظ العنوان في دفتر عناوينه. بعدها تظهر طرق الدفع.
     *
     * @throws ValidationException
     */
    public function setCustomerAddress(OnlineOrder $order, array $address, array $choice): OnlineOrder
    {
        $order->loadMissing('store.branch', 'store.establishment', 'items', 'party');
        if (! $order->awaitsAddress()) {
            throw ValidationException::withMessages(['address' => __('عنوان هذا الطلب محدد من قبل.')]);
        }
        if (OnlinePayment::where('online_order_id', $order->id)->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['address' => __('دفعة سابقة لهذا الطلب قيد التأكيد. انتظر نتيجتها قبل محاولة أخرى.')]);
        }
        $store = $order->store;
        // الرسوم من إعداد المتجر وشركاته فقط، فلا يُقبل مبلغ يرسله العميل
        $data = ['new_address' => $address, 'payment' => 'link'] + array_intersect_key($choice, array_flip(['carrier_id', 'courier_id', 'zone_id']));
        $ship = $this->manualDelivery($store, $data, $order->party, self::loadItems($order), (float) $order->subtotal, true);
        if (! ($ship['carrier'] ?? null) && $ship['zone_required']) {
            throw ValidationException::withMessages(['zone_id' => __('اختر منطقة التوصيل.')]);
        }
        $fee = $ship['fee'];
        $total = round((float) $order->subtotal + ($fee > 0 ? $this->deliveryLine($store->establishment, (int) $store->branch_id, $fee)['line_total'] : 0.0), 2);

        return DB::transaction(function () use ($order, $ship, $fee, $total) {
            $o = OnlineOrder::whereKey($order->id)->lockForUpdate()->first();
            if (! $o->awaitsAddress()) {
                throw ValidationException::withMessages(['address' => __('عنوان هذا الطلب محدد من قبل.')]);
            }
            if ($ship['new'] && $order->party) {
                app(PartyAddressService::class)->save($order->party, 'address', $ship['new'] + ['is_default' => ! $order->party->deliveryAddresses()->exists()]);
            }
            $zone = $ship['zone'];
            $o->update([
                'address' => mb_substr($ship['address'], 0, 500), 'address_meta' => $ship['meta'], 'lat' => $ship['lat'], 'lng' => $ship['lng'],
                'zone_id' => $zone?->id, 'zone_name' => $zone?->name, 'eta_minutes' => $zone?->eta_minutes,
                'shipping_carrier_id' => $ship['carrier']?->id, 'courier_id' => $ship['courier']['id'] ?? null,
                'carrier_name' => $ship['courier'] ? mb_substr($ship['courier']['name'], 0, 80) : $ship['carrier']?->publicName(),
                'city' => $ship['carrier'] ? $ship['city'] : null, 'weight' => $ship['weight'],
                'delivery_fee' => $fee, 'total' => $total,
            ]);

            return $o;
        });
    }

    /**
     * أسطر الطلب اليدوي (TAS-3924) بتسعير البيع نفسه، وخصم الطلب موزّعًا على الأسطر، مع فحوص نقطة البيع: السعر النهائي،
     * وأزرار الخصم الظاهرة، وحد خصم المستخدم، وأقل سعر بيع. — [items, lines]
     */
    public function manualLines(OnlineStore $store, User $user, array $data, ?Party $party): array
    {
        // الأسطر كما في نقطة البيع: السعر اليدوي بصلاحية «تعديل سعر البيع»، والخصم مبلغ على السطر
        $canPrice = $user->can('price-override');
        $items = [];
        foreach ($data['items'] ?? [] as $i) {
            if ((int) ($i['product_id'] ?? 0) && (float) ($i['quantity'] ?? 0) > 0) {
                $items[] = ['product_id' => (int) $i['product_id'], 'unit_id' => ($i['unit_id'] ?? null) ? (int) $i['unit_id'] : null, 'quantity' => round((float) $i['quantity'], 3),
                    'price' => $canPrice && isset($i['price']) && $i['price'] !== '' && $i['price'] !== null ? round((float) $i['price'], 4) : null, 'discount' => round(max(0, (float) ($i['discount'] ?? 0)), 2)];
            }
        }
        if (! $items) {
            throw ValidationException::withMessages(['items' => __('أضف صنفًا واحدًا على الأقل.')]);
        }
        if (count($items) > self::MAX_LINES) {
            throw ValidationException::withMessages(['items' => __('الحد :max صنف في الطلب.', ['max' => self::MAX_LINES])]);
        }
        $list = PriceLists::resolve($store->establishment_id, $party, (int) $store->branch_id) ?? PriceLists::forStore($store->establishment_id, (int) $store->branch_id);
        $lines = $this->sales->priceLines($store->establishment, $items, (int) $store->branch_id, $list);
        // خصم الطلب كله: يتوزع على الأسطر التي تقبل الخصم بنسبة صافيها، والباقي من التقريب على آخرها
        $orderDiscount = round(max(0, (float) ($data['order_discount'] ?? 0)), 2);
        if ($orderDiscount > 0) {
            $open = array_keys(array_filter($lines, fn ($l) => ! ($l['product']->no_discount ?? false) && $l['line_total'] > 0));
            $base = array_sum(array_map(fn ($k) => $lines[$k]['line_total'], $open));
            if ($orderDiscount - $base > 0.004) {
                throw ValidationException::withMessages(['order_discount' => __('خصم الطلب أكبر من قيمة الأصناف التي تقبل الخصم.')]);
            }
            $left = $orderDiscount;
            foreach ($open as $n => $k) {
                $share = $n === array_key_last($open) ? $left : round($orderDiscount * $lines[$k]['line_total'] / $base, 2);
                $items[$k]['discount'] = round($items[$k]['discount'] + $share, 2);
                $left = round($left - $share, 2);
            }
            $lines = $this->sales->priceLines($store->establishment, $items, (int) $store->branch_id, $list);
        }
        SaleService::assertNoDiscount($items, $lines);
        SaleService::assertDiscountsShown($store->establishment, $items);
        $limit = PosApprovalService::limit($user);
        $max = collect(PosApprovalService::percents($items, $lines))->max('percent') ?? 0;
        if ($limit !== null && $max > $limit + 0.005) {
            throw ValidationException::withMessages(['items' => __('الخصم :max% أعلى من حدك (:limit%).', ['max' => round($max, 2), 'limit' => round($limit, 2)])]);
        }
        SaleService::assertMinPrices($items, $lines);

        return [$items, $lines];
    }

    /**
     * توصيل الطلب اليدوي (TAS-3956) كما في إتمام الطلب في المتجر: عنوان من دفتر العميل أو عنوان جديد بالخريطة (أو نص للطلبات القديمة)،
     * ثم شركة شحن مفعّلة بسعرها الحقيقي لمدينة العنوان ووزن الطلب، أو مندوب المتجر بمنطقته ورسومها (ويجوز للموظف تعديل رسوم المندوب فقط).
     * $strict = false للمعاينة: لا يرفض الناقص، ويعيد الشركات وأسعارها ليختار منها.
     *
     * @return array{address:string, meta:?array, lat:?float, lng:?float, city:?string, new:?array, carrier:?ShippingCarrier, courier:?array, zone:?OnlineStoreZone, fee:float, weight:?float, carriers:array, couriers:array, own:bool, zone_required:bool}
     */
    public function manualDelivery(OnlineStore $store, array $data, ?Party $party, array $items, float $subtotal, bool $strict): array
    {
        $fail = fn (string $key, string $msg) => $strict ? throw ValidationException::withMessages([$key => $msg]) : null;
        if (! $store->delivery) {
            $fail('fulfilment', __('التوصيل غير متاح في هذا المتجر.'));
        }
        $saved = $new = null;
        if (filled($data['address_id'] ?? null)) {
            $saved = $party?->deliveryAddresses()->where('public_id', $data['address_id'])->first();
            $saved ?? $fail('address_id', __('عنوان التوصيل ليس من عناوين هذا العميل.'));
        } elseif (is_array($data['new_address'] ?? null) && array_filter(array_intersect_key($data['new_address'], array_flip(PartyAddress::FIELDS)), 'filled')) {
            $new = array_intersect_key($data['new_address'], array_flip(PartyAddress::FIELDS));
            $new['label'] = trim((string) ($new['label'] ?? '')) ?: __('المنزل');
            $saved = new PartyAddress($new);
        }
        $address = $saved ? $saved->line() : trim((string) ($data['address'] ?? ''));
        $lat = $saved?->lat ?? (isset($data['lat'], $data['lng']) && abs((float) $data['lat']) <= 90 && abs((float) $data['lng']) <= 180 ? round((float) $data['lat'], 7) : null);
        $lng = $lat === null ? null : ($saved?->lng ?? round((float) $data['lng'], 7));
        if ($address === '' && $lat === null) {
            $fail('address', __('اختر عنوان التوصيل أو أضف عنوانًا جديدًا.'));
        }
        $city = trim((string) ($saved?->city ?: ($data['city'] ?? ''))) ?: null;

        $carriers = $store->carriers();
        $own = $store->ownDelivery();
        $carrier = filled($data['carrier_id'] ?? null) ? $carriers->firstWhere('id', (int) $data['carrier_id']) : null;
        if (filled($data['carrier_id'] ?? null) && ! $carrier) {
            $fail('carrier_id', __('شركة الشحن غير متاحة — اختر غيرها.'));
        }
        if (! $carrier && ! $own) {
            $fail('carrier_id', __('اختر شركة الشحن.'));
        }
        if ($carrier && ! $city) {
            $fail('city', __('اكتب المدينة لشركة الشحن.'));
        }
        if ($carrier && $city && ! $carrier->covers($city)) {
            $fail('carrier_id', __('«:name» لا تصل إلى «:city» — اختر طريقة توصيل أخرى.', ['name' => $carrier->publicName(), 'city' => $city]));
        }
        $zone = ! $carrier && filled($data['zone_id'] ?? null) ? $store->activeZones()->find($data['zone_id']) : null;
        $load = Load::of($items);
        $weight = $carrier?->weightFor($load);
        $manualFee = ! $carrier && isset($data['delivery_fee']) && $data['delivery_fee'] !== '' && $data['delivery_fee'] !== null;
        $zoneRequired = ! $carrier && ! $manualFee && ! $zone && $store->activeZones()->exists();
        $fee = $carrier ? $carrier->rateFor($subtotal, $weight) : ($manualFee ? round(max(0, (float) $data['delivery_fee']), 2) : $store->deliveryFeeFor($subtotal, $zone));
        // المعاينة بلا عنوان أو بلا منطقة مطلوبة: لا رسوم حتى يختار الموظف (TAS-4033)، فلا يزيد المطلوب برسوم افتراضية
        if (! $strict && ! $carrier && ! $manualFee && (($address === '' && $lat === null) || $zoneRequired)) {
            $fee = 0;
        }
        // شركات الشحن بالسعر الفعلي (شحن لفين): خياراتها لمدينة العنوان، والسعر من الخادم لا من المتصفح. الدفع عند التسليم قد يضيف رسومًا
        $couriers = [];
        foreach ($carriers as $c) {
            if (Carriers::live($c) && $city) {
                $couriers[$c->id] = Carriers::quote($c, $city, $load, $subtotal, ($data['payment'] ?? 'later') === 'later');
            }
        }
        $courier = null;
        if ($carrier && Carriers::live($carrier)) {
            $courier = collect($couriers[$carrier->id]['options'] ?? [])->firstWhere('id', (string) ($data['courier_id'] ?? ''));
            $courier ?? $fail('courier_id', $couriers[$carrier->id]['error'] ?? __('اختر شركة الشحن.'));
            $fee = (float) ($courier['fee'] ?? 0);
        }

        return ['address' => $address !== '' ? $address : __('الموقع المحدد على الخريطة'), 'meta' => $saved ? $saved->payload() : null, 'lat' => $lat, 'lng' => $lng, 'city' => $city, 'new' => $new,
            'carrier' => $carrier, 'courier' => $courier, 'zone' => $zone, 'fee' => round($fee, 2), 'weight' => $weight, 'own' => $own, 'couriers' => $couriers,
            'zone_required' => $zoneRequired,
            'carriers' => $carriers->map(fn (ShippingCarrier $c) => ['id' => $c->id, 'code' => $c->code, 'name' => $c->publicName(), 'logo' => Carriers::localLogo($c->code), 'eta' => $c->eta, 'live' => Carriers::live($c),
                'fee' => $c->rateFor($subtotal, $c->weightFor($load)), 'base' => (float) $c->base_fee, 'covers' => $city ? $c->covers($city) : true])->values()->all()];
    }

    /**
     * شحن الطلب بشركته: البوليصة من واجهة الشركة (أو رقمها يكتبه الموظف للشركات بلا ربط)، وملصقها يُحفظ،
     * والطلب يصير «مع شركة الشحن». التحصيل والفاتورة بعد ذلك من نقطة البيع كباقي الطلبات.
     */
    public function ship(OnlineOrder $order, User $user, ?string $awb = null, ?string $service = null): OnlineOrder
    {
        $carrier = $order->carrier ?? throw ValidationException::withMessages(['order' => __('الطلب لا يُشحن عبر شركة.')]);
        if ($order->awb) {
            throw ValidationException::withMessages(['order' => __('للطلب بوليصة رقم :awb.', ['awb' => $order->awb])]);
        }
        if (! in_array($order->status, ['accepted', 'ready'], true)) {
            throw ValidationException::withMessages(['order' => __('اقبل الطلب وجهّزه قبل شحنه.')]);
        }
        $driver = Carriers::driver($carrier)->choose($service ?? $order->courier_id);
        if ($driver->automatic()) {
            try {
                $res = $driver->create($order);
            } catch (ShippingException|ConnectionException $e) {
                throw ValidationException::withMessages(['awb' => $e instanceof ShippingException ? $e->getMessage() : __('تعذّر الاتصال بشركة الشحن — حاول بعد قليل.')]);
            }
        } else {
            $awb = trim((string) $awb);
            if (! preg_match('/^[A-Za-z0-9-]{4,60}$/', $awb)) {
                throw ValidationException::withMessages(['awb' => __('اكتب رقم البوليصة من موقع :name.', ['name' => $carrier->displayName()])]);
            }
            $res = ['awb' => $awb];
        }
        $label = null;
        if (! empty($res['label'])) {
            $label = 'shipping-labels/'.$order->public_id.'.pdf';
            Storage::disk('local')->put($label, $res['label']);
        } elseif (! empty($res['label_url']) && str_starts_with($res['label_url'], 'https://')) {
            $label = $res['label_url'];
        }

        return $this->move($order, ['accepted', 'ready'], 'out_for_delivery', $user, function (OnlineOrder $o) use ($res, $label, $carrier) {
            $o->awb = $res['awb'];
            $o->carrier_service = isset($res['service']) ? mb_substr($res['service'], 0, 80) : null;
            ShipmentSource::fill($o, $carrier, $res);
            $o->shipping_cost = $res['cost'] ?? null;
            $o->label_path = $label;
            $o->shipment_status = 'created';
            $o->shipment_events = [['at' => now()->toIso8601String(), 'text' => Carrier::STATUSES['created']]];
            $o->ready_at ??= now();
            $o->out_at = $o->shipped_at = $o->tracked_at = now();
            if (Carriers::billed($o->carrier)) {
                PlatformTorod::charge($o, (float) ($res['cost'] ?? 0));
            }
        });
    }

    /** أسعار شركات الشحن للطلب لدى المجمِّع (طرود) قبل إنشاء البوليصة */
    public function shippingQuotes(OnlineOrder $order): array
    {
        $carrier = $order->carrier ?? throw ValidationException::withMessages(['order' => __('الطلب لا يُشحن عبر شركة.')]);
        try {
            return Carriers::driver($carrier)->quotes($order) ?? [];
        } catch (ShippingException|ConnectionException $e) {
            throw ValidationException::withMessages(['awb' => $e instanceof ShippingException ? $e->getMessage() : __('تعذّر الاتصال بشركة الشحن — حاول بعد قليل.')]);
        }
    }

    /**
     * إلغاء الشحنة لدى الشركة قبل أن تستلمها: تُحذف البوليصة ويعود الطلب «جاهزًا» لشحنه من جديد (بالشركة نفسها أو غيرها).
     */
    public function cancelShipment(OnlineOrder $order, User $user): OnlineOrder
    {
        $carrier = $order->carrier;
        if (! $carrier || ! $order->awb || $order->status !== 'out_for_delivery') {
            throw ValidationException::withMessages(['order' => __('لا توجد شحنة مفتوحة لهذا الطلب.')]);
        }
        if (! in_array($order->shipment_status, [null, 'created'], true)) {
            throw ValidationException::withMessages(['order' => __('استلمت شركة الشحن الطلب، فلا تُلغى الشحنة من هنا — تواصل معها.')]);
        }
        $driver = Carriers::driver($carrier);
        if (! $driver->cancellable()) {
            throw ValidationException::withMessages(['order' => __('إلغاء الشحنة غير متاح لدى هذه الشركة — ألغها من موقعها.')]);
        }
        try {
            $driver->cancel($order);
        } catch (ShippingException|ConnectionException $e) {
            throw ValidationException::withMessages(['awb' => $e instanceof ShippingException ? $e->getMessage() : __('تعذّر الاتصال بشركة الشحن — حاول بعد قليل.')]);
        }
        // الشركة قد تكتب حالة الإلغاء على الطلب نفسه (مندوب لفين)، فيُمسح ما كتبته لا النسخة القديمة
        $order->refresh();
        $this->clearShipment($order, __('أُلغيت الشحنة :awb', ['awb' => $order->awb]));

        return $this->move($order, ['out_for_delivery'], 'ready', $user, fn (OnlineOrder $o) => $o->out_at = null);
    }

    /**
     * وصلت الشحنة (BUG-4955): الطلب المدفوع في المتجر تصدر فاتورته الآن من صندوق الفرع ويُغلق، والمستحق عند الاستلام
     * يبقى «تم التوصيل» حتى يُحصَّل. ولو لم تُفتح وردية يُكتب السبب في سجل الشحنة ويُعاد المحاولة مع التتبع الدوري.
     */
    public function autoInvoice(OnlineOrder $order): ?Invoice
    {
        $order = $order->fresh(['store', 'branch']);
        if (! $order || $order->status !== 'out_for_delivery' || $order->invoice_id || ! $order->delivered_at || ! $order->settledUpfront()) {
            return null;
        }
        try {
            $register = $this->deliveryRegister($order);
            $by = User::find($order->processed_by) ?? User::where('establishment_id', $order->establishment_id)->where('role', 'owner')->orderBy('id')->firstOrFail();

            return $this->invoice($order, $register, [], $by);
        } catch (\Throwable $e) {
            // لا يُفسد خطأُ الفاتورة تحديثَ الشحنة (إشعار الشركة أو التتبع): يُسجَّل السبب ويُعاد مع التتبع الدوري
            if (! $e instanceof ValidationException) {
                report($e);
            }
            $note = __('لم تصدر الفاتورة آليًا: :reason', ['reason' => $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : __('خطأ غير متوقع')]);
            if ((collect($order->shipment_events ?? [])->last()['text'] ?? null) !== $note) {
                $order->forceFill(['shipment_events' => [...($order->shipment_events ?? []), ['at' => now()->toIso8601String(), 'text' => $note]]])->saveQuietly();
            }

            return null;
        }
    }

    /**
     * طلب المنتجات الرقمية المدفوع والمسلَّم كله (BUG-5113): لا تجهيز ينتظره، فيكتمل بفاتورته آليًا من صندوق الفرع
     * ذي الوردية المفتوحة. وإن لم تُفتح وردية يبقى «جديدًا» ليفوتره المتجر، والعميل يراه مسلَّمًا في الحالتين
     */
    public function digitalInvoice(OnlineOrder $order): ?Invoice
    {
        $order = $order->fresh(['store', 'branch', 'items.product']);
        if (! $order || $order->status !== 'new' || $order->invoice_id || ! $order->settledUpfront() || ! $order->digitalDelivered()) {
            return null;
        }
        try {
            $by = User::find($order->processed_by) ?? User::where('establishment_id', $order->establishment_id)->where('role', 'owner')->orderBy('id')->firstOrFail();

            return $this->invoice($order, $this->deliveryRegister($order), [], $by);
        } catch (\Throwable $e) {
            if (! $e instanceof ValidationException) {
                report($e);
            }

            return null;
        }
    }

    /** أُعيدت الشحنة إلى المتجر (BUG-4955): لا فاتورة، ويعود الطلب «جاهزًا» لشحنه من جديد. أجرة الشحنة المرتجعة لا تُسترد */
    public function shipmentReturned(OnlineOrder $order): void
    {
        $order = $order->fresh('carrier');
        if (! $order || $order->status !== 'out_for_delivery' || $order->invoice_id || $order->delivered_at || $order->shipment_status !== 'returned') {
            return;
        }
        $this->clearShipment($order, __('أُعيدت الشحنة :awb إلى المتجر', ['awb' => $order->awb]), false);
        $this->move($order, ['out_for_delivery'], 'ready', null, fn (OnlineOrder $o) => $o->out_at = null);
    }

    private function clearShipment(OnlineOrder $order, string $note, bool $refund = true): void
    {
        if ($refund && Carriers::billed($order->carrier)) {
            PlatformTorod::refund($order);
        }
        if ($order->label_path && ! str_starts_with($order->label_path, 'https://')) {
            Storage::disk('local')->delete($order->label_path);
        }
        $order->forceFill([
            'awb' => null, 'carrier_ref' => null, 'carrier_service' => null, 'shipping_company' => null, 'shipping_provider' => null, 'shipping_cost' => null, 'provider_cost' => null, 'label_path' => null, 'shipment_status' => null, 'shipped_at' => null, 'picked_at' => null,
            'shipment_events' => [...($order->shipment_events ?? []), ['at' => now()->toIso8601String(), 'text' => $note]],
        ])->save();
    }

    /** تحديث حالة الشحنة: من واجهة الشركة، أو يدويًا ($status) للشركات بلا ربط */
    public function track(OnlineOrder $order, ?string $status = null): OnlineOrder
    {
        $carrier = $order->carrier;
        if (! $carrier || ! $order->awb) {
            throw ValidationException::withMessages(['order' => __('لا توجد شحنة لهذا الطلب.')]);
        }
        $driver = Carriers::driver($carrier);
        if ($status !== null || ! $driver->automatic()) {
            if (! isset(Carrier::STATUSES[(string) $status])) {
                throw ValidationException::withMessages(['status' => __('اختر حالة الشحنة.')]);
            }
            $res = ['status' => $status, 'events' => [...($order->shipment_events ?? []), ['at' => now()->toIso8601String(), 'text' => Carrier::STATUSES[$status]]]];
        } else {
            try {
                $res = $driver->track($order->awb);
            } catch (ShippingException|ConnectionException $e) {
                $order->forceFill(['tracked_at' => now()])->save();
                throw ValidationException::withMessages(['awb' => $e instanceof ShippingException ? $e->getMessage() : __('تعذّر الاتصال بشركة الشحن — حاول بعد قليل.')]);
            }
        }
        $order->forceFill([
            'shipment_status' => $res['status'] ?? $order->shipment_status,
            'shipment_events' => $res['events'] ?: $order->shipment_events,
            'tracked_at' => now(),
        ])->save();

        return $order;
    }

    public function accept(OnlineOrder $order, User $user): OnlineOrder
    {
        $order = $this->move($order, ['new'], 'accepted', $user, function (OnlineOrder $o) use ($user) {
            $this->assertStock($o->store, $this->orderLines($o), $o->id, $o->location_id);
            $o->accepted_at = now();
            app(RestaurantOrders::class)->fromOnline($o, $user); // فرع مطعم: يصل المطبخ عند القبول
        });
        OrderUpdates::notify($order, 'accepted'); // رسالة الحالة للعميل إن فعّلها التاجر (TAS-3280)

        return $order;
    }

    public function ready(OnlineOrder $order, User $user): OnlineOrder
    {
        $order = $this->move($order, ['new', 'accepted'], 'ready', $user, function (OnlineOrder $o) use ($user) {
            // التجهيز فعلي: الكمية لازم تكون في موقع الطلب نفسه (لا يكفي مجموع الفروع)
            if ($o->status === 'new' || $o->store->pooledStock()) {
                $this->assertStock($o->store, $this->orderLines($o), $o->id, $o->location_id, true);
            }
            if ($o->status === 'new') {
                $o->accepted_at = now();
                app(RestaurantOrders::class)->fromOnline($o, $user);
            }
            $o->ready_at = now();
        });
        OrderUpdates::notify($order, 'ready');

        return $order;
    }

    public function dispatch(OnlineOrder $order, User $user, ?int $driverId = null): OnlineOrder
    {
        if ($order->fulfilment !== 'delivery') {
            throw ValidationException::withMessages(['order' => __('الطلب للاستلام من الفرع، ولا يشمل التوصيل.')]);
        }
        if ($order->shipping_carrier_id) {
            throw ValidationException::withMessages(['order' => __('الطلب يُشحن عبر :name — أنشئ البوليصة.', ['name' => $order->carrier_name])]);
        }
        $driver = $driverId ? $this->driver($order, $driverId) : null;

        $order = $this->move($order, ['accepted', 'ready'], 'out_for_delivery', $user, function (OnlineOrder $o) use ($driver) {
            $o->ready_at ??= now();
            $o->out_at = now();
            if ($driver) {
                $o->driver_id = $driver->id;
                $o->assigned_at = now();
            }
        });
        if ($driver) {
            $this->notifyDriver($order, $driver, $user);
        }
        OrderUpdates::notify($order, 'out_for_delivery');

        return $order;
    }

    /** تعيين/تغيير المندوب قبل التسليم (أو قبل الخروج) */
    public function assign(OnlineOrder $order, User $user, int $driverId): OnlineOrder
    {
        if ($order->fulfilment !== 'delivery') {
            throw ValidationException::withMessages(['order' => __('الطلب للاستلام من الفرع، ولا يشمل التوصيل.')]);
        }
        $driver = $this->driver($order, $driverId);
        $order = $this->move($order, ['new', 'accepted', 'ready', 'out_for_delivery'], null, $user, function (OnlineOrder $o) use ($driver) {
            $o->driver_id = $driver->id;
            $o->assigned_at = now();
        });
        $this->notifyDriver($order, $driver, $user);

        return $order;
    }

    /** موظفو فرع الطلب اللي لهم صلاحية التوصيل */
    public static function drivers(int $establishmentId, int $branchId)
    {
        return User::where('establishment_id', $establishmentId)->where('is_active', true)->with('roleModel')->orderBy('name')->get()
            ->filter(fn (User $u) => ! $u->isOwner() && $u->hasPermission('deliver') && $u->canAccessBranch($branchId))->values();
    }

    /**
     * التسليم: فاتورة الطلب تصدر الآن (وقت التوريد) — النقد يدخل عهدة المندوب (ما يمس درج الكاشير)،
     * والشبكة على جهاز الفرع (المتنقل) مباشرة. اللي سلّم = المندوب نفسه أو موظف بيع في الفرع نيابةً عنه.
     */
    public function deliver(OnlineOrder $order, User $user, string $method, ?int $terminalId = null): Invoice
    {
        if ($order->settledUpfront()) {
            $method = 'online'; // دفعه العميل في المتجر (إلكترونيًا أو من رصيده): لا تحصيل عند التسليم
        } elseif (! in_array($method, ['cash', 'card'], true)) {
            throw ValidationException::withMessages(['method' => __('طريقة التحصيل نقد أو شبكة.')]);
        }
        if ($order->status !== 'out_for_delivery') {
            throw ValidationException::withMessages(['order' => __('الطلب الآن «:status» — حدّث الصفحة.', ['status' => __(OnlineOrder::STATUSES[$order->status])])]);
        }
        $driver = $order->driver_id ? User::find($order->driver_id) : null;
        if (! $driver) {
            throw ValidationException::withMessages(['order' => __('عيّن مندوبًا للطلب أولًا.')]);
        }
        $register = $this->deliveryRegister($order);
        $payment = ['method' => $method, 'amount' => $order->dueOnDelivery()]; // بعد العربون أو الرصيد: الباقي فقط
        if ($method === 'card') {
            $payment['payment_terminal_id'] = $terminalId ?: throw ValidationException::withMessages(['payment_terminal_id' => __('اختر جهاز الشبكة.')]);
        }

        return DB::transaction(function () use ($order, $register, $payment, $method, $driver, $user) {
            $custody = $method === 'cash' ? self::custodyAccount($driver, (int) $order->branch_id) : null;
            $invoice = $this->invoice($order, $register, [$payment], $driver, $custody ? ['custody_account_id' => $custody->id] : []);
            OnlineOrder::whereKey($order->id)->update(['delivered_at' => now(), 'collected_method' => $method === 'online' ? null : $method, 'collected_amount' => $method === 'online' ? 0 : $invoice->total,
                'processed_by' => $user->id]);
            DeliveryReceipts::auto($invoice, 'courier'); // يوقّع العميل عند المندوب إن فُعّل (TAS-2757)

            return $invoice;
        });
    }

    /**
     * استلام العهدة: الكاشير يستلم نقد طلبات مختارة وتحصيلات عملاء من المندوب/المحصّل ← سند تحويل من حساب عهدته
     * لنقدية الصندوق (يدخل في الوردية المفتوحة)، والطلبات والتحصيلات تتعلّم «مسوّاة».
     *
     * @param  list<int>  $orderIds
     * @param  list<int>  $paymentIds  حركات customer_payment النقدية على حساب عهدته
     */
    public function settle(User $driver, CashRegister $register, array $orderIds, User $user, array $paymentIds = []): AccountTransfer
    {
        $register->loadMissing('openSession');
        if (! $register->is_channel && ! $register->openSession) { // صندوق القناة (فرع بلا محل) بلا وردية: النقد إلى نقدية الفرع
            throw ValidationException::withMessages(['cash_register_id' => __('افتح وردية على الصندوق أولًا.')]);
        }

        return DB::transaction(function () use ($driver, $register, $orderIds, $paymentIds, $user) {
            $account = FinancialAccount::where('custodian_id', $driver->id)->where('establishment_id', $user->establishment_id)->firstOrFail();
            $orders = OnlineOrder::where('driver_id', $driver->id)->where('establishment_id', $user->establishment_id)->whereIn('id', $orderIds)
                ->where('collected_method', 'cash')->whereNull('driver_settlement_id')->lockForUpdate()->get();
            $payments = CashMovement::where('financial_account_id', $account->id)->whereIn('id', $paymentIds)
                ->where('category', 'customer_payment')->active()->where('direction', 'in')->whereNull('custody_transfer_id')->lockForUpdate()->get();
            if ($orders->isEmpty() && $payments->isEmpty() || $orders->count() !== count(array_unique($orderIds)) || $payments->count() !== count(array_unique($paymentIds))) {
                throw ValidationException::withMessages(['orders' => __('اختر طلبات أو تحصيلات نقدية لم تُسلَّم للصندوق بعد.')]);
            }
            $amount = round((float) $orders->sum('collected_amount') + (float) $payments->sum('amount'), 2);
            $docs = $orders->pluck('number')->merge($payments->map(fn ($m) => 'تحصيل '.($m->party?->name ?? '#'.$m->id)));
            $transfer = app(AccountTransferService::class)->create([
                'from_account_id' => $account->id, 'to_account_id' => $register->cash_account_id, 'amount' => $amount,
                'reference' => 'عهدة '.$driver->name,
                'notes' => 'تسليم عهدة '.$driver->name.': '.$docs->join('، '),
            ], $user);
            OnlineOrder::whereIn('id', $orders->pluck('id'))->update(['driver_settlement_id' => $transfer->id, 'settled_at' => now()]);
            CashMovement::whereIn('id', $payments->pluck('id'))->update(['custody_transfer_id' => $transfer->id]);

            return $transfer;
        });
    }

    /** حساب العهدة النقدية لموظف (مندوب أو محصّل؛ ينشأ أول مرة تحت النقدية) */
    public static function custodyAccount(User $driver, int $branchId): FinancialAccount
    {
        // قفل صف الموظف: عمليتان متزامنتان (تحصيلان أو توصيلان) لا تُنشئان له حسابَي عهدة
        return DB::transaction(function () use ($driver, $branchId) {
            User::whereKey($driver->id)->lockForUpdate()->value('id');

            return FinancialAccount::firstOrCreate(['establishment_id' => $driver->establishment_id, 'custodian_id' => $driver->id],
                ['type' => 'cash', 'name' => 'عهدة نقدية — '.$driver->name, 'branch_id' => $branchId, 'is_active' => true]);
        });
    }

    /**
     * تسليم طلب فرع بلا محل (TAS-3923): فاتورته على صندوق القناة من صفحة الطلب، بلا نقطة بيع ولا وردية. المدفوع في المتجر
     * يُرحَّل إلى حساب بوابته، والباقي عند الاستلام نقدًا في نقدية الفرع أو تحويلًا إلى حسابه البنكي.
     */
    public function complete(OnlineOrder $order, User $user, ?string $method = null, ?int $accountId = null, ?string $reference = null): Invoice
    {
        $order->loadMissing('branch');
        $register = CashRegister::forOrders($order->branch)
            ?? throw ValidationException::withMessages(['order' => __('حصّل الطلب من نقطة البيع في :branch.', ['branch' => $order->branch->name])]);
        $due = $order->dueOnDelivery();
        if ($due > 0 && ! $method) {
            throw ValidationException::withMessages(['method' => __('اختر طريقة تحصيل الباقي.')]);
        }
        $payments = $due > 0 ? [['method' => $method, 'amount' => $due] + ($method === 'transfer' ? ['financial_account_id' => $accountId, 'reference' => $reference] : [])] : [];

        return $this->invoice($order, $register, $payments, $user);
    }

    /** صندوق فواتير الطلب: صندوق القناة لفرع بلا محل (TAS-3923)، وإلا صندوق المتجر لو وردّيته مفتوحة، وإلا أول صندوق مفتوح في الفرع */
    private function deliveryRegister(OnlineOrder $order): CashRegister
    {
        if ($channel = CashRegister::forOrders($order->branch)) {
            return $channel;
        }
        $store = $order->store;
        $registers = CashRegister::with('openSession', 'branch')->where('branch_id', $order->branch_id)->where('is_active', true)->orderBy('id')->get();
        $register = $registers->firstWhere('id', $store->cash_register_id);
        $register = $register?->openSession ? $register : $registers->first(fn ($r) => $r->openSession);

        return $register ?? throw ValidationException::withMessages(['order' => __('لا توجد وردية مفتوحة في :branch لإصدار الفاتورة — اطلب من الكاشير فتح الوردية.', ['branch' => $order->branch->name])]);
    }

    private function driver(OnlineOrder $order, int $driverId): User
    {
        return self::drivers($order->establishment_id, (int) $order->branch_id)->firstWhere('id', $driverId)
            ?? throw ValidationException::withMessages(['driver_id' => __('يجب أن يكون المندوب موظفًا في الفرع ولديه صلاحية التوصيل.')]);
    }

    private function notifyDriver(OnlineOrder $order, User $driver, User $by): void
    {
        StaffUpdate::send($driver, $by, new StaffUpdate('delivery', 'توصيل جديد '.$order->number,
            $order->customer_name.($order->zone_name ? ' — '.$order->zone_name : '').' · حصّل '.number_format($order->dueOnDelivery(), 2).' '.\App\Support\Currency::text($order->store?->establishment?->currency), 'online_order', $order->id, 'warn'));
    }

    public function cancel(OnlineOrder $order, string $reason, ?User $user = null, bool $external = false): OnlineOrder
    {
        // العميل يلغي قبل أن يبدأ التجهيز فقط، أما الإلغاء من المتجر الخارجي (زد/سلة) فيسري على أي طلب لم يُفوتر
        $from = $user || $external ? ['new', 'preorder', 'accepted', 'ready', 'out_for_delivery'] : ['new', 'preorder', 'pending_payment'];
        // طلب LFEEN Pay ينتظر دافعه يلغيه التاجر أيضًا، ومعه رابطه (مراجعة TAS-2824)، إلا أثناء تأكيد دفعة بدأها الدافع
        if ($user && $order->status === 'pending_payment' && $order->payRequests()->exists()) {
            if (OnlinePayment::where('online_order_id', $order->id)->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['order' => __('دفعة لهذا الطلب قيد التأكيد الآن. انتظر نتيجتها ثم ألغِ الطلب إن لزم.')]);
            }
            $from[] = 'pending_payment';
        }
        // الطلب الذي لم يُدفع بعد ليس التزامًا على المتجر، فيلغيه العميل أيًّا كانت السياسة
        if (! $user && ! $external && $order->status !== 'pending_payment' && ! $order->store->customer_cancel_order) {
            throw ValidationException::withMessages(['order' => __('سياسة المتجر لا تسمح بإلغاء الطلب من هنا — تواصل مع المتجر.')]);
        }
        if (! $user && ! $external && DigitalDelivery::where('online_order_id', $order->id)->whereNull('revoked_at')->exists()) {
            throw ValidationException::withMessages(['order' => __('سُلِّمت المنتجات الرقمية في هذا الطلب، فلا يُلغى من المتجر — تواصل مع المتجر.')]);
        }

        $order = $this->move($order, $from, 'cancelled', $user, function (OnlineOrder $o) use ($reason, $user) {
            Promotions::release($o->items()->pluck('promotion_id')->all());
            Vehicles::release($o);
            app(RestaurantOrders::class)->cancelOnline($o, $user, $reason);
            app(DigitalGoods::class)->cancelOrder($o, $user);
            $o->cancel_reason = $reason;
            $o->cancelled_by = $user ? 'store' : 'customer';
            $o->cancelled_at = now();
            if ($user) { // من ألغى ولماذا في الخط الزمني (TAS-3928)
                OrderEvent::log($o, 'cancelled', $user, $reason);
            }
            LfeenPay::closed($o);
        });
        // شحنة لم تستلمها الشركة بعد تُلغى لديها آليًا (طرود)؛ إن تعذّر يبقى ظاهرًا للتاجر
        if ($order->awb && $order->carrier && in_array($order->shipment_status, [null, 'created'], true) && ($driver = Carriers::driver($order->carrier))->cancellable()) {
            try {
                $driver->cancel($order);
                $this->clearShipment($order, __('أُلغيت الشحنة :awb', ['awb' => $order->awb]));
            } catch (ShippingException|ConnectionException) {
                $order->forceFill(['notes' => trim(($order->notes ? $order->notes.' — ' : '').'تعذّر إلغاء الشحنة لدى شركة الشحن، ألغها من لوحتها.')])->save();
            }
        }
        // المدفوع إلكترونيًا يُسترد آليًا من المزود (TAS-2771)؛ إن تعذّر يبقى ظاهرًا للتاجر ليسترده يدويًا
        if ($order->paid_online && $order->online_payment_id && ! app(StorePayments::class)->refundOrder($order, 'إلغاء الطلب '.$order->number.': '.$reason)) {
            $order->forceFill(['notes' => trim(($order->notes ? $order->notes.' — ' : '').'تعذّر استرداد المبلغ آليًا، استرده من لوحة المزود.')])->save();
        }

        return $order;
    }

    /**
     * إلغاء بعض المنتجات من الطلب (TAS-2783): العميل يلغي سطورًا أو جزءًا من كمياتها ما دام الطلب «جديدًا» لم يبدأ تجهيزه.
     * يُعاد تسعير الباقي بأسعار وعروض وقت الطلب نفسه (وكود الخصم)، ثم الحد الأدنى ورسوم التوصيل، ولا يرتفع الإجمالي أبدًا،
     * ويُسترد الفرق آليًا إن كان مدفوعًا إلكترونيًا. $cancel = [رقم السطر => الكمية الملغاة].
     *
     * @return array{order: OnlineOrder, refund: float, refunded: bool}
     */
    public function removeItems(OnlineOrder $order, array $cancel): array
    {
        [$order, $refund, $reason] = DB::transaction(function () use ($order, $cancel) {
            $o = OnlineOrder::with('items', 'store.establishment', 'store.branch', 'party')->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($o->status !== 'new' || $o->invoice_id) {
                throw ValidationException::withMessages(['items' => __('بدأ الفرع تجهيز طلبك — للتعديل تواصل مع الفرع.')]);
            }
            if ($o->source) {
                throw ValidationException::withMessages(['items' => __('عدّل الطلب من المتجر الذي طلبت منه.')]);
            }
            if (! $o->store->customer_cancel_items) {
                throw ValidationException::withMessages(['items' => __('سياسة المتجر لا تسمح بإلغاء بعض المنتجات — تواصل مع المتجر.')]);
            }
            $delivered = DigitalDelivery::where('online_order_id', $o->id)->whereNull('revoked_at')->pluck('product_id')->all();
            $keep = $removed = [];
            foreach ($o->items as $i) {
                $c = min((float) $i->quantity, round(max(0, (float) ($cancel[$i->id] ?? 0)), 3));
                if ($c > 0) {
                    if (in_array($i->product_id, $delivered, true)) {
                        throw ValidationException::withMessages(['items' => __('سُلِّم «:name» رقميًا، فلا يُلغى.', ['name' => $i->name])]);
                    }
                    $removed[] = ['name' => $i->name, 'product_id' => $i->product_id, 'quantity' => $c, 'amount' => round((float) $i->line_total * $c / (float) $i->quantity, 2), 'at' => now()->toIso8601String()];
                }
                if (($left = round((float) $i->quantity - $c, 3)) > 0) {
                    $keep[] = ['product_id' => $i->product_id, 'unit_id' => $i->product_unit_id, 'quantity' => $left, 'note' => $i->note] + ($i->modifiers || $i->form ? ['modifier_lines' => $i->modifiers ?? [], 'form_snapshot' => $i->form] : []);
                }
            }
            if (! $removed) {
                throw ValidationException::withMessages(['items' => __('اختر منتجًا واحدًا على الأقل لإلغائه.')]);
            }
            if (! $keep) {
                throw ValidationException::withMessages(['items' => __('لإلغاء كل المنتجات ألغِ الطلب كله.')]);
            }

            $store = $o->store;
            $est = $store->establishment;
            $branch = (int) $store->branch_id;
            $lines = $this->sales->priceLines($est, $keep, $branch, PriceLists::resolve($est->id, $o->party, $branch) ?? PriceLists::forStore($est->id, $branch), $o->created_at, $o->promo_code);
            $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);
            $zone = $o->zone_id ? OnlineStoreZone::find($o->zone_id) : null;
            $min = $store->minOrderFor($zone);
            if ($subtotal + 0.004 < $min) {
                throw ValidationException::withMessages(['items' => __('بعد الإلغاء يقل طلبك عن الحد الأدنى (:min) — أبقِ منتجات أكثر أو ألغِ الطلب كله.', ['min' => number_format($min, 2)])]);
            }
            $carrier = $o->shipping_carrier_id ? ShippingCarrier::find($o->shipping_carrier_id) : null;
            $weight = $carrier?->weightFor(Load::of($keep));
            $fee = $o->fulfilment === 'delivery' ? ($carrier ? $carrier->rateFor($subtotal, $weight) : $store->deliveryFeeFor($subtotal, $zone)) : 0.0;
            if ($carrier && Carriers::live($carrier)) {
                $fee = (float) $o->delivery_fee; // سعر شركة الشحن المختارة عند الطلب
            }
            $total = round($subtotal + ($fee > 0 ? $this->deliveryLine($est, $branch, $fee)['line_total'] : 0.0), 2);
            if ($total > (float) $o->total + 0.004) {
                throw ValidationException::withMessages(['items' => __('بعد الإلغاء يزيد إجمالي طلبك (تغيّر العرض أو رسوم التوصيل) — للتعديل تواصل مع المتجر.')]);
            }

            // العروض: يُعاد ما لم يعد مستخدمًا، ويُحجز الجديد إن ظهر
            $was = array_filter($o->items->pluck('promotion_id')->all());
            $now = array_filter(array_column($lines, 'promotion_id'));
            Promotions::release(array_diff($was, $now));
            Promotions::consume(array_diff($now, $was));

            $o->items()->delete();
            $this->saveItems($o, $lines, array_column($keep, 'note'));
            $refund = round((float) $o->total - $total, 2);
            $o->forceFill([
                'subtotal' => $subtotal, 'delivery_fee' => $fee, 'total' => $total, 'weight' => $weight ?? $o->weight,
                'promo_code' => $now ? $o->promo_code : null,
                'removed_items' => [...($o->removed_items ?? []), ...$removed],
            ])->save();

            return [$o, $refund, 'تعديل الطلب '.$o->number.': ألغى العميل '.implode('، ', array_column($removed, 'name'))];
        });

        $refunded = true;
        if ($refund > 0 && $order->paid_online && $order->online_payment_id && ! ($refunded = app(StorePayments::class)->refundPart($order, $refund, $reason))) {
            $order->forceFill(['notes' => trim(($order->notes ? $order->notes.' — ' : '').'تعذّر استرداد '.number_format($refund, 2).' آليًا بعد إلغاء العميل بعض المنتجات، استرده من لوحة المزود.')])->save();
        }

        \App\Marketing\ServerEvents::refunded($order, $refund); // استرداد جزئي لأدوات التسويق (TAS-4162)

        return ['order' => $order->load('items'), 'refund' => $refund, 'refunded' => $refunded];
    }

    /** التسليم: فاتورة من صندوق الفرع بنفس بنود الطلب وأسعاره + رسوم التوصيل، والطلب يكتمل */
    public function invoice(OnlineOrder $order, CashRegister $register, array $payments, User $cashier, array $overrides = []): Invoice
    {
        if ((int) $register->branch_id !== (int) $order->branch_id) {
            throw ValidationException::withMessages(['cash_register_id' => __('الطلب يُفوتر من صندوق في فرعه.')]);
        }

        return DB::transaction(function () use ($order, $register, $payments, $cashier, $overrides) {
            $locked = OnlineOrder::with('items', 'store', 'branch.establishment')->whereKey($order->id)->lockForUpdate()->first();
            if (! in_array($locked->status, ['new', ...OnlineOrder::HOLDING], true) || $locked->invoice_id) {
                throw ValidationException::withMessages(['order' => __('الطلب :status — لا يمكن إصدار فاتورته.', ['status' => __(OnlineOrder::STATUSES[$locked->status])])]);
            }
            if ($locked->awaitsShipment()) {
                throw ValidationException::withMessages(['order' => __('تصدر فاتورة الطلب المشحون بعد تسليم الشحنة للعميل.')]);
            }
            // أرقام الهيكل المحجوزة بعربون (TAS-2931) هي المباعة ما لم يختر الكاشير غيرها
            $overrides['serials'] = ($overrides['serials'] ?? []) + Vehicles::reservedSerials($locked);
            $items = array_map(fn ($i) => isset($overrides['serials'][$i['product_id']]) ? $i + ['serials' => $overrides['serials'][$i['product_id']]] : $i, $locked->saleItems());
            if ((float) $locked->delivery_fee > 0) {
                $items[] = ['product_id' => self::deliveryProduct($locked->establishment_id)->id, 'quantity' => 1, 'price' => (float) $locked->delivery_fee];
            }
            // الرصيد المدفوع مسبقًا المحجوز عند الطلب (TAS-3372): دفعة بطاقة تُخصم بقيدها على التزام 2109
            $balance = (float) $locked->balance_used > 0 && $locked->gift_card_id ? [['method' => 'gift_card', 'amount' => (float) $locked->balance_used, 'gift_card_id' => $locked->gift_card_id]] : [];
            // ما دفعه العميل عند الطلب اليدوي (TAS-3924): عربونه يُخصم من الفاتورة
            if ((float) $locked->deposit_paid > 0 && $locked->party_id) {
                $balance[] = ['method' => 'deposit', 'amount' => (float) $locked->deposit_paid];
            }
            if (($online = StorePayments::invoicePayment($locked)) || $balance) {
                // دفعه العميل في المتجر (TAS-2771): على الحساب الوسيط لمدفوعات المنصة أو مستحقات المزود حتى يُحوَّل
                // والعربون (TAS-2878): الباقي بما حصّله الكاشير أو المندوب. والدفعة «online» من الشاشة تحل محلها الدفعات الفعلية
                $upfront = [...($online ? [$online] : []), ...$balance];
                $payments = $locked->dueOnDelivery() > 0 ? [...$upfront, ...array_values(array_filter($payments, fn ($p) => ($p['method'] ?? null) !== 'online'))] : $upfront;
            } elseif ($locked->paid_online && ($account = StoreIntegration::where('establishment_id', $locked->establishment_id)->where('provider', $locked->source)->value('settlement_account_id'))) {
                // دفعه العميل في المتجر الخارجي: المبلغ مستحق على المتجر (زد/سلة) حتى يحوّله
                $payments = [['method' => 'transfer', 'amount' => (float) $locked->total, 'financial_account_id' => $account, 'reference' => StoreIntegration::PROVIDERS[$locked->source].' '.$locked->external_number]];
            }
            $invoice = $this->sales->create($register, [
                'party_id' => $overrides['party_id'] ?? $locked->party_id,
                'type' => $overrides['type'] ?? 'simplified',
                'location_id' => $locked->location_id,
                'items' => $items,
                'payments' => $payments,
                'notes' => trim('طلب إلكتروني '.$locked->number.($locked->fulfilment === 'delivery' ? ' — توصيل'.($locked->zone_name ? ' ('.$locked->zone_name.')' : '').': '.$locked->address : ($locked->fulfilment === 'digital' ? ' — تسليم رقمي' : ' — استلام من الفرع')).($locked->notes ? ' — '.$locked->notes : '')),
            ], $cashier, ['online_order_id' => $locked->id] + array_filter(['influencer_id' => $locked->influencer_id]) + array_intersect_key($overrides, ['custody_account_id' => 1]));

            if ($locked->fulfilment === 'digital') {
                // ما سلّمته الفاتورة لطلب جُهِّز بعد الدفع (BUG-5113) يُرسل بالطريقة التي اختارها العميل
                app(DigitalGoods::class)->mailOrder($locked, DigitalDelivery::with('product')->where('invoice_id', $invoice->id)->get());
            }
            $locked->update(['status' => 'completed', 'invoice_id' => $invoice->id, 'completed_at' => now(), 'processed_by' => $cashier->id,
                'accepted_at' => $locked->accepted_at ?? now()]);
            app(RestaurantOrders::class)->closeOnline($locked, $invoice, $cashier);
            app(Referrals::class)->reward($locked, $cashier); // مكافأة المحيل عند الاكتمال لا عند الطلب
            app(StorePayments::class)->released($locked);
            Alerts::forget($cashier);

            return $invoice;
        });
    }

    /**
     * طلب من متجر خارجي (زد/سلة) كما بيع هناك: أسعار المتجر الخارجي، بلا شرط مخزون ولا حد أدنى (البيع تم)،
     * ويحجز الكمية في موقع المتجر حتى يُفوتر أو يُلغى.
     *
     * @param  array  $o  طلب المزود الموحد (StoreProvider::order)
     * @param  list<array{product: Product, quantity: float, price: float}>  $mapped
     */
    public function placeExternal(OnlineStore $store, string $source, array $o, array $mapped, array $unmapped = []): OnlineOrder
    {
        $store->loadMissing('establishment', 'branch');
        $est = $store->establishment;
        $items = array_map(function ($m) use ($est) {
            $price = $m['price'];
            if (! $est->prices_include_vat) {
                $price = round($price / (1 + Tax::forSale($m['product'], $est)['vat_rate'] / 100), 4);
            }

            return ['product_id' => $m['product']->id, 'quantity' => $m['quantity'], 'price' => $price];
        }, $mapped);
        $lines = $this->sales->priceLines($est, $items, (int) $store->branch_id);
        $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);
        $fee = $o['shipping'] > 0 ? ($est->prices_include_vat ? $o['shipping'] : round($o['shipping'] / (1 + Tax::forSale(self::deliveryProduct($est->id), $est)['vat_rate'] / 100), 4)) : 0.0;
        $feeTotal = $fee > 0 ? $this->deliveryLine($est, (int) $store->branch_id, $fee)['line_total'] : 0.0;
        $phone = self::phone($o['customer_phone']) ?? (substr(preg_replace('/\D+/', '', $o['customer_phone']), 0, 20) ?: '-');
        $label = StoreIntegration::PROVIDERS[$source] ?? $source;
        $notes = collect([$label.' #'.$o['number'], $unmapped ? 'أصناف بلا SKU مطابق: '.implode('، ', $unmapped) : null])->filter()->implode(' — ');

        return DB::transaction(function () use ($store, $est, $source, $o, $lines, $subtotal, $fee, $feeTotal, $phone, $notes) {
            $loc = $this->fulfilmentLocation($store, $lines);
            $party = $phone !== '-' ? Party::where('establishment_id', $est->id)->where('is_customer', true)->where('phone', $phone)->first() : null;
            $party ??= $phone !== '-' ? Party::create([
                'establishment_id' => $est->id, 'kind' => 'individual', 'is_customer' => true,
                'name' => trim($o['customer_name']), 'phone' => $phone, 'notes' => 'من '.(StoreIntegration::PROVIDERS[$source] ?? $source),
            ]) : null;
            $order = OnlineOrder::create([
                'establishment_id' => $est->id,
                'online_store_id' => $store->id,
                'source' => $source,
                'external_id' => $o['id'],
                'external_number' => mb_substr($o['number'], 0, 40),
                'branch_id' => $loc->branch_id,
                'location_id' => $loc->id,
                'party_id' => $party?->id,
                'number' => DocumentNumber::next($est->id, $store->branch_id, 'online_order', $store->branch->code),
                'customer_name' => mb_substr(trim($o['customer_name']), 0, 120),
                'customer_phone' => $phone,
                'fulfilment' => $o['delivery'] ? 'delivery' : 'pickup',
                'address' => $o['delivery'] ? mb_substr($o['address'] ?: 'حسب بيانات الشحن في المتجر', 0, 500) : null,
                'notes' => mb_substr($notes, 0, 500),
                'subtotal' => $subtotal,
                'delivery_fee' => $fee,
                'total' => round($subtotal + $feeTotal, 2),
                'paid_online' => $o['paid'],
            ]);
            foreach ($lines as $l) {
                $order->items()->create([
                    'product_id' => $l['product_id'], 'product_unit_id' => $l['product_unit_id'], 'name' => $l['name'], 'unit_name' => $l['unit_name'],
                    'quantity' => $l['quantity'], 'unit_factor' => $l['unit_factor'], 'price' => $l['list_price'],
                    'discount' => 0, 'promotion_name' => null, 'line_total' => $l['line_total'],
                ]);
            }

            return $order;
        });
    }

    /** صنف خدمة «رسوم التوصيل» للمنشأة (ينشأ أول مرة) */
    /** أصناف السلة كلها رقمية؟ */
    /** أسطر الطلب من أسطر التسعير: نسخة الخيارات وقت الطلب وملاحظة العميل على كل سطر (بترتيب الأسطر نفسه) */
    private function saveItems(OnlineOrder $order, array $lines, array $notes): void
    {
        foreach (array_values($lines) as $n => $l) {
            $order->items()->create([
                'product_id' => $l['product_id'], 'product_unit_id' => $l['product_unit_id'], 'name' => $l['name'], 'unit_name' => $l['unit_name'],
                'quantity' => $l['quantity'], 'unit_factor' => $l['unit_factor'], 'price' => $l['list_price'],
                'discount' => round($l['discount'], 2), 'promotion_name' => $l['promotion_name'], 'promotion_id' => $l['promotion_id'], 'line_total' => $l['line_total'],
                'modifiers' => $l['modifiers'] ?: null, 'note' => $notes[$n] ?? null, 'form' => $l['form'] ?? null,
            ]);
        }
    }

    /**
     * «أرسل كهدية» (TAS-2786): اسم المستلم وجواله ورسالة اختيارية، أو null إن لم يُطلب.
     * ومع إضافة الهدايا والورد (TAS-2934): اسم المرسل على البطاقة أو «مجهول»، وقالب البطاقة، والمناسبة.
     */
    public static function gift(?array $gift, ?Establishment $est = null): ?array
    {
        $name = trim(strip_tags((string) ($gift['name'] ?? '')));
        if ($name === '') {
            return null;
        }
        $phone = filled($gift['phone'] ?? null) ? (self::phone((string) $gift['phone']) ?? throw ValidationException::withMessages(['gift.phone' => __('يجب أن يكون جوال المستلم سعوديًا (05xxxxxxxx).')])) : null;

        $card = [];
        if (Gifting::on($est)) {
            $set = Gifting::settings($est);
            $card = [
                'from' => mb_substr(trim(strip_tags((string) ($gift['from'] ?? ''))), 0, 80) ?: null,
                'anonymous' => $set['anonymous'] && ! empty($gift['anonymous']),
                'card' => in_array($gift['card'] ?? null, $set['cards'], true) ? $gift['card'] : $set['cards'][0],
                'occasion' => ($o = Gifting::occasion($est, (string) ($gift['occasion'] ?? ''))) ? $o['key'] : null,
            ];
        }

        return array_filter(['name' => mb_substr($name, 0, 120), 'phone' => $phone, 'message' => mb_substr(trim(strip_tags((string) ($gift['message'] ?? ''))), 0, 300) ?: null, 'hide_price' => ! empty($gift['hide_price'])] + $card, fn ($v) => $v !== null && $v !== false);
    }

    /**
     * طرق استلام المنتجات الرقمية في السلة (BUG-5113): صفحة الطلب دائمًا، والبريد وواتساب حين يتيحهما المتجر لأحد منتجاتها.
     * سلة خدمات عن بُعد بلا منتج رقمي: [] (يسلّم المتجر العمل في صفحة الطلب)
     */
    public static function digitalWays(OnlineStore $store, array $items): array
    {
        $ids = array_unique(array_filter(array_map(fn ($i) => (int) ($i['product_id'] ?? 0), $items)));
        $digital = $ids ? Product::where('establishment_id', $store->establishment_id)->whereIn('id', $ids)->where('type', 'digital')->get() : collect();
        if ($digital->isEmpty()) {
            return [];
        }
        $mailReady = DigitalGoods::mailReady($store->establishment_id, $store->branch_id);
        $ways = $digital->flatMap(fn (Product $p) => DigitalGoods::ways($p, $store->branch_id, $mailReady, $store->establishment))->unique()->all();

        return array_values(array_intersect(['page', 'email', 'whatsapp'], $ways));
    }

    /**
     * [الطريقة، البريد] من اختيار العميل: البريد يحتاج عنوانًا صحيحًا، والطريقة غير المتاحة تُرفض.
     * والبريد إجباري لطريقة «البريد الإلكتروني» وحدها، واختياري لغيرها، وإن كتبه عميل ليس له بريد يُحفظ في ملفه (BUG-5113، وBUG-5244)
     */
    private static function digitalSend(OnlineStore $store, array $data): array
    {
        $ways = self::digitalWays($store, $data['items'] ?? []);
        if (! $ways) {
            return [null, null];
        }
        $send = $data['digital_send'] ?? null;
        if ($send === null && blank($data['digital_email'] ?? null)) {
            return [null, null]; // واجهة لا تسأل (التطبيق، والمساعد): كما يضبطه المتجر، وبريد العميل إن كان في ملفه
        }
        $send ??= 'email';
        if (! in_array($send, $ways, true)) {
            throw ValidationException::withMessages(['digital_send' => __('طريقة الاستلام هذه غير متاحة لمنتجات سلتك.')]);
        }
        $email = mb_strtolower(trim((string) ($data['digital_email'] ?? '')));
        if (($send === 'email' || $email !== '') && (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150)) {
            throw ValidationException::withMessages(['digital_email' => __('اكتب بريدًا إلكترونيًا صحيحًا لتصلك عليه مشترياتك.')]);
        }

        return [$send, $email !== '' ? $email : null];
    }

    /** السلة كلها لا تحتاج استلامًا ولا توصيلًا: منتجات رقمية أو خدمات تُنفَّذ عن بُعد (remote) */
    public static function allDigital(OnlineStore $store, array $items): bool
    {
        $ids = array_unique(array_filter(array_map(fn ($i) => (int) ($i['product_id'] ?? 0), $items)));
        $products = $ids ? Product::with('parent')->where('establishment_id', $store->establishment_id)->whereIn('id', $ids)->get() : collect();

        return $ids && $products->count() === count($ids) && $products->every(fn (Product $p) => self::remote($p, $store));
    }

    /** السلة كلها منتجات رقمية (ملفات ورموز وتراخيص)، بلا خدمات تُنفَّذ عن بُعد */
    public static function digitalGoodsOnly(OnlineStore $store, array $items): bool
    {
        $ids = array_unique(array_filter(array_map(fn ($i) => (int) ($i['product_id'] ?? 0), $items)));
        $products = $ids ? Product::with('parent')->where('establishment_id', $store->establishment_id)->whereIn('id', $ids)->get() : collect();

        return $ids && $products->count() === count($ids) && $products->every(fn (Product $p) => $p->isDigital());
    }

    /**
     * لا يحتاج استلامًا ولا توصيلًا: المنتج الرقمي، والخدمة التي نوع تسليمها رقمي أو جلسة عن بُعد،
     * والخدمة بلا نوع تسليم في متجر لا يعرض استلامًا ولا توصيلًا (متجر خدمات على فرع سحابي)
     */
    public static function remote(Product $p, OnlineStore $store): bool
    {
        if ($p->isDigital()) {
            return true;
        }
        if ($p->type !== 'service') {
            return false;
        }
        $way = OrderForms::of($p)['settings']['delivery'];

        return in_array($way, ['digital', 'online'], true) || ($way === null && ! $store->offersPickup() && ! $store->delivery);
    }

    /** قطع الهدية في سلة المتجر (TAS-3955) بحدود المتوفر في مواقعه، إلا إن سمحت المنشأة بالبيع بالسالب */
    public static function withGifts(OnlineStore $store, array $items, ?string $code = null): array
    {
        $stock = null;
        if (! ($store->establishment->settings['allow_negative_stock'] ?? false)) {
            $stocked = Product::whereIn('id', array_column($items, 'product_id'))->get()->filter->isStocked()->pluck('id')->all();
            $stock = [];
            foreach ($stocked ? $store->stockByLocation($stocked) : [] as $loc) {
                foreach ($loc as $id => $qty) {
                    $stock[$id] = ($stock[$id] ?? 0) + $qty;
                }
            }
        }

        return Promotions::withGifts($store->establishment_id, (int) $store->branch_id, $items, $code, $stock);
    }

    public static function deliveryProduct(int $establishmentId): Product
    {
        return Product::firstOrCreate(['establishment_id' => $establishmentId, 'sku' => 'DELIVERY'], ['name' => 'رسوم التوصيل', 'name_en' => 'Delivery fee', 'type' => 'service', 'unit' => 'pcs', 'price' => 0]);
    }

    /** أصناف الكتالوج العام للمتجر */
    public static function catalogQuery(OnlineStore $store)
    {
        return Product::where('establishment_id', $store->establishment_id)->where('is_active', true)
            ->where('has_variants', false)->where('track_batches', false)->whereNotIn('sku', ['DELIVERY', 'WO-LABOUR', 'HS-VISIT', 'HS-MIN'])->inChannel('store'); // قنوات العرض (TAS-3752)
    }

    /** 05xxxxxxxx من أي صيغة (+9665، 9665، 5، مسافات) */
    /** الجوال بصيغة واحدة (TAS-2831): السعودي 05xxxxxxxx، ودول المنصة المفعّلة ‎+<رمز><رقم> */
    public static function phone(string $raw, ?string $country = null): ?string
    {
        return Countries::normalize($raw, $country);
    }

    /** $to null = نفس الحالة (تعديل بدون انتقال) */
    private function move(OnlineOrder $order, array $from, ?string $to, ?User $user, callable $apply): OnlineOrder
    {
        return DB::transaction(function () use ($order, $from, $to, $user, $apply) {
            $locked = OnlineOrder::with('items.product')->whereKey($order->id)->lockForUpdate()->first();
            if (! in_array($locked->status, $from, true) || $locked->invoice_id) {
                throw ValidationException::withMessages(['order' => __('الطلب الآن «:status» — حدّث الصفحة.', ['status' => __(OnlineOrder::STATUSES[$locked->status])])]);
            }
            $apply($locked);
            $locked->status = $to ?? $locked->status;
            if ($user) {
                $locked->processed_by = $user->id;
                Alerts::forget($user);
            }
            $locked->save();

            return $locked;
        });
    }

    private function deliveryLine($est, int $branchId, float $fee): array
    {
        return $this->sales->priceLines($est, [['product_id' => self::deliveryProduct($est->id)->id, 'quantity' => 1, 'price' => $fee]], $branchId)[0];
    }

    /** @return list<array{product: Product, quantity: float, unit_factor: float, name: string}> */
    private function orderLines(OnlineOrder $o): array
    {
        return $o->items->map(fn ($i) => ['product' => $i->product, 'quantity' => (float) $i->quantity, 'unit_factor' => (float) $i->unit_factor, 'name' => $i->name])->all();
    }

    /**
     * الكمية متوفرة بعد المحجوز لغير الطلب (إلا لو المنشأة تسمح بالسالب): في مصدر مخزون المتجر كله،
     * أو في موقع الطلب وحده ($here) عند التجهيز.
     */
    private function assertStock(OnlineStore $store, array $lines, ?int $exceptOrderId = null, ?int $orderLocation = null, bool $here = false): void
    {
        app(DigitalGoods::class)->assertAvailable($lines);
        $need = $this->need($lines);
        if (! $need || ($lines[0]['product']->establishment->settings['allow_negative_stock'] ?? false)) {
            return;
        }
        $pool = $here ? [$orderLocation] : array_values(array_unique(array_filter([...$store->stockLocationIds(), $orderLocation])));
        $avail = array_fill_keys(array_keys($need), 0.0);
        foreach ($store->stockByLocation(array_keys($need), $exceptOrderId, $pool) as $loc) {
            foreach ($loc as $id => $qty) {
                $avail[$id] += $qty;
            }
        }
        foreach ($need as $id => $qty) {
            if ($qty - $avail[$id] > 0.0001) {
                $name = collect($lines)->first(fn ($l) => $l['product']->id === $id)['product']->label();
                $msg = __('«:name»: المتوفر :qty فقط.', ['name' => $name, 'qty' => Reservations::fmt(max(0, $avail[$id]))]);
                if ($here && $store->pooledStock()) {
                    $msg .= ' '.(StockSites::canTransfer($store->establishment)
                        ? __('حوّل الطلب إلى موقع يغطيه، أو انقل الكمية إلى هذا الموقع بتحويل مخزون.')
                        : __('حوّل الطلب إلى موقع يغطيه.'));
                }
                throw ValidationException::withMessages(['items' => $msg]);
            }
        }
    }

    /** الكمية المطلوبة بالوحدة الأساسية لكل صنف مخزني */
    private function need(array $lines): array
    {
        $need = [];
        foreach ($lines as $l) {
            if ($l['product']->isStocked()) {
                $need[$l['product']->id] = ($need[$l['product']->id] ?? 0) + $l['quantity'] * $l['unit_factor'];
            }
        }

        return $need;
    }

    /**
     * موقع تجهيز الطلب من مصدر المخزون: موقع المتجر إن غطّى الطلب كله، وإلا الموقع الذي يغطيه بأكبر رصيد،
     * وإن لم يغطه موقع وحده فالأكثر تغطية (ويُحوَّل الطلب أو المخزون من صفحة الطلب).
     */
    private function fulfilmentLocation(OnlineStore $store, array $lines, ?int $branchId = null): Location
    {
        $need = $this->need($lines);
        $id = (int) $store->location_id;
        // فرع استلام غير فرع المتجر: مواقع ذلك الفرع فقط من مصدر المخزون
        $ids = $branchId ? Location::whereIn('id', $store->stockLocationIds())->where('branch_id', $branchId)->orderBy('id')->pluck('id')->map(fn ($l) => (int) $l)->all() : null;
        if ($ids && ! in_array($id, $ids, true)) {
            $id = $ids[0];
        }
        if ($store->pooledStock() && ($need || $ids)) {
            $best = null;
            foreach ($store->stockByLocation(array_keys($need), null, $ids) as $loc => $avail) {
                $cover = array_sum(array_map(fn ($pid) => min($need[$pid], max(0, $avail[$pid])), array_keys($need)));
                $full = abs($cover - array_sum($need)) < 0.0001 ? 1 : 0;
                $score = [$full, $full && $loc === $id ? 1 : 0, $cover, array_sum(array_map(fn ($q) => max(0, $q), $avail))];
                if ($best === null || $score > $best[0]) {
                    $best = [$score, $loc];
                }
            }
            $id = $best[1];
        }

        return Location::findOrFail($id);
    }

    /**
     * يتحقق من فرع الاستلام المختار: من فروع مصدر المخزون الظاهرة، ويغطي الطلب كله، أو وافق العميل
     * على تجهيزه من أكثر من فرع (المتاح في المصدر كله تحقق منه assertStock). — [فرع، هل يُجهَّز من أكثر من فرع]
     */
    private function pickupBranch(OnlineStore $store, array $lines, int $branchId, bool $split): array
    {
        $need = $this->need($lines);
        $stock = $store->pickupStock(array_keys($need));
        if (! isset($stock[$branchId]) || ! Branch::whereKey($branchId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['pickup_branch_id' => __('فرع الاستلام غير متاح — اختر فرعًا آخر.')]);
        }
        if ($lines && ($lines[0]['product']->establishment->settings['allow_negative_stock'] ?? false)) {
            return [$branchId, false];
        }
        foreach ($need as $id => $qty) {
            if ($qty - $stock[$branchId][$id] > 0.0001) {
                if ($split) {
                    return [$branchId, true];
                }
                $name = collect($lines)->first(fn ($l) => $l['product']->id === $id)['product']->label();
                throw ValidationException::withMessages(['pickup_branch_id' => __('«:name»: المتوفر في فرع الاستلام :qty فقط. اختر فرعًا آخر، أو وافق على تجهيز الطلب من أكثر من فرع.', ['name' => $name, 'qty' => Reservations::fmt($stock[$branchId][$id])])]);
            }
        }

        return [$branchId, false];
    }

    /** مواقع مصدر المخزون لطلب مفتوح، وهل يغطي كل موقع الطلب كله (لنافذة التحويل) */
    public function sourceOptions(OnlineOrder $order): array
    {
        $order->loadMissing('store');
        if (! $order->store?->pooledStock() || ! in_array($order->status, ['new', 'accepted'], true) || $order->invoice_id) {
            return [];
        }
        $need = $this->need($this->orderLines($order->load('items.product'))); // الصنف بكل أعمدته (نوعه)
        $ids = array_values(array_unique([(int) $order->location_id, ...$order->store->stockLocationIds()]));
        $stock = $need ? $order->store->stockByLocation(array_keys($need), $order->id, $ids) : [];
        $locations = Location::with('branch:id,name')->whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->filter(fn ($id) => $locations->has($id))->map(function ($id) use ($locations, $need, $stock) {
            $short = collect($need)->filter(fn ($q, $pid) => $q - ($stock[$id][$pid] ?? 0) > 0.0001)->count();

            return ['id' => $id, 'name' => $locations[$id]->name, 'branch' => $locations[$id]->branch?->name, 'short' => $short];
        })->values()->all();
    }

    /** تحويل طلب لم يُجهَّز بعد إلى موقع آخر من مصدر مخزون المتجر (فرعه يصير فرع الطلب) */
    public function relocate(OnlineOrder $order, User $user, int $locationId): OnlineOrder
    {
        return $this->move($order, ['new', 'accepted'], null, $user, function (OnlineOrder $o) use ($locationId) {
            if (! in_array($locationId, $o->store->stockLocationIds(), true)) {
                throw ValidationException::withMessages(['location_id' => __('هذا الموقع ليس من مصدر مخزون المتجر.')]);
            }
            $loc = Location::with('branch')->findOrFail($locationId);
            if ($o->driver_id && $o->branch_id !== $loc->branch_id && ! $o->driver?->canAccessBranch($loc->branch_id)) {
                $o->driver_id = null;
                $o->assigned_at = null;
            }
            $o->location_id = $loc->id;
            $o->branch_id = $loc->branch_id;
        });
    }
}
