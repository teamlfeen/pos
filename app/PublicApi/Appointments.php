<?php

namespace App\PublicApi;

use App\Models\Appointment;
use App\Models\AppointmentProvider;
use App\Models\BookableService;
use App\Models\Establishment;
use App\Models\User;
use App\Services\Bookings;
use App\Support\Currency;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * الحجوزات في الواجهة البرمجية العامة (TAS-3371، المرحلة 4): الخدمات ومقدموها والأوقات المتاحة، والحجز وإلغاؤه وإعادة جدولته وحالته.
 * الحجز يمر بـ Bookings::book كما في شاشة الموظف (أي وقت قادم في الدوام وما زال فيه مكان، بلا دفع مسبق)، ومصدره api.
 */
class Appointments
{
    public function __construct(private Establishment $est) {}

    public function bookings()
    {
        return Appointment::query()->where('appointments.establishment_id', $this->est->id);
    }

    public function services()
    {
        return BookableService::query()->where('bookable_services.establishment_id', $this->est->id);
    }

    public function find(string $id): Appointment
    {
        return $this->bookings()->where('public_id', $id)->first() ?? throw ApiError::notFound('booking');
    }

    public function findService(string $id, string $param = 'service'): BookableService
    {
        return $this->services()->where('public_id', $id)->first() ?? throw ApiError::notFound($param);
    }

    private function findProvider(BookableService $s, string $id): AppointmentProvider
    {
        return $s->providers()->where('appointment_providers.public_id', $id)->where('appointment_providers.is_active', true)->first()
            ?? throw new ApiError(422, 'invalid_request_error', 'provider_unavailable', __('مقدم الخدمة غير موجود أو لا يقدّم هذه الخدمة.'), 'provider');
    }

    public function service(BookableService $s): array
    {
        $s->loadMissing('providers.branch:id,public_id');

        return [
            'id' => $s->public_id, 'object' => 'booking_service', 'name' => $s->name, 'name_en' => $s->name_en, 'duration' => (int) $s->duration,
            'price' => Catalog::money($s->price), 'currency' => Currency::code($this->est->currency), 'modes' => $s->modeList(), 'prepay' => $s->prepay,
            'active' => (bool) $s->is_active,
            'providers' => $s->providers->where('is_active', true)->map(fn (AppointmentProvider $p) => ['id' => $p->public_id, 'object' => 'booking_provider',
                'name' => $p->name, 'title' => $p->title, 'branch' => $p->branch?->public_id, 'modes' => $p->modeList()])->values()->all(),
        ];
    }

    public function present(Appointment $a): array
    {
        $a->loadMissing(['service:id,public_id', 'provider:id,public_id', 'branch:id,public_id', 'party:id,public_id']);

        return [
            'id' => $a->public_id, 'object' => 'booking', 'number' => $a->number, 'status' => $a->status, 'source' => $a->source, 'mode' => $a->mode,
            'service' => $a->service?->public_id, 'provider' => $a->provider?->public_id, 'branch' => $a->branch?->public_id,
            'customer' => $a->party?->public_id, 'customer_name' => $a->customer_name, 'customer_phone' => $a->customer_phone, 'customer_email' => $a->customer_email,
            'starts_at' => $a->starts_at?->toIso8601ZuluString(), 'ends_at' => $a->ends_at?->toIso8601ZuluString(), 'units' => (int) $a->units,
            'vehicles' => $a->vehicles ? array_map(fn ($v) => ['make' => $v['make'] ?? null, 'plate' => $v['plate'] ?? null, 'service' => $v['service'] ?? null, 'note' => $v['note'] ?? null], $a->vehicles) : null,
            'price' => Catalog::money($a->price), 'pay_amount' => Catalog::money($a->pay_amount), 'paid' => Catalog::money($a->paid),
            'currency' => Currency::code($this->est->currency), 'meeting_url' => $a->meeting_url, 'note' => $a->note, 'cancel_reason' => $a->cancel_reason,
            'manage_url' => Bookings::manageUrl($a),
            'cancelled_at' => $a->cancelled_at?->toIso8601ZuluString(), 'created_at' => $a->created_at?->toIso8601ZuluString(), 'updated_at' => $a->updated_at?->toIso8601ZuluString(),
        ];
    }

