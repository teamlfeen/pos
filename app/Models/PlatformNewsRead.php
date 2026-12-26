<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** قراءة مستخدم لخبر من المنصة (TAS-3767) */
class PlatformNewsRead extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }
}
