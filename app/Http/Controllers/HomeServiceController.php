<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Location;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\HomeServices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** إعداد الصيانة المنزلية (TAS-3953): الأجهزة وخدماتها وأقل خدمة، وأقل مبلغ للزيارة، ومناطق الخدمة ورسومها، وأوقات الزيارة */
class HomeServiceController extends Controller
{
    private function guard(Request $request): User
    {
        $u = $request->user();
        abort_unless($u->can('settings'), 403);

        return $u;
    }

    private function center(User $u): ?Location
    {
        $c = HomeServices::center($u->establishment_id);

        return $c && $u->branchIds()->contains($c->branch_id) ? $c : null;
    }

    public function index(Request $request): View
    {
        $u = $this->guard($request);
        $center = $this->center($u);
        $store = OnlineStore::where('establishment_id', $u->establishment_id)->orderBy('id')->first();

        return view('work-orders.home', [
            'center' => $center,
            'settings' => $center ? HomeServices::settings($center) : HomeServices::DEFAULTS,
            'origin' => $center ? HomeServices::origin($center) : null,
            'booking' => $center?->booking(),
            'categories' => Category::where('establishment_id', $u->establishment_id)->orderBy('sort')->orderBy('id')->get(['id', 'public_id', 'name', 'name_en']),
            'services' => Product::where('establishment_id', $u->establishment_id)->where('type', 'service')->where('is_active', true)->whereNotNull('category_id')
                ->whereNotIn('sku', ['HS-VISIT', 'HS-MIN', 'WO-LABOUR', 'DELIVERY'])->orderBy('price')->get(['id', 'public_id', 'name', 'price', 'category_id', 'warranty_months'])->groupBy('category_id'),
            'branches' => $u->establishment->branches()->whereIn('id', $u->branchIds())->orderBy('id')->get(['id', 'public_id', 'name']),
            'link' => $store && $center ? route('store.services', $store->slug) : null,
            'today' => $center ? HomeServices::todayCount($center) : 0,
        ]);
    }

    /** إنشاء مركز الصيانة المنزلية في فرع (مرة واحدة) */
    public function create(Request $request): RedirectResponse
    {
        $u = $this->guard($request);
        abort_if($this->center($u), 422);
        $data = $request->validate(['branch_id' => ['required', 'integer', Rule::in($u->branchIds()->all())]]);
        Location::create(['branch_id' => (int) $data['branch_id'], 'type' => 'service_center', 'service_kind' => 'home', 'code' => 'HS1', 'name' => 'الصيانة المنزلية', 'is_sellable' => false,
            'settings' => ['booking' => ['on' => true, 'from' => '09:00', 'to' => '21:00', 'slot' => 120, 'capacity' => 2, 'days' => [0, 1, 2, 3, 4, 6]]]]);

        return back()->with('status', __('أُنشئ مركز الصيانة المنزلية. اختر الأجهزة وخدماتها، ثم مناطق الخدمة.'));
    }

    public function save(Request $request): RedirectResponse
    {
        $u = $this->guard($request);
        $center = $this->center($u) ?? abort(404);
        $data = $request->validate([
            'devices' => ['nullable', 'array', 'max:'.HomeServices::MAX_DEVICES], 'devices.*.on' => ['nullable', 'boolean'],
            'devices.*.category_id' => ['required', 'integer'], 'devices.*.base_product_id' => ['nullable', 'integer'],
            'min_visit' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'zones' => ['nullable', 'string', 'max:20000'], 'lat' => ['nullable', 'numeric', 'between:-90,90'], 'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'booking.on' => ['nullable', 'boolean'], 'booking.from' => ['required', 'date_format:H:i'], 'booking.to' => ['required', 'date_format:H:i', 'after:booking.from'],
            'booking.slot' => ['required', 'integer', Rule::in([30, 60, 90, 120, 180, 240])], 'booking.capacity' => ['required', 'integer', 'min:1', 'max:50'],
            'booking.days' => ['nullable', 'array'], 'booking.days.*' => ['integer', 'between:0,6'],
        ], ['booking.to.after' => __('نهاية الدوام بعد بدايته.')]);
        HomeServices::save($center, [
            'devices' => array_values(array_filter($data['devices'] ?? [], fn ($d) => ! empty($d['on']))),
            'min_visit' => $data['min_visit'] ?? 0,
            'zones' => (array) json_decode((string) ($data['zones'] ?? '[]'), true),
            'origin' => ['lat' => $data['lat'] ?? null, 'lng' => $data['lng'] ?? null],
        ]);
        $b = $data['booking'];
        $center->update(['settings' => array_merge($center->fresh()->settings ?? [], ['booking' => [
            'on' => $request->boolean('booking.on'), 'from' => $b['from'], 'to' => $b['to'], 'slot' => (int) $b['slot'], 'capacity' => (int) $b['capacity'],
            'days' => array_values(array_unique(array_map('intval', $b['days'] ?? []))),
        ]])]);

        return back()->with('status', __('حُفظ إعداد الصيانة المنزلية.'));
    }

    /** فتح أمر ضمان من صفحة الأمر المنجز */
    public function warranty(Request $request, WorkOrder $order, HomeServices $home): RedirectResponse
    {
        $u = $request->user();
        abort_unless(($u->can('sell') || $u->can('request-invoice')) && $order->establishment_id === $u->establishment_id && $u->branchIds()->contains($order->branch_id), 404);
        $data = $request->validate(['problem' => ['required', 'string', 'min:3', 'max:2000']]);
        $claim = $home->warrantyClaim($order, $data['problem'], $u->id);

        return redirect()->route('work-orders.show', $claim)->with('status', __('فُتح أمر الضمان :number.', ['number' => $claim->number]));
    }
}
