<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Services\OnlineOrderService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** طلب من المتجر الإلكتروني: الدفع عند الاستلام، يحجز المخزون بعد القبول، ويتحول فاتورة عند التسليم */
class OnlineOrder extends Model
{
    use HasPublicId;

    public const STATUSES = [
        'new' => 'جديد',
        'accepted' => 'قيد التجهيز',
        'ready' => 'جاهز',
        'out_for_delivery' => 'مع المندوب',
        'completed' => 'مكتمل',
        'cancelled' => 'ملغي',
        'preorder' => 'طلب مسبق', // ينتظر وصول المنتج (TAS-2878)
        'pending_payment' => 'بانتظار الدفع', // لا يصل التاجر حتى يتأكد الدفع الإلكتروني (TAS-2771)
        'unpaid' => 'لم يكتمل الدفع',
    ];

    public const TONES = [
        'new' => 'badge badge-warn', 'accepted' => 'badge', 'ready' => 'badge badge-good',
        'out_for_delivery' => 'badge', 'completed' => 'badge badge-good', 'cancelled' => 'badge badge-bad',
        'pending_payment' => 'badge badge-warn', 'unpaid' => 'badge', 'preorder' => 'badge',
    ];

    public const FULFILMENTS = ['pickup' => 'استلام من الفرع', 'delivery' => 'توصيل', 'digital' => 'تسليم رقمي'];

    /** الحالات اللي تحجز المخزون (مقبولة وما انفوترت) */
    public const HOLDING = ['accepted', 'ready', 'out_for_delivery'];

