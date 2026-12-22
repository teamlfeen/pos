<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\AppointmentProvider;
use App\Models\BookableService;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\Location;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\PayRequest;
use App\Models\ProviderTimeOff;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\AddonFit;
use App\Support\Addons;
use App\Support\Brand;
use App\Support\DocumentNumber;
use App\Support\StoreDomain;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * حجز المواعيد (TAS-2981، إضافة appointments): الأوقات المتاحة لكل مقدم خدمة من ساعات عمله وإجازاته والفاصل والسعة،
 * والحجز حضوريًا أو عن بعد، والعربون برابط دفع (يصير عربون عميل يُخصم من فاتورته)، والإلغاء وإعادة الجدولة بسياسة المنشأة،
 * ورسالة التأكيد. التذكير قبل الموعد قاعدة «appointment» في AutoReminders.
 *
 * الموعد عن بعد: رابط ثابت لمقدم الخدمة إن وُجد (Google Meet أو Zoom أو غيرهما)، وإلا غرفة Jitsi جديدة لكل موعد
 * باسم عشوائي لا يُخمَّن، يدخلها العميل من المتصفح بلا حساب ولا تطبيق (services.video.jitsi).
 */
class Bookings
{
    /** إعداد المنشأة (establishments.settings.appointments) */
    public const DEFAULTS = [
        'public' => true,         // صفحة الحجز العامة
        'horizon' => 30,          // الحجز حتى كم يومًا قادمًا
        'lead' => 60,             // أقل مهلة قبل الموعد (دقائق)
        'step' => null,           // بداية المواعيد كل كم دقيقة، و0 = بعد كل جلسة وفاصلها، وnull = 0 للنادي و15 لغيره
        'cancel_hours' => 24,     // يلغي العميل بنفسه قبل الموعد بهذه الساعات
        'reschedule_hours' => 12, // ويعيد الجدولة قبل الموعد بهذه الساعات
        'max_reschedules' => 2,
        'pay_minutes' => 30,      // يبقى الوقت محجوزًا بانتظار الدفع
        'video' => 'jitsi',       // jitsi | link (رابط مقدم الخدمة فقط)
        'confirm_sms' => true,
        'vehicles' => null,       // الحجز بالسيارات (الورش ومراكز الصيانة): null = حسب نشاط المنشأة
        'max_vehicles' => 3,      // أكثر عدد سيارات في الحجز الواحد من صفحة الحجز
    ];

    /** أنشطة يبدأ فيها الحجز بالسيارات تلقائيًا */
    public const VEHICLE_KINDS = ['auto_repair', 'car_wash', 'tires', 'batteries', 'oils', 'motorcycles'];

    /** الحجز بالسيارات تلقائيًا: نشاط ورشة أو صيانة، أو معرض سيارات له مركز صيانة فعّال (TAS-3146) */
    public static function vehicleDefault(?Establishment $est): bool
    {
        $kinds = AddonFit::kindsOf($est);
        if (array_intersect($kinds, self::VEHICLE_KINDS)) {
            return true;
        }

        return in_array('car_dealer', $kinds, true) && Location::where('type', 'service_center')->where('is_active', true)
            ->whereHas('branch', fn ($q) => $q->where('establishment_id', $est->id))->exists();
    }

    /** 0 = المواعيد متتالية بطول الجلسة والفاصل بعدها (30 دقيقة وفاصل 15 = موعد كل 45 دقيقة) */
    public const STEPS = [0, 5, 10, 15, 20, 30, 60];

    public const PAY_MINUTES = [15, 30, 60, 120];

    public static function tz(): string
    {
        return config('app.display_timezone');
    }

    public static function settings(Establishment $est): array
    {
        $s = (array) ($est->settings['appointments'] ?? []) + self::DEFAULTS;

        return [
            'public' => (bool) $s['public'],
            'horizon' => max(1, min(180, (int) $s['horizon'])),
            'lead' => max(0, min(2880, (int) $s['lead'])),
            // النادي (طلب حسن #16): جلسات متتالية بفاصلها بدل بداية كل 15 دقيقة تتداخل فيها الجلسات
            'step' => $s['step'] === null ? (GymMemberships::club($est) ? 0 : 15) : (in_array((int) $s['step'], self::STEPS, true) ? (int) $s['step'] : 15),
            'cancel_hours' => max(0, min(168, (int) $s['cancel_hours'])),
            'reschedule_hours' => max(0, min(168, (int) $s['reschedule_hours'])),
            'max_reschedules' => max(0, min(5, (int) $s['max_reschedules'])),
            'pay_minutes' => in_array((int) $s['pay_minutes'], self::PAY_MINUTES, true) ? (int) $s['pay_minutes'] : 30,
            'video' => in_array($s['video'], ['jitsi', 'link'], true) ? $s['video'] : 'jitsi',
            'confirm_sms' => (bool) $s['confirm_sms'],
            'vehicles' => $s['vehicles'] === null ? self::vehicleDefault($est) : (bool) $s['vehicles'],
            'max_vehicles' => max(1, min(10, (int) $s['max_vehicles'])),
        ];
    }

