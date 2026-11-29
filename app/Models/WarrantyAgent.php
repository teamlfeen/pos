<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** وكيل / مركز صيانة مسؤول عن ضمان أصناف معيّنة */
class WarrantyAgent extends Model
{
    use HasPublicId;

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
    public function invoiceItems(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /** رابط واتساب (الرقم السعودي 05… يتحول لـ 9665…) */
    public function whatsappUrl(): ?string
    {
        $n = preg_replace('/\D/', '', (string) ($this->whatsapp ?: $this->phone));
        if ($n === '') {
            return null;
        }

        return 'https://wa.me/'.(str_starts_with($n, '05') ? '966'.substr($n, 1) : $n);
    }

    public function contactLine(bool $withName = true): string
    {
        return collect([$withName ? $this->name : null, $this->phone, $this->service_center ?: trim($this->city.' '.$this->address)])->filter()->join(' · ');
    }
}
