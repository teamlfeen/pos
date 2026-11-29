<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Casts\DateOnly;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** موظف المنشأة: بياناته ووثائقه (هوية/إقامة/جواز/تأمين) وراتبه ودوامه */
class Employee extends Model
{
    use HasPublicId;

    public const NATIONALITIES = [
        'SA' => 'سعودي', 'EG' => 'مصري', 'YE' => 'يمني', 'SD' => 'سوداني', 'JO' => 'أردني', 'SY' => 'سوري', 'LB' => 'لبناني',
        'PS' => 'فلسطيني', 'IN' => 'هندي', 'PK' => 'باكستاني', 'BD' => 'بنغلاديشي', 'PH' => 'فلبيني', 'NP' => 'نيبالي',
        'LK' => 'سريلانكي', 'ID' => 'إندونيسي', 'ET' => 'إثيوبي', 'KE' => 'كيني', 'UG' => 'أوغندي', 'TR' => 'تركي',
        'MA' => 'مغربي', 'TN' => 'تونسي', 'DZ' => 'جزائري', 'IQ' => 'عراقي', 'AF' => 'أفغاني', 'XX' => 'أخرى',
    ];

    public const ID_TYPES = ['national_id' => 'هوية وطنية', 'iqama' => 'إقامة', 'border' => 'رقم حدود', 'gcc' => 'هوية خليجية'];

    public const EMPLOYMENT_TYPES = ['full_time' => 'دوام كامل', 'part_time' => 'دوام جزئي', 'contract' => 'عقد مؤقت', 'flexible' => 'عمل مرن', 'trainee' => 'متدرب'];

    public const STATUSES = ['active' => 'على رأس العمل', 'suspended' => 'موقوف', 'terminated' => 'منتهية خدمته'];

    public const GENDERS = ['male' => 'ذكر', 'female' => 'أنثى'];

    /** جهة العمل (الكفالة) */
    public const EMPLOYER_TYPES = ['establishment' => 'على سجل المنشأة', 'other_cr' => 'على سجل تجاري آخر', 'hired' => 'أجير (من جهة أخرى)', 'freelance' => 'بلا كفالة (عمل حر)', 'other' => 'أخرى'];

    /** عنوان خانتي الاسم والرقم لكل جهة عمل: [عنوان الاسم، عنوان الرقم] (null = لا تظهر) */
    public const EMPLOYER_FIELDS = [
        'other_cr' => ['اسم المنشأة', 'رقم السجل التجاري'],
        'hired' => ['الجهة المؤجِّرة (شركة الاستقدام أو التشغيل)', 'رقم سجلها التجاري'],
        'freelance' => [null, 'رقم وثيقة العمل الحر'],
        'other' => ['التوضيح', null],
    ];

    /** وصف جهة العمل في سطر: «على سجل تجاري آخر — مؤسسة … (7012345678)» */
    public function employerLabel(): string
    {
        $parts = array_filter([$this->employer_name, $this->employer_cr ? '('.$this->employer_cr.')' : null]);

        return __(self::EMPLOYER_TYPES[$this->employer_type] ?? self::EMPLOYER_TYPES['establishment']).($parts ? ' — '.implode(' ', $parts) : '');
    }

    public const MARITAL = ['single' => 'أعزب', 'married' => 'متزوج', 'other' => 'أخرى'];

    public const INSURANCE_CLASSES = ['VIP' => 'VIP', 'A' => 'A', 'B' => 'B', 'C' => 'C'];

    public const DAYS = [7 => 'الأحد', 1 => 'الاثنين', 2 => 'الثلاثاء', 3 => 'الأربعاء', 4 => 'الخميس', 5 => 'الجمعة', 6 => 'السبت'];

    /** التأمينات الاجتماعية: السعودي 9.75% موظف و11.75% منشأة، وغير السعودي 2% أخطار مهنية على المنشأة. السقف 45,000 */
    public const GOSI = ['saudi_employee' => 9.75, 'saudi_employer' => 11.75, 'foreign_employer' => 2.0, 'cap' => 45000];

    /** الوثائق اللي لها تاريخ انتهاء (تنبيه قبل 60 يوم) */
    public const DOCUMENTS = ['id_expiry' => 'الهوية / الإقامة', 'passport_expiry' => 'جواز السفر', 'work_permit_expiry' => 'رخصة العمل', 'insurance_expiry' => 'التأمين الطبي'];

