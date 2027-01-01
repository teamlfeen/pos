<?php

namespace App\PublicApi;

use App\Courier\Rates;
use App\Courier\Shipments;
use App\Models\Establishment;
use App\Models\ServicePoint;
use App\Models\Shipment;
use App\Models\ShipmentType;
use App\Models\User;
use App\Support\Currency;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * الشحنات لدى شركة الشحن والتوصيل في الواجهة البرمجية العامة (TAS-3371 مع TAS-3370، المرحلة 4):
 * أنواع الشحن ونقاط الخدمة والتسعير، وإنشاء الشحنة وتتبعها ونقلها بين الحالات. المنطق كله في App\Courier\Shipments.
 */
class Shipping
{
    public function __construct(private Establishment $est) {}

    public function shipments()
    {
        return Shipment::query()->where('shipments.establishment_id', $this->est->id);
    }

    public function types()
    {
        return ShipmentType::query()->where(['establishment_id' => $this->est->id, 'is_active' => true]);
    }

    public function points()
    {
        return ServicePoint::query()->where(['establishment_id' => $this->est->id, 'is_active' => true]);
    }

    public function find(string $id): Shipment
    {
        // المعرّف العام أو رقم الشحنة المطبوع على الملصق
        return $this->shipments()->where(fn ($q) => $q->where('public_id', $id)->orWhere('number', $id))->first() ?? throw ApiError::notFound('shipment');
    }

    private function findType(string $id): ShipmentType
    {
        return $this->types()->where(fn ($q) => $q->where('public_id', $id)->orWhere('code', $id))->first()
            ?? throw new ApiError(422, 'invalid_request_error', 'resource_missing', __('نوع الشحن غير موجود أو موقوف.'), 'type');
    }

    private function findPoint(string $id, string $param): ServicePoint
    {
        return $this->points()->where(fn ($q) => $q->where('public_id', $id)->orWhere('code', $id))->first() ?? throw ApiError::notFound($param);
    }

    public function type(ShipmentType $t): array
    {
        $c = $t->config();

        return ['id' => $t->public_id, 'object' => 'shipment_type', 'code' => $t->code, 'category' => $t->category, 'name' => $t->name, 'name_en' => $t->name_en,
            'description' => $t->description, 'methods' => array_values($t->methods()), 'cod' => ! empty($c['cod']),
            'max_weight' => isset($c['max_weight']) ? (float) $c['max_weight'] : null, 'max_dimensions' => $c['max_dims'] ?? null,
            'requires' => array_values(array_keys(array_filter(array_intersect_key($c, array_flip(['vet_certificate', 'signature', 'id_check', 'photo'])))))];
    }

    public function point(ServicePoint $p): array
    {
        return ['id' => $p->public_id, 'object' => 'service_point', 'code' => $p->code, 'type' => $p->type, 'name' => $p->name, 'name_en' => $p->name_en,
            'city' => $p->city, 'district' => $p->district, 'national_address' => $p->national_address, 'address' => $p->address,
            'lat' => $p->lat !== null ? (float) $p->lat : null, 'lng' => $p->lng !== null ? (float) $p->lng : null, 'phone' => $p->phone,
            'pickup' => $p->offers('pickup'), 'max_weight' => $p->max_weight !== null ? (float) $p->max_weight : null];
    }

