<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Party;
use App\Models\ServiceAppointment;
use App\Models\User;
use App\Services\AppointmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** مواعيد مراكز الصيانة: جدول اليوم للموظف، وإعداد الحجز لكل مركز، وصفحة الحجز العامة للعميل */
class ServiceAppointmentController extends Controller
{
    public function __construct(private readonly AppointmentService $service) {}

    /** الرابط العام الموقّع لكل مركز (بلا انتهاء؛ التوقيع يمنع تخمين مراكز أخرى) */
    public static function url(Location $center): string
    {
        return \App\Support\StoreDomain::signedRoute('book.show', ['location' => $center->public_id], $center->branch?->establishment);
    }

    private function guard(Request $request): User
    {
        $u = $request->user();
        abort_unless($u->can('sell') || $u->can('request-invoice'), 403);

        return $u;
    }

    private function centers(User $u)
    {
        return Location::with('branch:id,public_id,name,establishment_id')->whereIn('branch_id', $u->branchIds())->where('type', 'service_center')->where('is_active', true)->orderBy('id')->get();
    }

    private function own(Request $request, ServiceAppointment $appt): User
    {
        $u = $this->guard($request);
        abort_unless($appt->establishment_id === $u->establishment_id && $u->branchIds()->contains($appt->location->branch_id), 404);

        return $u;
    }

    public function index(Request $request): View
    {
        $u = $this->guard($request);
        $tz = config('app.display_timezone');
        $centers = $this->centers($u);
        $center = $centers->firstWhere('id', (int) $request->query('center')) ?? $centers->first();
        $date = rescue(fn () => \Carbon\CarbonImmutable::parse((string) $request->query('date', now($tz)->toDateString()), $tz), now($tz)->toImmutable(), false)->toDateString();
        $day = \Carbon\CarbonImmutable::parse($date, $tz);

        return view('work-orders.appointments', [
            'centers' => $centers, 'center' => $center, 'date' => $date,
            'appointments' => $center ? ServiceAppointment::with('workOrder:id,public_id,number,status', 'party:id,public_id,name')->where('location_id', $center->id)
                ->whereBetween('starts_at', [$day->startOfDay()->timezone(config('app.timezone')), $day->endOfDay()->timezone(config('app.timezone'))])->orderBy('starts_at')->get() : collect(),
            'slots' => $center ? $this->service->slots($center, $date, true) : [],
            'link' => $center ? self::url($center) : null,
            'parties' => Party::where('establishment_id', $u->establishment_id)->where('is_customer', true)->orderBy('name')->get(['id', 'public_id', 'name', 'phone']),
        ]);
    }

    private static function bookRules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'customer_name' => ['required_without:party_id', 'nullable', 'string', 'min:2', 'max:120'],
            'customer_phone' => ['required_without:party_id', 'nullable', 'regex:/^(\+?966|0)?5\d{8}$/'],
            'item' => ['nullable', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $u = $this->guard($request);
        $data = $request->validate(self::bookRules() + ['location_id' => ['required', 'integer'], 'party_id' => ['nullable', 'integer']],
            ['customer_phone.regex' => __('يجب أن يكون الجوال رقمًا سعوديًا (05xxxxxxxx).')]);
        $center = $this->centers($u)->firstWhere('id', (int) $data['location_id']) ?? abort(404);
        if (! empty($data['party_id'])) {
            $p = Party::where('establishment_id', $u->establishment_id)->findOrFail($data['party_id']);
            $data['customer_phone'] ??= $p->phone;
            $data['customer_name'] ??= $p->name;
        }
        $appt = $this->service->book($center, $data, $u);

        return redirect()->route('work-orders.appointments', ['center' => $center->id, 'date' => $data['date']])
            ->with('status', __('حُجز موعد :name الساعة :time.', ['name' => $appt->customer_name, 'time' => $data['time']]));
    }

