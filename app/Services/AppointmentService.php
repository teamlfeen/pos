<?php

namespace App\Services;

use App\Models\Location;
use App\Models\Party;
use App\Models\ServiceAppointment;
use App\Models\User;
use App\Models\WorkOrder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** مواعيد مراكز الصيانة: الأوقات المتاحة حسب إعداد المركز وسعته، والحجز، والحضور الذي يفتح أمر شغل */
class AppointmentService
{
    public function __construct(private readonly WorkOrderService $orders) {}

    private static function tz(): string
    {
        return config('app.display_timezone');
    }

    /** أوقات اليوم المتاحة: ['H:i' => المتبقي] (الماضي والممتلئ لا يظهر؛ $all يُظهر كل أوقات الدوام للموظف) */
    public function slots(Location $center, string $date, bool $all = false): array
    {
        $b = $center->booking();
        $day = CarbonImmutable::parse($date, self::tz())->startOfDay();
        if (! $all && (! $b['on'] || ! in_array($day->dayOfWeek, array_map('intval', $b['days']), true))) {
            return [];
        }
        $taken = ServiceAppointment::where('location_id', $center->id)->where('status', '!=', 'cancelled')
            ->whereBetween('starts_at', [$day->timezone(config('app.timezone')), $day->endOfDay()->timezone(config('app.timezone'))])->get(['starts_at'])
            ->countBy(fn ($a) => $a->starts_at->timezone(self::tz())->format('H:i'));
        $out = [];
        $end = $day->setTimeFromTimeString($b['to']);
        for ($t = $day->setTimeFromTimeString($b['from']); $t < $end; $t = $t->addMinutes(max(10, (int) $b['slot']))) {
            $left = (int) $b['capacity'] - (int) ($taken[$t->format('H:i')] ?? 0);
            if ($all || ($left > 0 && $t->isFuture())) {
                $out[$t->format('H:i')] = $left;
            }
        }

        return $out;
    }

    /** حجز موعد: الموظف يحجز أي وقت من أوقات الدوام، والحجز العام في الأوقات المتاحة فقط */
    public function book(Location $center, array $data, ?User $user): ServiceAppointment
    {
        $at = CarbonImmutable::parse($data['date'].' '.$data['time'], self::tz());
        $digits = preg_replace('/\D/', '', (string) ($data['customer_phone'] ?? ''));
        $phone = $digits ? '0'.substr($digits, -9) : '';

        return DB::transaction(function () use ($center, $data, $user, $at, $phone) {
            Location::whereKey($center->id)->lockForUpdate()->first();
            $slots = $this->slots($center, $at->toDateString(), (bool) $user);
            if (! array_key_exists($at->format('H:i'), $slots) || (! $user && $slots[$at->format('H:i')] < 1)) {
                throw ValidationException::withMessages(['time' => __('هذا الوقت غير متاح، اختر وقتًا آخر.')]);
            }
            $estId = $center->branch->establishment_id;
            $party = ! empty($data['party_id']) ? Party::where('establishment_id', $estId)->find($data['party_id'])
                : ($phone ? Party::where('establishment_id', $estId)->where('phone', $phone)->first() : null);

            return ServiceAppointment::create([
                'establishment_id' => $estId, 'location_id' => $center->id, 'party_id' => $party?->id,
                'customer_name' => mb_substr(trim($data['customer_name'] ?? '') ?: ($party?->name ?? ''), 0, 120), 'customer_phone' => $phone,
                'item' => $data['item'] ?? null, 'note' => $data['note'] ?? null, 'starts_at' => $at->timezone(config('app.timezone')),
                'source' => $user ? 'staff' : 'online', 'user_id' => $user?->id,
            ]);
        });
    }

    /** الحضور: يُفتح أمر شغل بنوع المركز وبيانات الموعد، ويأخذ رقم دوره */
    public function arrive(ServiceAppointment $appt, User $user): WorkOrder
    {
        if ($appt->status !== 'booked') {
            throw ValidationException::withMessages(['status' => __('الموعد ليس محجوزًا.')]);
        }

        return DB::transaction(function () use ($appt, $user) {
            $center = $appt->location;
            $order = $this->orders->create([
                'branch_id' => $center->branch_id, 'location_id' => $center->id, 'party_id' => $appt->party_id,
                'customer_name' => $appt->party_id ? null : $appt->customer_name, 'customer_phone' => $appt->party_id ? null : $appt->customer_phone,
                'item' => $appt->item ?: __('يُحدد عند الاستلام'), 'problem' => $appt->note ?: __('موعد محجوز'),
            ], $user);
            $appt->update(['status' => 'arrived', 'work_order_id' => $order->id]);

            return $order;
        });
    }
}
