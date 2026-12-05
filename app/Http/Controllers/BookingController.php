<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AppointmentProvider;
use App\Models\BookableService;
use App\Models\Branch;
use App\Models\Establishment;
use App\Services\Bookings;
use App\Services\OnlineOrderService;
use App\Support\StoreDomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * صفحة الحجز العامة (TAS-2981): يختار العميل الفرع والخدمة ونوعها (حضوري أو عن بعد) ومقدمها أو «أي متاح» واليوم والوقت،
 * ثم يدفع العربون إن طلبته الخدمة. وصفحة موعده: التفاصيل، والدخول عن بعد، والدفع، والإلغاء وإعادة الجدولة بالسياسة، وملف التقويم.
 */
class BookingController extends Controller
{
    public function __construct(private readonly Bookings $bookings) {}

    private function establishment(string $id): Establishment
    {
        $est = Establishment::where('public_id', $id)->firstOrFail();
        abort_unless(Bookings::publicOn($est), 404);

        return $est;
    }

    /** الخدمات التي لها مقدم نشط (في الفرع المختار) */
    private function services(Establishment $est, ?Branch $branch)
    {
        return BookableService::where('establishment_id', $est->id)->where('is_active', true)
            ->whereHas('providers', fn ($q) => $q->where('appointment_providers.is_active', true)->when($branch, fn ($q) => $q->where('appointment_providers.branch_id', $branch->id)))
            ->orderBy('sort')->orderBy('name')->get();
    }

    public function show(Request $request, string $establishment): View
    {
        $est = $this->establishment($establishment);
        $s = Bookings::settings($est);
        $branches = Branch::where('establishment_id', $est->id)->where('is_active', true)
            ->whereHas('appointmentProviders', fn ($q) => $q->where('is_active', true))->orderBy('id')->get();
        $branch = $branches->count() > 1 ? $branches->firstWhere('public_id', $request->query('branch')) : null;
        $services = $this->services($est, $branch);
        $service = $services->firstWhere('public_id', $request->query('service')) ?? ($services->count() === 1 ? $services->first() : null);
        $payOnline = $this->bookings->payStore($est, $branch?->id) !== null; // بلا دفع إلكتروني جاهز يُدفع عند الموعد
        $view = ['est' => $est, 'settings' => $s, 'branches' => $branches, 'branch' => $branch, 'services' => $services, 'service' => $service, 'payOnline' => $payOnline];
        if (! $service) {
            return view('booking.show', $view);
        }
        $all = $this->bookings->providers($service, $branch?->id);
        $modes = array_values(array_filter($service->modeList(), fn ($m) => $all->contains(fn ($p) => in_array($m, $p->modeList(), true))));
        $mode = in_array($request->query('mode'), $modes, true) ? $request->query('mode') : ($modes[0] ?? 'in_person');
        $providers = $all->filter(fn ($p) => in_array($mode, $p->modeList(), true))->values();
        $provider = $providers->firstWhere('public_id', $request->query('provider'));
        $days = $this->bookings->calendar($provider ? collect([$provider]) : $providers, $service, min(60, $s['horizon'] + 1));
        $date = array_key_exists((string) $request->query('date'), $days) ? $request->query('date') : array_key_first($days);

        return view('booking.show', $view + [
            'modes' => $modes, 'mode' => $mode, 'providers' => $providers, 'provider' => $provider, 'days' => $days, 'date' => $date,
            'payNow' => $service->payNow(),
        ]);
    }

