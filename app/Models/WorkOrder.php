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

    /** أنواع بنود العمل */
    public const TASK_TYPES = ['fault' => 'عطل', 'addition' => 'إضافة', 'repair' => 'إصلاح', 'other' => 'أخرى'];

    /** شروط المركز الافتراضية في ورقة الموافقة (تُعدَّل من صفحة أوامر الشغل) */
    public const DEFAULT_TERMS = [
        'يوافق العميل على فحص الجهاز وإصلاح البنود المذكورة، وأي عمل إضافي لا يُنفَّذ إلا بعد موافقته.',
        'التكلفة المذكورة تقديرية، وقد تتغير بعد الفحص، ويُبلَّغ العميل قبل التنفيذ.',
        'المركز غير مسؤول عن البيانات المحفوظة في الجهاز، وعلى العميل أخذ نسخة احتياطية قبل التسليم.',
        'يُستلم الجهاز بهذا الإيصال، والجهاز الذي لا يُستلم خلال 30 يومًا من إبلاغ العميل بجاهزيته لا يتحمل المركز مسؤوليته.',
    ];

    protected $guarded = ['id'];

    /** شروط المركز المحفوظة للمنشأة (وإلا الافتراضية) */
    public static function terms(Establishment $est): array
    {
        $t = $est->settings['work_orders']['terms'] ?? null;

        return is_array($t) && $t ? $t : self::DEFAULT_TERMS;
    }

    /** رابط رفع الصور من الهاتف ما زال صالحًا */
    public function uploadOpen(): bool
    {
        return $this->upload_token && $this->upload_expires_at?->isFuture();
    }

    protected function casts(): array
    {
        return ['items' => 'array', 'tasks' => 'array', 'estimate' => 'decimal:2', 'promised_on' => 'date', 'ready_at' => 'datetime', 'delivered_at' => 'datetime',
            'upload_expires_at' => 'datetime', 'approved_at' => 'datetime'];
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

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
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
