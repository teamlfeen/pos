<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** شريك في شبكة بطاقات الخصم (TAS-2984): محل أو عيادة أو مطعم بفروعه ومزاياه، وصفحة عامة، ورابط تحقق سري للبطاقات */
class DiscountPartner extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    /** قيم الجدول الافتراضية على النموذج الجديد قبل إعادة قراءته */
    protected $attributes = ['is_active' => true, 'is_featured' => false, 'sort' => 0];

    protected $hidden = ['verify_token'];

    protected static function booted(): void
    {
        static::creating(fn (self $p) => $p->verify_token ??= Str::random(43));
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_featured' => 'boolean', 'contract_ends_on' => 'date'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(DiscountCategory::class, 'discount_category_id');
    }

    public function branches(): HasMany
    {
        return $this->hasMany(DiscountPartnerBranch::class)->orderBy('id');
    }

    public function benefits(): HasMany
    {
        return $this->hasMany(DiscountBenefit::class)->orderBy('sort')->orderBy('id');
    }

    public function uses(): HasMany
    {
        return $this->hasMany(DiscountCardUse::class);
    }

    public function displayName(): string
    {
        return app()->getLocale() === 'en' && $this->name_en ? $this->name_en : $this->name;
    }

    public function displayDescription(): ?string
    {
        return app()->getLocale() === 'en' && $this->description_en ? $this->description_en : $this->description;
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? route('discount.logo', [$this->establishment->public_id, $this->slug, 'v' => substr(md5($this->logo_path), 0, 8)]) : null;
    }

    /** يظهر في الدليل: مفعّل، وعقده غير منتهٍ */
    public function listed(): bool
    {
        return $this->is_active && (! $this->contract_ends_on || ! $this->contract_ends_on->isPast() || $this->contract_ends_on->isToday());
    }
}
