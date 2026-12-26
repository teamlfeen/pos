<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** مكتبة منتجات جاهزة على مستوى المنصة لنشاط أو أكثر (TAS-2978) */
class ProductLibrary extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['kinds' => 'array', 'is_active' => 'boolean', 'barcode_lookup' => 'boolean', 'sync' => 'array', 'synced_at' => 'datetime'];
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
