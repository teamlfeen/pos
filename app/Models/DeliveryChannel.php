<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * حساب منصة توصيل في فرع (TAS-3065): يصل منه الطلب إلى الفرع عبر رابط webhook خاص به،
 * مباشرة من المنصة (صيغة سبيل الموحدة) أو عن طريق مجمِّع Deliverect الذي يربط المنصات كلها.
 */
class DeliveryChannel extends Model
{
    use HasPublicId;

    /** المنصات المعروفة في السعودية، و«أخرى» لأي منصة تُربط بالصيغة الموحدة */
    public const PLATFORMS = [
        'hungerstation' => 'هنقرستيشن', 'jahez' => 'جاهز', 'keeta' => 'كيتا', 'ninja' => 'نينجا',
        'thechefz' => 'ذا شفز', 'mrsool' => 'مرسول', 'careem' => 'كريم', 'other' => 'منصة أخرى',
    ];

    /** الأسماء الإنجليزية (اسم «جاهز» مفتاح ترجمة لكلمة أخرى، فلا تمر الأسماء عبر __()) */
    public const PLATFORMS_EN = [
        'hungerstation' => 'HungerStation', 'jahez' => 'Jahez', 'keeta' => 'Keeta', 'ninja' => 'Ninja',
        'thechefz' => 'The Chefz', 'mrsool' => 'Mrsool', 'careem' => 'Careem', 'other' => 'Other platform',
    ];

    /** direct: المنصة (أو وسيطها) ترسل بصيغة سبيل الموحدة وتستقبل الحالات على رابطها، وdeliverect: المجمِّع */
    public const CONNECTORS = ['deliverect' => 'Deliverect', 'direct' => 'ربط مباشر'];

    protected $guarded = ['id'];

    protected $hidden = ['credentials', 'webhook_token'];

    protected static function booted(): void
    {
        static::creating(function (DeliveryChannel $c) {
            $c->webhook_token ??= Str::random(48);
        });
    }

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array', 'commission_rate' => 'decimal:2', 'auto_accept' => 'boolean', 'is_active' => 'boolean',
            'paused_until' => 'datetime', 'last_order_at' => 'datetime',
        ];
    }

    public function label(): string
    {
        return self::name($this->platform);
    }

    public static function name(string $platform): string
    {
        return (app()->getLocale() === 'en' ? self::PLATFORMS_EN : self::PLATFORMS)[$platform] ?? $platform;
    }

    public function paused(): bool
    {
        return $this->paused_until !== null && $this->paused_until->isFuture();
    }

    public function credential(string $key): ?string
    {
        $v = $this->credentials[$key] ?? null;

        return $v === null || $v === '' ? null : (string) $v;
    }

    public function webhookUrl(): string
    {
        return route('delivery.webhook', $this->webhook_token);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(DeliveryOrder::class);
    }
}
