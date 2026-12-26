<?php

namespace App\Services;

use App\Delivery\DeliveryApps;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\DeliveryOrder;
use App\Models\DiningTable;
use App\Models\Invoice;
use App\Models\KitchenTicket;
use App\Models\OrderEvent;
use App\Models\OnlineOrder;
use App\Models\Party;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\SoldOutItem;
use App\Models\StoreIntegration;
use App\Models\TableRequest;
use App\Models\User;
use App\Notifications\StaffUpdate;
use App\Support\Addons;
use App\Support\BusinessDay;
use App\Support\MenuReceipt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * طلبات المطعم: كل حفظ من نقطة البيع يُرسل إلى المطبخ ما تغيّر فقط (المضاف بكميته، والمحذوف «ملغى»)،
 * فالمطبخ لا يحضّر الصنف مرتين. والدفع يصدر فاتورة البيع العادية ثم يغلق الطلب ويُفرغ الطاولة.
 */
class RestaurantOrders
{
    /** نقطة البيع بوضع المطعم: الإضافة مفعّلة ونشاط فرع الصندوق «مطاعم» */
    public static function on(CashRegister $register): bool
    {
        return self::branchOn($register->branch);
    }

    public static function branchOn(Branch $branch): bool
    {
        return Addons::on($branch->establishment, 'restaurant') && $branch->activity?->mode === 'restaurant';
    }

    /**
     * طريقة وصول الطلب إلى المطبخ لكل فرع (TAS-2969):
     * single = طباعة واحدة عند الكاشير بلا تذاكر أقسام، manual = يرسله الكاشير بنفسه ويطبع التذاكر عنده،
     * printer = يصل مباشرة ويطبعه جهاز كل قسم على طابعته، screen = يصل مباشرة إلى شاشة المطبخ (الافتراضي كما كان).
     */
    public const FLOWS = ['single', 'manual', 'printer', 'screen'];

    public static function flow(Branch $branch): string
    {
        return in_array($branch->kitchen_flow, self::FLOWS, true) ? $branch->kitchen_flow : 'screen';
    }

    /**
     * شكل تذكرة التحضير لكل فرع (TAS-3704): split = تذكرة لكل قسم تصل شاشته وطابعته،
     * combined = تذكرة واحدة مجمّعة بعناوين الأقسام تصل وجهة المطبخ العام.
     */
    public const TICKETS = ['split', 'combined'];

    public static function ticketMode(Branch $branch): string
    {
        return in_array($branch->kitchen_ticket, self::TICKETS, true) ? $branch->kitchen_ticket : 'split';
    }

    /** تذكرة واحدة: باختيار التاجر، أو لأن الطباعة واحدة عند الكاشير */
    public static function combinedTicket(Branch $branch): bool
    {
        return self::ticketMode($branch) === 'combined' || self::flow($branch) === 'single';
    }

    /** الطباعة اليدوية والطباعة الواحدة: طلب النادل والضيف ينتظر أن يرسله الكاشير */
    public static function cashierSends(Branch $branch): bool
    {
        return in_array(self::flow($branch), ['single', 'manual'], true);
    }

    /** أين تُطبع تذاكر الإرسال: always = عند الكاشير دائمًا، device = حسب خيار جهاز الكاشير، none = لا يطبعها الكاشير */
    public static function printAt(Branch $branch): string
    {
        return match (self::flow($branch)) {
            'single' => 'always', 'printer' => 'none', default => 'device'
        };
    }

    /**
     * طلب المتجر الإلكتروني (أو تطبيق توصيل) يُقبل في فرع مطعم: طلب مطعم مربوط به (استلام أو توصيل ببيانات العميل)
     * وتذكرة مطبخ بكل أصنافه. لا يظهر في «الطاولات» لأن تحصيله من شاشة الطلبات الإلكترونية.
     */
    public function fromOnline(OnlineOrder $online, ?User $user): ?RestaurantOrder
    {
        $online->loadMissing('branch.establishment', 'branch.activity', 'items');
        if (! self::branchOn($online->branch) || RestaurantOrder::query()->where('online_order_id', $online->id)->exists()) {
            return null;
        }
        $from = BusinessDay::start(BusinessDay::hour($online->branch->establishment));
        $last = (int) RestaurantOrder::query()->where('branch_id', $online->branch_id)->where('created_at', '>=', $from)->lockForUpdate()->max('number');
        $source = $online->source ? (StoreIntegration::PROVIDERS[$online->source] ?? $online->source).' '.$online->external_number : null;
        $order = new RestaurantOrder([
            'establishment_id' => $online->establishment_id, 'branch_id' => $online->branch_id, 'number' => $last + 1, 'user_id' => $user?->id, 'status' => 'open',
            'service' => $service = match ($online->fulfilment) {
                'delivery' => 'delivery', 'pickup' => 'pickup', default => 'takeaway'
            },
            'party_id' => $online->party_id, 'online_order_id' => $online->id,
            'delivery' => in_array($service, RestaurantOrder::CONTACT, true) ? array_filter(['name' => $online->customer_name, 'phone' => $online->customer_phone !== '-' ? $online->customer_phone : null,
                'address' => $service === 'delivery' ? $online->address : null]) ?: null : null,
            'notes' => mb_substr(implode(' — ', array_filter([__('طلب إلكتروني :n', ['n' => $online->number]), $source, $online->notes])), 0, 500),
            'total' => (float) $online->total, 'revision' => 1,
        ]);
        [$items, $ticketLines] = $this->diff($online->establishment_id, [], $online->items->map(fn ($i) => ['product_id' => $i->product_id, 'unit_id' => $i->product_unit_id, 'quantity' => (float) $i->quantity])->all());
        $order->items = $items;
        $order->save();
        $this->ticket($order, $ticketLines, $user);

        return $order;
    }

