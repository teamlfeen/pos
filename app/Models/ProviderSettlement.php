<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** تسوية من تابي أو تمارا لحساب المنصة، مطابقة مع دفعات المتاجر (TAS-3089) */
class ProviderSettlement extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'amount' => 'decimal:2', 'gross' => 'decimal:2', 'fees' => 'decimal:2', 'refunds' => 'decimal:2', 'unmatched' => 'array'];
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OnlinePayment::class);
    }
}
