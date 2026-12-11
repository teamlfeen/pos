<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * كشف تحميل بين محطتين (TAS-3370، المرحلة 3): مفتوح تُضاف إليه الشحنات بالمسح، ثم أُرسل (شحناته في الطريق)، ثم استُلم في
 * الوجهة (وما لم يُمسح فيها ناقص). المنطق في App\Courier\Operations.
 */
class Manifest extends Model
{
    use HasPublicId;

    public const STATUSES = ['open' => 'قيد التحميل', 'dispatched' => 'في الطريق', 'received' => 'استُلم'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return ['dispatched_at' => 'datetime', 'received_at' => 'datetime'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class, 'from_point_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class, 'to_point_id');
    }

    public function shipments(): BelongsToMany
    {
        return $this->belongsToMany(Shipment::class)->withPivot('received_at')->orderBy('manifest_shipment.id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }
}
