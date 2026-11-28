<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisplaySignup extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_new' => 'boolean', 'picked_at' => 'datetime'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }
}
