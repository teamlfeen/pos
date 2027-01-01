<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoyaltyTransaction extends Model
{
    public const TYPES = [
        'earn' => 'كسب من فاتورة',
        'redeem' => 'استبدال في فاتورة',
        'reverse' => 'إلغاء نقاط مرتجع',
        'refund' => 'إرجاع نقاط مستبدلة',
        'expire' => 'انتهاء صلاحية',
        'adjust' => 'تعديل يدوي',
        'birthday' => 'هدية عيد الميلاد',
        'signup' => 'مكافأة التسجيل',
        'referral' => 'طلب من المتجر ببطاقتك',
        'referral_bonus' => 'ترحيب بعميل مُحال',
        'referral_reverse' => 'سحب مكافأة إحالة',
        'cashout' => 'تحويل النقاط إلى مال',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['value' => 'decimal:2', 'unit_value' => 'decimal:4', 'expires_on' => DateOnly::class];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function onlineOrder(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return __(self::TYPES[$this->type] ?? $this->type);
    }
}
