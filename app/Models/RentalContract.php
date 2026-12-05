<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** عقد إيجار: محجوز ← مؤجَّر (ومتأخر بعد موعد الإرجاع) ← مُرجَع، أو ملغي قبل التسليم */
class RentalContract extends Model
{
    use HasPublicId;

    public const STATUSES = ['reserved' => 'محجوز', 'active' => 'مؤجَّر', 'overdue' => 'متأخر', 'returned' => 'مُرجَع', 'cancelled' => 'ملغي'];

    /** الحالات التي تشغل القطع في تقويم التوفر */
    public const HOLDING = ['reserved', 'active'];

    public const FULFILMENT = ['pickup' => 'يستلمها العميل من الفرع', 'delivery' => 'توصيل إلى موقع العميل'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'picked_up_at' => 'datetime', 'returned_at' => 'datetime', 'extensions' => 'array', 'identity' => 'array', 'services' => 'array', 'setup_fee' => 'decimal:2',
            'delivery_fee' => 'decimal:2', 'rent_total' => 'decimal:2', 'discount' => 'decimal:2', 'late_fee' => 'decimal:2', 'damage_fee' => 'decimal:2',
            'security_amount' => 'decimal:2', 'security_paid' => 'decimal:2', 'security_applied' => 'decimal:2', 'security_refunded' => 'decimal:2', 'down_payment' => 'decimal:2'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** فاتورة الإيجار التي صدرت مع العقد من نقطة التأجير (TAS-3004)؛ وفاتورة الإرجاع في invoice للرسوم وما زاد بالتمديد */
    public function rentInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'rent_invoice_id');
    }

    /** سطور لم تُسلَّم بعد (تُستلم لاحقًا أو من موقع آخر أو تُوصَّل) في عقد مؤجَّر */
    public function pendingLines()
    {
        return $this->lines->whereNull('handed_at');
    }

    public function deposit(): BelongsTo
    {
        return $this->belongsTo(CustomerDeposit::class, 'customer_deposit_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RentalContractLine::class);
    }

    /** المؤجَّر الذي فات موعد إرجاعه */
    public function isOverdue(?\DateTimeInterface $at = null): bool
    {
        return $this->status === 'active' && $this->ends_at->lt($at ?? now());
    }

    /** الحالة المعروضة: المتأخر حالة مستقلة */
    public function state(): string
    {
        return $this->isOverdue() ? 'overdue' : $this->status;
    }

    public function scopeState(Builder $q, string $state): Builder
    {
        return match ($state) {
            'overdue' => $q->where('status', 'active')->where('ends_at', '<', now()),
            'active' => $q->where('status', 'active')->where('ends_at', '>=', now()),
            default => $q->where('status', $state),
        };
    }

    /** رصيد التأمين لدينا الآن */
    public function securityHeld(): float
    {
        return round((float) $this->security_paid - (float) $this->security_applied - (float) $this->security_refunded, 2);
    }

    /** سطور لم تُرجَع بعد (TAS-3029: الإرجاع الجزئي يُبقي العقد مؤجَّرًا على الباقي) */
    public function openLines()
    {
        return $this->lines->whereNull('returned_at');
    }

    /** فواتير العقد كلها: الإيجار، وكل إرجاع (جزئي أو نهائي) */
    public function invoiceIds(): array
    {
        return collect([$this->rent_invoice_id, $this->invoice_id])->merge($this->lines->pluck('return_invoice_id'))->filter()->unique()->values()->all();
    }

    /**
     * المبلغ المدفوع فعلًا على العقد (طلب حسن #117): العربون والتأمين، وما دُفع من الفواتير بالطرق الفعلية.
     * لا يدخله الخصم من العربون أو التأمين (دُفعا من قبل) ولا الآجل (لم يُدفع).
     */
    public function paidTotal(): float
    {
        $ids = $this->invoiceIds();
        $paid = $ids ? (float) InvoicePayment::whereIn('invoice_id', $ids)->whereNotIn('method', ['deposit', 'rental_security', 'credit'])->sum('amount') : 0.0;

        return round((float) $this->down_payment + (float) $this->security_paid + $paid, 2);
    }

    public function badgeClass(): string
    {
        return match ($this->state()) { 'reserved' => 'badge-warn', 'active' => 'badge-good', 'overdue' => 'badge-bad', default => '' };
    }
}
