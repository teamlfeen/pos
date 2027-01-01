<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** حدث مستلم من بوابة دفع لفين بمعرّفه (Lfeen-Event-Id)، فلا يُعالج الحدث المعاد مرتين (TAS-3040) */
class LfeenPayEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['event_id', 'type', 'livemode'];

    protected function casts(): array
    {
        return ['livemode' => 'boolean'];
    }
}