    public function store(Request $request, string $establishment): RedirectResponse
    {
        $est = $this->establishment($establishment);
        $data = $request->validate([
            'service' => ['required', 'string', 'max:24'], 'provider' => ['nullable', 'string', 'max:24'], 'branch' => ['nullable', 'string', 'max:24'],
            'mode' => ['required', Rule::in(array_keys(Appointment::MODES))],
            'date' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i'],
            'customer_name' => ['required', 'string', 'min:2', 'max:120'], 'customer_phone' => ['required', 'string', 'max:20'],
            'customer_email' => ['nullable', 'email', 'max:150'], 'note' => ['nullable', 'string', 'max:500'],
            'website' => ['prohibited'],
        ], ['customer_name.required' => __('اكتب اسمك.'), 'customer_phone.required' => __('اكتب رقم جوالك.')],
            ['time' => __('الوقت'), 'customer_email' => __('البريد الإلكتروني')]);
        if (! OnlineOrderService::phone($data['customer_phone'])) {
            throw ValidationException::withMessages(['customer_phone' => __('اكتب رقم الجوال بصيغة 05xxxxxxxx.')]);
        }
        $service = BookableService::where('establishment_id', $est->id)->where('is_active', true)->where('public_id', $data['service'])->firstOrFail();
        $branch = ! empty($data['branch']) ? Branch::where('establishment_id', $est->id)->where('public_id', $data['branch'])->first() : null;
        $provider = ! empty($data['provider']) ? AppointmentProvider::where('establishment_id', $est->id)->where('is_active', true)->where('public_id', $data['provider'])
            ->whereHas('services', fn ($q) => $q->whereKey($service->id))->firstOrFail() : null;
        $a = $this->bookings->book($est, ['service' => $service, 'provider' => $provider, 'branch_id' => $branch?->id] + $data, null);
        if ($a->status === 'pending_payment' && ($req = Bookings::openPayRequest($a))) {
            return redirect(StoreDomain::route('store.lfeen', $req->token, true, $est));
        }

        return redirect(Bookings::manageUrl($a))->with('status', __('حُجز موعدك.'));
    }

    private function appointment(string $token): Appointment
    {
        $a = Appointment::with('establishment', 'service', 'provider', 'branch')->where('token', $token)->firstOrFail();

        return $a;
    }

    public function manage(string $token): View
    {
        $a = $this->appointment($token);
        $canReschedule = $this->bookings->canReschedule($a);
        $s = Bookings::settings($a->establishment);

        return view('booking.manage', [
            'a' => $a, 'est' => $a->establishment, 'settings' => $s,
            'canCancel' => $this->bookings->canCancel($a), 'canReschedule' => $canReschedule,
            'days' => $canReschedule ? $this->bookings->calendar(collect([$a->provider]), $a->service, min(60, $s['horizon'] + 1), $a->id) : [],
            'payable' => $a->status === 'pending_payment' && $a->hold_until?->isFuture(),
        ]);
    }

    public function ics(string $token): Response
    {
        $a = $this->appointment($token);
        abort_if($a->status === 'cancelled', 404);

        return response(Bookings::ics($a), 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'attachment; filename="'.$a->number.'.ics"']);
    }

    public function pay(string $token): RedirectResponse
    {
        $a = $this->appointment($token);
        if ($a->status !== 'pending_payment' || ! $a->hold_until?->isFuture()) {
            return redirect(Bookings::manageUrl($a))->with('error', __('انتهت مهلة الدفع. احجز الموعد من جديد.'));
        }
        $req = Bookings::openPayRequest($a) ?? $this->bookings->payRequest($a);

        return redirect(StoreDomain::route('store.lfeen', $req->token, true, $a->establishment));
    }

    public function cancel(string $token): RedirectResponse
    {
        $a = $this->appointment($token);
        $this->bookings->cancel($a, null);

        return redirect(Bookings::manageUrl($a))->with('status', __('أُلغي موعدك.'));
    }

    public function reschedule(Request $request, string $token): RedirectResponse
    {
        $a = $this->appointment($token);
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i']], [], ['time' => __('الوقت')]);
        $this->bookings->reschedule($a, $data['date'], $data['time'], null);

        return redirect(Bookings::manageUrl($a))->with('status', __('تغيّر موعدك.'));
    }
}
