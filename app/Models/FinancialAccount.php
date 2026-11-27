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

    /** حسابات النظام الوسيطة للشيكات (تنشأ تلقائيًا، ما تنختار في الدفع ولا التحويل اليدوي) */
    public const CHEQUE_TYPES = ['cheque_in' => 'شيكات تحت التحصيل', 'cheque_out' => 'شيكات صادرة'];

    public const LABELS = self::TYPES + self::CHEQUE_TYPES;

    /** حسابات التحويل (بنك ومحفظة) */
    public const TRANSFER_TYPES = ['bank', 'wallet'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['balance' => 'decimal:2', 'is_active' => 'boolean'];
    }

    /** حساب الشيكات الوسيط للمنشأة (مستلمة in / صادرة out) */
    public static function chequeAccount(int $establishmentId, string $direction): self
    {
        $type = $direction === 'in' ? 'cheque_in' : 'cheque_out';

        return self::firstOrCreate(['establishment_id' => $establishmentId, 'type' => $type], ['name' => self::CHEQUE_TYPES[$type], 'is_active' => true]);
    }

    /** الحسابات اللي تنختار للدفع والقبض (بدون حسابات الشيكات الوسيطة) */
    public function scopeSelectable($q)
    {
        return $q->whereNotIn('type', array_keys(self::CHEQUE_TYPES));
    }

    public function isCheque(): bool
    {
        return isset(self::CHEQUE_TYPES[$this->type]);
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
