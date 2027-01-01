<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\ProductLog;
use App\Platform\PosControls;
use App\Reports\ReportContext;
use App\Reports\Stock\StockMovements;
use App\Services\Preorders;
use App\Services\ProductDuplicator;
use App\Services\StockService;
use App\Support\Addons;
use App\Support\ProductSections;
use App\Support\StoreDomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * أدوات صفحة المنتجات (TAS-3752، مثل قائمة «المزيد» و«خدمات» في سلة وأفضل منها):
 * تكرار المنتج، وقنوات العرض، ولوحة «تتبع المنتج»، والتعديل الجماعي على الأصناف المحددة.
 */
class ProductToolsController extends Controller
{
    /** أقصى عدد أصناف في عملية جماعية واحدة */
    public const BULK_MAX = 500;

    public function duplicate(Request $request, Product $product, ProductDuplicator $duplicator): RedirectResponse
    {
        $this->own($request, $product);
        abort_if($product->parent_id !== null, 404); // المتغير يُكرَّر مع صنفه الأب
        $copy = $duplicator->duplicate($product);

        return redirect()->route('products', ['q' => $copy->sku])
            ->with('status', __('أُنشئت «:name» موقوفة برقم :sku. راجعها ثم فعّلها.', ['name' => $copy->name, 'sku' => $copy->sku]));
    }

    public function channels(Request $request, Product $product): RedirectResponse
    {
        $this->own($request, $product);
        $data = $request->validate(['channels' => ['nullable', 'array'], 'channels.*' => [Rule::in(array_keys(Product::CHANNELS))]]);
        $this->setChannels(collect([$product]), $data['channels'] ?? [], 'updated');

        return back()->with('status', __('حُفظت قنوات عرض «:name».', ['name' => $product->name]));
    }

