<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** تذكير آلي لعميل (TAS-2883): إرجاع المؤجَّر أو استلامه، برسالة أو اتصال آلي */
class CustomerReminder extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['next_at' => 'datetime', 'sent_at' => 'datetime'];
    }
}
