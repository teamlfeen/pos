<?php

namespace App\Http\Controllers;

use App\Courier\Lockers;
use App\Courier\Shipments;
use App\Models\Party;
use App\Models\ServicePoint;
use App\Models\Shipment;
use App\Models\ShipmentType;
use App\Support\Currency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * شحنات شركة الشحن والتوصيل (TAS-3370، المرحلة 2): القائمة والإنشاء، وصفحة الشحنة بسجلها وتغيير حالتها، وملصقات القطع
 * (100×150)، وصفحة التتبع العامة بالرمز أو برقم البوليصة وآخر أربعة أرقام من جوال المستلم.
 */
class CourierShipmentController extends Controller
{
    private function own(Request $request, Shipment $shipment): void
    {
        abort_unless($shipment->establishment_id === $request->user()->establishment_id, 404);
    }

    public function index(Request $request): View
    {
        $est = $request->user()->establishment;
        $status = isset(Shipment::STATUSES[$request->query('status')]) ? $request->query('status') : null;
        $q = trim((string) $request->query('q'));
        $party = $request->integer('party') ?: null;
        $base = Shipment::query()->where('establishment_id', $est->id)->when($party, fn ($x) => $x->where('party_id', $party));
        $shipments = (clone $base)->with(['type', 'destination'])
            ->when($status, fn ($x) => $x->where('status', $status))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('number', 'like', "%$q%")->orWhere('reference', 'like', "%$q%")
                ->orWhere('receiver_name', 'like', "%$q%")->orWhere('receiver_phone', 'like', "%$q%")->orWhere('sender_name', 'like', "%$q%")))
            ->orderByDesc('id')->paginate(30)->withQueryString();
        $counts = (clone $base)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $points = ServicePoint::query()->where(['establishment_id' => $est->id, 'is_active' => true])->orderBy('type')->orderBy('code')->get();

        return view('courier.shipments', [
            'shipments' => $shipments, 'status' => $status, 'q' => $q, 'counts' => $counts, 'cur' => Currency::symbol($est->currency),
            'types' => ShipmentType::query()->where(['establishment_id' => $est->id, 'is_active' => true])->orderBy('sort')->orderBy('id')->get(),
            'points' => $points,
            'parties' => Party::query()->where(['establishment_id' => $est->id, 'is_customer' => true])->orderBy('name')->limit(1000)->get(['id', 'name', 'phone']),
            'cities' => $points->whereNotNull('city')->pluck('city')->unique()->sort()->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $estId = $request->user()->establishment_id;
        $data = $request->validate([
            'shipment_type_id' => ['required', 'integer'],
            'party_id' => ['nullable', 'integer', Rule::exists('parties', 'id')->where('establishment_id', $estId)],
            'reference' => ['nullable', 'string', 'max:60'],
            'sender_name' => ['required', 'string', 'max:120'],
            'sender_phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ]{8,19}$/'],
            'sender_city' => ['required', 'string', 'max:80'],
            'sender_national_address' => ['nullable', 'string', 'max:9'],
            'sender_address' => ['nullable', 'string', 'max:250'],
            'receiver_name' => ['required', 'string', 'max:120'],
            'receiver_phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ]{8,19}$/'],
            'receiver_city' => ['required', 'string', 'max:80'],
            'receiver_district' => ['nullable', 'string', 'max:80'],
            'receiver_national_address' => ['nullable', 'string', 'max:9'],
            'receiver_address' => ['nullable', 'string', 'max:250'],
            'method' => ['required', Rule::in(array_keys(ShipmentType::METHODS))],
            'destination_point_id' => ['nullable', 'integer'],
            'origin_point_id' => ['nullable', 'integer'],
            'contents' => ['nullable', 'string', 'max:200'],
            'declared_value' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'cod_amount' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'payer' => ['nullable', Rule::in(array_keys(Shipment::PAYERS))],
            'vet_certificate' => ['nullable', 'boolean'],
            'pieces' => ['required', 'array', 'min:1', 'max:50'],
            'pieces.*.weight' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'pieces.*.length' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'pieces.*.width' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'pieces.*.height' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'pieces.*.description' => ['nullable', 'string', 'max:120'],
        ]);
        $shipment = Shipments::create($request->user()->establishment, $data, $request->user());

        return redirect()->route('courier.shipments.show', $shipment)->with('status', __('أُنشئت الشحنة :number بسعر :price.', ['number' => $shipment->number, 'price' => number_format($shipment->price, 2)]));
    }

    public function show(Request $request, Shipment $shipment): View
    {
        $this->own($request, $shipment);
        $shipment->load(['type', 'party', 'origin', 'destination', 'current', 'pieces', 'events.point', 'events.user', 'creator', 'run', 'driver']);

        return view('courier.shipment', [
            's' => $shipment, 'next' => Shipments::next($shipment), 'cur' => Currency::symbol($request->user()->establishment->currency),
            'points' => ServicePoint::query()->where(['establishment_id' => $shipment->establishment_id, 'is_active' => true])->orderBy('type')->orderBy('code')->get(),
        ]);
    }

    public function status(Request $request, Shipment $shipment): RedirectResponse
    {
        $this->own($request, $shipment);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Shipment::STATUSES))],
            'service_point_id' => ['nullable', 'integer', Rule::exists('service_points', 'id')->where('establishment_id', $shipment->establishment_id)],
            'note' => ['nullable', 'string', 'max:250'],
        ]);
        abort_if($data['status'] === 'cancelled', 422);
        // التسليم بإثباته (المستلم والرمز والتوقيع والتحصيل) من «تسليم الشحنة»، لا بتغيير الحالة
        if ($data['status'] === 'delivered') {
            throw ValidationException::withMessages(['status' => __('سجّل التسليم من «تسليم الشحنة» باسم المستلم ورمز التسليم.')]);
        }
        Shipments::advance($shipment, $data['status'], isset($data['service_point_id']) ? ServicePoint::find($data['service_point_id']) : null, $request->user(), $data['note'] ?? null);

        return back()->with('status', __('الشحنة :number: :status.', ['number' => $shipment->number, 'status' => $shipment->statusLabel()]));
    }

    public function cancel(Request $request, Shipment $shipment): RedirectResponse
    {
        $this->own($request, $shipment);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:250']])['note'] ?? null;
        Shipments::advance($shipment, 'cancelled', null, $request->user(), $note);

        return back()->with('status', __('أُلغيت الشحنة :number.', ['number' => $shipment->number]));
    }

    /** تسليم الشحنة لشركة شريكة توصلها خارج التغطية (المرحلة 6) */
    public function partner(Request $request, Shipment $shipment): RedirectResponse
    {
        $this->own($request, $shipment);
        $data = $request->validate(['partner' => ['required', 'string'], 'partner_awb' => ['required', 'string', 'max:60']]);
        Shipments::handOff($shipment, $data['partner'], $data['partner_awb'], $request->user());

        return back()->with('status', __('سُلِّمت الشحنة :number إلى الشركة الشريكة.', ['number' => $shipment->number]));
    }

    /** ملصقات القطع (100×150 مم، ملصق لكل قطعة)، أو قطعة واحدة بـ ?piece= */
    public function label(Request $request, Shipment $shipment): View
    {
        $this->own($request, $shipment);
        $shipment->load(['type', 'destination', 'origin', 'pieces', 'establishment']);
        $pieces = $request->filled('piece') ? $shipment->pieces->where('seq', (int) $request->query('piece'))->values() : $shipment->pieces;
        abort_if($pieces->isEmpty(), 404);

        return view('courier.label', ['s' => $shipment, 'pieces' => $pieces, 'preview' => $request->boolean('preview')]);
    }

    // ── التتبع العام ──

    public function track(string $token): View
    {
        $shipment = Shipment::query()->where('token', $token)->with(['establishment', 'type', 'destination', 'events.point', 'run', 'compartment'])->firstOrFail();

        return view('courier.track', ['s' => $shipment, 'lockers' => Lockers::redirectOptions($shipment)]);
    }

    /** المستلم يمدد حفظ شحنته في الخزانة يومًا (مرة واحدة) */
    public function extend(string $token): RedirectResponse
    {
        $s = Shipment::query()->where('token', $token)->firstOrFail();
        Lockers::extend($s);

        return back()->with('status', __('مُدّد الحفظ حتى :date.', ['date' => $s->hold_until->timezone(config('app.display_timezone'))->format('Y-m-d H:i')]));
    }

    /** المستلم يختار خزانة بعد تعذّر التوصيل إلى الباب */
    public function redirect(Request $request, string $token): RedirectResponse
    {
        $s = Shipment::query()->where('token', $token)->with('type')->firstOrFail();
        $point = ServicePoint::query()->where(['establishment_id' => $s->establishment_id, 'public_id' => (string) $request->input('point')])->firstOrFail();
        Lockers::redirect($s, $point);

        return back()->with('status', __('ستصل شحنتك إلى «:point»، ويصلك رمز الفتح برسالة حين تُودع.', ['point' => $point->displayName()]));
    }

    /** البحث برقم البوليصة وآخر أربعة أرقام من جوال المستلم (حتى لا تُكشف بيانات شحنة برقمها وحده) */
    public function lookup(Request $request): View|RedirectResponse
    {
        if (! $request->filled('number')) {
            return view('courier.track', ['s' => null]);
        }
        // الخطأ يعود إلى النموذج الفارغ (لا إلى الرابط نفسه بالاستعلام فيتكرر)
        $number = preg_replace('/\D/', '', (string) $request->query('number'));
        $phone = (string) $request->query('phone');
        $shipment = Shipments::validNumber($number) && preg_match('/^\d{4}$/', $phone) ? Shipment::query()->where('number', $number)->first() : null;
        if (! $shipment || substr(preg_replace('/\D/', '', $shipment->receiver_phone), -4) !== $phone) {
            return redirect()->route('shipment.lookup')->withInput(['number' => $request->query('number')])
                ->withErrors(['number' => __('لم نجد شحنة بهذا الرقم وهذا الجوال.')]);
        }

        return redirect()->route('shipment.track', $shipment->token);
    }
}
