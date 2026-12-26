<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * جولة مندوب (TAS-3370، المرحلة 3): شحنات التوصيل للباب من محطة واحدة، تُجهَّز ثم تخرج ثم تُغلق بمبلغ التحصيل الذي سلّمه
 * المندوب. المنطق في App\Courier\Operations.
 */
class CourierRun extends Model
{
    use HasPublicId;

    public const STATUSES = ['open' => 'قيد التجهيز', 'out' => 'خرجت للتوصيل', 'closed' => 'أُغلقت'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'closed_at' => 'datetime', 'cod_expected' => 'float', 'cod_collected' => 'float', 'cod_handed' => 'float', 'last_lat' => 'float', 'last_lng' => 'float', 'last_ping_at' => 'datetime'];
    }

    /** آخر موقع للمندوب إن كانت الجولة خارجة ووصل خلال ربع الساعة الأخيرة (للعرض في صفحة التتبع) */
    public function liveLocation(): ?array
    {
        if ($this->status !== 'out' || $this->last_lat === null || ! $this->last_ping_at || $this->last_ping_at->lt(now()->subMinutes(15))) {
            return null;
        }

        return ['lat' => $this->last_lat, 'lng' => $this->last_lng, 'at' => $this->last_ping_at,
            'url' => 'https://www.google.com/maps?q='.$this->last_lat.','.$this->last_lng];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function point(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class, 'service_point_id');
    }

    /** الشحنات الحالية في الجولة (المسلَّمة تبقى فيها، وغير المسلَّمة تعود إلى المحطة عند الإغلاق) */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class, 'run_id')->orderBy('id');
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    /** الفرق بين ما حصّله المندوب نقدًا وما سلّمه (موجب = عجز عليه) */
    public function shortage(): float
    {
        return $this->cod_handed === null ? 0.0 : round($this->cod_collected - $this->cod_handed, 2);
    }
}
