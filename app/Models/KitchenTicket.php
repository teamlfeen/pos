<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Wallet\OrderPass;
use App\Wallet\StaffPass;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** تذكرة مطبخ: ما أُرسل من الطلب في مرة واحدة، وحالتها في شاشة المطبخ */
class KitchenTicket extends Model
{
    use HasPublicId;

    public const STATUSES = ['new' => 'جديد', 'preparing' => 'قيد التحضير', 'ready' => 'جاهز', 'served' => 'قُدّم'];

    /** الخطوة التالية لكل حالة */
    public const NEXT = ['new' => 'preparing', 'preparing' => 'ready', 'ready' => 'served'];

    /** تذكرة طلب أُلغي قبل تقديمها: تخرج من شاشة المطبخ، ولا تُنقل يدويًا إلى هذه الحالة (TAS-3928) */
    public const CANCELLED = 'cancelled';

    /** تذكرة الإلغاء: كل بنودها ملغاة، فيُقرّ بها المطبخ ولا يحضّرها */
    public function isVoidSlip(): bool
    {
        $items = $this->items ?? [];

        return $items !== [] && collect($items)->every(fn ($i) => ! empty($i['void']));
    }

    protected $guarded = ['id'];

    /** تذكرة جديدة أو تغيّر حالتها: تُحدَّث بطاقة الطلب في محفظة الزبون (TAS-3936) */
    protected static function booted(): void
    {
        static::saved(function (self $t) {
            if ($t->wasRecentlyCreated || $t->wasChanged('status')) {
                OrderPass::sync($t->restaurant_order_id);
                StaffPass::fromTicket($t, $t->wasRecentlyCreated); // بطاقة موظفي المطبخ (TAS-3938)
            }
        });
    }

    protected function casts(): array
    {
        return ['items' => 'array', 'started_at' => 'datetime', 'ready_at' => 'datetime', 'served_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(RestaurantOrder::class, 'restaurant_order_id');
    }

    /** قسم المطبخ (null = المطبخ العام) */
    public function station(): BelongsTo
    {
        return $this->belongsTo(KitchenStation::class, 'kitchen_station_id');
    }

    /** طباعتها على طابعة قسمها (طابور الفرع، TAS-2886) */
    public function printJobs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PrintJob::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
