<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Category;
use App\Models\KitchenStation;
use App\Models\Printer;
use App\Services\Printing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Services\RestaurantOrders;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** أقسام المطبخ: كل قسم يأخذ أصناف تصنيفاته في تذكرة خاصة به، والتصنيف الجاهز لا يُرسل للمطبخ */
class KitchenStationController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment_id;

        return view('restaurant.stations', [
            'stations' => KitchenStation::with(['categories' => fn ($q) => $q->orderBy('name')])->where('establishment_id', $est)->orderBy('sort')->orderBy('id')->get(),
            'categories' => Category::query()->where('establishment_id', $est)->orderBy('name')->get(['id', 'public_id', 'name', 'kitchen_station_id', 'skip_kitchen', 'packaging']),
            'branches' => $this->restaurantBranches($request),
            // طابعات الأقسام (TAS-2886): الحرارية الفعّالة، وطريقة استلام المطبخ العام
            'printers' => Printer::with('branch:id,name')->forUser($request->user())->where('is_active', true)->where('paper', '!=', 'label')->orderBy('name')->get(),
            'main' => Printing::mainKitchen($request->user()->establishment),
            'labels' => \App\Support\OrderLabels::settings($request->user()->establishment), // ملصقات الطلب (TAS-3948)
        ]);
    }

    /** طريقة وصول الطلب إلى المطبخ لكل فرع مطعم (TAS-2969) */
    public function flow(Request $request): RedirectResponse
    {
        $branches = $this->restaurantBranches($request)->keyBy('id');
        $data = $request->validate([
            'flow' => ['required', 'array'], 'flow.*' => ['required', Rule::in(RestaurantOrders::FLOWS)],
            'ticket' => ['nullable', 'array'], 'ticket.*' => ['required', Rule::in(RestaurantOrders::TICKETS)], // شكل تذكرة التحضير (TAS-3704)
        ]);
        foreach ($data['flow'] as $id => $flow) {
            $branches[(int) $id]?->update(['kitchen_flow' => $flow] + (isset($data['ticket'][$id]) ? ['kitchen_ticket' => $data['ticket'][$id]] : []));
        }

        return back()->with('status', __('حُفظت طريقة وصول الطلب إلى المطبخ.'));
    }

    /** فروع المنشأة بنشاط «مطاعم» التي يصل إليها المستخدم */
    private function restaurantBranches(Request $request)
    {
        $user = $request->user();

        return Branch::with('activity')->where('establishment_id', $user->establishment_id)->orderBy('id')->get()
            ->filter(fn ($b) => $b->activity?->mode === 'restaurant' && $user->canAccessBranch($b->id))->values();
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $est = $request->user()->establishment_id;
        DB::transaction(function () use ($data, $est) {
            $station = KitchenStation::create(['establishment_id' => $est, 'name' => trim($data['name']), 'receive' => $data['receive'], 'printer_id' => $data['printer_id'],
                'sort' => (int) KitchenStation::query()->where('establishment_id', $est)->max('sort') + 1]);
            $this->assign($station, $data['categories'] ?? []);
        });

        return redirect()->route('restaurant.stations.index')->with('status', __('أُضيف القسم «:name».', ['name' => $data['name']]));
    }

    public function update(Request $request, KitchenStation $station): RedirectResponse
    {
        $this->own($request, $station);
        $data = $this->validated($request);
        DB::transaction(function () use ($station, $data, $request) {
            $station->update(['name' => trim($data['name']), 'is_active' => $request->boolean('is_active', true), 'receive' => $data['receive'], 'printer_id' => $data['printer_id']]);
            $this->assign($station, $data['categories'] ?? []);
        });

        return redirect()->route('restaurant.stations.index')->with('status', __('حُفظ القسم «:name».', ['name' => $station->name]));
    }

    public function destroy(Request $request, KitchenStation $station): RedirectResponse
    {
        $this->own($request, $station);
        $station->delete(); // تصنيفاته تعود إلى المطبخ العام، والتذاكر السابقة تبقى

        return back()->with('status', __('حُذف القسم «:name». تصنيفاته تُرسل الآن إلى المطبخ العام.', ['name' => $station->name]));
    }

    /** التصنيفات الجاهزة التي لا تُرسل إلى المطبخ (المياه، المعلبات…) */
    public function skip(Request $request): RedirectResponse
    {
        $data = $request->validate(['categories' => ['nullable', 'array'], 'categories.*' => ['integer']]);
        $est = $request->user()->establishment_id;
        $ids = array_map('intval', $data['categories'] ?? []);
        Category::query()->where('establishment_id', $est)->update(['skip_kitchen' => false]);
        Category::query()->where('establishment_id', $est)->whereIn('id', $ids)->update(['skip_kitchen' => true]);

        return back()->with('status', __('حُفظت التصنيفات التي لا تُرسل إلى المطبخ.'));
    }

    /** طريقة استلام المطبخ العام (التذاكر بلا قسم) في إعدادات المنشأة */
    public function main(Request $request): RedirectResponse
    {
        $data = $this->receiveRules($request, $request->validate($this->receiveRules($request)));
        $est = $request->user()->establishment;
        $est->update(['settings' => array_merge($est->settings ?? [], ['kitchen_main' => ['receive' => $data['receive'], 'printer_id' => $data['printer_id']]])]);

        return back()->with('status', __('حُفظت وجهة تذاكر المطبخ العام.'));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'is_active' => ['nullable', 'boolean'],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['integer'],
        ] + $this->receiveRules($request), [], ['name' => __('اسم القسم'), 'printer_id' => __('الطابعة')]);

        return $this->receiveRules($request, $data);
    }

    /**
     * الاستلام على الشاشة أو الطابعة أو الاثنين (TAS-2886): الطابعة إجبارية مع الطابعة، ومن طابعات المنشأة.
     * بلا $data تُرجع القواعد، ومعها تُرجع البيانات مضبوطة (الشاشة بلا طابعة).
     */
    private function receiveRules(Request $request, ?array $data = null): array
    {
        if ($data === null) {
            return [
                'receive' => ['nullable', Rule::in(array_keys(Printing::RECEIVE))],
                'printer_id' => ['nullable', 'required_if:receive,printer,both', 'integer', Rule::in(Printer::forUser($request->user())->pluck('id')->all())],
            ];
        }
        $data['receive'] ??= 'screen';
        $data['printer_id'] = $data['receive'] === 'screen' ? null : (int) $data['printer_id'];

        return $data;
    }

    /** التصنيف في قسم واحد: المختار ينتقل إلى هذا القسم، والذي أُلغي اختياره يعود إلى المطبخ العام */
    private function assign(KitchenStation $station, array $ids): void
    {
        $ids = array_map('intval', $ids);
        Category::query()->where('kitchen_station_id', $station->id)->whereNotIn('id', $ids ?: [0])->update(['kitchen_station_id' => null]);
        Category::query()->where('establishment_id', $station->establishment_id)->whereIn('id', $ids)->update(['kitchen_station_id' => $station->id]);
    }

    private function own(Request $request, KitchenStation $station): void
    {
        abort_unless($station->establishment_id === $request->user()->establishment_id, 404);
    }
}
