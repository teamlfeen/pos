<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** رصيد رسائل المنشأة بالريال (TAS-2883) */
class MessageBalance extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['balance' => 'decimal:3', 'low_alert' => 'decimal:2'];
    }
}
