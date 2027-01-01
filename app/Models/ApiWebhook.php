<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * نقطة استقبال Webhooks للمنشأة (TAS-3371): رابط HTTPS، والأحداث المشتركة فيها (أو * لكلها)، وسرّ توقيع whsec_…،
 * وتتوقف تلقائيًا بعد فشل متواصل 3 أيام (disabled_reason = failing) أو يوقفها صاحب المنشأة (manual).
 */
class ApiWebhook extends Model
{
    use HasPublicId;

    /** حد نقاط الاستقبال لكل منشأة */
    public const MAX = 10;

    protected $guarded = ['id'];

    protected $attributes = ['is_active' => true];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['events' => 'array', 'secret' => 'encrypted', 'is_active' => 'boolean', 'failing_since' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public static function newSecret(): string
    {
        return 'whsec_'.Str::random(32);
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(ApiWebhookDelivery::class);
    }

    public function listensTo(string $type): bool
    {
        return in_array('*', $this->events ?? [], true) || in_array($type, $this->events ?? [], true);
    }
}
