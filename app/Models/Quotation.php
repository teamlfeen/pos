<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** عرض سعر للعميل؛ لما يتأكد يصير أمر بيع يحجز الكمية، ثم يتحول لفاتورة */
class Quotation extends Model
{
    use HasPublicId;

    public const STATUSES = [
        'draft' => 'مسودة',
        'sent' => 'مرسل للعميل',
        'accepted' => 'مقبول',
        'order_draft' => 'أمر بيع مسودة',
        'ordered' => 'أمر بيع قائم',
        'invoiced' => 'تمت الفوترة',
        'rejected' => 'مرفوض',
        'cancelled' => 'ملغي',
        'expired' => 'منتهي الصلاحية',
    ];

    public const TONES = [
        'draft' => 'badge', 'sent' => 'badge-warn', 'accepted' => 'badge-good', 'order_draft' => 'badge', 'ordered' => 'badge-warn',
        'invoiced' => 'badge-good', 'rejected' => 'badge-bad', 'cancelled' => 'badge', 'expired' => 'badge-bad',
    ];

    /** شروط الدفع المتفق عليها (تُطبع في العرض وأمر البيع) */
    public const PAYMENT_TERMS = [
        'cash' => 'نقدًا عند التأكيد',
        'advance' => 'دفعة مقدمة والباقي عند الاستلام',
        'on_delivery' => 'الدفع عند الاستلام',
        'credit' => 'آجل',
    ];

    /** حالات العرض اللي لسه ما تأكدت (تقدر تنتهي صلاحيتها وتتعدل) */
    public const OPEN = ['draft', 'sent', 'accepted'];

    /** تقدر تتعدل أصنافها: العرض قبل القبول، وأمر البيع المسودة (ما حجز شي بعد) */
    public const EDITABLE = ['draft', 'sent', 'order_draft'];

    /** صار أمر بيع (مسودة أو قائم) */
    public function isOrder(): bool
    {
        return (bool) $this->order_number;
    }

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::creating(fn (Quotation $q) => $q->public_token ??= Str::random(40));
    }

    protected function casts(): array
    {
        return [
            'issued_on' => DateOnly::class, 'valid_until' => DateOnly::class, 'delivery_on' => DateOnly::class, 'payment_days' => 'integer', 'advance_percent' => 'float',
            'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'vat' => 'decimal:2', 'total' => 'decimal:2',
            'sent_at' => 'datetime', 'drafted_at' => 'datetime', 'accepted_at' => 'datetime', 'ordered_at' => 'datetime', 'closed_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class)->orderBy('sort')->orderBy('id');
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

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** مندوب المبيعات (إن لم يُحدَّد فهو منشئ المستند) */
    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'salesperson_id');
    }

    /** شروط الدفع نصًا: «آجل 30 يومًا من تاريخ الفاتورة»، «دفعة مقدمة 30% والباقي عند الاستلام» */
    public function paymentTermsText(): ?string
    {
        $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');

        return match ($this->payment_terms) {
            null, '' => null,
            'credit' => $this->payment_days ? __('آجل :days يومًا من تاريخ الفاتورة', ['days' => $this->payment_days]) : __('آجل'),
            'advance' => $this->advance_percent ? __('دفعة مقدمة :pct% والباقي عند الاستلام', ['pct' => $n($this->advance_percent)]) : __(self::PAYMENT_TERMS['advance']),
            default => __(self::PAYMENT_TERMS[$this->payment_terms] ?? $this->payment_terms),
        };
    }

    public function orderedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ordered_by');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** فواتير الأمر (التسليم الجزئي يعطي أكثر من فاتورة) */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->where('kind', 'sale')->orderBy('id');
    }

    public function isPartlyDelivered(): bool
    {
        return $this->items->contains(fn ($i) => (float) $i->delivered_quantity > 0);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_id');
    }

    public function deposits(): HasMany
    {
        return $this->hasMany(CustomerDeposit::class);
    }

    public function isExpired(): bool
    {
        return in_array($this->status, self::OPEN, true) && $this->valid_until
            && $this->valid_until->toDateString() < now(config('app.display_timezone'))->toDateString();
    }

    /** الحالة المعروضة: العرض المفتوح بعد تاريخ الصلاحية = منتهي */
    public function displayStatus(): string
    {
        return $this->isExpired() ? 'expired' : $this->status;
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE, true);
    }

    /** العميل يقدر يقبل/يرفض من الرابط */
    public function canRespond(): bool
    {
        return $this->status === 'sent' && ! $this->isExpired();
    }

    public function displayNumber(): string
    {
        return $this->order_number ?? $this->number;
    }

    public function customerName(): string
    {
        return $this->party?->name ?? $this->buyer_name ?? __('عميل');
    }

    public function customerPhone(): ?string
    {
        return $this->party?->phone ?? $this->buyer_phone;
    }

    /** رابط واتساب جاهز برسالة فيها رابط العرض */
    public function whatsappUrl(): ?string
    {
        $phone = preg_replace('/\D+/', '', (string) $this->customerPhone());
        if (! $phone) {
            return null;
        }
        if (str_starts_with($phone, '05')) {
            $phone = '966'.substr($phone, 1);
        }
        $title = $this->order_number ? __('أمر البيع') : __('عرض السعر');
        $text = __("مرحبًا :customer،\n:title :number بمبلغ :amount :cur\n:url", ['cur' => \App\Support\Currency::text($this->establishment?->currency), 'customer' => $this->customerName(), 'title' => $title, 'number' => $this->displayNumber(), 'amount' => number_format((float) $this->total, 2), 'url' => \App\Support\StoreDomain::route('quotations.public', $this->public_token)]);

        return 'https://wa.me/'.$phone.'?text='.rawurlencode($text);
    }
}