    public static function save(Establishment $est, array $s): void
    {
        $est->forceFill(['settings' => array_merge((array) $est->settings, ['appointments' => array_intersect_key($s, self::DEFAULTS)])])->save();
    }

    /** الحجز العام متاح: الإضافة مفعّلة وصفحة الحجز غير موقوفة */
    public static function publicOn(Establishment $est): bool
    {
        return Addons::on($est, 'appointments') && self::settings($est)['public'];
    }

    /** للعرض في المتجر: الصفحة مفعّلة وفيها مقدم خدمة نشط */
    public static function listed(Establishment $est): bool
    {
        return self::publicOn($est) && AppointmentProvider::where('establishment_id', $est->id)->where('is_active', true)->exists();
    }

    /** عدد السيارات بصيغته العربية: سيارة واحدة، وسيارتان، و3–10 سيارات، و11 سيارة فأكثر */
    public static function carsLabel(int $n): string
    {
        return match (true) {
            $n === 1 => __('سيارة واحدة'), $n === 2 => __('سيارتان'), $n >= 3 && $n <= 10 => __(':n سيارات', ['n' => $n]), default => __(':n سيارة', ['n' => $n])
        };
    }

    /** عدد مرات تغيير الموعد بصيغته العربية */
    public static function timesLabel(int $n): string
    {
        return match ($n) {
            0 => __('ولا مرة'), 1 => __('مرة واحدة'), 2 => __('مرتين'), default => __(':n مرات', ['n' => $n])
        };
    }

    public static function publicUrl(Establishment $est, array $query = []): string
    {
        // النادي (TAS-3618): الحجز داخل بوابة المشتركين على fit، فيُعرف المشترك وتُحسب تغطية باقته
        $portal = GymMemberships::on($est) && GymMemberships::portal($est) ? GymMemberships::portalUrl($est) : null;
        if ($portal && ($fit = Brand::root('fit')) && str_starts_with($portal, $fit.'/')) {
            return $portal.'/book'.($query ? '?'.http_build_query($query) : '');
        }

        return StoreDomain::route('booking.show', ['establishment' => $est->public_id] + $query, true, $est);
    }

    public static function manageUrl(Appointment $a): string
    {
        // من داخل بوابة النادي (TAS-3622) تبقى صفحة الموعد على نطاقها برأس البوابة وتبويباتها، فلا ينتقل المشترك إلى نطاق اللوحة
        if (Brand::onFit() && $a->establishment && GymMemberships::on($a->establishment)) {
            return Brand::root('fit').route('booking.manage', $a->token, false);
        }

        return StoreDomain::route('booking.manage', $a->token, true, $a->establishment);
    }

    // ───────────────────────── الأوقات المتاحة ─────────────────────────

    /** مقدمو الخدمة النشطون لهذه الخدمة (في الفرع إن حُدد) ويقدمون النوع المطلوب */
    public function providers(BookableService $service, ?int $branchId = null, ?string $mode = null): Collection
    {
        return $service->providers()->where('appointment_providers.is_active', true)
            ->when($branchId, fn ($q) => $q->where('appointment_providers.branch_id', $branchId))
            ->with('branch:id,public_id,name,establishment_id')->orderBy('appointment_providers.name')->get()
            ->filter(fn (AppointmentProvider $p) => ! $mode || in_array($mode, $p->modeList(), true))->values();
    }

