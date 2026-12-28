<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** طلب واحد لنموذج ذكاء باشتراك المنصة (TAS-4069) */
class AiUsage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['establishment_id', 'user_id', 'purpose', 'provider', 'model', 'input_tokens', 'output_tokens', 'cost'];

    protected function casts(): array
    {
        return ['cost' => 'float'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }
}
