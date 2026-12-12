<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** إرسال حدث إلى نقطة استقبال (TAS-3371): الحالة وعدد المحاولات وموعد التالية، ورد الخادم المستقبِل. يُحفظ 30 يومًا */
class ApiWebhookDelivery extends Model
{
    use HasPublicId, Prunable;

    public const STATUSES = ['pending' => 'بانتظار إعادة المحاولة', 'succeeded' => 'أُرسل بنجاح', 'failed' => 'فشل الإرسال'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'pending', 'attempts' => 0, 'manual' => false];

    protected function casts(): array
    {
        return ['next_attempt_at' => 'datetime', 'manual' => 'boolean', 'attempts' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function webhook(): BelongsTo
    {
        return $this->belongsTo(ApiWebhook::class, 'api_webhook_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(ApiEvent::class, 'api_event_id');
    }

    public function prunable()
    {
        return static::where('created_at', '<', now()->subDays(30));
    }
}
