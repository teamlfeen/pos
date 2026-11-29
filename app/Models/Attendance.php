<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Attendance extends Model
{
    public const SOURCES = ['web' => 'لوحة التحكم', 'app' => 'التطبيق', 'manual' => 'تعديل يدوي'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => DateOnly::class, 'check_in_at' => 'datetime', 'check_out_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** فترات اليوم مرتبة (الموظف قد يدخل ويخرج أكثر من مرة) */
    public function punches(): HasMany
    {
        return $this->hasMany(AttendancePunch::class)->orderBy('in_at');
    }

    /** الفترات بصيغة «09:02–13:00 · 17:05–…» بتوقيت العرض */
    public function periodsLabel(): string
    {
        $tz = config('app.display_timezone');

        return $this->punches->map(fn ($p) => $p->in_at->timezone($tz)->format('H:i').'–'.($p->out_at?->timezone($tz)->format('H:i') ?? '…'))->implode(' · ');
    }

    /** قيم نافذة «دوام يوم» (periods[i][in|out]) */
    public static function dayForm(string $date, ?self $row): array
    {
        $tz = config('app.display_timezone');
        $v = ['date' => $date, 'note' => $row?->note];
        foreach ($row?->punches ?? [] as $i => $p) {
            $v["periods[$i][in]"] = $p->in_at->timezone($tz)->format('H:i');
            $v["periods[$i][out]"] = $p->out_at?->timezone($tz)->format('H:i');
        }

        return $v;
    }

    public static function minutesLabel(int $m): string
    {
        return $m < 60 ? __(':minutes د', ['minutes' => $m]) : __(':hours س', ['hours' => intdiv($m, 60)]).($m % 60 ? ' '.__(':minutes د', ['minutes' => $m % 60]) : '');
    }
}