    /** الأوقات المتاحة لكل مقدم خدمة في يوم (بتوقيت المنشأة)، كما يراها الموظف */
    public function availability(BookableService $s, array $q): array
    {
        $d = Validator::make($q, ['date' => ['required', 'date_format:Y-m-d'], 'provider' => ['nullable', 'string', 'max:40'],
            'branch' => ['nullable', 'string', 'max:40'], 'mode' => ['nullable', Rule::in(array_keys(Appointment::MODES))]])->validate();
        $book = app(Bookings::class);
        $providers = filled($d['provider'] ?? null) ? collect([$this->findProvider($s, $d['provider'])])
            : $book->providers($s, $this->branchId($d['branch'] ?? null), $d['mode'] ?? null);

        return ['object' => 'availability', 'service' => $s->public_id, 'date' => $d['date'], 'timezone' => Bookings::tz(), 'duration' => (int) $s->duration,
            'providers' => $providers->map(fn (AppointmentProvider $p) => ['provider' => $p->public_id, 'name' => $p->name,
                'slots' => $s->is_active && $p->is_active ? $book->slots($p, $s, $d['date'], true) : []])->values()->all()];
    }

    public function create(array $in, Customers $customers, User $actor): Appointment
    {
        $d = Validator::make($in, [
            'service' => ['required', 'string', 'max:40'], 'provider' => ['nullable', 'string', 'max:40'], 'branch' => ['nullable', 'string', 'max:40'],
            'mode' => ['nullable', Rule::in(array_keys(Appointment::MODES))], 'date' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i'],
            'customer' => ['nullable', 'string', 'max:40'], 'customer_name' => ['required_without:customer', 'nullable', 'string', 'max:120'],
            'customer_phone' => ['required_without:customer', 'nullable', 'string', 'max:20'], 'customer_email' => ['nullable', 'email', 'max:150'],
            'note' => ['nullable', 'string', 'max:500'],
            'vehicles' => ['nullable', 'array', 'max:10'], 'vehicles.*.make' => ['required', 'string', 'max:80'], 'vehicles.*.plate' => ['nullable', 'string', 'max:20'],
            'vehicles.*.service' => ['nullable', 'string', 'max:40'], 'vehicles.*.note' => ['nullable', 'string', 'max:200'],
        ])->validate();
        $s = $this->findService($d['service']);
        if (! $s->is_active) {
            throw new ApiError(422, 'invalid_request_error', 'service_inactive', __('هذه الخدمة موقوفة.'), 'service');
        }
        $party = filled($d['customer'] ?? null) ? $customers->find($d['customer']) : null;
        $vehicles = isset($d['vehicles']) ? array_map(fn ($v) => ['make' => $v['make'], 'plate' => $v['plate'] ?? null, 'note' => $v['note'] ?? null,
            'service' => filled($v['service'] ?? null) ? $this->findService($v['service'], 'vehicles.service') : null], $d['vehicles']) : null;

        return app(Bookings::class)->book($this->est, [
            'service' => $s, 'provider' => filled($d['provider'] ?? null) ? $this->findProvider($s, $d['provider']) : null,
            'branch_id' => $this->branchId($d['branch'] ?? null), 'mode' => $d['mode'] ?? null, 'date' => $d['date'], 'time' => $d['time'],
            'party_id' => $party?->id, 'customer_name' => $d['customer_name'] ?? $party?->name, 'customer_phone' => $d['customer_phone'] ?? $party?->phone,
            'customer_email' => $d['customer_email'] ?? $party?->email, 'note' => $d['note'] ?? null, 'vehicles' => $vehicles, 'source' => 'api',
        ], $actor);
    }

    public function cancel(Appointment $a, array $in, User $actor): Appointment
    {
        $d = Validator::make($in, ['reason' => ['nullable', 'string', 'max:200']])->validate();

        return app(Bookings::class)->cancel($a, $actor, $d['reason'] ?? null);
    }

    public function reschedule(Appointment $a, array $in, User $actor): Appointment
    {
        $d = Validator::make($in, ['date' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i']])->validate();

        return app(Bookings::class)->reschedule($a, $d['date'], $d['time'], $actor);
    }

    public function setStatus(Appointment $a, array $in): Appointment
    {
        $d = Validator::make($in, ['status' => ['required', Rule::in(['booked', 'arrived', 'no_show'])]])->validate();

        return app(Bookings::class)->setStatus($a, $d['status']);
    }

    private function branchId(?string $id): ?int
    {
        return filled($id) ? ((new Inventory($this->est))->branches()->where('public_id', $id)->value('id') ?? throw ApiError::notFound('branch')) : null;
    }
}
