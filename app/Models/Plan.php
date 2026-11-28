<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** باقة اشتراك في المنصة: السعر الشهري/السنوي وحدود الفروع والمستخدمين والصناديق */
class Plan extends Model
{
    // بلا قائمة حماية: مايقريشن المنصة ينشئ الباقات قبل إضافة الأعمدة الإنجليزية، فيحفظ Eloquent قائمة الأعمدة القديمة
    // ويتجاهل name_en وغيره بصمت في العملية نفسها. كل ما يُحفظ هنا يمر بالتحقق في Admin\PlanController
    protected $guarded = [];

    public const LIMITS = ['branches' => 'max_branches', 'users' => 'max_users', 'registers' => 'max_registers'];

    public const LIMIT_LABELS = ['branches' => 'الفروع', 'users' => 'المستخدمون', 'registers' => 'الصناديق'];

    protected function casts(): array
    {
        return [
            'price_monthly' => 'decimal:2',
            'price_yearly' => 'decimal:2',
            'features' => 'array',
            'features_en' => 'array',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
        ];
    }

    /** النصوص الإنجليزية للباقات الافتراضية (رمز الباقة => الاسم، الوصف، المزايا) */
    public const DEFAULTS_EN = [
        'basic' => ['Basic', 'For a single shop that starts selling today', self::CORE_EN],
        'pro' => ['Advanced', 'For growing stores with more than one branch', [...self::CORE_EN, 'Accounting with automatic journal entries and financial statements', 'HR and payroll', 'Promotions and loyalty program', 'Online store and delivery orders', 'Mada card terminal integration']],
        'enterprise' => ['Enterprise', 'For chains and multiple warehouses', [...self::CORE_EN, 'Everything in Advanced', 'Unlimited branches, users and registers', 'Zid and Salla integration', 'API for staff apps', 'Budgets, cost centers and fixed assets', 'Priority support']],
    ];

    private const CORE_EN = ['Fast touch and barcode point of sale', 'ZATCA-compliant tax invoices (Phase 2)', 'Inventory, purchasing and suppliers', 'Customers and returns', 'Sales and profit reports'];

    /** النص حسب لغة الصفحة: الإنجليزي إن وُجد، وإلا العربي */
    public function label(string $field = 'name')
    {
        $en = app()->getLocale() === 'en' ? $this->{$field.'_en'} : null;

        return filled($en) ? $en : $this->{$field};
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function price(string $cycle): float
    {
        return (float) ($cycle === 'yearly' ? $this->price_yearly : $this->price_monthly);
    }

    public function limit(string $key): ?int
    {
        return $this->{self::LIMITS[$key]};
    }

    /** نسبة التوفير في الدفع السنوي مقارنة بـ 12 شهرًا */
    public function yearlySaving(): int
    {
        $full = (float) $this->price_monthly * 12;

        return $full > 0 ? (int) round(($full - (float) $this->price_yearly) / $full * 100) : 0;
    }

    public static function forPricing()
    {
        return static::query()->where('is_active', true)->orderBy('sort')->orderBy('id')->get();
    }

    /** الباقات الافتراضية (مرة واحدة إذا كان الجدول فارغًا) */
    public static function seedDefaults(): void
    {
        if (static::query()->exists()) {
            return;
        }
        $withEnglish = \Illuminate\Support\Facades\Schema::hasColumn('plans', 'name_en');
        $core = ['نقطة بيع سريعة باللمس والباركود', 'فواتير ضريبية متوافقة مع هيئة الزكاة (المرحلة الثانية)', 'المخزون والمشتريات والموردون', 'العملاء والمرتجعات', 'تقارير المبيعات والأرباح'];
        $rows = [
            ['basic', 'الأساسية', 'لمحل واحد يبدأ البيع اليوم', 99, 990, 1, 3, 1, $core, false],
            ['pro', 'المتقدمة', 'للمتاجر النامية بأكثر من فرع', 199, 1990, 3, 10, 6, [...$core, 'المحاسبة والقيود التلقائية والقوائم المالية', 'الموارد البشرية والرواتب', 'العروض الترويجية وبرنامج الولاء', 'المتجر الإلكتروني وطلبات التوصيل', 'ربط أجهزة مدى'], true],
            ['enterprise', 'المؤسسات', 'للسلاسل والمستودعات المتعددة', 399, 3990, null, null, null, [...$core, 'كل مزايا الباقة المتقدمة', 'فروع ومستخدمون وصناديق بلا حد', 'ربط زد وسلة', 'واجهة API لتطبيقات الموظفين', 'الموازنات ومراكز التكلفة والأصول الثابتة', 'دعم فني بأولوية'], false],
        ];
        foreach ($rows as $i => [$code, $name, $tagline, $m, $y, $b, $u, $r, $features, $featured]) {
            // مايقريشن المنصة الأول يستدعي هذه الدالة قبل إضافة الأعمدة الإنجليزية، ومايقريشنها يملؤها بعد ذلك
            [$nameEn, $taglineEn, $featuresEn] = self::DEFAULTS_EN[$code];
            $english = $withEnglish ? ['name_en' => $nameEn, 'tagline_en' => $taglineEn, 'features_en' => $featuresEn] : [];
            static::query()->create($english + [
                'code' => $code, 'name' => $name, 'tagline' => $tagline, 'price_monthly' => $m, 'price_yearly' => $y,
                'max_branches' => $b, 'max_users' => $u, 'max_registers' => $r, 'features' => $features,
                'is_featured' => $featured, 'sort' => $i + 1,
            ]);
        }
    }
}
