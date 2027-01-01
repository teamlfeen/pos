<?php

namespace App\Delivery;

use App\Models\AccountTransfer;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\DeliveryChannel;
use App\Models\DeliveryItemLink;
use App\Models\DeliveryOrder;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\User;
use App\Services\AccountTransferService;
use App\Services\RestaurantOrders;
use App\Services\SaleService;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * تطبيقات توصيل الأكل (TAS-3065): كل المنصات في شاشة واحدة بدل جهاز لكل تطبيق.
 * الوارد: الطلب يُسجَّل «جديدًا» ويُقبل (يدويًا أو تلقائيًا) فيصير طلب مطعم «توصيل» وتذكرة مطبخ، ثم «جاهز» (من المطبخ أو الشاشة)،
 * ثم «استلمه المندوب» فتصدر فاتورته محوّلةً إلى حساب مستحقات المنصة، وتُسوّى المستحقات بتحويل إلى البنك وعمولة المنصة رسومًا.
 * الصادر: القبول والرفض والجاهزية والإيقاف المؤقت ونفاد الصنف تصل المنصة، وخطؤها يُسجَّل ولا يوقف العمل في الفرع.
 */
class DeliveryApps
{
    public function __construct(private readonly SaleService $sales, private readonly RestaurantOrders $restaurant) {}

    public function connector(DeliveryChannel $channel): Connector
    {
        return match ($channel->connector) {
            'deliverect' => app(DeliverectConnector::class),
            default => app(DirectConnector::class),
        };
    }

