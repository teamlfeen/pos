<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Support\StoreDomain;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** بطاقة خصم لعضو (TAS-2984): رقم من 16 خانة برمز تحقق، وصفحة للعضو برمز QR، ومدة من خطتها */
class DiscountCard extends Model
{
    use HasPublicId;

    public const STATUSES = ['active' => 'سارية', 'upcoming' => 'تبدأ لاحقًا', 'expired' => 'منتهية', 'cancelled' => 'ملغاة'];

    public const SOURCES = ['pos' => 'نقطة البيع', 'online' => 'المتجر الإلكتروني', 'manual' => 'إصدار يدوي'];

    protected $guarded = ['id'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'cancelled_at' => 'datetime', 'saved_total' => 'decimal:2', 'auto_renew' => 'boolean'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(DiscountPlan::class, 'discount_plan_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function uses(): HasMany
    {
        return $this->hasMany(DiscountCardUse::class)->latest('id');
    }

    /** السارية اليوم (التواريخ بلا وقت: «قبل الغد» لا «حتى اليوم»، لأن SQLite يحفظ التاريخ بوقته) */
    public function scopeActiveToday(Builder $q): Builder
    {
        $tz = config('app.display_timezone');

        return $q->where('status', 'active')->where('starts_on', '<', now($tz)->addDay()->toDateString())->where('ends_on', '>=', now($tz)->toDateString());
    }

    /** السارية التي تنتهي خلال $days يومًا */
    public function scopeExpiringWithin(Builder $q, int $days = 30): Builder
    {
        $tz = config('app.display_timezone');

        return $q->where('status', 'active')->where('ends_on', '>=', now($tz)->toDateString())->where('ends_on', '<', now($tz)->addDays($days + 1)->toDateString());
    }

    /** الحالة الفعلية اليوم (المنتهية والمؤجلة تُحسب من التواريخ) */
    public function state(): string
    {
        if ($this->status === 'cancelled') {
            return 'cancelled';
        }
        $today = now(config('app.display_timezone'))->toDateString();

        return match (true) {
            $this->ends_on->toDateString() < $today => 'expired',
            $this->starts_on->toDateString() > $today => 'upcoming',
            default => 'active',
        };
    }

    public function usable(): bool
    {
        return $this->state() === 'active';
    }

    /** الرقم بمجموعات أربع: 6011 2345 6789 0123 */
    public function displayNumber(): string
    {
        return trim(chunk_split($this->number, 4, ' '));
    }

    public function holder(): string
    {
        return $this->holder_name ?: ($this->party?->name ?? '—');
    }

    public function publicUrl(): string
    {
        return StoreDomain::route('discount.card', $this->token, true, $this->establishment);
    }
}
