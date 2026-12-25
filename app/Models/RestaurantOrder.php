<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Services\MenuOrdering;
use App\Services\Seating;
use App\Wallet\OrderPass;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

/**
 * طلب المطعم: يُفتح من نقطة البيع (طاولة أو سفري أو توصيل)، ويُرسل إلى المطبخ على دفعات،
 * ويُغلق بفاتورة البيع عند الدفع. items = سطور السلة، وsent = ما وصل منها إلى المطبخ.
 */
class RestaurantOrder extends Model
{
    use HasPublicId;

    /** استلام = طلب بالهاتف (أو أونلاين) يُحضَّر ويأتي الزبون لأخذه في وقت يحدده */
    public const SERVICES = ['dine_in' => 'محلي', 'takeaway' => 'سفري', 'pickup' => 'استلام', 'delivery' => 'توصيل'];

    /** الأنواع التي تحمل بيانات الزبون (الاسم والجوال، والعنوان للتوصيل، ووقت الاستلام للاستلام) في عمود delivery */
    public const CONTACT = ['pickup', 'delivery'];

    /** متى يدفع الزبون لكل نوع طلب، والافتراضي: المحلي بعد الأكل، والسفري قبل التحضير، والاستلام والتوصيل عند الاستلام */
    public const PAY_DEFAULTS = ['dine_in' => 'after', 'takeaway' => 'before', 'pickup' => 'after', 'delivery' => 'after'];

    protected $guarded = ['id'];

    /** إغلاق الطلب أو إلغاؤه أو جدولته: تُحدَّث بطاقة الطلب في محفظة الزبون (TAS-3936) */
    protected static function booted(): void
    {
        static::updated(function (self $o) {
            if ($o->wasChanged(['status', 'held'])) {
                OrderPass::sync($o->id);
            }
        });
    }


    protected function casts(): array
    {
        return ['items' => 'array', 'delivery' => 'array', 'total' => 'decimal:2', 'closed_at' => 'datetime', 'release_at' => 'datetime', 'held' => 'boolean'];
    }

    /** @return array<string, 'before'|'after'> قاعدة الدفع لكل نوع طلب (establishments.settings.restaurant_pay) */
    public static function payRules(Establishment $est): array
    {
        $set = (array) ($est->settings['restaurant_pay'] ?? []);

        return array_merge(self::PAY_DEFAULTS, array_intersect_key(array_filter($set, fn ($v) => in_array($v, ['before', 'after'], true)), self::PAY_DEFAULTS));
    }

    public static function payFirst(Establishment $est, string $service): bool
    {
        return (self::payRules($est)[$service] ?? 'after') === 'before';
    }

    /** في الطلب أصناف أضافها النادل لم يرسلها الكاشير إلى المطبخ بعد (الإرسال اليدوي والطباعة الواحدة، TAS-2969) */
    public function awaitsCashier(): bool
    {
        return ! $this->held && collect($this->items ?? [])->contains(fn ($i) => (float) $i['quantity'] - (float) ($i['sent'] ?? $i['quantity']) > 0.0005);
    }

