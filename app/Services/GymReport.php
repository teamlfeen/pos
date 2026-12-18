<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\GymCheckin;
use App\Models\GymMembership;
use App\Models\GymMembershipLog;
use App\Models\GymPlan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * تقارير النادي الرياضي (TAS-3615): الاشتراكات الجديدة والتمديدات ونسبة التجديد، والانتهاء القريب ومن انتهت عضويته ولم يجدد،
 * والمنقطعون عن الحضور، والحضور باليوم والساعة، والباقات، وجلسات المدربين والحصص. الأيام بتوقيت العرض، والدخول في فروع المستخدم.
 */
final class GymReport
{
    public const PRESETS = ['7' => 'آخر 7 أيام', '30' => 'آخر 30 يومًا', '90' => 'آخر 90 يومًا'];

    /** أيام بلا حضور تجعل المشترك منقطعًا */
    public const IDLE_DAYS = 14;

    public function __construct(private readonly int $est, private readonly Collection $branchIds) {}

    /** @return array{0: string, 1: CarbonImmutable, 2: CarbonImmutable} الفترة بالأيام المحلية (حتى 92 يومًا) */
    public static function period(?string $range, ?string $from, ?string $to): array
    {
        $today = GymMembership::today();
        if ($range === 'custom' && $from && $to && strtotime($from) && strtotime($to)) {
            $a = CarbonImmutable::parse($from, config('app.display_timezone'))->startOfDay();
            $b = CarbonImmutable::parse($to, config('app.display_timezone'))->startOfDay();
            [$a, $b] = $a->lte($b) ? [$a, $b] : [$b, $a];

            return ['custom', $a->max($b->subDays(91)), $b];
        }
        $range = isset(self::PRESETS[$range]) ? $range : '30';

        return [$range, $today->subDays((int) $range - 1), $today];
    }

    /** حدود الفترة بتوقيت التخزين */
    private function bounds(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $tz = config('app.timezone');

        return [$from->startOfDay()->timezone($tz), $to->addDay()->startOfDay()->timezone($tz)];
    }

    public function build(CarbonImmutable $from, CarbonImmutable $to): array
    {
        [$a, $b] = $this->bounds($from, $to);
        $logs = fn (string $action) => GymMembershipLog::where('action', $action)->whereNull('reversed_at')->whereBetween('created_at', [$a, $b])
            ->whereHas('membership', fn ($m) => $m->where('establishment_id', $this->est));
        $visits = GymCheckin::where('establishment_id', $this->est)->whereIn('branch_id', $this->branchIds)->whereBetween('created_at', [$a, $b]);

        $renewal = $this->renewal($from, $to);
        $attendance = $this->attendance($from, $to, (clone $visits)->where('allowed', true)->where('counted', true)->pluck('created_at'));

        return [
            'kpi' => [
                'new' => $logs('created')->count(),
                'extended' => $logs('extended')->count(),
                'renewal_rate' => $renewal['due'] ? round($renewal['renewed'] / $renewal['due'] * 100) : null,
                'visits' => $attendance['total'],
                'visitors' => (clone $visits)->where('allowed', true)->distinct()->count('gym_membership_id'),
                'denied' => (clone $visits)->where('allowed', false)->count(),
            ],
            'renewal' => $renewal,
            'attendance' => $attendance,
            'denied' => (clone $visits)->where('allowed', false)->reorder()->selectRaw('reason, COUNT(*) AS n')->groupBy('reason')->orderByDesc('n')->pluck('n', 'reason'),
            'plans' => $this->plans($a, $b),
            'trainers' => $this->trainers($a, $b),
            ...$this->lists(),
        ];
    }

    /**
     * التجديد: العضويات التي حلّت نهايتها في الفترة (غير الملغاة)، والمجدَّد منها ما مُدّد ونهايته قبل التمديد داخل الفترة
     * (قبل النهاية أو بعدها)، أو ما اشترى صاحبه عضوية أخرى تنتهي بعدها.
     */
    private function renewal(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $span = [$from->toDateString(), $to->toDateString()];
        $extended = GymMembershipLog::where('action', 'extended')->whereNull('reversed_at')->whereBetween('ends_before', $span)
            ->whereHas('membership', fn ($m) => $m->where('establishment_id', $this->est)->where('status', 'active'))
            ->distinct()->pluck('gym_membership_id');
        $ended = GymMembership::where('establishment_id', $this->est)->where('status', 'active')->whereBetween('ends_on', $span)->whereNotIn('id', $extended);
        $switched = (clone $ended)->where(self::renewedElsewhere(...))->count();
        $ended = $ended->count();

        return ['due' => $extended->count() + $ended, 'renewed' => $extended->count() + $switched, 'ended' => $ended - $switched];
    }

    /** جدّد المشترك بعضوية أخرى (فئة أو باقة أخرى) تنتهي بعد هذه */
    private static function renewedElsewhere($q): void
    {
        $q->whereNotNull('gym_memberships.party_id')->whereExists(fn ($e) => $e->selectRaw('1')->from('gym_memberships AS o')
            ->whereColumn('o.party_id', 'gym_memberships.party_id')->whereColumn('o.id', '!=', 'gym_memberships.id')
            ->where('o.status', 'active')->whereColumn('o.ends_on', '>', 'gym_memberships.ends_on'));
    }

