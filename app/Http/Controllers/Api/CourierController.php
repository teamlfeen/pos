<?php

namespace App\Http\Controllers\Api;

use App\Courier\Operations;
use App\Http\Controllers\Controller;
use App\Models\CourierRun;
use App\Models\Manifest;
use App\Models\ServicePoint;
use App\Models\Shipment;
use App\Support\Addons;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * شركة الشحن في تطبيق الموظف (TAS-3370، المرحلة 4): جولة المندوب وتسليم شحناتها بالإثبات، والمسح في المحطة، وكشوف التحميل.
 * المنطق كله في App\Courier\Operations كما في لوحة التحكم، والمندوب يرى جولته وحده.
 */
class CourierController extends Controller
{
    private function floor(Request $request): void
    {
        $u = $request->user();
        // مختارة صراحة: المنشآت القديمة (null = كل الإضافات) لا تظهر لها «الشحنات» في التطبيق
        abort_unless(Addons::chosen($u->establishment, 'courier') && Addons::on($u->establishment, 'courier'), 404);
        abort_unless($u->can('stock') || $u->can('deliver'), 403);
    }

    private function own(Request $request, $model): void
    {
        abort_unless($model->establishment_id === $request->user()->establishment_id, 404);
    }

    private function points(Request $request)
    {
        return ServicePoint::query()->where(['establishment_id' => $request->user()->establishment_id, 'is_active' => true])
            ->orderByRaw("CASE type WHEN 'hub' THEN 0 WHEN 'branch' THEN 1 WHEN 'point' THEN 2 ELSE 3 END")->orderBy('code')->get();
    }

    private function place(?ServicePoint $p): ?array
    {
        return $p ? ['key' => $p->public_id, 'name' => $p->displayName(), 'type' => $p->type] : null;
    }

    /** الجولة المفتوحة أو الخارجة للمندوب */
    private function myRun(Request $request): ?CourierRun
    {
        return CourierRun::query()->where(['establishment_id' => $request->user()->establishment_id, 'driver_id' => $request->user()->id])
            ->whereIn('status', ['open', 'out'])->with(['point', 'shipments.type'])->latest('id')->first();
    }

    private function run(CourierRun $r): array
    {
        return ['key' => $r->public_id, 'number' => $r->number, 'status' => $r->status, 'status_label' => $r->statusLabel(), 'point' => $this->place($r->point),
            'cod_expected' => round((float) ($r->status === 'open' ? $r->shipments->sum('cod_amount') : $r->cod_expected), 2), 'cod_collected' => (float) $r->cod_collected,
            'shipments' => $r->shipments->map(fn (Shipment $s) => $this->shipment($s))->values()];
    }

    private function shipment(Shipment $s): array
    {
        $extra = $s->extra ?? [];
        $last = $s->status === 'failed' ? $s->events()->reorder('id', 'desc')->value('note') : null;

        return ['key' => $s->public_id, 'number' => $s->number, 'status' => $s->status, 'status_label' => $s->statusLabel(),
            'receiver' => ['name' => $s->receiver_name, 'phone' => $s->receiver_phone, 'city' => $s->receiver_city, 'district' => $s->receiver_district,
                'national_address' => $s->receiver_national_address, 'address' => $s->receiver_address],
            'type' => $s->type?->displayName(), 'pieces' => $s->pieces_count, 'contents' => $s->contents,
            'cod_amount' => (float) $s->cod_amount, 'cod_method' => $s->cod_method, 'note' => $last,
            'needs' => ['signature' => ! empty($extra['signature']), 'photo' => ! empty($extra['photo']), 'id_check' => ! empty($extra['id_check'])]];
    }

    /** نتيجة المسح للتطبيق */
    private function scanned(Shipment $s, array $extra = []): JsonResponse
    {
        return response()->json(['data' => $extra + ['key' => $s->public_id, 'number' => $s->number, 'status' => $s->statusLabel(),
            'receiver' => $s->receiver_name, 'city' => $s->receiver_city, 'method' => $s->methodLabel(), 'pieces' => $s->pieces_count]]);
    }

    public function index(Request $request): JsonResponse
    {
        $this->floor($request);
        $run = $request->user()->can('deliver') ? $this->myRun($request) : null;
        $manifests = Manifest::query()->where('establishment_id', $request->user()->establishment_id)->whereIn('status', ['open', 'dispatched'])
            ->with(['from', 'to'])->withCount(['shipments', 'shipments as received_count' => fn ($q) => $q->whereNotNull('manifest_shipment.received_at')])
            ->latest('id')->limit(30)->get();

        return response()->json(['data' => [
            'points' => $this->points($request)->map(fn ($p) => $this->place($p))->values(),
            'run' => $run ? $this->run($run) : null,
            'manifests' => $manifests->map(fn (Manifest $m) => ['key' => $m->public_id, 'number' => $m->number, 'status' => $m->status, 'status_label' => $m->statusLabel(),
                'from' => $this->place($m->from), 'to' => $this->place($m->to), 'count' => $m->shipments_count, 'received' => $m->received_count])->values(),
        ]]);
    }

