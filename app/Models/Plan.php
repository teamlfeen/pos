<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** باقة اشتراك في المنصة: السعر الشهري/السنوي وحدود الفروع والمستخدمين والصناديق */
class Plan extends Model
{
    use HasPublicId;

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
            'price_biennial' => 'decimal:2',
            'features' => 'array',
            'sector_prices' => 'array',
            'extra_activity_monthly' => 'decimal:2',
            'extra_activity_yearly' => 'decimal:2',
            'extra_activity_biennial' => 'decimal:2',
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
        $en = app()->getLocale() !== 'ar' ? $this->{$field.'_en'} : null;

        return filled($en) ? $en : $this->{$field};
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** المدد وعدد أشهرها: كلما طالت المدة قلّ سعر الشهر */
    public const CYCLE_MONTHS = ['monthly' => 1, 'yearly' => 12, 'biennial' => 24];

    public function price(string $cycle): float
    {
        return (float) ($this->{'price_'.$cycle} ?? 0);
    }

    /** المدد المعروضة لهذه الباقة (التي لها سعر) */
    public function cycles(): array
    {
        return array_values(array_filter(array_keys(self::CYCLE_MONTHS), fn ($c) => $this->price($c) > 0));
    }

    /** ما يعادله سعر المدة شهريًا */
    public function perMonth(string $cycle): float
    {
        return round($this->price($cycle) / self::CYCLE_MONTHS[$cycle], 2);
    }

    /** نسبة التوفير في المدة مقارنة بالدفع الشهري للمدة نفسها */
    public function savingPct(string $cycle): int
    {
        $full = (float) $this->price_monthly * self::CYCLE_MONTHS[$cycle];

        return $full > 0 && $this->price($cycle) > 0 ? max(0, (int) round(($full - $this->price($cycle)) / $full * 100)) : 0;
    }

    public function limit(string $key): ?int
    {
        return $this->{self::LIMITS[$key]};
    }

    public function yearlySaving(): int
    {
        return $this->savingPct('yearly');
    }

    public static function forPricing()
    {
        return static::query()->where('is_active', true)->orderBy('sort')->orderBy('id')->get();
    }

    /** رمز الاشتراك الواحد الذي يُعرض للبيع (قرار حسن 28/11: اشتراك واحد بكل المزايا) */
    public const SINGLE = 'sabeel';

    /** صف الاشتراك الواحد: كل المزايا، بلا حدود للفروع والمستخدمين والصناديق */
    public static function singleRow(): array
    {
        return [
            'code' => self::SINGLE, 'name' => 'الاشتراك الكامل', 'name_en' => 'All-in-one',
            'tagline' => 'كل مزايا النظام لمتجرك، بلا حد للفروع والمستخدمين والصناديق',
            'tagline_en' => 'Every feature for your store, with no limit on branches, users or registers',
            'price_monthly' => 150, 'price_yearly' => 1500, 'price_biennial' => 2160, // للشهر: 150 ثم 125 ثم 90 (قرار حسن 28/11) 'max_branches' => null, 'max_users' => null, 'max_registers' => null,
            'features' => [
                'نقطة بيع سريعة باللمس والباركود', 'فواتير ضريبية متوافقة مع هيئة الزكاة (المرحلة الثانية)', 'المخزون والمشتريات والموردون',
                'العملاء والمرتجعات وبرنامج الولاء', 'المحاسبة والقيود التلقائية والقوائم المالية', 'الموارد البشرية والرواتب',
                'المتجر الإلكتروني وربط زد وسلة', 'تطبيق الموظفين وربط أجهزة مدى', 'تقارير المبيعات والأرباح', 'التحديثات والدعم الفني',
            ],
            'features_en' => [
                'Fast touch and barcode point of sale', 'ZATCA-compliant tax invoices (Phase 2)', 'Inventory, purchasing and suppliers',
                'Customers, returns and loyalty program', 'Accounting with automatic journal entries and financial statements', 'HR and payroll',
                'Online store with Zid and Salla integration', 'Staff app and Mada terminal integration', 'Sales and profit reports', 'Updates and technical support',
            ],
            'is_active' => true, 'is_featured' => true, 'sort' => 0,
        ];
    }

    /** الاشتراك المعروض للبيع: الواحد إن كان مفعّلًا، وإلا أول باقة مفعلة */
    public static function current(): ?self
    {
        return static::query()->where('code', self::SINGLE)->where('is_active', true)->first() ?? static::forPricing()->first();
    }

    /** الباقة الافتراضية (مرة واحدة إذا كان الجدول فارغًا) */
    public static function seedDefaults(): void
    {
        if (static::query()->exists()) {
            return;
        }
        $row = self::singleRow();
        // مايقريشن المنصة الأول يستدعي هذه الدالة قبل إضافة الأعمدة الإنجليزية
        if (! \Illuminate\Support\Facades\Schema::hasColumn('plans', 'name_en')) {
            unset($row['name_en'], $row['tagline_en'], $row['features_en']);
        }
        if (! \Illuminate\Support\Facades\Schema::hasColumn('plans', 'price_biennial')) {
            unset($row['price_biennial']);
        }
        static::query()->create($row);
    }
}
