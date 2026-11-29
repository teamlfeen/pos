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

    public const FIELDS = ['label', 'city', 'district', 'street', 'building', 'postal_code', 'details', 'phone', 'contact_name'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    /** سطر العنوان المقروء: المدينة، الحي، الشارع، المبنى… */
    public function line(): string
    {
        return collect([$this->city, $this->district, $this->street, $this->building ? 'مبنى '.$this->building : null, $this->postal_code, $this->details])->filter()->implode('، ');
    }

    /** النص اللي ينحفظ في المستند (التسمية + العنوان + التواصل) */
    public function snapshot(): string
    {
        return collect([$this->label, $this->line(), $this->contact_name, $this->phone])->filter()->implode(' — ');
    }
}