    /**
     * طلب منصة توصيل مقبول (TAS-3065): طلب مطعم «توصيل» بمصدر المنصة ورقمها، وتذكرة مطبخ بأصنافه المربوطة.
     * لا يظهر في «الطاولات» لأن متابعته وتحصيله من شاشة طلبات التطبيقات.
     */
    public function fromDelivery(DeliveryOrder $delivery, ?User $user): ?RestaurantOrder
    {
        $delivery->loadMissing('branch.establishment', 'branch.activity', 'channel');
        if (! self::branchOn($delivery->branch) || RestaurantOrder::query()->where('delivery_order_id', $delivery->id)->exists()) {
            return null;
        }
        $from = BusinessDay::start(BusinessDay::hour($delivery->branch->establishment));
        $last = (int) RestaurantOrder::query()->where('branch_id', $delivery->branch_id)->where('created_at', '>=', $from)->lockForUpdate()->max('number');
        $remarks = array_filter(array_map(fn ($i) => ! empty($i['remark']) ? $i['name'].': '.$i['remark'] : null, $delivery->items ?? []));
        $order = new RestaurantOrder([
            'establishment_id' => $delivery->establishment_id, 'branch_id' => $delivery->branch_id, 'number' => $last + 1, 'user_id' => $user?->id, 'status' => 'open',
            'service' => 'delivery', 'delivery_order_id' => $delivery->id,
            'delivery' => array_filter(['name' => $delivery->customer_name, 'phone' => $delivery->customer_phone, 'address' => $delivery->address]) ?: null,
            'notes' => mb_substr(implode(' — ', array_filter([$delivery->channel->label().' #'.$delivery->display_id, $delivery->notes, ...$remarks])), 0, 500),
            'total' => (float) $delivery->total, 'revision' => 1,
        ]);
        $lines = array_values(array_map(fn ($i) => ['product_id' => (int) $i['product_id'], 'quantity' => (float) $i['quantity']], array_filter($delivery->items ?? [], fn ($i) => ! empty($i['product_id']))));
        [$items, $ticketLines] = $this->diff($delivery->establishment_id, [], $lines);
        $order->items = $items;
        $order->save();
        $this->ticket($order, $ticketLines, $user);

        return $order;
    }

    /** فاتورة طلب المنصة تُغلق طلب المطعم المربوط به */
    public function closeDelivery(DeliveryOrder $delivery, Invoice $invoice): void
    {
        $order = RestaurantOrder::query()->where('delivery_order_id', $delivery->id)->lockForUpdate()->first();
        if (! $order || $order->status !== 'open') {
            return;
        }
        $order->fill(['status' => 'paid', 'invoice_id' => $invoice->id, 'paid' => (float) $invoice->total, 'total' => (float) $invoice->total, 'closed_at' => now(), 'revision' => $order->revision + 1])->save();
        $this->stamp($invoice, $order);
    }

    /** فاتورة الطلب الإلكتروني تُغلق طلب المطعم المربوط به (وإن فُوتر قبل قبوله يصل المطبخ الآن) */
    public function closeOnline(OnlineOrder $online, Invoice $invoice, ?User $user): void
    {
        $order = RestaurantOrder::query()->where('online_order_id', $online->id)->lockForUpdate()->first() ?? $this->fromOnline($online, $user);
        if (! $order || $order->status !== 'open') {
            return;
        }
        $order->fill(['status' => 'paid', 'invoice_id' => $invoice->id, 'paid' => (float) $invoice->total, 'total' => (float) $invoice->total, 'closed_at' => now(), 'revision' => $order->revision + 1])->save();
        $this->stamp($invoice, $order);
    }

    /** طلب المنيو المدفوع إلكترونيًا (TAS-3389): فاتورته عند تسليمه (TAS-3398) تُغلق طلب المطعم */
    public function closePaid(RestaurantOrder $order, Invoice $invoice): void
    {
        // المجدول المحجوز يبقى مفتوحًا بفاتورته حتى يصل المطبخ في موعده (releaseScheduled يغلقه)
        $order->fill(['invoice_id' => $invoice->id, 'paid' => (float) $invoice->total, 'total' => (float) $invoice->total, 'revision' => $order->revision + 1]
            + ($order->held ? [] : ['status' => 'paid', 'closed_at' => now()]))->save();
        $this->stamp($invoice, $order);
    }

    /** إلغاء الطلب الإلكتروني يُلغي طلب المطعم المربوط به، وما وصل المطبخ يُلغى بتذكرة */
    public function cancelOnline(OnlineOrder $online, ?User $user, ?string $reason = null): void
    {
        $order = RestaurantOrder::query()->where(['online_order_id' => $online->id, 'status' => 'open'])->first();
        if ($order) {
            $this->cancel($order, $user, null, $reason);
        }
    }

    /**
     * حفظ الطلب (جديد أو تعديل) وإرسال الفرق إلى المطبخ. المستخدم null = الضيف من رمز QR الطاولة،
     * و$cashier = false لطلب النادل من تطبيق الموظف (ينتظر الكاشير في الطريقتين اليدوية والطباعة الواحدة)
     *
     * @return array{0: RestaurantOrder, 1: list<KitchenTicket>}
     */
    public function save(?User $user, CashRegister $register, array $data, ?RestaurantOrder $order = null, bool $cashier = true): array
    {
        return DB::transaction(function () use ($user, $register, $data, $order, $cashier) {
            if ($order) {
                $order = RestaurantOrder::query()->lockForUpdate()->findOrFail($order->id);
                $this->assertOpen($order, $data['revision'] ?? null);
                $this->assertLocal($order);
                $this->assertNotScheduledMenu($order, $data['items'] ?? []);
            }
            $order ??= $this->newOrder($register, $user);
            $this->fill($order, $register, $data);
            // «الدفع قبل التحضير» لنوع الطلب: يُحفظ ولا يصل المطبخ حتى يُدفع (ما وصل المطبخ قبلها لا يُحجز)
            $wasHeld = (bool) $order->held;
            // والمدفوع مسبقًا من المنيو (TAS-3398) دُفع فلا يُحجز لهذا
            $hold = empty($data['prepaid']) && RestaurantOrder::payFirst($register->branch->establishment, $order->service) && ($wasHeld || ! $order->exists || ! $order->tickets()->exists());
            // الطلب المجدول من المنيو: يُحجز حتى موعد إرساله إلى المطبخ (الموعد ناقص مدة التحضير)
            if (array_key_exists('release_at', $data)) {
                $order->release_at = $data['release_at'];
            }
            $hold = $hold || ($order->release_at && $order->release_at->isFuture() && ($wasHeld || ! $order->exists));
            [$items, $ticketLines] = $this->diff($register->branch->establishment_id, $wasHeld ? [] : ($order->items ?? []), $data['items']);
            $this->assertAvailable($register->branch_id, $ticketLines);
            if (! $hold && $ticketLines && ! $cashier && self::cashierSends($register->branch)) {
                // الإرسال اليدوي: ما يضيفه النادل يُحفظ في الطلب بكمية «المرسل» السابقة، فيرسل الكاشير الفرق وحده
                if (array_filter($ticketLines, fn ($t) => ! empty($t['void']))) {
                    throw ValidationException::withMessages(['items' => __('إنقاص ما وصل المطبخ أو حذفه يكون من الكاشير في هذا الفرع.')]);
                }
                $prev = array_column($order->items ?? [], null, 'key');
                $items = array_map(fn ($i) => ['sent' => (float) ($prev[$i['key']]['sent'] ?? $prev[$i['key']]['quantity'] ?? 0)] + $i, $items);
                $ticketLines = [];
            }
            $order->items = $items;
            $order->held = $hold;
            $order->total = round((float) ($data['total'] ?? 0), 2);
            $order->revision = $order->exists ? $order->revision + 1 : 1;
            $order->save();

            return [$order, $hold ? [] : $this->ticket($order, $ticketLines, $user)];
        });
    }

