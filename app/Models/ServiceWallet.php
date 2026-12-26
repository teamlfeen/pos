<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** رصيد الخدمات للمنشأة وإعداداته (TAS-3762). الحركات في ServiceWalletEntry، والمنطق في App\Platform\ServiceBalance */
class ServiceWallet extends Model
{
    public const RENEW_SOURCES = ['wallet' => 'رصيد الخدمات', 'card' => 'البطاقة المحفوظة'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:2', 'low_alert' => 'decimal:2', 'auto_topup_below' => 'decimal:2', 'auto_topup_amount' => 'decimal:2',
            'use_store_wallet' => 'boolean', 'auto_topup' => 'boolean', 'low_notified_at' => 'datetime', 'auto_topup_at' => 'datetime',
        ];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }
}
