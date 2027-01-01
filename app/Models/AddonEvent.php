<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سجل إضافات المنشأة (TAS-2882): كل تفعيل وإيقاف وتجربة وشراء واشتراك وتجديد وتعثّر */
class AddonEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public const EVENTS = [
        'activated' => ['فُعّلت', 'badge-good'],
        'deactivated' => ['أُوقفت', 'badge'],
        'trial' => ['بدأت التجربة', 'badge-warn'],
        'purchased' => ['شُريت', 'badge-good'],
        'subscribed' => ['اشتركت', 'badge-good'],
        'renewed' => ['جُدّدت', 'badge-good'],
        'renew_failed' => ['تعذّر التجديد', 'badge-bad'],
        'renew_stopped' => ['توقف التجديد', 'badge-bad'],
        'reminded' => ['تذكير بالتجديد', 'badge'],
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'ends_at' => 'datetime'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(OnlinePayment::class, 'online_payment_id');
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function log(int $estId, string $key, string $event, array $extra = []): self
    {
        return self::create(['establishment_id' => $estId, 'addon_key' => $key, 'event' => $event, 'user_id' => $extra['user_id'] ?? auth()->id()] + $extra);
    }

    public function label(): string
    {
        return __(self::EVENTS[$this->event][0] ?? $this->event);
    }

    public function badge(): string
    {
        return self::EVENTS[$this->event][1] ?? 'badge';
    }
}
