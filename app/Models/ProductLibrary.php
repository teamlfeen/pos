<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

/** مكتبة منتجات جاهزة على مستوى المنصة لنشاط أو أكثر (TAS-2978) */
class ProductLibrary extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['kinds' => 'array', 'is_active' => 'boolean', 'barcode_lookup' => 'boolean', 'sync' => 'array', 'synced_at' => 'datetime'];
    }

    /** تغيير أنشطة مكتبة أو تفعيلها يظهر في قوائم التجار فورًا (ProductLibrary::offered، BUG-5145) */
    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('product-libraries-kinds'));
        static::deleted(fn () => Cache::forget('product-libraries-kinds'));
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProductLibraryItem::class);
    }

    public function label(): string
    {
        return app()->getLocale() === 'en' && $this->name_en ? $this->name_en : $this->name;
    }
}