    /** تتبع المنتج: المبيعات والطلبات وحركات المخزون والتقييمات وسجل التعديلات في صفحة واحدة */
    public function track(Request $request, Product $product): View
    {
        $u = $request->user();
        abort_unless($u->can('stock') && $product->establishment_id === $u->establishment_id && $product->parent_id === null, 404);
        $ids = $product->has_variants ? Product::where('parent_id', $product->id)->pluck('id')->push($product->id)->all() : [$product->id];
        $s = ReportContext::sign();
        $sales = fn () => DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->whereIn('invoice_items.product_id', $ids)->where('invoices.establishment_id', $u->establishment_id)
            ->whereIn('invoices.branch_id', $u->branchIds())->where('invoices.status', 'issued')->whereIn('invoices.kind', Invoice::SALES_KINDS);
        $totals = fn ($q) => $q->selectRaw("COALESCE(SUM($s * invoice_items.quantity * invoice_items.unit_factor), 0) qty, COALESCE(SUM($s * invoice_items.line_total), 0) total, COUNT(DISTINCT invoices.id) invoices")->first();
        $all = $totals($sales());
        $month = $totals($sales()->where('invoices.issued_at', '>=', now()->subDays(30)));
        $returns = (float) $sales()->where('invoices.kind', 'credit_note')->sum(DB::raw('invoice_items.quantity * invoice_items.unit_factor'));

        $orders = fn () => DB::table('online_order_items')->join('online_orders', 'online_orders.id', '=', 'online_order_items.online_order_id')
            ->whereIn('online_order_items.product_id', $ids)->where('online_orders.establishment_id', $u->establishment_id);
        $locs = DB::table('stock_levels')->join('locations', 'locations.id', '=', 'stock_levels.location_id')->join('branches', 'branches.id', '=', 'locations.branch_id')
            ->whereIn('stock_levels.product_id', $ids)->whereIn('locations.branch_id', $u->branchIds())
            ->groupBy('locations.id')->orderBy('locations.id')
            ->selectRaw('MAX(branches.code) branch, MAX(locations.name) location, SUM(stock_levels.quantity) quantity')->get();
        $logs = ProductLog::with('user:id,name')->whereIn('product_id', $ids)->latest('id')->limit(40)->get();
        // أسماء التصنيف والماركة والمورد والضريبة في السجل
        $refs = $logs->flatMap(fn ($l) => collect($l->changes ?? [])->map(fn ($v, $f) => [$f, $v]))->values();
        $idsOf = fn (string $f) => $refs->where(0, $f)->flatMap(fn ($r) => $r[1])->filter(fn ($v) => is_numeric($v))->map(fn ($v) => (int) $v)->unique()->all();
        $names = [
            'category_id' => Category::where('establishment_id', $u->establishment_id)->whereIn('id', $idsOf('category_id'))->pluck('name', 'id')->all(),
            'brand_id' => DB::table('brands')->where('establishment_id', $u->establishment_id)->whereIn('id', $idsOf('brand_id'))->pluck('name', 'id')->all(),
            'preferred_supplier_id' => DB::table('parties')->where('establishment_id', $u->establishment_id)->whereIn('id', $idsOf('preferred_supplier_id'))->pluck('name', 'id')->all(),
            'tax_rate_id' => DB::table('tax_rates')->where('establishment_id', $u->establishment_id)->whereIn('id', $idsOf('tax_rate_id'))->pluck('name', 'id')->all(),
        ];
        $est = $u->establishment;

        return view('products.track', [
            'product' => $product->load('category', 'brand', 'onlineItem'),
            'stats' => [
                'qty' => (float) $all->qty, 'total' => (float) $all->total, 'invoices' => (int) $all->invoices,
                'qty30' => (float) $month->qty, 'total30' => (float) $month->total, 'returns' => $returns,
                'orders' => (int) $orders()->distinct()->count('online_orders.id'),
                'stock' => (float) $locs->sum('quantity'),
            ],
            'months' => $sales()->where('invoices.issued_at', '>=', now()->startOfMonth()->subMonths(5))->get(['invoices.issued_at', 'invoices.kind', 'invoice_items.line_total'])
                ->groupBy(fn ($r) => substr((string) $r->issued_at, 0, 7))->map(fn ($g) => $g->sum(fn ($r) => ($r->kind === 'credit_note' ? -1 : 1) * (float) $r->line_total)),
            'invoices' => $sales()->latest('invoices.issued_at')->limit(15)
                ->get(['invoices.id', 'invoices.public_id', 'invoices.number', 'invoices.kind', 'invoices.issued_at', 'invoice_items.quantity', 'invoice_items.unit_factor', 'invoice_items.line_total']),
            'orders' => $orders()->latest('online_orders.id')->limit(15)
                ->get(['online_orders.id', 'online_orders.public_id', 'online_orders.number', 'online_orders.status', 'online_orders.created_at', 'online_order_items.quantity', 'online_order_items.line_total']),
            'movements' => DB::table('stock_movements')->join('locations', 'locations.id', '=', 'stock_movements.location_id')->join('branches', 'branches.id', '=', 'locations.branch_id')
                ->leftJoin('users', 'users.id', '=', 'stock_movements.user_id')
                ->whereIn('stock_movements.product_id', $ids)->whereIn('locations.branch_id', $u->branchIds())->latest('stock_movements.id')->limit(15)
                ->get(['stock_movements.created_at', 'stock_movements.quantity', 'stock_movements.reason', 'branches.code', 'locations.name as location', 'users.name as user']),
            'reasons' => StockMovements::REASONS,
            'reviews' => DB::table('product_reviews')->whereIn('product_id', $ids)->where('establishment_id', $u->establishment_id)->latest('id')->limit(10)->get(['author', 'rating', 'body', 'created_at']),
            'locs' => $locs, 'logs' => $logs, 'names' => $names,
            'channels' => $this->availableChannels($est),
            'canReports' => $u->can('reports'),
            'storeUrl' => $this->storeUrl($product),
        ]);
    }

