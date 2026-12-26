<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Wallet\OrderPass;
use App\Wallet\StaffPass;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** طلب الضيف من رمز QR الطاولة: أصناف (تنتظر تأكيد الكاشير أو النادل)، أو استدعاء النادل، أو طلب الحساب */
class TableRequest extends Model
{
    use HasPublicId;

    public const KINDS = ['order' => 'طلب أصناف', 'waiter' => 'استدعاء النادل', 'bill' => 'طلب الحساب'];

    protected $guarded = ['id'];

    /** قبول طلب المنيو أو رفضه أو دفعه: تُحدَّث بطاقة الطلب في محفظة الزبون (TAS-3936) */
    protected static function booted(): void
    {
        static::updated(function (self $r) {
            if ($r->kind === 'order' && $r->wasChanged(['status', 'restaurant_order_id'])) {
                OrderPass::sync(null, $r->id);
                StaffPass::fromRequest($r, false);
            }
        });
        // طلب منيو جديد: إشعار في بطاقة الموظف (TAS-3938)
        static::created(fn (self $r) => StaffPass::fromRequest($r, true));
    }

    protected function casts(): array
    {
        return ['items' => 'array', 'contact' => 'array', 'total' => 'decimal:2', 'handled_at' => 'datetime'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class);
    }

    public function restaurantOrder(): BelongsTo
    {
        return $this->belongsTo(RestaurantOrder::class);
    }

    public function kindLabel(): string
    {
        return __(self::KINDS[$this->kind] ?? $this->kind);
    }
}
