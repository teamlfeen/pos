<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** فترة حضور واحدة في اليوم (دخول ثم خروج)؛ الخروج الفارغ = الموظف حاضر الآن */
class AttendancePunch extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['in_at' => 'datetime', 'out_at' => 'datetime'];
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }
}
