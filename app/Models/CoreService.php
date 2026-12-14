<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** خدمة أساسية تُباع منفصلة (TAS-3498): نقطة البيع لكل فرع، والمتجر الإلكتروني، والمنيو الإلكتروني */
class CoreService extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'price_monthly' => 'decimal:2',
            'price_yearly' => 'decimal:2',
            'branch_monthly' => 'decimal:2',
            'branch_yearly' => 'decimal:2',
            'branch_discount' => 'boolean',
            'addons' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function label(string $field = 'name'): ?string
    {
        $en = app()->getLocale() !== 'ar' ? $this->{$field.'_en'} : null;

        return filled($en) ? $en : $this->{$field};
    }

    public function price(string $cycle): float
    {
        return (float) $this->{'price_'.$cycle};
    }

    /** سعر الفرع الإضافي للمدة، أو null إن كانت الخدمة لا تُسعّر بالفروع */
    public function branchPrice(string $cycle): ?float
    {
        $v = $this->{'branch_'.$cycle};

        return $v === null ? null : (float) $v;
    }

    public function perBranch(): bool
    {
        return $this->branch_yearly !== null || $this->branch_monthly !== null;
    }
}