    /** طلب وارد من webhook القناة. يرجّع الطلب أو null إذا تُجوهل الإشعار */
    public function receive(DeliveryChannel $channel, Request $request): ?DeliveryOrder
    {
        $o = $this->connector($channel)->parse((array) $request->json()->all());
        if ($o['event'] === 'ignore' || $o['id'] === '') {
            return null;
        }
        // رابط Deliverect واحد للفرع تصل منه كل المنصات: القناة حسب channelLink
        if ($o['store_ref'] && $o['store_ref'] !== $channel->store_ref) {
            $channel = DeliveryChannel::query()->where(['branch_id' => $channel->branch_id, 'connector' => $channel->connector, 'store_ref' => $o['store_ref'], 'is_active' => true])->first() ?? $channel;
        }
        $existing = DeliveryOrder::query()->where(['delivery_channel_id' => $channel->id, 'external_id' => $o['id']])->first();
        if ($o['event'] === 'cancel') {
            return $existing ? $this->cancelled($existing, __('ألغته :platform', ['platform' => $channel->label()])) : null;
        }
        if ($existing) {
            return $existing;
        }

        try {
            $order = DeliveryOrder::create([
                'establishment_id' => $channel->establishment_id, 'branch_id' => $channel->branch_id, 'delivery_channel_id' => $channel->id, 'platform' => $channel->platform,
                'external_id' => mb_substr($o['id'], 0, 80), 'display_id' => mb_substr($o['display_id'] ?: $o['id'], 0, 40), 'status' => 'new',
                'customer_name' => self::cut($o['customer_name'], 120), 'customer_phone' => self::cut($o['customer_phone'], 40),
                'address' => self::cut($o['address'], 500), 'notes' => self::cut($o['notes'], 500),
                'items' => $this->map($channel, $o['lines']),
                'subtotal' => $o['subtotal'], 'discount' => $o['discount'], 'delivery_fee' => $o['delivery_fee'], 'total' => $o['total'], 'paid' => $o['paid'],
                'prep_minutes' => $o['prep_minutes'], 'pickup_at' => $o['pickup_at'], 'payload' => (array) $request->json()->all(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return DeliveryOrder::query()->where(['delivery_channel_id' => $channel->id, 'external_id' => $o['id']])->first();
        }
        $channel->forceFill(['last_order_at' => now()])->save();
        if ($channel->auto_accept && ! $order->unmapped()) {
            try {
                $this->accept($order, null);
            } catch (ValidationException) {
                // يبقى «جديدًا» في الشاشة ليقبله الفرع
            }
        }

        return $order->fresh();
    }

    /** يربط سطور المنصة بأصناف المنيو: الربط المحفوظ، ثم SKU الصنف، ثم باركوده */
    public function map(DeliveryChannel $channel, array $lines): array
    {
        $refs = array_values(array_unique(array_filter(array_column($lines, 'external_id'))));
        $linked = DeliveryItemLink::query()->where(['establishment_id' => $channel->establishment_id, 'platform' => $channel->platform])->whereIn('external_id', $refs)->pluck('product_id', 'external_id');
        $products = Product::query()->where(['establishment_id' => $channel->establishment_id, 'is_active' => true])
            ->where(fn ($q) => $q->whereIn('sku', $refs)->orWhereHas('barcodes', fn ($b) => $b->whereIn('barcode', $refs)))->with('barcodes:id,product_id,barcode')->get(['id', 'sku']);
        $bySku = [];
        foreach ($products as $p) {
            foreach ([$p->sku, ...$p->barcodes->pluck('barcode')->all()] as $code) {
                if ($code !== null && $code !== '') {
                    $bySku[(string) $code] ??= $p->id;
                }
            }
        }

        return array_map(fn ($l) => $l + ['product_id' => $linked[$l['external_id']] ?? $bySku[$l['external_id']] ?? null], $lines);
    }

    /** ربط رمز المنصة بصنف من الشاشة، ويُطبَّق على كل الطلبات الجديدة التي فيها الرمز */
    public function link(int $establishmentId, string $platform, string $ref, int $productId): void
    {
        DeliveryItemLink::query()->updateOrCreate(['establishment_id' => $establishmentId, 'platform' => $platform, 'external_id' => $ref], ['product_id' => $productId]);
        DeliveryOrder::query()->where(['establishment_id' => $establishmentId, 'platform' => $platform, 'status' => 'new'])->get()
            ->each(function (DeliveryOrder $o) use ($ref, $productId) {
                $o->items = array_map(fn ($i) => $i['external_id'] === $ref ? ['product_id' => $productId] + $i : $i, $o->items ?? []);
                $o->save();
            });
    }

    /** قبول الطلب: طلب مطعم وتذكرة مطبخ، ووقت التحضير يصل المنصة */
    public function accept(DeliveryOrder $order, ?User $user, ?int $minutes = null): DeliveryOrder
    {
        $order = DB::transaction(function () use ($order, $user, $minutes) {
            $o = DeliveryOrder::query()->with('channel', 'branch')->lockForUpdate()->findOrFail($order->id);
            $this->assertStatus($o, ['new']);
            if ($missing = $o->unmapped()) {
                throw ValidationException::withMessages(['items' => __('اربط أصناف المنصة بأصناف المنيو أولًا: :items', ['items' => implode('، ', array_column($missing, 'name'))])]);
            }
            $minutes ??= $o->prep_minutes ?: $o->channel->prep_minutes;
            $o->fill(['status' => 'accepted', 'accepted_at' => now(), 'user_id' => $user?->id, 'prep_minutes' => $minutes, 'pickup_at' => now()->addMinutes($minutes)])->save();
            $restaurant = $this->restaurant->fromDelivery($o, $user);
            if ($restaurant) {
                $o->forceFill(['restaurant_order_id' => $restaurant->id])->save();
            }

            return $o;
        });
        $this->push($order, 'accepted');

        return $order;
    }

    public function reject(DeliveryOrder $order, ?User $user, string $reason): DeliveryOrder
    {
        $this->transition($order, ['new'], ['status' => 'rejected', 'cancelled_at' => now(), 'user_id' => $user?->id, 'reason' => mb_substr($reason, 0, 200)]);
        $this->push($order, 'rejected', $reason);

        return $order;
    }

    public function ready(DeliveryOrder $order, ?User $user = null): DeliveryOrder
    {
        $this->transition($order, ['accepted'], ['status' => 'ready', 'ready_at' => now()]);
        $this->push($order, 'ready');

        return $order;
    }

    /** المطبخ أنهى كل تذاكر طلب المنصة: «جاهز للاستلام» تلقائيًا */
    public function kitchenReady(RestaurantOrder $restaurant, ?User $actor): void
    {
        $order = DeliveryOrder::query()->find($restaurant->delivery_order_id);
        $pending = $restaurant->tickets()->whereNotIn('status', ['ready', 'served'])->get()
            ->filter(fn ($t) => collect($t->items ?? [])->contains(fn ($i) => empty($i['void'])));
        if ($order && $order->status === 'accepted' && $pending->isEmpty()) {
            $this->ready($order, $actor);
        }
    }

    /**
     * استلمه المندوب: فاتورة بأسعار المنصة (وخصم المطعم موزعًا على السطور ورسوم التوصيل إن كانت للمطعم)،
     * مدفوعة تحويلًا إلى حساب مستحقات المنصة، وتغلق طلب المطعم.
     */
    public function complete(DeliveryOrder $order, User $user, CashRegister $register): Invoice
    {
        if ((int) $register->branch_id !== (int) $order->branch_id) {
            throw ValidationException::withMessages(['cash_register_id' => __('الطلب يُفوتر من صندوق في فرعه.')]);
        }

        $invoice = DB::transaction(function () use ($order, $user, $register) {
            $o = DeliveryOrder::query()->with('channel.account')->lockForUpdate()->findOrFail($order->id);
            $this->assertStatus($o, ['accepted', 'ready']);
            if ($o->unmapped()) {
                throw ValidationException::withMessages(['items' => __('اربط أصناف المنصة بأصناف المنيو أولًا: :items', ['items' => implode('، ', array_column($o->unmapped(), 'name'))])]);
            }
            $account = $o->channel->account;
            if (! $account || ! $account->is_active) {
                throw ValidationException::withMessages(['financial_account_id' => __('اختر حساب مستحقات :platform في إعدادات تطبيقات التوصيل.', ['platform' => $o->channel->label()])]);
            }
            $data = [
                'type' => 'simplified', 'items' => $this->invoiceItems($o),
                'notes' => mb_substr(implode(' — ', array_filter([$o->channel->label().' #'.$o->display_id, $o->customer_name])), 0, 500),
            ];
            // الإجمالي كما سيصدر (الضريبة حسب إعداد المنشأة) ليُحوَّل كاملًا إلى حساب المنصة
            $total = round(array_sum(array_column($this->sales->priceLines($register->branch->establishment, $data['items'], (int) $register->branch_id), 'line_total')), 2);
            $invoice = $this->sales->create($register, $data + ['payments' => [[
                'method' => 'transfer', 'amount' => $total, 'financial_account_id' => $account->id, 'reference' => $o->channel->label().' '.$o->display_id,
            ]]], $user);
            $invoice->forceFill(['meta' => array_merge($invoice->meta ?? [], ['delivery' => ['platform' => $o->platform, 'order' => $o->display_id]])])->save();
            $o->fill(['status' => 'completed', 'invoice_id' => $invoice->id, 'completed_at' => now(), 'ready_at' => $o->ready_at ?? now()])->save();
            $this->restaurant->closeDelivery($o, $invoice);

            return $invoice;
        });
        $this->push($order->fresh(), 'completed');

        return $invoice;
    }

    /** @return list<array{product_id: int, quantity: float, price: float, discount?: float}> */
    private function invoiceItems(DeliveryOrder $o): array
    {
        $items = array_values(array_map(fn ($i) => ['product_id' => (int) $i['product_id'], 'quantity' => (float) $i['quantity'], 'price' => (float) $i['price']], $o->items));
        // خصم المطعم يُوزَّع على السطور بنسبة قيمتها، والباقي من التقريب على آخر سطر
        $discount = min((float) $o->discount, array_sum(array_map(fn ($i) => $i['price'] * $i['quantity'], $items)));
        if ($discount > 0) {
            $gross = array_sum(array_map(fn ($i) => $i['price'] * $i['quantity'], $items));
            $left = $discount;
            foreach ($items as $k => $i) {
                $share = $k === array_key_last($items) ? $left : round($discount * ($i['price'] * $i['quantity']) / $gross, 2);
                $items[$k]['discount'] = round(min($share, $i['price'] * $i['quantity']), 2);
                $left = round($left - $items[$k]['discount'], 2);
            }
        }
        if ((float) $o->delivery_fee > 0) {
            $items[] = ['product_id' => SaleService::deliveryProduct($o->establishment_id)->id, 'quantity' => 1, 'price' => (float) $o->delivery_fee];
        }

        return $items;
    }

    /** المنصة ألغت الطلب: يُلغى طلب المطعم وما وصل المطبخ بتذكرة إلغاء. المفوتر يبقى وفاتورته تُرتجع يدويًا */
    public function cancelled(DeliveryOrder $order, string $reason, ?array $allowed = null): DeliveryOrder
    {
        DB::transaction(function () use ($order, $reason, $allowed) {
            // الحالة وطلب المطعم والفاتورة من الصف المقفول: قبول أو فوترة تزامنا مع الإلغاء لا يضيعان (BUG-4339)
            $o = DeliveryOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($allowed) {
                $this->assertStatus($o, $allowed);
            } elseif (in_array($o->status, ['cancelled', 'rejected'], true)) {
                return;
            }
            if ($o->restaurant_order_id && ($r = RestaurantOrder::query()->whereKey($o->restaurant_order_id)->where('status', 'open')->first())) {
                $this->restaurant->cancel($r, null);
            }
            $o->fill(['status' => $o->invoice_id ? $o->status : 'cancelled', 'cancelled_at' => now(), 'reason' => mb_substr($reason, 0, 200)])->save();
        });

        return $order->refresh();
    }

    /** إلغاء من الفرع بعد القبول (نفد صنف، عطل): يُلغى طلب المطعم ويصل الإلغاء المنصة */
    public function cancel(DeliveryOrder $order, User $user, string $reason): DeliveryOrder
    {
        $this->cancelled($order, $reason, ['accepted', 'ready']);
        $order->forceFill(['user_id' => $user->id])->save();
        $this->push($order, 'cancelled', $reason);

        return $order;
    }

    /** إيقاف كل منصات الفرع (أو منصة واحدة) لمدة بالدقائق، وnull = استئناف */
    public function pause(Branch $branch, ?int $minutes, ?int $channelId = null): Collection
    {
        $until = $minutes ? now()->addMinutes($minutes) : null;

        return DeliveryChannel::query()->where(['branch_id' => $branch->id, 'is_active' => true])->when($channelId, fn ($q) => $q->whereKey($channelId))->get()
            ->each(function (DeliveryChannel $c) use ($until) {
                $c->forceFill(['paused_until' => $until])->save();
                $this->attempt($c, fn () => $this->connector($c)->pause($c, $until));
            });
    }

    /** نفد الصنف في الفرع (أو عاد): يُوقف في كل منصات الفرع حتى نهاية اليوم */
    public function soldOut(Branch $branch, int $productId, bool $out, ?CarbonInterface $until = null): void
    {
        $product = Product::query()->with('barcodes:id,product_id,barcode')->find($productId);
        if (! $product) {
            return;
        }
        DeliveryChannel::query()->where(['branch_id' => $branch->id, 'is_active' => true])->get()
            ->each(function (DeliveryChannel $c) use ($product, $out, $until) {
                $refs = DeliveryItemLink::query()->where(['establishment_id' => $c->establishment_id, 'platform' => $c->platform, 'product_id' => $product->id])->pluck('external_id')->all();
                $refs = $refs ?: array_values(array_filter([$product->sku]));
                $this->attempt($c, fn () => $this->connector($c)->snooze($c, $refs, $out, $until));
            });
    }

    /**
     * تسوية مستحقات المنصة: المبلغ المحوَّل إلى البنك، وعمولة المنصة رسوم تحويل (مصروف)، فينقص رصيد المستحقات بمجموعهما.
     */
    public function settle(DeliveryChannel $channel, User $user, array $data): AccountTransfer
    {
        if (! $channel->financial_account_id) {
            throw ValidationException::withMessages(['financial_account_id' => __('اختر حساب مستحقات :platform أولًا.', ['platform' => $channel->label()])]);
        }

        return app(AccountTransferService::class)->create([
            'from_account_id' => $channel->financial_account_id, 'to_account_id' => (int) $data['to_account_id'],
            'amount' => (float) $data['amount'], 'fee' => (float) ($data['commission'] ?? 0),
            'transfer_date' => $data['date'] ?? null, 'reference' => $data['reference'] ?? null,
            'notes' => __('تسوية :platform', ['platform' => $channel->label()]).(! empty($data['commission']) ? ' — '.__('العمولة رسوم التحويل') : ''),
        ], $user);
    }

    /**
     * المبيعات حسب المنصة في فترة: عدد الطلبات المستلمة وقيمة فواتيرها، والعمولة المتوقعة بنسبة كل منصة، والصافي، والمرفوض والملغي.
     *
     * @return list<array{platform: string, label: string, orders: int, total: float, commission: float, net: float, rejected: int, avg_prep: ?float}>
     */
    public function report(int $establishmentId, CarbonInterface $from, CarbonInterface $to, ?int $branchId = null): array
    {
        $rows = DeliveryOrder::query()->with('channel:id,commission_rate', 'invoice:id,total')->where('establishment_id', $establishmentId)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->whereBetween('created_at', [$from, $to])->get(['id', 'platform', 'delivery_channel_id', 'invoice_id', 'status', 'total', 'accepted_at', 'ready_at']);

        return $rows->groupBy('platform')->map(function (Collection $g, string $platform) {
            // مبيعات المطعم = الفاتورة (بعد خصمه، وخصم المنصة عليها)، والعمولة بنسبة كل منصة منها
            $done = $g->where('status', 'completed');
            $sale = fn ($o) => (float) ($o->invoice?->total ?? $o->total);
            $total = round((float) $done->sum($sale), 2);
            $commission = round((float) $done->sum(fn ($o) => $sale($o) * (float) ($o->channel?->commission_rate ?? 0) / 100), 2);
            $prep = $g->filter(fn ($o) => $o->accepted_at && $o->ready_at)->map(fn ($o) => $o->accepted_at->diffInMinutes($o->ready_at));

            return [
                'platform' => $platform, 'label' => DeliveryChannel::name($platform), 'orders' => $done->count(), 'total' => $total,
                'commission' => $commission, 'net' => round($total - $commission, 2), 'rejected' => $g->whereIn('status', ['rejected', 'cancelled'])->count(),
                'avg_prep' => $prep->isNotEmpty() ? round((float) $prep->avg(), 1) : null,
            ];
        })->sortByDesc('total')->values()->all();
    }

    private function push(DeliveryOrder $order, string $status, ?string $reason = null): void
    {
        $order->loadMissing('channel');
        $ok = $this->attempt($order->channel, fn () => $this->connector($order->channel)->status($order, $status, $reason));
        $order->forceFill(['sync_error' => $ok ? null : $order->channel->last_error])->save();
    }

    /** نداء المنصة: الخطأ يُسجَّل على القناة ولا يوقف العمل في الفرع. حساب التجربة (بيانات العرض) لا يتصل بالمنصة */
    private function attempt(DeliveryChannel $channel, callable $call): bool
    {
        if ($channel->credential('demo')) {
            return true;
        }
        try {
            $call();

            return true;
        } catch (Throwable $e) {
            report($e);
            $channel->forceFill(['last_error' => Str::limit($e->getMessage(), 490)])->save();

            return false;
        }
    }

    /** ينقل الطلب من حالة مسموحة بعد قفل صفه، ثم يحدّث النسخة الممرَّرة (BUG-4339) */
    private function transition(DeliveryOrder $order, array $allowed, array $fields): void
    {
        DB::transaction(function () use ($order, $allowed, $fields) {
            $o = DeliveryOrder::query()->lockForUpdate()->findOrFail($order->id);
            $this->assertStatus($o, $allowed);
            $o->fill($fields)->save();
        });
        $order->refresh();
    }

    private function assertStatus(DeliveryOrder $order, array $allowed): void
    {
        if (! in_array($order->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => __('الطلب :status.', ['status' => __(DeliveryOrder::STATUSES[$order->status] ?? $order->status)])]);
        }
    }

    private static function cut(?string $v, int $n): ?string
    {
        $v = $v !== null ? trim($v) : null;

        return $v === null || $v === '' ? null : mb_substr($v, 0, $n);
    }
}
