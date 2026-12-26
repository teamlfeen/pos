<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Support\StoreDomain;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/** طاولة في قسم من طابق في صالة الفرع (وضع المطعم)، وسعتها من min_seats إلى seats */
class DiningTable extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'open_seating' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $t) => $t->qr_token ??= Str::random(32));
        static::replicating(fn (self $m) => $m->qr_token = null); // النسخة تأخذ رمزًا جديدًا
    }

    /** رابط قائمة الطعام الذي يحمله رمز QR الطاولة */
    public function menuUrl(): string
    {
        return StoreDomain::route('table.menu', $this->qr_token);
    }

    /** تجديد الرمز: الرمز المطبوع القديم يتوقف عن العمل */
    public function renewToken(): void
    {
        $this->forceFill(['qr_token' => Str::random(32)])->save();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function floor(): BelongsTo
    {
        return $this->belongsTo(DiningFloor::class, 'dining_floor_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(DiningSection::class, 'dining_section_id');
    }

    /** نوع الطاولة الفعلي: نوعها الخاص، وإلا نوع قسمها (TAS-3616) */
    public function effectiveKind(): string
    {
        return $this->kind ?: ($this->section?->kind ?: 'mixed');
    }

    /** مكان الطاولة «الطابق · القسم» بلغة الواجهة (بديل المنطقة القديمة) */
    public function place(): ?string
    {
        return implode(' · ', array_filter([$this->floor?->label(), $this->section?->label()])) ?: null;
    }

    /** منطقة جلوس بلا ترقيم (TAS-3937): لا تُحجز بطلب واحد، وكل طلب عليها بوصف مكانه */
    public function isOpenArea(): bool
    {
        return (bool) $this->open_seating;
    }

    /** الطلبات المفتوحة (أكثر من طلب في المنطقة بلا ترقيم) */
    public function openOrders(): HasMany
    {
        return $this->hasMany(RestaurantOrder::class)->where('status', 'open');
    }

    /** الطلب المفتوح على الطاولة (الطاولة مشغولة) */
    public function openOrder(): HasOne
    {
        return $this->hasOne(RestaurantOrder::class)->where('status', 'open')->latestOfMany();
    }
}
