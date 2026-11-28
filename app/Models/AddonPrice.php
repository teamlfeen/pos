<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** سعر إضافة مدفوعة يحدده مشرف المنصة (صفر = ضمن الاشتراك) */
class AddonPrice extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price_monthly' => 'decimal:2', 'price_yearly' => 'decimal:2'];
    }

    public function price(string $cycle): float
    {
        return (float) ($this->{'price_'.$cycle} ?? 0);
    }
}
