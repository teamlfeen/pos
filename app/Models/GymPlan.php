<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Services\GymMemberships;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** باقة اشتراك في النادي الرياضي (TAS-3615): الفئة والمدة والسعر وحد الزيارات والتجميد والفروع، وتُباع بصنف خدمة */
class GymPlan extends Model
{
    use HasPublicId;

    public const UNITS = ['day' => 'يوم', 'week' => 'أسبوع', 'month' => 'شهر', 'year' => 'سنة'];

    public const GENDERS = ['any' => 'الجميع', 'male' => 'رجال', 'female' => 'نساء'];

    /** شارة الباقة في البوابة (TAS-3619) */
    public const BADGES = ['popular' => 'الأكثر طلبًا', 'value' => 'الأوفر', 'new' => 'جديدة'];

    protected $guarded = ['id'];

    protected $attributes = ['is_active' => true, 'online' => true, 'period' => 1, 'period_unit' => 'month', 'gender' => 'any', 'sort' => 0,
        'freeze_days' => 0, 'freeze_times' => 0, 'pt_sessions' => 0];

    /**
     * ترتيب العرض (TAS-3618): الفئات بأصغر ترتيب لباقاتها لا بأبجدية اسمها، فيقدّم التاجر «رجال» على «نساء» ويؤخر «بلا فئة»،
     * ثم الباقات بترتيبها داخل الفئة
     */
    public function scopeOrdered($query)
    {
        return $query->orderByRaw('(SELECT MIN(g.sort) FROM gym_plans g WHERE g.establishment_id = gym_plans.establishment_id'
            .' AND (g.category = gym_plans.category OR (g.category IS NULL AND gym_plans.category IS NULL)))')
            ->orderBy('category')->orderBy('sort')->orderBy('id');
    }

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'is_active' => 'boolean', 'online' => 'boolean', 'branch_ids' => 'array',
            'features' => 'array', 'features_en' => 'array', 'period' => 'integer', 'visits' => 'integer', 'freeze_days' => 'integer', 'freeze_times' => 'integer', 'pt_sessions' => 'integer',
            'min_age' => 'integer', 'max_age' => 'integer', 'facilities' => 'array', 'perks' => 'array', 'tiers' => 'array'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(GymMembership::class);
    }

    public function displayName(): string
    {
        return app()->getLocale() === 'en' && $this->name_en ? $this->name_en : $this->name;
    }

    /** الوصف بلغة الصفحة: الإنجليزي إن كُتب وإلا العربي (TAS-3618) */
    public function displayDescription(): ?string
    {
        return app()->getLocale() === 'en' && filled($this->description_en) ? $this->description_en : (filled($this->description) ? $this->description : null);
    }

    /** مزايا الباقة بلغة الصفحة: الإنجليزية إن كُتبت وإلا العربية (TAS-3619) */
    public function displayFeatures(): array
    {
        $en = array_values(array_filter((array) $this->features_en, 'filled'));

        return app()->getLocale() === 'en' && $en ? $en : array_values(array_filter((array) $this->features, 'filled'));
    }

    /** عدد الأشهر في المدة لحساب المقابل الشهري، وnull للمدد الأقصر من شهر ولباقات الزيارات المعدودة */
    public function months(): ?int
    {
        if ($this->visits) {
            return null;
        }

        return match ($this->period_unit) {
            'month' => max(1, (int) $this->period),
            'year' => max(1, (int) $this->period) * 12,
            default => null,
        };
    }

    /** المقابل الشهري للباقات الأطول من شهر */
    public function monthlyPrice(): ?float
    {
        $m = $this->months();

        return $m && $m > 1 ? round((float) $this->price / $m, 2) : null;
    }

    public function displayCategory(): ?string
    {
        return app()->getLocale() === 'en' && $this->category_en ? $this->category_en : $this->category;
    }

    /** آخر يوم في المدة إذا بدأت في $start */
    public function endFrom(CarbonImmutable $start): CarbonImmutable
    {
        $n = max(1, (int) $this->period);

        $end = match ($this->period_unit) {
            'day' => $start->addDays($n),
            'week' => $start->addWeeks($n),
            'year' => $start->addYearsNoOverflow($n),
            default => $start->addMonthsNoOverflow($n),
        };

        return $end->subDay();
    }

    /** صيغ العدد: [واحد، مثنى، جمع 3-10، تمييز 11-99 منصوب، مئة فأكثر] */
    public const COUNT_FORMS = [
        'day' => ['يوم واحد', 'يومان', ':n أيام', ':n يومًا', ':n يوم'],
        'week' => ['أسبوع واحد', 'أسبوعان', ':n أسابيع', ':n أسبوعًا', ':n أسبوع'],
        'month' => ['شهر واحد', 'شهران', ':n أشهر', ':n شهرًا', ':n شهر'],
        'year' => ['سنة واحدة', 'سنتان', ':n سنوات', ':n سنة', ':n سنة'],
        'visit' => ['زيارة واحدة', 'زيارتان', ':n زيارات', ':n زيارة', ':n زيارة'],
        'pt' => ['جلسة مدرب واحدة', 'جلستا مدرب', ':n جلسات مدرب', ':n جلسة مدرب', ':n جلسة مدرب'],
        // بعد حرف جر: «تجميد 7 أيام على مرتين»
        'times' => ['مرة واحدة', 'مرتين', ':n مرات', ':n مرة', ':n مرة'],
    ];

    /** «شهر واحد»، «3 أشهر»، «سنة واحدة»، «10 أيام» */
    public function periodLabel(): string
    {
        return self::countLabel((int) $this->period, $this->period_unit);
    }

    public static function countLabel(int $n, string $unit): string
    {
        $f = self::COUNT_FORMS[$unit] ?? self::COUNT_FORMS['day'];
        // المفرد «يوم واحد» لا «يوم»: كلمة «يوم» وحدها مترجمة في مواضع أخرى بمعنى آخر
        $n = max(1, $n);
        $r = $n % 100;
        $form = match (true) {
            $n === 1 => $f[0],
            $n === 2 => $f[1],
            $r >= 3 && $r <= 10 => $f[2],
            $r >= 11 => $f[3],
            default => $f[4],
        };

        return __($form, ['n' => $n]);
    }

    /** «زيارة واحدة»، «10 زيارات»، أو «زيارات بلا حد» */
    public function visitsLabel(): string
    {
        return $this->visits ? self::countLabel($this->visits, 'visit') : __('زيارات بلا حد');
    }

    /** «من 16 سنة»، «حتى 12 سنة»، «من 18 إلى 30 سنة»، أو null بلا حد (TAS-3621) */
    public function ageLabel(): ?string
    {
        return match (true) {
            $this->min_age && $this->max_age => __('من :a إلى :b سنة', ['a' => $this->min_age, 'b' => $this->max_age]),
            (bool) $this->min_age => __('من :a سنة فأكثر', ['a' => $this->min_age]),
            (bool) $this->max_age => __('حتى :b سنة', ['b' => $this->max_age]),
            default => null,
        };
    }

    /** سبب رفض الاشتراك بالعمر، أو null إن كان العمر مناسبًا أو لا حد للباقة */
    public function ageProblem(?Party $party): ?string
    {
        if (! $this->min_age && ! $this->max_age) {
            return null;
        }
        $age = $party?->birth_date?->age;

        return match (true) {
            $age === null => __('الباقة لأعمار محددة (:range). أضف تاريخ ميلاد العضو في ملفه.', ['range' => $this->ageLabel()]),
            $this->min_age && $age < $this->min_age, $this->max_age && $age > $this->max_age => __('عمر العضو :n سنة، والباقة :range.', ['n' => $age, 'range' => $this->ageLabel()]),
            default => null,
        };
    }

    /** الباقة تشمل المرفق: بلا مرافق محددة = كل المرافق، وبلا مرفق في الاستقبال = الدخول العام (TAS-3621) */
    public function allowsFacility(?string $key): bool
    {
        return ! $key || empty($this->facilities) || in_array($key, $this->facilities, true);
    }

    /**
     * المرافق المشمولة بأسمائها بلغة الصفحة، وnull = كل المرافق
     *
     * @return ?list<string>
     */
    public function facilityNames(array $catalog): ?array
    {
        if (empty($this->facilities)) {
            return null;
        }

        return array_values(array_filter(array_map(fn ($k) => isset($catalog[$k]) ? GymMemberships::localized($catalog[$k], 'name') : null, $this->facilities)));
    }

    /**
     * الخدمات المجانية عند الاشتراك: «2 × قياس InBody» بلغة الصفحة
     *
     * @return list<string>
     */
    public function perkLines(array $catalog): array
    {
        // بترتيب قائمة النادي: MySQL لا يحفظ ترتيب مفاتيح JSON
        $out = [];
        foreach ($catalog as $k => $item) {
            if (($qty = (int) ($this->perks[$k] ?? 0)) > 0) {
                $out[] = ($qty > 1 ? $qty.' × ' : '').GymMemberships::localized($item, 'name');
            }
        }

        return $out;
    }

    /** فئات الصالات المشمولة بأسمائها (TAS-3623)، وnull = كل الفئات */
    public function tierLabel(): ?string
    {
        $names = array_map(fn ($k) => __(Branch::CLUB_TIERS[$k]), array_values(array_intersect(array_keys(Branch::CLUB_TIERS), $this->tiers ?? [])));

        return $names ? __('صالات :t', ['t' => implode(app()->getLocale() === 'ar' ? ' و' : ', ', $names)]) : null;
    }

    /**
     * سبب عدم صلاحية الباقة في فرع (TAS-3623): «branch» خارج فروعها، و«gender» الفرع للجنس الآخر (جنس الباقة أو العضو)،
     * و«tier» فئة الصالة خارج فئات الباقة. null = تصلح
     */
    public function branchProblem(?Branch $branch, ?Party $party = null): ?string
    {
        if (! $branch) {
            return null;
        }
        $g = $branch->clubGender();

        return match (true) {
            ! $this->allowsBranch($branch->id) => 'branch',
            $g && (($this->gender !== 'any' && $this->gender !== $g) || ($party?->gender && $party->gender !== $g)) => 'gender',
            ! empty($this->tiers) && ! in_array($branch->club_tier, $this->tiers, true) => 'tier',
            default => null,
        };
    }

    public function allowsBranch(?int $branchId): bool
    {
        return ! $branchId || empty($this->branch_ids) || in_array($branchId, array_map('intval', $this->branch_ids), true);
    }
}
