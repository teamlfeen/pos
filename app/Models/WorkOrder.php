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
    public const KINDS = ['vehicle' => 'سيارات', 'device' => 'أجهزة وجوالات', 'tailoring' => 'خياطة وتفصيل', 'general' => 'عام'];

    /** مصدر القماش في أمر التفصيل */
    public const FABRIC_SOURCES = ['shop' => 'من المحل', 'customer' => 'من العميل'];

    /** الملحقات الشائعة عند الاستلام (تُختار بنقرة، ويُكتب غيرها) */
    public const ACCESSORIES = [
        'vehicle' => ['الإطار الاحتياطي', 'الرافعة والعدة', 'مثلث التحذير', 'طفاية الحريق', 'الفرش', 'الاستمارة', 'مفتاح احتياطي', 'شاشة الراديو'],
        'device' => ['الشاحن', 'الكابل', 'الغطاء', 'الشريحة', 'بطاقة الذاكرة', 'العلبة', 'السماعة', 'القلم'],
        'tailoring' => [],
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

    /** النوع الافتراضي لأمر جديد: نوع أول مركز صيانة للمنشأة، وإلا الخياطة لنشاطها، وإلا عام */
    public static function defaultKind(Establishment $est): string
    {
        return Location::whereHas('branch', fn ($b) => $b->where('establishment_id', $est->id))->where('type', 'service_center')->where('is_active', true)
            ->whereNotNull('service_kind')->orderBy('id')->value('service_kind')
            ?? (in_array($est->business_kind, \App\Support\Tailoring::KINDS, true) ? 'tailoring' : 'general');
    }

    /** رابط رفع الصور من الهاتف ما زال صالحًا */
    public function uploadOpen(): bool
    {
        return $this->upload_token && $this->upload_expires_at?->isFuture();
    }

    protected function casts(): array
    {
        return ['items' => 'array', 'tasks' => 'array', 'intake' => 'array', 'estimate' => 'decimal:2', 'promised_on' => 'date', 'started_at' => 'datetime', 'ready_at' => 'datetime', 'delivered_at' => 'datetime',
            'upload_expires_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    /** الموعد الذي استُلمت منه السيارة (TAS-3146) */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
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

    /** تسمية ما استُلم حسب النوع */
    public function itemLabel(): string
    {
        return __(match ($this->kind) { 'vehicle' => 'المركبة', 'device' => 'الجهاز', 'tailoring' => 'القطعة', default => 'الجهاز / المركبة' });
    }

    public function isTailoring(): bool
    {
        return $this->kind === 'tailoring';
    }

    /** العربون المقبوض على أمر التفصيل */
    public function deposits(): HasMany
    {
        return $this->hasMany(CustomerDeposit::class);
    }

    /**
     * بنود الأمر محسوبة كما ستصدر في الفاتورة: السعر المثبت أو سعر الصنف في الفرع، والخصم، والضريبة حسب الصنف والمنشأة.
     *
     * @return array{lines: list<array>, net: float, vat: float, total: float, parts: float, services: float}
     */
    public function costing(): array
    {
        $rows = $this->items ?? [];
        $est = $this->establishment;
        $products = $rows ? Product::with('units', 'branchPrices', 'taxRate')->whereIn('id', array_column($rows, 'product_id'))->get()->keyBy('id') : collect();
        $lines = [];
        foreach ($rows as $i) {
            $p = $products[$i['product_id']] ?? null;
            if (! $p) {
                continue;
            }
            $unit = $p->units->firstWhere('id', $i['unit_id'] ?? null);
            $price = isset($i['price']) ? (float) $i['price'] : $p->salePrice($unit, $this->branch_id);
            $tax = \App\Services\Tax::forSale($p, $est);
            $calc = \App\Services\Pricing::line((float) $i['quantity'], $price, (float) ($i['discount'] ?? 0), $tax['vat_rate'], (bool) $est->prices_include_vat);
            $lines[] = [
                'product_id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'part' => $p->isStocked() || $p->isBundle(), 'added' => ! empty($i['added_at']),
                'quantity' => (float) $i['quantity'], 'unit' => $unit?->name ?? Product::unitLabel($p->unit), 'price' => $price,
                'discount' => (float) ($i['discount'] ?? 0), 'net' => $calc['net'], 'vat' => $calc['vat'], 'vat_rate' => (float) $tax['vat_rate'], 'total' => $calc['line_total'],
            ];
        }
        // قيمة الأمر المكتوبة بلا بنود أعمال = أجرة العمل: سطر خدمة يُرحَّل إلى الفاتورة والقطع فوقه (طلب حسن #18)
        if ((float) $this->estimate > 0 && ! array_filter($lines, fn ($l) => ! $l['part'])) {
            $p = self::labourProduct($est);
            $tax = \App\Services\Tax::forSale($p, $est);
            $calc = \App\Services\Pricing::line(1, (float) $this->estimate, 0, $tax['vat_rate'], (bool) $est->prices_include_vat);
            $lines[] = ['product_id' => $p->id, 'name' => __('أجرة العمل'), 'sku' => null, 'part' => false, 'added' => false, 'fee' => true,
                'quantity' => 1.0, 'unit' => Product::unitLabel($p->unit), 'price' => (float) $this->estimate, 'discount' => 0.0,
                'net' => $calc['net'], 'vat' => $calc['vat'], 'vat_rate' => (float) $tax['vat_rate'], 'total' => $calc['line_total']];
        }
        $sum = fn ($k, $f = null) => round(array_sum(array_column($f ? array_filter($lines, $f) : $lines, $k)), 2);

        return ['lines' => $lines, 'net' => $sum('net'), 'vat' => $sum('vat'), 'total' => $sum('total'),
            'parts' => $sum('total', fn ($l) => $l['part']), 'services' => $sum('total', fn ($l) => ! $l['part'])];
    }

    /** وصف العمل تحت سطر الأجرة في نقطة البيع: الفحص وما تم إصلاحه، والملاحظات */
    public function workSummary(): ?string
    {
        $parts = array_filter([$this->report ? __('الفحص وما تم إصلاحه').': '.$this->report : null, $this->notes ? __('ملاحظات').': '.$this->notes : null]);

        return $parts ? implode("\n", $parts) : null;
    }

    /** صنف خدمة «أجرة العمل» للمنشأة، يحمل قيمة الأمر حين لا بنود أعمال فيه. معروض للبيع لتحمّله نقطة البيع مع الطلب، ومستبعد من شبكتها وبحثها كرسوم التوصيل */
    public static function labourProduct(Establishment $est): Product
    {
        return Product::withTemplates()->where('establishment_id', $est->id)->where('sku', 'WO-LABOUR')->first()
            ?? Product::create(['establishment_id' => $est->id, 'sku' => 'WO-LABOUR', 'name' => 'أجرة العمل', 'name_en' => 'Labour', 'type' => 'service', 'unit' => 'pcs',
                'price' => 0, 'cost' => 0, 'is_active' => true, 'is_purchasable' => false]);
    }

    /** ما يُحفظ في الفاتورة (invoices.meta.work_order): الأمر سطرًا رئيسيًا بقيمته، وتحته بنوده */
    public function invoiceMeta(): array
    {
        return [
            'id' => $this->id, 'public_id' => $this->public_id, 'number' => $this->number, 'item' => $this->item,
            'identifier' => $this->identifier, 'identifier_label' => $this->identifierLabel(),
            'tasks' => array_map(fn ($t) => ['type' => __(self::TASK_TYPES[$t['type']] ?? 'أخرى'), 'text' => $t['text']], $this->tasks ?? []),
            'report' => $this->report ?: null, 'notes' => $this->notes ?: null, // الفحص وما تم إصلاحه، وملاحظات الأمر
            // الأعمال (أصناف غير مخزنية) لتمييزها عن قطع الغيار في الفاتورة
            'labour' => array_values(array_unique(array_column(array_filter($this->costing()['lines'], fn ($l) => ! $l['part']), 'product_id'))),
        ];
    }

    /** السجل الزمني للأمر من أوقاته المحفوظة (الأقدم أولًا) */
    public function timeline(): array
    {
        $req = $this->invoiceRequest;
        $inv = $req?->invoice;
        $events = array_filter([
            [$this->created_at, __('استُلم وفُتح الأمر'), $this->user?->name],
            $this->approved_at ? [$this->approved_at, __('وقّع العميل على الموافقة'), $this->approved_name] : null,
            $this->started_at ? [$this->started_at, __('بدأ العمل'), $this->technician?->name] : null,
            $req ? [$req->created_at, __('أُرسل طلب الفاتورة :number', ['number' => $req->number]), null] : null,
            $this->ready_at ? [$this->ready_at, __('صار جاهزًا للتسليم'), null] : null,
            $inv ? [$inv->issued_at ?? $inv->created_at, __('صدرت الفاتورة :number', ['number' => $inv->number]), null] : null,
            $this->delivered_at ? [$this->delivered_at, __('سُلّم للعميل'), null] : null,
        ]);
        usort($events, fn ($a, $b) => $a[0] <=> $b[0]);

        return array_map(fn ($e) => ['at' => $e[0], 'text' => $e[1], 'by' => $e[2]], $events);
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
