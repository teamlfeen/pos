<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** أمر شغل في الورشة: جديد ← قيد العمل ← جاهز ← مُسلَّم (أو ملغي) */
class WorkOrder extends Model
{
    public const STATUSES = ['new' => 'جديد', 'in_progress' => 'قيد العمل', 'ready' => 'جاهز للتسليم', 'delivered' => 'مُسلَّم', 'cancelled' => 'ملغي'];

    /** الانتقالات المسموحة */
    public const NEXT = [
        'new' => ['in_progress', 'cancelled'],
        'in_progress' => ['ready', 'new', 'cancelled'],
        'ready' => ['delivered', 'in_progress'],
        'delivered' => [],
        'cancelled' => ['new'],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['items' => 'array', 'estimate' => 'decimal:2', 'promised_on' => 'date', 'ready_at' => 'datetime', 'delivered_at' => 'datetime'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoiceRequest(): BelongsTo
    {
        return $this->belongsTo(InvoiceRequest::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(WorkOrderPhoto::class)->latest('id');
    }

    public function customerLabel(): string
    {
        return $this->party?->name ?? $this->customer_name ?? __('عميل نقدي');
    }

    public function phone(): ?string
    {
        return $this->party?->phone ?: $this->customer_phone;
    }

    /** الفاتورة إن صدرت من طلب الصندوق */
    public function invoice(): ?Invoice
    {
        return $this->invoiceRequest?->invoice;
    }

    public function isOpen(): bool
    {
        return ! in_array($this->status, ['delivered', 'cancelled'], true);
    }
}
