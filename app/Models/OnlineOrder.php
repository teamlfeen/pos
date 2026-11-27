<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** طلب من المتجر الإلكتروني: الدفع عند الاستلام، يحجز المخزون بعد القبول، ويتحول فاتورة عند التسليم */
class OnlineOrder extends Model
{
    public const STATUSES = [
        'new' => 'جديد',
        'accepted' => 'قيد التجهيز',
        'ready' => 'جاهز',
        'out_for_delivery' => 'مع المندوب',
        'completed' => 'مكتمل',
        'cancelled' => 'ملغي',
    ];

    public const TONES = [
        'new' => 'badge badge-warn', 'accepted' => 'badge', 'ready' => 'badge badge-good',
        'out_for_delivery' => 'badge', 'completed' => 'badge badge-good', 'cancelled' => 'badge badge-bad',
    ];

    public const FULFILMENTS = ['pickup' => 'استلام من الفرع', 'delivery' => 'توصيل'];

    /** الحالات اللي تحجز المخزون (مقبولة وما انفوترت) */
    public const HOLDING = ['accepted', 'ready', 'out_for_delivery'];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(function (OnlineOrder $order) {
            $order->public_token ??= Str::random(40);
        });
    }

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2', 'delivery_fee' => 'decimal:2', 'total' => 'decimal:2',
            'assigned_at' => 'datetime', 'delivered_at' => 'datetime', 'settled_at' => 'datetime', 'collected_amount' => 'decimal:2',
            'accepted_at' => 'datetime', 'ready_at' => 'datetime', 'out_at' => 'datetime', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime',
        ];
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

    public function items(): HasMany
    {
        return $this->hasMany(OnlineOrderItem::class);
    }

    public function isOpen(): bool
    {
        return ! in_array($this->status, ['completed', 'cancelled'], true);
    }

    /** خطوات التتبع للعميل: [المفتاح، العنوان، الوقت] حسب طريقة الاستلام */
    public function timeline(): array
    {
        $steps = [['new', 'استلمنا طلبك', $this->created_at], ['accepted', 'قيد التجهيز', $this->accepted_at], ['ready', $this->fulfilment === 'delivery' ? 'جاهز للتوصيل' : 'جاهز للاستلام', $this->ready_at]];
        if ($this->fulfilment === 'delivery') {
            $steps[] = ['out_for_delivery', 'مع المندوب', $this->out_at];
        }
        $steps[] = ['completed', $this->fulfilment === 'delivery' ? 'تم التوصيل' : 'تم الاستلام', $this->completed_at];

        return $steps;
    }

    /** بنود الطلب كما تُرسل للبيع (السعر والعرض مثبّتين وقت الطلب) */
    public function saleItems(): array
    {
        return $this->items->map(fn (OnlineOrderItem $i) => [
            'product_id' => $i->product_id, 'unit_id' => $i->product_unit_id, 'quantity' => (float) $i->quantity,
            'price' => (float) $i->price, 'discount' => (float) $i->discount,
        ])->all();
    }
}
