<?php

namespace App\Courier;

use App\Models\LockerCompartment;
use App\Models\LockerEvent;
use App\Models\ServicePoint;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Outbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * الخزائن الذكية (TAS-3370، المرحلة 5): إيداع الشحنة في أصغر خانة تتسع لقطعها مكدسة (والمبرد في خانة مبردة) برمز فتح من 6 أرقام،
 * واستلام المستلم بالرمز أو QR على جهاز الخزانة (5 محاولات خطأ تقفلها 15 دقيقة)، ومدة الحفظ بتذكير قبلها بيوم وتمديد واحد،
 * ثم الإرجاع والسحب، والفتح اليدوي بسبب، وتحويل شحنة الباب المتعذّرة إلى خزانة. جهاز الخزانة يفتح ما في open_requested_at.
 */
final class Lockers
{
    public const PIN_ATTEMPTS = 5;

    public const LOCK_SECONDS = 900;

    /** أبعاد القطع مكدسة: أكبر طول، وأكبر عرض، ومجموع الارتفاعات (كل قطعة مرتبة تنازليًا). null إن لم تُعرف أبعاد أي قطعة */
    public static function stack(iterable $pieces): ?array
    {
        $l = $w = $h = 0.0;
        $known = false;
        foreach ($pieces as $p) {
            $dims = array_map('floatval', [$p['length'] ?? 0, $p['width'] ?? 0, $p['height'] ?? 0]);
            if (! array_filter($dims)) {
                continue;
            }
            $known = true;
            rsort($dims);
            [$l, $w, $h] = [max($l, $dims[0]), max($w, $dims[1]), $h + $dims[2]];
        }

        return $known ? [$l, $w, $h] : null;
    }

    /** أصغر خانة فارغة (أو محجوزة للشحنة نفسها) تتسع للشحنة في الخزانة، والمبرد في خانة مبردة */
    public static function compartmentFor(ServicePoint $locker, Shipment $s): ?LockerCompartment
    {
        $dims = self::stack($s->pieces()->get(['length', 'width', 'height'])->toArray());
        $order = array_flip(array_keys(LockerCompartment::SIZES));

        return $locker->compartments()->where(fn ($q) => $q->where('status', 'free')->orWhere(fn ($q) => $q->where('status', 'reserved')->where('shipment_id', $s->id)))
            ->when($s->type?->isTemperatureControlled(), fn ($q) => $q->where('is_cold', true))->get()
            ->filter(fn (LockerCompartment $c) => ! $dims || LockerCompartment::fits($c->size, $dims))
            ->sort(function (LockerCompartment $a, LockerCompartment $b) use ($s, $order) {
                $key = fn (LockerCompartment $c) => [$c->shipment_id === $s->id ? 0 : 1, $order[$c->size] ?? 9, (int) $c->is_cold, strlen($c->code), $c->code];

                return $key($a) <=> $key($b);
            })->first();
    }

    /**
     * يودع الشحنة في خانة: تصير «جاهزة للاستلام» في الخزانة، ويصل المستلمَ رمز الفتح ومدة الحفظ، ويُطلب من الجهاز فتح الخانة.
     */
    public static function deposit(Shipment $s, ServicePoint $locker, ?User $user = null): LockerCompartment
    {
        if ($locker->type !== 'locker' || $s->destination_point_id !== $locker->id) {
            throw ValidationException::withMessages(['code' => __('الشحنة :number ليست لخزانة «:point».', ['number' => $s->number, 'point' => $locker->displayName()])]);
        }
        if ($s->status === 'created') {
            Shipments::advance($s, 'picked_up', $locker, $user);
        }
        if (! in_array('ready_for_pickup', Shipments::next($s), true)) {
            throw ValidationException::withMessages(['code' => __('لا يمكن إيداع الشحنة :number وهي «:status».', ['number' => $s->number, 'status' => $s->statusLabel()])]);
        }
        $c = self::compartmentFor($locker, $s);
        if (! $c) {
            throw ValidationException::withMessages(['code' => __('لا خانة فارغة في «:point» تتسع للشحنة :number.', ['point' => $locker->displayName(), 'number' => $s->number])]);
        }

        DB::transaction(function () use ($s, $c, $locker, $user) {
            $c->forceFill(['status' => 'occupied', 'shipment_id' => $s->id, 'open_requested_at' => now()])->save();
            $s->forceFill(['locker_compartment_id' => $c->id, 'hold_until' => now()->addDays(max(1, $locker->hold_days ?: 3)), 'hold_extended' => false, 'reminded_at' => null,
                'delivery_code' => self::newPin()])->save();
            Shipments::advance($s, 'ready_for_pickup', $locker, $user, __('في الخانة :code', ['code' => $c->code]));
            self::log($locker, 'deposit', $user ? 'staff' : 'device', $c, $s, $user);
        });

        return $c->refresh();
    }

