<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** دفعة صنف في موقع: رقم الدفعة وتاريخ الانتهاء والكمية المتبقية */
class StockBatch extends Model
{
    use HasPublicId;

    public const SOON_DAYS = 30;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expires_on' => DateOnly::class, 'received_on' => DateOnly::class, 'quantity' => 'decimal:3'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function moves(): HasMany
    {
        return $this->hasMany(StockBatchMove::class);
    }

    /** expired | soon | ok | none */
    public function state(): string
    {
        if (! $this->expires_on) {
            return 'none';
        }
        $today = now(config('app.display_timezone'))->startOfDay();

        return match (true) {
            $this->expires_on->lt($today) => 'expired',
            $this->expires_on->lte($today->copy()->addDays(self::SOON_DAYS)) => 'soon',
            default => 'ok',
        };
    }

    public function daysLeft(): ?int
    {
        return $this->expires_on ? (int) now(config('app.display_timezone'))->startOfDay()->diffInDays($this->expires_on, false) : null;
    }
}
