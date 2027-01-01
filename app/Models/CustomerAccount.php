<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** حساب العميل الموحّد على المنصة (TAS-2926): رقم الجوال هويته، ويدخل به كل المتاجر */
class CustomerAccount extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_login_at' => 'datetime'];
    }

    public function links(): HasMany
    {
        return $this->hasMany(CustomerAccountLink::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAccountAddress::class)->orderByDesc('is_default')->orderBy('label');
    }

    /** الجوال مخفي الوسط للعرض: ‎+966 5•• ••• 678 */
    public function maskedPhone(): string
    {
        $p = (string) $this->phone;

        return mb_strlen($p) > 6 ? mb_substr($p, 0, mb_strlen($p) - 7).'•••••'.mb_substr($p, -3) : $p;
    }
}