    /** الزيارات المحسوبة بكل يوم وكل ساعة وكل يوم أسبوع (تُجمع هنا لا في SQL ليصح التوقيت على MySQL وSQLite) */
    private function attendance(CarbonImmutable $from, CarbonImmutable $to, Collection $times): array
    {
        $tz = config('app.display_timezone');
        $days = [];
        for ($d = $from; $d->lte($to); $d = $d->addDay()) {
            $days[$d->toDateString()] = 0;
        }
        $hours = array_fill(0, 24, 0);
        $weekdays = array_fill(0, 7, 0);
        foreach ($times as $t) {
            $l = CarbonImmutable::parse($t)->timezone($tz);
            $days[$l->toDateString()] = ($days[$l->toDateString()] ?? 0) + 1;
            $hours[$l->hour]++;
            $weekdays[$l->dayOfWeek]++;
        }

        return ['total' => $times->count(), 'days' => $days, 'hours' => $hours, 'weekdays' => $weekdays];
    }

    /** الباقات: النشطة الآن، والجديد والتمديد في الفترة */
    private function plans($a, $b): Collection
    {
        $today = GymMembership::today()->toDateString();
        $count = fn (string $action) => GymMembershipLog::where('action', $action)->whereNull('reversed_at')->whereBetween('created_at', [$a, $b])
            ->whereNotNull('gym_plan_id')->whereHas('membership', fn ($m) => $m->where('establishment_id', $this->est))
            ->reorder()->selectRaw('gym_plan_id, COUNT(*) AS n')->groupBy('gym_plan_id')->pluck('n', 'gym_plan_id');
        $new = $count('created');
        $ext = $count('extended');
        $active = GymMembership::where('establishment_id', $this->est)->where('status', 'active')->where('starts_on', '<=', $today)->where('ends_on', '>=', $today)
            ->reorder()->selectRaw('gym_plan_id, COUNT(*) AS n')->groupBy('gym_plan_id')->pluck('n', 'gym_plan_id');

        return GymPlan::where('establishment_id', $this->est)->orderBy('category')->orderBy('sort')->get()
            ->map(fn (GymPlan $p) => ['plan' => $p, 'active' => (int) ($active[$p->id] ?? 0), 'new' => (int) ($new[$p->id] ?? 0), 'extended' => (int) ($ext[$p->id] ?? 0)])
            ->filter(fn ($r) => $r['plan']->is_active || $r['active'] || $r['new'] || $r['extended'])->values();
    }

    /** المدربون والحصص: مواعيد المشتركين المغطاة بعضوياتهم في الفترة لكل مدرب وخدمة، بالحضور والغياب */
    private function trainers($a, $b): Collection
    {
        return Appointment::where('establishment_id', $this->est)->whereIn('branch_id', $this->branchIds)->whereNotNull('gym_membership_id')
            ->where('status', '!=', 'cancelled')->whereBetween('starts_at', [$a, $b])
            ->with('provider:id,name,name_en', 'service:id,name,name_en,gym_cover')->get(['id', 'appointment_provider_id', 'bookable_service_id', 'status'])
            ->groupBy(fn ($x) => $x->appointment_provider_id.'-'.$x->bookable_service_id)
            ->map(fn (Collection $g) => [
                'provider' => $g->first()->provider, 'service' => $g->first()->service, 'total' => $g->count(),
                'arrived' => $g->where('status', 'arrived')->count(), 'no_show' => $g->where('status', 'no_show')->count(),
            ])->sortByDesc('total')->values();
    }

    /** قوائم المتابعة (لا تتبع الفترة): تنتهي خلال 14 يومًا، وانتهت خلال 30 يومًا ولم تُجدَّد، والمنقطعون عن الحضور */
    private function lists(): array
    {
        $today = GymMembership::today();
        $base = fn () => GymMembership::where('establishment_id', $this->est)->where('status', 'active')
            ->with('plan:id,name,name_en,category,category_en', 'party:id,name,phone');
        $idleSince = now()->subDays(self::IDLE_DAYS);
        $idle = fn () => $base()->where('starts_on', '<=', $today->toDateString())->where('ends_on', '>=', $today->toDateString())
            ->where(fn ($q) => $q->whereNull('frozen_from')->orWhere('frozen_from', '>', $today->toDateString())->orWhere('frozen_until', '<', $today->toDateString()))
            ->where('starts_on', '<=', $today->subDays(self::IDLE_DAYS)->toDateString())
            ->where(fn ($q) => $q->whereNull('last_checkin_at')->orWhere('last_checkin_at', '<', $idleSince));

        return [
            'expiring' => $base()->whereBetween('ends_on', [$today->toDateString(), $today->addDays(14)->toDateString()])->orderBy('ends_on')->limit(50)->get(),
            'lapsed' => $base()->whereBetween('ends_on', [$today->subDays(30)->toDateString(), $today->subDay()->toDateString()])
                ->whereNot(self::renewedElsewhere(...))->orderByDesc('ends_on')->limit(50)->get(),
            'idle' => $idle()->orderByRaw('CASE WHEN last_checkin_at IS NULL THEN 0 ELSE 1 END')->orderBy('last_checkin_at')->limit(50)->get(),
            'idle_count' => $idle()->count(),
        ];
    }
}
