<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Location extends Model
{
    use HasPublicId, SoftDeletes;

    public const TYPES = ['showroom' => 'معرض', 'warehouse' => 'مستودع', 'service_center' => 'مركز صيانة'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_sellable' => 'boolean', 'is_active' => 'boolean', 'settings' => 'array'];
    }

    /** إعداد حجز المواعيد لمركز الصيانة (أيام الأسبوع 0 = الأحد) */
    public function booking(): array
    {
        return array_merge(['on' => false, 'from' => '09:00', 'to' => '21:00', 'slot' => 30, 'capacity' => 1, 'days' => [0, 1, 2, 3, 4, 6]], $this->settings['booking'] ?? []);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'stock_levels')
            ->withPivot(['quantity', 'reorder_level'])
            ->withTimestamps();
    }
}
