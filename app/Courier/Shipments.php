<?php

namespace App\Courier;

use App\Models\Establishment;
use App\Models\LockerCompartment;
use App\Models\ServicePoint;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\ShipmentType;
use App\Models\User;
use App\Services\Outbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * الشحنات لدى شركة الشحن والتوصيل (TAS-3370، المرحلة 2): الإنشاء (التحقق من إعداد النوع وطريقة التسليم والعنوان الوطني،
 * والوزن الحجمي، والسعر من قائمة الأسعار)، والانتقال بين الحالات بسجل، ورسائل الحالة للمستلم برابط التتبع.
 */
final class Shipments
{
    /** قاسم الوزن الحجمي (سم³ لكل كجم)، المعتمد لدى شركات الشحن البري والسريع */
    public const VOLUMETRIC_DIVISOR = 5000;

    /** الانتقالات المسموحة من كل حالة (قبل تصفيتها بطريقة التسليم) */
    public const NEXT = [
        'created' => ['picked_up', 'at_hub', 'cancelled'],
        'picked_up' => ['at_hub', 'in_transit', 'out_for_delivery', 'ready_for_pickup'],
        'at_hub' => ['in_transit', 'out_for_delivery', 'ready_for_pickup', 'returning'],
        'in_transit' => ['at_hub', 'out_for_delivery', 'ready_for_pickup'],
        'out_for_delivery' => ['delivered', 'failed'],
        'ready_for_pickup' => ['delivered', 'returning'],
        'failed' => ['out_for_delivery', 'at_hub', 'ready_for_pickup', 'returning'],
        'returning' => ['returned'],
    ];

    /** الحالات التي تصل المستلمَ برسالة */
    public const NOTIFY = ['created', 'out_for_delivery', 'ready_for_pickup', 'delivered', 'failed'];

    /** الحالات التي يصل فيها المستلمَ رمز التسليم */
    public const CODE_STATUSES = ['out_for_delivery', 'ready_for_pickup'];

    /** نوع نقطة الوجهة لكل طريقة تسليم غير الباب */
    public const METHOD_POINT = ['point' => 'point', 'locker' => 'locker', 'branch' => 'branch'];

    /** الحالات التالية المتاحة للشحنة: التوصيل للباب لا يمر بـ«جاهزة للاستلام»، والاستلام من نقطة لا يخرج للتوصيل */
    public static function next(Shipment $s): array
    {
        return array_values(array_filter(self::NEXT[$s->status] ?? [], fn ($st) => match ($st) {
            'ready_for_pickup' => $s->method !== 'door',
            'out_for_delivery' => $s->method === 'door',
            default => true,
        }));
    }

