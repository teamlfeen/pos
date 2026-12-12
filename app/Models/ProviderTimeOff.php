<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** إجازة أو غياب لمقدم الخدمة: لا تُحجز فيها مواعيد */
class ProviderTimeOff extends Model
{
    protected $table = 'provider_time_off';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AppointmentProvider::class, 'appointment_provider_id');
    }
}
