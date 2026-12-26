<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Services\Pricing;
use App\Services\Tax;
use App\Support\StoreDomain;
use App\Support\Tailoring;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** أمر شغل في الورشة: جديد ← قيد العمل ← جاهز ← مُسلَّم (أو ملغي)، والصيانة المنزلية: جديد ← مؤكد ← في الطريق ← قيد العمل ← منجز */
class WorkOrder extends Model
{
    use HasPublicId;

    public const STATUSES = ['new' => 'جديد', 'confirmed' => 'مؤكد', 'on_way' => 'في الطريق', 'in_progress' => 'قيد العمل', 'ready' => 'جاهز للتسليم', 'delivered' => 'مُسلَّم', 'cancelled' => 'ملغي'];

    /** الانتقالات المسموحة */
    public const NEXT = [
        'new' => ['in_progress', 'cancelled'],
        'in_progress' => ['ready', 'new', 'cancelled'],
        'ready' => ['delivered', 'in_progress'],
        'delivered' => [],
        'cancelled' => ['new'],
    ];

    /** انتقالات الصيانة المنزلية (TAS-3953): الفني يزور العميل، فلا «جاهز للتسليم»، والإنجاز هو delivered */
    public const HOME_NEXT = [
        'new' => ['confirmed', 'cancelled'],
        'confirmed' => ['on_way', 'new', 'cancelled'],
        'on_way' => ['in_progress', 'confirmed', 'cancelled'],
        'in_progress' => ['delivered', 'on_way', 'cancelled'],
        'delivered' => [],
        'cancelled' => ['new'],
    ];

    /** أنواع بنود العمل (المفتاح fault للبيانات القديمة = فحص وتشخيص) */
    public const TASK_TYPES = ['fault' => 'فحص وتشخيص', 'repair' => 'إصلاح', 'addition' => 'تركيب وإضافة', 'maintenance' => 'صيانة دورية', 'other' => 'أخرى'];

    /** نوع مركز الخدمة: يحدد حقول الاستلام */
    public const KINDS = ['vehicle' => 'سيارات', 'device' => 'أجهزة وجوالات', 'tailoring' => 'خياطة وتفصيل', 'home' => 'صيانة منزلية', 'general' => 'عام'];

    /** الانتقالات المسموحة من الحالة حسب نوع الأمر */
    public static function nextFor(?string $kind, string $status): array
    {
        return ($kind === 'home' ? self::HOME_NEXT : self::NEXT)[$status] ?? [];
    }

    /** مراحل الأمر بالترتيب (لشريط التتبع) */
    public static function stepsFor(?string $kind): array
    {
        return $kind === 'home' ? ['new', 'confirmed', 'on_way', 'in_progress', 'delivered'] : ['new', 'in_progress', 'ready', 'delivered'];
    }

    /** اسم الحالة مترجمًا: «مُسلَّم» في الصيانة المنزلية اسمه «منجز» */
    public static function statusLabel(?string $status, ?string $kind = null): string
    {
        return $kind === 'home' && $status === 'delivered' ? __('منجز') : __(self::STATUSES[$status] ?? (string) $status);
    }

    public function isHome(): bool
    {
        return $this->kind === 'home';
    }