    protected $guarded = ['id'];

    /** قيم الأعمدة الافتراضية على النموذج نفسه (قبل إعادة التحميل من القاعدة) */
    protected $attributes = [
        'status' => 'active', 'gender' => 'male', 'nationality' => 'SA', 'employment_type' => 'full_time', 'id_type' => 'national_id',
        'gosi_registered' => true, 'annual_leave_days' => 21, 'shift_start' => '09:00', 'shift_end' => '17:00',
        'housing_allowance' => 0, 'transport_allowance' => 0, 'other_allowance' => 0,
    ];

    protected function casts(): array
    {
        $dates = array_fill_keys(['birth_date', 'hire_date', 'end_date', 'id_expiry', 'passport_expiry', 'work_permit_expiry', 'insurance_expiry'], DateOnly::class);

        return $dates + [
            'basic_salary' => 'decimal:2', 'housing_allowance' => 'decimal:2', 'transport_allowance' => 'decimal:2', 'other_allowance' => 'decimal:2',
            'gosi_registered' => 'boolean', 'weekly_off' => 'array',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** كل الأقسام التي يعمل فيها (عضوًا أو مديرًا)، والقسم الأساسي department_id منها */
    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class, 'department_members')->withPivot('role')->withTimestamps();
    }

    /** القسم الأساسي من ملف الموظف يُضاف إلى أقسامه (عضوًا، ولا يغيّر دوره إن كان فيه) */
    public function joinPrimaryDepartment(): void
    {
        if ($this->department_id && ! $this->departments()->whereKey($this->department_id)->exists()) {
            $this->departments()->attach($this->department_id, ['role' => 'member']);
        }
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function leaves(): HasMany
    {
        return $this->hasMany(EmployeeLeave::class);
    }

    public function exitVisas(): HasMany
    {
        return $this->hasMany(EmployeeExitVisa::class);
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    /** رصيد الإجازة السنوية متابَع في المنشأة؟ (إعداد «رصيد الإجازات»؛ إذا أُطفئ لا يُفرض ولا يُخصم) */
    public function tracksLeaveBalance(): bool
    {
        return self::leaveBalanceEnabled($this->establishment?->settings);
    }

    public static function leaveBalanceEnabled(?array $settings): bool
    {
        return (bool) ($settings['hr']['leave_balance'] ?? true);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function isSaudi(): bool
    {
        return $this->nationality === 'SA';
    }

    public function nationalityLabel(): string
    {
        return __(self::NATIONALITIES[$this->nationality] ?? $this->nationality);
    }

    public function age(): ?int
    {
        return $this->birth_date?->age;
    }

    public function weeklyOff(): array
    {
        return array_map('intval', $this->weekly_off ?? [5]);
    }

    public function isOffDay(CarbonInterface $day): bool
    {
        return in_array($day->isoWeekday(), $this->weeklyOff(), true);
    }

    public function gross(): float
    {
        return round((float) $this->basic_salary + (float) $this->housing_allowance + (float) $this->transport_allowance + (float) $this->other_allowance, 2);
    }

    /** [حصة الموظف، حصة المنشأة] من التأمينات على (الأساسي + السكن) */
    public function gosi(): array
    {
        if (! $this->gosi_registered) {
            return [0.0, 0.0];
        }
        $base = min((float) $this->basic_salary + (float) $this->housing_allowance, self::GOSI['cap']);

        return $this->isSaudi()
            ? [round($base * self::GOSI['saudi_employee'] / 100, 2), round($base * self::GOSI['saudi_employer'] / 100, 2)]
            : [0.0, round($base * self::GOSI['foreign_employer'] / 100, 2)];
    }

    /** دقائق الدوام اليومي (مجموع الفترتين إن كان الدوام مقسومًا) */
    public function shiftMinutes(): int
    {
        $minutes = collect($this->shiftPeriods(Carbon::today()))->sum(fn ($p) => (int) $p[0]->diffInMinutes($p[1]));

        return max(60, (int) $minutes);
    }

    /**
     * فترات الدوام في يوم معين بتوقيت العرض: [[بداية، نهاية]، …]. النهاية قبل البداية = بعد منتصف الليل،
     * والفترة الثانية التي تبدأ قبل نهاية الأولى تُحسب في اليوم التالي.
     *
     * @return list<array{0: Carbon, 1: Carbon}>
     */
    public function shiftPeriods(CarbonInterface $day): array
    {
        $date = Carbon::parse($day->toDateString(), config('app.display_timezone'));
        $periods = [];
        foreach ([[$this->shift_start, $this->shift_end], [$this->shift2_start, $this->shift2_end]] as [$from, $to]) {
            if (! $from || ! $to) {
                continue;
            }
            $start = $date->copy()->setTimeFromTimeString($from);
            if ($periods && $start->lt(end($periods)[1])) {
                $start->addDay();
            }
            $end = $start->copy()->setTimeFromTimeString($to);
            if ($end->lte($start)) {
                $end->addDay();
            }
            $periods[] = [$start, $end];
        }

        return $periods;
    }

    /** الدوام للعرض: «09:00–13:00 · 17:00–21:00» */
    public function shiftLabel(): string
    {
        return collect([[$this->shift_start, $this->shift_end], [$this->shift2_start, $this->shift2_end]])
            ->filter(fn ($p) => $p[0] && $p[1])->map(fn ($p) => substr((string) $p[0], 0, 5).'–'.substr((string) $p[1], 0, 5))->implode(' · ');
    }

    public function serviceDays(?CarbonInterface $asOf = null): int
    {
        // asOf يحسب لتاريخ معيّن (ترحيل شهر)، وما يتجاوز تاريخ انتهاء الخدمة
        $end = $asOf ?? $this->end_date ?? now(config('app.display_timezone'));
        if ($asOf && $this->end_date && $this->end_date->lt($asOf)) {
            $end = $this->end_date;
        }
        if ($this->hire_date->gt($end)) {
            return 0;
        }

        return max(0, (int) $this->hire_date->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1);
    }

    /**
     * مكافأة نهاية الخدمة (نظام العمل م84-85): نصف شهر عن كل سنة من أول 5 سنوات وشهر عن كل سنة بعدها،
     * على آخر أجر فعلي. بالاستقالة: أقل من سنتين لا شيء، 2-5 الثلث، 5-10 الثلثين، 10+ كاملة.
     */
    public function endOfService(bool $resignation = false, ?CarbonInterface $asOf = null): array
    {
        $years = $this->serviceDays($asOf) / 365;
        $wage = $this->gross();
        $award = $wage / 2 * min($years, 5) + $wage * max(0, $years - 5);
        $ratio = ! $resignation ? 1 : ($years < 2 ? 0 : ($years < 5 ? 1 / 3 : ($years < 10 ? 2 / 3 : 1)));

        return ['years' => round($years, 2), 'wage' => $wage, 'full' => round($award, 2), 'ratio' => $ratio, 'amount' => round($award * $ratio, 2)];
    }

    /** رصيد الإجازة السنوية: المستحق بالأيام من تاريخ التعيين (30 يوم عن السنوات بعد الخامسة) ناقص المأخوذ */
    public function leaveBalance(?CarbonInterface $asOf = null): array
    {
        // م109: 21 يوم (أو حسب العقد) لأول 5 سنوات، و30 يوم عن كل سنة بعدها
        $days = $this->serviceDays($asOf);
        $rate = $days >= 5 * 365 ? max(30, $this->annual_leave_days) : $this->annual_leave_days;
        $accrued = round(min($days, 5 * 365) / 365 * $this->annual_leave_days + max(0, $days - 5 * 365) / 365 * $rate, 1);
        $taken = (int) $this->leaves()->where('type', 'annual')->where('status', 'approved')->sum('days');

        return ['accrued' => $accrued, 'taken' => $taken, 'balance' => round($accrued - $taken, 1), 'rate' => $rate, 'tracked' => $this->tracksLeaveBalance()];
    }

    /** آخر تأشيرة خروج وعودة قائمة (لم تُلغَ ولم يعد صاحبها) */
    public function openExitVisa(): ?EmployeeExitVisa
    {
        $visas = $this->relationLoaded('exitVisas') ? $this->exitVisas : $this->exitVisas()->get();

        return $visas->whereNull('cancelled_at')->whereNull('returned_on')->sortByDesc('id')->first();
    }

    /** الوثائق المنتهية أو اللي تنتهي خلال $days يوم: [[الوثيقة، التاريخ، الأيام المتبقية]] */
    public function documentAlerts(int $days = 60): array
    {
        $today = now(config('app.display_timezone'))->startOfDay();
        $out = [];
        foreach (self::DOCUMENTS as $field => $label) {
            $date = $this->{$field};
            if ($field === 'id_expiry') {
                $label = ['national_id' => 'الهوية الوطنية', 'iqama' => 'الإقامة'][$this->id_type] ?? $label;
            }
            if ($date && $date->lte($today->copy()->addDays($days))) {
                $out[] = [__($label), $date, (int) $today->diffInDays($date, false)];
            }
        }
        // تأشيرة الخروج والعودة: من غادر وقربت (أو فاتت) العودة المتوقعة
        $visa = $this->openExitVisa();
        if ($visa?->return_by && $visa->departs_on->lte($today) && $visa->return_by->lte($today->copy()->addDays(min($days, EmployeeExitVisa::ALERT_DAYS)))) {
            $out[] = [__('العودة من التأشيرة'), $visa->return_by, (int) $today->diffInDays($visa->return_by, false)];
        }

        return $out;
    }

    /** كل الوثائق بحالتها: [label, number, date|null, left|null, tone (bad|warn|good|null), status] — منتهية / تنتهي خلال 60 يومًا / سارية */
    public function documents(): array
    {
        $today = now(config('app.display_timezone'))->startOfDay();
        $numbers = ['id_expiry' => $this->id_number, 'passport_expiry' => $this->passport_number, 'work_permit_expiry' => null, 'insurance_expiry' => $this->insurance_number];
        $out = [];
        foreach (self::DOCUMENTS as $field => $label) {
            if ($field === 'id_expiry' && $this->id_type) {
                $label = self::ID_TYPES[$this->id_type] ?? $label;
            }
            $date = $this->{$field};
            $left = $date ? (int) $today->diffInDays($date, false) : null;
            [$tone, $status] = match (true) {
                $left === null => [null, __('بلا تاريخ انتهاء')],
                $left < 0 => ['bad', __('منتهية منذ :count يوم', ['count' => -$left])],
                $left === 0 => ['bad', __('تنتهي اليوم')],
                $left <= 60 => ['warn', __('تنتهي بعد :count يوم', ['count' => $left])],
                default => ['good', __('سارية · :count يوم', ['count' => $left])],
            };
            $out[$field] = ['label' => __($label), 'number' => $numbers[$field], 'date' => $date, 'left' => $left, 'tone' => $tone, 'status' => $status];
        }

        return $out;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function statusBadge(): string
    {
        return match ($this->status) {
            'active' => 'badge-good', 'suspended' => 'badge-warn', default => 'badge-bad',
        };
    }

    /** قيم نافذة التعديل (التواريخ Y-m-d والأوقات H:i) */
    public function formValues(): array
    {
        $v = $this->only(['code', 'name', 'name_en', 'gender', 'nationality', 'marital_status', 'phone', 'email', 'job_title', 'branch_id', 'department_id', 'user_id',
            'employer_type', 'employer_name', 'employer_cr', 'employment_type', 'status', 'end_reason', 'id_type', 'id_number', 'profession_on_iqama', 'passport_number', 'insurance_provider', 'insurance_class',
            'insurance_number', 'gosi_number', 'gosi_registered', 'basic_salary', 'housing_allowance', 'transport_allowance', 'other_allowance', 'bank_name', 'iban',
            'annual_leave_days', 'notes']);
        foreach (['birth_date', 'hire_date', 'end_date', 'id_expiry', 'passport_expiry', 'work_permit_expiry', 'insurance_expiry'] as $d) {
            $v[$d] = $this->{$d}?->format('Y-m-d');
        }

        return $v + ['shift_start' => substr((string) $this->shift_start, 0, 5), 'shift_end' => substr((string) $this->shift_end, 0, 5),
            'shift2_start' => $this->shift2_start ? substr((string) $this->shift2_start, 0, 5) : null, 'shift2_end' => $this->shift2_end ? substr((string) $this->shift2_end, 0, 5) : null, 'weekly_off' => $this->weeklyOff()];
    }

    public static function nextCode(int $establishmentId): string
    {
        $last = self::where('establishment_id', $establishmentId)->where('code', 'like', 'EMP-%')->orderByDesc('id')->value('code');

        return 'EMP-'.str_pad((string) ((int) substr((string) $last, 4) + 1), 4, '0', STR_PAD_LEFT);
    }
}