    /**
     * TAS-3403: يستبدل أصناف الطلب المجدول المحجوز وموعده ونصوصه بعد قبول تعديله. لم يصل المطبخ بعد، فلا تذاكر.
     * $data من TableRequests::menuOrderData.
     */
    public function reschedule(RestaurantOrder $order, array $data): RestaurantOrder
    {
        $order = RestaurantOrder::query()->with('branch')->lockForUpdate()->findOrFail($order->id);
        $this->assertOpen($order, null);
        if (! $order->held) {
            throw ValidationException::withMessages(['change' => __('وصل الطلب إلى المطبخ، فلا يُعدَّل.')]);
        }
        $register = CashRegister::withoutGlobalScope(CashRegister::CHANNEL)->with('branch.establishment')->find($order->cash_register_id)
            ?? CashRegister::with('branch.establishment')->where('branch_id', $order->branch_id)->orderBy('id')->firstOrFail();
        $this->fill($order, $register, $data);
        [$items] = $this->diff($order->establishment_id, [], $data['items']);
        $order->fill(['items' => $items, 'total' => round((float) $data['total'], 2), 'revision' => $order->revision + 1]
            + (array_key_exists('release_at', $data) ? ['release_at' => $data['release_at']] : []))->save();

        return $order;
    }

    /** أصناف طلب مجدول من المنيو لم يصل المطبخ تُعدَّل باقتراح يوافق عليه العميل (TAS-3403)، لا من السلة مباشرة */
    private function assertNotScheduledMenu(RestaurantOrder $order, array $lines): void
    {
        if (! $order->held || ! $order->release_at?->isFuture()) {
            return;
        }
        $req = TableRequest::query()->where('restaurant_order_id', $order->id)->whereNotNull('service')->first();
        if (! $req || ! (($req->contact ?? [])['at'] ?? null)) {
            return;
        }
        $key = fn (array $l) => $l['product_id'].':'.round((float) $l['quantity'], 3).':'.implode(',', array_map('intval', (array) (isset($l['modifiers'][0]['id']) ? Modifiers::ids($l['modifiers']) : ($l['modifiers'] ?? []))));
        $old = collect($order->items ?? [])->map($key)->sort()->values()->all();
        $new = collect($lines)->map($key)->sort()->values()->all();
        if ($old !== $new) {
            throw ValidationException::withMessages(['items' => __('الطلب رقم :n مجدول من المنيو. عدّل أصنافه أو موعده من «اقتراح تعديل» ليوافق عليه العميل.', ['n' => $order->number])]);
        }
    }

    /**
     * يرسل إلى المطبخ الطلبات المجدولة التي حان وقت تحضيرها (الأمر restaurant:release-scheduled كل دقيقة).
     * المحجوز حتى الدفع يبقى محجوزًا حتى يُدفع.
     *
     * @return int عدد الطلبات المرسلة
     */
    public function releaseScheduled(): int
    {
        $n = 0;
        RestaurantOrder::query()->with('branch.establishment')->where(['status' => 'open', 'held' => true])->whereNotNull('release_at')
            ->where('release_at', '<=', now())->orderBy('release_at')->limit(200)->get()
            ->each(function (RestaurantOrder $o) use (&$n) {
                // المحجوز حتى الدفع ينتظر، والمدفوع مسبقًا من المنيو يصل في موعده (فاتورته عند التسليم، TAS-3398)
                if (! $o->invoice_id && RestaurantOrder::payFirst($o->branch->establishment, $o->service) && ! $o->prepaidRequest()->exists()) {
                    return;
                }
                DB::transaction(function () use ($o, &$n) {
                    $order = RestaurantOrder::query()->lockForUpdate()->find($o->id);
                    if (! $order || ! $order->held || $order->status !== 'open') {
                        return;
                    }
                    $lines = array_map(fn ($i) => array_filter(['product_id' => $i['product_id'], 'unit_id' => $i['unit_id'] ?? null, 'quantity' => $i['quantity'],
                        'price' => $i['price'] ?? null, 'discount' => $i['discount'] ?? null, 'note' => $i['note'] ?? null,
                        'modifiers' => isset($i['modifiers']) ? Modifiers::ids($i['modifiers']) : null], fn ($v) => $v !== null), $order->items ?? []);
                    [$items, $ticketLines] = $this->diff($order->establishment_id, [], $lines);
                    $order->fill(['items' => $items, 'held' => false, 'revision' => $order->revision + 1] + ($order->invoice_id ? ['status' => 'paid', 'closed_at' => now()] : []))->save();
                    $this->ticket($order, $ticketLines, null);
                    $n++;
                });
            });

        return $n;
    }

