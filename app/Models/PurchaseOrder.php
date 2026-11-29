<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** أمر شراء لمورد — كل استلام يصدر فاتورة مشتريات مرتبطة (purchases.purchase_order_id) */
class PurchaseOrder extends Model
{
    use HasPublicId;

    public const STATUSES = [
        'draft' => 'مسودة', 'sent' => 'مرسل للمورد', 'partial' => 'استلام جزئي',
        'received' => 'مستلم بالكامل', 'closed' => 'مغلق', 'cancelled' => 'ملغي',
    ];

    public const TONES = ['draft' => '', 'sent' => 'badge-warn', 'partial' => 'badge-warn', 'received' => 'badge-good', 'closed' => '', 'cancelled' => 'badge-bad'];

    /** مفتوح = ينتظر بضاعة */
    public const OPEN = ['sent', 'partial'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'order_date' => 'date', 'expected_on' => 'date', 'sent_at' => 'datetime', 'supplier_seen_at' => 'datetime',
            'subtotal' => 'float', 'vat' => 'float', 'total' => 'float',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class)->orderBy('sort');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** طلبات الشراء الداخلية اللي انطلبت بهذا الأمر */
    public function requests(): HasMany
    {
        return $this->hasMany(PurchaseRequest::class);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    public function advances(): HasMany
    {
        return $this->hasMany(PurchaseOrderAdvance::class)->latest('id');
    }

    /** الدفعة المقدمة المتبقية لدى المورد = المدفوع − المسترد − المحوّل لرصيده − المخصوم من فواتير الاستلام */
    public function advanceBalance(): float
    {
        $by = $this->advances()->reorder()->selectRaw('kind, SUM(amount) s')->groupBy('kind')->pluck('s', 'kind');
        $applied = (float) $this->purchases()->sum('advance_applied');

        return round((float) ($by['paid'] ?? 0) - (float) ($by['refunded'] ?? 0) - (float) ($by['credited'] ?? 0) - $applied, 2);
    }

    public function advancePaid(): float
    {
        return round((float) $this->advances()->where('kind', 'paid')->sum('amount'), 2);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'sent'], true) && ! $this->items->contains(fn ($i) => $i->received_quantity > 0);
    }

    public function isLate(): bool
    {
        return in_array($this->status, self::OPEN, true) && $this->expected_on && $this->expected_on->toDateString() < now(config('app.display_timezone'))->toDateString();
    }

    /** نسبة الاستلام بالقيمة */
    public function receivedPct(): float
    {
        $all = $this->items->sum(fn ($i) => $i->quantity * $i->unit_cost);

        return $all > 0 ? round($this->items->sum(fn ($i) => min($i->quantity, $i->received_quantity) * $i->unit_cost) / $all * 100, 1) : 0;
    }
}
