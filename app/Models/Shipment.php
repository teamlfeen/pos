<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * شحنة لدى شركة الشحن والتوصيل (TAS-3370): رقم البوليصة ورمز التتبع العام، والمرسل والمستلم، وطريقة التسليم، والقطع
 * بأوزانها وأبعادها، والسعر من قائمة الأسعار، والحالة وسجلها. الانتقال بين الحالات في App\Courier\Shipments.
 */
class Shipment extends Model
{
    use HasPublicId;

    public const STATUSES = [
        'created' => 'بانتظار الاستلام',
        'picked_up' => 'استُلمت من المرسل',
        'at_hub' => 'في مركز الفرز',
        'in_transit' => 'في الطريق',
        'out_for_delivery' => 'خرجت للتوصيل',
        'ready_for_pickup' => 'جاهزة للاستلام',
        'delivered' => 'سُلِّمت',
        'failed' => 'تعذّر التسليم',
        'returning' => 'في طريق العودة إلى المرسل',
        'returned' => 'أُعيدت إلى المرسل',
        'cancelled' => 'أُلغيت',
    ];

    /** الحالات المنتهية: لا انتقال بعدها */
    public const FINAL = ['delivered', 'returned', 'cancelled'];

    public const PAYERS = ['sender' => 'المرسِل', 'receiver' => 'المستلِم'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'created', 'method' => 'door', 'payer' => 'sender', 'pieces_count' => 1, 'attempts' => 0];

    protected function casts(): array
    {
        return ['price_breakdown' => 'array', 'extra' => 'array', 'status_at' => 'datetime', 'delivered_at' => 'datetime',
            'actual_weight' => 'float', 'volumetric_weight' => 'float', 'chargeable_weight' => 'float', 'declared_value' => 'float',
            'cod_amount' => 'float', 'price' => 'float', 'pod' => 'array', 'cod_collected' => 'float',
            'hold_until' => 'datetime', 'hold_extended' => 'boolean', 'reminded_at' => 'datetime'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(ShipmentType::class, 'shipment_type_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withTrashed();
    }

    public function rateCard(): BelongsTo
    {
        return $this->belongsTo(RateCard::class);
    }

    public function origin(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class, 'origin_point_id');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class, 'destination_point_id');
    }

    public function current(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class, 'current_point_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function pieces(): HasMany
    {
        return $this->hasMany(ShipmentPiece::class)->orderBy('seq');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ShipmentEvent::class)->orderBy('id');
    }

    public function compartment(): BelongsTo
    {
        return $this->belongsTo(LockerCompartment::class, 'locker_compartment_id');
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(CourierRun::class, 'run_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function scans(): HasMany
    {
        return $this->hasMany(ShipmentScan::class)->orderBy('id');
    }

    public function manifests(): BelongsToMany
    {
        return $this->belongsToMany(Manifest::class)->withPivot('received_at');
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    public function methodLabel(): string
    {
        return __(ShipmentType::METHODS[$this->method] ?? $this->method);
    }

    public function isFinal(): bool
    {
        return in_array($this->status, self::FINAL, true);
    }

    /** رابط التتبع العام للمستلم والمرسل */
    public function trackUrl(): string
    {
        return route('shipment.track', $this->token);
    }

    /** الاسم مختصرًا لصفحة التتبع العامة (الاسم الأول وحرف من الثاني) */
    public static function maskName(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];

        return trim(($parts[0] ?? '').(isset($parts[1]) ? ' '.mb_substr($parts[1], 0, 1).'.' : ''));
    }
}
