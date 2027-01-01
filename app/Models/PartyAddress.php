<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** عنوان عميل (توصيل) أو فرع مورد */
class PartyAddress extends Model
{
    use HasPublicId;

    public const KINDS = ['address' => 'عنوان', 'branch' => 'فرع'];

    public const FIELDS = ['label', 'short_address', 'region', 'city', 'district', 'street', 'building', 'additional_number', 'postal_code', 'details', 'phone', 'contact_name', 'lat', 'lng'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'lat' => 'float', 'lng' => 'float'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    /** سطر العنوان المقروء: المدينة، الحي، الشارع، المبنى… ($city = false للشحن الذي تُحفظ مدينته منفصلة) */
    public function line(bool $city = true): string
    {
        return collect([$city ? $this->city : null, $this->district, $this->street, $this->building ? 'مبنى '.$this->building : null,
            $this->additional_number ? 'الرقم الإضافي '.$this->additional_number : null, $this->postal_code, $this->short_address, $this->details])->filter()->implode('، ');
    }

    public function hasPin(): bool
    {
        return $this->lat !== null && $this->lng !== null;
    }

    /** حقول العنوان لنافذة العنوان في المتجر، ونسخة الطلب (address_meta) */
    public function payload(): array
    {
        return ['id' => $this->public_id] + collect(self::FIELDS)->reject(fn ($f) => in_array($f, ['phone', 'contact_name'], true))
            ->mapWithKeys(fn ($f) => [$f => $this->{$f}])->all() + ['is_default' => (bool) $this->is_default, 'line' => $this->line()];
    }

    /** النص اللي ينحفظ في المستند (التسمية + العنوان + التواصل) */
    public function snapshot(): string
    {
        return collect([$this->label, $this->line(), $this->contact_name, $this->phone])->filter()->implode(' — ');
    }
}