    public function present(Shipment $s, bool $full = false): array
    {
        $s->loadMissing(['type:id,public_id,code', 'party:id,public_id', 'origin:id,public_id', 'destination:id,public_id', 'current:id,public_id']);
        $out = [
            'id' => $s->public_id, 'object' => 'shipment', 'number' => $s->number, 'reference' => $s->reference, 'status' => $s->status,
            'type' => $s->type?->code, 'method' => $s->method, 'customer' => $s->party?->public_id,
            'sender' => ['name' => $s->sender_name, 'phone' => $s->sender_phone, 'city' => $s->sender_city, 'national_address' => $s->sender_national_address, 'address' => $s->sender_address],
            'receiver' => ['name' => $s->receiver_name, 'phone' => $s->receiver_phone, 'city' => $s->receiver_city, 'district' => $s->receiver_district,
                'national_address' => $s->receiver_national_address, 'address' => $s->receiver_address],
            'origin_point' => $s->origin?->public_id, 'destination_point' => $s->destination?->public_id, 'current_point' => $s->current?->public_id,
            'pieces_count' => (int) $s->pieces_count, 'actual_weight' => $s->actual_weight, 'volumetric_weight' => $s->volumetric_weight, 'chargeable_weight' => $s->chargeable_weight,
            'contents' => $s->contents, 'declared_value' => Catalog::money($s->declared_value), 'cod_amount' => Catalog::money($s->cod_amount),
            'cod_collected' => $s->cod_collected !== null ? Catalog::money($s->cod_collected) : null, 'price' => Catalog::money($s->price), 'payer' => $s->payer,
            'currency' => Currency::code($this->est->currency), 'attempts' => (int) $s->attempts, 'partner' => Shipments::partner($s),
            'tracking_url' => route('shipment.track', $s->token),
            'status_at' => $s->status_at?->toIso8601ZuluString(), 'delivered_at' => $s->delivered_at?->toIso8601ZuluString(),
            'created_at' => $s->created_at?->toIso8601ZuluString(), 'updated_at' => $s->updated_at?->toIso8601ZuluString(),
        ];
        if ($full) {
            $s->loadMissing(['pieces', 'events.point:id,public_id']);
            $out['pieces'] = $s->pieces->map(fn ($p) => ['seq' => (int) $p->seq, 'barcode' => $p->barcode, 'weight' => (float) $p->weight,
                'length' => $p->length !== null ? (float) $p->length : null, 'width' => $p->width !== null ? (float) $p->width : null,
                'height' => $p->height !== null ? (float) $p->height : null, 'description' => $p->description])->values()->all();
            $out['events'] = $s->events->sortBy('id')->map(fn ($e) => ['status' => $e->status, 'point' => $e->point?->public_id, 'note' => $e->note,
                'at' => $e->created_at?->toIso8601ZuluString()])->values()->all();
        }

        return $out;
    }

    /** السعر المتوقع قبل الإنشاء: الوزن المحتسب هنا هو ما يرسله العميل (الفعلي أو الحجمي، الأكبر) */
    public function quote(array $q): array
    {
        $d = Validator::make($q, ['type' => ['required', 'string', 'max:40'], 'from' => ['required', 'string', 'max:80'], 'to' => ['required', 'string', 'max:80'],
            'weight' => ['required', 'numeric', 'gt:0', 'max:100000'], 'cod_amount' => ['nullable', 'numeric', 'min:0'],
            'method' => ['nullable', Rule::in(array_keys(ShipmentType::METHODS))]])->validate();
        $type = $this->findType($d['type']);
        $r = Rates::quote($this->est->id, ['type' => $type, 'from' => $d['from'], 'to' => $d['to'], 'weight' => (float) $d['weight'],
            'cod' => (float) ($d['cod_amount'] ?? 0), 'method' => $d['method'] ?? 'door'])
            ?? throw new ApiError(422, 'invalid_request_error', 'no_rate', __('لا قائمة أسعار تنطبق على هذه الشحنة.'), 'to');

        return ['object' => 'shipping_rate', 'type' => $type->code, 'rate_card' => $r['card']->name, 'weight' => (float) $r['weight'],
            'base' => Catalog::money($r['base']), 'extra_weight' => Catalog::money($r['extra']), 'method_fee' => Catalog::money($r['method']),
            'cod_fee' => Catalog::money($r['cod']), 'surcharge' => Catalog::money($r['surcharge']), 'total' => Catalog::money($r['total']),
            'currency' => Currency::code($this->est->currency)];
    }

