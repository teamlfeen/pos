<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** كل رسالة حاولت المنصة إرسالها: نوعها وفئتها وتكلفتها ونتيجتها (TAS-2883) */
class MessageLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['cost' => 'decimal:3', 'platform_cost' => 'decimal:3'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }
}