    /** طلب المنيو المدفوع إلكترونيًا الذي أنشأ هذا الطلب (TAS-3389) */
    /** طلب المنيو الذي أنشأ هذا الطلب (مدفوعًا أو لا) */
    public function menuRequest(): HasOne
    {
        return $this->hasOne(TableRequest::class)->whereNotNull('service');
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class);
    }

    public function prepaidRequest(): HasOne
    {
        return $this->hasOne(TableRequest::class)->whereNotNull('paid_at');
    }

    /** مدفوع مسبقًا من المنيو وبانتظار التسليم (TAS-3398): الفاتورة تصدر عند تسليمه لا عند الدفع */
    public function awaitsDelivery(): bool
    {
        return $this->status === 'open' && ! $this->invoice_id && $this->prepaidRequest !== null;
    }

    /**
     * المدفوع الذي لم يكتمل فعلًا (TAS-3930): رُد مبلغ فاتورته كاملًا بإشعارات دائن، أو رفضه المطبخ أو ألغاه وينتظر المرتجع.
     * لا يُعد «مكتملًا»، فله تبويب «المرتجعة» (و$yes = false للمكتمل حقًّا).
     */
    public function scopeReturned(Builder $q, bool $yes = true): Builder
    {
        $refunded = fn ($w) => $w->select(DB::raw(1))->from('invoices as ri')->whereColumn('ri.id', 'restaurant_orders.invoice_id')
            ->whereRaw("(SELECT COALESCE(SUM(cn.total), 0) FROM invoices cn WHERE cn.original_invoice_id = ri.id AND cn.kind = 'credit_note' AND cn.status = 'issued') + 0.01 >= ri.total");
        $rejected = fn ($w) => $w->select(DB::raw(1))->from('order_events as oe')->whereColumn('oe.restaurant_order_id', 'restaurant_orders.id')->whereIn('oe.event', ['rejected', 'cancelled']);
        $match = fn ($w) => $w->whereExists($refunded)->orWhereExists($rejected);

        return $q->where('status', 'paid')->when($yes, fn ($w) => $w->where($match), fn ($w) => $w->whereNot($match));
    }

    /**
     * أرقام الطلب الأخرى على التذكرة (TAS-3931): الفاتورة إن صدرت، ورقم طلب القناة الذي يعرفه الزبون (المنيو أو المتجر أو تطبيق التوصيل).
     * @return list<array{0: string, 1: string}> [التسمية مترجمة، الرقم]
     */
    public function refs(): array
    {
        $refs = [];
        if ($this->invoice_id && $this->invoice) {
            $refs[] = [__('الفاتورة'), (string) $this->invoice->number];
        }
        if ($this->delivery_order_id && $this->deliveryOrder) {
            $refs[] = [$this->deliveryOrder->channel?->label() ?? $this->deliveryOrder->platform, (string) $this->deliveryOrder->display_id];
        } elseif ($this->online_order_id && $this->onlineOrder) {
            $refs[] = [__('طلب المتجر'), (string) $this->onlineOrder->number];
        } elseif ($this->menuRequest) {
            $refs[] = [__('طلب المنيو'), \App\Support\MenuReceipt::ref($this->menuRequest)];
        }

        return $refs;
    }

    /** جهة الطلب على تذكرة المطبخ بتسميتها (TAS-3934): «الكاشير: الاسم»، أو المتجر الإلكتروني، أو المنيو، أو تطبيق التوصيل */
    public function sender(?string $by): ?string
    {
        if ($this->delivery_order_id && $this->deliveryOrder) {
            return $this->deliveryOrder->channel?->label() ?? $this->deliveryOrder->platform;
        }
        if ($this->online_order_id) {
            return __('المتجر الإلكتروني');
        }
        if ($this->menuRequest) {
            return __('المنيو');
        }

        return $by ? __('الكاشير: :name', ['name' => $by]) : null;
    }

    /** آخر تحديث للطلب أو لتذكرته (TAS-3931) */
    public function lastUpdate(?KitchenTicket $ticket = null): \Illuminate\Support\Carbon
    {
        return collect([$this->updated_at, $ticket?->updated_at])->filter()->max();
    }

    /** حالة الطلب المغلق كما تظهر في صفحة الطلبات: cancelled أو returned (رُد كاملًا) أو rejected (ينتظر المرتجع) أو partial أو paid */
    public function closedState(): ?string
    {
        if ($this->status === 'cancelled') {
            return 'cancelled';
        }
        if ($this->status !== 'paid') {
            return null;
        }
        $returns = $this->invoice?->returnState();

        return match (true) {
            $returns === 'full' => 'returned',
            (bool) ($this->kitchen_rejected ?? OrderEvent::query()->where('restaurant_order_id', $this->id)->whereIn('event', ['rejected', 'cancelled'])->exists()) => 'rejected',
            $returns === 'partial' => 'partial',
            default => 'paid',
        };
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function deliveryOrder(): BelongsTo
    {
        return $this->belongsTo(DeliveryOrder::class);
    }

    public function onlineOrder(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(KitchenTicket::class);
    }

    public function serviceLabel(): string
    {
        return self::serviceName($this->service);
    }

    /** اسم نوع الطلب بلغة الواجهة: «استلام» نوعَ طلب هو Pickup، لا Receive كما في استلام البضاعة (TAS-3699) */
    public static function serviceName(string $key): string
    {
        return $key === 'pickup' && ! app()->isLocale('ar') ? __('استلام (نوع طلب)') : __(self::SERVICES[$key] ?? $key);
    }

    /** «طاولة 3» أو «سفري» — للعرض في الشاشات والطباعة */
    public function place(): string
    {
        return $this->seatName() ?? $this->serviceLabel();
    }

    /** مكان الطلب المحلي (TAS-3703): اسم الوحدة المنظمة، أو الإدخال الحر باسم طريقته («جلسة 4»)، وإلا null */
    public function seatName(): ?string
    {
        if ($this->service !== 'dine_in') {
            return null;
        }
        if ($this->diningTable) { // المنطقة بلا ترقيم: «الجلسات الخارجية · قرب النافذة» (TAS-3937)
            return implode(' · ', array_filter([$this->diningTable->name, $this->diningTable->open_seating ? $this->seat_label : null]));
        }

        return $this->seat_label ? Seating::freeName($this->branch, $this->seat_type, $this->seat_label) : null;
    }

    /** سطر الزبون المقروء: الاسم — الجوال — العنوان (التوصيل) أو وقت الاستلام */
    public function deliveryLine(): ?string
    {
        return self::deliveryText($this->contact());
    }

    /** بيانات الزبون لطلب الاستلام أو التوصيل */
    public function contact(): ?array
    {
        return in_array($this->service, self::CONTACT, true) ? $this->delivery : null;
    }

    public static function deliveryText(?array $d): ?string
    {
        $time = ($d['time'] ?? null) ? __('الاستلام :time', ['time' => $d['time']]) : null;

        $spot = ($d['spot'] ?? null) ? __('الموقف: :s', ['s' => $d['spot']]) : null;

        $zone = ($d['zone'] ?? null) ? __('منطقة :z', ['z' => $d['zone']]) : null;

        $gift = ($d['gift'] ?? null) ? MenuOrdering::giftText($d['gift']) : null;

        return collect([$d['name'] ?? null, $d['phone'] ?? null, $d['car'] ?? null, $spot, $gift, $d['address'] ?? null, $d['landmark'] ?? null, $zone, $time])->filter()->implode(' — ') ?: null;
    }
}
