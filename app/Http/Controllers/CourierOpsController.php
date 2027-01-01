<?php

namespace App\Http\Controllers;

use App\Courier\Operations;
use App\Models\CourierRun;
use App\Models\Manifest;
use App\Models\ServicePoint;
use App\Models\Shipment;
use App\Models\ShipmentScan;
use App\Support\Currency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * تشغيل شركة الشحن (TAS-3370، المرحلة 3): المسح في المحطات، وكشوف التحميل، وجولات المندوبين، وإثبات التسليم.
 * المسح يُرسل بـ fetch ويرجع JSON حتى يتتابع القارئ بلا إعادة تحميل.
 */
class CourierOpsController extends Controller
{
    /** المسح والكشوف لموظف الفرز (المخزون) أو التوصيل، والجولات للتوصيل */
    private function floor(Request $request): void
    {
        abort_unless($request->user()->can('stock') || $request->user()->can('deliver'), 403);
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

    private function point(Request $request, $id): ServicePoint
    {
        return ServicePoint::query()->where(['establishment_id' => $request->user()->establishment_id, 'is_active' => true])->findOrFail($id);
    }

    /** نتيجة المسح للشاشة */
    private function scanned(Shipment $s, array $extra = []): JsonResponse
    {
        return response()->json($extra + [
            'number' => $s->number, 'status' => $s->statusLabel(), 'receiver' => $s->receiver_name, 'city' => $s->receiver_city,
            'method' => $s->methodLabel(), 'pieces' => $s->pieces_count, 'url' => route('courier.shipments.show', $s),
        ]);
    }

    // ── المسح في المحطة ──

    public function scan(Request $request): View
    {
        $this->floor($request);
        $points = $this->points($request);
        $point = $points->firstWhere('id', (int) $request->query('point')) ?? $points->first();
        $recent = $point ? ShipmentScan::query()->where(['service_point_id' => $point->id, 'kind' => 'inbound'])
            ->whereHas('shipment', fn ($q) => $q->where('establishment_id', $request->user()->establishment_id))
            ->with(['shipment', 'piece', 'user'])->latest('id')->limit(30)->get() : collect();

        return view('courier.scan', ['points' => $points, 'point' => $point, 'recent' => $recent]);
    }

    public function inbound(Request $request): JsonResponse
    {
        $this->floor($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:40'], 'point' => ['required', 'integer']]);
        $r = Operations::inbound($request->user()->establishment, $data['code'], $this->point($request, $data['point']), $request->user());

        return $this->scanned($r['shipment'], ['scanned' => $r['scanned'], 'total' => $r['total'], 'changed' => $r['changed']]);
    }

    // ── كشوف التحميل ──

    public function manifests(Request $request): View
    {
        $this->floor($request);
        $estId = $request->user()->establishment_id;
        $status = isset(Manifest::STATUSES[$request->query('status')]) ? $request->query('status') : null;

        return view('courier.manifests', [
            'manifests' => Manifest::query()->where('establishment_id', $estId)->when($status, fn ($q) => $q->where('status', $status))
                ->with(['from', 'to'])->withCount('shipments')->latest('id')->paginate(30)->withQueryString(),
            'status' => $status, 'points' => $this->points($request),
            'counts' => Manifest::query()->where('establishment_id', $estId)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function storeManifest(Request $request): RedirectResponse
    {
        $this->floor($request);
        $data = $request->validate([
            'from_point_id' => ['required', 'integer'], 'to_point_id' => ['required', 'integer'],
            'vehicle' => ['nullable', 'string', 'max:40'], 'driver_name' => ['nullable', 'string', 'max:120'], 'note' => ['nullable', 'string', 'max:250'],
        ]);
        $m = Operations::openManifest($request->user()->establishment, $this->point($request, $data['from_point_id']), $this->point($request, $data['to_point_id']), $data, $request->user());

        return redirect()->route('courier.manifests.show', $m)->with('status', __('فُتح الكشف :number. امسح القطع لتحميلها.', ['number' => $m->number]));
    }

    public function manifest(Request $request, Manifest $manifest): View
    {
        $this->floor($request);
        $this->own($request, $manifest);
        $manifest->load(['from', 'to', 'creator', 'shipments.destination']);

        return view('courier.manifest', ['m' => $manifest]);
    }

    public function loadManifest(Request $request, Manifest $manifest): JsonResponse
    {
        $this->floor($request);
        $this->own($request, $manifest);
        $s = Operations::load($manifest, $request->validate(['code' => ['required', 'string', 'max:40']])['code'], $request->user());

        return $this->scanned($s, ['count' => $manifest->shipments()->count()]);
    }

    public function unloadManifest(Request $request, Manifest $manifest, Shipment $shipment): RedirectResponse
    {
        $this->floor($request);
        $this->own($request, $manifest);
        // الشحنة من هذا الكشف فقط، فلا يُكشف رقم شحنة خارجه أو من منشأة أخرى
        abort_unless($manifest->shipments()->whereKey($shipment->id)->exists(), 404);
        Operations::unload($manifest, $shipment);

        return back()->with('status', __('أُخرجت الشحنة :number من الكشف.', ['number' => $shipment->number]));
    }

    public function dispatchManifest(Request $request, Manifest $manifest): RedirectResponse
    {
        $this->floor($request);
        $this->own($request, $manifest);
        Operations::dispatch($manifest, $request->user());

        return back()->with('status', __('أُرسل الكشف :number بـ :n شحنة إلى «:point».', ['number' => $manifest->number, 'n' => $manifest->shipments()->count(), 'point' => $manifest->to->displayName()]));
    }

    public function receiveManifest(Request $request, Manifest $manifest): JsonResponse
    {
        $this->floor($request);
        $this->own($request, $manifest);
        $r = Operations::receive($manifest, $request->validate(['code' => ['required', 'string', 'max:40']])['code'], $request->user());

        return $this->scanned($r['shipment'], ['scanned' => $r['scanned'], 'total' => $r['total'],
            'received' => $manifest->shipments()->wherePivotNotNull('received_at')->count(), 'count' => $manifest->shipments()->count()]);
    }

    public function closeManifest(Request $request, Manifest $manifest): RedirectResponse
    {
        $this->floor($request);
        $this->own($request, $manifest);
        $missing = Operations::close($manifest, $request->user());

        return back()->with($missing ? 'warning' : 'status', $missing
            ? __('أُغلق الكشف :number، ولم تصل :n شحنة: :list.', ['number' => $manifest->number, 'n' => count($missing), 'list' => implode('، ', $missing)])
            : __('أُغلق الكشف :number ووصلت كل شحناته.', ['number' => $manifest->number]));
    }

    /** طباعة الكشف (A4) ليوقّع عليه السائق والمستلم */
    public function printManifest(Request $request, Manifest $manifest): View
    {
        $this->floor($request);
        $this->own($request, $manifest);
        $manifest->load(['from', 'to', 'creator', 'establishment', 'shipments']);

        return view('courier.manifest-print', ['m' => $manifest]);
    }

    // ── جولات المندوبين ──

    public function runs(Request $request): View
    {
        $est = $request->user()->establishment;
        $status = isset(CourierRun::STATUSES[$request->query('status')]) ? $request->query('status') : null;

        return view('courier.runs', [
            'runs' => CourierRun::query()->where('establishment_id', $est->id)->when($status, fn ($q) => $q->where('status', $status))
                ->with(['driver', 'point'])->withCount('shipments')->latest('id')->paginate(30)->withQueryString(),
            'status' => $status, 'points' => $this->points($request), 'drivers' => Operations::drivers($est), 'cur' => Currency::symbol($est->currency),
            'counts' => CourierRun::query()->where('establishment_id', $est->id)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function storeRun(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $data = $request->validate([
            'driver_id' => ['required', 'integer', Rule::exists('users', 'id')->where('establishment_id', $est->id)],
            'service_point_id' => ['required', 'integer'],
        ]);
        $run = Operations::openRun($est, $est->users()->findOrFail($data['driver_id']), $this->point($request, $data['service_point_id']), $request->user());

        return redirect()->route('courier.runs.show', $run)->with('status', __('فُتحت الجولة :number. امسح الشحنات لإسنادها.', ['number' => $run->number]));
    }

    public function run(Request $request, CourierRun $run): View
    {
        $this->own($request, $run);
        $run->load(['driver', 'point', 'shipments.type']);

        return view('courier.run', ['r' => $run, 'cur' => Currency::symbol($request->user()->establishment->currency)]);
    }

    public function assign(Request $request, CourierRun $run): JsonResponse
    {
        $this->own($request, $run);
        $s = Operations::assign($run, $request->validate(['code' => ['required', 'string', 'max:40']])['code'], $request->user());

        return $this->scanned($s, ['count' => $run->shipments()->count()]);
    }

    public function unassign(Request $request, CourierRun $run, Shipment $shipment): RedirectResponse
    {
        $this->own($request, $run);
        Operations::unassign($run, $shipment);

        return back()->with('status', __('أُخرجت الشحنة :number من الجولة.', ['number' => $shipment->number]));
    }

    public function startRun(Request $request, CourierRun $run): RedirectResponse
    {
        $this->own($request, $run);
        Operations::start($run, $request->user());

        return back()->with('status', __('خرجت الجولة :number، وأُرسل للمستلمين رمز التسليم.', ['number' => $run->number]));
    }

    public function closeRun(Request $request, CourierRun $run): RedirectResponse
    {
        $this->own($request, $run);
        $handed = (float) $request->validate(['cod_handed' => ['required', 'numeric', 'min:0', 'max:10000000']])['cod_handed'];
        Operations::closeRun($run, $handed, $request->user());
        $short = $run->shortage();

        return back()->with($short != 0 ? 'warning' : 'status', $short != 0
            ? __('أُغلقت الجولة :number، وبين المحصّل والمسلَّم فرق :amount.', ['number' => $run->number, 'amount' => number_format($short, 2)])
            : __('أُغلقت الجولة :number.', ['number' => $run->number]));
    }

    /** كشف المندوب للطباعة: الشحنات بعناوينها ومبالغ التحصيل، وخانة للتوقيع */
    public function printRun(Request $request, CourierRun $run): View
    {
        $this->own($request, $run);
        $run->load(['driver', 'point', 'establishment', 'shipments']);

        return view('courier.run-print', ['r' => $run, 'cur' => Currency::symbol($run->establishment->currency)]);
    }

    // ── التسليم ──

    public function deliver(Request $request, Shipment $shipment): RedirectResponse
    {
        $this->own($request, $shipment);
        $data = $request->validate([
            'recipient_name' => ['nullable', 'string', 'max:120'], 'relation' => ['nullable', Rule::in(array_keys(Operations::RELATIONS))],
            'code' => ['nullable', 'string', 'max:10'], 'id_number' => ['nullable', 'string', 'max:30'],
            'cod_method' => ['nullable', Rule::in(array_keys(Operations::COD_METHODS))],
            'signature' => ['nullable', 'string'], 'photo' => ['nullable', 'image', 'max:8192'],
            'lat' => ['nullable', 'numeric'], 'lng' => ['nullable', 'numeric'],
        ]);
        Operations::deliver($shipment, $data, $data['signature'] ?? null, $request->file('photo'), $request->user());

        return back()->with('status', __('سُلِّمت الشحنة :number.', ['number' => $shipment->number]));
    }

    public function fail(Request $request, Shipment $shipment): RedirectResponse
    {
        $this->own($request, $shipment);
        $note = $request->validate(['note' => ['required', 'string', 'max:250']])['note'];
        Operations::fail($shipment, $note, $request->user());

        return back()->with('status', __('سُجِّل تعذّر تسليم الشحنة :number.', ['number' => $shipment->number]));
    }

    /** صورة التوقيع أو صورة التسليم */
    public function pod(Request $request, Shipment $shipment, string $kind): StreamedResponse
    {
        $this->own($request, $shipment);
        $path = $kind === 'signature' ? $shipment->pod_signature_path : ($kind === 'photo' ? $shipment->pod_photo_path : null);
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }
}
