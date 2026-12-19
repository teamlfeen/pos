<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** عنوان في دفتر حساب المنصة: يراه العميل في كل المتاجر، ولا يصل إلى المتجر إلا في طلب توصيل (نسخة الطلب) */
class CustomerAccountAddress extends PartyAddress
{
    protected $table = 'customer_account_addresses';

    public function account(): BelongsTo
    {
        return $this->belongsTo(CustomerAccount::class, 'customer_account_id');
    }
}
