<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Location extends Model
{
    use SoftDeletes;

    public const TYPES = ['showroom' => 'معرض', 'warehouse' => 'مستودع'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_sellable' => 'boolean', 'is_active' => 'boolean'];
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
