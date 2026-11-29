<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/** طاولة في صالة الفرع (وضع المطعم) */
class DiningTable extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $t) => $t->qr_token ??= Str::random(32));
        static::replicating(fn (self $m) => $m->qr_token = null); // النسخة تأخذ رمزًا جديدًا
    }

    /** رابط قائمة الطعام الذي يحمله رمز QR الطاولة */
    public function menuUrl(): string
    {
        return \App\Support\StoreDomain::route('table.menu', $this->qr_token);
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

    /** الطلب المفتوح على الطاولة (الطاولة مشغولة) */
    public function openOrder(): HasOne
    {
        return $this->hasOne(RestaurantOrder::class)->where('status', 'open')->latestOfMany();
    }
}
