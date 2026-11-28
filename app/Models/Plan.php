<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** باقة اشتراك في المنصة: السعر الشهري/السنوي وحدود الفروع والمستخدمين والصناديق */
class Plan extends Model
{
    protected $guarded = ['id'];

    public const LIMITS = ['branches' => 'max_branches', 'users' => 'max_users', 'registers' => 'max_registers'];

    public const LIMIT_LABELS = ['branches' => 'الفروع', 'users' => 'المستخدمون', 'registers' => 'الصناديق'];

    protected function casts(): array
    {
        return [
            'price_monthly' => 'decimal:2',
            'price_yearly' => 'decimal:2',
            'features' => 'array',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
        ];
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
        $core = ['نقطة بيع سريعة باللمس والباركود', 'فواتير ضريبية متوافقة مع هيئة الزكاة (المرحلة الثانية)', 'المخزون والمشتريات والموردون', 'العملاء والمرتجعات', 'تقارير المبيعات والأرباح'];
        $rows = [
            ['basic', 'الأساسية', 'لمحل واحد يبدأ البيع اليوم', 99, 990, 1, 3, 1, $core, false],
            ['pro', 'المتقدمة', 'للمتاجر النامية بأكثر من فرع', 199, 1990, 3, 10, 6, [...$core, 'المحاسبة والقيود التلقائية والقوائم المالية', 'الموارد البشرية والرواتب', 'العروض الترويجية وبرنامج الولاء', 'المتجر الإلكتروني وطلبات التوصيل', 'ربط أجهزة مدى'], true],
            ['enterprise', 'المؤسسات', 'للسلاسل والمستودعات المتعددة', 399, 3990, null, null, null, [...$core, 'كل مزايا الباقة المتقدمة', 'فروع ومستخدمون وصناديق بلا حد', 'ربط زد وسلة', 'واجهة API لتطبيقات الموظفين', 'الموازنات ومراكز التكلفة والأصول الثابتة', 'دعم فني بأولوية'], false],
        ];
        foreach ($rows as $i => [$code, $name, $tagline, $m, $y, $b, $u, $r, $features, $featured]) {
            static::query()->create([
                'code' => $code, 'name' => $name, 'tagline' => $tagline, 'price_monthly' => $m, 'price_yearly' => $y,
                'max_branches' => $b, 'max_users' => $u, 'max_registers' => $r, 'features' => $features,
                'is_featured' => $featured, 'sort' => $i + 1,
            ]);
        }
    }
}
