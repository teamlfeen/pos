<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** حركة نقاط لفين (TAS-3375): على الحساب الموحّد، مع المتجر الذي تمت فيه للتسوية */
class LfeenPointTransaction extends Model
{
    public const TYPES = [
        'earn' => 'نقاط لفين من فاتورة',
        'redeem' => 'استبدال في فاتورة',
        'reverse' => 'إلغاء نقاط مرتجع',
        'refund' => 'إرجاع نقاط مستبدلة',
        'expire' => 'انتهاء صلاحية',
        'adjust' => 'تعديل من إدارة لفين',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['unit_value' => 'decimal:4', 'value' => 'decimal:2', 'fee' => 'decimal:2', 'expires_on' => DateOnly::class];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(CustomerAccount::class, 'customer_account_id');
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(LfeenSettlement::class, 'lfeen_settlement_id');
    }
}
