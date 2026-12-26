<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** رمز أو قسيمة لصنف رقمي (بطاقة شحن، اشتراك…): مشفّر، ويُباع مرة واحدة (TAS-2775) */
class DigitalCode extends Model
{
    public const STATUSES = ['available' => 'متاح', 'reserved' => 'محجوز لطلب', 'sold' => 'مباع', 'void' => 'ملغى'];

    public const ACTIONS = ['imported' => 'مستورد', 'reserved' => 'محجوز لطلب', 'sold' => 'مباع', 'voided' => 'ملغى', 'restocked' => 'أُعيد إلى المخزون'];

    protected $guarded = ['id'];

    protected $hidden = ['code', 'code_hash'];

    protected function casts(): array
    {
        return ['code' => 'encrypted', 'cost' => 'decimal:4', 'expires_on' => DateOnly::class, 'sold_at' => 'datetime'];
    }

    public static function hash(string $code): string
    {
        return hash('sha256', mb_strtoupper(trim($code)));
    }

    public function masked(): string
    {
        return '•••• '.$this->hint;
    }

    public function isExpired(): bool
    {
        return $this->expires_on && $this->expires_on->lt(today(config('app.display_timezone')));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function delivery(): HasOne
    {
        return $this->hasOne(DigitalDelivery::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(DigitalCodeLog::class)->latest('id');
    }
}
