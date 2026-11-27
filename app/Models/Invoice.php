<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Invoice extends Model
{
    /** حالة الفاتورة عند الهيئة: [التسمية، اللون] */
    public const ZATCA_STATUSES = [
        'not_applicable' => ['المرحلة الأولى (QR)', ''], 'pending_report' => ['بانتظار الإبلاغ', 'warn'],
        'reported' => ['مُبلَّغة', 'good'], 'reported_warnings' => ['مُبلَّغة بملاحظات', 'good'],
        'pending_clearance' => ['بانتظار الاعتماد', 'warn'], 'cleared' => ['معتمدة', 'good'],
        'cleared_warnings' => ['معتمدة بملاحظات', 'good'], 'rejected' => ['مرفوضة — تحتاج مراجعة', 'bad'],
    ];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(function (Invoice $invoice) {
            $invoice->uuid ??= (string) Str::uuid();
            $invoice->public_token ??= Str::random(40);
            if (! $invoice->department_id && $invoice->cash_register_id) {
                $invoice->department_id = CashRegister::whereKey($invoice->cash_register_id)->value('department_id');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'vat' => 'decimal:2',
            'total' => 'decimal:2',
            'paid' => 'decimal:2',
            'change_due' => 'decimal:2',
            'meta' => 'array',
            'issued_at' => 'datetime',
            'zatca_response' => 'array',
            'zatca_next_attempt_at' => 'datetime',
            'zatca_reported_at' => 'datetime',
        ];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function cashRegister(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class);
    }

    public function zatcaSubmissions(): HasMany
    {
        return $this->hasMany(ZatcaSubmission::class);
    }

    public function zatcaEgsUnit(): BelongsTo
    {
        return $this->belongsTo(ZatcaEgsUnit::class);
    }

    public function originalInvoice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'original_invoice_id');
    }

    public function getRouteKeyName(): string
    {
        return 'id';
    }
}
