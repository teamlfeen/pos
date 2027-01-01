<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** خدمة مشترك فيها الفرع (كهرباء، ماء، صرف صحي…) بحسابها وعدادها، وفواتيرها مصروف على الفرع */
class BranchUtility extends Model
{
    use HasPublicId;

    public const TYPES = [
        'electricity' => 'الكهرباء', 'water' => 'المياه', 'sewage' => 'الصرف الصحي', 'internet' => 'الإنترنت',
        'phone' => 'الهاتف', 'gas' => 'الغاز', 'other' => 'خدمة أخرى',
    ];

    /** الجهات الشائعة لكل نوع (اقتراحات في النافذة) */
    public const PROVIDERS = [
        'electricity' => ['الشركة السعودية للكهرباء'], 'water' => ['شركة المياه الوطنية'], 'sewage' => ['شركة المياه الوطنية'],
        'internet' => ['STC', 'موبايلي', 'زين', 'سلام'], 'phone' => ['STC', 'موبايلي', 'زين'], 'gas' => ['شركة الغاز والتصنيع الأهلية'],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'avg_bill' => 'decimal:2'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(BranchUtilityBill::class)->orderByDesc('period');
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->type] ?? $this->type);
    }

    /** الشهر الذي يُنتظر تسجيل فاتورته: الشهر السابق (الفاتورة تصدر بعد انتهاء الشهر) */
    public static function expectedPeriod(): string
    {
        return now(config('app.display_timezone'))->subMonthNoOverflow()->format('Y-m');
    }

    public function formValues(): array
    {
        return $this->only(['type', 'provider', 'account_number', 'meter_number', 'subscriber_name', 'avg_bill', 'due_day', 'notes']) + ['is_active' => (int) $this->is_active];
    }
}
