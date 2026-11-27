<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** حساب يستلم أو يصرف الفلوس: نقدية، بنك، محفظة */
class FinancialAccount extends Model
{
    use SoftDeletes;

    public const TYPES = ['cash' => 'نقدية', 'bank' => 'بنك', 'wallet' => 'محفظة'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['balance' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** حساب عهدة باسم موظف (مندوب التوصيل) */
    public function custodian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'custodian_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }
}