    public function create(array $in, Customers $customers, User $actor): Shipment
    {
        $d = Validator::make($in, [
            'type' => ['required', 'string', 'max:40'], 'method' => ['nullable', Rule::in(array_keys(ShipmentType::METHODS))], 'reference' => ['nullable', 'string', 'max:60'],
            'customer' => ['nullable', 'string', 'max:40'],
            'sender' => ['required', 'array'], 'sender.name' => ['required', 'string', 'max:120'], 'sender.phone' => ['required', 'string', 'max:20'],
            'sender.city' => ['required', 'string', 'max:80'], 'sender.national_address' => ['nullable', 'string', 'max:12'], 'sender.address' => ['nullable', 'string', 'max:250'],
            'receiver' => ['required', 'array'], 'receiver.name' => ['required', 'string', 'max:120'], 'receiver.phone' => ['required', 'string', 'max:20'],
            'receiver.city' => ['required', 'string', 'max:80'], 'receiver.district' => ['nullable', 'string', 'max:80'],
            'receiver.national_address' => ['nullable', 'string', 'max:12'], 'receiver.address' => ['nullable', 'string', 'max:250'],
            'origin_point' => ['nullable', 'string', 'max:40'], 'destination_point' => ['nullable', 'string', 'max:40'],
            'pieces' => ['required', 'array', 'min:1', 'max:50'], 'pieces.*.weight' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'pieces.*.length' => ['nullable', 'numeric', 'gt:0'], 'pieces.*.width' => ['nullable', 'numeric', 'gt:0'], 'pieces.*.height' => ['nullable', 'numeric', 'gt:0'],
            'pieces.*.description' => ['nullable', 'string', 'max:150'],
            'contents' => ['nullable', 'string', 'max:250'], 'declared_value' => ['nullable', 'numeric', 'min:0'], 'cod_amount' => ['nullable', 'numeric', 'min:0'],
            'payer' => ['nullable', Rule::in(array_keys(Shipment::PAYERS))], 'vet_certificate' => ['nullable', 'boolean'],
        ])->validate();
        $data = ['shipment_type_id' => $this->findType($d['type'])->id, 'method' => $d['method'] ?? 'door', 'reference' => $d['reference'] ?? null,
            'party_id' => filled($d['customer'] ?? null) ? $customers->find($d['customer'])->id : null,
            'origin_point_id' => filled($d['origin_point'] ?? null) ? $this->findPoint($d['origin_point'], 'origin_point')->id : null,
            'destination_point_id' => filled($d['destination_point'] ?? null) ? $this->findPoint($d['destination_point'], 'destination_point')->id : null,
            'pieces' => $d['pieces'], 'contents' => $d['contents'] ?? null, 'declared_value' => $d['declared_value'] ?? 0, 'cod_amount' => $d['cod_amount'] ?? 0,
            'payer' => $d['payer'] ?? 'sender', 'vet_certificate' => $d['vet_certificate'] ?? false];
        foreach (['sender' => ['name', 'phone', 'city', 'national_address', 'address'], 'receiver' => ['name', 'phone', 'city', 'district', 'national_address', 'address']] as $who => $keys) {
            foreach ($keys as $k) {
                $data["{$who}_{$k}"] = $d[$who][$k] ?? null;
            }
        }
        if (! $data['origin_point_id']) {
            unset($data['origin_point_id']);
        }

        return $this->renamed(fn () => Shipments::create($this->est, $data, $actor));
    }

    public function advance(Shipment $s, array $in, User $actor): Shipment
    {
        $d = Validator::make($in, ['status' => ['required', Rule::in(array_keys(Shipment::STATUSES))], 'point' => ['nullable', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:250']])->validate();
        $point = filled($d['point'] ?? null) ? $this->findPoint($d['point'], 'point') : null;

        return Shipments::advance($s, $d['status'], $point, $actor, $d['note'] ?? null);
    }

    /** أسماء حقول الخدمة الداخلية إلى أسماء الواجهة البرمجية (receiver_city ← receiver.city) */
    private function renamed(callable $fn): Shipment
    {
        try {
            return $fn();
        } catch (ValidationException $e) {
            $map = ['shipment_type_id' => 'type', 'destination_point_id' => 'destination_point', 'origin_point_id' => 'origin_point'];
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => [$map[$k] ?? preg_replace('/^(sender|receiver)_/', '$1.', $k) => $m])->all());
        }
    }
}
