<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** موافقة عضو النادي على إقرار التنازل وإخلاء المسؤولية (TAS-3620): نسخة النص وبصمته، والقناة، والموظف */
class GymWaiver extends Model
{
    public const CHANNELS = ['portal' => 'من البوابة', 'reception' => 'عند الاستقبال'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