    /**
     * استلام المستلم على جهاز الخزانة: رمز الفتح، أو QR (token.code). يرجع الخانة التي يفتحها الجهاز.
     */
    public static function pickup(ServicePoint $locker, string $input): LockerCompartment
    {
        $key = 'locker-pin:'.$locker->id;
        if (RateLimiter::tooManyAttempts($key, self::PIN_ATTEMPTS)) {
            throw ValidationException::withMessages(['pin' => __('أُدخل رمز خطأ عدة مرات. حاول بعد :minutes دقيقة.', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)])])->status(429);
        }
        $input = trim($input);
        [$token, $pin] = str_contains($input, '.') ? explode('.', $input, 2) : [null, $input];
        $s = Shipment::query()->where(['destination_point_id' => $locker->id, 'status' => 'ready_for_pickup'])->whereNotNull('locker_compartment_id')
            ->when($token, fn ($q) => $q->where('token', $token))->where('delivery_code', preg_replace('/\D/', '', $pin))->first();
        if (! $s) {
            RateLimiter::hit($key, self::LOCK_SECONDS);
            self::log($locker, 'wrong_pin', 'customer');
            throw ValidationException::withMessages(['pin' => __('الرمز غير صحيح.')]);
        }
        RateLimiter::clear($key);
        $c = $s->compartment;

        DB::transaction(function () use ($s, $c, $locker) {
            $s->forceFill(['pod' => ['by' => 'locker', 'code_ok' => true, 'compartment' => $c->code], 'locker_compartment_id' => null])->save();
            Shipments::advance($s, 'delivered', $locker, null, __('من الخانة :code', ['code' => $c->code]));
            $c->forceFill(['status' => 'free', 'shipment_id' => null, 'open_requested_at' => null])->save();
            self::log($locker, 'pickup', 'customer', $c, $s);
        });

        return $c;
    }

    /** تمديد الحفظ يومًا واحدًا، مرة واحدة، بطلب المستلم من صفحة التتبع */
    public static function extend(Shipment $s): Shipment
    {
        if (! self::canExtend($s)) {
            throw ValidationException::withMessages(['hold' => __('لا يمكن تمديد حفظ هذه الشحنة.')]);
        }
        $s->forceFill(['hold_until' => $s->hold_until->addDay(), 'hold_extended' => true, 'reminded_at' => null])->save();
        self::log($s->destination, 'extend', 'customer', $s->compartment, $s);

        return $s;
    }

    public static function canExtend(Shipment $s): bool
    {
        return $s->status === 'ready_for_pickup' && $s->locker_compartment_id && $s->hold_until && ! $s->hold_extended && $s->hold_until->isFuture();
    }

    /**
     * يعمل كل ساعة: يذكّر المستلم قبل انتهاء الحفظ بيوم، ويحوّل ما انتهت مدته إلى «قيد الإرجاع» (تبقى في الخانة حتى سحبها).
     *
     * @return array{reminded: int, expired: int}
     */
    public static function expire(): array
    {
        $reminded = $expired = 0;
        $due = Shipment::query()->where('status', 'ready_for_pickup')->whereNotNull('locker_compartment_id')->whereNotNull('hold_until')->with(['establishment', 'destination'])->get();
        foreach ($due as $s) {
            if ($s->hold_until->isPast()) {
                Shipments::advance($s, 'returning', $s->destination, null, __('انتهت مدة الحفظ في الخزانة'));
                self::log($s->destination, 'expire', 'device', $s->compartment, $s);
                $expired++;
            } elseif (! $s->reminded_at && $s->hold_until->lte(now()->addDay())) {
                if (Outbox::canSend($s->establishment_id, 'shipment_status')) {
                    Outbox::send($s->establishment_id, $s->receiver_phone, __('تذكير: شحنتك :number في «:point» حتى :date. رمز الفتح: :code. التتبع: :url', [
                        'number' => $s->number, 'point' => $s->destination?->displayName(), 'date' => $s->hold_until->timezone(config('app.display_timezone'))->format('Y-m-d H:i'),
                        'code' => $s->delivery_code, 'url' => $s->trackUrl()]), 'shipment_status');
                }
                $s->forceFill(['reminded_at' => now()])->save();
                $reminded++;
            }
        }

        return ['reminded' => $reminded, 'expired' => $expired];
    }

    /** سحب شحنة من خانتها (انتهت مدتها أو قيد الإرجاع): يفتح الجهاز الخانة وتُحرَّر */
    public static function collect(LockerCompartment $c, ?User $user = null): Shipment
    {
        $s = $c->shipment;
        if (! $s || $s->status !== 'returning') {
            throw ValidationException::withMessages(['compartment' => __('لا شحنة للسحب في الخانة :code.', ['code' => $c->code])]);
        }
        DB::transaction(function () use ($s, $c, $user) {
            $s->forceFill(['locker_compartment_id' => null])->save();
            $c->forceFill(['status' => 'free', 'shipment_id' => null, 'open_requested_at' => now()])->save();
            self::log($c->point, 'collect', 'staff', $c, $s, $user);
        });

        return $s;
    }

    /** فتح يدوي بسبب (صيانة، أو شكوى مستلم…): يُسجَّل ولا يغيّر حالة الخانة */
    public static function open(LockerCompartment $c, string $reason, ?User $user = null): void
    {
        $c->forceFill(['open_requested_at' => now()])->save();
        self::log($c->point, 'open', 'staff', $c, $c->shipment, $user, $reason);
    }

    /** خزائن التحويل المتاحة لشحنة باب تعذّر تسليمها: فعّالة تقبل الاستلام في مدينة المستلم، ونوعها مسموح، وفيها خانة تتسع، وبلا تحصيل */
    public static function redirectOptions(Shipment $s)
    {
        if ($s->status !== 'failed' || $s->method !== 'door' || $s->cod_amount > 0 || ! $s->type?->allows('locker')) {
            return collect();
        }

        return ServicePoint::query()->where(['establishment_id' => $s->establishment_id, 'type' => 'locker', 'is_active' => true, 'city' => $s->receiver_city])
            ->orderBy('name')->get()->filter(fn (ServicePoint $p) => $p->offers('pickup') && self::compartmentFor($p, $s))->values();
    }

    /** المستلم يحوّل شحنة الباب المتعذّرة إلى خزانة: تعود مع المندوب ثم تُرسل إلى الخزانة وتُودع */
    public static function redirect(Shipment $s, ServicePoint $locker): Shipment
    {
        if (! self::redirectOptions($s)->contains('id', $locker->id)) {
            throw ValidationException::withMessages(['point' => __('اختر خزانة متاحة لهذه الشحنة.')]);
        }
        $s->forceFill(['method' => 'locker', 'destination_point_id' => $locker->id, 'delivery_code' => null])->save();
        $s->events()->create(['status' => $s->status, 'service_point_id' => $locker->id, 'note' => __('اختار المستلم الاستلام من «:point»', ['point' => $locker->displayName()])]);

        return $s;
    }

    /** توكن جديد لجهاز الخزانة (يُعرض مرة واحدة، ويُحفظ بصمته فقط) */
    public static function issueDeviceToken(ServicePoint $locker, ?User $user = null): string
    {
        $plain = 'lk_'.Str::random(40);
        $locker->forceFill(['device_token' => hash('sha256', $plain)])->save();
        self::log($locker, 'device', 'staff', null, null, $user);

        return $plain;
    }

    public static function device(?string $token): ?ServicePoint
    {
        return $token ? ServicePoint::query()->where(['device_token' => hash('sha256', $token), 'type' => 'locker', 'is_active' => true])->first() : null;
    }

    /** رمز فتح من 6 أرقام، لا يتكرر بين الشحنات الجاهزة في الخزائن */
    private static function newPin(): string
    {
        do {
            $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while (Shipment::query()->where(['status' => 'ready_for_pickup', 'delivery_code' => $pin])->whereNotNull('locker_compartment_id')->exists());

        return $pin;
    }

    private static function log(?ServicePoint $locker, string $kind, string $actor, ?LockerCompartment $c = null, ?Shipment $s = null, ?User $user = null, ?string $note = null): void
    {
        if ($locker) {
            LockerEvent::create(['service_point_id' => $locker->id, 'compartment_id' => $c?->id, 'shipment_id' => $s?->id, 'kind' => $kind, 'actor' => $actor,
                'user_id' => $user?->id, 'note' => $note]);
        }
    }
}
