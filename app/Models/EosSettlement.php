<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/** المخالصة النهائية (مكافأة نهاية الخدمة + المستحقات − الاستقطاعات) */
class EosSettlement extends Model
{
    use HasPublicId;

    /** سبب انتهاء الخدمة → نسبة المكافأة (null = حسب مدة الخدمة بالاستقالة م85) */
    public const REASONS = [
        'contract_end' => ['انتهاء مدة العقد', 1],
        'employer_termination' => ['إنهاء من صاحب العمل (م84)', 1],
        'mutual' => ['اتفاق الطرفين', 1],
        'resignation' => ['استقالة (م85)', null],
        'article81' => ['ترك العمل لإخلال صاحب العمل (م81)', 1],
        'article87' => ['قوة قاهرة أو زواج/وضع العاملة (م87)', 1],
        'death' => ['وفاة أو عجز (م87)', 1],
        'article80' => ['فصل بموجب المادة 80 (بدون مكافأة)', 0],
    ];

    public const STATUSES = ['paid' => 'مصروفة', 'cancelled' => 'ملغاة'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'end_date' => DateOnly::class, 'wage' => 'decimal:2', 'full_award' => 'decimal:2', 'ratio' => 'decimal:4', 'award' => 'decimal:2',
            'provision' => 'decimal:2', 'leave_days' => 'decimal:1', 'leave_amount' => 'decimal:2', 'other_dues' => 'decimal:2',
            'advance_deduction' => 'decimal:2', 'other_deductions' => 'decimal:2', 'net' => 'decimal:2',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function entry(): MorphOne
    {
        return $this->morphOne(JournalEntry::class, 'source')->where('source_kind', 'eos_settlement');
    }

    public static function ratioFor(string $reason, float $years): float
    {
        $ratio = array_key_exists($reason, self::REASONS) ? self::REASONS[$reason][1] : 1;

        return $ratio ?? ($years < 2 ? 0 : ($years < 5 ? 1 / 3 : ($years < 10 ? 2 / 3 : 1)));
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason][0] ?? $this->reason;
    }

    public function dues(): float
    {
        return round((float) $this->award + (float) $this->leave_amount + (float) $this->other_dues, 2);
    }

    public function statusBadge(): string
    {
        return $this->status === 'paid' ? 'badge-good' : 'badge-bad';
    }
}
