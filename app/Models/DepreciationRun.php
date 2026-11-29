<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/** ترحيل إهلاك شهر واحد لكل الأصول (قيد واحد) */
class DepreciationRun extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['total' => 'decimal:2'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(AssetDepreciation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function entry(): MorphOne
    {
        return $this->morphOne(JournalEntry::class, 'source')->where('source_kind', 'depreciation');
    }

    public function monthLabel(): string
    {
        return PayrollRun::monthName($this->month);
    }
}
