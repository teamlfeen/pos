<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

/** رد طلب كتابة محفوظ بمفتاح Idempotency-Key (TAS-3371): يُعاد كما هو عند تكرار الطلب خلال 24 ساعة */
class ApiIdempotencyKey extends Model
{
    use Prunable;

    public const UPDATED_AT = null;

    public const HOURS = 24;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function prunable()
    {
        return static::where('created_at', '<', now()->subHours(self::HOURS));
    }
}