    /** أمر الضمان مرتبط بالأمر الأصلي (TAS-3953) */
    public function warrantyOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'warranty_of_id');
    }

    /**
     * أسطر فاتورة الأمر التي ما زال ضمانها ساريًا (الخدمات والقطع بمدة ضمان)، لطلب الضمان المجاني على أمر منجز.
     *
     * @return \Illuminate\Support\Collection<int, InvoiceItem>
     */
    public function warrantyItems()
    {
        $inv = $this->status === 'delivered' ? $this->invoice() : null;
        if (! $inv) {
            return collect();
        }
        $today = now(config('app.display_timezone'))->toDateString();

        return $inv->items()->whereNotNull('warranty_ends_on')->get()->filter(fn (InvoiceItem $i) => $i->hasWarranty() && $i->warranty_ends_on->toDateString() >= $today)->values();
    }

    /** آخر يوم في ضمان الأمر (الأبعد بين أسطره)، أو null */
    public function warrantyUntil(): ?string
    {
        return $this->warrantyItems()->max(fn ($i) => $i->warranty_ends_on->toDateString());
    }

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

    /** قائمة فحص السيارة عند الاستلام (موظف المعاينة، TAS-3285) */
    public const CHECKS = [
        'body' => 'الهيكل والصبغ', 'glass' => 'الزجاج والمرايا', 'lights' => 'الأنوار والإشارات', 'tires' => 'الإطارات والجنوط',
        'wipers' => 'المساحات', 'brakes' => 'الفرامل', 'engine' => 'المحرك', 'oil' => 'الزيت والسوائل', 'battery' => 'البطارية',
        'ac' => 'المكيف', 'interior' => 'المقصورة والمقاعد', 'dashboard' => 'لوحة العدادات والتنبيهات',
    ];

    /** حالة بند الفحص */
    public const CHECK_STATES = ['ok' => 'سليم', 'attention' => 'يحتاج متابعة', 'damaged' => 'تالف'];

    /** مناظر رسمة السيارة */
    public const VIEWS = ['side' => 'الجانب', 'front' => 'الأمام', 'back' => 'الخلف', 'top' => 'الأعلى'];

    /** رسمة السيارة لكل منظر: [viewBox، المسارات] (صفحة الأمر والتقرير وPDF) */
    public const CAR_SVG = [
        'side' => ['0 0 240 110', '<path d="M8 78V62q2-9 22-12l40-6q22-22 52-24h34q22 2 38 22l26 5q12 3 12 14v17z"/><path d="M78 44q18-16 42-17h12v17zM138 27h16q14 1 26 17h-42z"/><path d="M134 27v51M70 78V50"/><circle cx="56" cy="80" r="15"/><circle cx="56" cy="80" r="6"/><circle cx="192" cy="80" r="15"/><circle cx="192" cy="80" r="6"/><path d="M222 58h10M8 64h8"/>'],
        'front' => ['-45 0 240 110', '<path d="M38 18h74l14 32H24z"/><path d="M44 24h62l9 22H35z"/><path d="M14 52h122q6 0 6 8v28H8V60q0-8 6-8z"/><rect x="50" y="64" width="50" height="14" rx="3"/><path d="M16 62h24v8H16zM110 62h24v8h-24z"/><path d="M14 88v14h18V88M118 88v14h18V88"/><path d="M8 52l-6-4M142 52l6-4"/>'],
        'back' => ['-45 0 240 110', '<path d="M38 18h74l14 32H24z"/><path d="M46 24h58l8 20H38z"/><path d="M14 52h122q6 0 6 8v28H8V60q0-8 6-8z"/><rect x="55" y="68" width="40" height="12" rx="2"/><path d="M14 60h28v10H14zM108 60h28v10h-28z"/><path d="M14 88v14h18V88M118 88v14h18V88"/>'],
        'top' => ['0 0 240 110', '<rect x="8" y="14" width="224" height="82" rx="36"/><path d="M62 22q-14 33 0 66M178 22q12 33 0 66"/><path d="M78 20h86v70H78z"/><path d="M62 22l16-2M62 88l16 2M178 22l-14-2M178 88l-14 2"/><path d="M30 30q-10 25 0 50"/>'],
    ];

    /** قائمة فحص الجهاز عند الاستلام (جوال، لابتوب، جهاز منزلي — TAS-3286) */
    public const DEVICE_CHECKS = [
        'screen' => 'الشاشة واللمس', 'battery' => 'البطارية', 'charging' => 'منفذ الشحن', 'cameras' => 'الكاميرات', 'audio' => 'السماعة والميكروفون',
        'buttons' => 'الأزرار', 'frame' => 'الهيكل والإطار', 'back_cover' => 'الغطاء الخلفي', 'network' => 'الشبكة والاتصال', 'biometrics' => 'البصمة والتعرف على الوجه',
        'liquid' => 'مؤشر السوائل', 'power' => 'التشغيل',
    ];

    /** مناظر رسمة الجهاز */
    public const DEVICE_VIEWS = ['screen' => 'الأمام والشاشة', 'rear' => 'الخلف', 'edges' => 'الأطراف والمنافذ', 'laptop' => 'لابتوب'];

    /** رسمة الجهاز لكل منظر: [viewBox، المسارات]، بنسبة رسمة السيارة نفسها */
    public const DEVICE_SVG = [
        'screen' => ['0 0 240 110', '<rect x="94" y="3" width="52" height="104" rx="9"/><rect x="98.5" y="9" width="43" height="92" rx="4"/><rect x="113" y="12" width="14" height="4" rx="2"/><path d="M146 30v12M94 26v8M94 38v12"/>'],
        'rear' => ['0 0 240 110', '<rect x="94" y="3" width="52" height="104" rx="9"/><rect x="99" y="8" width="22" height="26" rx="6"/><circle cx="105.5" cy="15" r="3.6"/><circle cx="105.5" cy="27" r="3.6"/><circle cx="114.5" cy="21" r="2"/><circle cx="120" cy="64" r="6"/><path d="M146 30v12M94 26v8M94 38v12"/>'],
        'edges' => ['0 0 240 110', '<rect x="22" y="5" width="9" height="100" rx="4"/><path d="M19 24v10M19 38v10"/><rect x="58" y="5" width="9" height="100" rx="4"/><path d="M70 30v14"/><rect x="96" y="22" width="126" height="9" rx="4"/><circle cx="110" cy="26.5" r="1.4"/><rect x="96" y="79" width="126" height="9" rx="4"/><rect x="151" y="81.5" width="16" height="4" rx="2"/><path d="M128 83.5h2M133 83.5h2M184 83.5h2M189 83.5h2"/>'],
        'laptop' => ['0 0 240 110', '<rect x="58" y="4" width="124" height="76" rx="5"/><rect x="64" y="10" width="112" height="64" rx="2"/><circle cx="120" cy="7" r="1.2"/><path d="M36 84h168l-10 20H46z"/><path d="M106 96h28"/><path d="M58 84v-4M182 84v-4"/>'],
    ];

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
            ?? (in_array($est->business_kind, Tailoring::KINDS, true) ? 'tailoring' : 'general');
    }

    /** رابط رفع الصور من الهاتف ما زال صالحًا */
    public function uploadOpen(): bool
    {
        return $this->upload_token && $this->upload_expires_at?->isFuture();
    }

    protected function casts(): array
    {
        return ['items' => 'array', 'tasks' => 'array', 'intake' => 'array', 'estimate' => 'decimal:2', 'promised_on' => 'date', 'scheduled_at' => 'datetime', 'started_at' => 'datetime', 'ready_at' => 'datetime', 'delivered_at' => 'datetime',
            'upload_expires_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    /** قائمة الفحص حسب النوع: الجهاز له قائمته، وغيره قائمة السيارة */
    public static function checksFor(?string $kind): array
    {
        return $kind === 'device' ? self::DEVICE_CHECKS : self::CHECKS;
    }

    /** مناظر الرسمة حسب النوع (السيارة والجهاز فقط) */
    public static function viewsFor(?string $kind): array
    {
        return match ($kind) { 'vehicle' => self::VIEWS, 'device' => self::DEVICE_VIEWS, default => [] };
    }

    /** رسمات المناظر حسب النوع: [view => [viewBox، المسارات]] */
    public static function svgFor(?string $kind): array
    {
        return match ($kind) { 'vehicle' => self::CAR_SVG, 'device' => self::DEVICE_SVG, default => [] };
    }

    /** اسم المنظر لأي نوع (مفاتيح السيارة والجهاز مختلفة) */
    public static function viewLabel(string $view): string
    {
        return __(self::VIEWS[$view] ?? self::DEVICE_VIEWS[$view] ?? $view);
    }

    /** اسم بند الفحص حسب النوع */
    public static function checkLabel(string $key, ?string $kind): string
    {
        return __(self::checksFor($kind)[$key] ?? $key);
    }

    /** بنود الفحص المحفوظة بترتيب قائمة النوع (MySQL يعيد ترتيب مفاتيح JSON) */
    public static function orderedChecks(?array $checks, ?string $kind = 'vehicle'): array
    {
        return array_intersect_key(array_replace(array_fill_keys(array_keys(self::checksFor($kind)), null), $checks ?? []), $checks ?? []);
    }

    /** منظر السيارة أو الجهاز SVG مستقلًا بنقاط الضرر المرقّمة (للـ PDF، حيث لا يُعتمد SVG المضمَّن) */
    public static function carSvg(string $view, array $damage): string
    {
        [$box, $paths] = self::CAR_SVG[$view] ?? self::DEVICE_SVG[$view];
        [$x0, $y0, $w, $h] = array_map('floatval', explode(' ', $box));
        $pts = '';
        foreach (array_values($damage) as $i => $d) {
            if (($d['v'] ?? null) === $view) {
                $cx = $x0 + $d['x'] * $w / 100;
                $cy = $y0 + $d['y'] * $h / 100;
                $pts .= '<circle cx="'.$cx.'" cy="'.$cy.'" r="7" fill="#000"/><text x="'.$cx.'" y="'.($cy + 3.2).'" text-anchor="middle" font-size="9" font-weight="700" fill="#fff" font-family="sans-serif">'.($i + 1).'</text>';
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="'.$box.'" width="480" height="220"><g fill="none" stroke="#333" stroke-width="1.6" stroke-linejoin="round">'.$paths.'</g>'.$pts.'</svg>';
    }

    /** رابط تقرير الفحص العام للعميل (بالصور وحالة الاستلام)، أو null قبل إنشائه */
    public function reportUrl(bool $pdf = false): ?string
    {
        return $this->report_token ? StoreDomain::route($pdf ? 'work-orders.inspection.pdf' : 'work-orders.inspection', $this->report_token) : null;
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
        return __(match ($this->kind) {
            'vehicle' => 'رقم اللوحة', 'device' => 'الرقم التسلسلي / IMEI', 'home' => 'الطراز أو الرقم التسلسلي', default => 'الرقم المميز'
        });
    }

    /** تسمية ما استُلم حسب النوع */
    public function itemLabel(): string
    {
        return __(match ($this->kind) {
            'vehicle' => 'المركبة', 'device' => 'الجهاز المستلم', 'tailoring' => 'القطعة', 'home' => 'الأجهزة', default => 'الجهاز / المركبة'
        });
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
            $tax = Tax::forSale($p, $est);
            $calc = Pricing::line((float) $i['quantity'], $price, (float) ($i['discount'] ?? 0), $tax['vat_rate'], (bool) $est->prices_include_vat);
            $lines[] = [
                'product_id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'part' => $p->isStocked() || $p->isBundle(), 'added' => ! empty($i['added_at']),
                'quantity' => (float) $i['quantity'], 'unit' => $unit?->name ?? Product::unitLabel($p->unit), 'price' => $price,
                'discount' => (float) ($i['discount'] ?? 0), 'net' => $calc['net'], 'vat' => $calc['vat'], 'vat_rate' => (float) $tax['vat_rate'], 'total' => $calc['line_total'],
            ];
        }
        // قيمة الأمر المكتوبة بلا بنود أعمال = أجرة العمل: سطر خدمة يُرحَّل إلى الفاتورة والقطع فوقه (طلب حسن #18)
        if ((float) $this->estimate > 0 && ! array_filter($lines, fn ($l) => ! $l['part'])) {
            $p = self::labourProduct($est);
            $tax = Tax::forSale($p, $est);
            $calc = Pricing::line(1, (float) $this->estimate, 0, $tax['vat_rate'], (bool) $est->prices_include_vat);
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
            [$this->created_at, $this->source === 'store' ? __('طلبه العميل من المتجر') : __('استُلم وفُتح الأمر'), $this->user?->name],
            $this->approved_at ? [$this->approved_at, __('وقّع العميل على الموافقة'), $this->approved_name] : null,
            $this->started_at ? [$this->started_at, __('بدأ العمل'), $this->technician?->name] : null,
            $req ? [$req->created_at, __('أُرسل طلب الفاتورة :number', ['number' => $req->number]), null] : null,
            $this->ready_at ? [$this->ready_at, __('صار جاهزًا للتسليم'), null] : null,
            $inv ? [$inv->issued_at ?? $inv->created_at, __('صدرت الفاتورة :number', ['number' => $inv->number]), null] : null,
            $this->delivered_at ? [$this->delivered_at, $this->isHome() ? __('أُنجز العمل') : __('سُلّم للعميل'), null] : null,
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
