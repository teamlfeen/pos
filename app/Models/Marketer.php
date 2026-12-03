<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** مسوّق المنصة بالعمولة (TAS-2975): رمز ورابط يمنحان المشترك خصمًا، وعمولة في رصيده */
class Marketer extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected $hidden = ['iban'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'expires_on' => 'date', 'last_login_at' => 'datetime', 'max_uses' => 'integer'];
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(MarketerCommission::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(MarketerPayout::class);
    }

    public function stores(): HasMany
    {
        return $this->hasMany(Establishment::class);
    }

    public function maskedIban(): ?string
    {
        return $this->iban ? substr($this->iban, 0, 4).' •••• '.substr($this->iban, -4) : null;
    }
}
