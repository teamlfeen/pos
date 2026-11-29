<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/** سنة مالية مقفلة، وقيدها (source = fiscal_year، source_kind = closing) */
class FiscalYear extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'start_date' => DateOnly::class, 'end_date' => DateOnly::class, 'previous_lock' => DateOnly::class,
            'closed_at' => 'datetime', 'revenue' => 'decimal:2', 'expenses' => 'decimal:2', 'net_profit' => 'decimal:2',
        ];
    }

    public function entry(): MorphOne
    {
        return $this->morphOne(JournalEntry::class, 'source')->where('source_kind', 'closing');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
