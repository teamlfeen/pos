<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** حدث في المنشأة يُرسل إلى نقاط الاستقبال (TAS-3371): النوع والكائن بعد التغيير، ويُحفظ 30 يومًا ويُقرأ من GET /events */
class ApiEvent extends Model
{
    use HasPublicId, Prunable;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'created_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(ApiWebhookDelivery::class);
    }

    /** الشكل المرسل في بدن الطلب وفي GET /events */
    public function payload(): array
    {
        return ['id' => $this->public_id, 'object' => 'event', 'type' => $this->type, 'api_version' => 'v1',
            'created_at' => $this->created_at?->toIso8601ZuluString(), 'data' => $this->data];
    }

    public function prunable()
    {
        return static::where('created_at', '<', now()->subDays(30));
    }
}
