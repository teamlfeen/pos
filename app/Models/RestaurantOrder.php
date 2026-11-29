<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * طلب المطعم: يُفتح من نقطة البيع (طاولة أو سفري أو توصيل)، ويُرسل إلى المطبخ على دفعات،
 * ويُغلق بفاتورة البيع عند الدفع. items = سطور السلة، وsent = ما وصل منها إلى المطبخ.
 */
class RestaurantOrder extends Model
{
    public const SERVICES = ['dine_in' => 'محلي', 'takeaway' => 'سفري', 'delivery' => 'توصيل'];

    /** متى يدفع الزبون لكل نوع طلب، والافتراضي: المحلي بعد الأكل، والسفري قبل التحضير، والتوصيل عند الاستلام */
    public const PAY_DEFAULTS = ['dine_in' => 'after', 'takeaway' => 'before', 'delivery' => 'after'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['items' => 'array', 'delivery' => 'array', 'total' => 'decimal:2', 'closed_at' => 'datetime', 'held' => 'boolean'];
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
        return __(self::SERVICES[$this->service] ?? $this->service);
    }

    /** «طاولة 3» أو «سفري» — للعرض في الشاشات والطباعة */
    public function place(): string
    {
        return $this->service === 'dine_in' && $this->diningTable ? $this->diningTable->name : $this->serviceLabel();
    }

    /** سطر التوصيل المقروء: الاسم — الجوال — العنوان */
    public function deliveryLine(): ?string
    {
        return self::deliveryText($this->service === 'delivery' ? $this->delivery : null);
    }

    public static function deliveryText(?array $d): ?string
    {
        return collect([$d['name'] ?? null, $d['phone'] ?? null, $d['address'] ?? null])->filter()->implode(' — ') ?: null;
    }
}
