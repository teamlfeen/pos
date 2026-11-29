<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** جهاز Apple Wallet سجّل البطاقة ليصله إشعار تحديثها */
class WalletDevice extends Model
{
    protected $guarded = ['id'];

    public function pass(): BelongsTo
    {
        return $this->belongsTo(WalletPass::class, 'wallet_pass_id');
    }
}
