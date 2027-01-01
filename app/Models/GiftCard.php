<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** بطاقة هدية / قسيمة: رصيد مخزن يُستخدم كطريقة دفع في الفواتير */
class GiftCard extends Model
{
    use HasPublicId;

    /** prepaid (TAS-3372): رصيد يشحنه العميل بنفسه من حسابه في المتجر، بطاقة واحدة لكل عميل بلا انتهاء ولا رمز سري */
    public const TYPES = ['gift' => 'بطاقة هدية', 'promo' => 'قسيمة ترويجية', 'credit' => 'رصيد استرجاع', 'prepaid' => 'رصيد مدفوع مسبقًا'];

    public const STATUSES = ['active' => 'سارية', 'redeemed' => 'مستخدمة بالكامل', 'expired' => 'منتهية', 'cancelled' => 'ملغاة'];

    public const TONES = ['active' => 'badge-good', 'redeemed' => 'badge', 'expired' => 'badge-warn', 'cancelled' => 'badge-bad'];

    public const TX_TYPES = ['issue' => 'إصدار', 'redeem' => 'استخدام في فاتورة', 'refund' => 'إرجاع للبطاقة', 'topup' => 'شحن', 'expire' => 'انتهاء الصلاحية', 'cancel' => 'إلغاء', 'extend' => 'تمديد الصلاحية'];

    protected $guarded = ['id'];

    protected $hidden = ['pin'];

    protected function casts(): array
    {
        return ['expires_on' => DateOnly::class, 'initial_amount' => 'decimal:2', 'balance' => 'decimal:2', 'last_used_at' => 'datetime'];
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(GiftCardTransaction::class)->orderBy('id');
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(CashMovement::class, 'source');
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** إشعار المرتجع اللي أصدر رصيد الاسترجاع */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_on && $this->expires_on->lt(now(config('app.display_timezone'))->startOfDay());
    }

    public function usable(): bool
    {
        return $this->status === 'active' && ! $this->isExpired() && (float) $this->balance > 0;
    }

    /** الرقم مقسّم أربع أربع للعرض والطباعة */
    public function displayCode(): string
    {
        return trim(chunk_split($this->code, 4, ' '));
    }

    /** آخر 4 أرقام فقط (للفواتير والقوائم العامة) */
    public function maskedCode(): string
    {
        return '•••• '.substr($this->code, -4);
    }

    public static function normalize(?string $code): string
    {
        return strtoupper(preg_replace('/[^0-9A-Za-z]/', '', (string) $code));
    }
}
