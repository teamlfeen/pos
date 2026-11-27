<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** وكيل / مركز صيانة مسؤول عن ضمان أصناف معيّنة */
class WarrantyAgent extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** سطر واحد للطباعة: الاسم · الجوال · العنوان */
    public function contactLine(bool $withName = true): string
    {
        return collect([$withName ? $this->name : null, $this->phone, $this->service_center ?: trim($this->city.' '.$this->address)])->filter()->join(' · ');
    }
}
