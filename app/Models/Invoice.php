<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Invoice extends Model
{
    use HasPublicId;

    /** مستندات المبيعات (فاتورة + إشعار دائن) — فواتير الدفعات المقدمة ما تدخل المبيعات والأرباح */
    public const SALES_KINDS = ['sale', 'credit_note'];

    /** فاتورة دفعة مقدمة (386) وإشعار دائن عليها عند رد العربون */
    public const PREPAYMENT_KINDS = ['prepayment', 'prepayment_refund'];

    /** حالة الفاتورة عند الهيئة: [التسمية، اللون] */
    public const ZATCA_STATUSES = [
        'not_applicable' => ['المرحلة الأولى (QR)', ''], 'pending_report' => ['بانتظار الإبلاغ', 'warn'],
        'reported' => ['مُبلَّغة', 'good'], 'reported_warnings' => ['مُبلَّغة بملاحظات', 'good'],
        'pending_clearance' => ['بانتظار الاعتماد', 'warn'], 'cleared' => ['معتمدة', 'good'],
        'cleared_warnings' => ['معتمدة بملاحظات', 'good'], 'rejected' => ['مرفوضة — تحتاج مراجعة', 'bad'],
    ];

    /** قناة البيع التي صدرت منها الفاتورة (TAS-3922): نقطة البيع، أو طلب المتجر الإلكتروني، أو طلب المنيو */
    public const CHANNELS = ['shop' => 'نقطة البيع', 'store' => 'المتجر الإلكتروني', 'menu' => 'المنيو الإلكتروني'];

    public const TONE_CLASSES = [
        'good' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300',
        'warn' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300',
        'bad' => 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300',
        '' => '',
    ];

    /** @return array{0:string,1:string} [التسمية، كلاس الشارة] */
    /** شارة الاستحقاق للفاتورة الآجلة غير المسددة: [tone, نص] أو null */
    public function dueBadge(): ?array
    {
        // ما سُدّد لاحقًا بسند قبض مخصص على الفاتورة (allocated) يُحسب مع المدفوع عند البيع
        if (! $this->due_date || (float) $this->total - (float) $this->paid - (float) $this->allocated <= 0.004) {
            return null;
        }
        $left = (int) now(config('app.display_timezone'))->startOfDay()->diffInDays(Carbon::parse($this->due_date->toDateString(), config('app.display_timezone')), false);

        return match (true) {
            $left < 0 => ['bad', __('متأخرة :days يوم', ['days' => -$left])],
            $left === 0 => ['warn', __('تستحق اليوم')],
            $left <= 7 => ['warn', __('تستحق بعد :days يوم', ['days' => $left])],
            default => [null, __('تستحق :date', ['date' => $this->due_date->format('Y-m-d')])],
        };
    }

    /** أمر الشغل الذي صدرت منه الفاتورة: يُعرض سطرًا رئيسيًا بقيمته وتحته البنود (null لغيرها) */
    public function workOrder(): ?array
    {
        return $this->meta['work_order'] ?? null;
    }

    /** فاتورة السائح (وضع السائح): {name, passport, nationality} */
    public function tourist(): ?array
    {
        return $this->meta['tourist'] ?? null;
    }

    public function zatcaBadge(): array
    {
        [$label, $tone] = self::ZATCA_STATUSES[$this->zatca_status ?? 'not_applicable'] ?? [$this->zatca_status, ''];

        return [__((string) $label), self::TONE_CLASSES[$tone]];
    }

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
            'due_date' => 'date',
            'offline_at' => 'datetime',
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
        return $this->belongsTo(CashRegister::class)->withoutGlobalScope(CashRegister::CHANNEL);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    /** المدير اللي وافق برمزه على خصم فوق حد الكاشير */
    public function discountApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discount_approved_by');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function releaseSlips(): HasMany
    {
        return $this->hasMany(ReleaseSlip::class);
    }

    /** سند استلام العميل إن وُجد (TAS-2757) */
    public function deliveryReceipt(): HasOne
    {
        return $this->hasOne(DeliveryReceipt::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class);
    }

    /** الإضافات المجانية من الخامات (TAS-3965) */
    public function freeItems(): HasMany
    {
        return $this->hasMany(FreeItem::class);
    }

    /**
     * ما سلّمه العميل في دفعة: الدفعة تُحفظ بالمبلغ المطبق، والباقي خُصم من النقد بالترتيب (SaleService::normalizePayments)،
     * فيعود إلى النقد في الإيصال: «نقد 500» ثم «الباقي 475» لا «نقد 25» (BUG-4672)
     */
    public function tendered(InvoicePayment $payment): float
    {
        $change = (float) $this->change_due;
        if ($change <= 0 || $payment->method !== 'cash') {
            return (float) $payment->amount;
        }
        $first = $this->payments->firstWhere('method', 'cash');

        return round((float) $payment->amount + ($first?->is($payment) ? $change : 0), 2);
    }

    public function zatcaSubmissions(): HasMany
    {
        return $this->hasMany(ZatcaSubmission::class);
    }

    public function zatcaEgsUnit(): BelongsTo
    {
        return $this->belongsTo(ZatcaEgsUnit::class);
    }

    public function restaurantOrder(): BelongsTo
    {
        return $this->belongsTo(RestaurantOrder::class);
    }

    /** قناة الفاتورة (CHANNELS): طلب متجر، أو طلب مطعم أنشأه المنيو، وإلا نقطة البيع */
    public function channel(): string
    {
        return match (true) {
            $this->online_order_id !== null => 'store',
            $this->restaurant_order_id !== null && $this->restaurantOrder?->menuRequest !== null => 'menu',
            default => 'shop',
        };
    }

    /** يصفّي الفواتير بقناتها */
    public function scopeChannel($query, string $channel)
    {
        return match ($channel) {
            'store' => $query->whereNotNull('online_order_id'),
            'menu' => $query->whereNull('online_order_id')->whereHas('restaurantOrder.menuRequest'),
            'shop' => $query->whereNull('online_order_id')->whereDoesntHave('restaurantOrder.menuRequest'),
            default => $query,
        };
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** إشعارات الدائن الصادرة على الفاتورة */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(self::class, 'original_invoice_id')->where('kind', 'credit_note')->where('status', 'issued');
    }

    /** حالة الإرجاع: null أو partial أو full (بالمبالغ؛ يستخدم returned_total من withSum إن حُمّل) */
    public function returnState(): ?string
    {
        if ($this->kind !== 'sale') {
            return null;
        }
        // withSum يعطي null لفاتورة بلا إشعار دائن: المفتاح موجود فلا استعلام لكل صف
        $back = (float) (array_key_exists('returned_total', $this->attributes) ? $this->returned_total : $this->creditNotes()->sum('total'));

        return $back < 0.005 ? null : ($back + 0.01 >= (float) $this->total ? 'full' : 'partial');
    }

    /** شارة حالة الفاتورة: المرتجع أولًا، ثم السداد */
    public function statusBadge(): array
    {
        return match ($this->returnState()) {
            'full' => ['bad', __('مرتجعة بالكامل')],
            'partial' => ['warn', __('مرتجعة جزئيًا')],
            default => match (true) {
                $this->payment_status === 'paid' => ['good', __('مدفوعة')],
                // آجلة سُدّدت لاحقًا بسندات قبض مخصصة عليها
                (float) $this->allocated > 0 && (float) $this->total - (float) $this->paid - (float) $this->allocated <= 0.004 => ['good', __('مسدّدة')],
                $this->payment_status === 'partial' || (float) $this->allocated > 0 => ['warn', __('مدفوعة جزئيًا')],
                default => ['warn', __('آجلة')],
            },
        };
    }

    public function originalInvoice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'original_invoice_id');
    }

    /** خصومات الدفعات المقدمة في هذه الفاتورة (سطر لكل عربون مخصوم) */
    /** الدفعات المقدمة المخصومة اللي لها فاتورة 386 (PrepaidAmount) — المستحق = الإجمالي ناقصها */
    public function prepaidDeducted(): float
    {
        return $this->kind === 'sale'
            ? round((float) $this->depositUses()->whereHas('deposit', fn ($q) => $q->whereNotNull('invoice_id'))->sum('amount'), 2)
            : 0.0;
    }

    public function depositUses(): HasMany
    {
        return $this->hasMany(CustomerDepositUse::class)->where('kind', 'invoice');
    }

    /** العربون اللي صدرت له هذه الفاتورة (للدفعة المقدمة) */
    public function deposit(): HasOne
    {
        return $this->hasOne(CustomerDeposit::class);
    }

    public function isPrepayment(): bool
    {
        return in_array($this->kind, self::PREPAYMENT_KINDS, true);
    }

    /** إشعار دائن (مرتجع بيع أو رد دفعة مقدمة) */
    public function isCreditNote(): bool
    {
        return in_array($this->kind, ['credit_note', 'prepayment_refund'], true);
    }
}
