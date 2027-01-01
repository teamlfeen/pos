<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CustomField;
use App\Models\DigitalDelivery;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Location;
use App\Models\ModifierGroup;
use App\Models\Establishment;
use App\Models\Party;
use App\Models\Product;
use App\Models\RentalItem;
use App\Models\TaxRate;
use App\Models\WarrantyAgent;
use App\Rules\ItemName;
use App\Services\BelowCost;
use App\Services\ProductLibrary;
use App\Services\RentalCatalog;
use App\Services\CategoryTree;
use App\Services\DigitalGoods;
use App\Services\DigitalRefunds;
use App\Services\PriceLists;
use App\Services\StockPlanning;
use App\Services\StockService;
use App\Services\Tax;
use App\Services\VariantService;
use App\Support\Addons;
use App\Support\Alerts;
use App\Support\CategoryIcons;
use App\Support\ProductImage;
use App\Services\Alternatives;
use App\Support\ProductSections;
use App\Support\ProductVideo;
use App\Support\Spreadsheet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class ProductController extends Controller
{
    /** تصدير القائمة الحالية بنفس عناوين قالب الاستيراد (يرجع يتستورد بوضع التحديث) + الرصيد في فروع المستخدم */
    private function export(Request $request, $products, string $format)
    {
        $branchIds = $request->user()->branchIds();
        $fields = CustomField::for($request->user()->establishment_id, 'product');
        $defaultTax = TaxRate::where('establishment_id', $request->user()->establishment_id)->where('is_default', true)->value('name');
        $qty = fn ($p) => $p->has_variants
            ? $p->variants->sum(fn ($v) => $v->locations->whereIn('branch_id', $branchIds)->sum('pivot.quantity'))
            : $p->locations->whereIn('branch_id', $branchIds)->sum('pivot.quantity');

        return Spreadsheet::download('products-'.now(config('app.display_timezone'))->format('Y-m-d'),
            [__('رمز الصنف'), __('اسم الصنف'), __('الاسم بالإنجليزي'), __('الباركود'), __('التصنيف'), __('تصنيفات إضافية'), __('الماركة'), __('النوع'), __('الوحدة'), __('سعر البيع'), __('سعر الجملة'), __('سعر الأونلاين'), __('التكلفة'), __('الضريبة'), __('المورد'), __('الرصيد'), __('مفعّل'), __('يُباع'), __('يُشترى'), __('الوصف'), __('الوزن (كجم)'), __('رمز التنسيق الجمركي'), __('بلد المنشأ'), ...$fields->pluck('label')],
            $products->map(fn ($p) => [$p->sku, $p->name, $p->name_en, $p->barcodes->first()?->barcode, $p->category?->name, $p->extraCategories->pluck('name')->join(' | ') ?: null, $p->brand?->name,
                match ($p->kind()) {
                    'service' => __('خدمة'), 'made' => __('يُحضَّر عند البيع'), 'produced' => __('يُحضَّر عندنا · بمخزون'), default => __('مخزني')
                }, Product::unitLabel($p->unit), (float) $p->price, $p->wholesaleItem?->price, $p->onlineItem?->price, (float) $p->cost, $p->taxRate?->name ?? $defaultTax,
                $p->preferredSupplier?->name, in_array($p->type, ['service', 'made'], true) ? null : round((float) $qty($p), 3), $p->is_active ? __('نعم') : __('لا'),
                $p->is_sellable ? __('نعم') : __('لا'), $p->is_purchasable ? __('نعم') : __('لا'), $p->description,
                $p->weight, $p->hs_code, $p->origin_country, // الشحن (TAS-3774، TAS-3759)
                ...$fields->map(fn ($f) => $f->display($p->custom_fields[$f->id] ?? null))]),
            $format, __('الأصناف'));
    }

    public function index(Request $request): View|Response
    {
        $est = $request->user()->establishment;
        $search = preg_replace('/\s+/u', ' ', trim(strtr((string) $request->query('q'), ['٠' => 0, '١' => 1, '٢' => 2, '٣' => 3, '٤' => 4, '٥' => 5, '٦' => 6, '٧' => 7, '٨' => 8, '٩' => 9])));
        // المتغيرات تظهر تحت صنفها الأب (شاشة المتغيرات)، والبحث برمز/باركود متغير يجيب أبوه.
        // الرمز الكامل يطابق الرقم أو الباركود، وإلا فكل كلمة يجب أن توجد (بأي ترتيب) في الاسم أو الاسم الإنجليزي أو الرقم أو الوصف أو الماركة
        $words = array_filter(explode(' ', $search), 'strlen');
        $match = fn ($q) => $q->where(fn ($q) => collect($words)->each(fn ($w) => $q->where(fn ($q) => $q->where('name', 'like', "%{$w}%")
            ->orWhere('name_en', 'like', "%{$w}%")->orWhere('sku', 'like', "%{$w}%")->orWhere('description', 'like', "%{$w}%")
            ->orWhereHas('brand', fn ($b) => $b->where('name', 'like', "%{$w}%")))))
            ->orWhereHas('barcodes', fn ($b) => $b->where('barcode', $search))
            ->orWhereHas('units', fn ($b) => $b->where('barcode', $search));
        $cf = CustomField::filters($est->id, 'product', Product::where('establishment_id', $est->id)->whereNull('parent_id'));
        // المواد الخام (طلب حسن 27/12): الصنف المخزني غير المعروض للبيع له صفحته، و«الأصناف والمخزون» لأصناف البيع وحدها
        $materials = $request->routeIs('products.materials');
        // والمُحضَّر عندنا المعروض للبيع (الكيكة الكاملة، TAS-4024) يبقى في المواد الخام أيضًا ليُعدَّل من نافذة الخامة
        $raw = fn ($q, string $t = 'products') => $materials ? $q->where("{$t}.type", 'stock')->where(fn ($w) => $w->where("{$t}.is_sellable", false)->orWhere("{$t}.in_house", true))
            : $q->where(fn ($w) => $w->where("{$t}.type", '!=', 'stock')->orWhere("{$t}.is_sellable", true));
        $kind = $materials && array_key_exists($v = (string) $request->query('kind'), Product::MATERIAL_KINDS) ? $v : null;
        // ?low=1 القديم (رابط بطاقة «وصل حد الطلب») = stock=low
        $stockFilter = in_array($v = $request->query('stock', $request->boolean('low') ? 'low' : null), ['out', 'low', 'available'], true) ? $v : null;
        $stockRows = DB::table('stock_levels')->join('products as p', 'p.id', '=', 'stock_levels.product_id')
            ->where('p.establishment_id', $est->id)->selectRaw('COALESCE(p.parent_id, p.id)');
        $products = Product::withTemplates()->with(['category', 'barcodes', 'units', 'branchPrices', 'locations.branch', 'components', 'warrantyAgent', 'variants.locations', 'preferredSupplier:id,public_id,name', 'brand:id,name', 'wholesaleItem', 'onlineItem', 'modifierGroupLinks:id', 'extraCategories:id,name'])
            ->where('establishment_id', $est->id)->whereNull('parent_id')->tap(fn ($q) => $raw($q))
            ->when($materials, fn ($q) => $q->with('usedIn:id,name'))
            // نوع الخامة: غير المحدد مكوّن (Product::materialKind)
            ->when($kind, fn ($q, $v) => $v === 'ingredient' ? $q->where(fn ($w) => $w->whereNull('material_kind')->orWhere('material_kind', 'ingredient')) : $q->where('material_kind', $v))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $match($q)
                ->orWhereIn('id', Product::where('establishment_id', $est->id)->whereNotNull('parent_id')->where($match)->select('parent_id'))))
            // كل تصنيفات الصنف (TAS-3751)، وnone = غير المصنفة (تنبيه «لديك n أصناف غير مصنفة»، TAS-3752)
            ->when($request->query('category'), fn ($q, $v) => $v === 'none' ? $q->whereNull('category_id')->whereDoesntHave('extraCategories') : $q->inCategory((int) $v))
            ->when($request->query('brand'), fn ($q, $v) => $q->where('brand_id', $v))
            ->when($request->query('supplier'), fn ($q, $v) => $q->where('preferred_supplier_id', $v))
            ->when($request->query('agent'), fn ($q, $v) => $q->where('warranty_agent_id', $v))
            ->when($request->query('storage'), fn ($q, $v) => $v === 'ambient' ? $q->where('type', 'stock')->where(fn ($w) => $w->whereNull('storage')->orWhere('storage', 'ambient')) : $q->where('storage', $v))
            ->tap(fn ($q) => CustomField::applyFilters($q, $cf, $request->query('cf')))
            ->when(array_key_exists($type = (string) $request->query('type'), Product::TYPES) ? $type : null, fn ($q, $v) => match ($v) {
                // «يُحضَّر عندنا» بمخزون أو بدونه، و«جاهز من مورّد» بقية المخزني (TAS-3602)
                'made' => $q->where(fn ($w) => $w->where('type', 'made')->orWhere(fn ($i) => $i->where('type', 'stock')->where('in_house', true))),
                'stock' => $q->where('type', 'stock')->where('in_house', false),
                default => $q->where('type', $v),
            })
            ->when(in_array($request->query('status'), ['active', 'inactive'], true), fn ($q) => $q->where('is_active', $request->query('status') === 'active'))
            ->when($request->query('tracking'), fn ($q, $v) => match ($v) { 'batch' => $q->where('track_batches', true), 'serial' => $q->where('track_serials', true), default => $q })
            // المخزون: الرصيد مجموع المواقع، والصنف الأب برصيد متغيراته (COALESCE على الأب)
            ->when($stockFilter, fn ($q, $v) => match ($v) {
                'low' => $q->whereIn('id', (clone $stockRows)->whereColumn('stock_levels.quantity', '<=', 'stock_levels.reorder_level')),
                'available' => $q->whereIn('id', (clone $stockRows)->where('stock_levels.quantity', '>', 0)),
                'out' => $q->where('type', 'stock')->whereNotIn('id', (clone $stockRows)->where('stock_levels.quantity', '>', 0)),
                default => $q,
            })
            ->orderBy('name');
        if ($format = Spreadsheet::format($request->query('export'))) {
            return $this->export($request, $products->with('taxRate')->get(), $format);
        }
        $products = $products->paginate(20)->withQueryString();
        // معدات الإيجار (TAS-3019): كل المعدات مرة واحدة بقطعها وملحقاتها، وتُربط ببطاقاتها في الصفحة وتصير خيارات الملحقات
        $rentOn = Addons::on($est, 'rental');
        $rentalChoices = $rentOn ? RentalItem::with(['units', 'accessories'])->where('establishment_id', $est->id)->orderByDesc('is_active')->orderBy('name')->get() : collect();
        if ($rentOn) {
            $byCard = $rentalChoices->keyBy('card_product_id');
            $products->getCollection()->each(fn (Product $p) => $p->setRelation('rentalItem', $byCard[$p->id] ?? null));
        }

        $estProducts = fn () => DB::table('products')->where('establishment_id', $est->id)->whereNull('deleted_at')->where('has_variants', false);
        $levels = DB::table('stock_levels')->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->join('locations', 'locations.id', '=', 'stock_levels.location_id')
            ->where('products.establishment_id', $est->id)->whereNull('products.deleted_at')->whereIn('locations.branch_id', $request->user()->branchIds())->tap(fn ($q) => $raw($q));

        // عدادات الملخص في استعلام واحد: الأصناف والموقوفة والخدمات والرقمية (البريد يُفحص لمن يبيع منتجات رقمية فقط، TAS-3561)،
        // وغير المصنفة (تنبيه «لديك n أصناف غير مصنفة»، TAS-3752) من الأصناف الأساسية مع قوالب المتغيرات
        $counts = DB::table('products')->where('establishment_id', $est->id)->whereNull('deleted_at')->tap(fn ($q) => $raw($q))->selectRaw('SUM(CASE WHEN has_variants = 0 THEN 1 ELSE 0 END) n,'
            .' SUM(CASE WHEN has_variants = 0 AND is_active = 0 THEN 1 ELSE 0 END) inactive,'
            ." SUM(CASE WHEN has_variants = 0 AND type = 'service' THEN 1 ELSE 0 END) services, SUM(CASE WHEN has_variants = 0 AND type = 'digital' THEN 1 ELSE 0 END) digital,"
            .' SUM(CASE WHEN parent_id IS NULL AND category_id IS NULL AND NOT EXISTS (SELECT 1 FROM category_product cp WHERE cp.product_id = products.id) THEN 1 ELSE 0 END) uncategorized')->first();
        $value = (clone $levels)->where('stock_levels.quantity', '>', 0)
            ->selectRaw('COALESCE(SUM(stock_levels.quantity * products.cost), 0) cost, COALESCE(SUM(stock_levels.quantity * products.price), 0) retail')->first();
        $sections = ProductSections::for($est);
        $view = view('products', ['cfFilters' => $cf, 'cf' => CustomField::selected($request->query('cf')), 'stockFilter' => $stockFilter,
            'digitalMailReady' => (int) $counts->digital || $request->query('new') === 'digital' ? DigitalGoods::mailReady($est->id) : true,
            'summary' => [
                'products' => (int) $counts->n,
                'inactive' => (int) $counts->inactive,
                'services' => (int) $counts->services,
                'stock_cost' => (float) $value->cost,
                'stock_retail' => (float) $value->retail,
                'low' => (clone $levels)->where('products.type', 'stock')->whereColumn('stock_levels.quantity', '<=', 'stock_levels.reorder_level')->count(),
                // للخامات: ما يدخل منها في وصفة أو طقم، ولأصناف البيع: ما له وصفة مكونات
                'manufactured' => $materials
                    ? DB::table('product_components')->join('products', 'products.id', '=', 'product_components.component_id')->where('products.establishment_id', $est->id)->whereNull('products.deleted_at')->tap(fn ($q) => $raw($q))->distinct()->count('product_components.component_id')
                    : DB::table('product_components')->join('products', 'products.id', '=', 'product_components.product_id')->where('products.establishment_id', $est->id)->distinct()->count('product_components.product_id'),
            ],
            'materials' => $materials,
            'kind' => $kind,
            // مكونات الخامة التي تُحضَّر عندنا (نافذة «خامة»): الخامات التي تدخل الوصفة بتكلفتها ووحدتها
            // والمُحضَّر عندنا ولو كان للبيع (الكيكة الكاملة)، ووحدات كتابته في الوصفة [الاسم، المعامل، المعروض] (TAS-4024)
            'componentOptions' => $materials ? Product::with('units')->where('establishment_id', $est->id)->usableIn('recipe')->where(fn ($q) => $q->where('is_sellable', false)->orWhere('in_house', true))->where('has_variants', false)->orderBy('name')
                ->get(['id', 'name', 'unit', 'cost', 'portions', 'batch_unit'])->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'unit' => __(Product::unitLabel($p->unit)), 'cost' => (float) $p->cost,
                    'units' => collect($p->recipeUnits())->map(fn ($f, $n) => [$n, $f, __($n)])->values()])->values() : collect(),
            // «تدخل في» في نافذة الخامة (TAS-4019): الأصناف التي تُحضَّر عندنا بوصفة، يؤشر التاجر منها ما تدخل فيه الخامة
            'recipeTargets' => $materials ? RawMaterialController::recipeTargets($est->id)->with('category:id,name')->orderBy('name')->get(['id', 'name', 'sku', 'unit', 'type', 'is_sellable', 'category_id']) : collect(),
            'materialCount' => $materials ? 0 : DB::table('products')->where('establishment_id', $est->id)->whereNull('deleted_at')->where('type', 'stock')->where('is_sellable', false)->count(),
            'products' => $products,
            'uncategorized' => (int) $counts->uncategorized,
            // قائمة «المزيد» لكل صنف (TAS-3752): رابطه في المتجر، والقنوات التي تخص المنشأة
            'storeSlug' => Addons::on($est, 'online_store') ? \App\Models\OnlineStore::where('establishment_id', $est->id)->where('is_active', true)->orderBy('id')->value('slug') : null,
            'channels' => ProductToolsController::availableChannels($est, $sections),
            'storageCounts' => $estProducts()->where('type', 'stock')->whereNotNull('storage')->groupBy('storage')->selectRaw('storage, COUNT(*) as n')->pluck('n', 'storage'),
            'branches' => Branch::where('establishment_id', $est->id)->orderBy('code')->get(['id', 'public_id', 'code', 'name']),
            'locations' => Location::with('branch')->whereIn('branch_id', $request->user()->branchIds())->orderBy('branch_id')->get(),
            'categories' => CategoryTree::flat($est->id, Category::where('establishment_id', $est->id)->withCount('products')->orderBy('sort')->orderBy('name')->get()),
            'unusedCategories' => self::unusedCategoryIds($est->id), // زر «حذف غير المستخدمة» (TAS-3771)
            'brands' => Brand::where('establishment_id', $est->id)->withCount('products')->orderBy('name')->get(),
            'taxRates' => TaxRate::where('establishment_id', $est->id)->where('is_active', true)->orderByDesc('is_default')->orderBy('category')->get(),
            'search' => $search,
            // مكتبة المنتجات (TAS-2978): المكتبات المتاحة، ونتائج البحث فيها بعد أصناف المتجر
            'libraryHits' => $request->user()->can('stock') && $search !== '' ? app(ProductLibrary::class)->search($est, $search, 12) : collect(),
            'agents' => WarrantyAgent::where('establishment_id', $est->id)->where('is_active', true)->orderBy('name')->get(['id', 'public_id', 'name', 'brand']),
            // المطعم (بلا نشاط تجزئة فعّال): الصنف الجديد «يُحضَّر عند البيع» افتراضيًا
            'defaultType' => Activity::activeModes($est) === ['restaurant'] ? 'made' : 'stock',
            'storeOn' => $storeOn = Addons::on($est, 'online_store'),
            'modifierGroups' => $storeOn || $sections['menu'] ? ModifierGroup::with('options')->where('establishment_id', $est->id)->orderBy('sort')->orderBy('id')->get() : collect(),
            // أقسام النافذة حسب النشاط (TAS-3048): قائمة الطعام للمطعم، وتفاصيل الأغذية لأنشطة الأغذية، ومكان المسببات والفيديو
            'sections' => $sections,
            'menuOn' => $sections['menu'],
            'waitingCount' => $sections['menu'] ? \App\Models\ProductAlert::query()->where('establishment_id', $request->user()->establishment_id)->whereNull('notified_at')->count() : 0,
            'groceryOn' => $sections['grocery'],
            // معدات الإيجار (TAS-3019): قسم «الإيجار» في البطاقة، والملحقات من المعدات الأخرى
            'rentOn' => $rentOn,
            'rentalChoices' => $rentalChoices,
            'suppliers' => Party::where('establishment_id', $est->id)->where('is_supplier', true)->orderBy('name')->get(['id', 'public_id', 'name', 'phone']),
        ]);

        // البحث والفلترة الفورية (X-Live): الشرائح والصفوف والترقيم فقط، بلا إعادة تحميل الصفحة
        return $request->header('X-Live') ? response($view->fragments(['chips', 'rows', 'pager', 'library'])) : $view;
    }

    /** أصناف المخزون لمكونات الطقم والوصفة: تُطلب عند فتح النافذة بدل تضمينها في كل فتح لصفحة الأصناف */
    public function stockOptions(Request $request): JsonResponse
    {
        // sellable: صنف للبيع (يصلح مكوّن طقم)، وغيره خامة (مكوّن وصفة التصنيع)، والوحدة باسمها لا برمزها (pcs)
        // ومستهلكات التشغيل لا تدخل الوصفة (TAS-3963)
        // units: وحدات كتابة المكوّن في الوصفة [الاسم، المعامل، الاسم المعروض] (TAS-4024)، وin_house: المُحضَّر عندنا يدخل الوصفة ولو كان للبيع
        return response()->json(Product::with('units')->where('establishment_id', $request->user()->establishment_id)->usableIn('recipe')
            ->orderBy('name')->get(['id', 'name', 'sku', 'unit', 'cost', 'is_sellable', 'in_house', 'portions', 'batch_unit'])
            ->map(fn ($p) => ['unit' => __(Product::unitLabel($p->unit)), 'sellable' => (bool) $p->is_sellable && ! $p->in_house,
                'units' => collect($p->recipeUnits())->map(fn ($f, $n) => [$n, $f, __($n)])->values()] + $p->only(['id', 'name', 'sku', 'cost'])));
    }

    /** أصناف البيع لصفوف «البدائل والمنتجات المشابهة» في نافذة الصنف (TAS-2980) */
    public function relationOptions(Request $request): JsonResponse
    {
        return response()->json(Product::where('establishment_id', $request->user()->establishment_id)->where('is_sellable', true)
            ->orderBy('name')->get(['id', 'name', 'sku', 'drug_ingredient', 'drug_strength'])
            ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'drug' => $p->drug_ingredient ? trim($p->drug_ingredient.' '.$p->drug_strength) : null]));
    }

    /** صفوف البدائل للصنف عند فتح نافذته (TAS-2980) */
    public function relations(Request $request, Product $product): JsonResponse
    {
        abort_unless($product->establishment_id === $request->user()->establishment_id, 404);

        return response()->json($product->relatedLinks()->get(['related_id', 'kind']));
    }

    /** تفاصيل الصنف في نافذة منبثقة (X-Peek)؛ الطلب العادي يفتح قائمة الأصناف مبحوثًا برقمه */
    public function show(Request $request, Product $product): View|RedirectResponse
    {
        $u = $request->user();
        abort_unless($product->establishment_id === $u->establishment_id, 404);
        if (! $request->header('X-Peek')) {
            return redirect()->route('products', ['q' => $product->sku]);
        }
        $product->load(['category', 'brand', 'barcodes', 'wholesaleItem', 'onlineItem', 'preferredSupplier', 'components',
            'locations' => fn ($q) => $q->whereIn('locations.branch_id', $u->branchIds())->with('branch')]);
        $since = now()->subDays(30);

        return view('products._peek', [
            'product' => $product,
            'alternatives' => app(Alternatives::class)->for($product, null, 8, true),
            'batches' => $product->track_batches ? $product->batches()->with('location.branch')->where('quantity', '>', 0)->orderByRaw('expires_on IS NULL')->orderBy('expires_on')->limit(6)->get() : collect(),
            'sold' => (float) InvoiceItem::where('product_id', $product->id)->whereHas('invoice', fn ($q) => $q->where('kind', 'sale')->whereIn('branch_id', $u->branchIds())->where('issued_at', '>=', $since))->sum('quantity'),
            'lastSale' => Invoice::where('kind', 'sale')->whereIn('branch_id', $u->branchIds())->whereHas('items', fn ($q) => $q->where('product_id', $product->id))->max('issued_at'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('stock'), 403);
        $data = $this->validated($request);
        $product = DB::transaction(function () use ($request, $data) {
            $product = Product::create($this->attributes($request, $data));
            $this->syncPrepPack($request, $product, null);
            $this->syncUnits($product, $data);
            $this->syncBarcodes($product, $data['barcodes'] ?? '');
            $this->syncWholesale($request, $product, $data);
            $this->syncModifierGroups($request, $product, $data);
            $this->syncRelations($request, $product, $data);
            $this->syncCategories($request, $product, $data);
            app(RentalCatalog::class)->fromProduct($request, $product);
            // الكمية الافتتاحية عند الإنشاء: رصيد أول في الموقع المختار بتكلفة الصنف (قيد «رصيد افتتاحي»)
            $qty = (float) ($data['opening_qty'] ?? 0);
            if ($qty > 0 && $product->type === 'stock' && ! $product->track_batches && ! $product->track_serials && ! $request->boolean('with_variants')) {
                $loc = Location::whereIn('branch_id', $request->user()->branchIds())->find($data['opening_location_id'] ?? 0)
                    ?? throw ValidationException::withMessages(['opening_location_id' => __('اختر موقع الكمية الافتتاحية.')]);
                app(StockService::class)->move($loc->id, $product, $qty, 'manual_fill', null, $request->user(), (float) $product->cost);
            }

            if (($product->isBundle() || $product->isMade() || $product->in_house) && array_key_exists('components', $data)) {
                $this->bundleComponents($product, $data, $product->isBundle());
            }
            $this->syncSizes($request, $product, $data);

            return $product;
        });
        if ($request->boolean('with_variants') && $product->type === 'stock' && ! $product->has_variants) {
            return redirect()->route('products.variants', $product)->with('status', __('تمت إضافة «:name» — حدد الخيارات (اللون، المقاس…) لتوليد المتغيرات.', ['name' => $data['name']]));
        }

        return back()->with('status', __('تمت إضافة الصنف «:name».', ['name' => $data['name']]))->with('warning', self::belowCostWarning($product));
    }

    /** تنبيه بعد الحفظ حين يكون سعر الصنف بدون الضريبة تحت تكلفته وإعداد المنشأة تنبيه أو منع (TAS-3045) */
    public static function belowCostWarning(Product $product): ?string
    {
        $est = $product->establishment;
        if ($product->has_variants || ! $est || BelowCost::mode($est) === 'allow' || ! ($row = BelowCost::product($product, $est))) {
            return null;
        }

        return BelowCost::message($row).' '.(BelowCost::mode($est) === 'block' ? __('لن يبيعه الكاشير بهذا السعر إلا بموافقة مدير.') : __('سيُنبَّه الكاشير قبل بيعه.'));
    }

    /**
     * إضافة صنف سريعة من نافذة البحث في المحررات (عرض سعر، أمر شراء، طلب شراء/تحويل): الاسم والسعر والتكلفة والوحدة والباركود،
     * والرمز يتولّد لو فاضي. يرجع الصنف بكل الحقول اللي تستخدمها المحررات عشان يضاف للسطر مباشرة.
     */
    public function quick(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('stock'), 403, __('إضافة الأصناف تحتاج صلاحية المخزون.'));
        $estId = $request->user()->establishment_id;
        $sku = trim((string) $request->input('sku'));
        if ($sku === '') {
            $n = Product::where('establishment_id', $estId)->count() + 1;
            do {
                $sku = 'P'.str_pad((string) $n++, 5, '0', STR_PAD_LEFT);
            } while (Product::where('establishment_id', $estId)->where('sku', $sku)->exists());
        }
        $request->merge([
            'sku' => $sku, 'unit' => trim((string) $request->input('unit')) ?: 'حبة',
            'type' => $request->input('type') === 'service' ? 'service' : 'stock', 'is_active' => true,
            'barcodes' => preg_replace('/\s+/', '', (string) $request->input('barcode')),
        ]);
        $data = $this->validated($request);
        $product = DB::transaction(function () use ($request, $data) {
            $product = Product::create($this->attributes($request, $data));
            $this->syncBarcodes($product, $data['barcodes'] ?? '');

            return $product;
        });
        return response()->json(['product' => self::pickerRow($product, $request->user()->establishment)], 201);
    }

    /** الصنف الجديد بشكل نافذة اختيار الأصناف في المحررات (الإضافة السريعة ومكتبة المنتجات) */
    public static function pickerRow(Product $product, Establishment $est): array
    {
        return [
            'id' => $product->id, 'name' => $product->name, 'sku' => $product->sku, 'barcode' => $product->barcodes()->value('barcode'), 'type' => $product->type,
            'price' => (float) $product->price, 'cost' => (float) $product->cost, 'unit' => Product::unitLabel($product->unit), 'units' => [],
            'vat' => Tax::forPurchase($product, $est, new Party(['vat_number' => 'x']))['vat_rate'],
            'stock' => 0, 'reorder' => 0, 'src' => 0, 'dst' => 0, 'track_serials' => false, 'batches' => false, 'serials' => false,
        ];
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        abort_unless($request->user()->can('stock') && $product->establishment_id === $request->user()->establishment_id, 403);
        $data = $this->validated($request, $product);
        if ($product->has_variants) {
            // القالب يبقى مخزني، والوحدات والباركود على المتغيرات، وصنف الأحجام المحضَّر أو الخدمة يبقى بنوعه (TAS-3404)
            $data['type'] = in_array($product->type, ['made', 'service'], true) && count((array) $product->variant_options) === 1 ? $product->type : 'stock';
        }
        $oldPack = $product->prep['pack'] ?? null;
        DB::transaction(function () use ($request, $data, $product, $oldPack) {
            $product->update($this->attributes($request, $data, $product));
            $this->syncPrepPack($request, $product, $oldPack);
            if ($product->has_variants && $product->wasChanged('hidden_channels')) {
                // المتغيرات تتبع قنوات الصنف الأب كما في «قنوات العرض» (TAS-3771)
                Product::where('parent_id', $product->id)->get()->each(fn (Product $v) => $v->update(['hidden_channels' => $product->hidden_channels]));
            }
            $this->syncSizes($request, $product, $data);
            $this->syncWholesale($request, $product, $data);
            $this->syncModifierGroups($request, $product, $data);
            $this->syncRelations($request, $product, $data);
            $this->syncCategories($request, $product, $data);
            app(RentalCatalog::class)->fromProduct($request, $product);
            if ($product->has_variants) {
                app(VariantService::class)->syncFromParent($product);

                return;
            }
            $this->syncUnits($product, $data);
            $this->syncBarcodes($product, $data['barcodes'] ?? '');
            if (($product->isBundle() || $product->isMade() || $product->in_house) && array_key_exists('components', $data)) {
                $this->bundleComponents($product, $data, false);
            }
        });

        return back()->with('status', __('تم تحديث الصنف «:name».', ['name' => $product->name]))->with('warning', self::belowCostWarning($product->fresh()));
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('stock'), 403);
        $est = $request->user()->establishment_id;
        $data = $this->categoryData($request);
        DB::transaction(function () use ($request, $est, $data) {
            $category = Category::create(['establishment_id' => $est, 'sort' => $data['sort'] ?? (int) Category::where('establishment_id', $est)->max('sort') + 1] + $data);
            if ($request->hasFile('image') && ! $category->icon) {
                ProductImage::storeCategory($category, $request->file('image'));
            }
        });

        return back()->with('status', __('تمت إضافة التصنيف.'));
    }

    public function updateCategory(Request $request, Category $category): RedirectResponse
    {
        abort_unless($request->user()->can('stock') && $category->establishment_id === $request->user()->establishment_id, 404);
        $data = $this->categoryData($request, $category);
        DB::transaction(function () use ($request, $category, $data) {
            $category->update(['sort' => $data['sort'] ?? $category->sort] + $data);
            if ($request->hasFile('image') && ! $category->icon) {
                ProductImage::storeCategory($category, $request->file('image'));
            } elseif (($request->boolean('remove_image') || $category->icon) && $category->image_path) {
                // اختيار الأيقونة يحذف الصورة: خيار واحد ظاهر للتصنيف
                ProductImage::deleteCategoryImage($category->image_path);
                $category->forceFill(['image_path' => null])->saveQuietly();
            }
        });

        return back()->with('status', __('حُفظ التصنيف «:name».', ['name' => $category->name]));
    }

    /** يُحذف التصنيف الفارغ فقط: بلا أصناف ولا قواعد أسعار ولا تصنيفات فرعية */
    public function destroyCategory(Request $request, Category $category): RedirectResponse
    {
        abort_unless($request->user()->can('stock') && $category->establishment_id === $request->user()->establishment_id, 404);
        if (Category::where('parent_id', $category->id)->exists()) {
            return back()->with('error', __('لا يمكن حذف «:name» لأن تحته تصنيفات فرعية. انقلها أو احذفها أولًا.', ['name' => $category->name]));
        }
        if (Product::withTemplates()->where('category_id', $category->id)->exists() || DB::table('price_list_items')->where('category_id', $category->id)->exists()) {
            return back()->with('error', __('لا يمكن حذف «:name» لأن فيه أصنافًا أو قواعد أسعار. انقلها أولًا.', ['name' => $category->name]));
        }
        $category->delete();

        return back()->with('status', __('حُذف التصنيف «:name».', ['name' => $category->name]));
    }

    /**
     * التصنيفات غير المستخدمة (TAS-3771): لا أصناف فيها ولا في فروعها (أساسيًا أو إضافيًا) ولا قواعد أسعار،
     * كالتصنيفات الجاهزة من الإعداد الأولي التي لم يُضف إليها شيء
     */
    public static function unusedCategoryIds(int $estId): array
    {
        $cats = Category::where('establishment_id', $estId)->pluck('parent_id', 'id');
        $used = collect([
            ...Product::withTemplates()->where('establishment_id', $estId)->whereNotNull('category_id')->distinct()->pluck('category_id')->all(),
            ...DB::table('category_product')->whereIn('category_id', $cats->keys())->distinct()->pluck('category_id')->all(),
            ...DB::table('price_list_items')->whereIn('category_id', $cats->keys())->distinct()->pluck('category_id')->all(),
        ])->map(fn ($id) => (int) $id)->unique();
        // المستخدم يحمي آباءه أيضًا
        $keep = [];
        foreach ($used as $id) {
            for ($i = 0; $id && ! isset($keep[$id]) && $i < 50; $i++) {
                $keep[$id] = true;
                $id = (int) ($cats[$id] ?? 0);
            }
        }

        return $cats->keys()->map(fn ($id) => (int) $id)->reject(fn ($id) => isset($keep[$id]))->values()->all();
    }

    public function destroyUnusedCategories(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('stock'), 403);
        $ids = self::unusedCategoryIds($request->user()->establishment_id);
        // الأبناء قبل الآباء (المفتاح الأجنبي للأب)
        $rows = Category::whereIn('id', $ids ?: [0])->get(['id', 'parent_id']);
        while ($rows->isNotEmpty()) {
            $leaves = $rows->reject(fn ($c) => $rows->contains('parent_id', $c->id));
            Category::whereIn('id', $leaves->pluck('id'))->get()->each->delete();
            $rows = $rows->diff($leaves);
        }

        return back()->with('status', trans_choice('{0} لا توجد تصنيفات غير مستخدمة.|{1} حُذف تصنيف واحد غير مستخدم.|{2} حُذف تصنيفان غير مستخدمين.|[3,10] حُذفت :count تصنيفات غير مستخدمة.|[11,*] حُذف :count تصنيفًا غير مستخدم.', count($ids)));
    }

    /** صورة التصنيف (عامة: نقطة البيع والمتجر والتطبيق)، والاسم فيه رمز عشوائي فتُخزَّن سنة */
    public function categoryImage(string $file): BinaryFileResponse
    {
        $category = Category::whereKey((int) $file)->firstOrFail();
        abort_unless($category->image_path && basename($category->image_path) === $file && Storage::disk('local')->exists($category->image_path), 404);

        return response()->file(Storage::disk('local')->path($category->image_path), ['Content-Type' => 'image/webp', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    private function categoryData(Request $request, ?Category $category = null): array
    {
        $est = $request->user()->establishment_id;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')->where('establishment_id', $est)->ignore($category?->id)],
            'name_en' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'parent_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('establishment_id', $est),
                // لا يكون التصنيف أبًا لنفسه ولا لأحد فروعه
                function ($attr, $value, $fail) use ($category) {
                    if ($category && $value && Category::subtree($category->id)->where('descendant_id', (int) $value)->exists()) {
                        $fail(__('لا يكون التصنيف أبًا لنفسه أو لأحد فروعه.'));
                    }
                }],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            // شكل التصنيف (TAS-2914): صورة أو أيقونة من المكتبة، ودون visual (API قديم) تبقى الأيقونة كما أُرسلت
            'visual' => ['nullable', 'in:image,icon'],
            'icon' => ['nullable', 'required_if:visual,icon', CategoryIcons::rule()],
        ], ['name.unique' => __('يوجد تصنيف بهذا الاسم.'), 'icon.required_if' => __('اختر أيقونة من المكتبة.')], ['name' => __('الاسم'), 'name_en' => __('الاسم بالإنجليزي'), 'sort' => __('الترتيب'), 'parent_id' => __('التصنيف الأب'), 'image' => __('الصورة'), 'icon' => __('الأيقونة')]);
        // صورة جديدة دون أيقونة تحل محل الأيقونة السابقة
        if (($data['visual'] ?? null) === 'image' || (! isset($data['visual']) && $request->hasFile('image') && ! $request->filled('icon'))) {
            $data['icon'] = null;
        }

        return Arr::except($data, ['image', 'visual']) + ['parent_id' => null];
    }

    /** جرد: الكمية الفعلية في الموقع، والفرق يتسجّل حركة تسوية */
    public function adjust(Request $request, Product $product, StockService $stock): RedirectResponse
    {
        abort_unless($request->user()->can('stock-count') && $product->establishment_id === $request->user()->establishment_id, 403);
        abort_if($product->has_variants, 422, __('الرصيد على المتغيرات.'));
        $data = $request->validate([
            'location_id' => ['required', Rule::in($request->user()->branchIds()->isEmpty() ? [] : Location::whereIn('branch_id', $request->user()->branchIds())->pluck('id')->all())],
            'counted' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'reorder_level' => ['nullable', 'numeric', 'min:0'],
        ]);
        DB::transaction(function () use ($data, $product, $stock, $request) {
            $current = (float) DB::table('stock_levels')->where(['location_id' => $data['location_id'], 'product_id' => $product->id])->lockForUpdate()->value('quantity');
            $stock->move((int) $data['location_id'], $product, (float) $data['counted'] - $current, 'adjustment', null, $request->user(), null, true);
            if (isset($data['reorder_level'])) {
                DB::table('stock_levels')->updateOrInsert(
                    ['location_id' => $data['location_id'], 'product_id' => $product->id],
                    ['reorder_level' => $data['reorder_level'], 'updated_at' => now()],
                );
            }
        });

        return back()->with('status', __('تم تحديث رصيد «:name».', ['name' => $product->name]));
    }

    /** وصفة الصنف المصنّع: المكونات والكمية لكل وحدة. قائمة فاضية = يرجع صنف عادي */
    public function components(Request $request, Product $product): RedirectResponse
    {
        abort_unless($request->user()->can('stock') && $product->establishment_id === $request->user()->establishment_id, 403);
        abort_unless($product->isStocked() || $product->isBundle() || $product->isMade(), 422);
        $data = $request->validate([
            'components' => ['nullable', 'array', 'max:50'],
            'components.*.component_id' => ['nullable', 'integer'],
            'components.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'components.*.unit' => ['nullable', 'string', 'max:40'],
        ]);
        $rows = $this->saveComponents($product, $data['components'] ?? []);

        if ($product->isBundle()) {
            // تكلفة الطقم = مجموع تكلفة مكوناته (تُحسب في saveComponents)
            return back()->with('status', __('تم حفظ مكونات الطقم «:name» (:count مكوّن).', ['name' => $product->name, 'count' => $rows->count()]));
        }

        return back()->with('status', $rows->isEmpty() ? __('تم حذف وصفة «:name».', ['name' => $product->name]) : __('تم حفظ وصفة «:name» (:count مكوّن).', ['name' => $product->name, 'count' => $rows->count()]));
    }

    /** مكونات الطقم من النافذة (الحقل components): الطقم الجديد منها يحتاج مكوّنًا واحدًا على الأقل */
    private function bundleComponents(Product $product, array $data, bool $required): void
    {
        $rows = $this->saveComponents($product, $data['components'] ?? []);
        if ($rows->isEmpty() && $required) {
            throw ValidationException::withMessages(['components' => __('أضف مكوّنًا واحدًا على الأقل للطقم.')]);
        }
    }

    /**
     * يحفظ مكونات الصنف (وصفة التصنيع أو مكونات الطقم): أصناف مخزنية من المنشأة، بلا الصنف نفسه ولا دوران.
     *
     * @return Collection<int, array{quantity: float}>
     */
    public function saveComponents(Product $product, array $components): Collection
    {
        $rows = collect($components)->filter(fn ($c) => ! empty($c['component_id']) && (float) ($c['quantity'] ?? 0) > 0)->keyBy('component_id');
        if ($rows->has($product->id)) {
            throw ValidationException::withMessages(['components' => __('الصنف لا يكون مكوّنًا لنفسه.')]);
        }
        $valid = Product::with('units')->where('establishment_id', $product->establishment_id)->where('type', 'stock')->whereIn('id', $rows->keys())->get(['id', 'name', 'unit', 'is_sellable', 'material_kind'])->keyBy('id');
        if ($valid->count() !== $rows->count()) {
            throw ValidationException::withMessages(['components' => __('مكوّن غير صالح (يجب أن يكون صنفًا مخزنيًا).')]);
        }
        // الكمية بالوحدة المختارة للوصفة الكاملة (TAS-4024): تُحفظ كما كُتبت مع معامل الوحدة، وquantity لكل وحدة مخزون من الصنف
        $rows = $rows->map(function ($c, $id) use ($valid, $product) {
            $units = $valid[$id]->recipeUnits();
            $name = trim((string) ($c['unit'] ?? '')) ?: array_key_first($units);
            $factor = $units[$name] ?? throw ValidationException::withMessages(['components' => __('وحدة «:unit» غير معرّفة للمكوّن «:name».', ['unit' => $name, 'name' => $valid[$id]->name])]);
            $qty = (float) $c['quantity'];

            return ['quantity' => round($qty * $factor / $product->recipeYield(), 4), 'unit_qty' => $qty, 'unit_name' => $name === array_key_first($units) ? null : $name, 'unit_factor' => $factor];
        });
        // مستهلكات التشغيل (TAS-3963) تُصرف بالجرد ولا تدخل وصفة ولا طقمًا
        if ($supply = $valid->first(fn ($p) => ! Product::MATERIAL_KINDS[$p->materialKind()][2])) {
            throw ValidationException::withMessages(['components' => __('«:name» من مستهلكات التشغيل، فلا يدخل الوصفة. غيّر نوع الخامة إن كان مكوّنًا أو تغليفًا.', ['name' => $supply->name])]);
        }
        // منع الدوران: مكوّن يستخدم هذا الصنف في وصفته
        $loop = DB::table('product_components')->whereIn('product_id', $rows->keys())->where('component_id', $product->id)->exists();
        if ($loop) {
            throw ValidationException::withMessages(['components' => __('أحد المكونات يستخدم هذا الصنف في وصفته.')]);
        }
        $product->components()->sync($rows->all());
        // تكلفة الطقم والمحضَّر بوصفة = مجموع تكلفة مكوناته
        if ($product->isBundle() || ($product->isMade() && $rows->isNotEmpty())) {
            $product->update(['cost' => $product->load('components')->bundleCost()]);
        }

        return $rows;
    }

    public function uploadImage(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->can('stock') && $product->establishment_id === $request->user()->establishment_id, 403);
        $request->validate(['image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:8192']], ['image.max' => __('الصورة أكبر من 8 ميغابايت.')]);
        ProductImage::store($product, $request->file('image'));

        return $request->expectsJson() ? response()->json(['url' => $product->imageUrl()]) : back()->with('status', __('تم حفظ صورة «:name».', ['name' => $product->name]));
    }

    /** صور إضافية لصفحة المنتج في المتجر الإلكتروني */
    public function addGalleryImage(Request $request, Product $product): JsonResponse
    {
        abort_unless($request->user()->can('stock') && $product->establishment_id === $request->user()->establishment_id, 403);
        $request->validate(['image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:8192']], ['image.max' => __('الصورة أكبر من 8 ميغابايت.')]);
        ProductImage::addToGallery($product, $request->file('image'));

        return response()->json(['gallery' => $product->galleryItems()]);
    }

    public function orderGallery(Request $request, Product $product): JsonResponse
    {
        abort_unless($request->user()->can('stock') && $product->establishment_id === $request->user()->establishment_id, 403);
        $data = $request->validate(['files' => ['required', 'array', 'max:'.ProductImage::MAX_GALLERY], 'files.*' => ['string', 'regex:/^[0-9]+-[a-z0-9]{10}\.webp$/']]);
        ProductImage::orderGallery($product, $data['files']);

        return response()->json(['gallery' => $product->galleryItems()]);
    }

    public function removeGalleryImage(Request $request, Product $product, string $file): JsonResponse
    {
        abort_unless($request->user()->can('stock') && $product->establishment_id === $request->user()->establishment_id, 403);
        ProductImage::removeFromGallery($product, $file);

        return response()->json(['gallery' => $product->galleryItems()]);
    }

    /** فيديو الصنف (TAS-2970): واحد، دقيقة على الأكثر، وreplace=1 يستبدل الحالي */
    public function storeVideo(Request $request, Product $product): JsonResponse
    {
        abort_unless($request->user()->can('stock') && $product->establishment_id === $request->user()->establishment_id, 403);
        $request->validate([
            'video' => ['required', 'file', 'mimetypes:video/mp4,application/mp4,video/webm,video/quicktime', 'max:'.Product::VIDEO_KB],
            'poster' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'replace' => ['nullable', 'boolean'],
        ], ['video.max' => __('الفيديو أكبر من 50 ميغابايت.'), 'video.mimetypes' => __('الفيديو بصيغة MP4 أو WebM أو MOV.')]);
        ProductVideo::store($product, $request->file('video'), $request->file('poster'), $request->boolean('replace'));

        return response()->json(['video' => $product->refresh()->videoInfo()]);
    }

    public function removeVideo(Request $request, Product $product): JsonResponse
    {
        abort_unless($request->user()->can('stock') && $product->establishment_id === $request->user()->establishment_id, 403);
        ProductVideo::remove($product);

        return response()->json(['video' => null]);
    }

    /** بث فيديو الصنف من القرص، والطلب الجزئي (Range) يدعمه BinaryFileResponse */
    public function video(string $file): BinaryFileResponse
    {
        $product = Product::withoutGlobalScopes()->whereKey((int) $file)->firstOrFail();
        abort_unless($product->video_path && basename($product->video_path) === $file, 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($product->video_path), 404);

        return response()->file($disk->path($product->video_path), ['Content-Type' => str_ends_with($file, '.webm') ? 'video/webm' : 'video/mp4', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    public function removeImage(Request $request, Product $product): RedirectResponse
    {
        abort_unless($request->user()->can('stock') && $product->establishment_id === $request->user()->establishment_id, 403);
        ProductImage::delete($product);

        return back()->with('status', __('تم حذف صورة «:name».', ['name' => $product->name]));
    }

    /** يعرض صورة الصنف من القرص (الرابط فيه رقم الصنف + رمز عشوائي) */
    public function image(string $file): BinaryFileResponse
    {
        $product = Product::withoutGlobalScopes()->whereKey((int) $file)->firstOrFail();
        abort_unless($path = $product->imagePathFor($file), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return response()->file($disk->path($path), ['Content-Type' => 'image/webp', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    /** المصغرة (400 بكسل) لبطاقات قائمة الطعام */
    public function thumb(string $file): BinaryFileResponse
    {
        $product = Product::withoutGlobalScopes()->whereKey((int) $file)->firstOrFail();
        abort_unless($path = $product->imagePathFor($file), 404);
        abort_unless($thumb = ProductImage::thumb($path), 404);

        return response()->file(Storage::disk('local')->path($thumb), ['Content-Type' => 'image/webp', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $estId = $request->user()->establishment_id;
        // الحقول الإضافية تتحقق لما تجي من النافذة (الإضافة السريعة ما فيها)
        $custom = $request->has('custom') ? CustomField::for($estId, 'product') : collect();
        // «يُحضَّر عندنا» مع «تفعيل المخزون» (أو type=produced من الواجهات الأخرى) صنف مخزني in_house (TAS-3602)
        $produced = $request->input('type') === 'produced' || ($request->input('type') === 'made' && $request->boolean('track_stock'));
        $request->merge(['in_house' => $produced]);
        if ($produced) {
            $request->merge(['type' => 'stock']);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', new ItemName],
            'name_en' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'description_en' => ['nullable', 'string', 'max:5000'],
            'menu_tags' => ['nullable', 'array'],
            // قنوات العرض من نافذة الصنف (TAS-3771): مثل «المتجر الإلكتروني» وحده يُلغى فيبقى الصنف في نقطة البيع
            'channels' => ['nullable', 'array'], 'channels.*' => [Rule::in(array_keys(Product::CHANNELS))],
            'unavailable' => ['boolean'], 'back_at' => ['nullable', 'date'],
            'menu_tags.*' => [Rule::in(array_keys(Product::MENU_TAGS))],
            'calories' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'menu_icon' => ['nullable', \App\Support\MenuArt::iconRule()],
            // البقالة والسوبرماركت (TAS-2970): المسببات الحساسية، والحجم الصافي، وقواعد الكمية، والقيمة الغذائية لكل 100
            'allergens' => ['nullable', 'array'],
            'allergens.*' => [Rule::in(array_keys(Product::ALLERGENS))],
            'net_amount' => ['nullable', 'numeric', 'gt:0', 'max:999999'],
            'net_unit' => ['nullable', 'required_with:net_amount', Rule::in(array_keys(Product::NET_UNITS))],
            'pack_count' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'order_step' => ['nullable', 'numeric', 'gt:0', 'max:10000'],
            'order_min' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'order_max' => ['nullable', 'numeric', 'gt:0', 'max:100000', ...($request->filled('order_min') ? ['gte:order_min'] : [])], // الحد الأعلى وحده مقبول (TAS-2970)
            ...collect(Product::NUTRIENTS)->mapWithKeys(fn ($n, $k) => ['nutrition_'.$k => ['nullable', 'numeric', 'min:0', 'max:99999']])->all(),
            // جدول المواصفات صفوف (TAS-2887)، والنص القديم «الاسم: القيمة» سطرًا سطرًا ما زال مقبولًا
            'specs' => is_array($request->input('specs')) ? ['nullable', 'array', 'max:60'] : ['nullable', 'string', 'max:6000'],
            'specs.*' => ['array'],
            'specs.*.*' => ['nullable', 'string', 'max:200'],
            'storage' => ['nullable', Rule::in(array_keys(Product::STORAGE))],
            'material_kind' => ['nullable', Rule::in(array_keys(Product::MATERIAL_KINDS))],
            'prep_minutes' => ['nullable', 'numeric', 'min:0', 'max:1440'],
            'storage_public' => ['nullable', 'boolean'],
            'fulfilments' => [Rule::requiredIf(fn () => $request->has('fulfilment_form') && in_array($request->input('type'), ['stock', 'bundle'], true)), 'nullable', 'array'],
            'fulfilments.*' => [Rule::in(array_keys(Product::FULFILMENTS))],
            'store_note' => ['nullable', 'boolean'],
            'seo_title' => ['nullable', 'string', 'max:120'],
            'seo_description' => ['nullable', 'string', 'max:320'],
            'menu_note' => ['nullable', 'boolean'],
            // طريقة التحضير في المنيو (TAS-4284): بأسماء prep_story لأن prep_minutes عمود وقت العمالة
            'prep_story' => ['nullable', Rule::in(array_keys(Product::PREP_KINDS))], 'prep_story_minutes' => ['nullable', 'integer', 'min:1', 'max:240'], 'prep_story_temp' => ['nullable', 'integer', 'min:50', 'max:300'], 'prep_story_pieces' => ['nullable', 'integer', 'min:1', 'max:24'],
            // صورة عبوة البراند في القصة (كيس أو علبة مقصوصة بخلفية شفافة) بدل العبوة العامة
            'prep_story_pack' => ['nullable', 'file', 'image', 'mimes:png,webp,jpg,jpeg', 'max:8192'], 'prep_story_pack_remove' => ['nullable', 'boolean'],
            'store_gift' => ['nullable', 'boolean'],
            'preorder' => ['nullable', 'boolean'],
            'preorder_eta' => ['nullable', 'date'],
            'preorder_pay' => ['nullable', Rule::in(array_keys(\App\Services\Preorders::PAY))],
            'preorder_deposit' => ['nullable', Rule::requiredIf(fn () => $request->boolean('preorder') && $request->input('preorder_pay') === 'deposit'), 'integer', 'min:1', 'max:99'],
            'preorder_limit' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'modifier_groups' => ['nullable', 'array', 'max:30'],
            'modifier_groups.*' => ['integer'],
            // أحجام الصنف (TAS-3404): لكل حجم اسمه وسعره ورمزه واسمه بالإنجليزية، بترتيب الصفوف
            'sizes' => ['nullable', 'array', 'max:20'],
            'sizes.*.id' => ['nullable', 'integer'],
            'sizes.*.name' => ['nullable', 'string', 'max:40'],
            'sizes.*.name_en' => ['nullable', 'string', 'max:60'],
            'sizes.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'sizes.*.sku' => ['nullable', 'alpha_dash', 'max:50'],
            'size_option' => ['nullable', 'string', 'max:30'],
            'brand' => ['nullable', 'string', 'max:100'],
            'sku' => ['required', 'alpha_dash', 'max:50', Rule::unique('products', 'sku')->where('establishment_id', $estId)->ignore($product?->id)],
            'category_id' => ['nullable', Rule::exists('categories', 'id')->where('establishment_id', $estId)],
            'extra_category_ids' => ['nullable', 'array', 'max:20'],
            'extra_category_ids.*' => ['integer', Rule::exists('categories', 'id')->where('establishment_id', $estId)],
            'type' => ['required', Rule::in(['stock', 'service', 'bundle', 'made', ...(Product::digitalFits($request->user()->establishment) || $product?->type === 'digital' ? ['digital'] : [])])],
            // المنتج الرقمي (TAS-2775): شكله وإعداداته، والملف والرموز من صفحة «المنتجات الرقمية»
            'digital_kind' => ['nullable', 'required_if:type,digital', Rule::in(array_keys(DigitalGoods::KINDS))],
            'digital_max_downloads' => ['nullable', 'integer', 'min:1', 'max:100'],
            'digital_link_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'digital_low_at' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'digital_pattern' => ['nullable', 'string', 'max:60', 'regex:/^[A-Z0-9X9\-\.]*[X9][A-Z0-9X9\-\.]*$/'],
            'digital_instructions' => ['nullable', 'string', 'max:1000'],
            'digital_send' => ['nullable', Rule::in(['default', ...array_keys(DigitalGoods::SENDS)])],
            'digital_prep' => ['nullable', Rule::in(array_keys(DigitalGoods::PREPS))],
            'digital_refund' => ['nullable', Rule::in(array_keys(DigitalRefunds::POLICIES))],
            'digital_refund_days' => ['nullable', 'required_if:digital_refund,days', 'integer', 'min:1', 'max:365'],
            // مكونات الطقم من نافذة الصنف نفسها
            'components' => ['nullable', 'array', 'max:50'],
            'components.*.component_id' => ['nullable', 'integer'],
            'components.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'components.*.unit' => ['nullable', 'string', 'max:40'],
            'opening_qty' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'opening_location_id' => ['nullable', 'integer'], // إلزامي مع الكمية في store (نقطة البيع تضع رصيدها في موقع الصندوق)
            'unit' => ['required', 'string', 'max:20'],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'min_price' => ['nullable', 'numeric', 'min:0', 'lte:price'],
            'compare_price' => ['nullable', 'numeric', 'min:0', 'max:9999999'], // السعر قبل الخصم (TAS-3771): مشطوب في المتجر حين يكون أكبر من السعر
            'unlimited_stock' => ['boolean'], // كمية غير محدودة للجاهز (TAS-3771)
            'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'wholesale_price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'online_price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'tax_rate_id' => ['nullable', Rule::exists('tax_rates', 'id')->where('establishment_id', $estId)->where('is_active', true)],
            'preferred_supplier_id' => ['nullable', Rule::exists('parties', 'id')->where('establishment_id', $estId)->where('is_supplier', true)],
            'is_weighed' => ['boolean'],
            'scale_code' => ['nullable', 'digits_between:1,6', Rule::unique('products', 'scale_code')->where('establishment_id', $estId)->ignore($product?->id)],
            'barcodes' => ['nullable', 'string', 'max:1000'],
            'has_units' => ['boolean'],
            'units' => ['nullable', 'array', 'max:10'],
            'units.*.id' => ['nullable', 'integer'],
            'units.*.name' => ['nullable', 'string', 'max:40'],
            'units.*.factor' => ['nullable', 'required_with:units.*.name', 'numeric', 'gt:0', 'max:100000'],
            'units.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'units.*.cost' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'units.*.barcode' => ['nullable', 'alpha_dash', 'max:64'],
            'units.*.is_default_purchase' => ['nullable', 'boolean'],
            'branch_pricing' => ['boolean'],
            'branch_prices' => ['nullable', 'array'],
            'branch_prices.*' => ['nullable', 'array'],
            'branch_prices.*.*' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'is_active' => ['boolean'],
            'is_sellable' => ['boolean'],
            'is_purchasable' => ['boolean'],
            'track_batches' => ['boolean'],
            'track_serials' => ['boolean'],
            'weight' => ['nullable', 'numeric', 'min:0.001', 'max:1000'], // وزن الشحن بالكيلوجرام (TAS-3774)
            // الشحن الدولي (TAS-3759): رمز التنسيق الجمركي من 6 إلى 12 رقمًا، وبلد المنشأ ISO2
            'hs_code' => ['nullable', 'string', 'max:20', fn ($a, $v, $fail) => blank($v) || \App\Shipping\HsCodes::valid($v) ? null : $fail(__('رمز التنسيق الجمركي أرقام فقط، من 6 إلى 12 رقمًا.'))],
            'origin_country' => ['nullable', 'string', 'size:2', fn ($a, $v, $fail) => blank($v) || \App\Support\WorldCountries::has($v) ? null : $fail(__('اختر بلد المنشأ من القائمة.'))],
            'warranty_months' => ['nullable', 'integer', 'min:0', 'max:120'],
            'warranty_by' => ['nullable', 'required_with:warranty_months', Rule::in(array_keys(Product::WARRANTY_BY))],
            'warranty_agent_id' => ['nullable', 'required_if:warranty_by,agent', Rule::exists('warranty_agents', 'id')->where('establishment_id', $estId)],
            'warranty_terms' => ['nullable', 'string', 'max:500'],
            // قاعدة الاسترجاع (TAS-3606): المدة مطلوبة للضمان الخاص، والصفر يوم الشراء فقط
            'return_rule' => ['nullable', Rule::in(['none', 'days'])],
            'return_days' => ['nullable', 'required_if:return_rule,days', 'integer', 'min:0', 'max:365'],
            'custom' => ['nullable', 'array'],
            // البدائل والمنتجات المشابهة (TAS-2980) وبيانات الدواء للصيدلية
            'relations' => ['nullable', 'array', 'max:'.Alternatives::MAX],
            'relations.*.related_id' => ['nullable', 'integer'],
            'relations.*.kind' => ['nullable', Rule::in(array_keys(Alternatives::KINDS))],
            'drug_ingredient' => ['nullable', 'string', 'max:190'],
            'drug_strength' => ['nullable', 'string', 'max:40'],
            'drug_form' => ['nullable', Rule::in(array_keys(Product::DRUG_FORMS))],
            'drug_maker' => ['nullable', 'string', 'max:120'],
            'sfda_no' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9\-\/]+$/'],
            'rx_required' => ['nullable', 'boolean'],
            // الترميز لمنصة نفيس (TAS-3063)
            'sbs_code' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-.]+$/'],
            'nphies_type' => ['nullable', Rule::in(array_keys(\App\Nphies\Codes::ITEM_TYPES))],
        ] + CustomField::rules($custom), CustomField::messages($custom) + [
            'warranty_agent_id.required_if' => __('اختر الوكيل المسؤول عن الضمان.'),
            'scale_code.unique' => __('رقم الميزان مستخدم لصنف آخر.'),
            'digital_kind.required_if' => __('اختر شكل المنتج الرقمي.'),
            'digital_pattern.regex' => __('قالب الترخيص: X لحرف، و9 لرقم، والشرطة فاصل (مثل XXXX-9999).'),
            'min_price.lte' => __('أقل سعر بيع يجب ألا يتجاوز سعر البيع.'),
            'order_max.gte' => __('أعلى كمية يجب ألا تقل عن أقل كمية.'),
            'net_unit.required_with' => __('اختر وحدة الحجم أو الوزن.'),
            'min_price.numeric' => __('أقل سعر بيع يجب أن يكون رقمًا.'),
            'units.*.factor.required_with' => __('حدد عدد الوحدات الأساسية في كل وحدة.'),
            'units.*.factor.gt' => __('يجب أن يكون معامل الوحدة أكبر من صفر.'),
            'sfda_no.regex' => __('رقم التسجيل في هيئة الغذاء والدواء: أحرف إنجليزية وأرقام وشرطة فقط.'),
            'sbs_code.regex' => __('رمز SBS: أحرف إنجليزية وأرقام وشرطة ونقطة فقط.'),
        ]);
        // ما تصنعه المنشأة لا مورّد له (TAS-3602)
        if (($data['type'] === 'made' || ($data['type'] === 'stock' && $request->boolean('in_house'))) && filled($data['preferred_supplier_id'] ?? null)) {
            throw ValidationException::withMessages(['preferred_supplier_id' => __('الصنف الذي تحضّره بنفسك لا مورّد له: احذف المورّد، أو اختر «جاهز من مورّد».')]);
        }

        return $data;
    }

    private const DRUG_FIELDS = ['drug_ingredient', 'drug_strength', 'drug_form', 'drug_maker', 'sfda_no', 'rx_required', 'sbs_code', 'nphies_type'];

    /** صفوف «البدائل والمنتجات المشابهة» من النافذة (TAS-2980): تُستبدل علاقات الصنف كلها */
    /** التصنيفات الإضافية من النافذة (TAS-3751): بلا الأساسي، ولا تُلمس إن لم يُرسل القسم (مثل الإضافة السريعة) */
    private function syncCategories(Request $request, Product $product, array $data): void
    {
        if ($request->has('categories_form')) {
            $product->extraCategories()->sync(array_values(array_diff(array_unique(array_map('intval', $data['extra_category_ids'] ?? [])), [(int) $product->category_id])));
        }
    }

    private function syncRelations(Request $request, Product $product, array $data): void
    {
        if ($request->has('relations_form')) {
            app(Alternatives::class)->sync($product, $data['relations'] ?? []);
        }
    }

    /**
     * «له أحجام متغيرة» في النافذة (TAS-3404): الأحجام متغيرات بخيار واحد على VariantService. المفتاح المطفأ لا يحذف أحجامًا قائمة
     * (إلغاؤها بإيقاف كل حجم من صفحة المتغيرات)، فالصنف القائم بأحجام يُحفظ جدوله دائمًا.
     */
    private function syncSizes(Request $request, Product $product, array $data): void
    {
        if (! $request->has('sizes_form') || ! ($request->boolean('has_sizes') || ($product->has_variants && $request->has('sizes')))) {
            return;
        }
        if (! in_array($product->type, ['stock', 'made', 'service'], true)) {
            throw ValidationException::withMessages(['sizes' => __('الأحجام للصنف المخزني أو المحضَّر عند البيع أو الخدمة.')]);
        }
        app(VariantService::class)->saveSizes($product, array_values($data['sizes'] ?? []), $data['size_option'] ?? null);
        $product->refresh();
    }

    /** مجموعات الخيارات من قسم «المتجر الإلكتروني» أو «الأحجام والإضافات» في النافذة (TAS-2786، TAS-3404): للصنف، ولكل متغيراته إن كان صنفًا بمتغيرات */
    private function syncModifierGroups(Request $request, Product $product, array $data): void
    {
        if (! $request->has('store_form') && ! $request->has('mods_form')) {
            return;
        }
        $ids = ModifierGroup::where('establishment_id', $product->establishment_id)->whereIn('id', array_map('intval', $data['modifier_groups'] ?? []))->pluck('id')->all();
        $targets = $product->has_variants ? Product::where('parent_id', $product->id)->get()->push($product) : collect([$product]);
        foreach ($targets as $t) {
            $t->modifierGroups()->sync($ids);
        }
    }

    private function syncWholesale(Request $request, Product $product, array $data): void
    {
        if ($request->has('wholesale_price')) {
            PriceLists::setWholesale($product, isset($data['wholesale_price']) ? (float) $data['wholesale_price'] : null);
        }
        if ($request->has('online_price')) {
            PriceLists::setOnline($product, isset($data['online_price']) ? (float) $data['online_price'] : null);
        }
    }

    /** حقول البقالة من قسمها في النافذة: ما لم يُكتب يصير فارغًا */
    private function groceryAttributes(array $data): array
    {
        $num = fn ($k) => isset($data[$k]) && $data[$k] !== '' ? (float) $data[$k] : null;
        $nutrition = collect(Product::NUTRIENTS)->keys()->mapWithKeys(fn ($k) => [$k => $num('nutrition_'.$k)])->filter(fn ($v) => $v !== null)->all();

        return [
            'allergens' => array_values(array_intersect(array_keys(Product::ALLERGENS), (array) ($data['allergens'] ?? []))) ?: null,
            'net_amount' => $num('net_amount'), 'net_unit' => $num('net_amount') ? ($data['net_unit'] ?? null) : null,
            'pack_count' => isset($data['pack_count']) ? (int) $data['pack_count'] : null,
            'order_step' => $num('order_step'), 'order_min' => $num('order_min'), 'order_max' => $num('order_max'),
            'nutrition' => $nutrition ?: null,
        ];
    }

    /** المخفي عنه من قنوات النافذة، مع ما كان مخفيًا من قنوات لا تظهر فيها؛ null = يظهر في كل القنوات */
    private function hiddenChannels(Request $request, array $data, ?Product $product): ?array
    {
        $offered = array_keys(ProductToolsController::availableChannels($request->user()->establishment));
        $kept = array_diff((array) ($product?->hidden_channels ?? []), $offered);

        return array_values(array_unique([...$kept, ...array_diff($offered, (array) ($data['channels'] ?? []))])) ?: null;
    }

    private function attributes(Request $request, array $data, ?Product $product = null): array
    {
        return [
            ...collect($data)->except(['channels', 'extra_category_ids', 'barcodes', 'has_units', 'units', 'branch_prices', 'brand', 'custom', 'wholesale_price', 'online_price', 'opening_qty', 'opening_location_id', 'components', 'specs', 'storage', 'material_kind', 'storage_public', 'fulfilments', 'store_note', 'store_gift', 'seo_title', 'seo_description', 'menu_note', 'preorder', 'preorder_eta', 'preorder_pay', 'preorder_deposit', 'preorder_limit', 'modifier_groups', 'sizes', 'size_option', 'digital_max_downloads', 'digital_link_days', 'digital_low_at', 'digital_pattern', 'digital_instructions', 'digital_send', 'allergens', 'net_amount', 'net_unit', 'pack_count', 'order_step', 'order_min', 'order_max', ...array_map(fn ($k) => 'nutrition_'.$k, array_keys(Product::NUTRIENTS)), 'prep_story', 'prep_story_minutes', 'prep_story_temp', 'prep_story_pieces', 'relations', ...self::DRUG_FIELDS])->all(),
            ...$this->digitalAttributes($data, $product),
            // بيانات الدواء من قسمها في النافذة (نشاط الصيدلية)، وإلا تبقى كما هي
            ...($request->has('drug_section') ? collect(self::DRUG_FIELDS)->mapWithKeys(fn ($k) => [$k => $k === 'rx_required' ? $request->boolean('rx_required') : (trim((string) ($data[$k] ?? '')) ?: null)])->all() : []),
            // مواصفات صفحة المنتج تأتي من قسم «المتجر الإلكتروني»، أو من قسم «الإيجار» حين لا يكون المتجر مفعّلًا (TAS-3019)
            ...($request->has('store_form') || $request->has('specs_form') ? ['specs' => is_array($data['specs'] ?? null) ? Product::cleanSpecs($data['specs']) : Product::parseSpecs($data['specs'] ?? null)] : []),
            ...($request->has('store_form') ? ['store_note' => $request->boolean('store_note'), 'store_gift' => $request->boolean('store_gift'),
                'seo_title' => trim((string) ($data['seo_title'] ?? '')) ?: null, 'seo_description' => trim((string) ($data['seo_description'] ?? '')) ?: null] : []), // محركات البحث (TAS-3778)
            // الشراء المسبق (TAS-2878) من قسم المتجر أيضًا
            ...($request->has('store_form') ? ['preorder' => $request->boolean('preorder'), 'preorder_eta' => $data['preorder_eta'] ?? null, 'preorder_pay' => $data['preorder_pay'] ?? 'full',
                'preorder_deposit' => ($data['preorder_pay'] ?? null) === 'deposit' ? (int) $data['preorder_deposit'] : null, 'preorder_limit' => isset($data['preorder_limit']) ? (float) $data['preorder_limit'] : null] : []),
            ...($request->has('custom') ? ['custom_fields' => CustomField::merge(CustomField::for($request->user()->establishment_id, 'product'), $request->input('custom'), $product?->custom_fields)] : []),
            'establishment_id' => $request->user()->establishment_id,
            ...($request->has('brand') ? ['brand_id' => Brand::resolve($request->user()->establishment_id, $data['brand'] ?? null)] : []),
            'cost' => $data['cost'] ?? 0,
            'is_active' => $request->boolean('is_active'),
            // حقول قائمة الطعام تأتي من نافذة الصنف حين تكون إضافة المطعم مفعّلة، وإلا تبقى كما هي
            ...($request->has('grocery_form') ? $this->groceryAttributes($data) : []),
            ...(! $request->has('grocery_form') && $request->has('allergens_form') ? ['allergens' => $this->groceryAttributes($data)['allergens']] : []),
            // الحقائق الغذائية لكل حصة من قسم قائمة الطعام (TAS-3642)، و«الطاقة» من قسم البقالة تبقى كما هي
            ...(! $request->has('grocery_form') && $request->has('nutrition_form') ? ['nutrition' => (array_intersect_key((array) $product?->nutrition, ['energy' => 1]) + (array) $this->groceryAttributes($data)['nutrition']) ?: null] : []),
            // «غير متاح حاليًا» (TAS-3409): وقت الإيقاف يبقى كما هو عند الحفظ التالي، وإلغاؤه يُشعر من ينتظره
            ...($request->has('menu_form') ? ['unavailable_at' => $request->boolean('unavailable') ? ($product?->unavailable_at ?? now()) : null,
                'back_at' => $request->boolean('unavailable') && filled($data['back_at'] ?? null) ? \Illuminate\Support\Carbon::parse($data['back_at'], config('app.display_timezone'))->tz(config('app.timezone')) : null] : []),
            ...($request->has('menu_form') ? ['menu_note' => $request->boolean('menu_note')] : []), // صف «إضافة ملاحظة» في المنيو (TAS-3428)
            // طريقة التحضير (TAS-4284): بلا نوع تُمحى، والحرارة للمفرزن فقط
            ...($request->has('menu_form') ? ['prep' => filled($data['prep_story'] ?? null) ? array_filter(['kind' => $data['prep_story'], 'minutes' => isset($data['prep_story_minutes']) ? (int) $data['prep_story_minutes'] : null,
                'temp' => $data['prep_story'] === 'frozen' && isset($data['prep_story_temp']) ? (int) $data['prep_story_temp'] : null,
                'pieces' => $data['prep_story'] === 'frozen' && isset($data['prep_story_pieces']) ? (int) $data['prep_story_pieces'] : null,
                'pack' => empty($data['prep_story_pack_remove']) ? ($product?->prep['pack'] ?? null) : null], fn ($v) => $v !== null) : null] : []),
            ...($request->has('menu_form') ? ['menu_tags' => array_values(array_intersect(array_keys(Product::MENU_TAGS), $data['menu_tags'] ?? [])) ?: null, 'menu_icon' => $data['menu_icon'] ?? null] : []),
            // الإضافة السريعة لا ترسلهما: يبقى الصنف قابلًا للبيع والشراء
            'is_sellable' => $request->has('is_sellable') ? $request->boolean('is_sellable') : ($product?->is_sellable ?? true),
            // القنوات المعروضة في النافذة فقط تتغير، والمخفية عنها (إضافة غير مفعّلة) تبقى كما كانت
            ...($request->has('channels_form') ? ['hidden_channels' => $this->hiddenChannels($request, $data, $product)] : []),
            'no_discount' => $request->has('no_discount') ? $request->boolean('no_discount') : ($product?->no_discount ?? false),
            // «كمية غير محدودة» للجاهز فقط (TAS-3771)، والإضافة السريعة لا ترسله فيبقى كما هو
            ...($request->has('unlimited_stock') || $data['type'] !== 'stock' || $request->boolean('in_house') ? ['unlimited_stock' => $data['type'] === 'stock' && ! $request->boolean('in_house') && $request->boolean('unlimited_stock')] : []),
            // الإضافة السريعة والنافذة القديمة لا ترسلانه فيبقى كما هو
            ...($request->has('weight') ? ['weight' => filled($data['weight'] ?? null) ? round((float) $data['weight'], 3) : null] : []),
            ...($request->has('hs_code') ? ['hs_code' => filled($data['hs_code'] ?? null) ? \App\Shipping\HsCodes::normalize($data['hs_code']) : null] : []),
            ...($request->has('origin_country') ? ['origin_country' => filled($data['origin_country'] ?? null) ? strtoupper($data['origin_country']) : null] : []),
            // ما تصنعه المنشأة (بدفعات أو عند البيع) لا يُشترى ولا مورّد له (TAS-3602)
            'in_house' => $inHouse = $data['type'] === 'stock' && $request->boolean('in_house'),
            // ولا ضمان أجهزة لما تحضّره المنشأة
            ...($inHouse || $data['type'] === 'made' ? ['warranty_months' => null, 'warranty_agent_id' => null] : []),
            // المدة للضمان الخاص فقط، والنافذة القديمة أو الإضافة السريعة لا ترسل القاعدة فتبقى كما هي
            ...($request->has('return_rule') ? ['return_rule' => $rule = $data['return_rule'] ?? null, 'return_days' => $rule === 'days' ? (int) $data['return_days'] : null] : []),
            'is_purchasable' => ! $inHouse && $data['type'] !== 'made' && ($request->has('is_purchasable') ? $request->boolean('is_purchasable') : ($product?->is_purchasable ?? true)),
            'track_batches' => $data['type'] === 'stock' && $request->boolean('track_batches'),
            'track_serials' => $data['type'] === 'stock' && $request->boolean('track_serials'),
            // ظروف التخزين للصنف المخزني فقط، والإضافة السريعة لا ترسلها فتبقى كما هي
            'storage' => $data['type'] !== 'stock' ? null : ($request->has('storage') ? (($data['storage'] ?? 'ambient') === 'ambient' ? null : $data['storage']) : $product?->storage),
            // نوع الخامة (TAS-3963) للمخزني غير المعروض للبيع، والمكوّن = null، والإضافة السريعة لا ترسله فيبقى كما هو
            'material_kind' => $data['type'] !== 'stock' || $request->boolean('is_sellable', (bool) ($product?->is_sellable ?? true)) ? null : ($request->has('material_kind') ? (($data['material_kind'] ?? 'ingredient') === 'ingredient' ? null : $data['material_kind']) : $product?->material_kind),
            'storage_public' => $data['type'] === 'stock' && ($request->has('storage_public') ? $request->boolean('storage_public') : (bool) $product?->storage_public),
            // طرق الاستلام في نقطة البيع (TAS-2903): للمخزني والطقم، والكل = null
            'fulfilments' => ! in_array($data['type'], ['stock', 'bundle'], true) ? null : ($request->has('fulfilment_form') ? Product::cleanFulfilments($data['fulfilments'] ?? []) : $product?->fulfilments),
            'branch_pricing' => $request->boolean('branch_pricing'),
            // الموزون صنف مخزني بوحدة كيلو، ورقم الميزان بدون أصفار بادئة (نفس قراءة الباركود)
            // بلا إضافة الميزان لا تظهر الخانتان في النافذة، فتبقى قيمتا الصنف كما هما
            'is_weighed' => $weighed = $data['type'] === 'stock' && ($request->has('is_weighed') ? $request->boolean('is_weighed') : (bool) $product?->is_weighed),
            'scale_code' => ! $weighed ? null : ($request->has('scale_code') ? (($data['scale_code'] ?? '') !== '' ? (ltrim($data['scale_code'], '0') ?: '0') : null) : $product?->scale_code),
            // بدون مدة = بدون ضمان، والوكيل فقط لما يكون الضمان عليه
            ...((int) ($data['warranty_months'] ?? 0) > 0
                ? ['warranty_agent_id' => ($data['warranty_by'] ?? null) === 'agent' ? $data['warranty_agent_id'] : null]
                : ['warranty_months' => null, 'warranty_by' => null, 'warranty_agent_id' => null, 'warranty_terms' => null]),
        ];
    }

    /** شكل المنتج الرقمي وإعداداته (الملف المرفوع يبقى كما هو) */
    private function digitalAttributes(array $data, ?Product $product): array
    {
        if ($data['type'] !== 'digital') {
            return ['digital_kind' => null];
        }
        if ($product?->isDigital() && $product->digital_kind !== $data['digital_kind'] && DigitalDelivery::where('product_id', $product->id)->exists()) {
            throw ValidationException::withMessages(['digital_kind' => __('بيع هذا المنتج من قبل، فلا يتغير شكله — أنشئ صنفًا جديدًا.')]);
        }
        $keep = array_intersect_key($product?->digital ?? [], array_flip(['file', 'file_name', 'file_size']));

        return ['digital_kind' => $data['digital_kind'], 'digital' => $keep + array_filter([
            'max_downloads' => $data['digital_max_downloads'] ?? null, 'link_days' => $data['digital_link_days'] ?? null,
            'low_at' => $data['digital_low_at'] ?? null, 'pattern' => $data['digital_pattern'] ?? null,
            'instructions' => filled($data['digital_instructions'] ?? null) ? trim($data['digital_instructions']) : null,
            'send' => isset(DigitalGoods::SENDS[$data['digital_send'] ?? null]) ? $data['digital_send'] : null,
            'prep' => ($data['digital_prep'] ?? null) === 'prepare' ? 'prepare' : null, // الافتراضي جاهز
            // سياسة الاسترجاع (TAS-3960): الافتراضي لا يُسترجع، والمدة مع «خلال مدة» فقط
            'refund' => in_array($data['digital_refund'] ?? null, ['unused', 'days'], true) ? $data['digital_refund'] : null,
            'refund_days' => ($data['digital_refund'] ?? null) === 'days' ? (int) $data['digital_refund_days'] : null,
        ], fn ($v) => $v !== null)];
    }

    /**
     * وحدات الصنف (تحفظ رقم الوحدة الموجودة حتى ما تضيع أسعار الفروع وسطور الفواتير)، ثم سعر كل فرع.
     * branch_prices[branch_id][base|<رقم سطر الوحدة>] = السعر، والفاضي = السعر العام.
     */
    /** صورة عبوة البراند في قصة التحضير (TAS-4284): تُحفظ بشفافيتها في prep.pack، والقديمة تُحذف إن استُبدلت أو أُزيلت أو أُوقفت القصة */
    private function syncPrepPack(Request $request, Product $product, ?string $old): void
    {
        $prep = $product->prep;
        if ($prep && $request->hasFile('prep_story_pack')) {
            $prep['pack'] = ProductImage::prepPack($product, $request->file('prep_story_pack'));
            $product->forceFill(['prep' => $prep])->save();
        }
        if ($old && $old !== ($product->prep['pack'] ?? null)) {
            Storage::disk('local')->delete($old);
        }
    }

    private function syncUnits(Product $product, array $data): void
    {
        $rows = ! empty($data['has_units']) ? collect($data['units'] ?? [])->filter(fn ($u) => trim((string) ($u['name'] ?? '')) !== '') : collect();
        $base = Product::unitLabel($product->unit);
        $names = $rows->map(fn ($u) => trim($u['name']));
        if ($names->contains($base) || $names->unique()->count() !== $names->count()) {
            throw ValidationException::withMessages(['units' => __('يجب أن تختلف أسماء الوحدات عن بعضها وعن الوحدة الأساسية «:base».', ['base' => $base])]);
        }
        if ($rows->contains(fn ($u) => (float) $u['factor'] == 1.0)) {
            throw ValidationException::withMessages(['units' => __('المعامل 1 هو الوحدة الأساسية نفسها — استخدم معاملًا مختلفًا.')]);
        }
        $codes = $rows->pluck('barcode')->filter()->map(fn ($c) => trim($c));
        if ($codes->unique()->count() !== $codes->count()) {
            throw ValidationException::withMessages(['units' => __('باركود الوحدة مكرر.')]);
        }
        $this->assertBarcodesFree($product, $codes);

        $existing = $product->units()->get()->keyBy('id');
        $map = []; // سطر النموذج → رقم الوحدة
        $sort = 0;
        $defaultSet = false;
        foreach ($rows as $key => $u) {
            $attrs = [
                'establishment_id' => $product->establishment_id,
                'name' => trim($u['name']),
                'factor' => (float) $u['factor'],
                'price' => isset($u['price']) && $u['price'] !== '' ? (float) $u['price'] : null,
                'cost' => isset($u['cost']) && $u['cost'] !== '' ? (float) $u['cost'] : null,
                'barcode' => ! empty($u['barcode']) ? trim($u['barcode']) : null,
                'is_default_purchase' => ! $defaultSet && ! empty($u['is_default_purchase']),
                'sort' => $sort++,
            ];
            $defaultSet = $defaultSet || $attrs['is_default_purchase'];
            $unit = ! empty($u['id']) ? $existing->pull((int) $u['id']) : null;
            $unit ? $unit->update($attrs) : $unit = $product->units()->create($attrs);
            $map[(string) $key] = $unit->id;
        }
        $existing->each->delete(); // الوحدات المحذوفة (أسعار فروعها تنحذف معها)

        $product->branchPrices()->delete();
        if (! $product->branch_pricing) {
            return;
        }
        $branches = DB::table('branches')->where('establishment_id', $product->establishment_id)->pluck('id')->all();
        foreach ($data['branch_prices'] ?? [] as $branchId => $prices) {
            if (! in_array((int) $branchId, $branches, true)) {
                continue;
            }
            foreach ((array) $prices as $key => $price) {
                if ($price === null || $price === '') {
                    continue;
                }
                $unitId = (string) $key === 'base' ? null : ($map[(string) $key] ?? false);
                if ($unitId !== false) {
                    $product->branchPrices()->create(['branch_id' => (int) $branchId, 'product_unit_id' => $unitId, 'price' => (float) $price]);
                }
            }
        }
    }

    /** الباركود فريد على مستوى المنشأة: باركودات الأصناف الأخرى ووحداتها */
    public static function assertBarcodesFree(Product $product, $codes): void
    {
        if ($codes->isEmpty()) {
            return;
        }
        $taken = DB::table('product_barcodes')->where('establishment_id', $product->establishment_id)->where('product_id', '!=', $product->id)->whereIn('barcode', $codes)->pluck('barcode')
            ->merge(DB::table('product_units')->where('establishment_id', $product->establishment_id)->where('product_id', '!=', $product->id)->whereIn('barcode', $codes)->pluck('barcode'))
            ->merge(DB::table('products')->where('establishment_id', $product->establishment_id)->where('id', '!=', $product->id)->whereIn('sku', $codes)->pluck('sku'));
        if ($taken->isNotEmpty()) {
            throw ValidationException::withMessages(['barcodes' => __('الباركود مستخدم لصنف آخر: :codes', ['codes' => $taken->unique()->join('، ')])]);
        }
    }

    /** باركود في كل سطر، وللكرتون: «باركود×12» */
    public function syncBarcodes(Product $product, string $text): void
    {
        $rows = collect(preg_split('/[\r\n,]+/', $text))->map(fn ($l) => trim($l))->filter()->map(function ($line) {
            [$code, $qty] = array_pad(preg_split('/\s*[x×*]\s*/u', $line), 2, 1);

            return ['barcode' => preg_replace('/\s+/', '', $code), 'quantity' => max(1, (float) $qty)];
        })->unique('barcode');

        self::assertBarcodesFree($product, $rows->pluck('barcode'));
        $dup = $rows->pluck('barcode')->intersect($product->units()->whereNotNull('barcode')->pluck('barcode'));
        if ($dup->isNotEmpty()) {
            throw ValidationException::withMessages(['barcodes' => __('الباركود مستخدم لوحدة من وحدات الصنف: :codes', ['codes' => $dup->join('، ')])]);
        }

        $product->barcodes()->delete();
        foreach ($rows as $row) {
            $product->barcodes()->create($row + ['establishment_id' => $product->establishment_id]);
        }
    }

    /** حدود الطلب لموقع من سرعة البيع (من تقرير تخطيط المخزون) */
    public function autoReorder(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('stock'), 403);
        $loc = Location::whereIn('branch_id', $request->user()->branchIds())->findOrFail($request->integer('location'));
        $days = in_array($request->integer('days'), array_keys(StockPlanning::DAYS), true) ? $request->integer('days') : 30;
        $n = StockPlanning::applyReorderLevels($request->user()->establishment_id, $loc->id, $days);
        Alerts::forget($request->user());

        return back()->with('status', $n ? __('تم ضبط حد الطلب لـ :count صنف في «:location» حسب بيع آخر :days يوم.', ['count' => $n, 'location' => $loc->name, 'days' => $days]) : __('حدود الطلب مضبوطة مسبقًا — لا يوجد تغيير.'));
    }
}
