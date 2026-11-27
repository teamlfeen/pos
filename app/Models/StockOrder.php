<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** أمر مخزون: تعبئة يدوية (إدخال) / إنتاج (يخصم المكونات ويضيف المنتج) / إتلاف (إخراج) */
class StockOrder extends Model
{
    public const TYPES = ['fill' => 'تعبئة مخزون', 'production' => 'أمر إنتاج', 'waste' => 'إتلاف'];

    public const WASTE_REASONS = ['expired' => 'منتهي الصلاحية', 'damaged' => 'تالف / مكسور', 'lost' => 'مفقود', 'sample' => 'عينات / استخدام داخلي', 'other' => 'أخرى'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['items' => 'array', 'total_cost' => 'decimal:2'];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
