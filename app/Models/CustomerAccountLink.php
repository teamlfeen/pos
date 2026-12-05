<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ربط حساب المنصة بسجل العميل في منشأة: يُنشأ بموافقة العميل على مشاركة اسمه وجواله مع المتجر */
class CustomerAccountLink extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['consented_at' => 'datetime'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(CustomerAccount::class, 'customer_account_id');
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }
}
