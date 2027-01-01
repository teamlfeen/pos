<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\GymCheckin;
use App\Models\GymMembership;
use App\Models\GymPlan;
use App\Models\Party;
use App\Models\User;
use App\Services\GymMemberships;
use App\Services\GymReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** النادي الرياضي (TAS-3615): المشتركون وعضوياتهم وعملياتها (التجميد، والتعويض، والإلغاء)، وشاشة الاستقبال وسجل الدخول */
class GymController extends Controller
{
    public function __construct(private readonly GymMemberships $gym) {}

    private function own(User $u, GymMembership $m): void
    {
        abort_unless($m->establishment_id === $u->establishment_id, 404);
    }

    public function index(Request $request): View
    {
        $est = $request->user()->establishment;
        $today = GymMemberships::today()->toDateString();
        $state = $request->query('state');
        $q = trim((string) $request->query('q'));
        $members = GymMembership::where('establishment_id', $est->id)->with('plan:id,name,name_en,category,category_en', 'party:id,name,phone')
            ->when($state === 'active', fn ($x) => $x->where('status', 'active')->where('starts_on', '<=', $today)->where('ends_on', '>=', $today))
            ->when($state === 'expiring', fn ($x) => $x->where('status', 'active')->whereBetween('ends_on', [$today, GymMemberships::today()->addDays(7)->toDateString()]))
            ->when($state === 'frozen', fn ($x) => $x->where('status', 'active')->where('frozen_from', '<=', $today)->where('frozen_until', '>=', $today))
            ->when($state === 'expired', fn ($x) => $x->where('status', 'active')->where('ends_on', '<', $today))
            ->when($state === 'cancelled', fn ($x) => $x->where('status', 'cancelled'))
            ->when($request->query('plan'), fn ($x, $p) => $x->whereHas('plan', fn ($y) => $y->where('public_id', $p)))
            ->when($q, fn ($x) => $x->where(fn ($y) => $y->where('number', preg_replace('/\D/', '', $q) ?: $q)
                ->orWhereHas('party', fn ($z) => $z->where('name', 'like', "%$q%")->orWhere('phone', 'like', '%'.(preg_replace('/\D/', '', $q) ?: $q).'%'))))
            ->orderByRaw("CASE WHEN status = 'active' AND ends_on >= ? THEN 0 ELSE 1 END", [$today])->orderBy('ends_on')->paginate(30)->withQueryString();

        return view('gym.index', [
            'members' => $members, 'state' => $state, 'q' => $q, 'stats' => $this->gym->figures($est),
            'plans' => GymPlan::where('establishment_id', $est->id)->where('is_active', true)->ordered()->get(),
            'parties' => Party::where('establishment_id', $est->id)->where('is_customer', true)->orderBy('name')->limit(2000)->get(['id', 'name', 'phone']),
            'branches' => $this->branches($request->user()),
        ]);
    }

    /** إضافة مشترك يدويًا: نقل مشترك من نظام سابق بتاريخ بدايته، أو اشتراك مدفوع خارج نقطة البيع */
    public function store(Request $request): RedirectResponse
    {
        $u = $request->user();
        $data = $request->validate([
            'party_id' => ['required', 'integer', Rule::exists('parties', 'id')->where('establishment_id', $u->establishment_id)],
            'plan' => ['required', 'string', Rule::exists('gym_plans', 'public_id')->where('establishment_id', $u->establishment_id)],
            'starts_on' => ['nullable', 'date', 'after_or_equal:'.GymMemberships::today()->subYears(2)->toDateString(), 'before_or_equal:'.GymMemberships::today()->addYear()->toDateString()],
            'branch_id' => ['nullable', 'integer', Rule::in($u->branchIds()->all())],
            'note' => ['required', 'string', 'max:200'],
        ]);
        $plan = GymPlan::where('public_id', $data['plan'])->firstOrFail();
        $m = $this->gym->subscribe($plan, Party::findOrFail($data['party_id']), ['starts_on' => $data['starts_on'] ?? null, 'branch_id' => $data['branch_id'] ?? null,
            'source' => 'manual', 'note' => $data['note']], $u);

        return redirect()->route('gym.show', $m)->with('status', $m->wasRecentlyCreated ? __('أُضيف الاشتراك.') : __('مُدّدت العضوية القائمة في الفئة نفسها.'));
    }

    public function show(Request $request, GymMembership $membership): View
    {
        $this->own($request->user(), $membership);
        $membership->load('plan', 'party', 'branch:id,name,contact_info', 'logs.user:id,name', 'logs.plan:id,name,name_en', 'checkins.branch:id,name,contact_info');
        $membership->logs->each->setRelation('membership', $membership);

        return view('gym.show', ['m' => $membership, 'branches' => $this->branches($request->user()),
            'others' => GymMembership::where('establishment_id', $membership->establishment_id)->where('party_id', $membership->party_id)->whereKeyNot($membership->id)
                ->with('plan:id,name,name_en,category,category_en')->latest('ends_on')->get()]);
    }