    public function scan(Request $request): JsonResponse
    {
        $this->floor($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:40'], 'point' => ['required', 'string', 'max:40']]);
        $point = ServicePoint::query()->where(['establishment_id' => $request->user()->establishment_id, 'is_active' => true, 'public_id' => $data['point']])->firstOrFail();
        $r = Operations::inbound($request->user()->establishment, $data['code'], $point, $request->user());

        return $this->scanned($r['shipment'], ['scanned' => $r['scanned'], 'total' => $r['total'], 'changed' => $r['changed'], 'compartment' => $r['compartment'] ?? null]);
    }

    /** موظف نقطة الاستلام يمسح بوليصة المستلم ليسلّمها: الشحنة بشروط تسليمها */
    public function lookup(Request $request): JsonResponse
    {
        $this->floor($request);
        abort_unless($request->user()->can('deliver'), 403);
        [$s] = Operations::resolve($request->user()->establishment, $request->validate(['code' => ['required', 'string', 'max:40']])['code']);

        return response()->json(['data' => $this->shipment($s->load('type')) + ['deliverable' => $s->status === 'ready_for_pickup',
            'point' => $this->place($s->destination)]]);
    }

    /** التتبع الحي: تطبيق المندوب يرسل موقعه أثناء جولته الخارجة (يحفظ آخر موقع فقط) */
    public function ping(Request $request): JsonResponse
    {
        $this->floor($request);
        abort_unless($request->user()->can('deliver'), 403);
        $data = $request->validate(['lat' => ['required', 'numeric', 'between:-90,90'], 'lng' => ['required', 'numeric', 'between:-180,180']]);
        $run = CourierRun::query()->where(['establishment_id' => $request->user()->establishment_id, 'driver_id' => $request->user()->id, 'status' => 'out'])
            ->latest('id')->first();
        $run?->forceFill(['last_lat' => round((float) $data['lat'], 7), 'last_lng' => round((float) $data['lng'], 7), 'last_ping_at' => now()])->save();

        // بلا جولة خارجة: يتوقف التطبيق عن الإرسال
        return response()->json(['data' => ['tracking' => (bool) $run]]);
    }

    public function load(Request $request, Manifest $manifest): JsonResponse
    {
        $this->floor($request);
        $this->own($request, $manifest);
        $s = Operations::load($manifest, $request->validate(['code' => ['required', 'string', 'max:40']])['code'], $request->user());

        return $this->scanned($s, ['count' => $manifest->shipments()->count()]);
    }

    public function receive(Request $request, Manifest $manifest): JsonResponse
    {
        $this->floor($request);
        $this->own($request, $manifest);
        $r = Operations::receive($manifest, $request->validate(['code' => ['required', 'string', 'max:40']])['code'], $request->user());

        return $this->scanned($r['shipment'], ['scanned' => $r['scanned'], 'total' => $r['total'],
            'received' => $manifest->shipments()->wherePivotNotNull('received_at')->count(), 'count' => $manifest->shipments()->count()]);
    }

    /** المندوب يبدأ جولته بعد إسناد شحناتها في المحطة */
    public function start(Request $request, CourierRun $run): JsonResponse
    {
        $this->floor($request);
        abort_unless($run->establishment_id === $request->user()->establishment_id && $run->driver_id === $request->user()->id, 404);
        Operations::start($run, $request->user());

        return response()->json(['data' => $this->run($run->load(['point', 'shipments.type']))]);
    }

    /** شحنة في جولة المندوب الخارجة، أو جاهزة للاستلام لمن عنده صلاحية التوصيل */
    private function deliverable(Request $request, Shipment $shipment): void
    {
        $this->floor($request);
        $this->own($request, $shipment);
        abort_unless($request->user()->can('deliver'), 403);
        abort_if($shipment->run_id && $shipment->run?->driver_id !== $request->user()->id, 404);
    }

    public function deliver(Request $request, Shipment $shipment): JsonResponse
    {
        $this->deliverable($request, $shipment);
        $data = $request->validate([
            'recipient_name' => ['nullable', 'string', 'max:120'], 'relation' => ['nullable', Rule::in(array_keys(Operations::RELATIONS))],
            'code' => ['nullable', 'string', 'max:10'], 'id_number' => ['nullable', 'string', 'max:30'],
            'cod_method' => ['nullable', Rule::in(array_keys(Operations::COD_METHODS))],
            'signature' => ['nullable', 'string'], 'photo' => ['nullable', 'image', 'max:8192'],
            'lat' => ['nullable', 'numeric'], 'lng' => ['nullable', 'numeric'],
        ]);
        Operations::deliver($shipment, $data, $data['signature'] ?? null, $request->file('photo'), $request->user());

        return response()->json(['data' => $this->shipment($shipment->refresh())]);
    }

    public function fail(Request $request, Shipment $shipment): JsonResponse
    {
        $this->deliverable($request, $shipment);
        $note = $request->validate(['note' => ['required', 'string', 'max:250']])['note'];
        Operations::fail($shipment, $note, $request->user());

        return response()->json(['data' => $this->shipment($shipment->refresh())]);
    }
}