    /** التعديل الجماعي: التفعيل والإيقاف، والقنوات، والتصنيف، والسعر (نسبة أو مبلغ)، والشراء المسبق (TAS-3778) على الأصناف المحددة */
    public function bulk(Request $request): RedirectResponse
    {
        $u = $request->user();
        abort_unless($u->can('stock'), 403);
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:'.self::BULK_MAX], 'ids.*' => ['string', 'max:40'],
            'action' => ['required', Rule::in(['activate', 'deactivate', 'channels', 'category', 'price', 'preorder', 'stock'])],
            // المخزون جماعيًا (TAS-3771): تعيين أو إضافة أو تصفير في موقع، بحركة تسوية لكل صنف كالجرد الفردي
            'stock_location_id' => ['required_if:action,stock', 'nullable', Rule::in($u->branchIds()->isEmpty() ? [] : Location::whereIn('branch_id', $u->branchIds())->pluck('id')->all())],
            'stock_mode' => ['required_if:action,stock', 'nullable', Rule::in(['set', 'add', 'zero'])],
            'stock_value' => [Rule::requiredIf(fn () => $request->input('action') === 'stock' && $request->input('stock_mode') !== 'zero'), 'nullable', 'numeric', 'between:-10000000,10000000'],
            'channels' => ['nullable', 'array'], 'channels.*' => [Rule::in(array_keys(Product::CHANNELS))],
            'category_id' => ['required_if:action,category', 'nullable', Rule::exists('categories', 'id')->where('establishment_id', $u->establishment_id)],
            'category_mode' => ['nullable', Rule::in(['primary', 'add'])],
            'price_mode' => ['required_if:action,price', 'nullable', Rule::in(['percent', 'amount', 'set'])],
            'price_value' => ['required_if:action,price', 'nullable', 'numeric', 'between:-100000,1000000'],
            'preorder' => ['required_if:action,preorder', 'nullable', 'boolean'],
            'preorder_eta' => ['nullable', 'date'],
            'preorder_pay' => ['nullable', Rule::in(array_keys(Preorders::PAY))],
            'preorder_deposit' => ['nullable', Rule::requiredIf(fn () => $request->input('action') === 'preorder' && $request->boolean('preorder') && $request->input('preorder_pay') === 'deposit'), 'integer', 'min:1', 'max:99'],
        ], ['ids.required' => __('حدد صنفًا واحدًا على الأقل.')]);
        $products = Product::withTemplates()->where('establishment_id', $u->establishment_id)->whereNull('parent_id')->whereIn('public_id', $data['ids'])->get();
        abort_if($products->isEmpty(), 404);
        abort_if($data['action'] === 'stock' && ! $u->can('stock-count'), 403);
        if ($data['action'] === 'stock' && $data['stock_mode'] === 'set' && (float) $data['stock_value'] < 0) {
            throw ValidationException::withMessages(['stock_value' => __('الرصيد لا يكون سالبًا.')]);
        }

        Product::$logAction = 'bulk';
        try {
            $n = DB::transaction(fn () => match ($data['action']) {
                'activate', 'deactivate' => $products->each(fn (Product $p) => $p->update(['is_active' => $data['action'] === 'activate']))->count(),
                'channels' => $this->setChannels($products, $data['channels'] ?? [], 'bulk'),
                'category' => $this->setCategory($products, (int) $data['category_id'], $data['category_mode'] ?? 'primary'),
                'price' => $this->setPrices($products, $data['price_mode'], (float) $data['price_value']),
                'preorder' => $this->setPreorder($products, $data),
                'stock' => $this->setStock($products, (int) $data['stock_location_id'], $data['stock_mode'], (float) ($data['stock_value'] ?? 0), $u),
            });
        } finally {
            Product::$logAction = 'updated';
        }

        return back()->with('status', __('عُدّل :n صنف.', ['n' => $n]));
    }

    /**
     * رصيد أصناف كثيرة في موقع واحد (TAS-3771): «تعيين» يجعل الرصيد القيمة، و«إضافة» تزيد عليه أو تنقص منه (لا ينزل عن صفر)،
     * و«تصفير» يجعله صفرًا. أصناف بلا رصيد (خدمات ومتغيرات أب) تُتخطى، والعدد المُرجَع ما تغيّر رصيده فعلًا.
     */
    private function setStock($products, int $locationId, string $mode, float $value, $user): int
    {
        $stock = app(StockService::class);
        $n = 0;
        foreach ($products as $p) {
            if (! $p->isStocked() || $p->has_variants) {
                continue;
            }
            $current = (float) DB::table('stock_levels')->where(['location_id' => $locationId, 'product_id' => $p->id])->lockForUpdate()->value('quantity');
            $target = match ($mode) {
                'set' => $value, 'add' => max(0, $current + $value), default => 0.0
            };
            if (abs($target - $current) > 0.0001) {
                $stock->move($locationId, $p, $target - $current, 'adjustment', null, $user, null, true);
                $n++;
            }
        }

        return $n;
    }

    /** الشراء المسبق (TAS-2878) لأصناف كثيرة معًا: التشغيل بموعده وطريقة دفعه، أو الإيقاف. الحد الأقصى يبقى لكل صنف كما هو */
    private function setPreorder($products, array $data): int
    {
        $on = (bool) $data['preorder'];
        $pay = $data['preorder_pay'] ?? 'full';
        $values = $on ? ['preorder' => true, 'preorder_eta' => $data['preorder_eta'] ?? null, 'preorder_pay' => $pay, 'preorder_deposit' => $pay === 'deposit' ? (int) $data['preorder_deposit'] : null]
            : ['preorder' => false];
        $products->each(fn (Product $p) => $p->update($values));

        return $products->count();
    }

    /** القنوات المعروضة ← المخفية؛ الأب ومتغيراته معًا */
    private function setChannels($products, array $shown, string $action): int
    {
        // قناة نقطة البيع لا تُعرض لمنشأة بلا نقطة بيع (TAS-3922)، فتبقى حالتها في كل صنف كما هي
        $keepPos = ! PosControls::sellsPos(auth()->user()?->establishment);
        $base = array_values(array_diff(array_keys(Product::CHANNELS), $shown, $keepPos ? ['pos'] : []));
        foreach ($products as $p) {
            $hidden = $keepPos && in_array('pos', (array) $p->hidden_channels, true) ? ['pos', ...$base] : $base;
            $hidden = $hidden ?: null;
            $p->update(['hidden_channels' => $hidden]);
            if ($p->has_variants) {
                Product::where('parent_id', $p->id)->get()->each(fn (Product $v) => $v->update(['hidden_channels' => $hidden]));
            }
        }

        return $products->count();
    }

    /** primary: التصنيف الأساسي، وadd: تصنيف إضافي يبقى معه الأساسي (TAS-3751) */
    private function setCategory($products, int $categoryId, string $mode): int
    {
        foreach ($products as $p) {
            if ($mode === 'add' && $p->category_id) {
                if ((int) $p->category_id !== $categoryId) {
                    $p->extraCategories()->syncWithoutDetaching([$categoryId]);
                    ProductLog::write($p, 'bulk', null, __('أُضيف تصنيف: :name', ['name' => Category::find($categoryId)?->name]));
                }
            } else {
                $p->update(['category_id' => $categoryId]);
                $p->extraCategories()->detach($categoryId);
            }
        }

        return $products->count();
    }

    /** percent: زيادة أو نقص بنسبة، وamount: بمبلغ، وset: سعر واحد. الأب بمتغيراته، ولا سعر سالب */
    private function setPrices($products, string $mode, float $value): int
    {
        $next = fn (float $old) => round(max(0, match ($mode) {
            'percent' => $old * (1 + $value / 100), 'amount' => $old + $value, default => $value
        }), 2);
        foreach ($products as $p) {
            $p->update(['price' => $next((float) $p->price)]);
            if ($p->has_variants) {
                Product::where('parent_id', $p->id)->get()->each(fn (Product $v) => $v->update(['price' => $next((float) $v->price)]));
            }
        }

        return $products->count();
    }

    private function own(Request $request, Product $product): void
    {
        abort_unless($request->user()->can('stock') && $product->establishment_id === $request->user()->establishment_id, 403);
    }

    /** القنوات التي تخص المنشأة: نقطة البيع دائمًا، والمتجر والمنيو حين يعملان عندها */
    public static function availableChannels($est, ?array $sections = null): array
    {
        return array_filter(Product::CHANNELS, fn ($c, $k) => match ($k) {
            'store' => Addons::on($est, 'online_store'),
            'menu' => ($sections ?? ProductSections::for($est))['menu'],
            'pos' => PosControls::sellsPos($est),
            default => true,
        }, ARRAY_FILTER_USE_BOTH);
    }

    /** رابط الصنف في المتجر الإلكتروني (نسخ الرابط من القائمة)، أو null */
    public static function storeUrl(Product $product): ?string
    {
        $store = OnlineStore::where('establishment_id', $product->establishment_id)->where('is_active', true)->orderBy('id')->first();
        if (! $store || ! $product->is_active || ! $product->showsIn('store')) {
            return null;
        }

        return StoreDomain::route('store.product', [$store->slug, $product->public_id]);
    }
}
