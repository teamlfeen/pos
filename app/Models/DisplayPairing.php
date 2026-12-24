<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** شاشة عميل على جهاز آخر مربوطة بصندوق (App\Services\CustomerScreens) */
class DisplayPairing extends Model
{
    use HasPublicId;

    public const TTL_MINUTES = 5; // صلاحية رمز الربط قبل إتمامه

    protected $guarded = ['id'];

    protected $hidden = ['token', 'secret', 'code', 'short_code'];

    protected function casts(): array
    {
        return ['code' => 'integer', 'choices' => 'array', 'expires_at' => 'datetime', 'paired_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    public function register(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class, 'cash_register_id')->withoutGlobalScope(CashRegister::CHANNEL);
    }

    /** رمز الربط ما زال قابلًا للمسح أو الاختيار */
    public function isOpen(): bool
    {
        return in_array($this->status, ['pending', 'scanned'], true) && $this->expires_at?->isFuture();
    }
}