    /** طلبات لم يكتمل دفعها الإلكتروني: لا تظهر للتاجر ولا في التقارير */
    public const UNPAID = ['pending_payment', 'unpaid'];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(function (OnlineOrder $order) {
            $order->public_token ??= Str::random(40);
        });
        // وصول الشحنة (BUG-4247): من التتبع الآلي أو إشعار الشركة أو التحديث اليدوي، يُسجَّل وقت التوصيل مرة واحدة
        static::saving(function (OnlineOrder $order) {
            // استلام الشركة للشحنة (BUG-4592): أول حالة بعد «أُنشئت البوليصة» (استلام، أو في الطريق، أو تسليم…)، والإلغاء ليس استلامًا
            if ($order->shipping_carrier_id && $order->isDirty('shipment_status') && ! in_array($order->shipment_status, [null, 'created', 'cancelled'], true) && ! $order->picked_at) {
                $order->picked_at = now();
            }
            if ($order->shipping_carrier_id && $order->isDirty('shipment_status') && $order->shipment_status === 'delivered' && ! $order->delivered_at) {
                // وقت آخر حدث في سجل الشحنة (حدث التسليم لدى الشركة)، وإلا وقت معرفتنا به
                $last = collect($order->shipment_events ?? [])->pluck('at')->filter()->map(function ($at) {
                    try {
                        return \Illuminate\Support\Carbon::parse($at);
                    } catch (\Throwable) {
                        return null;
                    }
                })->filter(fn ($at) => $at && ! $at->isFuture())->max();
                $order->delivered_at = $last ?? now();
            }
        });
        // أدوات التسويق (TAS-4162): الشراء المؤكد يُرسل من الخادم مرة واحدة، وإلغاء طلب احتُسب شراؤه استرداد كامل
        static::saved(function (OnlineOrder $order) {
            if ($order->wasRecentlyCreated || $order->wasChanged('status')) {
                DB::afterCommit(fn () => $order->status === 'cancelled' && $order->wasChanged('status')
                    ? \App\Marketing\ServerEvents::refunded($order, (float) $order->total)
                    : \App\Marketing\ServerEvents::purchased($order));
            }
        });
        // طلب متجر جديد أو تغيّر حالته: بطاقة الموظف في المحفظة (TAS-3938)
        static::created(fn (OnlineOrder $order) => \App\Wallet\StaffPass::fromOnline($order, true));
        static::updated(function (OnlineOrder $order) {
            if ($order->wasChanged('status')) {
                \App\Wallet\StaffPass::fromOnline($order, false);
            }
        });
        // فاتورة الطلب المشحون بعد التسليم لا قبله (BUG-4955): عند وصول الشحنة تصدر فاتورة المدفوع آليًا،
        // والمرتجعة تعيد الطلب «جاهزًا» بلا فاتورة. بعد حفظ المعاملة، فلا يُفسد خطأُ الفاتورة تحديثَ الشحنة
        static::saved(function (OnlineOrder $order) {
            if (! $order->shipping_carrier_id || $order->status !== 'out_for_delivery' || $order->invoice_id) {
                return;
            }
            if ($order->wasChanged('delivered_at') && $order->delivered_at) {
                DB::afterCommit(fn () => app(OnlineOrderService::class)->autoInvoice($order));
            } elseif ($order->wasChanged('shipment_status') && $order->shipment_status === 'returned' && ! $order->delivered_at) {
                DB::afterCommit(fn () => app(OnlineOrderService::class)->shipmentReturned($order));
            }
        });
    }

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2', 'delivery_fee' => 'decimal:2', 'total' => 'decimal:2', 'paid_online' => 'boolean', 'holds_stock' => 'boolean',
            'assigned_at' => 'datetime', 'delivered_at' => 'datetime', 'settled_at' => 'datetime', 'collected_amount' => 'decimal:2',
            'pickup_split' => 'boolean', 'lat' => 'float', 'lng' => 'float', 'weight' => 'float', 'shipment_events' => 'array', 'address_meta' => 'array', 'shipped_at' => 'datetime', 'tracked_at' => 'datetime',
            'accepted_at' => 'datetime', 'ready_at' => 'datetime', 'out_at' => 'datetime', 'picked_at' => 'datetime', 'arrived_at' => 'datetime', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime', 'removed_items' => 'array', 'customer_notes' => 'array', 'gift' => 'array', 'deliver_on' => 'date',
            'preorder' => 'boolean', 'preorder_eta' => 'date', 'pay_amount' => 'decimal:2', 'balance_used' => 'decimal:2', 'deposit_paid' => 'decimal:2', 'preorder_arrived_at' => 'datetime', 'attribution' => 'array', 'marketing_events' => 'array',
        ];
    }

    public function carrier(): BelongsTo
    {
        return $this->belongsTo(ShippingCarrier::class, 'shipping_carrier_id');
    }

    /** الحالة للعرض: «مع شركة الشحن» بدل «مع المندوب» للطلب المشحون، و«تم التوصيل» حين تصل شحنته قبل الفاتورة */
    public function statusLabel(): string
    {
        if ($this->stage() === 'delivered') {
            return __('تم التوصيل');
        }
        if ($this->awaitingPickup()) {
            return __('بانتظار استلام شركة الشحن');
        }

        return $this->status === 'out_for_delivery' && $this->shipping_carrier_id ? __('مع شركة الشحن') : __(self::STATUSES[$this->status] ?? (string) $this->status);
    }

    /** المرحلة في خط الحالة: الطلب المشحون الذي وصلت شحنته (BUG-4247) في «تم التوصيل» حتى تصدر فاتورته */
    public function stage(): string
    {
        return match (true) {
            $this->status === 'out_for_delivery' && $this->shipping_carrier_id && $this->delivered_at => 'delivered',
            $this->status === 'out_for_delivery' && $this->shipping_carrier_id && $this->picked_at => 'with_carrier',
            // المنتجات الرقمية المسلَّمة كلها بعد الدفع (BUG-5113): وصلت العميل، والفاتورة وحدها تبقى للمتجر
            $this->status === 'new' && $this->digitalDelivered() => 'completed',
            default => (string) $this->status,
        };
    }

    /** صدرت البوليصة ولم تستلم الشركة الشحنة بعد (BUG-4592) */
    public function awaitingPickup(): bool
    {
        return $this->stage() === 'out_for_delivery' && $this->shipping_carrier_id;
    }

    public function trackingUrl(): ?string
    {
        return $this->awb && $this->carrier ? \App\Shipping\Carriers::driver($this->carrier)->trackingUrl($this->awb) : null;
    }

    public function hasPin(): bool
    {
        return $this->lat !== null && $this->lng !== null;
    }

    /** رابط الخريطة: بالإحداثيات لو العميل حدد موقعه، وإلا بنص العنوان */
    public function mapUrl(): ?string
    {
        if ($this->hasPin()) {
            return 'https://www.google.com/maps/search/?api=1&query='.round($this->lat, 6).','.round($this->lng, 6);
        }

        return $this->address ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($this->address) : null;
    }

    /** يطلع الإحداثيات من نص فيه رابط خرائط أو «lat,lng» (مشاركة الموقع من واتساب/خرائط Google) */
    public static function coordsFrom(?string $text): ?array
    {
        if (blank($text)) {
            return null;
        }
        $patterns = ['~[@=/](-?\d{1,2}\.\d{3,})\s*,\s*(-?\d{1,3}\.\d{3,})~', '~!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)~', '~(?<![\d.])(-?\d{1,2}\.\d{4,})\s*,\s*(-?\d{1,3}\.\d{4,})~'];
        foreach ($patterns as $re) {
            if (preg_match($re, urldecode($text), $m)) {
                [$lat, $lng] = [(float) $m[1], (float) $m[2]];
                if (abs($lat) <= 90 && abs($lng) <= 180 && ($lat || $lng)) {
                    return [round($lat, 7), round($lng, 7)];
                }
            }
        }

        return null;
    }

    /** مع المندوب وتعدّى مدة المنطقة */
    public function isLate(): bool
    {
        return $this->stage() === 'out_for_delivery' && $this->out_at && $this->eta_minutes && $this->out_at->copy()->addMinutes($this->eta_minutes)->isPast();
    }

    /** رسالة واتساب جاهزة من المندوب للعميل لما يوصل */
    public function arrivalWhatsappUrl(?string $driverName = null): string
    {
        $msg = __('مرحبًا :customer، معك :driver من :store. وصلت إلى موقعك ومعي طلبك :number. المبلغ المطلوب :amount :cur (نقد أو شبكة).', [
            'cur' => \App\Support\Currency::text($this->store?->establishment?->currency),
            'customer' => $this->customer_name, 'driver' => $driverName ?: __('المندوب'), 'store' => $this->store?->name ?? __('المتجر'),
            'number' => $this->number, 'amount' => number_format((float) $this->total, 2),
        ]);

        return 'https://wa.me/966'.ltrim(substr((string) $this->customer_phone, 1), '0').'?text='.rawurlencode($msg);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(OnlineStore::class, 'online_store_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(OnlinePayment::class, 'online_payment_id');
    }

    /** طريقة الدفع للعرض: عند الاستلام، أو الإلكترونية (البطاقات البنكية، تابي، تمارا) */
    public function paymentLabel(): string
    {
        if ($this->payment_method === 'lfeen_pay') {
            return 'LFEEN Pay';
        }

        return $this->payment_method ? __(\App\Services\StorePayments::METHODS[$this->payment_method][0] ?? $this->payment_method) : __('الدفع عند الاستلام');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(AccountTransfer::class, 'driver_settlement_id');
    }

    /** نقد حصّله المندوب ولسه ما سلّمه للصندوق */
    public function inCustody(): bool
    {
        return $this->collected_method === 'cash' && ! $this->driver_settlement_id;
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    /** الموظف الذي أدخل الطلب يدويًا (TAS-3924) */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** روابط LFEEN Pay للطلب (TAS-2824) */
    public function payRequests(): HasMany
    {
        return $this->hasMany(PayRequest::class);
    }

    /** ملفات وروابط سُلِّمت للعميل (TAS-2928) */
    public function deliverables(): HasMany
    {
        return $this->hasMany(OrderDeliverable::class)->orderBy('id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OnlineOrderItem::class);
    }

    /** مسودة توصيل يحدد العميل عنوانها وطريقة توصيلها من رابط الدفع (TAS-4033) قبل أن يدفع */
    public function awaitsAddress(): bool
    {
        return $this->fulfilment === 'delivery' && $this->status === 'pending_payment' && blank($this->address) && $this->lat === null;
    }

    /** ما يُدفع إلكترونيًا عند الطلب: العربون في الطلب المسبق (TAS-2878)، وإلا الإجمالي */
    public function payNow(): float
    {
        return $this->pay_amount !== null ? (float) $this->pay_amount : (float) $this->total;
    }

    /** المدفوع إلكترونيًا مسبقًا */
    public function prepaid(): float
    {
        return $this->paid_online ? min((float) $this->total, $this->payNow()) : 0.0;
    }

    /** ما يُحصَّل عند الاستلام: بعد المدفوع إلكترونيًا والمحجوز من الرصيد المدفوع مسبقًا (TAS-3372) وعربون الطلب اليدوي (TAS-3924) */
    public function dueOnDelivery(): float
    {
        return round(max(0, (float) $this->total - $this->prepaid() - (float) $this->balance_used - (float) $this->deposit_paid), 2);
    }

    /** دُفع كله قبل التسليم: إلكترونيًا أو من الرصيد أو بهما */
    public function settledUpfront(): bool
    {
        return ($this->paid_online || (float) $this->balance_used > 0 || (float) $this->deposit_paid > 0) && $this->dueOnDelivery() <= 0;
    }

    /** طلب شركة الشحن قبل وصول شحنته (BUG-4955): لا تصدر فاتورته ولا يُحصَّل حتى التسليم */
    public function awaitsShipment(): bool
    {
        return $this->shipping_carrier_id && ! $this->delivered_at && $this->isOpen();
    }

    public function isOpen(): bool
    {
        return ! in_array($this->status, ['completed', 'cancelled'], true);
    }

    /**
     * طلب منتجات رقمية جاهزة يُسلَّم فور الدفع بلا تجهيز (BUG-5113). والمنتج «يُجهَّز بعد الطلب»، أو ملاحظة العميل
     * أو ما عبّأه في نموذج الطلب، طلبٌ ينتظر عملًا من المتجر فيمر بمراحل التنفيذ
     */
    public function digitalGoods(): bool
    {
        return \App\Services\DigitalGoods::instant($this);
    }

    private ?\Illuminate\Support\Carbon $digitalAt = null;

    /** وقت تسليم المنتجات الرقمية إن سُلِّم كل بند في الطلب ولم يُلغَ تسليمه (BUG-5113)، وإلا null */
    public function digitalDelivered(): ?\Illuminate\Support\Carbon
    {
        if ($this->digitalAt || ! $this->id || ! $this->digitalGoods()) {
            return $this->digitalAt;
        }
        $rows = DigitalDelivery::where('online_order_id', $this->id)->whereNull('revoked_at')->get(['online_order_item_id', 'created_at']);
        $all = $this->items->every(fn (OnlineOrderItem $i) => $rows->contains('online_order_item_id', $i->id));

        return $this->digitalAt = $all ? $rows->max('created_at') : null;
    }

    /** خطوات التتبع للعميل: [المفتاح، العنوان، الوقت] حسب طريقة الاستلام */
    public function timeline(): array
    {
        // المنتج الرقمي لا يُجهَّز ولا يُشحن (BUG-5113): يصل فور تأكيد الدفع
        if ($this->digitalGoods()) {
            return [['new', __('استلمنا طلبك'), $this->created_at], ['completed', __('تم التسليم'), $this->digitalDelivered() ?? $this->completed_at]];
        }

        // التسليم الرقمي أو عن بُعد (BUG-4238): لا استلام ولا توصيل، فالخطوات تنفيذ ثم تسليم في صفحة الطلب
        $remote = $this->fulfilment === 'digital';
        $steps = [['new', __('استلمنا طلبك'), $this->created_at], ['accepted', $remote ? __('قيد التنفيذ') : __('قيد التجهيز'), $this->accepted_at],
            ['ready', $remote ? __('جاهز للتسليم') : ($this->fulfilment === 'delivery' ? __('جاهز للتوصيل') : __('جاهز للاستلام')), $this->ready_at]];
        if ($this->fulfilment === 'delivery') {
            $steps[] = ['out_for_delivery', $this->shipping_carrier_id ? __('بانتظار استلام شركة الشحن') : __('مع المندوب'), $this->out_at];
        }
        if ($this->fulfilment === 'delivery' && $this->shipping_carrier_id) {
            // البوليصة وحدها لا تعني الاستلام: «مع شركة الشحن» من أول تحديث للشركة بعدها (BUG-4592)
            $steps[] = ['with_carrier', __('مع شركة الشحن'), $this->picked_at];
            // المشحون: وصول الشحنة خطوة، وإغلاق الطلب بالفاتورة بعد أن تحوّل الشركة المبلغ خطوة أخرى (BUG-4247)
            $steps[] = ['delivered', __('تم التوصيل'), $this->delivered_at];
            $steps[] = ['completed', __('اكتمل الطلب'), $this->completed_at];
        } else {
            $steps[] = ['completed', $remote ? __('تم التسليم') : ($this->fulfilment === 'delivery' ? __('تم التوصيل') : __('تم الاستلام')), $this->completed_at];
        }
        // الطلب المسبق (TAS-2878): يبدأ بانتظار وصول المنتج
        if ($this->preorder) {
            $steps[0] = ['new', __('وصل المنتج'), $this->preorder_arrived_at];
            array_unshift($steps, ['preorder', __('استلمنا طلبك المسبق'), $this->created_at]);
        }

        return $steps;
    }

    /** بنود الطلب كما تُرسل للبيع (السعر والعرض مثبّتين وقت الطلب) */
    public function saleItems(): array
    {
        return $this->items->map(fn (OnlineOrderItem $i) => [
            'product_id' => $i->product_id, 'unit_id' => $i->product_unit_id, 'quantity' => (float) $i->quantity,
            'price' => (float) $i->price, 'discount' => (float) $i->discount,
        ] + ($i->modifiers ? ['modifier_lines' => $i->modifiers] : []))->all();
    }
}
