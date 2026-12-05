<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** قطعة برقم تسلسلي / IMEI: وين هي الحين، ومن وين جات، ولمين انباعت */
class SerialNumber extends Model
{
    public const STATUSES = [
        'in_stock' => 'في المخزون',
        'in_transit' => 'في الطريق (تحويل)',
        'sold' => 'مباع',
        'supplier_return' => 'مردود للمورد',
        'removed' => 'مستبعد (تالف/جرد)',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['received_on' => DateOnly::class, 'sold_at' => 'datetime', 'reserved_until' => 'datetime', 'cost' => 'decimal:4'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'supplier_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id');
    }

    /** الطلب الذي حجز القطعة بعربون (TAS-2931) */
    public function reservedOrder(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'reserved_order_id');
    }

    /** محجوزة الآن (لم ينتهِ موعد الحجز) */
    public function isReserved(): bool
    {
        return $this->reserved_order_id !== null && $this->reserved_until !== null && $this->reserved_until->isFuture();
    }

    public function moves(): HasMany
    {
        return $this->hasMany(SerialMove::class);
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    /** ينظّف الرقم: مسافات وفواصل ومحارف غير مرئية، والأحرف كبيرة */
    public static function clean(string $serial): string
    {
        return mb_strtoupper(trim(preg_replace('/[\s\x{200B}-\x{200F}\x{202A}-\x{202E}]+/u', '', $serial)));
    }

    /** يقسم نص (سطر/فاصلة/مسافة) أو مصفوفة إلى أرقام نظيفة بدون تكرار */
    public static function parse(string|array|null $input): array
    {
        $parts = is_array($input) ? $input : preg_split('/[\r\n,;،\t ]+/u', (string) $input);

        return array_values(array_unique(array_filter(array_map(fn ($s) => self::clean((string) $s), $parts), fn ($s) => $s !== '')));
    }

    /** فحص Luhn لرقم IMEI (15 رقم) */
    public static function validImei(string $serial): bool
    {
        if (! preg_match('/^\d{15}$/', $serial)) {
            return false;
        }
        $sum = 0;
        foreach (str_split($serial) as $i => $d) {
            $d = (int) $d;
            if ($i % 2 === 1) {
                $d *= 2;
                $d = $d > 9 ? $d - 9 : $d;
            }
            $sum += $d;
        }

        return $sum % 10 === 0;
    }
}