    /** بعد إصدار فاتورة البيع: يُغلق الطلب ويُرسل إلى المطبخ ما لم يُرسل (السفري المدفوع مباشرة يصل المطبخ هنا) @return list<KitchenTicket> */
    public function settle(Invoice $invoice, User $user, CashRegister $register, array $data): array
    {
        return DB::transaction(function () use ($invoice, $user, $register, $data) {
            $order = ! empty($data['order_id']) ? RestaurantOrder::query()->lockForUpdate()->findOrFail($data['order_id']) : null;
            if ($order) {
                $this->assertOpen($order, $data['revision'] ?? null);
                $this->assertLocal($order);
            }
            if (! empty($data['split'])) {
                $order ?? throw ValidationException::withMessages(['order' => __('تقسيم الحساب يكون لطلب محفوظ. أرسله إلى المطبخ أولًا.')]);

                return $this->settlePart($invoice, $order, $data['items'] ?? []);
            }
            $order ??= $this->newOrder($register, $user);
            $this->fill($order, $register, $data + ['party_id' => $invoice->party_id]);
            // المحجوز حتى الدفع يصل المطبخ كله الآن
            [$items, $ticketLines] = $this->diff($register->branch->establishment_id, $order->held ? [] : ($order->items ?? []), $data['items'] ?? []);
            $this->assertAvailable($register->branch_id, $ticketLines);
            $order->fill(['items' => $items, 'held' => false, 'total' => round((float) $order->paid + (float) $invoice->total, 2), 'status' => 'paid', 'invoice_id' => $invoice->id, 'closed_at' => now(), 'revision' => ($order->revision ?? 0) + 1]);
            $order->save();
            $this->stamp($invoice, $order);

            return $this->ticket($order, $ticketLines, $user);
        });
    }

    /**
     * دفع جزء من الطلب (تقسيم الحساب): سطور الفاتورة تُطرح من الطلب بمفتاحها، والباقي يبقى مفتوحًا على طاولته.
     * ما دُفع وصل المطبخ مسبقًا فلا تذكرة، والفاتورة التي تدفع آخر ما في الطلب تغلقه.
     *
     * @return list<KitchenTicket>
     */
    private function settlePart(Invoice $invoice, RestaurantOrder $order, array $lines): array
    {
        // سطور الطلب المدفوعة هي سطور الفاتورة نفسها (بملاحظة المطبخ التي لا تحملها الفاتورة)
        $sum = fn ($rows, $pid, $qty) => collect($rows)->groupBy($pid)->map(fn ($g) => round($g->sum($qty), 3))->sortKeys()->all();
        if (! $lines || $sum($lines, fn ($l) => (int) $l['product_id'], fn ($l) => (float) $l['quantity']) != $sum($invoice->items()->get(), 'product_id', fn ($i) => (float) $i->quantity)) {
            throw ValidationException::withMessages(['items' => __('أصناف الدفع لا تطابق أصناف الطلب. افتح الطلب من «الطاولات» مرة أخرى.')]);
        }
        $left = collect($order->items)->keyBy('key')->all();
        foreach ($this->diff($order->establishment_id, [], $lines)[0] as $p) {
            $have = (float) ($left[$p['key']]['quantity'] ?? 0);
            if ($p['quantity'] - $have > 0.0005) {
                throw ValidationException::withMessages(['items' => __('«:name» ليس في الطلب رقم :n بهذه الكمية. افتح الطلب من «الطاولات» مرة أخرى.', ['name' => $p['name'], 'n' => $order->number])]);
            }
            $q = round($have - $p['quantity'], 3);
            if ($q < 0.0005) {
                unset($left[$p['key']]);

                continue;
            }
            if (! empty($left[$p['key']]['discount'])) { // خصم السطر مبلغ على كميته كلها، فيبقى منه نصيب الباقي
                $left[$p['key']]['discount'] = round($left[$p['key']]['discount'] * $q / $have, 2);
            }
            $left[$p['key']]['quantity'] = $q;
            $left[$p['key']]['sent'] = round(min($q, (float) ($left[$p['key']]['sent'] ?? $q)), 3);
        }
        $paid = round((float) $order->paid + (float) $invoice->total, 2);
        $order->fill($left
            ? ['items' => array_values($left), 'paid' => $paid, 'total' => max(0, round((float) $order->total - (float) $invoice->total, 2))]
            : ['items' => [], 'paid' => $paid, 'total' => $paid, 'status' => 'paid', 'invoice_id' => $invoice->id, 'closed_at' => now()]);
        $order->revision++;
        $order->save();
        $this->stamp($invoice, $order, true);

        // طلب محجوز حتى الدفع: الجزء المدفوع يصل المطبخ، والباقي ينتظر دفعه
        return $order->held ? $this->ticket($order, $this->diff($order->establishment_id, [], $lines)[1], null) : [];
    }

    /** الفاتورة تحمل طلبها (للتقارير والطباعة)، وفواتير الحساب المقسّم تُعلَّم «جزء من الحساب» */
    private function stamp(Invoice $invoice, RestaurantOrder $order, bool $part = false): void
    {
        $invoice->forceFill(['restaurant_order_id' => $order->id, 'meta' => array_merge($invoice->meta ?? [], ['restaurant' => array_filter([
            'order_id' => $order->id, 'number' => $order->number, 'service' => $order->service, 'table' => $order->seatName(), 'seat_type' => $order->seat_type, 'guests' => $order->guests,
            'delivery' => $order->contact(), 'part' => $part ?: null,
        ], fn ($v) => $v !== null)])])->save();
    }

    /** إلغاء الطلب المفتوح: ما وصل المطبخ يُلغى بتذكرة، والطاولة تفرغ */
    /** @return list<KitchenTicket> */
    public function cancel(RestaurantOrder $order, ?User $user, ?int $revision = null, ?string $reason = null): array
    {
        return DB::transaction(function () use ($order, $user, $revision, $reason) {
            $order = RestaurantOrder::query()->lockForUpdate()->findOrFail($order->id);
            $this->assertOpen($order, $revision);
            $prepaid = $order->awaitsDelivery() ? $order->prepaidRequest : null;
            [, $ticketLines] = $this->diff($order->establishment_id, $order->items, []);
            $order->update(['status' => 'cancelled', 'closed_at' => now(), 'revision' => $order->revision + 1]);
            // تذاكره المفتوحة تخرج من المطبخ فلا تُحضَّر، وتبقى تذكرة الإلغاء وحدها حتى يقرّ بها المطبخ (TAS-3928)
            KitchenTicket::query()->where('restaurant_order_id', $order->id)->whereIn('status', ['new', 'preparing', 'ready'])->update(['status' => KitchenTicket::CANCELLED]);
            OrderEvent::log($order, 'cancelled', $user, $reason);
            if ($prepaid) { // المدفوع من المنيو قبل تسليمه (TAS-3398): يُرد المبلغ إلى الوسيلة نفسها، بلا فاتورة ولا مرتجع
                app(MenuPayments::class)->refund($prepaid, __('أُلغي طلب المنيو :ref قبل تسليمه', ['ref' => MenuReceipt::ref($prepaid)]));
            }

            return $order->held ? [] : $this->ticket($order, $ticketLines, $user); // المحجوز لم يصل المطبخ
        });
    }

