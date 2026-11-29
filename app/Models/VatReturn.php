<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/** إقرار ضريبة قيمة مضافة مقدّم للهيئة وتسويته في الدفاتر */
class VatReturn extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'period_start' => DateOnly::class, 'period_end' => DateOnly::class, 'filed_on' => DateOnly::class, 'previous_lock' => DateOnly::class,
            'output_vat' => 'decimal:2', 'input_vat' => 'decimal:2', 'net' => 'decimal:2', 'books_output' => 'decimal:2', 'books_input' => 'decimal:2',
        ];
    }

    public function entry(): MorphOne
    {
        return $this->morphOne(JournalEntry::class, 'source')->where('source_kind', 'vat_settlement');
    }

    public function payments(): MorphMany
    {
        return $this->morphMany(CashMovement::class, 'source');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** صافي التسوية من الدفاتر (موجب = مستحق للهيئة، سالب = مسترد) */
    public function booksNet(): float
    {
        return round((float) $this->books_output - (float) $this->books_input, 2);
    }

    /** المسدد (أو المسترد) حتى الآن بإشارة الصافي */
    public function settled(): float
    {
        return round($this->payments->sum(fn ($m) => $m->direction === 'out' ? (float) $m->amount : -(float) $m->amount), 2);
    }

    public function outstanding(): float
    {
        return round($this->booksNet() - $this->settled(), 2);
    }

    public function label(): string
    {
        return self::periodLabel($this->frequency, $this->period_start);
    }

    public static function periodLabel(string $frequency, $start): string
    {
        $start = \Illuminate\Support\Carbon::parse($start);

        return $frequency === 'monthly'
            ? PayrollRun::monthName($start->format('Y-m'))
            : 'الربع '.['الأول', 'الثاني', 'الثالث', 'الرابع'][intdiv($start->month - 1, 3)].' '.$start->year;
    }
}