    public function status(Request $request, ServiceAppointment $appointment): RedirectResponse
    {
        $u = $this->own($request, $appointment);
        $data = $request->validate(['status' => ['required', Rule::in(['arrived', 'cancelled', 'no_show', 'booked'])]]);
        if ($data['status'] === 'arrived') {
            $order = $this->service->arrive($appointment, $u);

            return redirect()->route('work-orders.show', $order)->with('status', __('حضر العميل وفُتح أمر الشغل :number (الدور :n).', ['number' => $order->number, 'n' => $order->queue_no]));
        }
        abort_if($appointment->status === 'arrived', 422);
        $appointment->update(['status' => $data['status']]);

        return back()->with('status', __('صار الموعد «:s».', ['s' => __(ServiceAppointment::STATUSES[$data['status']])]));
    }

    /** إعداد الحجز للمركز: التفعيل، والدوام، ومدة الموعد، والسعة (عدد المواعيد في الوقت نفسه)، والأيام */
    public function settings(Request $request, Location $location): RedirectResponse
    {
        $u = $this->guard($request);
        abort_unless($u->can('settings'), 403);
        abort_unless($location->type === 'service_center' && $u->branchIds()->contains($location->branch_id), 404);
        $data = $request->validate([
            'on' => ['boolean'], 'from' => ['required', 'date_format:H:i'], 'to' => ['required', 'date_format:H:i', 'after:from'],
            'slot' => ['required', 'integer', Rule::in([10, 15, 20, 30, 45, 60, 90, 120])], 'capacity' => ['required', 'integer', 'min:1', 'max:50'],
            'days' => ['nullable', 'array'], 'days.*' => ['integer', 'between:0,6'],
        ]);
        $location->update(['settings' => array_merge($location->settings ?? [], ['booking' => [
            'on' => $request->boolean('on'), 'from' => $data['from'], 'to' => $data['to'], 'slot' => (int) $data['slot'], 'capacity' => (int) $data['capacity'],
            'days' => array_values(array_unique(array_map('intval', $data['days'] ?? []))),
        ]])]);

        return back()->with('status', __('حُفظ إعداد الحجز.'));
    }

    private function center(string $id): Location
    {
        $c = Location::with('branch.establishment')->where('type', 'service_center')->where('is_active', true)->where(ctype_digit($id) ? 'id' : 'public_id', $id)->firstOrFail(); // الرقم: روابط موقّعة قديمة
        abort_unless($c->booking()['on'], 404);

        return $c;
    }

    /** صفحة الحجز العامة: الأيام الأربعة عشر القادمة وأوقاتها المتاحة */
    public function publicShow(Request $request, string $location): View
    {
        $c = $this->center($location);
        $tz = config('app.display_timezone');
        $days = collect(range(0, 13))->map(fn ($i) => now($tz)->addDays($i)->toDateString())
            ->mapWithKeys(fn ($d) => [$d => $this->service->slots($c, $d)])->filter();
        $date = $days->has($request->query('date')) ? $request->query('date') : $days->keys()->first();

        return view('book', ['center' => $c, 'est' => $c->branch->establishment, 'days' => $days, 'date' => $date, 'action' => URL::signedRoute('book.store', ['location' => $c->id])]);
    }

    public function publicStore(Request $request, string $location): View|RedirectResponse
    {
        $c = $this->center($location);
        $request->merge(['customer_phone' => strtr(preg_replace('/[\s\-()]/u', '', (string) $request->input('customer_phone')), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'])]);
        $data = $request->validate(self::bookRules() + ['website' => ['prohibited']], [
            'customer_phone.regex' => __('اكتب رقم الجوال بصيغة 05xxxxxxxx.'), 'customer_name.required_without' => __('اكتب اسمك.'), 'customer_phone.required_without' => __('اكتب رقم جوالك.'),
        ]);
        $appt = $this->service->book($c, $data, null);

        return view('book', ['center' => $c, 'est' => $c->branch->establishment, 'done' => $appt]);
    }
}