    /**
     * تسليم طلب المنيو المدفوع مسبقًا (TAS-3398): تصدر فاتورته الآن بالدفعة الإلكترونية ويُغلق الطلب.
     * من زر «تسليم» في نقطة البيع، أو حين تُعلَّم كل تذاكره «قُدّم» في شاشة المطبخ. الصندوق: صندوق المسلِّم، وإلا صندوق الطلب.
     */
    public function deliver(RestaurantOrder $order, ?User $user, ?CashRegister $register = null, ?int $revision = null): Invoice
    {
        return DB::transaction(function () use ($order, $user, $register, $revision) {
            $order = RestaurantOrder::query()->with('prepaidRequest.branch')->lockForUpdate()->findOrFail($order->id);
            $this->assertOpen($order, $revision);
            if (! $order->awaitsDelivery()) {
                throw ValidationException::withMessages(['order' => __('الطلب رقم :n ليس طلبًا مدفوعًا مسبقًا بانتظار التسليم.', ['n' => $order->number])]);
            }
            if ($order->held) {
                throw ValidationException::withMessages(['order' => __('الطلب رقم :n مجدول ولم يصل المطبخ بعد.', ['n' => $order->number])]);
            }
            // بلا صندوق (من شاشة المطبخ): صندوق القناة لفرع بلا محل (TAS-3923)، وإلا صندوق الطلب إن كانت ورديته مفتوحة، وإلا أي صندوق في الفرع بوردية مفتوحة
            $register ??= CashRegister::forOrders($order->prepaidRequest?->branch ?? Branch::find($order->branch_id)) ?? CashRegister::query()->where('branch_id', $order->branch_id)->whereHas('openSession')
                ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [(int) $order->cash_register_id])->orderBy('id')->first()
                ?? throw ValidationException::withMessages(['order' => __('افتح وردية على صندوق في الفرع لتصدر فاتورة الطلب رقم :n.', ['n' => $order->number])]);

            return app(MenuPayments::class)->invoice($order->prepaidRequest, $order, $user, $register);
        });
    }

    /** الخطوة التالية في شاشة المطبخ: جديد ← قيد التحضير ← جاهز ← قُدّم (أو حالة محددة للتراجع خطوة) */
    public function advance(KitchenTicket $ticket, ?string $to = null, ?User $actor = null): KitchenTicket
    {
        $was = $ticket->status;
        $to ??= KitchenTicket::NEXT[$ticket->status] ?? null;
        if (! $to || ! isset(KitchenTicket::STATUSES[$to])) {
            throw ValidationException::withMessages(['status' => __('حالة غير صحيحة.')]);
        }
        $stamp = ['preparing' => 'started_at', 'ready' => 'ready_at', 'served' => 'served_at'][$to] ?? null;
        $ticket->status = $to;
        if ($stamp && ! $ticket->{$stamp}) {
            $ticket->{$stamp} = now();
        }
        $ticket->save();
        if ($to !== $was && $ticket->order) { // من نقل التذكرة ومتى، للخط الزمني (TAS-3928)
            OrderEvent::log($ticket->order, $ticket->isVoidSlip() ? 'kitchen_ack' : 'kitchen_'.$to, $actor, $ticket->seq > 1 ? __('إضافة :n', ['n' => $ticket->seq - 1]) : null);
        }
        if ($to === 'ready' && $was !== 'ready') {
            $this->notifyReady($ticket, $actor);
            // طلب منصة توصيل: «جاهز للاستلام» يصل المنصة حين تجهز كل تذاكره
            if ($ticket->order?->delivery_order_id) {
                app(DeliveryApps::class)->kitchenReady($ticket->order, $actor);
            }
        }
        // المدفوع من المنيو (TAS-3398): «قُدّم» لكل تذاكره = تسليم، فتصدر فاتورته. تعذّرها (لا وردية مفتوحة) لا يوقف المطبخ، ويسلّمه الكاشير
        $order = $ticket->order;
        if ($to === 'served' && $was !== 'served' && $order?->awaitsDelivery() && ! $order->held && $order->tickets()->where('status', '!=', 'served')->doesntExist()) {
            try {
                $this->deliver($order, $actor);
            } catch (ValidationException $e) {
                Log::info('Prepaid menu order not invoiced on serve', ['order' => $order->id, 'error' => collect($e->errors())->flatten()->first()]);
            }
        }

        return $ticket;
    }

    /** «جاهز» في المطبخ: إشعار لمن أرسل التذكرة (النادل في التطبيق أو الكاشير في جرس الويب)، إلا تذكرة الإلغاء */
    private function notifyReady(KitchenTicket $ticket, ?User $actor): void
    {
        $items = array_filter($ticket->items ?? [], fn ($i) => empty($i['void']));
        $order = $ticket->order;
        if (! $items || ! $order) {
            return;
        }
        $what = implode('، ', array_map(fn ($i) => rtrim(rtrim(number_format((float) $i['qty'], 3, '.', ''), '0'), '.').' × '.$i['name'], array_slice($items, 0, 4))).(count($items) > 4 ? '…' : '');
        StaffUpdate::send($ticket->user, $actor, new StaffUpdate('kitchen.ready',
            __('الطلب #:n جاهز: :place', ['n' => $order->number, 'place' => $order->place()]),
            ($ticket->station ? $ticket->station->name.' — ' : '').$what, 'restaurant_order', $order->id, 'good'));
    }

    /** رقم الطلب اليومي في الفرع (يبدأ من 1 كل يوم تجاري بتوقيت العرض) */
    private function newOrder(CashRegister $register, ?User $user): RestaurantOrder
    {
        $from = BusinessDay::start(BusinessDay::hour($register->branch?->establishment ?? $user?->establishment));
        $last = (int) RestaurantOrder::query()->where('branch_id', $register->branch_id)->where('created_at', '>=', $from)->lockForUpdate()->max('number');

        return new RestaurantOrder([
            'establishment_id' => $register->branch->establishment_id, 'branch_id' => $register->branch_id, 'cash_register_id' => $register->id,
            'number' => $last + 1, 'user_id' => $user?->id, 'status' => 'open', 'items' => [],
        ]);
    }

    /**
     * أنواع الطلب المتاحة في الفرع (TAS-2997): الفرع السحابي (مطعم أو متجر سحابي) بلا صالة ولا شباك،
     * فيه التوصيل فقط، والاستلام إن فعّله الفرع في طرق الطلب (نقطة الاستلام). وغيره كل الأنواع.
     *
     * @return list<string>
     */
    public static function services(Branch $branch): array
    {
        if (! $branch->isCloud()) {
            // ما يقدّمه الفرع من «أنواع الطلب» في إعدادات الطاولات (TAS-3699)، بترتيب الأنواع، وبلا إعداد = الأنواع كلها
            $set = array_values(array_intersect(array_keys(RestaurantOrder::SERVICES), (array) ($branch->pos_services ?? [])));

            return $set ?: array_keys(RestaurantOrder::SERVICES);
        }

        return ['delivery', ...(MenuOrdering::settings($branch)['pickup']['on'] ? ['pickup'] : [])];
    }

    /** أنواع الطلب التي يظهر فيها حقل العميل في لوحة الطلب (TAS-3699): الافتراضي كلها، والتاجر يخفيه لما لا يحتاجه (السحابي يبقيه دائمًا) */
    public static function customerField(Branch $branch): array
    {
        $off = $branch->isCloud() ? [] : (array) ($branch->pos_customer_off ?? []);

        return array_values(array_diff(self::services($branch), $off));
    }

    /** إعداد خريطة عنوان التوصيل في نقطة البيع: موقع الفرع ومناطق توصيله (نفس حساب المنيو) */
    public static function mapConfig(Branch $branch): array
    {
        return ['shop' => MenuOrdering::origin($branch),
            'zones' => MenuOrdering::settings($branch)['delivery']['zones']];
    }

    private function fill(RestaurantOrder $order, CashRegister $register, array $data): void
    {
        $allowed = self::services($register->branch);
        $service = $data['service'] ?? $order->service ?? $allowed[0];
        // الطلب القائم يبقى بنوعه (مثل طلب وصل من المتجر)، والجديد أو المتغير بالأنواع المتاحة في الفرع فقط
        if ($service !== $order->service && ! in_array($service, $allowed, true)) {
            throw ValidationException::withMessages(['service' => __('نوع الطلب «:s» غير متاح في هذا الفرع.', ['s' => RestaurantOrder::serviceName($service)])]);
        }
        $tableId = $service === 'dine_in' && ! empty($data['table_id']) ? (int) $data['table_id'] : null;
        if ($tableId) {
            $table = DiningTable::query()->where(['branch_id' => $register->branch_id, 'is_active' => true])->find($tableId)
                ?? throw ValidationException::withMessages(['table_id' => __('الطاولة غير موجودة في هذا الفرع.')]);
            // منطقة الجلوس بلا ترقيم (TAS-3937) تأخذ طلبات كثيرة معًا، فلا تُحجز
            $busy = $table->open_seating ? null : RestaurantOrder::query()->where(['dining_table_id' => $table->id, 'status' => 'open'])->whereKeyNot($order->id ?? 0)->value('number');
            if ($busy) {
                throw ValidationException::withMessages(['table_id' => __('«:table» مشغولة بالطلب رقم :n. افتحه من «الطاولات» أو اختر طاولة أخرى.', ['table' => $table->name, 'n' => $busy])]);
            }
        }
        // طريقة الجلوس (TAS-3703): الوحدة المنظمة من طريقة مفعّلة، والطريقة الحرة يكتب الكاشير رقمها أو اسمها
        $branch = $register->branch;
        $seatType = null;
        $seatLabel = null;
        if ($tableId) {
            $seatType = $table->unit_type ?: 'table';
            if (! in_array($seatType, Seating::listTypes($branch), true) && $tableId !== $order->dining_table_id) {
                throw ValidationException::withMessages(['table_id' => __('«:unit» غير متاحة في هذا الفرع.', ['unit' => Seating::plural($seatType)])]);
            }
            // وصف المكان في المنطقة اختياري (اسم الزبون، «قرب النافذة»، رقم بطاقة الطلب)، ويبقى كما هو إن لم يُرسل والمنطقة نفسها
            if ($table->open_seating) {
                $seatLabel = array_key_exists('seat_label', $data) ? (mb_substr(trim((string) $data['seat_label']), 0, 50) ?: null)
                    : ($tableId === $order->dining_table_id ? $order->seat_label : null);
            }
        } elseif ($service === 'dine_in' && trim((string) ($data['seat_label'] ?? '')) !== '') {
            $seatType = $data['seat_type'] ?? null;
            if (! Seating::isFree($branch, $seatType) && ! ($seatType === $order->seat_type && $order->seat_label)) {
                throw ValidationException::withMessages(['seat_label' => __('اختر :unit من القائمة.', ['unit' => Seating::unit($branch, $seatType)])]);
            }
            $seatLabel = mb_substr(trim((string) $data['seat_label']), 0, 50);
        }
        $order->fill([
            'service' => $service, 'dining_table_id' => $tableId, 'seat_type' => $seatType, 'seat_label' => $seatLabel,
            'guests' => $service === 'dine_in' && ! empty($data['guests']) ? (int) $data['guests'] : null,
            'party_id' => $data['party_id'] ?? $order->party_id,
            'notes' => array_key_exists('notes', $data) ? ($data['notes'] ?: null) : $order->notes,
        ]);
        $order->delivery = in_array($service, RestaurantOrder::CONTACT, true) ? $this->delivery($order, $data, $service, $register->branch) : null;
        if ($service === 'pickup' && ! ($order->delivery['phone'] ?? null)) {
            throw ValidationException::withMessages(['delivery.phone' => __('اختر العميل أو اكتب جواله لطلب الاستلام.')]);
        }
    }

    /**
     * بيانات التوصيل: ما كتبه الكاشير، وما تُرك فارغًا يُكمل من ملف العميل (جواله وعنوان التوصيل الافتراضي).
     * الطلب المحفوظ يحتفظ ببياناته إذا لم تُرسل من جديد (تطبيق النادل لا يرسلها).
     */
    private function delivery(RestaurantOrder $order, array $data, string $service, Branch $branch): ?array
    {
        $in = array_key_exists('delivery', $data) ? (array) $data['delivery'] : ($order->delivery ?? []);
        // car وspot للاستلام من السيارة، وmap موقع الزبون، وlandmark العلامة المميزة، وzone منطقة التوصيل (تُحسب هنا لا من الطلب)
        $keys = $service === 'pickup' ? ['name', 'phone', 'time', 'car', 'spot'] : ['name', 'phone', 'address', 'landmark', 'map', 'time'];
        $d = array_map(fn ($k) => is_string($in[$k] ?? null) ? (mb_substr(trim($in[$k]), 0, 300) ?: null) : null, array_combine($keys, $keys));
        if ($service === 'delivery') {
            $d = array_merge($d, $this->location($in, $branch)); // الموقع من الخريطة يستبدل رابط الموقع السابق
            // الهدية من المنيو (TAS-3122) تبقى عند تعديل الطلب في نقطة البيع (لا يرسلها الكاشير)
            $d['gift'] = MenuOrdering::gift(['gift' => $in['gift'] ?? $order->delivery['gift'] ?? null]);
        }
        $party = $order->party_id ? Party::query()->with('deliveryAddresses')->find($order->party_id) : null;
        if ($party) {
            $addr = $party->deliveryAddresses->first();
            $d['name'] ??= $service === 'pickup' ? $party->name : ($addr?->contact_name ?: $party->name);
            $d['phone'] ??= $service === 'pickup' ? $party->phone : ($addr?->phone ?: $party->phone);
            if ($service === 'delivery') {
                $d['address'] ??= $addr ? (collect([$addr->label, $addr->line()])->filter()->implode(' — ') ?: null) : null;
            }
        }

        return array_filter($d) ?: null;
    }

    /**
     * موقع التوصيل من الخريطة (TAS-2997): lat وlng، والمنطقة من مناطق توصيل الفرع (الأقل رسومًا عند التداخل)،
     * والموقع خارجها مرفوض إذا عرّف الفرع مناطق. بلا موقع يبقى العنوان النصي وحده كما كان.
     *
     * @return array{lat?: float, lng?: float, zone?: string, map?: string}
     */
    private function location(array $in, Branch $branch): array
    {
        $lat = $in['lat'] ?? null;
        $lng = $in['lng'] ?? null;
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return [];
        }
        [$lat, $lng] = [round((float) $lat, 6), round((float) $lng, 6)];
        if (abs($lat) > 90 || abs($lng) > 180) {
            throw ValidationException::withMessages(['delivery.lat' => __('موقع التوصيل غير صالح. حدده من الخريطة مرة أخرى.')]);
        }
        $zones = MenuOrdering::settings($branch)['delivery']['zones'];
        $zone = $zones ? MenuOrdering::zoneFor($branch, $zones, $lat, $lng) : null;
        if ($zones && ! $zone) {
            throw ValidationException::withMessages(['delivery.lat' => __('موقع العميل خارج مناطق توصيل الفرع. اختر موقعًا داخلها أو غيّر نوع الطلب.')]);
        }

        return array_filter(['lat' => $lat, 'lng' => $lng, 'zone' => $zone['name'] ?? null, 'map' => 'https://maps.google.com/?q='.$lat.','.$lng], fn ($v) => $v !== null);
    }

    /** ما يُرسل للمطبخ من جديد لا يكون صنفًا نفد في الفرع (الملغى والمطلوب قبل نفاده يمرّان) */
    private function assertAvailable(int $branchId, array $ticketLines): void
    {
        $out = SoldOutItem::ids($branchId);
        foreach ($ticketLines as $l) {
            if (empty($l['void']) && in_array((int) $l['pid'], $out, true)) {
                throw ValidationException::withMessages(['items' => __('«:name» نفد اليوم. احذفه من الطلب أو ألغِ «نفد» من نافذة الطاولات.', ['name' => $l['name']])]);
            }
        }
    }

    /** طلب المتجر الإلكتروني يُعدَّل ويُحصَّل من شاشة الطلبات الإلكترونية لا من نقطة البيع */
    private function assertLocal(RestaurantOrder $order): void
    {
        if ($order->online_order_id) {
            throw ValidationException::withMessages(['order' => __('هذا طلب إلكتروني. يُحصَّل من «طلبات المتجر الإلكتروني».')]);
        }
        if ($order->awaitsDelivery()) {
            throw ValidationException::withMessages(['order' => __('الطلب رقم :n مدفوع إلكترونيًا من المنيو، فلا تُعدَّل أصنافه ولا يُدفع مرة أخرى. سلّمه من «الطاولات» لتصدر فاتورته.', ['n' => $order->number])]);
        }
    }

    private function assertOpen(RestaurantOrder $order, ?int $revision): void
    {
        if ($order->status !== 'open') {
            throw ValidationException::withMessages(['order' => __('الطلب رقم :n أُغلق مسبقًا (:status).', ['n' => $order->number, 'status' => $order->status === 'paid' ? __('مدفوع') : __('ملغى')])]);
        }
        if ($revision !== null && $revision !== (int) $order->revision) {
            throw ValidationException::withMessages(['order' => __('عُدّل الطلب رقم :n من جهاز آخر. افتحه من «الطاولات» مرة أخرى لتظهر آخر نسخة.', ['n' => $order->number])]);
        }
    }

    /**
     * سطور الطلب الجديدة مقابل ما أُرسل للمطبخ. السطر يُعرَّف بالصنف والوحدة والإضافات والملاحظة، فتغيير الملاحظة أو الإضافات = إلغاء القديم وإضافة الجديد.
     *
     * @return array{0: list<array>, 1: list<array>}
     */
    private function diff(int $establishmentId, array $old, array $lines): array
    {
        $ids = array_unique(array_map(fn ($l) => (int) $l['product_id'], $lines));
        $products = $ids ? Product::with('units', 'modifierGroups')->where('establishment_id', $establishmentId)->whereIn('id', $ids)->get()->keyBy('id') : collect();
        $items = [];
        foreach ($lines as $l) {
            $p = $products[(int) $l['product_id']] ?? throw ValidationException::withMessages(['items' => __('صنف غير موجود في الطلب.')]);
            $unit = ! empty($l['unit_id']) ? $p->units->firstWhere('id', (int) $l['unit_id']) : null;
            $note = trim((string) ($l['note'] ?? ''));
            $mods = Modifiers::resolve($p, array_key_exists('modifiers', $l) ? (array) ($l['modifiers'] ?? []) : null);
            $modIds = Modifiers::ids($mods);
            sort($modIds);
            $key = $p->id.'|'.($unit?->id ?? '').'|'.$note.($modIds ? '|m'.implode(',', $modIds) : '');
            $qty = round((float) $l['quantity'], 3);
            // الإضافة المجانية (TAS-3965) خاصية للسطر لا تدخل مفتاحه: تُحفظ وتظهر في التذكرة، وتُصرف عند الدفع
            $free = ! empty($l['free']) ? FreeItems::normalize($establishmentId, (array) $l['free']) : [];
            if (isset($items[$key])) {
                $items[$key]['quantity'] = round($items[$key]['quantity'] + $qty, 3);
                if ($free) {
                    $items[$key]['free'] = [...($items[$key]['free'] ?? []), ...$free];
                }

                continue;
            }
            $items[$key] = array_filter([
                'key' => $key, 'product_id' => $p->id, 'unit_id' => $unit?->id, 'name' => $p->name, 'unit' => $unit?->name ?? Product::unitLabel($p->unit),
                'quantity' => $qty, 'price' => isset($l['price']) ? round((float) $l['price'], 4) : null, 'discount' => round((float) ($l['discount'] ?? 0), 2) ?: null,
                'note' => $note ?: null, 'modifiers' => $mods ?: null, 'free' => $free ?: null,
            ], fn ($v) => $v !== null);
        }
        $sent = [];
        foreach ($old as $o) {
            $sent[$o['key']] = ['qty' => (float) ($o['sent'] ?? $o['quantity']), 'line' => $o];
        }
        $ticket = [];
        foreach ($items as $key => $i) {
            $d = round($i['quantity'] - ($sent[$key]['qty'] ?? 0), 3);
            if ($d > 0) {
                $note = implode(' · ', array_filter([$i['note'] ?? null, FreeItems::summary($i['free'] ?? null)])) ?: null;
                $ticket[] = ['pid' => $i['product_id'], 'name' => $i['name'], 'unit' => $i['unit'], 'qty' => $d, 'note' => $note, 'mods' => Modifiers::text($i['modifiers'] ?? null) ?: null];
            } elseif ($d < 0) {
                $ticket[] = ['pid' => $i['product_id'], 'name' => $i['name'], 'unit' => $i['unit'], 'qty' => -$d, 'note' => $i['note'] ?? null, 'mods' => Modifiers::text($i['modifiers'] ?? null) ?: null, 'void' => true];
            }
        }
        foreach ($sent as $key => $s) {
            if (! isset($items[$key]) && $s['qty'] > 0) {
                $ticket[] = ['pid' => $s['line']['product_id'], 'name' => $s['line']['name'], 'unit' => $s['line']['unit'] ?? null, 'qty' => $s['qty'], 'note' => $s['line']['note'] ?? null, 'mods' => Modifiers::text($s['line']['modifiers'] ?? null) ?: null, 'void' => true];
            }
        }

        $ticket = array_map(fn ($t) => $t['mods'] ? $t : array_diff_key($t, ['mods' => 1]), $ticket); // الإضافات في التذكرة متى وُجدت فقط

        return [array_values(array_map(fn ($i) => $i + ['sent' => $i['quantity']], $items)), $ticket];
    }

    /**
     * تذاكر المطبخ: تذكرة لكل قسم حسب تصنيف الصنف (بترتيب الأقسام، والمطبخ العام أخيرًا)،
     * والتصنيف الجاهز (skip_kitchen) لا يصل المطبخ. بلا أقسام = تذكرة واحدة كما كانت.
     * التذكرة المجمّعة (TAS-3704) والطباعة الواحدة: تذكرة واحدة للمطبخ العام، وأصنافها مرتبة بالأقسام وكل صنف يحمل اسم قسمه
     * (station، والفارغ = المطبخ العام) ليُطبع عنوان القسم فوق أصنافه.
     *
     * @return list<KitchenTicket>
     */
    private function ticket(RestaurantOrder $order, array $lines, ?User $user): array
    {
        if (! $lines) {
            return [];
        }
        $route = Product::query()->whereIn('products.id', array_unique(array_column($lines, 'pid')))
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->leftJoin('kitchen_stations', fn ($j) => $j->on('kitchen_stations.id', '=', 'categories.kitchen_station_id')->where('kitchen_stations.is_active', true))
            ->get(['products.id', 'products.sku', 'categories.skip_kitchen', 'kitchen_stations.id as station_id', 'kitchen_stations.sort as station_sort', 'kitchen_stations.name as station_name'])->keyBy('id');
        $groups = [];
        foreach ($lines as $l) {
            $r = $route[$l['pid']] ?? null;
            if ($r?->skip_kitchen || $r?->sku === 'DELIVERY') { // رسوم التوصيل ليست صنفًا يُحضَّر
                continue;
            }
            $sid = $r?->station_id ? (int) $r->station_id : 0;
            $groups[$sid]['sort'] = $sid ? [0, (int) $r->station_sort, $sid] : [1, 0, 0];
            $groups[$sid]['name'] = $sid ? (string) $r->station_name : '';
            $groups[$sid]['items'][] = array_diff_key($l, ['pid' => 1]);
        }
        uasort($groups, fn ($a, $b) => $a['sort'] <=> $b['sort']);
        if ($groups && self::combinedTicket($order->branch)) {
            $titled = count($groups) > 1; // قسم واحد: لا حاجة إلى عنوان
            $items = [];
            foreach ($groups as $g) {
                foreach ($g['items'] as $i) {
                    $items[] = $titled ? $i + ['station' => $g['name']] : $i;
                }
            }
            $groups = [0 => ['items' => $items]];
        }
        $seq = (int) $order->tickets()->max('seq') + 1; // رقم الإرسال: تذاكر الأقسام من الإرسال نفسه تحمل الرقم نفسه
        $tickets = [];
        foreach ($groups as $sid => $g) {
            $tickets[] = KitchenTicket::create([
                'establishment_id' => $order->establishment_id, 'branch_id' => $order->branch_id, 'restaurant_order_id' => $order->id,
                'kitchen_station_id' => $sid ?: null, 'seq' => $seq, 'items' => $g['items'], 'user_id' => $user?->id,
            ]);
        }
        Printing::queueTickets($tickets, $user); // الأقسام التي تستلم على طابعة: طابور الفرع (TAS-2886)

        return $tickets;
    }
}