    /**
     * بدايات المواعيد المتاحة ['H:i', …] لمقدم الخدمة في اليوم ($date بتوقيت العرض).
     * العامة: بعد المهلة وقبل نهاية مدة الحجز. الموظف ($staff): أي وقت قادم في الدوام وما زال فيه مكان.
     * $ignore = موعد يُعاد جدولته فلا يُحسب على وقته القديم. $units = السيارات المطلوبة (كل سيارة تشغل وحدة من السعة)،
     * و$duration = مدة الموعد إن اختلفت عن مدة الخدمة (أطول خدمات سياراته).
     */
    public function slots(AppointmentProvider $p, BookableService $service, string $date, bool $staff = false, ?int $ignore = null, int $units = 1, ?int $duration = null): array
    {
        $tz = self::tz();
        $s = self::settings($p->branch?->establishment ?? Establishment::findOrFail($p->establishment_id));
        $day = CarbonImmutable::parse($date, $tz)->startOfDay();
        $now = CarbonImmutable::now($tz);
        if (! $staff && ($day->gt($now->startOfDay()->addDays($s['horizon'])))) {
            return [];
        }
        $periods = $p->periods($day->dayOfWeek);
        if (! $periods || $day->lt($now->startOfDay())) {
            return [];
        }
        $dur = $duration ?: (int) $service->duration;
        $cap = max(1, (int) $p->capacity);
        if ($units > $cap) {
            return [];
        }
        $gap = (int) $p->gap;
        $utc = config('app.timezone');
        $busy = Appointment::where('appointment_provider_id', $p->id)->whereIn('status', Appointment::BUSY)
            ->when($ignore, fn ($q) => $q->whereKeyNot($ignore))
            ->where('starts_at', '<', $day->endOfDay()->addMinutes($gap)->timezone($utc))->where('ends_at', '>', $day->subMinutes($gap)->timezone($utc))
            ->get(['starts_at', 'ends_at', 'status', 'hold_until', 'units'])
            ->reject(fn ($a) => $a->status === 'pending_payment' && $a->hold_until && $a->hold_until->isPast())
            ->map(fn ($a) => [CarbonImmutable::parse($a->starts_at)->timezone($tz), CarbonImmutable::parse($a->ends_at)->timezone($tz), max(1, (int) $a->units)]);
        $off = ProviderTimeOff::where('appointment_provider_id', $p->id)
            ->where('starts_at', '<', $day->endOfDay()->timezone($utc))->where('ends_at', '>', $day->timezone($utc))->get()
            ->map(fn ($o) => [CarbonImmutable::parse($o->starts_at)->timezone($tz), CarbonImmutable::parse($o->ends_at)->timezone($tz)]);
        $earliest = $staff ? $now : $now->addMinutes($s['lead']);
        // المتتالية (step = 0): الجلسة التالية بعد مدة الجلسة والفاصل، وبعد موعد قائم أو إجازة تبدأ عند انتهائهما
        $grid = ! $s['step'];
        $stride = $s['step'] ?: max(5, $dur + $gap);
        $out = [];
        foreach ($periods as [$from, $to]) {
            $end = $day->setTimeFromTimeString($to);
            for ($t = $day->setTimeFromTimeString($from); $t->addMinutes($dur)->lte($end); $t = $next) {
                $tEnd = $t->addMinutes($dur);
                $next = $t->addMinutes($stride);
                if ($t->lt($earliest)) {
                    continue;
                }
                if ($o = $off->first(fn ($o) => $t->lt($o[1]) && $tEnd->gt($o[0]))) {
                    $next = $grid ? $o[1] : $next;

                    continue;
                }
                $over = $busy->filter(fn ($b) => $t->lt($b[1]->addMinutes($gap)) && $b[0]->lt($tEnd->addMinutes($gap)));
                if ($over->sum(fn ($b) => $b[2]) + $units <= $cap) {
                    $out[] = $t->format('H:i');
                } elseif ($grid) {
                    $next = $over->map(fn ($b) => $b[1]->addMinutes($gap))->min(); // أول وقت يتحرر فيه مكان
                }
            }
        }

        return array_values(array_unique($out));
    }

    /** الأيام القادمة التي فيها وقت متاح لمقدم الخدمة (أو لأي مقدم) مع أوقاتها: ['Y-m-d' => ['H:i' => [provider ids]]] */
    public function calendar(Collection $providers, BookableService $service, int $days, ?int $ignore = null, int $units = 1, ?int $duration = null): array
    {
        $tz = self::tz();
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $d = CarbonImmutable::now($tz)->addDays($i)->toDateString();
            $times = [];
            foreach ($providers as $p) {
                foreach ($this->slots($p, $service, $d, false, $ignore, $units, $duration) as $t) {
                    $times[$t][] = $p->id;
                }
            }
            if ($times) {
                ksort($times);
                $out[$d] = $times;
            }
        }

