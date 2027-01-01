<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** خانة في خزانة ذكية (TAS-3370): المقاس بأبعاده القصوى، والحالة، والتبريد */
class LockerCompartment extends Model
{
    /** المقاس => [الاسم، الطول×العرض×الارتفاع بالسنتيمتر] */
    public const SIZES = ['S' => ['صغيرة', [40, 30, 10]], 'M' => ['متوسطة', [40, 30, 20]], 'L' => ['كبيرة', [40, 30, 40]], 'XL' => ['كبيرة جدًا', [60, 40, 60]]];

    public const STATUSES = ['free' => 'فارغة', 'reserved' => 'محجوزة', 'occupied' => 'مشغولة', 'disabled' => 'معطّلة'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'free', 'is_cold' => false];

    protected function casts(): array
    {
        return ['is_cold' => 'boolean', 'open_requested_at' => 'datetime'];
    }

    public function point(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class, 'service_point_id');
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /** هل تتسع الخانة لقطعة بأبعادها (بأي اتجاه)؟ */
    public static function fits(string $size, array $dims): bool
    {
        $box = self::SIZES[$size][1] ?? null;
        if (! $box) {
            return false;
        }
        rsort($box);
        $dims = array_map('floatval', array_values($dims));
        rsort($dims);

        return collect($dims)->every(fn ($d, $i) => $d <= ($box[$i] ?? 0));
    }
}
