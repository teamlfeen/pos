<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    public static function minutesLabel(int $m): string
    {
        return $m < 60 ? __(':minutes د', ['minutes' => $m]) : __(':hours س', ['hours' => intdiv($m, 60)]).($m % 60 ? ' '.__(':minutes د', ['minutes' => $m % 60]) : '');
    }
}
