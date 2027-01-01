<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** تسوية دورية لمدفوعات المتجر الإلكتروني عبر المنصة: تحويل المتاح من المحفظة إلى بنك المنشأة (TAS-2771) */
class StorePayout extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    public const STATUSES = ['pending' => ['مستحقة', 'badge-warn'], 'paid' => ['حُوّلت', 'badge-good'], 'cancelled' => ['ملغاة', 'badge']];

    /** ما يحتاجه كشف التسوية لمرجع كل حركة (StoreWalletEntry::reference، TAS-3426) */
    public const STATEMENT = ['entries.order:id,public_id,number,invoice_id', 'entries.order.invoice.creditNotes', 'entries.payment.invoice.creditNotes', 'entries.payout:id,number'];

    protected function casts(): array
    {
        return ['gross' => 'decimal:2', 'fees' => 'decimal:2', 'refunds' => 'decimal:2', 'net' => 'decimal:2', 'period_from' => 'date', 'period_to' => 'date', 'paid_at' => 'datetime'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(StoreWalletEntry::class);
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(AccountTransfer::class, 'account_transfer_id');
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status][0] ?? $this->status);
    }

    public function statusBadge(): string
    {
        return self::STATUSES[$this->status][1] ?? 'badge';
    }
}
