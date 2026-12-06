<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** نقرات رابط المسوّق في اليوم (TAS-3127) */
class MarketerClick extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['clicks' => 'integer']; // day نص Y-m-d (التحويل إلى date يضيف وقتًا فلا يطابق البحث باليوم)
    }
}
