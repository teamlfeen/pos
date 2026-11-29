<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** أمر شغل في الورشة: جديد ← قيد العمل ← جاهز ← مُسلَّم (أو ملغي) */
class WorkOrder extends Model
{
    use HasPublicId;

    public const STATUSES = ['new' => 'جديد', 'in_progress' => 'قيد العمل', 'ready' => 'جاهز للتسليم', 'delivered' => 'مُسلَّم', 'cancelled' => 'ملغي'];

    /** الانتقالات المسموحة */
    public const NEXT = [
        'new' => ['in_progress', 'cancelled'],
        'in_progress' => ['ready', 'new', 'cancelled'],
        'ready' => ['delivered', 'in_progress'],
        'delivered' => [],
        'cancelled' => ['new'],
    ];

    /** أنواع بنود العمل (المفتاح fault للبيانات القديمة = فحص وتشخيص) */
    public const TASK_TYPES = ['fault' => 'فحص وتشخيص', 'repair' => 'إصلاح', 'addition' => 'تركيب وإضافة', 'maintenance' => 'صيانة دورية', 'other' => 'أخرى'];

    /** نوع مركز الخدمة: يحدد حقول الاستلام */
    public const KINDS = ['vehicle' => 'سيارات', 'device' => 'أجهزة وجوالات', 'general' => 'عام'];

    /** الملحقات الشائعة عند الاستلام (تُختار بنقرة، ويُكتب غيرها) */
    public const ACCESSORIES = [
        'vehicle' => ['الإطار الاحتياطي', 'الرافعة والعدة', 'مثلث التحذير', 'طفاية الحريق', 'الفرش', 'الاستمارة', 'مفتاح احتياطي', 'شاشة الراديو'],
        'device' => ['الشاحن', 'الكابل', 'الغطاء', 'الشريحة', 'بطاقة الذاكرة', 'العلبة', 'السماعة', 'القلم'],
        'general' => [],
    ];

    /** مراحل الصور */
    public const PHOTO_STAGES = ['intake' => 'عند الاستلام', 'work' => 'أثناء العمل', 'delivery' => 'قبل التسليم'];

    /** مستوى الوقود بالثُّمن (0–8) */
    public const FUEL = ['فارغ', '⅛', '¼', '⅜', '½', '⅝', '¾', '⅞', 'ممتلئ'];

    /** مناظر رسمة السيارة */
    public const VIEWS = ['side' => 'الجانب', 'front' => 'الأمام', 'back' => 'الخلف', 'top' => 'الأعلى'];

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

    /** النوع الافتراضي لأمر جديد: نوع أول مركز صيانة للمنشأة، وإلا عام */
    public static function defaultKind(Establishment $est): string
    {
        return Location::whereHas('branch', fn ($b) => $b->where('establishment_id', $est->id))->where('type', 'service_center')->where('is_active', true)
            ->whereNotNull('service_kind')->orderBy('id')->value('service_kind') ?? 'general';
    }

    /** رابط رفع الصور من الهاتف ما زال صالحًا */
    public function uploadOpen(): bool
    {
        return $this->upload_token && $this->upload_expires_at?->isFuture();
    }

    protected function casts(): array
    {
        return ['items' => 'array', 'tasks' => 'array', 'intake' => 'array', 'estimate' => 'decimal:2', 'promised_on' => 'date', 'ready_at' => 'datetime', 'delivered_at' => 'datetime',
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

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** تسمية المعرّف حسب النوع: اللوحة للسيارة، والرقم التسلسلي للجهاز */
    public function identifierLabel(): string
    {
        return __(match ($this->kind) { 'vehicle' => 'رقم اللوحة', 'device' => 'الرقم التسلسلي / IMEI', default => 'الرقم المميز' });
    }

    /** إجمالي البنود التقريبي (السعر المثبت أو سعر الصنف) */
    public function itemsTotal(): float
    {
        $rows = $this->items ?? [];
        if (! $rows) {
            return 0.0;
        }
        $products = Product::with('units')->whereIn('id', array_column($rows, 'product_id'))->get()->keyBy('id');

        return round(array_sum(array_map(function ($i) use ($products) {
            $p = $products[$i['product_id']] ?? null;
            $price = $i['price'] ?? ($p ? $p->salePrice($p->units->firstWhere('id', $i['unit_id'] ?? null)) : 0);

            return (float) $price * (float) $i['quantity'] - (float) ($i['discount'] ?? 0);
        }, $rows)), 2);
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