    public function freeze(Request $request, GymMembership $membership): RedirectResponse
    {
        $u = $request->user();
        $this->own($u, $membership);
        $data = $request->validate(['from' => ['required', 'date'], 'days' => ['required', 'integer', 'min:1', 'max:365'], 'note' => ['nullable', 'string', 'max:150'],
            'override' => ['nullable', 'boolean']]);
        // تجاوز رصيد التجميد للإدارة فقط (صلاحية الإعدادات)
        $this->gym->freeze($membership, $data['from'], (int) $data['days'], $u, 'staff', $data['note'] ?? null, (bool) ($data['override'] ?? false) && $u->can('settings'));

        return back()->with('status', __('جُمّدت العضوية، وتأخرت نهايتها بقدر أيام التجميد.'));
    }

    public function unfreeze(Request $request, GymMembership $membership): RedirectResponse
    {
        $this->own($request->user(), $membership);
        $this->gym->unfreeze($membership, $request->user());

        return back()->with('status', __('فُكّ التجميد، وعادت الأيام غير المستخدمة إلى الرصيد.'));
    }

    public function compensate(Request $request, GymMembership $membership): RedirectResponse
    {
        $this->own($request->user(), $membership);
        $data = $request->validate(['days' => ['required', 'integer', 'min:1', 'max:365'], 'note' => ['required', 'string', 'max:200']]);
        $this->gym->compensate($membership, (int) $data['days'], $data['note'], $request->user());

        return back()->with('status', __('أُضيفت أيام التعويض إلى نهاية العضوية.'));
    }

    public function cancel(Request $request, GymMembership $membership): RedirectResponse
    {
        $this->own($request->user(), $membership);
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        $this->gym->cancel($membership, $data['reason'], $request->user());

        return back()->with('warning', __('أُلغيت العضوية. لرد المبلغ أنشئ مرتجعًا من فاتورتها.'));
    }

    public function reactivate(Request $request, GymMembership $membership): RedirectResponse
    {
        $this->own($request->user(), $membership);
        $this->gym->reactivate($membership, $request->user());

        return back()->with('status', __('أُعيد تفعيل العضوية.'));
    }

    public function manualCheckin(Request $request, GymMembership $membership): RedirectResponse
    {
        $u = $request->user();
        $this->own($u, $membership);
        $data = $request->validate(['branch_id' => ['nullable', 'integer', Rule::in($u->branchIds()->all())]]);
        $c = $this->gym->manualCheckin($membership, $data['branch_id'] ?? $this->branchId($request), $u, $this->facility($request));

        return $c->allowed ? back()->with('status', __('سُجّل الدخول.')) : back()->with('error', __(GymCheckin::REASONS[$c->reason]));
    }

    // ───────────────────────── الاستقبال ─────────────────────────

    private function branches(User $u)
    {
        return Branch::whereIn('id', $u->branchIds())->orderBy('id')->get(['id', 'name', 'contact_info']);
    }

    /** فرع الاستقبال: المختار في الجلسة، وإلا أول فروع الموظف */
    private function branchId(Request $request): ?int
    {
        $ids = $request->user()->branchIds()->map(fn ($i) => (int) $i)->all();
        $chosen = (int) $request->session()->get('gym_branch');

        return in_array($chosen, $ids, true) ? $chosen : ($ids[0] ?? null);
    }

    /** مرفق نقطة الاستقبال (TAS-3621): المختار في الجلسة، وnull = الدخول العام للنادي */
    private function facility(Request $request): ?string
    {
        $key = $request->session()->get('gym_facility');

        return $key && isset(GymMemberships::catalog($request->user()->establishment)['facilities'][$key]) ? $key : null;
    }

    /** استهلاك خدمة مجانية من رصيد العضوية (TAS-3621) */
    public function usePerk(Request $request, GymMembership $membership): RedirectResponse
    {
        $this->own($request->user(), $membership);
        $data = $request->validate(['perk' => ['required', 'string', 'max:16']]);
        $m = $this->gym->usePerk($membership, $data['perk'], $request->user());
        $row = $m->perks[$data['perk']];

        return back()->with('status', __('سُجّلت «:name». المتبقي :n.', ['name' => GymMemberships::localized($row, 'name'), 'n' => $row['total'] - $row['used']]));
    }

    public function reception(Request $request): View
    {
        $u = $request->user();
        if ($request->filled('branch') && $u->branchIds()->map(fn ($i) => (int) $i)->contains((int) $request->query('branch'))) {
            $request->session()->put('gym_branch', (int) $request->query('branch'));
        }
        if ($request->has('facility')) {
            $request->session()->put('gym_facility', (string) $request->query('facility'));
        }
        $branch = $this->branchId($request);
        $start = now(config('app.display_timezone'))->startOfDay()->timezone(config('app.timezone'));

        return view('gym.reception', [
            'waiver' => GymMemberships::waiver($u->establishment), 'branch' => $branch, 'branches' => $this->branches($u),
            'facility' => $this->facility($request), 'facilities' => GymMemberships::catalog($u->establishment)['facilities'], 'stats' => $this->gym->figures($u->establishment),
            'recent' => GymCheckin::where('establishment_id', $u->establishment_id)->when($branch, fn ($q) => $q->where('branch_id', $branch))
                ->where('created_at', '>=', $start)->with('membership.party:id,name', 'membership.plan:id,name,name_en')->latest('id')->limit(20)->get(),
        ]);
    }

