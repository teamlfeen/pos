<?php

namespace App\Http\Controllers;

use App\Courier\Lockers;
use App\Courier\Network;
use App\Courier\Operations;
use App\Courier\Rates;
use App\Models\Branch;
use App\Models\LockerCompartment;
use App\Models\LockerEvent;
use App\Models\Party;
use App\Models\RateCard;
use App\Models\ServicePoint;
use App\Models\ShipmentType;
use App\Support\Currency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * إعداد شركة الشحن والتوصيل (إضافة courier، TAS-3370): الشبكة (الفروع ومراكز الفرز ونقاط الاستلام والخزائن بخاناتها)،
 * وأنواع الشحن بإعداد كل فئة، وقوائم الأسعار مع حاسبة السعر.
 */
class CourierSetupController extends Controller
{
    private function own(Request $request, $model): void
    {
        abort_unless($model->establishment_id === $request->user()->establishment_id, 404);
    }

    // ── الشبكة ──

    public function network(Request $request): View
    {
        $est = $request->user()->establishment;
        $type = isset(ServicePoint::TYPES[$request->query('type')]) ? $request->query('type') : null;
        $q = trim((string) $request->query('q'));
        $all = ServicePoint::query()->where('establishment_id', $est->id)->with('hub')->withCount(['compartments',
            'compartments as free_count' => fn ($c) => $c->where('status', 'free')])->orderBy('type')->orderBy('code')->get();
        $points = $all->filter(fn ($p) => (! $type || $p->type === $type)
            && ($q === '' || collect([$p->name, $p->name_en, $p->code, $p->city, $p->district, $p->national_address, $p->operator])
                ->contains(fn ($v) => $v !== null && mb_stripos($v, $q) !== false)));
        $sizes = LockerCompartment::query()->whereIn('service_point_id', $all->where('type', 'locker')->pluck('id'))
            ->selectRaw('service_point_id, size, COUNT(*) as n')->groupBy('service_point_id', 'size')->get()->groupBy('service_point_id');

        return view('courier.network', [
            'points' => $points->values(), 'all' => $all, 'type' => $type, 'q' => $q, 'sizes' => $sizes,
            'hubs' => $all->where('type', 'hub')->values(),
            'branches' => Branch::query()->where('establishment_id', $est->id)->orderBy('id')->get(['id', 'name', 'code']),
        ]);
    }