        return $out;
    }

    // ───────────────────────── الحجز ─────────────────────────

    /**
     * يحجز موعدًا. $data: service، وprovider (null = أول مقدم متاح)، وmode، وdate، وtime، وcustomer_name، وcustomer_phone،
     * وcustomer_email، وnote، وparty_id، وbranch_id. الحجز العام ($user = null) بخدمة تطلب دفعًا مقدمًا ينتظر الدفع
     * إن كان في المنشأة دفع إلكتروني جاهز، وإلا يُحجز ويُدفع عند الموعد.
     * vehicles (الورش، TAS-3146): [{make, plate, service: BookableService|null, note}] — كل سيارة تشغل وحدة من السعة،
     * والمدة أطول خدماتها، والسعر مجموعها، ولا يُحجز إلا عند مقدم خدمة يقدم خدماتها كلها.
     *
     * @throws ValidationException
     */
    public function book(Establishment $est, array $data, ?User $user): Appointment
    {
        /** @var BookableService $service */
        $service = $data['service'];
        $vehicles = $this->vehicleRows($est, $data['vehicles'] ?? null, $service);
        if ($vehicles) {
            $service = $vehicles->sortByDesc(fn ($v) => (int) $v['service']->duration)->first()['service'];
        }
        $units = $vehicles ? $vehicles->count() : 1;
        $duration = $vehicles ? (int) $service->duration : null;
        $serviceIds = $vehicles ? $vehicles->pluck('service.id')->unique()->values()->all() : [$service->id];
        $mode = $data['mode'] ?? $service->modeList()[0];
        if (! in_array($mode, $service->modeList(), true)) {
            throw ValidationException::withMessages(['mode' => __('هذه الخدمة لا تُقدَّم بهذا النوع.')]);
        }
        $at = CarbonImmutable::parse($data['date'].' '.$data['time'], self::tz());
        $phone = OnlineOrderService::phone((string) ($data['customer_phone'] ?? '')) ?? '';
        $candidates = ! empty($data['provider']) ? collect([$data['provider']]) : $this->providers($service, $data['branch_id'] ?? null, $mode);
        // عضوية النادي (TAS-3615): المشترك الموثوق (اختاره الموظف، أو دخل البوابة) تُغطى خدمته المشمولة أو جلسة مدربه، فلا دفع
        $member = $user ? (! empty($data['party_id']) ? Party::where('establishment_id', $est->id)->find($data['party_id']) : null) : ($data['member'] ?? null);
        $cover = ! $vehicles ? GymMemberships::coverFor($est, $service, $member, $at) : null;
        $payNow = $user || $cover ? 0.0 : ($vehicles ? round($vehicles->sum(fn ($v) => $v['service']->payNow()), 2) : $service->payNow());
        $store = $payNow > 0 ? $this->payStore($est, $candidates->first()?->branch_id) : null;

        $appt = DB::transaction(function () use ($est, $data, $user, $service, $mode, $at, $phone, $candidates, $payNow, $store, $vehicles, $units, $duration, $serviceIds, $member, $cover) {
            $provider = null;
            foreach ($candidates as $p) {
                AppointmentProvider::whereKey($p->id)->lockForUpdate()->first();
                if (in_array($mode, $p->modeList(), true) && $p->services()->whereKey($serviceIds)->count() === count($serviceIds)
                    && in_array($at->format('H:i'), $this->slots($p, $service, $at->toDateString(), (bool) $user, null, $units, $duration), true)) {
                    $provider = $p;
                    break;
                }
            }
            if (! $provider) {
                throw ValidationException::withMessages(['time' => $units > 1 ? __('لا يتسع هذا الوقت لـ:cars، اختر وقتًا آخر.', ['cars' => self::carsLabel($units)]) : __('هذا الوقت لم يعد متاحًا، اختر وقتًا آخر.')]);
            }
            $party = $member ?? (! empty($data['party_id']) ? Party::where('establishment_id', $est->id)->find($data['party_id'])
                : ($phone ? Party::where('establishment_id', $est->id)->where('is_customer', true)->where('phone', $phone)->first() : null));
            if (GymMemberships::genderMismatch($service, $party)) {
                throw ValidationException::withMessages(['service' => $service->gender === 'female' ? __('هذه الخدمة مخصصة للنساء.') : __('هذه الخدمة مخصصة للرجال.')]);
            }
            $pending =$payNow > 0 && $store;
            $s = self::settings($est);

            $appt = Appointment::create([
                'establishment_id' => $est->id, 'branch_id' => $provider->branch_id, 'appointment_provider_id' => $provider->id, 'bookable_service_id' => $service->id,
                'party_id' => $party?->id, 'gym_membership_id' => $cover?->id, 'number' => DocumentNumber::next($est->id, null, 'appointment'),
                'customer_name' => mb_substr(trim((string) ($data['customer_name'] ?? '')) ?: (string) $party?->name, 0, 120),
                'customer_phone' => $phone ?: (string) $party?->phone, 'customer_email' => $data['customer_email'] ?? null,
                'mode' => $mode, 'units' => $units, 'starts_at' => $at->timezone(config('app.timezone')), 'ends_at' => $at->addMinutes((int) $service->duration)->timezone(config('app.timezone')),
                'vehicles' => $vehicles ? $vehicles->map(fn ($v) => ['make' => $v['make'], 'plate' => $v['plate'], 'service_id' => $v['service']->id, 'service' => $v['service']->name, 'price' => (float) $v['service']->price, 'note' => $v['note']])->all() : null,
                'status' => $pending ? 'pending_payment' : 'booked', 'source' => $data['source'] ?? ($user ? 'staff' : 'online'),
                'price' => $cover ? 0 : ($vehicles ? round($vehicles->sum(fn ($v) => (float) $v['service']->price), 2) : $service->price), 'pay_amount' => $payNow, 'hold_until' => $pending ? now()->addMinutes($s['pay_minutes']) : null,
                'meeting_url' => $mode === 'remote' ? $this->meetingUrl($est, $provider) : null,
                'token' => rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='),
                'note' => $data['note'] ?? null, 'user_id' => $user?->id,
            ]);
            if ($cover && $service->gym_cover === 'pt') {
                app(GymMemberships::class)->usePt($cover, $appt, $user);
            }

            return $appt;
        });
        if ($appt->status === 'pending_payment') {
            $this->payRequest($appt, $store);
        } else {
            $this->notify($appt, 'confirmed');
        }

        return $appt;
    }

    /**
     * سيارات الحجز بعد التنظيف: النوع إجباري، واللوحة بحروف كبيرة، والخدمة من خدمات المنشأة النشطة (وإلا خدمة الحجز).
     * null = حجز عادي بلا سيارات.
     *
     * @throws ValidationException
     */
    private function vehicleRows(Establishment $est, mixed $rows, BookableService $fallback): ?Collection
    {
        if (! is_array($rows) || ! $rows) {
            return null;
        }
        $max = 10; // حد صفحة الحجز العامة max_vehicles يُتحقق منه في BookingController
        $out = collect(array_values($rows))->take($max + 1)->map(function ($v, $i) use ($est, $fallback) {
            $v = is_array($v) ? $v : [];
            $make = mb_substr(trim((string) ($v['make'] ?? '')), 0, 80);
            if ($make === '') {
                throw ValidationException::withMessages(["vehicles.$i.make" => __('اكتب نوع السيارة :n.', ['n' => $i + 1])]);
            }
            $svc = $v['service'] ?? null;
            if (! $svc instanceof BookableService || $svc->establishment_id !== $est->id || ! $svc->is_active) {
                $svc = $fallback;
            }

            return ['make' => $make, 'plate' => mb_strtoupper(mb_substr(trim((string) ($v['plate'] ?? '')), 0, 20)) ?: null,
                'service' => $svc, 'note' => mb_substr(trim((string) ($v['note'] ?? '')), 0, 200) ?: null];
        });
        if ($out->count() > $max) {
            throw ValidationException::withMessages(['vehicles' => __('أكثر عدد سيارات في الحجز الواحد :n.', ['n' => $max])]);
        }

        return $out;
    }

    /**
     * استلام سيارات الموعد في الورشة: أمر شغل لكل سيارة (النوع واللوحة والخدمة المطلوبة) في مركز صيانة السيارات بالفرع إن وُجد،
     * والموعد «حضر». الموعد بلا سيارات يفتح أمرًا واحدًا باسم الخدمة.
     *
     * @return Collection<int, WorkOrder>
     *
     * @throws ValidationException
     */
    public function receive(Appointment $a, User $user): Collection
    {
        if (! in_array($a->status, ['booked', 'arrived'], true) || $a->workOrders()->exists()) {
            throw ValidationException::withMessages(['status' => __('لا يمكن استلام هذا الموعد.')]);
        }
        $center = Location::where('branch_id', $a->branch_id)->where('type', 'service_center')->where('is_active', true)
            ->orderByRaw("CASE WHEN service_kind = 'vehicle' THEN 0 ELSE 1 END")->orderBy('id')->first();
        $rows = $a->vehicles ?: [['make' => null, 'plate' => null, 'service' => $a->service?->name, 'note' => null]];

        return DB::transaction(function () use ($a, $user, $center, $rows) {
            $orders = collect($rows)->map(fn ($v) => tap(app(WorkOrderService::class)->create([
                'branch_id' => $a->branch_id, 'location_id' => $center?->id, 'kind' => 'vehicle', 'party_id' => $a->party_id,
                'customer_name' => $a->customer_name, 'customer_phone' => $a->customer_phone,
                'item' => $v['make'] ?: __('يُحدد عند الاستلام'), 'identifier' => $v['plate'] ?? null,
                'problem' => trim(($v['service'] ?? '').($v['note'] ?? null ? ' — '.$v['note'] : '').($a->note ? "\n".$a->note : '')) ?: __('موعد محجوز'),
                'notes' => __('من الموعد :n', ['n' => $a->number]),
            ], $user), fn ($o) => $o->forceFill(['appointment_id' => $a->id])->save()));
            $a->update(['status' => 'arrived']);

            return $orders;
        });
    }

    /** رابط الاجتماع: رابط مقدم الخدمة الثابت، وإلا غرفة Jitsi جديدة (إن لم توقفها المنشأة) */
    public function meetingUrl(Establishment $est, AppointmentProvider $p): ?string
    {
        if ($p->meeting_link) {
            return $p->meeting_link;
        }
        if (self::settings($est)['video'] !== 'jitsi') {
            return null;
        }
        $base = rtrim((string) config('services.video.jitsi', 'https://meet.jit.si'), '/');

        return $base.'/Lfeen'.Str::random(24);
    }

    // ───────────────────────── الدفع المقدم ─────────────────────────

    /** المتجر الذي يمر عبره العربون: متجر الفرع أولًا، بطريقة دفع إلكترونية جاهزة */
    public function payStore(Establishment $est, ?int $branchId = null): ?OnlineStore
    {
        $links = app(PosPayLinks::class);

        return OnlineStore::where('establishment_id', $est->id)
            ->orderByRaw('CASE WHEN branch_id = ? THEN 0 ELSE 1 END', [(int) $branchId])->orderByDesc('is_active')->orderBy('id')->get()
            ->first(fn (OnlineStore $s) => $links->available($s) !== []);
    }

    /** رابط دفع العربون (صفحة /lp/{token} الموحّدة) بكل الطرق الجاهزة في المتجر */
    public function payRequest(Appointment $a, ?OnlineStore $store = null): PayRequest
    {
        $a->loadMissing('establishment', 'service', 'provider', 'branch');
        $store ??= $this->payStore($a->establishment, $a->branch_id) ?? throw ValidationException::withMessages(['payment' => __('الدفع الإلكتروني غير متاح الآن.')]);
        PayRequest::where('appointment_id', $a->id)->where('status', 'open')->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        $est = $a->establishment;
        $at = $a->starts_at->copy()->timezone(self::tz());

        return PayRequest::create([
            'establishment_id' => $est->id, 'online_store_id' => $store->id, 'appointment_id' => $a->id, 'party_id' => $a->party_id,
            'token' => rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='), 'source' => 'customer',
            'sender_name' => Str::limit(trim(($est->brand_name ?: $est->name).($a->branch?->name ? ' – '.$a->branch->name : '')), 120, ''),
            'methods' => array_column(app(PosPayLinks::class)->available($store), 'key'), 'phone' => $a->customer_phone,
            'amount' => $a->pay_amount, 'status' => 'open', 'expires_at' => $a->hold_until ?? now()->addMinutes(self::settings($est)['pay_minutes']),
            'sale' => ['reference' => $a->number, 'vat' => 0, 'lines' => [[
                'name' => $a->service->name.' — '.$a->provider->name.' ('.$at->format('Y-m-d H:i').')', 'sku' => $a->number,
                'quantity' => 1, 'price' => (float) $a->pay_amount, 'line_total' => (float) $a->pay_amount,
            ]]],
        ]);
    }

    public static function openPayRequest(Appointment $a): ?PayRequest
    {
        return PayRequest::where('appointment_id', $a->id)->where('status', 'open')->where('expires_at', '>', now())->latest('id')->first();
    }

    /**
     * دفعة مؤكدة على رابط الموعد (من StorePayments::apply داخل معاملته): عربون عميل في حساب مدفوعات المتجر،
     * والموعد محجوز. false = لم يعد الموعد ينتظر الدفع (أُلغي أو انتهت مهلته وحُجز وقته لغيره)، فتُسترد الدفعة.
     */
    public function paid(PayRequest $req, OnlinePayment $p): bool
    {
        $a = Appointment::with('establishment', 'branch', 'service')->whereKey($req->appointment_id)->lockForUpdate()->first();
        if (! $a || ! in_array($a->status, ['pending_payment', 'booked'], true) || (float) $a->paid > 0 || $req->status !== 'open'
            || abs((float) $p->amount - (float) $a->pay_amount) > 0.005) {
            return false;
        }
        if ($a->status === 'pending_payment' && $a->hold_until?->isPast()) {
            // انتهت المهلة: يُقبل ما دام الوقت ما زال متاحًا
            $p2 = $a->provider()->first();
            if (! $p2 || ! in_array($a->starts_at->copy()->timezone(self::tz())->format('H:i'), $this->slots($p2, $a->service, $a->starts_at->copy()->timezone(self::tz())->toDateString(), true, $a->id), true)) {
                return false;
            }
        }
        $est = $a->establishment;
        $register = CashRegister::where('branch_id', $a->branch_id)->where('is_active', true)->orderBy('id')->first()
            ?? CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est->id))->where('is_active', true)->orderBy('id')->first();
        $user = User::where('establishment_id', $est->id)->where('role', 'owner')->orderBy('id')->first();
        if (! $register || ! $user) {
            Log::warning('Appointment deposit: no register or owner', ['appointment' => $a->id]);

            return false;
        }
        $party = $a->party_id ? Party::find($a->party_id) : null;
        $party ??= Party::create(['establishment_id' => $est->id, 'kind' => 'individual', 'is_customer' => true, 'name' => $a->customer_name, 'phone' => $a->customer_phone, 'notes' => 'من حجز المواعيد']);
        $deposit = app(PrepaymentService::class)->receiveDeposit($register, [
            'party_id' => $party->id, 'amount' => (float) $p->amount, 'method' => 'transfer', 'financial_account_id' => StorePayments::account($p)->id,
            'reference' => Str::limit(StorePayments::label($p).' '.$p->merchant_reference, 100, ''), 'purpose' => __('موعد :n', ['n' => $a->number]),
        ], $user);
        $a->update(['status' => 'booked', 'paid' => $p->amount, 'party_id' => $party->id, 'customer_deposit_id' => $deposit->id, 'hold_until' => null]);
        $req->update(['status' => 'paid', 'paid_at' => now(), 'party_id' => $party->id]);
        DB::afterCommit(fn () => $this->notify($a->fresh(), 'confirmed'));

        return true;
    }

    // ───────────────────────── الإلغاء وإعادة الجدولة والحالات ─────────────────────────

    /** يستطيع العميل الإلغاء بنفسه: الموعد مفتوح وقبل مهلة الإلغاء */
    public function canCancel(Appointment $a): bool
    {
        return $a->isOpen() && ($a->status === 'pending_payment' || now()->addHours(self::settings($a->establishment)['cancel_hours'])->lte($a->starts_at));
    }

    public function canReschedule(Appointment $a): bool
    {
        $s = self::settings($a->establishment);

        return $a->status === 'booked' && $a->reschedules < $s['max_reschedules'] && now()->addHours($s['reschedule_hours'])->lte($a->starts_at);
    }

    /** إلغاء: العربون المدفوع يبقى رصيدًا للعميل يُخصم من زيارته القادمة أو يرده المتجر من شاشة العربون */
    public function cancel(Appointment $a, ?User $by, ?string $reason = null): Appointment
    {
        if (! $a->isOpen()) {
            throw ValidationException::withMessages(['status' => __('لا يمكن إلغاء هذا الموعد.')]);
        }
        if (! $by && ! $this->canCancel($a)) {
            throw ValidationException::withMessages(['status' => __('مضى وقت الإلغاء المسموح. تواصل مع المنشأة.')]);
        }
        $a->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => $reason ? mb_substr($reason, 0, 200) : ($by ? null : __('ألغاه العميل')), 'hold_until' => null]);
        if ($a->gym_membership_id && $a->service?->gym_cover === 'pt') {
            app(GymMemberships::class)->returnPt($a, $by);
        }
        foreach (PayRequest::where('appointment_id', $a->id)->where('status', 'open')->get() as $req) {
            app(PosPayLinks::class)->cancel($req);
        }
        $this->notify($a, 'cancelled');

        return $a;
    }

    /** إعادة الجدولة عند مقدم الخدمة نفسه. الموظف بلا حد ولا مهلة */
    public function reschedule(Appointment $a, string $date, string $time, ?User $by): Appointment
    {
        if (! $by && ! $this->canReschedule($a)) {
            throw ValidationException::withMessages(['time' => __('لا يمكن تغيير موعد هذا الحجز الآن. تواصل مع المنشأة.')]);
        }
        if (! $a->isOpen()) {
            throw ValidationException::withMessages(['time' => __('لا يمكن تغيير هذا الموعد.')]);
        }
        $at = CarbonImmutable::parse($date.' '.$time, self::tz());
        DB::transaction(function () use ($a, $at, $by) {
            $p = AppointmentProvider::whereKey($a->appointment_provider_id)->lockForUpdate()->first();
            $minutes = (int) round($a->starts_at->diffInMinutes($a->ends_at));
            if (! in_array($at->format('H:i'), $this->slots($p, $a->service, $at->toDateString(), (bool) $by, $a->id, max(1, (int) $a->units), $minutes), true)) {
                throw ValidationException::withMessages(['time' => __('هذا الوقت لم يعد متاحًا، اختر وقتًا آخر.')]);
            }
            $a->update(['starts_at' => $at->timezone(config('app.timezone')), 'ends_at' => $at->addMinutes($minutes)->timezone(config('app.timezone')),
                'reschedules' => $a->reschedules + ($by ? 0 : 1)]);
            DB::table('customer_reminders')->where('rule', 'appointment')->where('subject_id', $a->id)->delete(); // يُذكَّر بالموعد الجديد
        });
        $this->notify($a->fresh(), 'rescheduled');

        return $a;
    }

    /** حالة الموظف: حضر، أو لم يحضر، أو إرجاعه محجوزًا (الإلغاء من cancel) */
    public function setStatus(Appointment $a, string $status): Appointment
    {
        if (! in_array($status, ['booked', 'arrived', 'no_show'], true) || in_array($a->status, ['cancelled', 'pending_payment'], true)) {
            throw ValidationException::withMessages(['status' => __('لا يمكن تغيير حالة هذا الموعد.')]);
        }
        $a->update(['status' => $status]);

        return $a;
    }

    /** يحرر أوقات المواعيد التي انتهت مهلة دفعها (ملغاة بلا دفع). يرجع عددها */
    public function expireUnpaid(): int
    {
        $n = 0;
        Appointment::where('status', 'pending_payment')->where('hold_until', '<', now()->subMinutes(5))->orderBy('id')->limit(500)->get()
            ->each(function (Appointment $a) use (&$n) {
                // دفعة قيد التأكيد تُبقيه حتى تُحسم (وتصل إلى paid، أو تُسترد إن لم يعد الوقت متاحًا)
                foreach (PayRequest::where('appointment_id', $a->id)->where('status', 'open')->get() as $req) {
                    if (OnlinePayment::where('pay_request_id', $req->id)->whereIn('status', ['initiated', 'pending'])->where('created_at', '>', now()->subHour())->exists()
                        || ! app(PosPayLinks::class)->cancel($req)) {
                        return;
                    }
                    $req->status === 'open' && $req->update(['status' => 'cancelled', 'cancelled_at' => now()]);
                }
                $a->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => __('لم يكتمل الدفع'), 'hold_until' => null]);
                $n++;
            });

        return $n;
    }

    // ───────────────────────── الرسائل ─────────────────────────

    /** رسالة نصية للعميل: تأكيد الحجز، أو تغيير موعده، أو إلغاؤه، برابط صفحة موعده */
    public function notify(Appointment $a, string $event): void
    {
        $a->loadMissing('establishment', 'service', 'provider', 'branch');
        if (! self::settings($a->establishment)['confirm_sms'] || ! $a->customer_phone) {
            return;
        }
        try {
            Outbox::send($a->establishment, $a->customer_phone, self::text($a, $event), 'appointment');
        } catch (\Throwable $e) {
            Log::warning('Appointment message failed', ['appointment' => $a->id, 'error' => $e->getMessage()]);
        }
    }

    public static function text(Appointment $a, string $event): string
    {
        $at = $a->starts_at->copy()->timezone(self::tz());
        $cars = collect($a->vehicles ?? []);
        $service = $cars->isEmpty() ? $a->service->name : $cars->pluck('service')->unique()->join('، ').($cars->count() > 1 ? ' — '.self::carsLabel($cars->count()) : ' — '.$cars->first()['make']);
        $args = ['store' => $a->establishment->brand_name ?: $a->establishment->name, 'service' => $service, 'provider' => $a->provider->name,
            'date' => $at->format('Y-m-d'), 'time' => $at->format('H:i'), 'link' => self::manageUrl($a)];

        $default = match ($event) {
            'cancelled' => __('ألغي موعدك في :store (:service) يوم :date الساعة :time. التفاصيل: :link', $args),
            'rescheduled' => __('تغيّر موعدك في :store: :service مع :provider يوم :date الساعة :time. التفاصيل: :link', $args),
            'reminder' => $a->mode === 'remote'
                ? __('تذكير من :store: موعدك عن بعد (:service مع :provider) يوم :date الساعة :time. ادخل من الرابط: :link', $args)
                : __('تذكير من :store: موعدك (:service مع :provider) يوم :date الساعة :time. التفاصيل: :link', $args),
            default => $a->mode === 'remote'
                ? __('حُجز موعدك عن بعد في :store: :service مع :provider يوم :date الساعة :time. رابط الدخول والتفاصيل: :link', $args)
                : __('حُجز موعدك في :store: :service مع :provider يوم :date الساعة :time. التفاصيل: :link', $args),
        };
        $kind = ['cancelled' => 'appointment_cancelled', 'rescheduled' => 'appointment_rescheduled', 'reminder' => 'appointment_reminder'][$event] ?? 'appointment_booked';

        return \App\Support\MessageTexts::apply($a->establishment, $kind, $default, $args);
    }

    /** ملف تقويم (ics) للموعد: يضيفه العميل إلى تقويم جواله */
    public static function ics(Appointment $a): string
    {
        $a->loadMissing('establishment', 'service', 'provider', 'branch');
        $f = fn ($d) => $d->copy()->utc()->format('Ymd\THis\Z');
        $esc = fn (string $s) => str_replace(['\\', ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], $s);
        $loc = $a->mode === 'remote' ? (string) $a->meeting_url : trim(($a->establishment->brand_name ?: $a->establishment->name).' — '.$a->branch?->name, ' —');

        return implode("\r\n", [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Lfeen POS//Appointments//AR', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'BEGIN:VEVENT',
            'UID:'.$a->public_id.'@sabeel', 'DTSTAMP:'.$f(now()), 'DTSTART:'.$f($a->starts_at), 'DTEND:'.$f($a->ends_at),
            'SUMMARY:'.$esc($a->service->name.' — '.$a->provider->name), 'LOCATION:'.$esc($loc),
            'DESCRIPTION:'.$esc(self::manageUrl($a)), 'URL:'.self::manageUrl($a), 'END:VEVENT', 'END:VCALENDAR', '',
        ]);
    }
}
