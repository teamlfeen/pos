<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AppointmentProvider;
use App\Models\BookableService;
use App\Models\Branch;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProviderTimeOff;
use App\Models\User;
use App\Services\Bookings;
use App\Services\OnlineOrderService;
use App\Services\Outbox;
use App\Support\Addons;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** حجز المواعيد للموظف (TAS-2981): تقويم اليوم لكل مقدم خدمة، والحجز والحضور وإعادة الجدولة والإلغاء، وإعداد الخدمات ومقدميها وسياسة الحجز */
class AppointmentController extends Controller
{
    public function __construct(private readonly Bookings $bookings) {}

    private function providersQuery(User $u)
    {
        return AppointmentProvider::where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds());
    }

    private function own(User $u, Appointment $a): void
    {
        abort_unless($a->establishment_id === $u->establishment_id && $u->branchIds()->contains($a->branch_id), 404);
    }

    public function index(Request $request): View
    {
        $u = $request->user();
        $tz = Bookings::tz();
        $date = rescue(fn () => CarbonImmutable::parse((string) $request->query('date', now($tz)->toDateString()), $tz), now($tz)->toImmutable(), false)->startOfDay();
        $providers = $this->providersQuery($u)->with('branch:id,name', 'services:id')->where('is_active', true)
            ->when($request->integer('branch'), fn ($q, $b) => $q->where('branch_id', $b))->orderBy('branch_id')->orderBy('name')->get();
        $utc = config('app.timezone');
        $list = Appointment::with('service:id,public_id,name,name_en,duration', 'party:id,public_id,name', 'deposit:id,number', 'workOrders:id,public_id,number,appointment_id')
            ->where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds())
            ->whereBetween('starts_at', [$date->timezone($utc), $date->endOfDay()->timezone($utc)])->orderBy('starts_at')->get();
        $week = Appointment::where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds())->whereIn('status', Appointment::BUSY)
            ->whereBetween('starts_at', [$date->startOfWeek(CarbonImmutable::SUNDAY)->timezone($utc), $date->startOfWeek(CarbonImmutable::SUNDAY)->addDays(7)->timezone($utc)])
            ->get(['starts_at', 'units'])->groupBy(fn ($a) => $a->starts_at->timezone($tz)->toDateString());
        $est = $u->establishment;
        $s = Bookings::settings($est);

        return view('appointments.index', [
            'date' => $date, 'providers' => $providers, 'byProvider' => $list->groupBy('appointment_provider_id'),
            'week' => collect(range(0, 6))->map(fn ($i) => $date->startOfWeek(CarbonImmutable::SUNDAY)->addDays($i))
                ->map(fn ($d) => ['date' => $d, 'n' => ($w = $week[$d->toDateString()] ?? collect())->count(), 'cars' => (int) $w->sum('units')]),
            'vehicles' => $s['vehicles'], 'workshop' => Addons::on($est, 'workshop'),
            'services' => BookableService::where('establishment_id', $u->establishment_id)->where('is_active', true)->orderBy('sort')->orderBy('name')->get(),
            'branches' => Branch::whereIn('id', $u->branchIds())->orderBy('id')->get(['id', 'name']),
            'parties' => Party::where('establishment_id', $u->establishment_id)->where('is_customer', true)->orderBy('name')->limit(2000)->get(['id', 'public_id', 'name', 'phone']),
            'settings' => $s, 'publicUrl' => Bookings::publicOn($est) ? Bookings::publicUrl($est) : null,
        ]);
    }

    /** أوقات اليوم المتاحة للموظف (نافذة الحجز وإعادة الجدولة) */
    public function slots(Request $request): JsonResponse
    {
        $u = $request->user();
        $data = $request->validate(['service' => ['required', 'integer'], 'provider' => ['required', 'integer'], 'date' => ['required', 'date_format:Y-m-d'], 'ignore' => ['nullable', 'string'],
            'services' => ['nullable', 'array', 'max:10'], 'services.*' => ['nullable', 'integer']]);
        $service = BookableService::where('establishment_id', $u->establishment_id)->findOrFail($data['service']);
        $provider = $this->providersQuery($u)->findOrFail($data['provider']);
        $ignore = ! empty($data['ignore']) ? Appointment::where('establishment_id', $u->establishment_id)->where('public_id', $data['ignore'])->value('id') : null;

        // سيارات الحجز (TAS-3146): خدمة لكل سيارة، فالسعة بعددها والمدة أطول خدماتها
        $cars = collect($data['services'] ?? [])->map(fn ($id) => (int) $id ?: $service->id);
        $duration = $cars->isEmpty() ? null : (int) BookableService::where('establishment_id', $u->establishment_id)->whereIn('id', $cars->merge([$service->id])->unique())->max('duration');

        return response()->json(['times' => $this->bookings->slots($provider, $service, $data['date'], true, $ignore, max(1, $cars->count()), $duration)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $u = $request->user();
        $data = $request->validate([
            'service_id' => ['required', 'integer'], 'provider_id' => ['required', 'integer'], 'mode' => ['required', Rule::in(array_keys(Appointment::MODES))],
            'date' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i'],
            'party_id' => ['nullable', 'integer'],
            'customer_name' => ['required_without:party_id', 'nullable', 'string', 'min:2', 'max:120'],
            'customer_phone' => ['required_without:party_id', 'nullable', 'string', 'max:20'],
            'customer_email' => ['nullable', 'email', 'max:150'], 'note' => ['nullable', 'string', 'max:500'],
            'vehicles' => ['nullable', 'array', 'max:10'], 'vehicles.*.make' => ['nullable', 'string', 'max:80'], 'vehicles.*.plate' => ['nullable', 'string', 'max:20'],
            'vehicles.*.service_id' => ['nullable', 'integer'], 'vehicles.*.note' => ['nullable', 'string', 'max:200'],
        ], [], ['service_id' => __('الخدمة'), 'provider_id' => __('مقدم الخدمة'), 'customer_name' => __('اسم العميل'), 'customer_phone' => __('جوال العميل')]);
        $service = BookableService::where('establishment_id', $u->establishment_id)->findOrFail($data['service_id']);
        $provider = $this->providersQuery($u)->findOrFail($data['provider_id']);
        if (! empty($data['party_id'])) {
            $p = Party::where('establishment_id', $u->establishment_id)->findOrFail($data['party_id']);
            $data['customer_name'] ??= $p->name;
            $data['customer_phone'] ??= $p->phone;
        }
        if (! empty($data['customer_phone']) && ! OnlineOrderService::phone($data['customer_phone'])) {
            return back()->withErrors(['customer_phone' => __('رقم الجوال غير صحيح.')])->withInput();
        }
        $data['vehicles'] = $this->vehicleInput($u->establishment_id, $data['vehicles'] ?? null);
        $a = $this->bookings->book($u->establishment, ['service' => $service, 'provider' => $provider] + $data, $u);

        return redirect()->route('appointments.index', ['date' => $data['date']])
            ->with('status', __('حُجز موعد :name الساعة :time.', ['name' => $a->customer_name, 'time' => $data['time']]));
    }

    /** سيارات نافذة الحجز: الصفوف التي فيها نوع السيارة، وخدمة كل سيارة من خدمات المنشأة */
    private function vehicleInput(int $estId, ?array $rows): ?array
    {
        $rows = collect($rows ?? [])->filter(fn ($v) => trim((string) ($v['make'] ?? '')) !== '' || trim((string) ($v['plate'] ?? '')) !== '')->values();
        if ($rows->isEmpty()) {
            return null;
        }
        $services = BookableService::where('establishment_id', $estId)->whereIn('id', $rows->pluck('service_id')->filter())->get()->keyBy('id');

        return $rows->map(fn ($v) => ['make' => $v['make'] ?? '', 'plate' => $v['plate'] ?? null, 'note' => $v['note'] ?? null, 'service' => $services[$v['service_id'] ?? 0] ?? null])->all();
    }

    /** استلام سيارات الموعد: أمر شغل لكل سيارة (TAS-3146) */
    public function receive(Request $request, Appointment $appointment): RedirectResponse
    {
        $u = $request->user();
        $this->own($u, $appointment);
        abort_unless(Addons::on($u->establishment, 'workshop'), 403);
        $orders = $this->bookings->receive($appointment, $u);
        $msg = $orders->count() > 1 ? __('استُلمت :cars وفُتحت أوامر الشغل :numbers.', ['cars' => Bookings::carsLabel($orders->count()), 'numbers' => $orders->pluck('number')->join('، ')])
            : __('استُلمت السيارة وفُتح أمر الشغل :number.', ['number' => $orders->first()->number]);

        return ($orders->count() === 1 ? redirect()->route('work-orders.show', $orders->first()) : redirect()->route('work-orders.index'))->with('status', $msg);
    }

    public function status(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->own($request->user(), $appointment);
        $data = $request->validate(['status' => ['required', Rule::in(['booked', 'arrived', 'no_show'])]]);
        $this->bookings->setStatus($appointment, $data['status']);

        return back()->with('status', __('صار الموعد «:s».', ['s' => $appointment->statusLabel()]));
    }

    public function reschedule(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->own($request->user(), $appointment);
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i']]);
        $this->bookings->reschedule($appointment, $data['date'], $data['time'], $request->user());

        return redirect()->route('appointments.index', ['date' => $data['date']])->with('status', __('نُقل الموعد إلى :date الساعة :time.', $data));
    }

    public function cancel(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->own($request->user(), $appointment);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']]);
        $this->bookings->cancel($appointment, $request->user(), $data['reason'] ?? null);

        return back()->with('status', __('أُلغي الموعد.').((float) $appointment->paid > 0 ? ' '.__('العربون باقٍ رصيدًا للعميل.') : ''));
    }

    /** إرسال تذكير الآن برسالة نصية */
    public function remind(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->own($request->user(), $appointment);
        abort_unless($appointment->status === 'booked', 422);
        $appointment->loadMissing('establishment', 'service', 'provider', 'branch');
        $ok = Outbox::send($appointment->establishment, $appointment->customer_phone, Bookings::text($appointment, 'reminder'), 'appointment_reminder');

        return back()->with($ok ? 'status' : 'error', $ok ? __('أُرسل التذكير.') : __('تعذّر إرسال التذكير: :r', ['r' => __(Outbox::REASONS[Outbox::$lastReason] ?? 'تعذّر الإرسال')]));
    }

    // ───────────────────────── الإعداد ─────────────────────────

    public function setup(Request $request): View
    {
        $u = $request->user();
        $est = $u->establishment;

        return view('appointments.setup', [
            'services' => BookableService::where('establishment_id', $est->id)->withCount('providers')->with('product:id,name')->orderBy('sort')->orderBy('name')->get(),
            'providers' => $this->providersQuery($u)->with('branch:id,name', 'services:id,name,name_en', 'timeOff', 'user:id,name')->orderBy('branch_id')->orderBy('name')->get(),
            'branches' => Branch::whereIn('id', $u->branchIds())->orderBy('id')->get(['id', 'name']),
            'users' => User::where('establishment_id', $est->id)->orderBy('name')->get(['id', 'name']),
            'products' => Product::where('establishment_id', $est->id)->where('type', 'service')->whereNull('parent_id')->orderBy('name')->get(['id', 'name']),
            'settings' => Bookings::settings($est), 'publicUrl' => Bookings::publicUrl($est), 'publicOn' => Bookings::publicOn($est),
            'tab' => in_array($request->query('tab'), ['services', 'providers', 'policy'], true) ? $request->query('tab') : 'services',
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'public' => ['boolean'], 'confirm_sms' => ['boolean'],
            'horizon' => ['required', 'integer', 'min:1', 'max:180'], 'lead' => ['required', 'integer', 'min:0', 'max:2880'],
            'step' => ['required', 'integer', Rule::in(Bookings::STEPS)], 'pay_minutes' => ['required', 'integer', Rule::in(Bookings::PAY_MINUTES)],
            'cancel_hours' => ['required', 'integer', 'min:0', 'max:168'], 'reschedule_hours' => ['required', 'integer', 'min:0', 'max:168'],
            'max_reschedules' => ['required', 'integer', 'min:0', 'max:5'], 'video' => ['required', Rule::in(['jitsi', 'link'])],
            'vehicles' => ['boolean'], 'max_vehicles' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);
        Bookings::save($request->user()->establishment, ['public' => $request->boolean('public'), 'confirm_sms' => $request->boolean('confirm_sms'),
            'vehicles' => $request->boolean('vehicles'), 'max_vehicles' => (int) ($data['max_vehicles'] ?? Bookings::DEFAULTS['max_vehicles'])] + $data);

        return redirect()->route('appointments.setup', ['tab' => 'policy'])->with('status', __('حُفظت سياسة الحجز.'));
    }

    private function serviceData(Request $request): array
    {
        $u = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'name_en' => ['nullable', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:500'], 'description_en' => ['nullable', 'string', 'max:500'],
            'duration' => ['required', 'integer', Rule::in(BookableService::DURATIONS)], 'price' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'modes' => ['required', Rule::in(array_keys(BookableService::MODES))], 'prepay' => ['required', Rule::in(array_keys(BookableService::PREPAY))],
            'deposit' => ['nullable', 'required_if:prepay,deposit', 'numeric', 'min:1', 'max:1000000'],
            'product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('establishment_id', $u->establishment_id)],
            'is_active' => ['boolean'], 'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'gym_cover' => ['nullable', Rule::in(array_keys(BookableService::GYM_COVER))],
            'gender' => ['nullable', Rule::in(array_keys(BookableService::GENDERS))],
        ], [],['name' => __('اسم الخدمة'), 'duration' => __('المدة'), 'price' => __('السعر'), 'deposit' => __('العربون')]);
        if ($data['prepay'] === 'full' && (float) $data['price'] <= 0) {
            throw ValidationException::withMessages(['prepay' => __('الخدمة بلا سعر لا تُدفع مقدمًا.')]);
        }
        if ($data['prepay'] === 'deposit' && (float) $data['price'] > 0 && (float) $data['deposit'] > (float) $data['price']) {
            throw ValidationException::withMessages(['deposit' => __('العربون أكبر من سعر الخدمة.')]);
        }

        return ['deposit' => $data['prepay'] === 'deposit' ? $data['deposit'] : null, 'is_active' => $request->boolean('is_active', true), 'sort' => (int) ($data['sort'] ?? 0),
            'gym_cover' => ($data['gym_cover'] ?? null) ?: null, 'gender' => ($data['gender'] ?? null) ?: 'any'] + $data;
    }

    public function storeService(Request $request): RedirectResponse
    {
        $s = BookableService::create(['establishment_id' => $request->user()->establishment_id] + $this->serviceData($request));

        return redirect()->route('appointments.setup', ['tab' => 'services'])->with('status', __('أُضيفت الخدمة «:name». اربطها بمقدميها من تبويب «مقدمو الخدمة».', ['name' => $s->name]));
    }

    public function updateService(Request $request, BookableService $service): RedirectResponse
    {
        abort_unless($service->establishment_id === $request->user()->establishment_id, 404);
        $service->update($this->serviceData($request));

        return redirect()->route('appointments.setup', ['tab' => 'services'])->with('status', __('حُفظت الخدمة.'));
    }

    public function destroyService(Request $request, BookableService $service): RedirectResponse
    {
        abort_unless($service->establishment_id === $request->user()->establishment_id, 404);
        if (Appointment::where('bookable_service_id', $service->id)->exists()) {
            $service->update(['is_active' => false]);

            return back()->with('status', __('للخدمة مواعيد سابقة، فأُوقفت بدل حذفها.'));
        }
        $service->delete();

        return back()->with('status', __('حُذفت الخدمة.'));
    }

    private function providerData(Request $request): array
    {
        $u = $request->user();
        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::in($u->branchIds()->all())],
            'name' => ['required', 'string', 'max:120'], 'name_en' => ['nullable', 'string', 'max:120'],
            'title' => ['nullable', 'string', 'max:120'], 'title_en' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20'], 'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('establishment_id', $u->establishment_id)],
            'gap' => ['required', 'integer', 'min:0', 'max:120'], 'capacity' => ['required', 'integer', 'min:1', 'max:50'],
            'modes' => ['required', Rule::in(array_keys(BookableService::MODES))],
            'meeting_link' => ['nullable', 'url:https', 'max:255'],
            'services' => ['nullable', 'array'], 'services.*' => ['integer', Rule::exists('bookable_services', 'id')->where('establishment_id', $u->establishment_id)],
            'hours' => ['nullable', 'array'], 'hours.*' => ['nullable', 'array'],
            'hours.*.*.0' => ['nullable', 'date_format:H:i'], 'hours.*.*.1' => ['nullable', 'date_format:H:i'],
            'is_active' => ['boolean'],
        ], [], ['branch_id' => __('الفرع'), 'name' => __('الاسم'), 'meeting_link' => __('رابط الاجتماع')]);
        $hours = [];
        foreach (range(0, 6) as $d) {
            foreach ((array) ($data['hours'][$d] ?? []) as $p) {
                if (! empty($p[0]) && ! empty($p[1])) {
                    if ($p[0] >= $p[1]) {
                        throw ValidationException::withMessages(['hours' => __('بداية الفترة يجب أن تسبق نهايتها.')]);
                    }
                    $hours[(string) $d][] = [$p[0], $p[1]];
                }
            }
        }
        if (! $hours) {
            throw ValidationException::withMessages(['hours' => __('حدد ساعات العمل ليوم واحد على الأقل.')]);
        }
        unset($data['services'], $data['hours']);

        return ['hours' => $hours, 'is_active' => $request->boolean('is_active', true)] + $data;
    }

    public function storeProvider(Request $request): RedirectResponse
    {
        $p = AppointmentProvider::create(['establishment_id' => $request->user()->establishment_id] + $this->providerData($request));
        $p->services()->sync($request->input('services', []));

        return redirect()->route('appointments.setup', ['tab' => 'providers'])->with('status', __('أُضيف «:name».', ['name' => $p->name]));
    }

    public function updateProvider(Request $request, AppointmentProvider $provider): RedirectResponse
    {
        abort_unless($provider->establishment_id === $request->user()->establishment_id && $request->user()->branchIds()->contains($provider->branch_id), 404);
        $provider->update($this->providerData($request));
        $provider->services()->sync($request->input('services', []));

        return redirect()->route('appointments.setup', ['tab' => 'providers'])->with('status', __('حُفظ «:name».', ['name' => $provider->name]));
    }

    public function destroyProvider(Request $request, AppointmentProvider $provider): RedirectResponse
    {
        abort_unless($provider->establishment_id === $request->user()->establishment_id && $request->user()->branchIds()->contains($provider->branch_id), 404);
        if (Appointment::where('appointment_provider_id', $provider->id)->exists()) {
            $provider->update(['is_active' => false]);

            return back()->with('status', __('لمقدم الخدمة مواعيد، فأُوقف بدل حذفه.'));
        }
        $provider->delete();

        return back()->with('status', __('حُذف مقدم الخدمة.'));
    }

    public function storeTimeOff(Request $request, AppointmentProvider $provider): RedirectResponse
    {
        abort_unless($provider->establishment_id === $request->user()->establishment_id && $request->user()->branchIds()->contains($provider->branch_id), 404);
        $data = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after:from'], 'note' => ['nullable', 'string', 'max:150']],
            [], ['from' => __('من'), 'to' => __('إلى')]);
        $tz = Bookings::tz();
        $from = CarbonImmutable::parse($data['from'], $tz);
        $to = CarbonImmutable::parse($data['to'], $tz);
        // التاريخ وحده = الأيام كاملة
        if (strlen($data['to']) === 10) {
            $to = $to->endOfDay();
        }
        $provider->timeOff()->create(['starts_at' => $from->timezone(config('app.timezone')), 'ends_at' => $to->timezone(config('app.timezone')), 'note' => $data['note'] ?? null]);
        $clash = Appointment::where('appointment_provider_id', $provider->id)->whereIn('status', ['booked', 'pending_payment'])
            ->where('starts_at', '<', $to->timezone(config('app.timezone')))->where('ends_at', '>', $from->timezone(config('app.timezone')))->count();

        return redirect()->route('appointments.setup', ['tab' => 'providers'])->with($clash ? 'warning' : 'status', $clash
            ? __('حُفظت الإجازة، وفيها :n موعد محجوز: أعد جدولتها أو ألغها من التقويم.', ['n' => $clash])
            : __('حُفظت الإجازة.'));
    }

    public function destroyTimeOff(Request $request, int $timeOff): RedirectResponse
    {
        $t = ProviderTimeOff::with('provider')->findOrFail($timeOff);
        abort_unless($t->provider->establishment_id === $request->user()->establishment_id, 404);
        $t->delete();

        return back()->with('status', __('حُذفت الإجازة.'));
    }
}
