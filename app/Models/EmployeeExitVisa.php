<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\HasPublicId;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** تأشيرة خروج وعودة: الحالة محسوبة من التواريخ (صادرة ← خارج المملكة ← عاد، أو تجاوز المدة، أو ملغاة) */
class EmployeeExitVisa extends Model
{
    use HasPublicId;

    public const TYPES = ['single' => 'مفردة', 'multiple' => 'متعددة'];

    /** [الاسم، لون الشارة] */
    public const STATES = [
        'issued' => ['صادرة، لم يغادر', ''], 'out' => ['خارج المملكة', 'badge-warn'], 'overdue' => ['تجاوز مدة العودة', 'badge-bad'],
        'returned' => ['عاد', 'badge-good'], 'cancelled' => ['ملغاة', ''],
    ];

    /** التنبيه قبل انتهاء مدة العودة بهذه الأيام */
    public const ALERT_DAYS = 14;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['issued_on' => DateOnly::class, 'departs_on' => DateOnly::class, 'return_by' => DateOnly::class, 'returned_on' => DateOnly::class,
            'cancelled_at' => 'datetime', 'duration_days' => 'integer'];
    }

    protected static function booted(): void
    {
        // تاريخ العودة المتوقع يُحسب دائمًا من الخروج والمدة
        static::saving(function (self $v) {
            $v->return_by = $v->departs_on ? Carbon::parse($v->departs_on)->addDays((int) $v->duration_days)->toDateString() : null;
        });
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** التأشيرات التي يكون الموظف بها خارج المملكة في هذا اليوم */
    public function scopeAbroadOn(Builder $q, string $date): Builder
    {
        return $q->whereNull('cancelled_at')->whereNotNull('departs_on')->where('departs_on', '<=', $date)
            ->where(fn ($w) => $w->whereNull('returned_on')->orWhere('returned_on', '>', $date));
    }

    /** التأشيرات القائمة (لم تُلغَ ولم يعد صاحبها) */
    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereNull('cancelled_at')->whereNull('returned_on');
    }

    public function state(?string $today = null): string
    {
        $today ??= now(config('app.display_timezone'))->toDateString();

        return match (true) {
            $this->cancelled_at !== null => 'cancelled',
            $this->returned_on !== null => 'returned',
            $this->departs_on === null || $this->departs_on->toDateString() > $today => 'issued',
            $this->return_by->toDateString() < $today => 'overdue',
            default => 'out',
        };
    }

    public function stateLabel(): string
    {
        return __(self::STATES[$this->state()][0]);
    }

    public function stateBadge(): string
    {
        return self::STATES[$this->state()][1];
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->type] ?? $this->type);
    }

    /** الأيام المتبقية حتى تاريخ العودة المتوقع (سالب = تجاوزه) */
    public function daysLeft(): ?int
    {
        return $this->return_by ? (int) now(config('app.display_timezone'))->startOfDay()->diffInDays($this->return_by, false) : null;
    }
}