    /** مسح الرمز عند الاستقبال: النتيجة بطاقة خضراء أو حمراء */
    public function scan(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:200']]);
        $est = $request->user()->establishment;
        // رمز البوابة أو رابط العضوية يُدخل مباشرة، وأي نص آخر بحث يختار منه الموظف (الجوال 10 أرقام مثل رقم العضوية)
        [, $method] = GymMemberships::resolve($est, $data['code']);
        if ($method !== 'scan') {
            $found = GymMemberships::search($est, $data['code']);
            $exact = $found->count() === 1 && $found[0]->number === $data['code'] && GymMemberships::settings($est)['static_number'];
            if (! $exact) {
                return response()->json(['matches' => $found->map(fn (GymMembership $m) => self::memberRow($m) + ['phone' => $m->party?->phone,
                    'checkin' => route('gym.reception.checkin', $m)])->values()]);
            }
        }
        $c = $this->gym->checkin($est, $data['code'], $this->branchId($request), $request->user(), $this->facility($request));

        return response()->json(self::result($c) + ['today' => GymMemberships::visitsToday($est)]);
    }

    /** دخول من نتيجة البحث في الاستقبال: الموظف اختار المشترك بنفسه، فالتحقق كالدخول اليدوي من الملف */
    public function receptionCheckin(Request $request, GymMembership $membership): JsonResponse
    {
        $this->own($request->user(), $membership);

        $c = $this->gym->manualCheckin($membership, $this->branchId($request), $request->user(), $this->facility($request));

        return response()->json(self::result($c) + ['today' => GymMemberships::visitsToday($request->user()->establishment)]);
    }

    private static function memberRow(GymMembership $m): array
    {
        return ['name' => $m->holderName(), 'number' => $m->number, 'plan' => $m->plan?->displayName(), 'category' => $m->plan?->displayCategory(),
            'state' => $m->stateLabel(), 'ends_on' => $m->ends_on->format('Y-m-d'), 'days_left' => $m->daysLeft(),
            'days_label' => GymMembership::daysLabel($m->daysLeft()), 'visits_left' => $m->visitsLeft(), 'url' => route('gym.show', $m),
            // صورة الوجه للمطابقة، وإقرار التنازل: null = لا يُطلب، وfalse = لم يوافق بعد على النص الحالي (TAS-3620)
            'photo' => $m->party?->photoUrl(),
            'waiver' => $m->party && GymMemberships::waiverVersion($m->party->establishment) ? (bool) GymMemberships::waiverSigned($m->party) : null,
            'waiver_url' => route('gym.waiver.accept', $m)];
    }

    /** موافقة العضو على إقرار التنازل عند الاستقبال: يقرؤه ويوافق، ويُسجَّل باسم الموظف */
    public function acceptWaiver(Request $request, GymMembership $membership)
    {
        $this->own($request->user(), $membership);
        $w = $this->gym->acceptWaiver($membership->party, 'reception', $request->user(), $request->ip());
        abort_unless($w, 422, __('لا يوجد نص إقرار في إعدادات النادي.'));

        return $request->wantsJson() ? response()->json(['ok' => true, 'at' => $w->accepted_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i')])
            : back()->with('status', __('سُجّلت موافقة العضو على الإقرار.'));
    }

    public static function result(GymCheckin $c): array
    {
        $m = $c->membership;

        return [
            'allowed' => $c->allowed, 'counted' => $c->counted, 'reason' => $c->reason ? __(GymCheckin::REASONS[$c->reason]) : null,
            'time' => $c->created_at?->timezone(config('app.display_timezone'))->format('H:i'),
            'member' => $m ? self::memberRow($m) : null,
        ];
    }

    public function checkins(Request $request): View
    {
        $u = $request->user();
        $day = $request->date('day') ?? now(config('app.display_timezone'));
        $from = $day->copy()->timezone(config('app.display_timezone'))->startOfDay()->timezone(config('app.timezone'));

        return view('gym.checkins', [
            'day' => $day->timezone(config('app.display_timezone'))->toDateString(),
            'rows' => GymCheckin::where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds())
                ->whereBetween('created_at', [$from, $from->copy()->addDay()])->when($request->query('denied'), fn ($q) => $q->where('allowed', false))
                ->with('membership.party:id,name,phone', 'membership.plan:id,name,name_en', 'branch:id,name,contact_info', 'user:id,name')->latest('id')->paginate(50)->withQueryString(),
        ]);
    }

    /** تقارير النادي: الاشتراكات والتجديد والحضور في الفترة، وقوائم المتابعة */
    public function reports(Request $request): View
    {
        $u = $request->user();
        [$range, $from, $to] = GymReport::period($request->query('range'), $request->query('from'), $request->query('to'));

        return view('gym.reports', ['range' => $range, 'from' => $from, 'to' => $to,
            'r' => (new GymReport($u->establishment_id, $u->branchIds()))->build($from, $to)]);
    }
}