    /**
     * ينشئ الشحنة بقطعها، ويرجعها بعد إرسال رسالة الإنشاء للمستلم.
     *
     * @param  array  $d  الحقول بعد التحقق الأولي في الكونترولر، وpieces = [[weight, length, width, height, description]…]
     */
    public static function create(Establishment $est, array $d, ?User $user = null): Shipment
    {
        $type = ShipmentType::query()->where(['establishment_id' => $est->id, 'is_active' => true])->find($d['shipment_type_id'] ?? null);
        if (! $type) {
            throw ValidationException::withMessages(['shipment_type_id' => __('اختر نوع شحن فعّالًا.')]);
        }
        $cfg = $type->config();
        $method = $d['method'] ?? 'door';
        if (! $type->allows($method)) {
            throw ValidationException::withMessages(['method' => __('طريقة التسليم «:method» غير مسموحة لنوع «:type».', ['method' => __(ShipmentType::METHODS[$method] ?? $method), 'type' => $type->displayName()])]);
        }

        // العنوان الوطني للمستلم إلزامي في التوصيل إلى العنوان (تنظيم الهيئة العامة للنقل من 1/1/2026)
        $na = self::nationalAddress($d['receiver_national_address'] ?? null);
        if ($method === 'door' && ! $na) {
            throw ValidationException::withMessages(['receiver_national_address' => __('العنوان الوطني المختصر للمستلم إلزامي في التوصيل إلى العنوان (مثل RRRD2929).')]);
        }

        $pieces = array_values(array_filter($d['pieces'] ?? [], fn ($p) => (float) ($p['weight'] ?? 0) > 0));
        if (! $pieces) {
            throw ValidationException::withMessages(['pieces' => __('أضف قطعة واحدة على الأقل بوزنها.')]);
        }
        if (count($pieces) > 50) {
            throw ValidationException::withMessages(['pieces' => __('الحد 50 قطعة في الشحنة الواحدة.')]);
        }
        $maxDims = $cfg['max_dims'] ?? null;
        $volumetric = 0.0;
        foreach ($pieces as $i => $p) {
            $n = $i + 1;
            if (isset($cfg['max_weight']) && (float) $p['weight'] > (float) $cfg['max_weight']) {
                throw ValidationException::withMessages(['pieces' => __('القطعة :n أثقل من حد نوع «:type» (:max كجم).', ['n' => $n, 'type' => $type->displayName(), 'max' => $cfg['max_weight']])]);
            }
            $dims = self::dims($p);
            if ($dims && $maxDims && ! self::fits($dims, $maxDims)) {
                throw ValidationException::withMessages(['pieces' => __('أبعاد القطعة :n أكبر من حد نوع «:type» (:dims سم).', ['n' => $n, 'type' => $type->displayName(), 'dims' => implode('×', $maxDims)])]);
            }
            if ($dims) {
                $volumetric += $dims[0] * $dims[1] * $dims[2] / self::VOLUMETRIC_DIVISOR;
            }
        }

        $cod = round(max(0, (float) ($d['cod_amount'] ?? 0)), 2);
        if ($cod > 0 && empty($cfg['cod'])) {
            throw ValidationException::withMessages(['cod_amount' => __('الدفع عند الاستلام غير متاح لنوع «:type».', ['type' => $type->displayName()])]);
        }

        // شروط الفئة: شهادة بيطرية للحيوانات، والحرارة المطلوبة للمبرد والمجمد تُحفظ مع الشحنة
        $extra = [];
        if (! empty($cfg['vet_certificate'])) {
            if (empty($d['vet_certificate'])) {
                throw ValidationException::withMessages(['vet_certificate' => __('أكّد وجود الشهادة البيطرية للحيوان قبل الشحن.')]);
            }
            $extra['vet_certificate'] = true;
            $extra['cage'] = ! empty($cfg['cage']);
        }
        if ($type->isTemperatureControlled()) {
            $extra['temp_min'] = $cfg['temp_min'] ?? null;
            $extra['temp_max'] = $cfg['temp_max'] ?? null;
            $extra['max_hours'] = $cfg['max_hours'] ?? null;
        }
        foreach (['signature', 'id_check', 'photo'] as $k) {
            if (! empty($cfg[$k])) {
                $extra[$k] = true;
            }
        }

        $dest = null;
        if ($method !== 'door') {
            $dest = ServicePoint::query()->where(['establishment_id' => $est->id, 'is_active' => true, 'type' => self::METHOD_POINT[$method]])
                ->find($d['destination_point_id'] ?? null);
            if (! $dest || ! $dest->offers('pickup')) {
                throw ValidationException::withMessages(['destination_point_id' => __('اختر :type فعّالة تقبل استلام العملاء.', ['type' => __(ServicePoint::TYPES[self::METHOD_POINT[$method]])])]);
            }
            $heaviest = max(array_map(fn ($p) => (float) $p['weight'], $pieces));
            if ($dest->max_weight && $heaviest > (float) $dest->max_weight) {
                throw ValidationException::withMessages(['destination_point_id' => __('«:point» تقبل حتى :max كجم للقطعة.', ['point' => $dest->displayName(), 'max' => rtrim(rtrim(number_format($dest->max_weight, 2), '0'), '.')])]);
            }
            if ($method === 'locker') {
                // لا أحد في الخزانة يحصّل المبلغ: الخزائن للشحنات المدفوعة مسبقًا
                if ($cod > 0) {
                    throw ValidationException::withMessages(['cod_amount' => __('الخزائن للشحنات المدفوعة مسبقًا. اختر طريقة تسليم أخرى أو ألغِ مبلغ التحصيل.')]);
                }
                self::assertLockerFits($dest, $pieces, $type);
            }
        }
        $origin = isset($d['origin_point_id'])
            ? ServicePoint::query()->where(['establishment_id' => $est->id, 'is_active' => true])->find($d['origin_point_id'])
            : null;

        $actual = round(array_sum(array_map(fn ($p) => (float) $p['weight'], $pieces)), 3);
        $volumetric = round($volumetric, 3);
        $chargeable = max($actual, $volumetric);
        $party = isset($d['party_id']) ? (int) $d['party_id'] : null;
        $quote = Rates::quote($est->id, ['type' => $type, 'from' => $d['sender_city'], 'to' => $d['receiver_city'], 'weight' => $chargeable,
            'cod' => $cod, 'method' => $method, 'party_id' => $party]);
        if (! $quote) {
            throw ValidationException::withMessages(['receiver_city' => __('لا قائمة أسعار تنطبق على هذه الشحنة. أضف قائمة من «قوائم الأسعار».')]);
        }

        $shipment = DB::transaction(function () use ($est, $d, $user, $type, $method, $na, $pieces, $actual, $volumetric, $chargeable, $cod, $extra, $dest, $origin, $party, $quote) {
            $s = Shipment::create([
                'establishment_id' => $est->id, 'number' => self::newNumber(), 'token' => self::newToken(),
                'shipment_type_id' => $type->id, 'party_id' => $party, 'reference' => $d['reference'] ?? null,
                'sender_name' => $d['sender_name'], 'sender_phone' => $d['sender_phone'], 'sender_city' => $d['sender_city'],
                'sender_national_address' => self::nationalAddress($d['sender_national_address'] ?? null), 'sender_address' => $d['sender_address'] ?? null,
                'receiver_name' => $d['receiver_name'], 'receiver_phone' => $d['receiver_phone'], 'receiver_city' => $d['receiver_city'],
                'receiver_district' => $d['receiver_district'] ?? null, 'receiver_national_address' => $na, 'receiver_address' => $d['receiver_address'] ?? null,
                'method' => $method, 'origin_point_id' => $origin?->id, 'destination_point_id' => $dest?->id, 'current_point_id' => $origin?->id,
                'pieces_count' => count($pieces), 'actual_weight' => $actual, 'volumetric_weight' => $volumetric, 'chargeable_weight' => $chargeable,
                'contents' => $d['contents'] ?? null, 'declared_value' => round((float) ($d['declared_value'] ?? 0), 2), 'cod_amount' => $cod,
                'rate_card_id' => $quote['card']->id, 'price' => $quote['total'], 'payer' => ($d['payer'] ?? 'sender') === 'receiver' ? 'receiver' : 'sender',
                'price_breakdown' => collect($quote)->except('card')->all(), 'extra' => $extra ?: null,
                'status' => 'created', 'status_at' => now(), 'created_by' => $user?->id,
            ]);
            foreach ($pieces as $i => $p) {
                $dims = self::dims($p);
                $s->pieces()->create(['seq' => $i + 1, 'barcode' => $s->number.'-'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT),
                    'weight' => round((float) $p['weight'], 3), 'length' => $dims[0] ?? null, 'width' => $dims[1] ?? null, 'height' => $dims[2] ?? null,
                    'description' => $p['description'] ?? null]);
            }

            return $s;
        });

