<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** حركة على رصيد الرسائل غير الاستهلاك: شحن، أو منحة من المنصة، أو تعديل (TAS-2883) */
class MessageCreditMove extends Model
{
    public const UPDATED_AT = null;

    public const TYPES = ['topup' => 'شحن', 'grant' => 'منحة من المنصة', 'adjust' => 'تعديل من المنصة'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:3', 'balance_after' => 'decimal:3'];
    }
}