    private function pointData(Request $request, ?ServicePoint $point = null): array
    {
        $estId = $request->user()->establishment_id;
        $request->merge(['code' => mb_strtoupper(trim((string) $request->input('code'))), 'national_address' => mb_strtoupper(str_replace(' ', '', (string) $request->input('national_address'))) ?: null]);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(ServicePoint::TYPES))],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('service_points')->where('establishment_id', $estId)->ignore($point?->id)],
            'name' => ['required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'operator' => ['nullable', 'string', 'max:120'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('establishment_id', $estId)],
            'hub_id' => ['nullable', 'integer', Rule::exists('service_points', 'id')->where('establishment_id', $estId)->where('type', 'hub')],
            'city' => ['required', 'string', 'max:80'],
            'district' => ['nullable', 'string', 'max:80'],
            // العنوان الوطني المختصر: أربعة أحرف وأربعة أرقام (مثل RRRD2929)
            'national_address' => ['nullable', 'regex:/^[A-Z]{4}[0-9]{4}$/'],
            'address' => ['nullable', 'string', 'max:250'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'phone' => ['nullable', 'string', 'max:20'],
            'services' => ['nullable', 'array'],
            'services.*' => [Rule::in(array_keys(ServicePoint::SERVICES))],
            'always' => ['nullable', 'boolean'],
            'open' => ['nullable', 'date_format:H:i'],
            'close' => ['nullable', 'date_format:H:i'],
            'days' => ['nullable', 'array'],
            'days.*' => ['integer', 'between:0,6'],
            'max_weight' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'hold_days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'capacity' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'counts' => ['nullable', 'array'],
            'counts.*' => ['nullable', 'integer', 'min:0', 'max:200'],
            'cold' => ['nullable', 'array'],
            'cold.*' => [Rule::in(array_keys(LockerCompartment::SIZES))],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'national_address.regex' => __('العنوان الوطني المختصر أربعة أحرف ثم أربعة أرقام، مثل RRRD2929.'),
            'code.regex' => __('الرمز بحروف لاتينية كبيرة وأرقام فقط.'),
        ], ['national_address' => __('العنوان الوطني المختصر'), 'code' => __('الرمز'), 'hub_id' => __('مركز الفرز'), 'branch_id' => __('الفرع')]);
        if ($data['type'] === 'branch' && empty($data['branch_id'])) {
            throw ValidationException::withMessages(['branch_id' => __('اختر فرع المنشأة الذي تمثله هذه النقطة.')]);
        }
        if ($data['type'] === 'locker' && ! array_sum(array_map('intval', $data['counts'] ?? []))) {
            throw ValidationException::withMessages(['counts.S' => __('حدد عدد خانات الخزانة لمقاس واحد على الأقل.')]);
        }
        $always = $data['type'] === 'locker' || ! empty($data['always']);

        return [
            'type' => $data['type'], 'code' => $data['code'], 'name' => $data['name'], 'name_en' => $data['name_en'] ?? null,
            'operator' => $data['type'] === 'point' ? ($data['operator'] ?? null) : null,
            'branch_id' => in_array($data['type'], ['branch', 'hub'], true) ? ($data['branch_id'] ?? null) : null,
            // مركز الفرز لا يتبع مركزًا آخر
            'hub_id' => $data['type'] === 'hub' || ($point && (int) ($data['hub_id'] ?? 0) === $point->id) ? null : ($data['hub_id'] ?? null),
            'city' => trim($data['city']), 'district' => $data['district'] ?? null, 'national_address' => $data['national_address'] ?? null,
            'address' => $data['address'] ?? null, 'lat' => $data['lat'] ?? null, 'lng' => $data['lng'] ?? null, 'phone' => $data['phone'] ?? null,
            'services' => array_values($data['services'] ?? []),
            'hours' => $always ? ['always' => true] : ['always' => false, 'open' => $data['open'] ?? null, 'close' => $data['close'] ?? null,
                'days' => array_map('intval', array_values($data['days'] ?? []))],
            'max_weight' => $data['max_weight'] ?? null, 'capacity' => $data['capacity'] ?? null, 'hold_days' => (int) ($data['hold_days'] ?? 3),
            'is_active' => (bool) ($data['is_active'] ?? false),
            '_counts' => $data['counts'] ?? [], '_cold' => $data['cold'] ?? [],
        ];
    }

    private function savePoint(ServicePoint $point, array $data): array
    {
        $counts = $data['_counts'];
        $cold = $data['_cold'];
        unset($data['_counts'], $data['_cold']);
        $point->fill($data)->save();

        return $point->type === 'locker' ? Network::syncCompartments($point, $counts, $cold) : [];
    }

    public function storePoint(Request $request): RedirectResponse
    {
        $point = new ServicePoint(['establishment_id' => $request->user()->establishment_id]);
        $this->savePoint($point, $this->pointData($request));

        return back()->with('status', __('أُضيفت «:name» إلى الشبكة.', ['name' => $point->name]));
    }

    public function updatePoint(Request $request, ServicePoint $point): RedirectResponse
    {
        $this->own($request, $point);
        $data = $this->pointData($request, $point);
        if ($point->type === 'locker' && $data['type'] !== 'locker' && $point->compartments()->whereIn('status', ['occupied', 'reserved'])->exists()) {
            return back()->with('error', __('في الخزانة شحنات. أفرغها قبل تغيير نوع النقطة.'));
        }
        $kept = $this->savePoint($point, $data);
        if ($point->type !== 'locker') {
            $point->compartments()->delete();
        }

        return $kept
            ? back()->with('warning', __('حُفظت النقطة، وبقيت :n من الخانات لأن فيها شحنات.', ['n' => array_sum($kept)]))
            : back()->with('status', __('حُفظت «:name».', ['name' => $point->name]));
    }

    public function destroyPoint(Request $request, ServicePoint $point): RedirectResponse
    {
        $this->own($request, $point);
        if ($point->compartments()->whereIn('status', ['occupied', 'reserved'])->exists()) {
            $point->update(['is_active' => false]);

            return back()->with('warning', __('في الخزانة شحنات، فأُوقفت بدل الحذف.'));
        }
        ServicePoint::query()->where('hub_id', $point->id)->update(['hub_id' => null]);
        $point->delete();

        return back()->with('status', __('حُذفت النقطة من الشبكة.'));
    }

    public function point(Request $request, ServicePoint $point): View
    {
        $this->own($request, $point);
        abort_unless($point->type === 'locker', 404);

        return view('courier.locker', ['point' => $point,
            'compartments' => $point->compartments()->with('shipment')->get()->sortBy('code', SORT_NATURAL)->groupBy('size'),
            'events' => LockerEvent::query()->where('service_point_id', $point->id)->with(['compartment', 'shipment', 'user'])->latest('id')->limit(30)->get()]);
    }

    private function compartmentOf(Request $request, ServicePoint $point, LockerCompartment $compartment): void
    {
        $this->own($request, $point);
        abort_unless($point->type === 'locker' && $compartment->service_point_id === $point->id, 404);
    }

    /** إيداع شحنة في الخزانة برقم البوليصة (أو باركود قطعة) من اللوحة */
    public function deposit(Request $request, ServicePoint $point): RedirectResponse
    {
        $this->own($request, $point);
        abort_unless($point->type === 'locker', 404);
        $code = $request->validate(['code' => ['required', 'string', 'max:40']])['code'];
        [$s] = Operations::resolve($request->user()->establishment, $code);
        $c = Lockers::deposit($s, $point, $request->user());

        return back()->with('status', __('أُودعت الشحنة :number في الخانة :code، ووصل المستلمَ رمز الفتح.', ['number' => $s->number, 'code' => $c->code]));
    }

    /** فتح خانة يدويًا بسبب يُسجَّل */
    public function openCompartment(Request $request, ServicePoint $point, LockerCompartment $compartment): RedirectResponse
    {
        $this->compartmentOf($request, $point, $compartment);
        Lockers::open($compartment, $request->validate(['reason' => ['required', 'string', 'max:250']])['reason'], $request->user());

        return back()->with('status', __('طُلب فتح الخانة :code من جهاز الخزانة.', ['code' => $compartment->code]));
    }

    /** سحب شحنة انتهت مدة حفظها */
    public function collect(Request $request, ServicePoint $point, LockerCompartment $compartment): RedirectResponse
    {
        $this->compartmentOf($request, $point, $compartment);
        $s = Lockers::collect($compartment, $request->user());

        return back()->with('status', __('سُحبت الشحنة :number من الخانة :code.', ['number' => $s->number, 'code' => $compartment->code]));
    }

    /** توكن جديد لجهاز الخزانة (يُبطل السابق، ويُعرض مرة واحدة) */
    public function device(Request $request, ServicePoint $point): RedirectResponse
    {
        $this->own($request, $point);
        abort_unless($point->type === 'locker', 404);

        return back()->with('device_token', Lockers::issueDeviceToken($point, $request->user()))
            ->with('status', __('أُنشئ توكن جديد لجهاز الخزانة، وأُبطل السابق. انسخه الآن، فلن يظهر مرة أخرى.'));
    }

    /** تعطيل خانة معطوبة أو إعادتها للخدمة (المشغولة والمحجوزة لا تتغير من هنا) */
    public function compartment(Request $request, ServicePoint $point, LockerCompartment $compartment): RedirectResponse
    {
        $this->own($request, $point);
        abort_unless($compartment->service_point_id === $point->id, 404);
        $data = $request->validate(['status' => ['required', Rule::in(['free', 'disabled'])]]);
        if (! in_array($compartment->status, ['free', 'disabled'], true)) {
            return back()->with('error', __('الخانة :code فيها شحنة.', ['code' => $compartment->code]));
        }
        $compartment->update($data);

        return back()->with('status', $data['status'] === 'disabled' ? __('عُطّلت الخانة :code.', ['code' => $compartment->code]) : __('عادت الخانة :code إلى الخدمة.', ['code' => $compartment->code]));
    }

    // ── أنواع الشحن ──

    public function types(Request $request): View
    {
        $estId = $request->user()->establishment_id;

        return view('courier.types', [
            'types' => ShipmentType::query()->where('establishment_id', $estId)->orderBy('sort')->orderBy('id')->get(),
            'cur' => Currency::symbol($request->user()->establishment->currency),
        ]);
    }

    private function typeData(Request $request, ?ShipmentType $type = null): array
    {
        $estId = $request->user()->establishment_id;
        $request->merge(['code' => mb_strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(ShipmentType::CATEGORIES))],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('shipment_types')->where('establishment_id', $estId)->ignore($type?->id)],
            'name' => ['required', 'string', 'max:80'],
            'name_en' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:300'],
            'surcharge' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['nullable', 'boolean'],
            'max_weight' => ['required', 'numeric', 'min:0.01', 'max:10000'],
            'max_dims' => ['nullable', 'array'],
            'max_dims.*' => ['nullable', 'numeric', 'min:1', 'max:1000'],
            'methods' => ['nullable', 'array'],
            'methods.*' => [Rule::in(array_keys(ShipmentType::METHODS))],
            'cod' => ['nullable', 'boolean'],
            'signature' => ['nullable', 'boolean'],
            'id_check' => ['nullable', 'boolean'],
            'photo' => ['nullable', 'boolean'],
            'insurance_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'sla_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'temp_min' => ['nullable', 'numeric', 'min:-80', 'max:40', 'required_if:category,cold,frozen'],
            'temp_max' => ['nullable', 'numeric', 'min:-80', 'max:40', 'required_if:category,cold,frozen', 'gte:temp_min'],
            'temp_log' => ['nullable', 'boolean'],
            'max_hours' => ['nullable', 'integer', 'min:1', 'max:240'],
            'animal_hours' => ['nullable', 'integer', 'min:1', 'max:240'],
            'vet_certificate' => ['nullable', 'boolean'],
            'cage' => ['nullable', 'boolean'],
            'species' => ['nullable', 'string', 'max:200'],
            'handling' => ['nullable', 'string', 'max:300'],
        ], ['methods.required' => __('اختر طريقة تسليم واحدة على الأقل.'), 'code.regex' => __('الرمز بحروف لاتينية كبيرة وأرقام فقط.')],
            ['temp_min' => __('أدنى حرارة'), 'temp_max' => __('أعلى حرارة'), 'methods' => __('طرق التسليم'), 'max_weight' => __('أقصى وزن')]);
        // بلا اختيار: طرق التسليم الافتراضية للفئة
        $data['methods'] = array_values($data['methods'] ?? []) ?: array_values(array_diff(ShipmentType::DEFAULTS[$data['category']]['methods'] ?? ['door'], ShipmentType::BLOCKED_METHODS[$data['category']] ?? []));
        $blocked = array_intersect($data['methods'], ShipmentType::BLOCKED_METHODS[$data['category']] ?? []);
        if ($blocked) {
            throw ValidationException::withMessages(['methods' => __('لا يُسلَّم «:cat» عبر: :list.', [
                'cat' => __(ShipmentType::CATEGORIES[$data['category']]), 'list' => collect($blocked)->map(fn ($m) => __(ShipmentType::METHODS[$m]))->join('، ')])]);
        }
        $flags = ['cod', 'signature', 'id_check', 'photo'];
        $settings = ['max_weight' => (float) $data['max_weight'], 'methods' => array_values($data['methods']),
            'max_dims' => array_map('floatval', array_values(array_filter($data['max_dims'] ?? [], fn ($v) => $v !== null && $v !== ''))) ?: null,
            'insurance_percent' => isset($data['insurance_percent']) ? (float) $data['insurance_percent'] : null,
            'sla_hours' => $data['sla_hours'] ?? null, 'handling' => $data['handling'] ?? null]
            + array_combine($flags, array_map(fn ($f) => (bool) ($data[$f] ?? false), $flags));
        if (in_array($data['category'], ['cold', 'frozen'], true)) {
            $settings += ['temp_min' => (float) $data['temp_min'], 'temp_max' => (float) $data['temp_max'], 'temp_log' => (bool) ($data['temp_log'] ?? false), 'max_hours' => $data['max_hours'] ?? null];
        }
        if ($data['category'] === 'animal') {
            $settings += ['vet_certificate' => (bool) ($data['vet_certificate'] ?? false), 'cage' => (bool) ($data['cage'] ?? false),
                'max_hours' => $data['animal_hours'] ?? null, 'species' => $data['species'] ?? null];
        }

        return ['category' => $data['category'], 'code' => $data['code'], 'name' => $data['name'], 'name_en' => $data['name_en'] ?? null,
            'description' => $data['description'] ?? null, 'surcharge' => (float) ($data['surcharge'] ?? 0), 'sort' => (int) ($data['sort'] ?? 0),
            'is_active' => (bool) ($data['is_active'] ?? false), 'settings' => $settings];
    }

    public function storeType(Request $request): RedirectResponse
    {
        ShipmentType::create($this->typeData($request) + ['establishment_id' => $request->user()->establishment_id]);

        return back()->with('status', __('أُضيف نوع الشحن.'));
    }

    public function updateType(Request $request, ShipmentType $type): RedirectResponse
    {
        $this->own($request, $type);
        $type->update($this->typeData($request, $type));

        return back()->with('status', __('حُفظ نوع الشحن.'));
    }

    public function destroyType(Request $request, ShipmentType $type): RedirectResponse
    {
        $this->own($request, $type);
        if (RateCard::query()->where('shipment_type_id', $type->id)->exists()) {
            $type->update(['is_active' => false]);

            return back()->with('warning', __('للنوع قوائم أسعار، فأُوقف بدل الحذف.'));
        }
        $type->delete();

        return back()->with('status', __('حُذف نوع الشحن.'));
    }

    // ── الأسعار ──

    public function rates(Request $request): View
    {
        $est = $request->user()->establishment;
        $types = ShipmentType::query()->where('establishment_id', $est->id)->orderBy('sort')->orderBy('id')->get();
        $quote = null;
        if ($request->filled('qw')) {
            $q = $request->validate([
                'qf' => ['required', 'string', 'max:80'], 'qt' => ['required', 'string', 'max:80'], 'qw' => ['required', 'numeric', 'min:0', 'max:10000'],
                'qtype' => ['nullable', 'integer'], 'qm' => ['nullable', Rule::in(array_keys(ShipmentType::METHODS))], 'qc' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
                'qp' => ['nullable', 'integer'],
            ]);
            $type = $types->firstWhere('id', (int) ($q['qtype'] ?? 0));
            $quote = Rates::quote($est->id, ['from' => $q['qf'], 'to' => $q['qt'], 'weight' => $q['qw'], 'type' => $type, 'method' => $q['qm'] ?? 'door',
                'cod' => $q['qc'] ?? 0, 'party_id' => isset($q['qp']) ? (int) $q['qp'] : null]) ?? false;
            if ($quote && $type && ! $type->allows($q['qm'] ?? 'door')) {
                $quote['blocked'] = true;
            }
        }

        return view('courier.rates', [
            'cards' => RateCard::query()->where('establishment_id', $est->id)->with(['type', 'party'])->orderByRaw('party_id IS NULL')->orderBy('id')->get(),
            'types' => $types, 'quote' => $quote, 'cur' => Currency::symbol($est->currency),
            'parties' => Party::query()->where(['establishment_id' => $est->id, 'is_customer' => true])->orderBy('name')->limit(1000)->get(['id', 'name', 'phone']),
            'cities' => ServicePoint::query()->where('establishment_id', $est->id)->whereNotNull('city')->distinct()->orderBy('city')->pluck('city'),
        ]);
    }

    private function rateData(Request $request): array
    {
        $estId = $request->user()->establishment_id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'shipment_type_id' => ['nullable', 'integer', Rule::exists('shipment_types', 'id')->where('establishment_id', $estId)],
            'party_id' => ['nullable', 'integer', Rule::exists('parties', 'id')->where('establishment_id', $estId)],
            'scope' => ['required', Rule::in(array_keys(RateCard::SCOPES))],
            'from_city' => ['nullable', 'required_if:scope,route', 'string', 'max:80'],
            'to_city' => ['nullable', 'required_if:scope,route', 'string', 'max:80'],
            'base_weight' => ['required', 'numeric', 'min:0', 'max:10000'],
            'base_price' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'extra_kg_price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'cod_fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'cod_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'method_fees' => ['nullable', 'array'],
            'method_fees.*' => ['nullable', 'numeric', 'min:-100000', 'max:100000'],
            'is_active' => ['nullable', 'boolean'],
        ], [], ['from_city' => __('من مدينة'), 'to_city' => __('إلى مدينة'), 'base_price' => __('السعر الأساسي'), 'base_weight' => __('الوزن المشمول')]);
        $route = $data['scope'] === 'route';

        return ['name' => $data['name'], 'shipment_type_id' => $data['shipment_type_id'] ?? null, 'party_id' => $data['party_id'] ?? null,
            'scope' => $data['scope'], 'from_city' => $route ? trim($data['from_city']) : null, 'to_city' => $route ? trim($data['to_city']) : null,
            'base_weight' => (float) $data['base_weight'], 'base_price' => (float) $data['base_price'], 'extra_kg_price' => (float) ($data['extra_kg_price'] ?? 0),
            'cod_fee' => (float) ($data['cod_fee'] ?? 0), 'cod_percent' => (float) ($data['cod_percent'] ?? 0),
            'method_fees' => collect(array_keys(ShipmentType::METHODS))->mapWithKeys(fn ($m) => [$m => (float) ($data['method_fees'][$m] ?? 0)])->all(),
            'is_active' => (bool) ($data['is_active'] ?? false)];
    }

    public function storeRate(Request $request): RedirectResponse
    {
        RateCard::create($this->rateData($request) + ['establishment_id' => $request->user()->establishment_id]);

        return back()->with('status', __('أُضيفت قائمة الأسعار.'));
    }

    public function updateRate(Request $request, RateCard $rate): RedirectResponse
    {
        $this->own($request, $rate);
        $rate->update($this->rateData($request));

        return back()->with('status', __('حُفظت قائمة الأسعار.'));
    }

    public function destroyRate(Request $request, RateCard $rate): RedirectResponse
    {
        $this->own($request, $rate);
        $rate->delete();

        return back()->with('status', __('حُذفت قائمة الأسعار.'));
    }
}
