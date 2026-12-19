<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockCount;
use App\Services\StockCountService;
use App\Support\DateRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** جرد المخزون: قائمة الجلسات، العد بالباركود، الاعتماد كتسوية، وطباعة ورقة الجرد وتقرير الفروقات */
class StockCountController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('stock-count'), 403);
        $locations = Location::with('branch')->whereIn('branch_id', $user->branchIds())->where('is_active', true)->get();
        $range = DateRange::fromRequest($request, 'month');

        $filtered = StockCount::where('establishment_id', $user->establishment_id)->whereIn('location_id', $locations->pluck('id'))
            ->whereBetween('created_at', $range->between())
            ->when($request->integer('location'), fn ($q, $v) => $q->where('location_id', $v))
            ->when(array_key_exists((string) $request->query('status'), StockCount::STATUSES), fn ($q) => $q->where('status', $request->query('status')))
            ->when(trim((string) $request->query('q')), fn ($q, $v) => $q->where('number', 'like', "%{$v}%"));
        $approved = (clone $filtered)->where('status', 'approved');

        return view('stock-counts', [
            'range' => $range,
            'stats' => [
                'count' => (clone $filtered)->count(),
                'open' => StockCount::whereIn('location_id', $locations->pluck('id'))->where('status', 'open')->count(),
                'short' => (float) (clone $approved)->sum('shortage_value'),
                'plus' => (float) (clone $approved)->sum('surplus_value'),
            ],
            'counts' => (clone $filtered)->with('location.branch', 'creator', 'category')->withCount([
                'items', 'items as counted_count' => fn ($q) => $q->whereNotNull('counted_quantity'),
            ])->latest('id')->paginate(20)->withQueryString(),
            'locations' => $locations,
            'categories' => Category::where('establishment_id', $user->establishment_id)->orderBy('name')->get(['id', 'public_id', 'name']),
        ]);
    }

    public function store(Request $request, StockCountService $service): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('stock-count'), 403);
        $data = $request->validate([
            'location_id' => ['required', 'integer'],
            'scope' => ['required', 'in:full,category,storage'],
            'category_id' => ['nullable', 'required_if:scope,category', 'integer'],
            'storage' => ['nullable', 'required_if:scope,storage', Rule::in(array_keys(Product::STORAGE))],
            'blind' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $location = Location::with('branch')->whereIn('branch_id', $user->branchIds())->findOrFail($data['location_id']);
        if ($data['scope'] === 'category') {
            abort_unless(Category::where('establishment_id', $user->establishment_id)->whereKey($data['category_id'])->exists(), 403);
        }
        $count = $service->start($location, $data, $user);

        return redirect()->route('stock-counts.show', $count)->with('status', __('بدأ الجرد :number — الكميات الدفترية محفوظة كما هي الآن.', ['number' => $count->number]));
    }

    public function show(Request $request, StockCount $count, StockCountService $service): View
    {
        $this->authorizeCount($request, $count);
        $count->load('location.branch', 'category', 'creator', 'approver', 'canceller', 'items.product.category', 'items.counter');
        // الباركود → [سطر، الكمية] (باركود الكرتون يعد كرتون)
        $productIds = $count->items->pluck('product_id');
        $byProduct = $count->items->keyBy('product_id');
        $codes = [];
        foreach ($count->items as $i) {
            $codes[$i->product->sku] = [$i->id, 1];
        }
        foreach (DB::table('product_barcodes')->whereIn('product_id', $productIds)->get(['product_id', 'barcode', 'quantity']) as $b) {
            $codes[$b->barcode] = [$byProduct[$b->product_id]->id, (float) $b->quantity];
        }
        foreach (DB::table('product_units')->whereIn('product_id', $productIds)->whereNotNull('barcode')->get(['product_id', 'barcode', 'factor']) as $u) {
            $codes[$u->barcode] = [$byProduct[$u->product_id]->id, (float) $u->factor];
        }

        return view('stock-count', [
            'c' => $count,
            'summary' => $count->summary(),
            'moved' => $count->isOpen() ? $service->movedSince($count) : collect(),
            'codes' => $codes,
            'showSystem' => ! $count->blind || ! $count->isOpen() || $request->boolean('reveal'),
        ]);
    }

    public function update(Request $request, StockCount $count, StockCountService $service): RedirectResponse
    {
        $this->authorizeCount($request, $count);
        $data = $request->validate([
            'lines' => ['required', 'array'],
            'lines.*.qty' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'lines.*.note' => ['nullable', 'string', 'max:255'],
        ]);
        $changed = $service->record($count, $data['lines'], $request->user());

        return back()->with('status', $changed ? __('تم حفظ العد (:count سطر).', ['count' => $changed]) : __('لا تغييرات للحفظ.'));
    }

    public function approve(Request $request, StockCount $count, StockCountService $service): RedirectResponse
    {
        $this->authorizeCount($request, $count);
        $request->validate(['zero_uncounted' => ['nullable', 'boolean']]);
        $count = $service->approve($count, $request->user(), $request->boolean('zero_uncounted'));

        return back()->with('status', __('تم اعتماد الجرد :number وترحيل الفروقات للمخزون (عجز :shortage · زيادة :surplus).', ['number' => $count->number, 'shortage' => number_format($count->shortage_value, 2), 'surplus' => number_format($count->surplus_value, 2)]));
    }

    public function cancel(Request $request, StockCount $count, StockCountService $service): RedirectResponse
    {
        $this->authorizeCount($request, $count);
        $service->cancel($count, $request->user());

        return back()->with('status', __('تم إلغاء الجرد :number بدون أي تغيير على المخزون.', ['number' => $count->number]));
    }

    /** sheet = ورقة العد الفارغة للطباعة، report = تقرير الفروقات */
    public function print(Request $request, StockCount $count, string $type): View
    {
        $this->authorizeCount($request, $count);
        $count->load('location.branch', 'category', 'creator', 'approver', 'items.product.category');

        return view('stock-count-print', [
            'c' => $count,
            'type' => $type,
            'est' => $request->user()->establishment,
            'summary' => $count->summary(),
            'showSystem' => $type === 'report' || ! $count->blind,
        ]);
    }

    private function authorizeCount(Request $request, StockCount $count): void
    {
        $user = $request->user();
        abort_unless($user->can('stock-count') && $count->establishment_id === $user->establishment_id && $user->branchIds()->contains($count->branch_id), 403);
    }
}
