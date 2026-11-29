<?php

namespace App\Http\Controllers;

use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\Promotion;
use App\Services\OnlineOrderService;
use App\Services\PriceLists;
use App\Services\Pricing;
use App\Services\Promotions;
use App\Services\Reservations;
use App\Services\SaleService;
use App\Services\Tax;
use App\Support\Barcode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** المتجر الإلكتروني العام (بدون دخول): الكتالوج والسلة والطلب وتتبعه */
class StorefrontController extends Controller
{
    public function __construct(private readonly OnlineOrderService $orders) {}

    public function show(string $slug): View
    {
        $store = $this->store($slug);

        return view('store.front', ['store' => $store, 'est' => $store->establishment, 'products' => $this->catalog($store),
            'zones' => $store->delivery ? $store->activeZones->each->setRelation('store', $store) : collect(),
            'hasCodes' => Promotion::where('establishment_id', $store->establishment_id)->where('is_active', true)->whereNotNull('code')->exists()]);
    }

    /** حساب السلة على الخادم (العروض ورسوم التوصيل) — نفس اللي بينحفظ في الطلب */
    public function quote(Request $request, string $slug, SaleService $sales): JsonResponse
    {
        $store = $this->store($slug);
        $data = $request->validate(['items' => ['required', 'array', 'max:'.OnlineOrderService::MAX_LINES], 'items.*.product_id' => ['required', 'integer'], 'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:10000'], 'fulfilment' => ['nullable', 'in:pickup,delivery'], 'zone_id' => ['nullable', 'integer'], 'promo_code' => ['nullable', 'string', 'max:40']]);
        // كود الخصم: الخطأ يُعرض تحت الخانة والسلة تُحسب بدونه
        [$promo, $codeError] = filled($data['promo_code'] ?? null) ? Promotions::byCode($store->establishment_id, (int) $store->branch_id, $data['promo_code']) : [null, null];
        $fulfilment = $data['fulfilment'] ?? 'pickup';
        // المنطقة الغلط أو الناقصة في الحساب المبدئي = بدون منطقة (الرسالة تطلع عند الإرسال)
        $zone = $fulfilment === 'delivery' ? $store->activeZones()->find($data['zone_id'] ?? 0)?->setRelation('store', $store) : null;
        $zoned = $fulfilment === 'delivery' && $store->activeZones()->exists();
        $ids = OnlineOrderService::catalogQuery($store)->whereIn('id', array_column($data['items'], 'product_id'))->pluck('id')->all();
        $items = array_values(array_filter($data['items'], fn ($i) => in_array((int) $i['product_id'], $ids, true)));
        if (! $items) {
            return response()->json(['lines' => [], 'subtotal' => 0, 'delivery' => 0, 'total' => 0, 'min_order' => $store->minOrderFor($zone), 'zone_required' => $zoned && ! $zone, 'code' => null]);
        }
        $lines = $sales->priceLines($store->establishment, $items, (int) $store->branch_id, PriceLists::forStore($store->establishment_id, (int) $store->branch_id), null, $promo?->code);
        if ($promo && ! in_array($promo->id, array_column($lines, 'promotion_id'), true)) {
            $codeError = __('كود الخصم لا يشمل أصناف السلة.');
        }
        $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);
        $fee = $fulfilment === 'delivery' && ! ($zoned && ! $zone) ? $store->deliveryFeeFor($subtotal, $zone) : 0.0;
        $feeTotal = $fee > 0 ? $sales->priceLines($store->establishment, [['product_id' => OnlineOrderService::deliveryProduct($store->establishment_id)->id, 'quantity' => 1, 'price' => $fee]], (int) $store->branch_id)[0]['line_total'] : 0.0;

        return response()->json([
            'lines' => array_map(fn ($l) => ['product_id' => $l['product_id'], 'total' => $l['line_total'], 'promo' => $l['promotion_name'], 'saving' => $l['promotion_discount']], $lines),
            'subtotal' => $subtotal, 'delivery' => $feeTotal, 'total' => round($subtotal + $feeTotal, 2),
            'min_order' => $store->minOrderFor($zone),
            'free_over' => $zone ? $zone->freeOver() : ($store->free_delivery_over !== null ? (float) $store->free_delivery_over : null),
            'zone_required' => $zoned && ! $zone,
            'code' => filled($data['promo_code'] ?? null) ? ['ok' => ! $codeError, 'message' => $codeError ?? __('تم تطبيق «:name».', ['name' => $promo->name])] : null,
        ]);
    }

    public function order(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        if (filled($request->input('website'))) {
            abort(422); // حقل مخفي: الروبوتات تعبّيه
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'fulfilment' => ['required', 'in:pickup,delivery'],
            'address' => ['nullable', 'string', 'max:500'],
            'zone_id' => ['nullable', 'integer'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'notes' => ['nullable', 'string', 'max:500'],
            'consent' => ['accepted'],
            'items' => ['required', 'array', 'min:1', 'max:'.OnlineOrderService::MAX_LINES],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:10000'],
            'promo_code' => ['nullable', 'string', 'max:40'],
        ], ['consent.accepted' => 'وافق على استخدام بياناتك لتنفيذ الطلب.']);
        unset($data['consent']);
        $order = $this->orders->place($store, $data);

        return response()->json(['number' => $order->number, 'url' => \App\Support\StoreDomain::route('store.track', $order->public_token)], 201);
    }

    public function track(string $token): View
    {
        $order = OnlineOrder::with('items', 'store.establishment', 'store.branch', 'invoice:id,public_id,public_token,number')->where('public_token', $token)->firstOrFail();

        return view('store.track', ['order' => $order, 'store' => $order->store, 'est' => $order->store->establishment, 'qr' => Barcode::qrDataUri(\App\Support\StoreDomain::route('store.track', $token), 160)]);
    }

    public function cancel(Request $request, string $token): RedirectResponse
    {
        $order = OnlineOrder::where('public_token', $token)->firstOrFail();
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']]);
        try {
            $this->orders->cancel($order, ($data['reason'] ?? null) ?: 'ألغاه العميل');
        } catch (ValidationException) {
            return back()->with('error', __('بدأ الفرع تجهيز طلبك — للإلغاء تواصل مع الفرع.'));
        }

        return back()->with('status', __('تم إلغاء الطلب.'));
    }

    private function store(string $slug): OnlineStore
    {
        return OnlineStore::with('establishment', 'branch', 'location')->where('slug', $slug)->firstOrFail();
    }

    /** الأصناف للعرض: السعر شامل الضريبة، والمتوفر في موقع المتجر بعد المحجوز */
    private function catalog(OnlineStore $store): array
    {
        $est = $store->establishment;
        $products = OnlineOrderService::catalogQuery($store)->with('category:id,public_id,name', 'taxRate', 'branchPrices', 'parent:id,name,image_path', 'components')->orderBy('name')->get()
            ->reject(fn (Product $p) => $p->isBundle() && $p->components->isEmpty());
        $stocked = $products->filter(fn (Product $p) => $p->isStocked())->pluck('id')->all();
        $avail = $stocked ? Reservations::available($store->location_id, $stocked) : [];
        $levels = DB::table('stock_levels')->where('location_id', $store->location_id)->pluck('quantity', 'product_id');

        $list = PriceLists::forStore($store->establishment_id, (int) $store->branch_id);

        return $products->map(function (Product $p) use ($est, $store, $avail, $levels, $list) {
            $base = $p->salePrice(null, (int) $store->branch_id);
            $price = $list?->priceFor($p, null, 1, $base)['price'] ?? $base;
            $gross = Pricing::line(1, $price, 0, Tax::forSale($p, $est)['vat_rate'], (bool) $est->prices_include_vat)['line_total'];
            $stock = $p->isBundle() ? $p->bundleAvailable($levels) : ($p->isStocked() ? max(0, $avail[$p->id]['available'] ?? 0) : null);

            return [
                'id' => $p->id, 'name' => $p->name, 'img' => $p->imageUrl(), 'parent_id' => $p->parent_id, 'group' => $p->parent?->name, 'variant' => $p->parent_id ? $p->variantLabel() : null,
                'category' => $p->category?->name ?? __('أخرى'), 'unit' => Product::unitLabel($p->unit), 'price' => $gross,
                'stock' => $stock, // null = خدمة بدون مخزون
            ];
        })->filter(fn ($p) => $p['price'] > 0)->values()->all();
    }
}