        self::record($shipment, 'created', $origin, $user, null);

        return $shipment;
    }

    /** ينقل الشحنة إلى حالة تالية مسموحة ويسجلها، ويرسل للمستلم إن كانت الحالة مما يُبلَّغ به */
    public static function advance(Shipment $s, string $status, ?ServicePoint $point = null, ?User $user = null, ?string $note = null): Shipment
    {
        if (! in_array($status, self::next($s), true)) {
            throw ValidationException::withMessages(['status' => __('لا يمكن نقل الشحنة من «:from» إلى «:to».', ['from' => $s->statusLabel(), 'to' => __(Shipment::STATUSES[$status] ?? $status)])]);
        }
        if ($status === 'failed' && blank($note)) {
            throw ValidationException::withMessages(['note' => __('اكتب سبب تعذّر التسليم.')]);
        }

        DB::transaction(function () use ($s, $status, $point) {
            // قفل الشحنة وقراءة حالتها منه: نقرتان أو جهازان لا ينقلانها مرتين (حدثان ورسالتان للمستلم)
            $locked = Shipment::whereKey($s->id)->lockForUpdate()->first(['status', 'attempts']);
            if ($locked->status !== $s->status) {
                $s->forceFill(['status' => $locked->status, 'attempts' => $locked->attempts])->syncOriginalAttributes(['status', 'attempts']);
                if (! in_array($status, self::next($s), true)) {
                    throw ValidationException::withMessages(['status' => __('لا يمكن نقل الشحنة من «:from» إلى «:to».', ['from' => $s->statusLabel(), 'to' => __(Shipment::STATUSES[$status] ?? $status)])]);
                }
            }
            $s->forceFill([
                'status' => $status, 'status_at' => now(),
                'current_point_id' => $point?->id ?? ($status === 'ready_for_pickup' ? $s->destination_point_id : $s->current_point_id),
                'attempts' => $s->attempts + ($status === 'failed' ? 1 : 0),
                'delivered_at' => $status === 'delivered' ? now() : $s->delivered_at,
                // رمز التسليم يصل المستلمَ مع الخروج للتوصيل أو الجاهزية، ويطلبه المندوب أو موظف النقطة عند التسليم
                'delivery_code' => in_array($status, self::CODE_STATUSES, true) ? ($s->delivery_code ?? self::newCode()) : $s->delivery_code,
            ])->save();
        });
        self::record($s, $status, $point ?? ($status === 'ready_for_pickup' ? $s->destination : null), $user, $note);

        return $s;
    }

    /** الشركات الشريكة للمناطق خارج التغطية: code من Carriers::LIST */
    public const PARTNERS = ['smsa', 'aramex', 'spl', 'jt', 'torod'];

    /** الحالات التي تُسلَّم فيها الشحنة لشركة شريكة (بعد استلامها وقبل خروجها للتوصيل) */
    public const HANDOFF = ['picked_up', 'at_hub', 'in_transit'];

    /**
     * تسليم الشحنة لشركة شريكة توصلها خارج التغطية: رقم بوليصة الشريك ورابط تتبعه في extra.partner، والشحنة «في الطريق»
     * بملاحظة الشريك، ثم تُحدَّث حالتها يدويًا حتى التسليم.
     */
    public static function handOff(Shipment $s, string $code, string $awb, ?User $user = null): Shipment
    {
        if (! in_array($code, self::PARTNERS, true)) {
            throw ValidationException::withMessages(['partner' => __('اختر الشركة الشريكة.')]);
        }
        $awb = trim($awb);
        if (! preg_match('/^[A-Za-z0-9-]{4,60}$/', $awb)) {
            throw ValidationException::withMessages(['partner_awb' => __('اكتب رقم بوليصة الشركة الشريكة.')]);
        }
        if ($s->method !== 'door' || ! in_array($s->status, self::HANDOFF, true) || ! empty($s->extra['partner'])) {
            throw ValidationException::withMessages(['partner' => __('تُسلَّم لشركة شريكة شحنات التوصيل إلى العنوان بعد استلامها وقبل خروجها للتوصيل، مرة واحدة.')]);
        }
        $s->forceFill(['extra' => [...($s->extra ?? []), 'partner' => ['code' => $code, 'awb' => $awb, 'at' => now()->toIso8601String()]]])->save();
        $note = __('سُلِّمت إلى :name برقم :awb', ['name' => __(\App\Shipping\Carriers::name($code)), 'awb' => $awb]);

        return $s->status === 'in_transit' ? tap($s, fn () => self::record($s, 'in_transit', null, $user, $note)) : self::advance($s, 'in_transit', null, $user, $note);
    }

    /** الشركة الشريكة للشحنة: الاسم ورقم البوليصة ورابط التتبع لديها */
    public static function partner(Shipment $s): ?array
    {
        $p = $s->extra['partner'] ?? null;
        if (! $p) {
            return null;
        }
        $tpl = \App\Shipping\Carriers::LIST[$p['code']][3] ?? null;

        return ['name' => __(\App\Shipping\Carriers::name($p['code'])), 'awb' => $p['awb'], 'url' => $tpl ? str_replace('{awb}', rawurlencode($p['awb']), $tpl) : null];
    }

    /** يسجل الحدث، ويرسل للمستلم إن كانت الحالة مما يُبلَّغ به */
    private static function record(Shipment $s, string $status, ?ServicePoint $point, ?User $user, ?string $note): ShipmentEvent
    {
        $event = $s->events()->create(['status' => $status, 'service_point_id' => $point?->id, 'user_id' => $user?->id, 'note' => $note]);
        if ($s->online_order_id) {
            Merchants::syncOrder($s);
        }
        if (in_array($status, self::NOTIFY, true) && Outbox::canSend($s->establishment_id, 'shipment_status')) {
            $event->forceFill(['notified' => Outbox::send($s->establishment_id, $s->receiver_phone, self::message($s, $status), 'shipment_status')])->save();
        }

        return $event;
    }

    /** نص رسالة الحالة للمستلم: اسم الشركة ورقم البوليصة والحالة، وما يلزمه (مبلغ التحصيل، ونقطة الاستلام)، ورابط التتبع */
    public static function message(Shipment $s, string $status): string
    {
        $company = $s->establishment->displayName();
        $cod = $s->cod_amount > 0 ? ' '.__('المبلغ المطلوب عند الاستلام: :amount :cur.', ['amount' => number_format($s->cod_amount, 2), 'cur' => \App\Support\Currency::text($s->establishment->currency)]) : '';
        $code = $s->delivery_code ? ' '.__('رمز التسليم: :code، لا تعطه إلا لمن يسلّمك الشحنة.', ['code' => $s->delivery_code]) : '';
        $text = match ($status) {
            'created' => __('شحنتك من :sender لدى :company برقم :number.', ['sender' => $s->sender_name, 'company' => $company, 'number' => $s->number]),
            'out_for_delivery' => __('شحنتك :number خرجت للتوصيل اليوم مع مندوب :company.', ['number' => $s->number, 'company' => $company]).$cod.$code,
            'ready_for_pickup' => $s->locker_compartment_id
                ? __('شحنتك :number في خزانة «:point» حتى :date. رمز الفتح: :code، أدخله على شاشة الخزانة أو امسح الرمز من رابط التتبع.', ['number' => $s->number,
                    'point' => $s->destination?->displayName(), 'date' => $s->hold_until?->timezone(config('app.display_timezone'))->format('Y-m-d H:i'), 'code' => $s->delivery_code])
                : __('شحنتك :number جاهزة للاستلام من «:point».', ['number' => $s->number, 'point' => $s->destination?->displayName()]).$cod.$code,
            'delivered' => __('سُلِّمت شحنتك :number. شكرًا لك.', ['number' => $s->number]),
            'failed' => __('تعذّر تسليم شحنتك :number اليوم، وسنعاود المحاولة.', ['number' => $s->number]),
            default => __('تغيّرت حالة شحنتك :number إلى «:status».', ['number' => $s->number, 'status' => $s->statusLabel()]),
        };

        return $text.' '.__('التتبع: :url', ['url' => $s->trackUrl()]);
    }

    /** رمز تسليم من 4 أرقام */
    public static function newCode(): string
    {
        return str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }

    /** رقم بوليصة من 12 رقمًا، آخرها رقم تحقق (Luhn) يكشف خطأ الإدخال اليدوي */
    public static function newNumber(): string
    {
        do {
            $body = (string) random_int(1, 9).str_pad((string) random_int(0, 9_999_999_999), 10, '0', STR_PAD_LEFT);
            $number = $body.self::luhn($body);
        } while (Shipment::query()->where('number', $number)->exists());

        return $number;
    }

    public static function luhn(string $digits): int
    {
        $sum = 0;
        foreach (array_reverse(str_split($digits)) as $i => $d) {
            $d = (int) $d * ($i % 2 === 0 ? 2 : 1);
            $sum += $d > 9 ? $d - 9 : $d;
        }

        return (10 - $sum % 10) % 10;
    }

    public static function validNumber(string $number): bool
    {
        return (bool) preg_match('/^\d{12}$/', $number) && self::luhn(substr($number, 0, 11)) === (int) $number[11];
    }

    private static function newToken(): string
    {
        do {
            $token = Str::random(40);
        } while (Shipment::query()->where('token', $token)->exists());

        return $token;
    }

    /** العنوان الوطني المختصر موحدًا (أربعة أحرف وأربعة أرقام)، أو null */
    public static function nationalAddress(?string $v): ?string
    {
        $v = mb_strtoupper(str_replace(' ', '', (string) $v));

        return preg_match('/^[A-Z]{4}[0-9]{4}$/', $v) ? $v : null;
    }

    /** الأبعاد [ط، ع، ر] إن كُتبت كلها بقيم موجبة */
    private static function dims(array $p): ?array
    {
        $d = [(float) ($p['length'] ?? 0), (float) ($p['width'] ?? 0), (float) ($p['height'] ?? 0)];

        return min($d) > 0 ? $d : null;
    }

    /** تتسع القطعة إن كان كل بعد مرتب تنازليًا لا يزيد على نظيره في الحد (القطعة تُدار في أي اتجاه) */
    public static function fits(array $dims, array $max): bool
    {
        rsort($dims);
        rsort($max);
        foreach ($dims as $i => $v) {
            if ($v > (float) ($max[$i] ?? 0)) {
                return false;
            }
        }

        return true;
    }

    /** كل قطعة لها خانة غير معطّلة تتسع لها في الخزانة (والمبرد يحتاج خانة مبردة). الحجز الفعلي في مرحلة الخزائن */
    private static function assertLockerFits(ServicePoint $locker, array $pieces, ShipmentType $type): void
    {
        $sizes = $locker->compartments()->where('status', '!=', 'disabled')
            ->when($type->isTemperatureControlled(), fn ($q) => $q->where('is_cold', true))->pluck('size')->unique();
        foreach ($pieces as $i => $p) {
            $dims = self::dims($p);
            if (! $sizes->contains(fn ($size) => ! $dims || self::fits($dims, LockerCompartment::SIZES[$size][1] ?? [0, 0, 0]))) {
                throw ValidationException::withMessages(['destination_point_id' => __('لا خانة في «:point» تتسع للقطعة :n.', ['point' => $locker->displayName(), 'n' => $i + 1])]);
            }
        }
    }
}
