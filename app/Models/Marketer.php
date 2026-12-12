<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** مسوّق المنصة بالعمولة (TAS-2975): رمز ورابط يمنحان المشترك خصمًا، وعمولة في رصيده */
class Marketer extends Model
{
    use HasPublicId;

    public const STATUSES = ['pending' => 'بانتظار الاعتماد', 'approved' => 'معتمد', 'rejected' => 'مرفوض'];

    /** قنوات التسويق في طلب التسجيل */
    public const CHANNELS = ['social' => 'التواصل الاجتماعي', 'whatsapp' => 'واتساب ومجموعات', 'field' => 'زيارات ميدانية للمحلات', 'content' => 'محتوى ومراجعات', 'ads' => 'إعلانات ممولة', 'network' => 'علاقات وشبكة أعمال'];

    protected $guarded = ['id'];

    protected $hidden = ['iban'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'expires_on' => 'date', 'last_login_at' => 'datetime', 'max_uses' => 'integer', 'channels' => 'array', 'terms_at' => 'datetime', 'decided_at' => 'datetime', 'commission' => 'float', 'discount' => 'float'];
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

    public function clicks(): HasMany
    {
        return $this->hasMany(MarketerClick::class);
    }

    public function approved(): bool
    {
        return $this->status === 'approved' && $this->code !== null;
    }

    public function maskedIban(): ?string
    {
        return $this->iban ? substr($this->iban, 0, 4).' •••• '.substr($this->iban, -4) : null;
    }
}
