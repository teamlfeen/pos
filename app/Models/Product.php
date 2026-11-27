<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'cost' => 'decimal:4',
            'vat_rate' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public const WARRANTY_BY = ['store' => 'المحل', 'agent' => 'الوكيل'];

    /** رموز الوحدات القديمة → اسمها؛ أي نص آخر يظهر كما هو */
    public const UNIT_CODES = ['pcs' => 'حبة', 'box' => 'علبة', 'carton' => 'كرتون', 'kg' => 'كجم', 'g' => 'جرام', 'l' => 'لتر', 'm' => 'متر'];

    public static function unitLabel(?string $unit): string
    {
        return self::UNIT_CODES[$unit] ?? (string) $unit;
    }

    public function warrantyAgent(): BelongsTo
    {
        return $this->belongsTo(WarrantyAgent::class);
    }

    public function hasWarranty(): bool
    {
        return (int) $this->warranty_months > 0;
    }

    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class);
    }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'stock_levels')
            ->withPivot(['quantity', 'reorder_level'])
            ->withTimestamps();
    }

    /** مكونات الصنف المصنّع (BOM): الكمية لكل وحدة واحدة من المنتج */
    public function components(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_components', 'product_id', 'component_id')->withPivot('quantity');
    }

    public function isStocked(): bool
    {
        return $this->type === 'stock';
    }
}
