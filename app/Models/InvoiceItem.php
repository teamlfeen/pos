<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'serials' => 'array',
            'components' => 'array',
            'modifiers' => 'array',
            'quantity' => 'decimal:3',
            'unit_price' => 'decimal:4',
            'discount' => 'decimal:2',
            'vat_rate' => 'decimal:2',
            'vat' => 'decimal:2',
            'line_total' => 'decimal:2',
            'unit_cost' => 'decimal:4',
            'unit_factor' => 'decimal:3',
            'warranty_ends_on' => 'date',
        ];
    }

    /** اسم الوحدة على الفاتورة لما يكون البيع بوحدة غير الأساسية (كرتون ١٢) */
    public function unitSuffix(): string
    {
        return $this->product_unit_id && $this->unit_name ? ' '.$this->unit_name : '';
    }

    /** الإضافات المختارة نصًا تحت اسم الصنف: «كبير، جبن إضافي» */
    public function modifiersText(): string
    {
        return \App\Services\Modifiers::text($this->modifiers);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function warrantyAgent(): BelongsTo
    {
        return $this->belongsTo(WarrantyAgent::class);
    }

    /** مطالبات الضمان على هذا السطر، الأحدث أولًا (TAS-3447) */
    public function warrantyClaims(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(WarrantyClaim::class)->orderByDesc('id');
    }

    public function hasWarranty(): bool
    {
        return (int) $this->warranty_months > 0;
    }

    /** نص الضمان على الفاتورة */
    public function warrantyText(): string
    {
        if (! $this->hasWarranty()) {
            return '';
        }
        $m = (int) $this->warranty_months;
        $period = $m % 12 === 0 ? ($m / 12 === 1 ? __('سنة') : ($m / 12 === 2 ? __('سنتان') : __(':count سنوات', ['count' => $m / 12]))) : __(':count شهر', ['count' => $m]);

        $by = $this->warranty_by === 'agent' ? __('الوكيل') : __('المحل');
        // بلا تاريخ انتهاء (سطر لم يُحسب له) لا يُكتب «حتى» فارغًا
        if (! $this->warranty_ends_on) {
            return __('ضمان :period — على :by', ['period' => $period, 'by' => $by]);
        }

        return __('ضمان :period حتى :date — على :by', ['period' => $period, 'date' => "\u{200E}".$this->warranty_ends_on->format('Y-m-d')."\u{200E}", 'by' => $by]);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** طريقة الاستلام لغير «الآن» (TAS-2903): استلام لاحقًا أو توصيل */
    public function fulfilmentLabel(): ?string
    {
        return $this->fulfilment ? __(Product::FULFILMENTS[$this->fulfilment] ?? $this->fulfilment) : null;
    }

    /** يُسلَّم بورقة فسح لا من نقطة البيع مباشرة: مكان صرف آخر أو استلام لاحق أو توصيل */
    public function needsRelease(): bool
    {
        return (bool) ($this->location_id || $this->fulfilment);
    }

    /** مكان الصرف لو غير موقع الفاتورة (ورقة فسح) */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
