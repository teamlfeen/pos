<?php

namespace App\Http\Controllers;

use App\Http\Middleware\StoreGate;
use App\Models\AppointmentProvider;
use App\Models\BookableService;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\DigitalDelivery;
use App\Models\GymMembership;
use App\Models\GymPlan;
use App\Models\Influencer;
use App\Models\Invoice;
use App\Models\LoyaltyTransaction;
use App\Models\McpChange;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Marketing\Attribution;
use App\Models\OnlineStore;
use App\Models\OrderDeliverable;
use App\Models\OrderUpload;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\Promotion;
use App\Models\StoreCart;
use App\Models\StorePage;
use App\Models\VehicleLead;
use App\Payments\HyperPay;
use App\Services\Alternatives;
use App\Services\Bookings;
use App\Services\CategoryTree;
use App\Services\CustomerAccounts;
use App\Services\CustomerGoals;
use App\Services\DigitalGoods;
use App\Services\GymMemberships;
use App\Services\Influencers;
use App\Services\LfeenPay;
use App\Services\Loyalty;
use App\Services\Modifiers;
use App\Services\OnlineOrderService;
use App\Services\OrderForms;
use App\Services\Preorders;
use App\Services\PriceLists;
use App\Services\Pricing;
use App\Services\ProductProof;
use App\Services\ProductReviews;
use App\Services\HomeServices;
use App\Services\Promotions;
use App\Services\Referrals;
use App\Services\SaleService;
use App\Services\StockAlerts;
use App\Services\StoreAddresses;
use App\Services\StoreBanners;
use App\Services\StoreCarts;
use App\Services\StoreCompare;
use App\Services\StoreCustomers;
use App\Support\WorkOrderPrint;
use App\Services\StoreFavorites;
use App\Services\StoreLanding;
use App\Services\StoreLook;
use App\Services\StoreOpenAlerts;
use App\Services\StorePageBlocks;
use App\Services\StorePayments;
use App\Services\StorePopups;
use App\Services\StoreStats;
use App\Services\StoreThemes;
use App\Services\Tax;
use App\Shipping\Carriers;
use App\Shipping\Load;
use App\Support\Addons;
use App\Support\Barcode;
use App\Support\Currency;
use App\Support\Gifting;
use App\Support\GoogleMaps;
use App\Support\OptionPresets;
use App\Support\RichText;
use App\Support\SalesPolicy;
use App\Support\SearchMatch;
use App\Support\StoreDomain;
use App\Support\StoreMarks;
use App\Support\StorePageVars;
use App\Support\Vehicles;
use App\Wallet\CustomerWallet;
use App\Wallet\Prepaid;
use App\Wallet\StoreInfo;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** المتجر الإلكتروني العام: الرئيسية والأصناف وصفحة المنتج والسلة وإتمام الطلب وطلباتي وتتبع الطلب */
class StorefrontController extends Controller
{
    /** سطر السلة: خيارات المنتج وخدماته الإضافية، وملاحظة العميل، ومفتاح السطر في سلة الجهاز (TAS-2786) */
    private const LINE_RULES = [
        'items.*.modifiers' => ['nullable', 'array', 'max:100'], 'items.*.modifiers.*' => ['integer'],
        'items.*.note' => ['nullable', 'string', 'max:300'], 'items.*.key' => ['nullable', 'string', 'max:120'],
        // نموذج الطلب (TAS-2924): {f: قيم الحقول، a: كميات الخدمات الإضافية، rush}، والتحقق والتسعير في OrderForms::resolve
        'items.*.form' => ['nullable', 'array'], 'items.*.form.f' => ['nullable', 'array', 'max:40'], 'items.*.form.a' => ['nullable', 'array', 'max:30'],
        'items.*.form.a.*' => ['nullable', 'integer', 'min:0', 'max:999'], 'items.*.form.rush' => ['nullable', 'boolean'],
    ];

    public function __construct(private readonly OnlineOrderService $orders) {}

    /** الرئيسية: أقسام يرتبها التاجر (إعلان، بنرات، تصنيفات، مميزة، الأكثر مبيعًا، الجديد، الكل) */
    public function show(string $slug): View|RedirectResponse
    {
        $store = $this->store($slug);
        if ($store->gym_portal) { // بوابة النادي لا واجهة متجر لها (TAS-3618)
            return redirect(StoreDomain::route('store.membership', $store->slug));
        }
        $products = $this->catalog($store);
        $tiles = $this->tiles($products);
        $design = $store->designed();
        $pick = fn (array $ids, int $n) => $tiles->filter(fn ($t) => array_intersect($t['ids'], $ids))->sortBy(fn ($t) => min(array_map(fn ($id) => array_search($id, $ids, true), array_values(array_intersect($t['ids'], $ids)))))->take($n)->values();

        return view('store.home', $this->shared($store, $products) + [
            'design' => $design,
            'tiles' => $tiles,
            'featured' => $pick($design['featured'], OnlineStore::MAX_FEATURED),
            'best' => $pick($this->bestSellers($store), 8),
            'newest' => $tiles->sortByDesc('created')->take(8)->values(),
            // الموسمية الجارية أولًا، ثم ما يظهر طوال العام
            'occasions' => Gifting::on($store->establishment) ? collect(Gifting::activeOccasions($store->establishment))->sortBy(fn ($o) => $o['from'] === null)->values()->all() : [],
        ]);
    }

    /**
     * صفحة الأقسام والبحث: بحث وتصنيف، وفلاتر (السعر، والماركة، والتوفر، وخيارات المتغيرات) وترتيب (TAS-2756).
     * أعداد كل فلتر من نتائج القسم والبحث قبل الفلاتر، فلا يختفي خيار حين يُختار غيره.
     */
    public function products(Request $request, string $slug): View
    {
        $store = $this->store($slug);
        $products = $this->catalog($store);
        $listing = $store->designed()['listing'];
        $q = trim((string) $request->query('q'));
        $match = new SearchMatch($q);
        $cat = (string) $request->query('c');
        // وجهة بنر العرض الترويجي (TAS-2838): منتجات العرض الساري فقط
        $promo = $request->filled('promo') ? Promotion::where('establishment_id', $store->establishment_id)->find($request->integer('promo')) : null;
        $promoIds = $promo && $promo->state() === 'active'
            ? Product::whereIn('id', collect($products)->pluck('id'))->get()->filter(fn (Product $p) => $promo->appliesTo($p))->pluck('id')->all() : null;
        $base = $this->tiles($products)
            ->when($cat !== '', fn ($c) => $c->filter(fn ($t) => in_array($cat, $t['cats'], true))) // التصنيف وكل فروعه
            ->when($promo, fn ($c) => $c->filter(fn ($t) => array_intersect($t['ids'], $promoIds ?? []) !== []))
            ->when(! $match->empty(), fn ($c) => $c->filter(fn ($t) => $match->score($t['name'], $t['search']) !== null)); // الهمزات والأخطاء الإملائية (TAS-2867)

        // فلاتر المواصفات للسيارات (TAS-2931): الحقول المعلَّمة «فلتر» في قالب السيارات
        if (Vehicles::on($store->establishment)) {
            $specs = Vehicles::filterValues($store->establishment, $base->map(fn ($t) => (int) substr($t['key'], 1))->all());
            $base = $base->map(fn ($t) => $t + ['specs' => $specs[(int) substr($t['key'], 1)] ?? []]);
        }
        // رابط علامة تجارية من ذيل المتجر أو الصفحة الرئيسية (TAS-2962) يفلتر بها ولو كان فلتر العلامات مخفيًا
        $facets = $this->facets($base, ['rating' => $listing['filters']['rating'] && ProductReviews::on($store)] + ($request->filled('brand') ? ['brand' => true] : []) + $listing['filters']);
        // اسم الماركة بلغة الصفحة، وقيمة الفلتر اسمها الأساسي فلا تتغير روابطها (TAS-3952)
        $facets['brand_labels'] = $base->pluck('brand_label', 'brand')->filter()->all();
        $facets['specs'] = isset($specs) && $listing['filters']['options'] ? Vehicles::specFacets($store->establishment, $base) : [];
        $chosen = $this->chosenFilters($request, $facets);
        $tiles = $base
            ->when($chosen['min'] !== null, fn ($c) => $c->filter(fn ($t) => $t['price_max'] >= $chosen['min']))
            ->when($chosen['max'] !== null, fn ($c) => $c->filter(fn ($t) => $t['price'] <= $chosen['max']))
            ->when($chosen['brands'], fn ($c) => $c->filter(fn ($t) => in_array($t['brand'], $chosen['brands'], true)))
            ->when($chosen['stock'], fn ($c) => $c->filter(fn ($t) => $t['stock'] === null || $t['stock'] > 0))
            ->when($chosen['options'], fn ($c) => $c->filter(fn ($t) => collect($chosen['options'])->every(fn ($vals, $name) => array_intersect($vals, $t['opts'][$name] ?? []))))
            ->when($chosen['rating'], fn ($c) => $c->filter(fn ($t) => $t['rating_count'] > 0 && round($t['rating_avg'], 1) >= $chosen['rating']))
            ->when($chosen['cats'], fn ($c) => $c->filter(fn ($t) => array_intersect($chosen['cats'], $t['cats'])))
            ->when($chosen['specs'], fn ($c) => $c->filter(fn ($t) => Vehicles::specMatch($t['specs'] ?? [], $chosen['specs'])));

        $sort = isset(OnlineStore::LIST_SORTS[$request->query('sort')]) ? $request->query('sort') : $listing['sort'];
        $rank = $sort === 'best' ? array_flip($this->bestSellers($store)) : [];
        $tiles = match ($sort) {
            'new' => $tiles->sortByDesc('created'),
            'price_asc' => $tiles->sortBy('price'),
            'price_desc' => $tiles->sortByDesc('price'),
            'best' => $tiles->sortBy(fn ($t) => [min(array_map(fn ($id) => $rank[$id] ?? PHP_INT_MAX, $t['ids'])), $t['name']]),
            default => $tiles->sortBy('name'),
        };
        if ($q !== '') {
            rescue(fn () => StoreStats::search($request, $store, $q, $tiles->count())); // كلمات البحث في لوحة المتجر (TAS-2885)
        }
        $per = $listing['per_page'];
        $page = new LengthAwarePaginator($tiles->values()->forPage(max(1, $request->integer('page', 1)), $per), $tiles->count(), $per, max(1, $request->integer('page', 1)), ['path' => $request->url(), 'query' => $request->query()]);

        // مسار التنقل من الجذر إلى التصنيف المختار (TAS-2798)
        $category = $cat !== '' ? Category::where(['establishment_id' => $store->establishment_id, 'public_id' => $cat])->first() : null;
        $trail = $category ? CategoryTree::breadcrumb($category)->map(fn (Category $c) => ['cat' => $c->public_id, 'name' => $c->label()]) : collect();
        // زر الرجوع في رأس الصفحة (TAS-2821): البحث داخل قسم يرجع إلى القسم، والقسم الفرعي إلى أبيه، وغير ذلك إلى الرئيسية
        $back = match (true) {
            $category && $q !== '' => StoreDomain::route('store.products', [$store->slug, 'c' => $cat]),
            $trail->count() > 1 => StoreDomain::route('store.products', [$store->slug, 'c' => $trail[$trail->count() - 2]['cat']]),
            default => $store->url(),
        };

        $shared = $this->shared($store, $products);
        // طريقة التمرير (TAS-3059): كل الأقسام في صفحة واحدة، والقسم المطلوب في الرابط يُمرَّر إليه. البحث والتصفية والعرض الترويجي يبقون صفحة نتائج واحدة
        $sections = null;
        if ($listing['cats_mode'] === 'scroll' && $q === '' && ! $promo && ! $this->chosenCount($chosen) && ! $request->filled('occ') && ! $request->boolean('one')) {
            $sections = $this->scrollSections($shared['cats'], $tiles);
            $target = $cat === '' ? null : ($sections->firstWhere('cat', $cat) ?? $sections->first(fn ($s) => in_array($cat, $s['tiles']->first()['cats'], true)));
            $shared['scrollTo'] = $target['cat'] ?? null;
            [$cat, $trail, $back] = ['', collect(), $store->url()];
        }

        return view('store.products', $shared + ['page' => $page, 'q' => $request->query('q'), 'cat' => $cat, 'sort' => $sort, 'trail' => $trail, 'back' => $back, 'sections' => $sections,
            'listing' => $listing, 'facets' => $facets, 'chosen' => $chosen, 'chosenCount' => $this->chosenCount($chosen), 'promo' => $promo, 'brandIntro' => $this->brandIntro($store, $chosen['brands'], $page->total()),
            // البنرات الإعلانية (TAS-2838): للقسم المفتوح وآبائه، ولا تظهر في نتائج البحث العام
            'promos' => $q !== '' && $cat === '' ? ['category_top' => collect(), 'category_grid' => collect()] : [
                'category_top' => StoreBanners::live($store, 'category_top', $trail->pluck('cat')->all()),
                'category_grid' => StoreBanners::live($store, 'category_grid', $trail->pluck('cat')->all()),
            ]]);
    }

    /**
     * أقسام صفحة التمرير (TAS-3059) بترتيب شجرة الأقسام: لكل قسم منتجاته المباشرة بالترتيب المختار (بحد SCROLL_SECTION_MAX)،
     * والقسم بلا منتجات مباشرة لا يظهر، والمنتجات بلا قسم في «أخرى» آخرًا
     *
     * @return Collection<int, array{cat: string, name: string, path: ?string, depth: int, total: int, tiles: Collection}>
     */
    private function scrollSections(Collection $cats, Collection $tiles): Collection
    {
        // الصنف في كل أقسامه المباشرة (TAS-3751)
        $byCat = collect();
        foreach ($tiles as $t) {
            foreach (array_keys($t['dcats'] ?? []) ?: [$t['cat']] as $c) {
                $byCat[$c] = ($byCat[$c] ?? collect())->push($t);
            }
        }
        $rows = $cats->map(fn ($c) => ['cat' => $c['cat'], 'name' => $c['name'], 'path' => $c['depth'] > 0 ? implode(' › ', array_slice(explode(' › ', $c['path']), 0, -1)) : null, 'depth' => $c['depth']]);
        if ($byCat->has('')) {
            $rows->push(['cat' => '', 'name' => __('أخرى'), 'path' => null, 'depth' => 0]);
        }

        return $rows->filter(fn ($r) => $byCat->has($r['cat']))
            ->map(fn ($r) => $r + ['total' => $byCat[$r['cat']]->count(), 'tiles' => $byCat[$r['cat']]->take(OnlineStore::SCROLL_SECTION_MAX)->values()])->values();
    }

    /** خيارات الفلاتر وأعدادها من البطاقات: مدى السعر، والماركات، والمتوفر، وقيم كل خيار متغيرات له قيمتان فأكثر */
    private function facets(Collection $tiles, array $on): array
    {
        // التقييم (TAS-2841): عدد ما يبلغ كل حد، ويظهر الفلتر إن وُجد منتج مقيَّم
        $rated = $tiles->filter(fn ($t) => $t['rating_count'] > 0);
        $rating = $on['rating'] && $rated->isNotEmpty() ? collect(OnlineStore::RATING_STEPS)->mapWithKeys(fn ($n) => [$n => $rated->filter(fn ($t) => round($t['rating_avg'], 1) >= $n)->count()])->filter()->all() : [];
        // الأقسام (TAS-2841): القسم المباشر لكل منتج في النتائج بعدده، ويظهر حين تكون في النتائج أقسام متعددة
        $cats = [];
        if ($on['cats']) {
            foreach ($tiles as $t) {
                foreach ($t['dcats'] ?? ($t['cat'] !== '' ? [$t['cat'] => $t['category']] : []) as $c => $name) {
                    $cats[$c] = ['name' => $name, 'n' => ($cats[$c]['n'] ?? 0) + 1];
                }
            }
            $cats = collect($cats)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->all();
        }

        $options = [];
        foreach ($tiles as $t) {
            foreach ($t['opts'] as $name => $vals) {
                foreach ($vals as $v) {
                    $options[$name][$v] = ($options[$name][$v] ?? 0) + 1;
                }
            }
        }

        return [
            'price' => $on['price'] && $tiles->isNotEmpty() && $tiles->min('price') < $tiles->max('price_max') ? ['min' => (float) floor($tiles->min('price')), 'max' => (float) ceil($tiles->max('price_max'))] : null,
            'brands' => $on['brand'] ? $tiles->pluck('brand')->filter()->countBy()->sortKeys(SORT_NATURAL | SORT_FLAG_CASE)->all() : [],
            'stock' => $on['stock'] && $tiles->contains(fn ($t) => $t['stock'] === 0) ? $tiles->filter(fn ($t) => $t['stock'] === null || $t['stock'] > 0)->count() : null,
            // القيم بترتيبها القياسي (XS قبل S، و500 غ قبل 1 كغ…) وإلا أبجديًا (TAS-2872)
            'options' => $on['options'] ? collect($options)->filter(fn ($vals) => count($vals) > 1)->map(function ($vals) {
                $keys = array_map('strval', array_keys($vals));
                natcasesort($keys);

                return collect(OptionPresets::sortValues(array_values($keys)))->mapWithKeys(fn ($k) => [$k => $vals[$k]])->all();
            })->all() : [],
            'rating' => $rating,
            'cats' => count($cats) > 1 ? $cats : [],
        ];
    }

    /** الفلاتر المختارة من الرابط، والقيم التي ليست في الخيارات تُهمل */
    private function chosenFilters(Request $request, array $facets): array
    {
        $num = fn ($v) => is_numeric($v) && $v >= 0 ? (float) $v : null;
        $options = [];
        foreach ((array) $request->query('o', []) as $name => $vals) {
            $vals = array_values(array_intersect(array_map('strval', (array) $vals), array_map('strval', array_keys($facets['options'][$name] ?? []))));
            if ($vals) {
                $options[$name] = $vals;
            }
        }

        $specs = [];
        $sp = is_array($request->query('sp')) ? $request->query('sp') : [];
        foreach ($facets['specs'] ?? [] as $k => $f) {
            $in = $sp[$k] ?? null;
            if ($f['type'] === 'number' && is_array($in)) {
                $r = array_filter(['min' => $num($in['min'] ?? null), 'max' => $num($in['max'] ?? null)], fn ($v) => $v !== null);
                if ($r) {
                    $specs[$k] = $r;
                }
            } elseif ($f['type'] !== 'number' && ($vals = array_values(array_intersect(array_map('strval', (array) $in), array_map('strval', array_keys($f['values'])))))) {
                $specs[$k] = $vals;
            }
        }

        return [
            'specs' => $specs,
            'min' => $facets['price'] ? $num($request->query('min')) : null,
            'max' => $facets['price'] ? $num($request->query('max')) : null,
            'brands' => array_values(array_intersect(array_map('strval', (array) $request->query('brand', [])), array_map('strval', array_keys($facets['brands'])))),
            'stock' => $facets['stock'] !== null && $request->boolean('stock'),
            'options' => $options,
            'rating' => isset($facets['rating'][$request->integer('r')]) ? $request->integer('r') : null,
            'cats' => array_values(array_intersect(array_map('strval', (array) $request->query('k', [])), array_map('strval', array_keys($facets['cats'])))),
        ];
    }

    private function chosenCount(array $chosen): int
    {
        return ($chosen['min'] !== null || $chosen['max'] !== null ? 1 : 0) + count($chosen['brands']) + (int) $chosen['stock'] + collect($chosen['options'])->sum(fn ($v) => count($v))
            + ($chosen['rating'] ? 1 : 0) + count($chosen['cats']) + collect($chosen['specs'] ?? [])->sum(fn ($v) => isset($v['min']) || isset($v['max']) ? 1 : count($v));
    }

    /** رابط منتج ليس برمز صالح (مقطوع أو قديم): إلى منتجات المتجر نفسه مع التنبيه (BUG-3256) */
    public function productGone(string $slug): RedirectResponse
    {
        return $this->goneToProducts($this->store($slug));
    }

    private function goneToProducts($store): RedirectResponse
    {
        // في معاينة المحرر المرئي (TAS-3757) يبقى رمز المحرر في الرابط
        $keep = StoreThemes::editing() ? '?'.http_build_query(array_filter(['editor' => request()->query('editor'), 'device' => request()->query('device')])) : '';

        return redirect(StoreDomain::route('store.products', $store->slug).$keep)->with('status', __('هذا المنتج لم يعد متاحًا في المتجر — تصفّح المنتجات المتاحة.'));
    }

    /** صفحة المنتج: المعرض والسعر والخيارات والكمية والوصف والمواصفات والتوفر في الفروع وأصناف مشابهة */
    public function product(Request $request, string $slug, string $product, SaleService $sales): View|RedirectResponse
    {
        $store = $this->store($slug);
        $products = $this->catalog($store);
        try {
            ['model' => $model, 'head' => $head, 'source' => $source, 'variants' => $variants, 'selected' => $selected, 'models' => $models] = $this->productContext($request, $store, $products, $product, $sales);
        } catch (ModelNotFoundException|NotFoundHttpException) {
            // رابط منتج حُذف أو أُخفي أو استُبدل: يبقى الزائر في المتجر بدل صفحة خطأ عامة (BUG-3255)
            return $this->goneToProducts($store);
        }
        $tiles = $this->tiles($products);
        $key = $head->has_variants ? 'g'.$head->id : 'p'.$model->id;
        $images = $variants->mapWithKeys(fn ($p) => [$p['id'] => $models[$p['id']]->galleryUrls() ?: $source->galleryUrls()]);

        return view('store.product', $this->shared($store, $products) + [
            'head' => $source,
            'promos' => StoreBanners::live($store, 'product', $selected['cats'] ?? []), // البنرات الإعلانية لصفحة المنتج (TAS-2838)
            // كما في إتمام الطلب (TAS-3091): الدفع عند الاستلام إن كان متاحًا، والتوصيل بشركات الشحن وحدها رسومه عند الإتمام
            'cod' => app(StorePayments::class)->cod($store),
            'ownDelivery' => $store->ownDelivery(),
            // سطر التوصيل يذكر الشركات المفعّلة فعلًا بأسمائها، لا عبارة عامة (TAS-3771)
            'carrierNames' => $store->carriers()->map->publicName()->unique()->reject(fn ($n) => $n === __('شركة شحن'))->values(),
            // خدمة تُنفَّذ عن بُعد (BUG-4387): كما في الإتمام، بلا استلام ولا توصيل ولا دفع عند الاستلام
            'remote' => OnlineOrderService::remote($model, $store),
            // المنتج الرقمي (TAS-3561): كيف يصل العميل بدل الشحن والاستلام، بالطرق التي تعمل فعلًا
            'digital' => $model->isDigital() ? [
                'kind' => $model->digital_kind, 'ways' => DigitalGoods::ways($model, $store->branch_id),
                'downloads' => (int) DigitalGoods::setting($model, 'max_downloads'), 'days' => (int) DigitalGoods::setting($model, 'link_days'),
                'prep' => DigitalGoods::prepares($model), // يُجهَّز بعد الطلب (BUG-5113)
            ] : null,
            'name' => $source->label(),
            'variants' => $variants,
            'selected' => $selected,
            'images' => $images,
            'optRows' => $this->optionRows($source, $variants, $images->all()),
            'sizeGuide' => $source->has_variants ? $source->size_guide : null,
            'picker' => true,
            'specs' => $this->specs($source, $models[$selected['id']]),
            'facts' => ['allergens' => $source->allergenList(), 'nutrition' => $source->nutritionRows()], // الحقائق الغذائية (TAS-3642)
            // معرض السيارات (TAS-2931): ورقة كل فئة، وتصنيف الصور، والتمويل والعربون
            'vehicle' => $this->vehicle($store, $source, $models),
            'groups' => $models->map(fn (Product $m) => $this->optionGroups($store, $m)),
            // نموذج الطلب (TAS-2924): الحقول والمرفقات والخدمات الإضافية والمستعجل وإعدادات التنفيذ، والمنتجات المرتبطة
            'orderForm' => $orderForm = OrderForms::forStore($source, $store->establishment),
            'related' => ($rel = OrderForms::of($source)['settings']['related']) ? $tiles->filter(fn ($t) => in_array($t['key'], [...array_map(fn ($id) => 'p'.$id, $rel), ...array_map(fn ($id) => 'g'.$id, $rel)], true))
                ->sortBy(fn ($t) => array_search((int) substr($t['key'], 1), $rel, true))->values() : collect(),
            'applePay' => app(StorePayments::class)->applePayDirect($store),
            'branches' => $store->pickup && $variants->contains(fn ($p) => $p['stock'] !== null) ? $store->pickupBranches($variants->where('stock', '!==', null)->pluck('id')->all()) : [],
            // المشابهة: القسم نفسه أولًا، ثم ما يشاركه أقرب أب (TAS-2798)
            // التقييمات (TAS-2843): الملخص وأول صفحة، وnull حين أوقفها التاجر
            'reviews' => ProductReviews::on($store) ? ProductReviews::summary($source->id) + ['rows' => ProductReviews::page($source->id)] : null,
            // المبيعات وآخر شراء ونقاط الولاء والتقسيط (TAS-2842)
            'proof' => ProductProof::for($store, $variants->pluck('id')->all()),
            'lightbox' => true,
            // البدائل والمكملة (TAS-2980): ما حدده التاجر، والجنيس بالمادة الفعالة والتركيز؛ والمشابهة بعدها بلا تكرار
            'alternatives' => $alts = $this->relatedTiles($tiles, $relIds = app(Alternatives::class)->relatedIds($models[$selected['id']] ?? $source, true), fn ($k) => $k !== 'complement', $key),
            'complements' => $comp = $this->relatedTiles($tiles, $relIds, fn ($k) => $k === 'complement', $key),
            'rx' => (bool) ($models[$selected['id']] ?? $source)->rx_required,
            'similar' => $tiles->reject(fn ($t) => $t['key'] === $key || $alts->contains('key', $t['key']) || $comp->contains('key', $t['key']))->map(fn ($t) => $t + ['rank' => $this->sharedDepth($selected['cats'], $t['cats'])])
                ->where('rank', '>', 0)->sortByDesc('rank')->take(8)->values(),
        ]);
    }

    /**
     * العرض السريع من بطاقة المنتج (TAS-2817): بيانات المنتج تُطلب عند فتح النافذة فقط — الصور لكل خيار، والسعر بعد العروض،
     * والتوفر، والوصف المختصر، والمتغيرات، ومجموعات الخيارات، ورابط الصفحة الكاملة
     */
    public function quick(Request $request, string $slug, string $product, SaleService $sales): JsonResponse
    {
        $store = $this->store($slug);
        $products = $this->catalog($store);
        ['head' => $head, 'source' => $source, 'variants' => $variants, 'selected' => $selected, 'models' => $models] = $this->productContext($request, $store, $products, $product, $sales);
        $desc = trim((string) $source->descriptionLabel());

        return response()->json([
            'name' => $source->label(),
            'brand' => $head->brand?->label(),
            'url' => StoreDomain::route('store.product', [$store->slug, $source->public_id]),
            'desc' => $desc === '' ? null : Str::limit(RichText::plain($desc), 280),
            'selected' => $selected['id'],
            'variants' => $variants->map(fn ($p) => ['id' => $p['id'], 'pid' => $p['pid'], 'label' => $p['variant'] ?: $p['name'], 'price' => $p['price'], 'offer' => $p['offer'], 'was' => $p['was'] ?? null, 'stock' => $p['stock'], 'pre' => $p['pre'], 'vals' => (object) $p['vals']])->values(),
            'images' => $variants->mapWithKeys(fn ($p) => [$p['id'] => array_slice($models[$p['id']]->galleryUrls() ?: $source->galleryUrls(), 0, 8)]),
            // صف لكل خيار (TAS-2872) بالقالب نفسه في صفحة المنتج، وnull = أزرار المتغيرات
            'picker' => ($rows = $this->optionRows($source, $variants, $variants->mapWithKeys(fn ($p) => [$p['id'] => $models[$p['id']]->galleryUrls() ?: $source->galleryUrls()])->all()))->isNotEmpty()
                ? view('store.variant-options', ['rows' => $rows, 'selVals' => $selected['vals'], 'guide' => false, 'lastPiece' => false, 'prefix' => 'q'])->render() : null,
            'swatches' => ! empty($source->option_images['option']) && ! empty($source->option_images['values']), // صورة اللون على زر المتغير (TAS-2871)
            'groups' => $models->map(fn (Product $m) => $this->optionGroups($store, $m)),
            // نموذج طلب (TAS-2924): يُملأ في صفحة المنتج، فالعرض السريع يفتحها بدل الإضافة
            'form' => OrderForms::active(OrderForms::of($source)),
            // عناصر صفحة المنتج نفسها (TAS-2842): المعرض، والمبيعات وآخر شراء، والولاء، والتقسيط، والتقييم، والمعرّف للمفضلة والمشاركة
            'pid' => $source->public_id,
            'proof_html' => view('store.product-proof', ['proof' => $proof = ProductProof::for($store, $variants->pluck('id')->all()),
                'price' => $selected['offer']['price'] ?? $selected['price'], 'cur' => Currency::symbol($store->establishment->currency)])->render(),
            'zoom' => $proof['design']['zoom'], 'lightbox' => $proof['design']['lightbox'], 'stock_status' => $proof['design']['stock'],
            'rating' => $proof['design']['float_rating'] && ProductReviews::on($store) && $source->rating_count ? ['avg' => round((float) $source->rating_avg, 1), 'count' => (int) $source->rating_count, 'url' => StoreDomain::route('store.product', [$store->slug, $source->public_id]).'#reviews'] : null,
        ]);
    }

    /** المنتج وخياراته المعروضة في المتجر بأسعارها بعد العروض التلقائية — لصفحة المنتج والعرض السريع */
    private function productContext(Request $request, OnlineStore $store, array $products, string $product, SaleService $sales): array
    {
        $model = Product::withTemplates()->with('brand:id,name', 'parent.brand:id,name')->where('establishment_id', $store->establishment_id)->where('public_id', $product)->firstOrFail();
        $head = $model->has_variants ? $model : ($model->parent ?? $model);
        $variants = collect($products)->filter(fn ($p) => $head->has_variants ? $p['parent_id'] === $head->id : $p['id'] === $model->id)->sortBy('vsort')->values();
        abort_if($variants->isEmpty(), 404);
        $selected = $variants->firstWhere('pid', (string) $request->query('v')) ?? $variants->firstWhere('id', $model->id) ?? $variants->first(fn ($p) => $p['stock'] === null || $p['stock'] > 0) ?? $variants->first();

        // سعر الوحدة بعد العروض التلقائية (السعر قبلها مشطوب)
        $offers = [];
        foreach ($sales->priceLines($store->establishment, $variants->map(fn ($p) => ['product_id' => $p['id'], 'quantity' => 1])->all(), (int) $store->branch_id, PriceLists::forStore($store->establishment_id, (int) $store->branch_id)) as $l) {
            if ($l['promotion_discount'] > 0 && $l['line_total'] > 0) {
                $offers[$l['product_id']] = ['price' => round($l['line_total'], 2), 'name' => $l['promotion_name']];
            }
        }
        // يحل محل سعر العرض الرقمي الذي يضعه الكتالوج للبطاقات (TAS-2841) — الصفحة تحتاج {price, name}
        $variants = $variants->map(fn ($p) => array_merge($p, ['offer' => $offers[$p['id']] ?? null]))->values();
        // الهدية (TAS-3955): «اشترِ X واحصل على Y مجانًا» تظهر قسمًا بقيمتها تحت السعر، وتُضاف قطعها تلقائيًا في السلة
        $gifts = $this->winningGifts($store, Product::whereIn('id', $variants->pluck('id'))->get(), $sales);
        // والعرض الذي يطبّقه الخادم هو الهدية: يُدفع السعر كاملًا وتأتي القطع المجانية، فلا يظهر خصم آخر للقطعة الواحدة
        $variants = $variants->map(fn ($p) => array_merge($p, ($g = $gifts[$p['id']] ?? null) ? ['offer' => null, 'gift' => ['buy' => (int) $g->buy_qty, 'get' => (int) $g->get_qty, 'name' => $g->name,
            'ends' => $g->ends_at?->timezone(config('app.display_timezone'))->translatedFormat('j F')]] : ['gift' => null]))->values();
        // عروض الكمية (TAS-3959): «2 بـ 159» بطاقات تحت السعر تضبط الكمية، والهدية لها قسمها
        $deals = $this->qtyDeals($store, Product::whereIn('id', $variants->pluck('id')->diff(array_keys($gifts)))->get());
        $variants = $variants->map(fn ($p) => array_merge($p, ['deals' => $deals[$p['id']] ?? []]))->values();

        return ['model' => $model, 'head' => $head, 'source' => $head->has_variants ? $head : $model, 'variants' => $variants,
            'selected' => $variants->firstWhere('id', $selected['id']), 'models' => Product::with('modifierGroups', 'taxRate')->whereIn('id', $variants->pluck('id'))->get()->keyBy('id')];
    }

    /**
     * صفوف اختيار المتغير (TAS-2872): خيارات القالب بترتيبها القياسي وقيمها الموجودة في المتغيرات المعروضة، وصورة اللون على قيمته.
     * فارغة لغير القوالب أو إن نقص متغيرًا قيمةُ خيار (فتبقى أزرار المتغيرات).
     */
    private function optionRows(Product $head, Collection $variants, array $images): Collection
    {
        if (! $head->has_variants || $variants->count() < 2) {
            return collect();
        }
        $rows = collect($head->variant_options ?? [])->map(fn ($o) => [
            'name' => (string) $o['name'],
            'values' => collect(OptionPresets::sortValues(array_map('strval', (array) $o['values'])))
                ->filter(fn ($v) => $variants->contains(fn ($p) => ($p['vals'][$o['name']] ?? null) === $v))->values()->all(),
        ])->filter(fn ($r) => $r['values'])->values();
        if ($rows->isEmpty() || $variants->contains(fn ($p) => $rows->contains(fn ($r) => ! isset($p['vals'][$r['name']])))) {
            return collect();
        }
        $imgOption = ! empty($head->option_images['values']) ? ($head->option_images['option'] ?? null) : null;

        return $rows->map(fn ($r) => $r + ['swatches' => $r['name'] !== $imgOption ? [] : collect($r['values'])
            ->mapWithKeys(fn ($v) => [$v => $images[$variants->first(fn ($p) => $p['vals'][$r['name']] === $v)['id']][0] ?? null])->filter()->all()]);
    }

    /** المفضلة (TAS-2776): للعميل من حسابه، وللزائر من جهازه (?ids=) — بالأسعار الحالية والتوفر، وتنبيه بما عاد متوفرًا */
    public function favorites(Request $request, string $slug): View
    {
        $store = $this->store($slug);
        $products = $this->catalog($store);
        $customer = StoreCustomers::current($store->establishment_id);
        $ids = $customer ? StoreFavorites::ids($store, $customer)
            : array_slice(array_values(array_filter(explode(',', (string) $request->query('ids')), fn ($v) => preg_match('/^[A-Za-z0-9]{6,40}$/', $v))), 0, StoreFavorites::MAX);
        $order = array_flip($ids);
        $tiles = $this->tiles($products)->filter(fn ($t) => isset($order[$t['pid']]))->sortBy(fn ($t) => $order[$t['pid']])->values();
        $back = $customer ? StoreFavorites::restocked($store, $customer, $tiles->mapWithKeys(fn ($t) => [$t['pid'] => $t['stock'] !== null && $t['stock'] <= 0])->all()) : [];

        return view('store.favorites', $this->shared($store, $products) + ['tiles' => $tiles, 'back' => $back, 'guestIds' => $customer ? null : $ids]);
    }

    /**
     * مقارنة المنتجات (TAS-2936): ?ids= بمعرّفات المنتجات العامة (حتى 4)، فالرابط يُشارك. يبقى من القسم نفسه ما يوافق أول منتج،
     * وما لا يُقارن أو لم يعد في المتجر يسقط. بلا معرّفات تعرض الصفحة حالة فارغة، والسكربت يملؤها مما في شريط المقارنة على الجهاز
     */
    public function compare(Request $request, string $slug): View
    {
        $store = $this->store($slug);
        $set = StoreCompare::settings($store);
        abort_unless($set['on'] && $set['cats'], 404);
        $products = $this->catalog($store);
        $tiles = $this->tiles($products)->keyBy('pid');
        $ids = array_slice(array_values(array_unique(array_filter(explode(',', (string) $request->query('ids')), fn ($v) => preg_match('/^[A-Za-z0-9]{6,40}$/', $v)))), 0, StoreCompare::MAX);
        $cols = collect($ids)->map(fn ($id) => ($t = $tiles[$id] ?? null) && ($g = StoreCompare::group($set, $t['cats'])) ? $t + ['cmp' => $g] : null)->filter()->values();
        $group = $cols->first()['cmp'] ?? null;
        $cols = $cols->where('cmp', $group)->values();
        $models = Product::withTemplates()->where('establishment_id', $store->establishment_id)->whereIn('public_id', $cols->pluck('pid'))->with('brand:id,name', 'variants')->get()->keyBy('public_id');
        $shared = $this->shared($store, $products);

        return view('store.compare', $shared + [
            'cols' => $cols, 'set' => $set,
            'groupName' => $group ? Category::where('establishment_id', $store->establishment_id)->where('public_id', $group)->first()?->label() : null,
            'sections' => $cols->count() ? StoreCompare::table($store, $set, $cols, $models, $shared['cur']) : [],
        ]);
    }

    /** «شوهدت مؤخرًا» (TAS-2936): بطاقات المنتجات بترتيب ما شاهده العميل على جهازه، بلا المنتج الحالي */
    public function recent(Request $request, string $slug): View
    {
        $store = $this->store($slug);
        $set = StoreCompare::settings($store);
        abort_unless($set['recent'], 404);
        $ids = array_slice(array_values(array_unique(array_filter(explode(',', (string) $request->query('ids')), fn ($v) => preg_match('/^[A-Za-z0-9]{6,40}$/', $v)))), 0, 20);
        $ids = array_values(array_diff($ids, [(string) $request->query('skip')]));
        $products = $this->catalog($store);
        $order = array_flip($ids);
        $tiles = $this->tiles($products)->filter(fn ($t) => isset($order[$t['pid']]))->sortBy(fn ($t) => $order[$t['pid']])->take($set['recent_count'])->values();

        return view('store.recent', $this->shared($store, $products) + ['tiles' => $tiles]);
    }

    /** مناسبة محل الهدايا (TAS-2934): منتجات قسمها (أو كل المنتجات) بعنوانها، وتُختار في بطاقة الإهداء */
    public function occasion(string $slug, string $occasion): RedirectResponse
    {
        $store = $this->store($slug);
        $est = $store->establishment;
        abort_unless(Gifting::on($est), 404);
        $o = collect(Gifting::activeOccasions($est))->firstWhere('key', $occasion) ?? abort(404);
        $cat = $o['category_id'] ? Category::where('establishment_id', $est->id)->whereKey($o['category_id'])->value('public_id') : null;

        return redirect(StoreDomain::route('store.products', array_filter([$store->slug, 'c' => $cat, 'occ' => $o['key']])));
    }

    /** صورة تسليم الهدية للمرسل (برمز صفحة طلبه) */
    public function giftPhoto(string $token)
    {
        $order = OnlineOrder::where('public_token', $token)->firstOrFail();
        $path = $order->gift['photo'] ?? null;
        abort_unless($path && Gifting::settings($order->store?->establishment)['photo'] && Storage::disk('local')->exists($path), 404);

        return response(Storage::disk('local')->get($path), 200, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, max-age=86400']);
    }

    /** إضافة صنف إلى مفضلة العميل أو إزالته؛ يرجع القائمة كلها */
    public function favorite(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        $data = $request->validate(['product' => ['required', 'string', 'max:40'], 'on' => ['required', 'boolean']]);
        $customer = StoreCustomers::current($store->establishment_id);
        abort_unless($customer, 401);

        return response()->json(['ids' => StoreFavorites::toggle($store, $customer, $data['product'], (bool) $data['on'])]);
    }

    /** دمج مفضلة الجهاز في الحساب بعد الدخول */
    public function syncFavorites(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        $data = $request->validate(['ids' => ['present', 'array', 'max:'.StoreFavorites::MAX], 'ids.*' => ['string', 'max:40']]);
        $customer = StoreCustomers::current($store->establishment_id);
        abort_unless($customer, 401);

        return response()->json(['ids' => StoreFavorites::merge($store, $customer, $data['ids'])]);
    }

    /** «نبّهني عند التوفر» (TAS-2781): العميل الداخل بجواله في حسابه، والزائر بجوال أو بريد يكتبه */
    public function stockAlert(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        $data = $request->validate(['product' => ['required', 'string', 'max:40'], 'phone' => ['nullable', 'string', 'max:20'], 'email' => ['nullable', 'email:rfc', 'max:150']]);
        $customer = StoreCustomers::current($store->establishment_id);
        $alert = StockAlerts::subscribe($store, $data['product'], $customer, $data['phone'] ?? null, $data['email'] ?? null, $request->ip());

        return response()->json(['ok' => true, 'via' => $alert->phone ? 'phone' : 'email', 'ids' => $customer ? StockAlerts::ids($store, $customer) : null]);
    }

    /** اشتراك الزائر من نافذة منبثقة (TAS-2833): جواله يُحفظ عميلًا بموافقة التسويق */
    public function subscribe(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        $data = $request->validate(['popup' => ['required', 'string', 'regex:/^[a-z0-9]{8}$/'], 'phone' => ['required', 'string', 'max:20']], ['phone.required' => __('اكتب رقم جوالك.')]);
        [, $already] = StorePopups::subscribe($store, $data['popup'], $data['phone'], StoreCustomers::current($store->establishment_id), $request->ip());

        return response()->json(['ok' => true, 'already' => $already]);
    }

    /** إحصاءات النوافذ المنبثقة (TAS-2976): ظهور أو نقرة أو تحويل */
    public function popupEvent(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        $data = $request->validate(['popup' => ['required', 'string', 'regex:/^[a-z0-9]{8}$/'], 'event' => ['required', Rule::in(StorePopups::EVENTS)]]);
        StorePopups::record($store, $data['popup'], $data['event']);

        return response()->json(['ok' => true]);
    }

    /** «أبلغني عند الافتتاح» من صفحة الصيانة (TAS-2920) */
    public function openAlert(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        abort_if($store->state() === 'open' || ! $store->maintenancePage()['notify'], 404);
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']], ['phone.required' => __('اكتب رقم جوالك.')]);
        [, $already] = StoreOpenAlerts::subscribe($store, $data['phone'], StoreCustomers::current($store->establishment_id)?->id, $request->ip());

        return response()->json(['ok' => true, 'already' => $already, 'message' => $already ? __('رقمك مسجّل من قبل، وسنرسل لك رسالة عند الافتتاح.') : __('سجّلنا رقمك، وسنرسل لك رسالة عند الافتتاح.')]);
    }

    /** رابط «معاينة المتجر» الموقّع (TAS-2920): يفتح للتاجر المتجر المغلق أو الذي في الصيانة في هذه الجلسة */
    public function preview(Request $request, string $slug): RedirectResponse
    {
        abort_unless($request->hasValidSignature(), 403);
        $store = $this->store($slug);
        StoreGate::startPreview($store, $request);

        return redirect($store->url().($request->query('to') === 'maintenance' ? '?maintenance=1' : ''));
    }

    /** السلة المتروكة (TAS-2754): سلة العميل الداخل تُحفظ في الخادم مع كل تغيير */
    public function syncCart(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        $data = $request->validate(['items' => ['present', 'array', 'max:'.OnlineOrderService::MAX_LINES], 'items.*.product_id' => ['required', 'integer'], 'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:10000'], ...self::LINE_RULES,
            'items.*.label' => ['nullable', 'string', 'max:300'], 'items.*.plus' => ['nullable', 'numeric', 'min:0', 'max:100000']]);
        $customer = StoreCustomers::current($store->establishment_id);
        abort_unless($customer, 401);
        $items = array_map(fn ($i) => array_filter(['product_id' => (int) $i['product_id'], 'quantity' => (float) $i['quantity'], 'key' => $i['key'] ?? null, 'modifiers' => $i['modifiers'] ?? null,
            'note' => $i['note'] ?? null, 'label' => $i['label'] ?? null, 'plus' => isset($i['plus']) ? (float) $i['plus'] : null], fn ($v) => $v !== null && $v !== '' && $v !== []), $data['items']);
        $cart = StoreCarts::sync($store, $customer, $items, app()->getLocale());

        return response()->json(['ok' => true, 'saved' => (bool) $cart]);
    }

    /** رابط التذكير: يعيد أصناف السلة إلى الجهاز وكود الخصم إن وُجد، ثم يفتح السلة */
    public function restoreCart(string $slug, string $token): View|RedirectResponse
    {
        $store = $this->store($slug);
        $cart = StoreCart::where('online_store_id', $store->id)->where('token', $token)->first();
        if (! $cart || $cart->online_order_id) {
            return redirect(StoreDomain::route('store.cart', $store->slug));
        }
        $cart->restored_at ??= now();
        $cart->save();
        [$items, $extras] = StoreCarts::payload($cart);

        return view('store.cart-restore', ['store' => $store, 'items' => $items, 'extras' => $extras, 'code' => StoreCarts::code($store), 'to' => StoreDomain::route('store.cart', $store->slug)]);
    }

    /** مواقع الفروع (TAS-2777): قائمة الفروع الظاهرة، وخريطة Google حين يُضبط مفتاحها من لوحة المنصة */
    public function branches(string $slug): View
    {
        $store = $this->store($slug);
        abort_unless($store->showsBranches(), 404);

        return view('store.branches', $this->shared($store, null) + ['branches' => $store->locations(), 'mapsKey' => GoogleMaps::key()]);
    }

    public function cart(string $slug): View
    {
        $store = $this->store($slug);
        $products = $this->catalog($store);
        $design = $store->designed()['cart'];

        return view('store.cart', $this->shared($store, $products) + [
            'cartDesign' => $design,
            'promos' => StoreBanners::live($store, 'cart'),
            // «قد يعجبك أيضًا» (TAS-2756): الأكثر مبيعًا المتوفر، وتُخفي الصفحةُ ما في السلة وتعرض أولها حتى CART_SUGGEST_MAX
            'suggest' => $design['suggest'] ? $this->cartSuggestions($store, $products) : collect(),
            'hasCodes' => Promotion::where('establishment_id', $store->establishment_id)->where('is_active', true)->whereNotNull('code')->exists(),
        ]);
    }

    /** إتمام الطلب: بحساب العميل (رمز على الجوال) حين يطلبه المتجر */
    public function checkout(string $slug): View|RedirectResponse
    {
        $store = $this->store($slug);
        $customer = StoreCustomers::current($store->establishment_id);
        if (! $customer && StoreCustomers::requiredBefore($store)) {
            return redirect(StoreDomain::route('store.login', [$store->slug, 'next' => 'checkout']));
        }
        $last = $customer ? OnlineOrder::where('party_id', $customer->id)->where('online_store_id', $store->id)->where('fulfilment', 'delivery')->latest('id')->first(['address', 'zone_id', 'lat', 'lng', 'city', 'shipping_carrier_id', 'courier_id']) : null;

        return view('store.checkout', $this->shared($store, $this->catalog($store)) + [
            'hasCodes' => Addons::storeOn($store, 'store_coupons') && Promotion::where('establishment_id', $store->establishment_id)->where('is_active', true)->whereNotNull('code')->exists(),
            'last' => $last,
            'addresses' => $customer ? StoreAddresses::list($customer)->map->payload()->values() : collect(),
            'mapsKey' => GoogleMaps::key(),
            'carriers' => $store->carriers(),
            'ownDelivery' => $store->ownDelivery(),
            'payMethods' => app(StorePayments::class)->methods($store),
            'lfeenPay' => app(LfeenPay::class)->forCustomers($store),
            'cod' => app(StorePayments::class)->cod($store),
            'cardBrands' => app(StorePayments::class)->cardBrands($store),
            'payRules' => StorePayments::rules($store),
            'gifting' => self::giftingFor($store),
            'referral' => self::referralFor($store, $customer),
            'balance' => $customer ? Prepaid::available($customer)[1] : 0.0, // الرصيد المدفوع مسبقًا المتاح (TAS-3372)
        ]);
    }

    /** محل الهدايا (TAS-2934): الأيام والنوافذ المتاحة، وقوالب البطاقة، والمناسبات الجارية لصفحة الدفع */
    public static function giftingFor(OnlineStore $store): ?array
    {
        $est = $store->establishment;
        if (! Gifting::on($est)) {
            return null;
        }
        $s = Gifting::settings($est);

        return [
            'calendar' => $s['windows'] ? Gifting::calendar($est, $store->id) : [],
            'required' => $s['required'] && (bool) $s['windows'],
            'anonymous' => $s['anonymous'],
            'cards' => collect($s['cards'])->mapWithKeys(fn ($k) => [$k => Gifting::cardLabel($k)])->all(),
            'occasions' => collect(Gifting::activeOccasions($est))->map(fn ($o) => ['key' => $o['key'], 'name' => Gifting::occasionName($o), 'card' => $o['card']])->values()->all(),
            'today' => now()->toDateString(),
        ];
    }

    /** طلباتي: طلبات العميل من هذه المنشأة */
    public function orders(string $slug): View|RedirectResponse
    {
        $store = $this->store($slug);
        $customer = StoreCustomers::current($store->establishment_id);
        if (! $customer) {
            return redirect(StoreDomain::route('store.login', [$store->slug, 'next' => 'orders']));
        }

        return view('store.orders', $this->shared($store, null) + [
            'addresses' => StoreAddresses::list($customer)->map->payload()->values(),
            'mapsKey' => GoogleMaps::key(),
            'orders' => $this->customerOrders($store->establishment_id, $customer->id)->when(self::ORDER_TABS[$tab = (string) request('status')] ?? null, fn ($q, $st) => $q->whereIn('status', $st))
                ->with('store:id,slug,name', 'items:id,online_order_id,product_id,name,quantity', 'items.product:id,public_id,parent_id,name,name_en,image_path,created_at', 'items.product.parent:id,public_id,name,name_en,image_path,created_at')
                ->withSum('items', 'quantity')->latest('id')->paginate(10)->withQueryString(),
            'tab' => isset(self::ORDER_TABS[$tab]) ? $tab : '',
            'counts' => $this->customerOrders($store->establishment_id, $customer->id)->reorder()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    /** تبويبات «طلباتي» (TAS-2783): الحالات في كل تبويب */
    private const MAX_CUSTOMER_NOTES = 10;

    private const ORDER_TABS = ['open' => ['preorder', 'new', 'accepted', 'ready', 'out_for_delivery'], 'pending' => ['pending_payment'], 'done' => ['completed'], 'cancelled' => ['cancelled', 'unpaid']];

    private function customerOrders(int $establishmentId, int $partyId)
    {
        return OnlineOrder::where('establishment_id', $establishmentId)->where('party_id', $partyId);
    }

    /**
     * رصيدي ومكافآتي في المتجر (TAS-3369، المرحلة 2): بطاقة العميل من دفاتر المتجر (CustomerWallet::card)، وأهداف الشراء،
     * وآخر حركات النقاط، وآخر الفواتير، والفروع والتواصل والشروط. عرض فقط، ولا يظهر ما لم يفعّله المتجر.
     */
    public function balance(string $slug): View|RedirectResponse
    {
        $store = $this->store($slug);
        $customer = StoreCustomers::current($store->establishment_id);
        if (! $customer) {
            return redirect(StoreDomain::route('store.login', [$store->slug, 'next' => 'balance']));
        }
        $est = $store->establishment;
        $customer->setRelation('establishment', $est);
        $loyalty = Loyalty::enabled($est);

        return view('store.balance', $this->shared($store, null) + [
            'mine' => CustomerWallet::card($customer, $store),
            'goals' => array_values(array_filter(CustomerGoals::progressAll($customer, $est), fn ($g) => $g['stamps'] === null && $g['period'] !== 'invoice')),
            'moves' => $loyalty ? LoyaltyTransaction::where('party_id', $customer->id)->latest()->latest('id')->limit(10)->get(['id', 'type', 'points', 'note', 'created_at']) : collect(),
            'invoices' => Invoice::where('establishment_id', $est->id)->where('party_id', $customer->id)->where('kind', 'sale')->where('status', 'issued')
                ->whereNotNull('public_token')->latest()->latest('id')->limit(5)->get(['id', 'number', 'total', 'created_at', 'public_token']),
            'info' => StoreInfo::for($est),
            'prepaid' => Prepaid::enabled($store) ? Prepaid::settings($est) + ['card' => Prepaid::card($customer)] : null,
        ]);
    }

    // ───────────────────────── بوابة مشتركي النادي (TAS-3615) ─────────────────────────

    /** عضويتي: رمز الدخول المتجدد، والمتبقي والزيارات والتجميد، والتجديد والتمديد بباقات الفئة */
    public function membership(string $slug): View|RedirectResponse
    {
        $store = $this->store($slug);
        abort_unless(GymMemberships::on($store->establishment), 404);
        $customer = StoreCustomers::current($store->establishment_id);
        // البوابة (TAS-3618) صفحتها الأولى للزائر أيضًا: الباقات ودخول المشتركين، والمتجر القديم يطلب الدخول أولًا
        if (! $customer && ! $store->gym_portal) {
            return redirect(StoreDomain::route('store.login', [$store->slug, 'next' => 'membership']));
        }
        $settings = GymMemberships::settings($store->establishment);
        $plans = $settings['online'] ? $this->onlinePlans($store, $customer)->get() : collect();
        // واجهة البوابة (TAS-3619): الغلاف، والفئات بصورها، والمدربون والحصص لمن يحجز من البوابة
        $booking = $store->gym_portal && Bookings::publicOn($store->establishment);

        return view('store.membership', $this->shared($store, null) + [
            'memberships' => $customer ? GymMembership::where('establishment_id', $store->establishment_id)->where('party_id', $customer->id)->with('plan', 'logs')
                ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")->orderByDesc('ends_on')->get() : collect(),
            'plans' => $plans,
            'showcase' => GymMemberships::showcase($store->establishment, $plans),
            'look' => GymMemberships::look($store->establishment),
            'trainers' => $booking ? AppointmentProvider::where('establishment_id', $store->establishment_id)->where('is_active', true)->orderBy('id')->limit(8)->get() : collect(),
            'classes' => $booking ? BookableService::where('establishment_id', $store->establishment_id)->where('is_active', true)->count() : 0,
            // فروع النادي للزائر (TAS-3619): الفعلية فقط، بمدينتها ورابط الاتجاهات
            'branches' => $customer ? collect() : Branch::where('establishment_id', $store->establishment_id)->where('is_active', true)->orderBy('id')->get()
                ->reject(fn ($b) => $b->isCloud())->values(),
            'gym' => $settings,
        ]);
    }

    /** باقات البيع من البوابة، وباقات الجنس الآخر لا تظهر للمشترك المعروف جنسه */
    private function onlinePlans(OnlineStore $store, ?Party $customer)
    {
        return GymPlan::where('establishment_id', $store->establishment_id)->where('is_active', true)->where('online', true)
            ->when($customer?->gender, fn ($q, $g) => $q->whereIn('gender', ['any', $g]))
            ->whereHas('product', fn ($q) => $q->where('is_active', true))->with('product:id,public_id')->ordered();
    }

    /** الاشتراك المباشر من البوابة (TAS-3618): الباقة وطريقة الدفع في صفحة واحدة بلا سلة ولا إتمام طلب */
    public function membershipJoin(string $slug, string $plan): View|RedirectResponse
    {
        [$store, $customer, $p] = $this->joinable($slug, $plan);
        if (! $customer) {
            return redirect(StoreDomain::route('store.login', [$store->slug, 'next' => 'membership']));
        }
        $current = GymMemberships::current($customer, $p->category);

        // إقرار التنازل (TAS-3620): يُعرض لمن لم يوافق على النسخة الحالية
        $w = GymMemberships::waiverVersion($store->establishment) && ! GymMemberships::waiverSigned($customer) ? GymMemberships::waiver($store->establishment) : null;

        return view('store.membership-join', $this->shared($store, null) + ['plan' => $p, 'current' => $current, 'waiver' => $w,
            'catalog' => GymMemberships::catalog($store->establishment), 'askBirth' => ($p->min_age || $p->max_age) && ! $customer->birth_date,
            'ageProblem' => $customer->birth_date ? $p->ageProblem($customer) : null,
            'methods' => array_values(array_diff(app(StorePayments::class)->methods($store), ['cod']))]);
    }

    public function membershipSubscribe(Request $request, string $slug, string $plan): RedirectResponse
    {
        [$store, $customer, $p] = $this->joinable($slug, $plan);
        if (! $customer) {
            return redirect(StoreDomain::route('store.login', [$store->slug, 'next' => 'membership']));
        }
        $methods = array_values(array_diff(app(StorePayments::class)->methods($store), ['cod']));
        $needWaiver = GymMemberships::waiverVersion($store->establishment) && ! GymMemberships::waiverSigned($customer);
        $data = $request->validate(['payment' => ['required', Rule::in($methods)], 'consent' => ['accepted']] + ($needWaiver ? ['waiver' => ['accepted']] : []),
            ['payment.required' => __('اختر طريقة الدفع.'), 'consent.accepted' => __('وافق على الشروط لإتمام الاشتراك.'), 'waiver.accepted' => __('وافق على إقرار التنازل وإخلاء المسؤولية لإتمام الاشتراك.')]);
        // الفئة العمرية (TAS-3621): قبل الدفع، وتاريخ الميلاد يُطلب مرة ويُحفظ في ملف العضو
        if (($p->min_age || $p->max_age) && ! $customer->birth_date) {
            $birth = $request->validate(['birth_date' => ['required', 'date', 'before:today', 'after:1900-01-01']],
                ['birth_date.required' => __('أدخل تاريخ ميلادك، فالباقة لأعمار محددة.')])['birth_date'];
            $customer->update(['birth_date' => $birth]);
        }
        if ($problem = $p->ageProblem($customer->fresh())) {
            return back()->withErrors(['birth_date' => $problem])->withInput();
        }
        if ($needWaiver) {
            app(GymMemberships::class)->acceptWaiver($customer, 'portal', null, $request->ip());
        }
        $order = $this->orders->place($store, ['name' => $customer->name, 'phone' => $customer->phone, 'fulfilment' => 'pickup', 'payment' => $data['payment'],
            'items' => [['product_id' => $p->product_id, 'quantity' => 1]], 'notes' => null], $customer);

        return redirect($order->status === 'pending_payment' ? $this->paymentUrl($store, $order, null, $request->ip()) : StoreDomain::route('store.membership', $store->slug));
    }

    /** @return array{0: OnlineStore, 1: ?Party, 2: GymPlan} */
    private function joinable(string $slug, string $plan): array
    {
        $store = $this->store($slug);
        abort_unless(GymMemberships::on($store->establishment) && GymMemberships::settings($store->establishment)['online'], 404);
        $customer = StoreCustomers::current($store->establishment_id);
        $p = $this->onlinePlans($store, $customer)->where('public_id', $plan)->firstOrFail();

        return [$store, $customer, $p];
    }

    /** الحجز داخل البوابة (TAS-3618): صفحة الحجز العامة للنادي برأس البوابة وعلى نطاقها، فيُعرف المشترك وتُحسب تغطية باقته */
    public function book(Request $request, string $slug): View
    {
        $store = $this->store($slug);
        abort_unless($store->gym_portal && GymMemberships::on($store->establishment), 404);
        view()->share('portal', $store);

        return app(BookingController::class)->show($request, (string) $store->establishment->public_id);
    }

    /** صفحة طلب الصيانة المنزلية (TAS-3953): الأجهزة والخدمات بأسعارها وعروض الكمية، والموقع على الخريطة، والموعد، ومعاينة السعر */
    public function services(string $slug): View
    {
        $store = $this->store($slug);
        $center = HomeServices::open($store->establishment) ?? abort(404);
        $catalog = HomeServices::catalog($center);
        $running = Promotions::running($store->establishment_id, $center->branch_id)->where('type', 'qty_tiers');
        $products = \App\Models\Product::whereIn('id', collect($catalog)->pluck('services')->flatten(1)->pluck('id'))->get()->keyBy('id');
        // شرائح خصم العدد لكل خدمة، لتظهر للعميل قبل أن يزيد العدد
        $tiers = $products->map(fn ($p) => $running->first(fn ($promo) => $promo->appliesTo($p))?->summary())->filter()->all();

        return view('store.services', $this->shared($store, null) + [
            'center' => $center, 'catalog' => $catalog, 'days' => HomeServices::days($center), 'tiers' => $tiers,
            'map' => ['shop' => ($o = HomeServices::origin($center)) ? $o + ['hidden' => true] : null, 'zones' => HomeServices::settings($center)['zones']],
            'minVisit' => HomeServices::settings($center)['min_visit'], 'customer' => StoreCustomers::current($store->establishment_id),
        ]);
    }

    private static function serviceRules(): array
    {
        return ['devices' => ['required', 'array', 'max:'.HomeServices::MAX_DEVICES], 'devices.*.id' => ['required', 'integer'], 'devices.*.units' => ['required', 'integer', 'min:1', 'max:'.HomeServices::MAX_UNITS],
            'devices.*.services' => ['nullable', 'array'], 'devices.*.services.*' => ['integer'], 'lat' => ['nullable', 'numeric', 'between:-90,90'], 'lng' => ['nullable', 'numeric', 'between:-180,180']];
    }

    /** معاينة السعر كما سيُفتح الأمر: الخدمات وخصوماتها، ورسوم الزيارة من المنطقة، وتكملة أقل مبلغ */
    public function servicesQuote(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        $center = HomeServices::open($store->establishment) ?? abort(404);
        $d = $request->validate(self::serviceRules());
        $lat = isset($d['lat']) ? (float) $d['lat'] : null;
        $lng = isset($d['lng']) ? (float) $d['lng'] : null;
        $q = HomeServices::quote($center, $d['devices'], $lat, $lng, false);
        $names = \App\Models\Product::withTemplates()->whereIn('id', array_column($q['lines'], 'product_id'))->get(['id', 'name', 'name_en', 'sku'])->keyBy('id');

        return response()->json([
            'lines' => array_map(fn ($l) => ['name' => $names[$l['product_id']]->label(), 'quantity' => $l['quantity'], 'price' => $l['price'], 'discount' => $l['discount'], 'total' => $l['total'],
                'promotion' => $l['promotion'], 'kind' => match ($names[$l['product_id']]->sku) { 'HS-VISIT' => 'visit', 'HS-MIN' => 'topup', default => 'service' }], $q['lines']),
            'discount' => $q['discount'], 'visit' => $q['visit'], 'topup' => $q['topup'], 'total' => $q['total'], 'vat' => $q['vat'],
            'zone' => $q['zone']['name'] ?? null, 'covered' => $q['zone'] !== null, 'located' => $lat !== null,
        ]);
    }

    /** إرسال الطلب: يُحجز الموعد ويُفتح أمر شغل منزلي، ويُحوَّل العميل إلى صفحة تتبعه */
    public function servicesStore(Request $request, string $slug, HomeServices $home): JsonResponse
    {
        $store = $this->store($slug);
        $center = HomeServices::open($store->establishment) ?? abort(404);
        $request->merge(['phone' => strtr(preg_replace('/[\s\-()]/u', '', (string) $request->input('phone')), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'])]);
        $d = $request->validate(self::serviceRules() + [
            'name' => ['required', 'string', 'min:2', 'max:120'], 'phone' => ['required', 'regex:/^(\+?966|0)?5\d{8}$/'],
            'address.city' => ['nullable', 'string', 'max:100'], 'address.district' => ['required', 'string', 'max:100'], 'address.street' => ['nullable', 'string', 'max:150'],
            'address.building' => ['nullable', 'string', 'max:40'], 'address.notes' => ['nullable', 'string', 'max:300'],
            'date' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i'], 'problem' => ['nullable', 'string', 'max:2000'], 'website' => ['prohibited'],
        ], ['phone.regex' => __('اكتب رقم الجوال بصيغة 05xxxxxxxx.'), 'address.district.required' => __('اكتب الحي.'), 'time.required' => __('اختر موعد الزيارة.')]);
        $order = $home->request($center, [
            'name' => $d['name'], 'phone' => $d['phone'], 'devices' => $d['devices'], 'lat' => isset($d['lat']) ? (float) $d['lat'] : null, 'lng' => isset($d['lng']) ? (float) $d['lng'] : null,
            'address' => (array) ($d['address'] ?? []), 'date' => $d['date'], 'time' => $d['time'], 'problem' => $d['problem'] ?? null,
        ], StoreCustomers::current($store->establishment_id));

        return response()->json(['number' => $order->number, 'track' => WorkOrderPrint::trackUrl($order)]);
    }

    private function myMembership(OnlineStore $store, string $membership): GymMembership
    {
        $customer = StoreCustomers::current($store->establishment_id);
        abort_unless($customer && GymMemberships::on($store->establishment), 404);

        return GymMembership::where('establishment_id', $store->establishment_id)->where('party_id', $customer->id)->where('public_id', $membership)->firstOrFail();
    }

    /** رمز الدخول الحالي (يتجدد كل 30 ثانية): QR بصيغة SVG، والثواني الباقية */
    public function membershipCode(string $slug, string $membership): JsonResponse
    {
        $m = $this->myMembership($this->store($slug), $membership);
        $left = GymMemberships::CODE_STEP - time() % GymMemberships::CODE_STEP;

        return response()->json(['svg' => Barcode::qrSvg(GymMemberships::qrPayload($m), 240, true), 'expires_in' => $left, 'state' => $m->state(), 'state_label' => $m->stateLabel()])
            ->header('Cache-Control', 'no-store');
    }

    public function membershipFreeze(Request $request, string $slug, string $membership): RedirectResponse
    {
        $store = $this->store($slug);
        $m = $this->myMembership($store, $membership);
        abort_unless(GymMemberships::settings($store->establishment)['member_freeze'], 403);
        $data = $request->validate(['from' => ['required', 'date'], 'days' => ['required', 'integer', 'min:1', 'max:365']], [], ['days' => __('الأيام')]);
        app(GymMemberships::class)->freeze($m, $data['from'], (int) $data['days'], null, 'member');

        return back()->with('status', __('جُمّدت العضوية، وتأخرت نهايتها بقدر أيام التجميد.'));
    }

    public function membershipUnfreeze(string $slug, string $membership): RedirectResponse
    {
        $store = $this->store($slug);
        $m = $this->myMembership($store, $membership);
        abort_unless(GymMemberships::settings($store->establishment)['member_freeze'], 403);
        app(GymMemberships::class)->unfreeze($m, null, 'member');

        return back()->with('status', __('فُكّ التجميد، وعادت الأيام غير المستخدمة إلى الرصيد.'));
    }

    /** شحن الرصيد المدفوع مسبقًا (TAS-3372): رابط دفع بالمبلغ المختار بين حدَّي المتجر، ثم صفحة الدفع الموحّدة */
    public function topUp(Request $request, string $slug): RedirectResponse
    {
        $store = $this->store($slug);
        $customer = StoreCustomers::current($store->establishment_id);
        if (! $customer) {
            return redirect(StoreDomain::route('store.login', [$store->slug, 'next' => 'balance']));
        }
        $data = $request->validate(['amount' => ['required', 'numeric', 'gt:0', 'max:50000']], [], ['amount' => __('مبلغ الشحن')]);
        $req = Prepaid::request($store, $customer, (float) $data['amount']);

        return redirect(StoreDomain::route('store.lfeen', $req->token));
    }

    /** مشترياتي الرقمية (TAS-2775): كل ما سُلِّم للعميل من رموز وتراخيص وملفات */
    public function digital(string $slug): View|RedirectResponse
    {
        $store = $this->store($slug);
        $customer = StoreCustomers::current($store->establishment_id);
        if (! $customer) {
            return redirect(StoreDomain::route('store.login', [$store->slug, 'next' => 'digital']));
        }

        return view('store.digital', $this->shared($store, null) + [
            'deliveries' => DigitalDelivery::with('product', 'order:id,number,public_token', 'invoice:id,number')->where('establishment_id', $store->establishment_id)
                ->where('party_id', $customer->id)->latest('id')->paginate(20),
            // ما سلّمه المتجر لطلبات العميل (BUG-4238): ملفات وروابط ونصوص الخدمات المنفّذة عن بُعد
            'files' => OrderDeliverable::with('order:id,number,public_token', 'item:id,name')->where('establishment_id', $store->establishment_id)
                ->whereHas('order', fn ($q) => $q->where('party_id', $customer->id))->latest('id')->limit(100)->get(),
        ]);
    }

    /**
     * البحث السريع في رأس المتجر (TAS-2773): أول 8 نتائج (صورة واسم وسعر) بالقسم المختار، والعدد الكلي
     * ورابط صفحة النتائج. البحث في الاسم والعلامة وأسماء المتغيرات كما في صفحة المنتجات.
     */
    public function search(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        $raw = trim(mb_substr((string) $request->query('q'), 0, 80));
        $match = new SearchMatch($raw);
        $cat = (string) $request->query('c');
        $products = $this->catalog($store);
        $all = $this->tiles($products)->when($cat !== '', fn ($c) => $c->filter(fn ($t) => in_array($cat, $t['cats'], true)));
        $sym = Currency::symbol($store->establishment->currency);
        $item = fn ($t) => [
            'name' => $t['name'], 'url' => $t['url'], 'img' => $t['img'], 'category' => $t['category'], 'hl' => $match->highlight($t['name']),
            'price' => ($t['price_max'] > $t['price'] ? __('من').' ' : '').number_format((float) $t['price'], 2).' '.$sym,
            'out' => $t['stock'] !== null && $t['stock'] <= 0,
        ];
        $url = fn (array $q) => StoreDomain::route('store.products', [$store->slug, ...array_filter($q)]);
        // الأكثر مبيعًا (آخر 90 يومًا) ثم الأحدث: قبل الكتابة، وحين لا توجد نتائج
        $popular = function () use ($store, $all, $item) {
            $rank = array_flip($this->bestSellers($store));

            return $all->filter(fn ($t) => $t['stock'] === null || $t['stock'] > 0)
                ->sortBy(fn ($t) => [min(array_map(fn ($id) => $rank[$id] ?? PHP_INT_MAX, $t['ids'])), -(int) $t['created']])
                ->take(6)->values()->map($item);
        };

        if ($match->empty()) {
            // التصنيف بلا صورة ولا أيقونة لا يظهر في البحث (TAS-3778): مربع بشعار المتجر لا يدل على القسم. والفارغ مستبعد في categoryNodes
            $nodes = $this->categoryNodes($store, $products)->where('depth', 0)->filter(fn ($n) => $n['img'] || $n['icon'])->take(12)->values();

            return response()->json([
                'total' => $all->count(), 'url' => $url(['c' => $cat]), 'start' => true,
                'items' => $cat !== '' ? $all->sortBy('name')->take(8)->values()->map($item) : $popular(),
                'cats' => $nodes->map(fn ($n) => ['name' => $n['name'], 'img' => $n['img'], 'icon' => $n['icon'], 'count' => $n['count'], 'url' => $url(['c' => $n['cat']])]),
            ]);
        }

        // يبدأ بالكلمة أولًا، ثم بداية كلمة، ثم داخل النص، ثم التسامح الإملائي، ثم الأبجدي
        $tiles = $all->map(fn ($t) => $t + ['score' => $match->score($t['name'], $t['search'])])->filter(fn ($t) => $t['score'] !== null)->sortBy(fn ($t) => [$t['score'], $t['name']]);
        $cats = $this->categoryNodes($store, $products)->map(fn ($n) => $n + ['score' => $match->score($n['name'])])->filter(fn ($n) => $n['score'] !== null)
            ->sortBy(fn ($n) => [$n['score'], $n['depth']])->take(4)->values()
            ->map(fn ($n) => ['name' => $n['name'], 'path' => $n['path'], 'img' => $n['img'], 'icon' => $n['icon'], 'count' => $n['count'], 'url' => $url(['c' => $n['cat']]), 'hl' => $match->highlight($n['name'])]);
        $brands = $this->tiles($products)->pluck('brand')->filter()->countBy()->map(fn ($count, $b) => ['name' => $b, 'count' => $count, 'score' => $match->score($b)])
            ->filter(fn ($b) => $b['score'] !== null)->sortBy('score')->take(4)->values()
            ->map(fn ($b) => ['name' => $b['name'], 'count' => $b['count'], 'url' => $url(['q' => $b['name']]), 'hl' => $match->highlight($b['name'])]);

        return response()->json([
            'total' => $tiles->count(),
            'url' => $url(['q' => $request->query('q'), 'c' => $cat]),
            'fuzzy' => $tiles->isNotEmpty() && $tiles->every(fn ($t) => $t['score'] === 3),
            'items' => $tiles->take(8)->values()->map($item),
            'cats' => $cats, 'brands' => $brands,
            'suggest' => $tiles->isEmpty() ? $popular()->take(4) : [],
        ]);
    }

    /**
     * شجرة أقسام المتجر (TAS-2788): كل تصنيف في فرعه منتجات، بترتيب الشجرة. العدد بطاقات المنتجات في القسم وفروعه،
     * والصورة صورة التاجر في «صف الأقسام» ثم صورة التصنيف (والعرض يضع شعار المنشأة حين لا توجد).
     * بلا كتالوج (طلباتي، والسياسات) تُحسب من استعلام خفيف بلا أسعار ولا أرصدة.
     */
    private function categoryNodes(OnlineStore $store, ?array $products): Collection
    {
        $all = Category::where('establishment_id', $store->establishment_id)->orderBy('sort')->orderBy('name')->get();
        $publicIds = $all->pluck('public_id', 'id');
        if ($products === null) {
            $rows = OnlineOrderService::catalogQuery($store)->get(['id', 'parent_id', 'category_id']);
            $extras = Product::extraCategoryMap($rows); // التصنيفات الإضافية (TAS-3751)
            CategoryTree::ancestorsOf([...$rows->pluck('category_id')->filter()->all(), ...array_merge([], ...array_values($extras))]);
            $products = $rows->map(fn (Product $p) => ['head' => $p->parent_id ?? $p->id, 'cats' => array_values(array_filter(array_map(fn ($id) => $publicIds[$id] ?? null, $p->categoryTreeIds($extras[$p->id] ?? []))))])->all();
        }
        $count = [];
        foreach (collect($products)->unique('head') as $p) {
            foreach ($p['cats'] as $c) {
                $count[$c] = ($count[$c] ?? 0) + 1;
            }
        }
        $images = collect($store->designed()['catrow']['items'])->filter(fn ($i) => $i['image'])->mapWithKeys(fn ($i) => [$i['cat'] => $store->catImageUrl($i['image'])]);
        $nodes = CategoryTree::flat($store->establishment_id, $all)->filter(fn (Category $c) => isset($count[$c->public_id]))
            ->map(fn (Category $c) => ['cat' => $c->public_id, 'name' => $c->label(), 'parent' => $publicIds[$c->parent_id] ?? '', 'depth' => (int) $c->depth,
                'path' => $c->path_label, 'count' => $count[$c->public_id], 'img' => $images[$c->public_id] ?? $c->imageUrl(),
                'icon' => $c->icon ? (string) $c->iconSvg('h-[46%] w-[46%] max-h-12 max-w-12') : null])->values(); // الأيقونة بعد الصورة (TAS-2914)
        $children = $nodes->countBy('parent');

        return $nodes->map(fn ($n) => $n + ['children' => $children[$n['cat']] ?? 0]);
    }

    /** سياسات المتجر (TAS-2769): المرتجع والاستبدال من سياسة المنشأة، ثم الشحن والضمان والخصوصية كما كتبها التاجر */
    public function policies(Request $request, string $slug): View
    {
        $store = $this->store($slug);
        $policy = SalesPolicy::for($store->establishment);
        abort_unless($policy['store']['show'], 404);
        if ($request->header('X-Peek')) { // نافذة الشروط عند إتمام الطلب
            return view('store.policies-peek', ['store' => $store, 'est' => $store->establishment, 'policy' => $policy]);
        }

        return view('store.policies', $this->shared($store, null) + ['policy' => $policy]);
    }

    public function banner(string $slug, string $file): BinaryFileResponse
    {
        $store = $this->store($slug);
        // صور البنرات والنوافذ المنبثقة (TAS-2833)
        // في تصميم أي جهاز (TAS-2862)
        $path = collect([...$store->designImages(), $store->maintenancePage()['image']])->filter()->first(fn ($p) => basename($p) === $file); // وصورة صفحة الصيانة (TAS-2920)
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Content-Type' => 'image/webp', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    /** صورة شارة التاجر أو شعار علامة تجارية في الذيل والرئيسية (TAS-2962) */
    public function mark(string $slug, string $file): BinaryFileResponse
    {
        $path = StoreMarks::find($this->store($slug), $file);
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Content-Type' => 'image/webp', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    /** ملف الخط الخاص للمتجر (TAS-3771): الملف المختار في التصميم فقط */
    public function font(string $slug, string $file): BinaryFileResponse
    {
        $path = $this->store($slug)->designed()['style']['font_file'];
        abort_unless($path && basename($path) === $file && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Content-Type' => StoreLook::FONT_TYPES[pathinfo($path, PATHINFO_EXTENSION)][2], 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    /** صورة قسم في صف الأقسام (TAS-2785) */
    public function catImage(string $slug, string $file): BinaryFileResponse
    {
        $store = $this->store($slug);
        $path = collect($store->designImages())->first(fn ($p) => basename($p) === $file);
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Content-Type' => 'image/webp', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    /** القسم برابط مقروء (TAS-3778): صفحة المنتجات نفسها مفلترة بالقسم */
    public function category(Request $request, string $slug, string $category): View
    {
        $request->query->set('c', substr($category, 0, 20));

        return $this->products($request, $slug);
    }

    /** رابط القسم المقروء: الرمز ثم الاسم بحروفه (العربية تبقى عربية) */
    public static function categoryUrl(OnlineStore $store, string $publicId, string $name): string
    {
        $words = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_strtolower($name)), '-');

        return StoreDomain::route('store.category', [$store->slug, $publicId.($words !== '' ? '-'.mb_substr($words, 0, 80) : '')]);
    }

    /** خريطة الموقع (TAS-3778): الرئيسية والمنتجات والأقسام والصفحات والسياسات، بالروابط الكاملة على نطاق المتجر */
    public function sitemap(string $slug): Response
    {
        $store = $this->store($slug);
        $r = fn (string $name, array $p = []) => StoreDomain::route('store.'.$name, [$store->slug, ...$p]);
        $urls = collect([['loc' => StoreDomain::route('store.show', $store->slug), 'priority' => '1.0'], ['loc' => $r('products'), 'priority' => '0.8']]);
        foreach ($this->categoryNodes($store, null) as $n) {
            $urls->push(['loc' => self::categoryUrl($store, $n['cat'], $n['name']), 'priority' => '0.7']);
        }
        OnlineOrderService::catalogQuery($store)->whereNull('parent_id')->orderBy('id')->get(['id', 'public_id', 'updated_at'])
            ->each(fn (Product $p) => $urls->push(['loc' => $r('product', [$p->public_id]), 'lastmod' => $p->updated_at?->toAtomString(), 'priority' => '0.6']));
        $store->pages()->where('is_active', true)->get(['slug', 'updated_at'])
            ->each(fn ($pg) => $urls->push(['loc' => $r('page', [$pg->slug]), 'lastmod' => $pg->updated_at?->toAtomString(), 'priority' => '0.4']));
        if (SalesPolicy::for($store->establishment)['store']['show']) {
            $urls->push(['loc' => $r('policies'), 'priority' => '0.3']);
        }

        return response()->view('store.sitemap', ['urls' => $urls->unique('loc')->values()])->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    /** صفحة يكتبها التاجر (TAS-2785) */
    public function page(Request $request, string $slug, string $page): View
    {
        $store = $this->store($slug);
        $p = $store->pages()->where('slug', $page)->where('is_active', true)->firstOrFail();
        StoreLanding::visit($request, $store, $p);

        return $this->pageView($store, $p);
    }

    /** الرابط القصير لصفحة (TAS-2977): يحوّل إليها، ومعه ‎?ref= المؤثر المربوط بها، وتبقى معاملات الحملة (utm_…) */
    public function pageShort(Request $request, string $slug, string $code): RedirectResponse
    {
        $store = $this->store($slug);
        $p = $store->pages()->where('code', $code)->where('is_active', true)->firstOrFail();
        $query = array_filter($request->query(), fn ($v, $k) => is_string($v) && str_starts_with((string) $k, 'utm_'), ARRAY_FILTER_USE_BOTH);
        $ref = $p->influencer_id ? Influencer::whereKey($p->influencer_id)->where('is_active', true)->value('ref') : null;
        $query = ($ref ? ['ref' => $ref] : []) + $query;

        return redirect($p->url($store).($query ? '?'.http_build_query($query) : ''));
    }

    /** نقرة أو اشتراك في صفحة منشورة (TAS-2977) */
    public function pageEvent(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        $data = $request->validate(['page' => ['required', 'integer'], 'event' => ['required', Rule::in(['click'])]]);
        $page = $store->pages()->whereKey($data['page'])->where('is_active', true)->first();
        $page && StoreLanding::record($page, $data['event']);

        return response()->json(['ok' => true]);
    }

    /** اشتراك بالجوال من قسم في صفحة (TAS-2977) */
    public function pageSubscribe(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        $data = $request->validate(['page' => ['required', 'integer'], 'phone' => ['required', 'string', 'max:20']], ['phone.required' => __('اكتب رقم جوالك.')]);
        $page = $store->pages()->whereKey($data['page'])->firstOrFail();
        [, $already] = StoreLanding::subscribe($store, $page, $data['phone'], StoreCustomers::current($store->establishment_id), $request->ip());

        return response()->json(['ok' => true, 'already' => $already]);
    }

    /**
     * الصفحة بأقسامها (TAS-2837)، وتُستعمل للمعاينة الفورية في المحرر بصفحة غير محفوظة.
     * الكتالوج يُحمَّل فقط حين يكون في الصفحة قسم منتجات.
     */
    public function pageView(OnlineStore $store, StorePage $page, bool $preview = false): View
    {
        // متغيرات النصوص ({طرق_الدفع}…) من الإعداد الفعلي (TAS-3771)
        $blocks = StorePageVars::fill($page->sections(), $store);
        $types = array_column($blocks, 'type');
        // العدّاد المنتهي الذي اختار التاجر إخفاءه لا يظهر للزوار (ويبقى في المعاينة بعلامة)
        if (! $preview) {
            $blocks = array_values(array_filter($blocks, fn ($b) => $b['type'] !== 'countdown' || $b['after'] !== 'hide' || ! ($end = StorePageBlocks::endsAt($b)) || $end > time()));
        }
        $products = array_intersect(['products', 'sticky_buy', 'hotspots', 'builder', 'shelf'], $types) || self::sceneProducts($blocks) ? $this->catalog($store) : null;
        $blocks = $this->hydrate($store, $blocks, $products);
        // أقسام الهبوط الناقصة (بلا منتج أو آراء أو موعد) لا تظهر للزوار، وتبقى في المعاينة بتنبيه
        if (! $preview) {
            $blocks = array_values(array_filter($blocks, fn ($b) => match ($b['type']) {
                'sticky_buy' => (bool) $b['tile'],
                'testimonials' => (bool) $b['items'],
                'countdown' => $b['ends_at'] !== null,
                'hotspots' => self::spotsReady($b),
                'builder', 'shelf' => $b['tiles']->isNotEmpty(),
                default => true,
            }));
        }

        return view('store.page', $this->shared($store, $products) + [
            'page' => $page, 'blocks' => $blocks, 'preview' => $preview,
            'loyalty' => in_array('loyalty', $types, true) ? StorePageBlocks::loyalty($store) : null,
        ]);
    }

    /** تجهيز الأقسام للعرض: منتجات قسم «منتجات»، ومنتج زر الشراء الثابت، وآراء العملاء من التقييمات */
    private function hydrate(OnlineStore $store, array $blocks, ?array $products): array
    {
        $tiles = $products !== null ? $this->tiles($products) : collect();
        $best = $products !== null && collect($blocks)->contains(fn ($b) => in_array($b['type'], ['products', 'builder', 'shelf'], true) && $b['source'] === 'best') ? $this->bestSellers($store) : [];
        // منتجات القسم من مصدره (قسم «منتجات» و«اصنع طلبك»)
        $pick = fn (array $b) => match ($b['source']) {
            'newest' => $tiles->sortByDesc('created'),
            'category' => $tiles->filter(fn ($t) => $b['category'] && in_array($b['category'], $t['cats'], true)),
            'picked' => $tiles->filter(fn ($t) => in_array($t['pid'], $b['products'], true))->sortBy(fn ($t) => array_search($t['pid'], $b['products'], true)),
            'offers' => $tiles->filter(fn ($t) => $t['offer'] !== null || $t['was'] !== null)->sortBy(fn ($t) => $t['offer'] !== null ? $t['offer'] / max($t['price'], 0.01) : $t['price'] / max($t['was'], 0.01)),
            default => ! $best ? $tiles->sortByDesc('created') : $tiles->filter(fn ($t) => array_intersect($t['ids'], $best))->sortBy(fn ($t) => min(array_map(fn ($id) => array_search($id, $best, true), array_values(array_intersect($t['ids'], $best))))),
        };
        foreach ($blocks as &$b) {
            if ($b['type'] === 'products') {
                $b['tiles'] = $pick($b)->take($b['limit'])->values();
            }
            if ($b['type'] === 'builder') {
                // الرف يعرض ما يُضاف مباشرة فقط (المنتج ذو الخيارات الإجبارية يُختار من صفحته)، والنافد يبقى معطّلًا
                $b['tiles'] = $pick($b)->filter(fn ($t) => $t['add'])->take(StorePageBlocks::MAX_ITEMS)->values();
            }
            if ($b['type'] === 'shelf') {
                $b['tiles'] = $pick($b)->take(StorePageBlocks::MAX_ITEMS)->values();
            }
            if ($b['type'] === 'sticky_buy') {
                $b['tile'] = $b['product'] ? $tiles->first(fn ($t) => $t['pid'] === $b['product']) : null;
            }
            if ($b['type'] === 'hotspots') {
                // منتج كل نقطة من الكتالوج المعروض (المخفي أو المحذوف يسقط، وتبقى نقطته إن كان لها عنوان)
                $b['items'] = array_values(array_filter(array_map(fn ($it) => ['tile' => $it['product'] ? $tiles->first(fn ($t) => $t['pid'] === $it['product']) : null] + $it, $b['items']),
                    fn ($it) => $it['tile'] || filled($it['title'])));
            }
            if ($b['type'] === 'scene') {
                // منتج كل مرحلة من الكتالوج المعروض (المخفي أو المحذوف يسقط وتبقى المرحلة)
                $b['items'] = array_map(function ($it) use ($tiles) {
                    $ids = array_values(array_filter([$it['product'] ?? null, ...($it['more'] ?? [])]));
                    $list = array_values(array_filter(array_map(fn ($id) => $tiles->first(fn ($t) => $t['pid'] === $id), $ids)));

                    return ['tile' => $list[0] ?? null, 'tiles' => $list] + $it;
                }, $b['items']);
            }
            if ($b['type'] === 'testimonials' && $b['source'] === 'reviews') {
                $b['items'] = ProductReview::where('online_store_id', $store->id)->where('status', 'published')->where('rating', '>=', 4)->whereNotNull('body')
                    ->latest()->limit($b['limit'])->get()
                    ->map(fn ($r) => ['text' => Str::limit($r->body, 400), 'name' => $r->maskedAuthor(), 'rating' => $r->rating])->all();
            }
        }
        unset($b);

        return $blocks;
    }

    /** مشهد بالتمرير فيه منتج لمرحلة واحدة على الأقل (يحتاج الكتالوج) */
    private static function sceneProducts(array $blocks): bool
    {
        return collect($blocks)->contains(fn ($b) => $b['type'] === 'scene' && collect($b['items'])->contains(fn ($it) => ($it['product'] ?? null) || ($it['more'] ?? [])));
    }

    /** الصورة التفاعلية (TAS-4256) تظهر للزوار بصورتها ونقطة واحدة على الأقل */
    private static function spotsReady(array $b): bool
    {
        return $b['image'] && $b['items'];
    }

    /** صفحات المتجر بالمحرر المرئي (TAS-3757) */
    private const THEME_PAGES = ['store.show' => 'home', 'store.product' => 'product', 'store.products' => 'category', 'store.category' => 'category', 'store.cart' => 'cart'];

    /**
     * أقسام المحرر المرئي المضافة لصفحة الطلب، مجهّزة للعرض: في الرئيسية بمفتاحها في ترتيب الأقسام،
     * وفي الصفحات الأخرى قبل محتوى الصفحة وبعده. الأقسام المخفية لا تظهر، والناقصة تظهر بتنبيه في المحرر فقط.
     */
    private function themeBlocks(OnlineStore $store, ?array $products): array
    {
        $page = self::THEME_PAGES[(string) request()->route()?->getName()] ?? null;
        if (! $page || OnlineStore::embedded()) {
            return [];
        }
        $design = $store->designed();
        $entries = $page === 'home' ? collect($design['sections'])->filter(fn ($s) => isset($s['block']))->values()->all() : $design['layouts'][$page];
        $blocks = array_values(array_filter($entries, fn ($e) => isset($e['block']) && $e['on']));
        if (! $blocks) {
            return $page === 'home' ? [] : ['before' => [], 'after' => [], 'loyalty' => null];
        }
        $list = array_values(StorePageVars::fill(array_column($blocks, 'block'), $store));
        $needs = collect($list)->contains(fn ($b) => in_array($b['type'], ['products', 'hotspots', 'builder', 'shelf'], true)) || self::sceneProducts($list);
        $list = $this->hydrate($store, $list, $needs ? ($products ?: $this->catalog($store)) : null);
        $editing = (bool) StoreThemes::editing();
        $keyed = [];
        foreach ($blocks as $i => $e) {
            $b = $list[$i];
            // قسم ناقص (منتجات أو آراء أو صور بلا عناصر) لا يظهر للزوار
            if (! $editing && ((in_array($b['type'], ['products', 'builder', 'shelf'], true) && $b['tiles']->isEmpty()) || (in_array($b['type'], ['testimonials', 'gallery'], true) && ! $b['items']) || ($b['type'] === 'hotspots' && ! self::spotsReady($b)))) {
                continue;
            }
            $keyed[$e['key']] = $b;
        }
        $loyalty = collect($keyed)->contains('type', 'loyalty') ? StorePageBlocks::loyalty($store) : null;
        if ($page === 'home') {
            return ['blocks' => $keyed, 'loyalty' => $loyalty];
        }
        $at = 'before';
        $out = ['before' => [], 'after' => [], 'loyalty' => $loyalty];
        foreach ($design['layouts'][$page] as $e) {
            if ($e['key'] === 'main') {
                $at = 'after';
            } elseif (isset($keyed[$e['key']])) {
                $out[$at][$e['key']] = $keyed[$e['key']];
            }
        }

        return $out;
    }

    /** صورة في صفحة بالأقسام: من مجلد صفحات منشأة المتجر فقط */
    public function pageImage(string $slug, string $file): BinaryFileResponse
    {
        $store = $this->store($slug);
        $path = 'store-pages/'.$store->establishment_id.'/'.$file;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Content-Type' => 'image/webp', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    /**
     * مرفق في نموذج طلب منتج (TAS-2924): يُحفظ خاصًا باسم جلسة العميل أو حسابه، ويُربط بالطلب عند إرساله.
     * يُقبل لحقل رفع ملفات في منتج من كتالوج المتجر فقط، وبحد للملفات غير المربوطة لكل عميل.
     */
    public function formUpload(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        $data = $request->validate([
            'product_id' => ['required', 'integer'], 'field' => ['required', 'string', 'max:20'],
            'file' => ['required', 'file', 'max:'.OrderForms::FILE_KB, 'mimes:'.OrderForms::FILE_MIMES],
        ], [], ['file' => __('الملف')]);
        $product = OnlineOrderService::catalogQuery($store)->with('parent')->find($data['product_id']) ?? abort(404);
        $field = collect(OrderForms::of($product)['fields'])->first(fn ($f) => $f['key'] === $data['field'] && $f['type'] === 'file') ?? abort(404);
        $owners = OrderUpload::owners(StoreCustomers::current($store->establishment_id));
        if (OrderUpload::where('online_store_id', $store->id)->whereNull('online_order_id')->whereIn('owner', $owners)->where('created_at', '>', now()->subDay())->count() >= 60) {
            return response()->json(['message' => __('رفعت ملفات كثيرة. أرسل طلبك أو حاول لاحقًا.')], 429);
        }
        $file = $request->file('file');
        $token = OrderUpload::newToken();
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        $path = $file->storeAs('order-uploads/'.$store->establishment_id, $token.'.'.$ext, 'local');
        $name = mb_substr(preg_replace('/[^\p{L}\p{N}\s._()-]+/u', '', $file->getClientOriginalName()) ?: 'file.'.$ext, 0, 190);
        OrderUpload::create(['token' => $token, 'establishment_id' => $store->establishment_id, 'online_store_id' => $store->id, 'product_id' => $product->id,
            'field_key' => $field['key'], 'owner' => $owners[0], 'path' => $path, 'name' => $name, 'mime' => $file->getMimeType(), 'size' => (int) $file->getSize()]);

        return response()->json(['token' => $token, 'name' => $name, 'size' => (int) $file->getSize()], 201);
    }

    /**
     * طلب العميل من صفحة السيارة (TAS-2931): تجربة قيادة أو تمويل أو نقلها إلى فرعه. يصل إلى «طلبات السيارات» في اللوحة.
     * التمويل يحفظ الجهة والدفعة والمدة والقسط التقديري كما حسبها الخادم (لا يُقبل قسط من المتصفح).
     */
    /** تقرير فحص السيارة المستعملة للعميل: للطباعة أو الحفظ PDF، ويظهر فقط إن أظهره التاجر في المتجر */
    public function vehicleReport(string $slug, string $product): View
    {
        $store = $this->store($slug);
        $est = $store->establishment;
        abort_unless(Vehicles::on($est), 404);
        $model = Product::withTemplates()->with('parent')->where('establishment_id', $est->id)->where('public_id', $product)->firstOrFail();
        $head = $model->parent ?? $model;
        abort_unless(collect($this->catalog($store))->contains(fn ($p) => $p['id'] === $head->id || $p['parent_id'] === $head->id), 404);

        return view('vehicles.inspection-print', ['car' => $head, 'est' => $est, 'store' => $store, 'report' => Vehicles::inspectionReport($head) ?? abort(404)]);
    }

    /** كتيّب السيارة PDF من صفحة العرض (TAS-3021) */
    public function vehicleBrochure(string $slug, string $product)
    {
        $store = $this->store($slug);
        $est = $store->establishment;
        abort_unless(Vehicles::on($est), 404);
        $head = Product::withTemplates()->where('establishment_id', $est->id)->whereNull('parent_id')->where('public_id', $product)->firstOrFail();
        abort_unless(collect($this->catalog($store))->contains(fn ($p) => $p['id'] === $head->id || $p['parent_id'] === $head->id), 404);
        $s = Vehicles::showcase($head);
        abort_unless($s['on'] && $s['brochure'] && Storage::disk('local')->exists($s['brochure']), 404);

        return Storage::disk('local')->response($s['brochure'], $s['brochure_name'] ?: Str::slug($head->label()).'.pdf', ['Content-Type' => 'application/pdf']);
    }

    /** صفحات المعرض العامة (TAS-3952) */
    public const VEHICLE_PAGES = ['finance', 'order', 'test-drive', 'service'];

    /**
     * صفحات المعرض العامة (TAS-3952): حاسبة التمويل بنسبة الاستقطاع وأقصى سعر مناسب، وطلب الشراء (نقدًا أو تمويل، لفرد أو شركة بعدة سيارات)،
     * وتجربة القيادة باختيار السيارة والفرع، وحجز موعد صيانة لسيارة العميل. كلها ترسل إلى «طلبات السيارات».
     */
    public function vehiclePage(Request $request, string $slug, string $page): View
    {
        $store = $this->store($slug);
        $est = $store->establishment;
        abort_unless(Vehicles::on($est), 404);
        $set = Vehicles::settings($est);
        $fin = Vehicles::finance($est);
        abort_if(($page === 'finance' && ! $fin) || ($page === 'test-drive' && ! $set['test_drive']) || ($page === 'service' && empty($set['sale']['service'])), 404);
        $cars = OnlineOrderService::catalogQuery($store)->with('parent')->orderBy('name')->limit(300)->get()
            ->filter(fn ($p) => Vehicles::isVehicle($p->parent_id ? $p->parent : $p))
            ->map(fn ($p) => ['id' => $p->id, 'pid' => ($p->parent ?? $p)->public_id, 'label' => $p->parent_id ? $p->parent->name.' — '.Vehicles::variantLabel($p->parent, $p) : $p->name, 'price' => Vehicles::gross($est, $p)])
            ->sortBy('label')->values();
        $chosen = $request->query('car');

        return view('store.vehicle-page', $this->shared($store, null) + [
            'page' => $page, 'cars' => $cars, 'fin' => $fin, 'set' => $set,
            'chosen' => $cars->firstWhere('pid', $chosen)['id'] ?? $cars->firstWhere('id', (int) $chosen)['id'] ?? null,
            'branches' => Vehicles::branches($est)->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])->values()->all(),
            'leadUrl' => StoreDomain::route('store.vehicle-lead', $store->slug),
            'links' => self::vehicleLinks($store),
        ]);
    }

    /** روابط صفحات المعرض المفعّلة بعناوينها، للتنقل بينها وللتذييل وصفحة السيارة */
    /** صفحة العلامة (TAS-3952): عند تصفية علامة واحدة يظهر شعارها ونبذتها أعلى منتجاتها، إن كتب التاجر نبذة أو رفع شعارًا */
    private function brandIntro(OnlineStore $store, array $brands, int $count): ?array
    {
        $brand = count($brands) === 1 ? Brand::where('establishment_id', $store->establishment_id)->where('name', $brands[0])->first() : null;
        $text = $brand ? (app()->isLocale('en') && $brand->description_en ? $brand->description_en : $brand->description) : null;

        return $brand && ($text || $brand->logo) ? ['name' => $brand->label(), 'logo' => StoreMarks::url($store, $brand->logo), 'text' => $text, 'count' => $count, 'cars' => Vehicles::on($store->establishment)] : null;
    }

    public static function vehicleLinks(OnlineStore $store): array
    {
        $est = $store->establishment;
        if (! Vehicles::on($est)) {
            return [];
        }
        $set = Vehicles::settings($est);
        $on = ['finance' => (bool) Vehicles::finance($est), 'order' => true, 'test-drive' => $set['test_drive'], 'service' => ! empty($set['sale']['service'])];
        $titles = ['finance' => __('حاسبة التمويل'), 'order' => __('طلب شراء'), 'test-drive' => __('تجربة قيادة'), 'service' => __('حجز موعد صيانة')];

        return collect(self::VEHICLE_PAGES)->filter(fn ($p) => $on[$p])->mapWithKeys(fn ($p) => [$p => ['title' => $titles[$p], 'url' => StoreDomain::route('store.vehicle-page', [$store->slug, $p])]])->all();
    }

    public function vehicleLead(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        $est = $store->establishment;
        abort_unless(Vehicles::on($est), 404);
        $set = Vehicles::settings($est);
        $kind = (string) $request->input('kind');
        // طلب الشراء العام وموعد الصيانة (TAS-3952) بلا سيارة محددة، وباقي الطلبات لسيارة من المعرض
        $carless = in_array($kind, ['purchase', 'service'], true);
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(VehicleLead::KINDS))],
            'product_id' => [$carless ? 'nullable' : 'required', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'regex:/^(05\d{8}|\+?9665\d{8})$/'],
            'preferred_on' => ['nullable', 'date', 'after_or_equal:today', 'before:+3 months'],
            'preferred_time' => ['nullable', Rule::in(array_keys(VehicleLead::TIMES))],
            'provider' => ['nullable', 'integer', 'min:0', 'max:20'],
            'down' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'term' => ['nullable', 'integer', 'min:6', 'max:120'],
            'balloon' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'salary' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'obligations' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'employer' => ['nullable', 'string', 'max:80'],
            'note' => ['nullable', 'string', 'max:500'],
            // طلب الشراء: الدفع، والمشتري (والشركة)، والمدينة، وكيف عرف المعرض، والسيارات وعددها
            'pay' => [$kind === 'purchase' ? 'required' : 'nullable', Rule::in(array_keys(VehicleLead::PAYS))],
            'buyer' => ['nullable', Rule::in(array_keys(VehicleLead::BUYERS))],
            'company' => ['nullable', 'required_if:buyer,company', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:60'],
            'source' => ['nullable', Rule::in(array_keys(VehicleLead::SOURCES))],
            'qty' => ['nullable', 'integer', 'min:1', 'max:'.VehicleLead::MAX_QTY],
            'items' => ['nullable', 'array', 'max:'.VehicleLead::MAX_ITEMS],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:'.VehicleLead::MAX_QTY],
            // موعد الصيانة: سيارة العميل
            'make' => [$kind === 'service' ? 'required' : 'nullable', 'string', 'max:40'],
            'model' => [$kind === 'service' ? 'required' : 'nullable', 'string', 'max:60'],
            'year' => [$kind === 'service' ? 'required' : 'nullable', 'integer', 'min:1980', 'max:'.(now()->year + 1)],
            'plate' => ['nullable', 'string', 'max:20'],
            'mileage' => ['nullable', 'integer', 'min:0', 'max:2000000'],
        ], ['phone.regex' => __('اكتب رقم جوال سعوديًا (05xxxxxxxx).')], ['name' => __('الاسم'), 'phone' => __('الجوال'), 'preferred_on' => __('اليوم المفضل'),
            'pay' => __('طريقة الدفع'), 'company' => __('اسم الشركة'), 'make' => __('الماركة'), 'model' => __('الموديل'), 'year' => __('سنة الصنع')]);
        $catalog = fn () => OnlineOrderService::catalogQuery($store)->with('parent');
        $car = function (?int $id) use ($catalog) {
            $p = $id ? $catalog()->find($id) : null;
            $h = $p ? ($p->parent_id ? $p->parent : $p) : null;

            return $h && Vehicles::isVehicle($h) ? [$p, $h] : [null, null];
        };
        [$product, $head] = $kind === 'service' ? [null, null] : $car(isset($data['product_id']) ? (int) $data['product_id'] : null);
        if (! $carless && ! $head) {
            abort(404);
        }
        if ($kind === 'test_drive' && ! $set['test_drive']) {
            abort(404);
        }
        if ($kind === 'transfer' && empty($set['stock']['transfer_on'])) {
            abort(404);
        }
        if ($kind === 'service' && empty($set['sale']['service'])) {
            abort(404);
        }
        $branch = filled($data['branch_id'] ?? null) ? Vehicles::branches($est)->firstWhere('id', (int) $data['branch_id']) : null;
        if ($kind === 'transfer' && ! $branch) {
            throw ValidationException::withMessages(['branch_id' => __('اختر فرعك.')]);
        }
        $details = null;
        if ($kind === 'finance') {
            $fin = Vehicles::finance($est) ?? abort(404);
            $pv = $fin['providers'][(int) ($data['provider'] ?? 0)] ?? $fin['providers'][0];
            $price = Vehicles::gross($est, $product);
            $down = max((float) ($pv['min_down'] ?? 0), (float) ($data['down'] ?? $fin['down']));
            $term = min((int) ($data['term'] ?? 60), (int) ($pv['max_term'] ?? 60));
            $balloon = min((float) ($data['balloon'] ?? 0), $fin['balloon']);
            $details = ['provider' => $pv['name'], 'rate' => (float) $pv['rate'], 'price' => $price, 'down_pct' => $down, 'down' => round($price * $down / 100, 2), 'term' => $term,
                'balloon_pct' => $balloon ?: null, 'balloon' => $balloon ? round($price * $balloon / 100, 2) : null,
                'monthly' => Vehicles::monthly($price, $price * $down / 100, (float) $pv['rate'], $term, $price * $balloon / 100),
                'salary' => isset($data['salary']) ? (float) $data['salary'] : null, 'obligations' => isset($data['obligations']) ? (float) $data['obligations'] : null,
                'employer' => filled($data['employer'] ?? null) ? trim($data['employer']) : null];
        }
        if ($kind === 'purchase') {
            // السيارات: سيارة الصفحة بعددها، أو قائمة الشركة (حتى 5 سيارات) من صفحة طلب الشراء
            $rows = $data['items'] ?? ($product ? [['product_id' => $product->id, 'qty' => $data['qty'] ?? 1]] : []);
            $items = [];
            foreach ($rows as $r) {
                [$p, $h] = $car((int) $r['product_id']);
                if (! $h) {
                    throw ValidationException::withMessages(['items' => __('اختر سيارة من المعرض.')]);
                }
                $items[] = ['product_id' => $p->id, 'name' => $p->parent_id ? $h->name.' — '.Vehicles::variantLabel($h, $p) : $h->name, 'qty' => (int) $r['qty'], 'price' => Vehicles::gross($est, $p)];
            }
            if (! $items) {
                throw ValidationException::withMessages(['items' => __('اختر سيارة من المعرض.')]);
            }
            [$product, $head] = $car($items[0]['product_id']);
            $company = ($data['buyer'] ?? 'person') === 'company';
            $details = ['pay' => $data['pay'], 'buyer' => $company ? 'company' : 'person', 'company' => $company ? trim($data['company']) : null, 'items' => $items,
                'salary' => $data['pay'] === 'finance' && isset($data['salary']) ? (float) $data['salary'] : null,
                'employer' => $data['pay'] === 'finance' && filled($data['employer'] ?? null) ? trim($data['employer']) : null];
        }
        if ($kind === 'service') {
            $details = ['make' => trim($data['make']), 'model' => trim($data['model']), 'year' => (int) $data['year'],
                'plate' => filled($data['plate'] ?? null) ? mb_strtoupper(trim($data['plate'])) : null, 'mileage' => $data['mileage'] ?? null];
        }
        if (in_array($kind, ['purchase', 'service', 'test_drive'], true)) {
            $details = array_merge((array) $details, array_filter(['city' => filled($data['city'] ?? null) ? trim($data['city']) : null, 'source' => $data['source'] ?? null]));
        }
        $phone = preg_replace('/^\+?966/', '0', $data['phone']);
        // حد بسيط للإغراق: طلب واحد من النوع نفسه للسيارة نفسها لكل رقم في اليوم
        $dup = VehicleLead::where(['establishment_id' => $est->id, 'kind' => $kind, 'product_id' => $head?->id, 'phone' => $phone])->where('created_at', '>', now()->subDay())->exists();
        if (! $dup) {
            $dated = in_array($kind, ['test_drive', 'service'], true);
            VehicleLead::create([
                'establishment_id' => $est->id, 'online_store_id' => $store->id, 'kind' => $kind, 'product_id' => $head?->id,
                'variant_id' => $product?->parent_id ? $product->id : null, 'branch_id' => $branch?->id,
                'party_id' => StoreCustomers::current($est->id)?->id,
                'name' => trim($data['name']), 'phone' => $phone,
                'preferred_on' => $dated ? ($data['preferred_on'] ?? null) : null,
                'preferred_time' => $dated ? ($data['preferred_time'] ?? null) : null,
                'details' => $details ?: null, 'note' => filled($data['note'] ?? null) ? trim($data['note']) : null,
            ]);
        }

        return response()->json(['ok' => true, 'message' => match ($kind) {
            'test_drive' => __('وصل طلب تجربة القيادة، وسيتواصل معك المعرض لتأكيد الموعد.'),
            'finance' => __('وصل طلب التمويل، وسيتواصل معك المعرض بالعرض النهائي من جهة التمويل.'),
            'quote' => __('وصل طلب عرض السعر، وسيرسل لك المعرض العرض قريبًا.'),
            'purchase' => __('وصل طلب الشراء، وسيتواصل معك فريق المبيعات قريبًا.'),
            'service' => __('وصل طلب موعد الصيانة، وسيتواصل معك المعرض لتأكيد الموعد.'),
            default => __('وصل طلب النقل إلى :branch، وسيتواصل معك المعرض بموعد وصول السيارة.', ['branch' => $branch->name]),
        }], $dup ? 200 : 201);
    }

    /** حساب السلة على الخادم (العروض ورسوم التوصيل) — نفس اللي بينحفظ في الطلب */
    public function quote(Request $request, string $slug, SaleService $sales): JsonResponse
    {
        $store = $this->store($slug);
        $data = $request->validate(['items' => ['required', 'array', 'max:'.OnlineOrderService::MAX_LINES], 'items.*.product_id' => ['required', 'integer'], 'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:10000'], ...self::LINE_RULES, 'fulfilment' => ['nullable', 'in:pickup,delivery,digital'], 'zone_id' => ['nullable', 'integer'], 'carrier_id' => ['nullable', 'integer'], 'promo_code' => ['nullable', 'string', 'max:40'],
            'city' => ['nullable', 'string', 'max:80'], 'courier_id' => ['nullable', 'string', 'max:20'], 'payment' => ['nullable', 'string', 'max:20'], 'phone' => ['nullable', 'string', 'max:20']]);
        if (! Addons::storeOn($store, 'store_coupons')) {
            unset($data['promo_code']);
        }
        // كود الخصم: الخطأ يُعرض تحت الخانة والسلة تُحسب بدونه
        [$promo, $codeError] = filled($data['promo_code'] ?? null) ? Promotions::byCode($store->establishment_id, (int) $store->branch_id, $data['promo_code']) : [null, null];
        $fulfilment = $data['fulfilment'] ?? 'pickup';
        // المنطقة الغلط أو الناقصة في الحساب المبدئي = بدون منطقة (الرسالة تطلع عند الإرسال)
        $carrier = $fulfilment === 'delivery' && filled($data['carrier_id'] ?? null) ? $store->carriers()->firstWhere('id', (int) $data['carrier_id']) : null;
        $zone = $fulfilment === 'delivery' && ! $carrier ? $store->activeZones()->find($data['zone_id'] ?? 0)?->setRelation('store', $store) : null;
        $zoned = $fulfilment === 'delivery' && ! $carrier && $store->activeZones()->exists();
        $ids = OnlineOrderService::catalogQuery($store)->whereIn('id', array_column($data['items'], 'product_id'))->pluck('id')->all();
        // الخيارات المرسلة تُتحقق وتُسعَّر، والسطر بلا خيارات لا يُفرض عليه حدها الأدنى هنا (يُفرض عند الطلب)
        $items = array_values(array_map(fn ($i) => array_filter(['product_id' => $i['product_id'], 'quantity' => $i['quantity'], 'modifiers' => $i['modifiers'] ?? null, 'key' => $i['key'] ?? null, 'form' => $i['form'] ?? null]),
            array_filter($data['items'], fn ($i) => in_array((int) $i['product_id'], $ids, true))));
        if (! $items) {
            return response()->json(['lines' => [], 'subtotal' => 0, 'delivery' => 0, 'total' => 0, 'min_order' => $store->minOrderFor($zone), 'zone_required' => $zoned && ! $zone, 'code' => null]);
        }
        $items = OnlineOrderService::withGifts($store, $items, $promo?->code); // قطع الهدية تُضاف تلقائيًا كما في الطلب (TAS-3955)
        $lines = $sales->priceLines($store->establishment, $items, (int) $store->branch_id, PriceLists::forStore($store->establishment_id, (int) $store->branch_id), null, $promo?->code);
        if ($promo && ! in_array($promo->id, array_column($lines, 'promotion_id'), true)) {
            $codeError = __('كود الخصم لا يشمل أصناف السلة.');
        }
        $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);
        // عرض الكمية التالي لكل سطر (TAS-3959): «أضف 1 واحصل على العرض: 2 بـ 159» حين تكون الكمية الأكبر أرخص للحبة
        $deals = $this->qtyDeals($store, collect($lines)->filter(fn ($l, $i) => empty($items[$i]['free_qty']))->pluck('product')->unique('id'));
        $next = fn ($l) => collect($deals[$l['product_id']] ?? [])->first(fn ($d) => $d['qty'] > $l['quantity'] && $d['total'] / $d['qty'] < $l['line_total'] / max(1, $l['quantity']) - 0.005);
        $pieces = Load::of($items); // وزن السلة من أوزان الأصناف (TAS-3774)
        $fee = $fulfilment === 'delivery' && ! ($zoned && ! $zone) ? ($carrier ? $carrier->rateFor($subtotal, $carrier->weightFor($pieces)) : $store->deliveryFeeFor($subtotal, $zone)) : 0.0;
        // شحن لفين (TAS-2858): شركات الشحن الفعلية بأسعارها لمدينة العميل ووزن السلة، والدفع عند الاستلام قد يضيف رسومًا
        $couriers = [];
        if ($fulfilment === 'delivery') {
            $cod = ! in_array($data['payment'] ?? 'on_delivery', [...array_keys(StorePayments::METHODS), 'lfeen_pay'], true);
            foreach ($store->carriers() as $c) {
                if (Carriers::live($c)) {
                    $couriers[$c->id] = Carriers::quote($c, $data['city'] ?? null, $pieces, $subtotal, $cod);
                }
            }
        }
        $courier = $carrier && isset($couriers[$carrier->id]) ? collect($couriers[$carrier->id]['options'])->firstWhere('id', (string) ($data['courier_id'] ?? '')) : null;
        if ($carrier && isset($couriers[$carrier->id])) {
            $fee = (float) ($courier['fee'] ?? 0);
        }
        $feeLine = $fee > 0 ? $sales->priceLines($store->establishment, [['product_id' => OnlineOrderService::deliveryProduct($store->establishment_id)->id, 'quantity' => 1, 'price' => $fee]], (int) $store->branch_id)[0] : null;
        $feeTotal = $feeLine ? $feeLine['line_total'] : 0.0;
        // الشراء المسبق (TAS-2878): العربون الذي يُدفع الآن، ورسالة حد الكمية
        $pre = ['preorder' => false, 'deposit' => 0.0, 'pay' => null];
        $preError = null;
        try {
            $pre = Preorders::check($store, $lines, 'card');
        } catch (ValidationException $e) {
            $preError = collect($e->errors())->flatten()->first();
        }
        $online = in_array($data['payment'] ?? null, [...array_keys(StorePayments::METHODS), 'lfeen_pay'], true);
        // عربون حجز السيارة (TAS-2931) يُدفع الآن مع عربون الطلب المسبق، والباقي في المعرض
        $carDep = $online ? Vehicles::orderDeposit($store->establishment, $lines) : 0.0;
        $now = round($pre['deposit'] + $carDep, 2);
        $payNow = $online && $now > 0 && $now < round($subtotal + $feeTotal, 2) ? $now : null;

        return response()->json([
            // items + eta_label: في السلة أصناف مسبقة، فالاستلام بعد وصولها لا «خلال دقائق» ولا «متوفر» (TAS-2878)
            'preorder' => $pre['preorder'] || $carDep > 0 ? ['pay' => $pre['pay'] ?? 'deposit', 'pay_now' => $payNow, 'error' => $preError, 'items' => (bool) $pre['preorder'],
                'eta_label' => ! empty($pre['eta']) ? Preorders::etaLabel(Carbon::parse($pre['eta'])) : null] : ($preError ? ['error' => $preError] : null),
            'lines' => array_map(fn ($l, $i) => ['product_id' => $l['product_id'], 'key' => $i['key'] ?? (string) $l['product_id'], 'total' => $l['line_total'], 'promo' => $l['promotion_name'], 'saving' => $l['promotion_discount'], 'gift' => $i['free_qty'] ?? 0,
                'mods' => Modifiers::text($l['modifiers']) ?: null, 'next' => ($d = $next($l)) ? ['add' => $d['qty'] - (int) $l['quantity'], 'qty' => $d['qty'], 'total' => $d['total']] : null], $lines, $items),
            'subtotal' => $subtotal, 'delivery' => $feeTotal, 'total' => round($subtotal + $feeTotal, 2),
            // الضريبة المضمّنة في الإجمالي (TAS-2789): من أسطر التسعير نفسها، فتراعي الأصناف المعفاة
            'vat' => round(array_sum(array_column($lines, 'vat')) + ($feeLine['vat'] ?? 0), 2),
            'min_order' => $store->minOrderFor($zone),
            'free_over' => $carrier ? ($carrier->free_over !== null ? (float) $carrier->free_over : null) : ($zone ? $zone->freeOver() : ($store->free_delivery_over !== null ? (float) $store->free_delivery_over : null)),
            'carriers' => $fulfilment === 'delivery' ? $store->carriers()->map->payload($subtotal, $pieces)->values() : [],
            // فروع الاستلام والمتاح فيها من أصناف السلة المخزنية (نافذة «تغيير» فرع الاستلام)
            'pickup' => $store->pickup ? $store->pickupBranches(collect($lines)->filter(fn ($l) => $l['product']->isStocked())->pluck('product_id')->unique()->values()->all()) : [],
            'zone_required' => $zoned && ! $zone,
            'couriers' => (object) $couriers,
            'courier_required' => $carrier && isset($couriers[$carrier->id]) && ! $courier,
            'code' => filled($data['promo_code'] ?? null) ? ['ok' => ! $codeError, 'message' => $codeError ?? __('تم تطبيق «:name».', ['name' => $promo->name])] : null,
            // تابي وتمارا غير المتاحتين لجوال العميل بهذا المبلغ (فحص الأهلية قبل الدفع، TAS-3070)
            'bnpl_off' => (object) app(StorePayments::class)->unavailable($store, $payNow ?? round($subtotal + $feeTotal, 2), StoreCustomers::current($store->establishment_id)?->phone ?: ($data['phone'] ?? null)),
            'pay_off' => (object) StorePayments::limitsOff($store, $payNow ?? round($subtotal + $feeTotal, 2)), // حدود التاجر لكل طريقة (TAS-3393)
        ]);
    }

    public function order(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        if (filled($request->input('website'))) {
            abort(422); // حقل مخفي: الروبوتات تعبّيه
        }
        // العميل المسجّل: اسمه وجواله المتحقق منه من حسابه
        $customer = StoreCustomers::current($store->establishment_id);
        if (! $customer && StoreCustomers::required($store)) {
            // التحقق عند التأكيد (TAS-3778): الصفحة تفتح نافذة الرمز على الجوال المكتوب ثم تعيد إرسال الطلب كما هو
            return response()->json(['message' => __('سجّل الدخول برقم جوالك لإتمام الطلب.'), 'login' => StoreDomain::route('store.login', [$store->slug, 'next' => 'checkout'])]
                + (StoreCustomers::atConfirm($store) ? ['verify' => true] : []), 401);
        }
        if ($customer) {
            $request->merge(['name' => $customer->name, 'phone' => $customer->phone]);
            // الحساب الموحّد (TAS-2926): البريد يصل إلى المتجر مع الطلب لإرسال الفاتورة
            $email = CustomerAccounts::current()?->email;
            $email && ! $customer->email && $customer->update(['email' => $email]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'fulfilment' => ['required', 'in:pickup,delivery,digital'],
            'digital_send' => ['nullable', 'in:page,email,whatsapp'],
            'digital_email' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'zone_id' => ['nullable', 'integer'],
            'carrier_id' => ['nullable', 'integer'],
            'courier_id' => ['nullable', 'string', 'max:20'],
            'city' => ['nullable', 'string', 'max:80'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'notes' => ['nullable', 'string', 'max:500'],
            'consent' => ['accepted'],
            'items' => ['required', 'array', 'min:1', 'max:'.OnlineOrderService::MAX_LINES],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:10000'],
            ...self::LINE_RULES,
            'gift' => ['nullable', 'array'],
            'gift.name' => ['nullable', 'string', 'max:120'],
            'gift.phone' => ['nullable', 'string', 'max:20'],
            'gift.message' => ['nullable', 'string', 'max:300'],
            'gift.hide_price' => ['nullable', 'boolean'],
            'gift.from' => ['nullable', 'string', 'max:80'],
            'gift.anonymous' => ['nullable', 'boolean'],
            'gift.card' => ['nullable', 'string', 'max:20'],
            'gift.occasion' => ['nullable', 'string', 'max:30'],
            'deliver_on' => ['nullable', 'date_format:Y-m-d'],
            'deliver_window' => ['nullable', 'string', 'max:11'],
            'promo_code' => ['nullable', 'string', 'max:40'],
            'referral_code' => ['nullable', 'string', 'max:200'],
            'pickup_branch_id' => ['nullable', 'integer'],
            'split' => ['nullable', 'boolean'],
            'address_id' => ['nullable', 'string', 'max:30'],
            'addr' => ['nullable', 'array'],
            'payment' => ['nullable', 'in:on_delivery,lfeen_pay,'.implode(',', array_keys(StorePayments::METHODS))],
            'use_balance' => ['nullable', 'boolean'],
            'brand' => ['nullable', 'in:'.implode(',', array_keys(HyperPay::BRANDS))],
        ] + ($request->filled('addr') && $request->input('fulfilment') === 'delivery' ? StoreAddresses::rules('addr.') : []),
            ['consent.accepted' => __('وافق على استخدام بياناتك لتنفيذ الطلب.')] + StoreAddresses::messages('addr.'), StoreAddresses::attributes('addr.'));
        unset($data['consent']);
        // عنوان التوصيل من دفتر العناوين أو من نافذة العنوان، ويُنسخ في الطلب كما هو الآن (TAS-2772)
        $data = $data['fulfilment'] === 'delivery' ? StoreAddresses::apply($data, $customer) : $data;
        unset($data['address_id'], $data['addr']);
        if (! Addons::storeOn($store, 'store_coupons')) {
            unset($data['promo_code']);
        }
        $brand = $data['brand'] ?? null;
        unset($data['brand']);
        $data['ref_influencer_id'] = Influencers::fromCookie($request, $store);
        $data['ref_page_id'] = StoreLanding::fromCookie($request, $store);
        [$data['channel'], $data['attribution']] = Attribution::forOrder($request, $store, $data['ref_influencer_id']); // مصدر الطلب (TAS-4162)
        $data['referral_code'] = Referrals::normalize($data['referral_code'] ?? null) ?? Referrals::fromCookie($request, $store);
        $order = $this->orders->place($store, $data, $customer);
        // BUG-5113: بريد كتبه للمنتجات الرقمية يُحفظ في حسابه الموحّد إن لم يكن له بريد
        if ($order->digital_email && ! StoreCustomers::sandbox($store) && ($account = CustomerAccounts::current()) && ! $account->email) {
            $account->update(['email' => $order->digital_email]);
        }
        StoreCarts::converted($store, $customer, $order);
        rescue(fn () => StoreStats::ordered($request, $store)); // آخر خطوة في قمع الشراء (TAS-2885)
        if ($order->status !== 'pending_payment') {
            return response()->json(['number' => $order->number, 'url' => StoreDomain::route('store.track', $order->public_token)], 201);
        }
        $url = $this->paymentUrl($store, $order, $brand, $request->ip());
        if ($order->payment_method === 'lfeen_pay') {
            return response()->json(['number' => $order->number, 'url' => $url, 'lfeen_pay' => true], 201);
        }

        return response()->json(['number' => $order->number, 'url' => $url, 'pay' => true, 'abandon' => StoreDomain::route('store.abandon', $order->public_token)], 201);
    }

    /** أين يدفع العميل طلبًا بانتظار الدفع: من إتمام الطلب، ومن الاشتراك المباشر في بوابة النادي (TAS-3618) */
    private function paymentUrl(OnlineStore $store, OnlineOrder $order, ?string $brand, ?string $ip): string
    {
        // LFEEN Pay (TAS-2824): الرابط جاهز في صفحة الطلب للمشاركة
        if ($order->payment_method === 'lfeen_pay') {
            app(LfeenPay::class)->create($order, 'customer');

            return StoreDomain::route('store.track', $order->public_token).'#lfeen-pay';
        }
        // البطاقة البنكية إلى نموذج الدفع الواحد، ولا يُطلب الـ checkout قبل أن يؤكد العميل بطاقته هناك (TAS-3015).
        // أما عبر بوابة لفين فصفحتها تعرض البطاقات وApple Pay، فيُحوَّل إليها مباشرة بلا صفحة اختيار مكررة
        $viaLfeen = $order->payment_method === 'card' && app(StorePayments::class)->viaLfeen($store, 'card');
        if ($order->payment_method === 'card' && $brand !== 'applepay' && ! $viaLfeen) {
            return StoreDomain::route('store.pay', $order->public_token);
        }
        // الدفع الإلكتروني (TAS-2771): تابي وتمارا وApple Pay إلى صفحتها مباشرة، والفشل إلى صفحة الدفع لاختيار طريقة أخرى
        try {
            $p = app(StorePayments::class)->start($order, $order->payment_method, $viaLfeen && $brand !== 'applepay' ? 'card' : $brand, $ip);

            return $p->provider === 'hyperpay' && ! ($p->gateway === 'lfeen' && $p->redirect_url) ? StoreDomain::route('store.link', $p->link_token) : LfeenPaymentController::payUrl($p);
        } catch (ValidationException $e) {
            // رفض المزود العميلَ (فحص الأهلية أو عند إنشاء الجلسة): نتيجة عادية، يرى رسالته ويختار طريقة أخرى
            session()->flash('error', collect($e->errors())->flatten()->first());
        } catch (\Throwable $e) {
            report($e);
            session()->flash('error', __('تعذّر بدء الدفع الآن. جرّب طريقة أخرى أو حاول بعد قليل.'));
        }

        return StoreDomain::route('store.pay', $order->public_token);
    }

    /** الإحالة في صفحة الدفع: الرمز المحفوظ من رابط ‎?r= مع اسم صاحبه إن كان صالحًا لهذا المشتري */
    private static function referralFor(OnlineStore $store, ?Party $customer): ?array
    {
        if (! Referrals::on($store->establishment)) {
            return null;
        }
        $code = Referrals::fromCookie(request(), $store);
        $r = $code ? Referrals::check($store->establishment, $code, $customer) : null;

        return ['code' => $r && $r['ok'] ? $code : null, 'name' => $r && $r['ok'] ? Referrals::maskedName($r['party']) : null, 'message' => $r && $r['ok'] ? $r['message'] : null];
    }

    /** فحص بطاقة العميل أو رمز الإحالة في صفحة الدفع (TAS-2974): اسم صاحبها مختصرًا، أو سبب الرفض */
    public function referral(Request $request, string $slug): JsonResponse
    {
        $store = $this->store($slug);
        $data = $request->validate(['code' => ['required', 'string', 'max:200']]);
        $r = Referrals::check($store->establishment, $data['code'], StoreCustomers::current($store->establishment_id));

        return response()->json(['ok' => $r['ok'], 'code' => $r['ok'] ? Referrals::normalize($data['code']) : null,
            'name' => $r['party'] ? Referrals::maskedName($r['party']) : null, 'message' => $r['message']], $r['ok'] ? 200 : 422);
    }

    /** ملف سلّمه التاجر أو المساعد لطلب (TAS-2928): رمزه 40 حرفًا لا يُخمَّن مثل رابط تتبع الطلب نفسه */
    public function deliverable(string $token): StreamedResponse
    {
        $d = OrderDeliverable::where('token', $token)->where('kind', 'file')->firstOrFail();
        abort_unless($d->path && Storage::disk('local')->exists($d->path), 404);
        $d->increment('downloads');

        // الاسم الظاهر قد يُكتب بلا امتداد («الأسئلة النهائية»)، فيُضاف امتداد الملف المحفوظ ليفتح على جهاز العميل
        $ext = pathinfo($d->path, PATHINFO_EXTENSION);
        $name = $ext && ! str_ends_with(mb_strtolower($d->name), '.'.mb_strtolower($ext)) ? $d->name.'.'.$ext : $d->name;

        return Storage::disk('local')->download($d->path, $name);
    }

    public function track(string $token): View|RedirectResponse
    {
        $order = OnlineOrder::with('items.product.parent', 'deliverables.item', 'branch', 'store.establishment', 'store.branch', 'store.location', 'invoice:id,public_id,public_token,number,vat,establishment_id')->where('public_token', $token)->firstOrFail();
        // اشتراك من بوابة النادي (TAS-3618): بعد الدفع يعود المشترك إلى عضويته لا إلى صفحة طلب
        if ($order->store->gym_portal && ! in_array($order->status, ['pending_payment', 'cancelled'], true)) {
            return redirect(StoreDomain::route('store.membership', $order->store->slug))->with('status', __('تم الاشتراك، وعضويتك جاهزة.'));
        }

        // داخل تصميم المتجر (TAS-2783): رأسه وأقسامه، والمنتجات بصورها
        return view('store.track', $this->shared($order->store, null) + ['order' => $order, 'payment' => $order->online_payment_id ? OnlinePayment::find($order->online_payment_id) : null,
            // LFEEN Pay (TAS-2824): آخر رابط للطلب وحالته، وإمكان إرساله
            'payRequest' => $order->payRequests()->latest('id')->first(), 'lfeenOn' => $order->status === 'pending_payment' && app(LfeenPay::class)->forCustomers($order->store),
            'qr' => Barcode::qrDataUri(StoreDomain::route('store.track', $token), 160)]);
    }

    public function cancel(Request $request, string $token): RedirectResponse
    {
        $order = OnlineOrder::where('public_token', $token)->firstOrFail();
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']]);
        try {
            $this->orders->cancel($order, ($data['reason'] ?? null) ?: 'ألغاه العميل');
        } catch (ValidationException $e) {
            // رسالة السياسة أو المنتجات الرقمية كما هي، وإلا فقد بدأ التجهيز
            $msg = collect($e->errors())->flatten()->first();

            return back()->with('error', str_contains((string) $msg, 'سياسة') || str_contains((string) $msg, 'الرقمية') ? $msg : __('بدأ الفرع تجهيز طلبك — للإلغاء تواصل مع الفرع.'));
        }

        return back()->with('status', __('تم إلغاء الطلب.'));
    }

    /** طلب استرجاع المنتجات الرقمية من صفحة الطلب حين تسمح سياسة المتجر (TAS-3960)، فيصل إلى التاجر ليوافق أو يرفض */
    public function refundRequest(Request $request, string $token): RedirectResponse
    {
        $order = OnlineOrder::where('public_token', $token)->firstOrFail();
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']], [], ['reason' => __('سبب الاسترجاع')]);
        try {
            app(\App\Services\DigitalRefunds::class)->request($order, $data['reason']);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('status', __('أرسلنا طلب الاسترجاع إلى المتجر، وسيصلك رده.'));
    }

    /**
     * رجع العميل إلى إتمام الطلب من صفحة الدفع دون إتمامه (زر الرجوع في المتصفح): يُلغى الطلب غير المدفوع ونية دفعه،
     * فتعود سلته كما كانت. وإن دُفع أو كانت دفعته قيد التأكيد لا يُلغى، ويُفتح الطلب.
     */
    public function abandon(string $token): JsonResponse
    {
        $order = OnlineOrder::with('store')->where('public_token', $token)->firstOrFail();
        $state = $order->status === 'pending_payment' ? app(StorePayments::class)->closeOpen($order)
            : ($order->status === 'cancelled' ? 'cancelled' : 'paid');
        if ($state === null) {
            $this->orders->cancel($order->fresh(), 'رجع العميل من صفحة الدفع دون إتمامه');
            $state = 'cancelled';
        }

        return response()->json(['state' => $state, 'url' => StoreDomain::route('store.track', $order->public_token)]);
    }

    /** ملاحظة العميل على طلبه المفتوح (سياسة المتجر customer_notes): تُضاف بوقتها وتظهر للتاجر */
    public function addNote(Request $request, string $token): RedirectResponse
    {
        $order = OnlineOrder::with('store')->where('public_token', $token)->firstOrFail();
        $data = $request->validate(['note' => ['required', 'string', 'min:2', 'max:500']], [], ['note' => __('الملاحظة')]);
        if (! $order->store->customer_notes || ! $order->isOpen() || in_array($order->status, OnlineOrder::UNPAID, true) || $order->source) {
            return back()->with('error', __('لا يمكن إضافة ملاحظة على هذا الطلب الآن — تواصل مع المتجر.'));
        }
        $added = DB::transaction(function () use ($order, $data) {
            $o = OnlineOrder::whereKey($order->id)->lockForUpdate()->first();
            if (count($o->customer_notes ?? []) >= self::MAX_CUSTOMER_NOTES) {
                return false;
            }
            $o->forceFill(['customer_notes' => [...($o->customer_notes ?? []), ['text' => trim(strip_tags($data['note'])), 'at' => now()->toIso8601String()]]])->save();

            return true;
        });

        return $added ? back()->with('status', __('أرسلنا ملاحظتك إلى المتجر.')) : back()->with('error', __('وصلت ملاحظاتك إلى الحد الأقصى — تواصل مع المتجر.'));
    }

    /** إلغاء بعض المنتجات قبل التجهيز (TAS-2783): items[رقم السطر] = الكمية الملغاة */
    public function cancelItems(Request $request, string $token): RedirectResponse
    {
        $order = OnlineOrder::where('public_token', $token)->firstOrFail();
        $data = $request->validate(['items' => ['required', 'array', 'max:'.OnlineOrderService::MAX_LINES], 'items.*' => ['numeric', 'min:0', 'max:100000']], ['items.required' => __('اختر منتجًا واحدًا على الأقل لإلغائه.')]);
        try {
            $r = $this->orders->removeItems($order, $data['items']);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }
        $f = number_format($r['order']->total, 2).' '.Currency::symbol($r['order']->store->establishment->currency);
        $msg = __('ألغينا المنتجات المختارة، وصار إجمالي طلبك :total.', ['total' => $f]);
        if ($r['refund'] > 0 && $r['order']->paid_online) {
            $msg .= ' '.($r['refunded'] ? __('ويُعاد إليك :amount إلى وسيلة الدفع نفسها.', ['amount' => number_format($r['refund'], 2)]) : __('وسيعيد المتجر إليك :amount.', ['amount' => number_format($r['refund'], 2)]));
        }

        return back()->with('status', $msg);
    }

    /** [store_id, design] لمعاينة تعديل المساعد */
    private ?array $previewDesign = null;

    /**
     * معاينة تعديل معلّق من المساعد الذكي (TAS-2839) برابط موقّع لساعتين: تصميم المتجر على الرئيسية، أو الصفحة قبل حفظها.
     */
    public function mcpPreview(Request $request, string $slug, string $change): View
    {
        abort_unless($request->hasValidSignature(), 403);
        $store = OnlineStore::where('slug', $slug)->firstOrFail();
        $c = McpChange::where('establishment_id', $store->establishment_id)->where('public_id', $change)->where('status', 'pending')->firstOrFail();
        if ($c->target_type === 'store_design' && $c->target_id === $store->id) {
            $this->previewDesign = [$store->id, $c->after];

            return $this->show($slug);
        }
        abort_unless($c->target_type === 'page' && ($c->after['online_store_id'] ?? null) === $store->id, 404);
        $page = ($c->target_id ? StorePage::find($c->target_id) : null) ?? new StorePage;
        $page->forceFill(array_diff_key($c->after, ['online_store_id' => 1]))->setRelation('store', $store);

        return $this->pageView($this->store($slug), $page, true);
    }

    private function store(string $slug): OnlineStore
    {
        $store = OnlineStore::with('establishment', 'branch', 'location')->where('slug', $slug)->firstOrFail();
        // معاينة تعديل تصميم معلّق من المساعد الذكي (TAS-2839): في الذاكرة فقط
        if ($this->previewDesign && $this->previewDesign[0] === $store->id) {
            $store->design = $this->previewDesign[1];
            $store->syncOriginalAttribute('design');
        }
        // معاينة المحرر المرئي (TAS-3757): مسودة الثيم لمن يحمل رمز المحرر الموقّع، في الذاكرة فقط
        StoreThemes::startPreview($store, request());
        // المتجر على فرع سحابي بلا محل يُستلم منه (TAS-2866): لا يُعرض الاستلام في أي صفحة (للعرض فقط، لا يُحفظ)
        if ($store->pickup && ! $store->offersPickup()) {
            $store->pickup = false;
            $store->syncOriginalAttribute('pickup');
        }

        return $store;
    }

    /** الأصناف للعرض: السعر شامل الضريبة، والمتوفر في مصدر مخزون المتجر بعد المحجوز (الطقم: مجموع ما يكفيه كل موقع) */
    private function catalog(OnlineStore $store): array
    {
        $est = $store->establishment;
        $products = OnlineOrderService::catalogQuery($store)->with('category:id,public_id,name,name_en', 'brand:id,name,name_en', 'taxRate', 'branchPrices', 'parent:id,public_id,name,name_en,image_path,gallery,option_images,rating_avg,rating_count,created_at,preorder,preorder_eta,preorder_pay,preorder_deposit,preorder_limit', 'components', 'modifierGroups')->orderBy('name')->get()
            ->reject(fn (Product $p) => $p->isBundle() && $p->components->isEmpty());
        // الشراء المسبق (TAS-2878): المتاح = الباقي من حده (بلا حد = بلا قيد)، لا مخزونه
        $preLeft = Preorders::remaining($products->filter(fn (Product $p) => Preorders::on($p))->pluck('id')->all());
        $stocked = $products->filter(fn (Product $p) => $p->isStocked())->pluck('id')->all();
        $avail = $stocked ? $store->stockAvailable($stocked) : [];
        // طرق توصيل المنتجات الرقمية (TAS-3561): لنص التسليم في إتمام الطلب
        $mailReady = $products->contains(fn (Product $p) => $p->isDigital()) ? DigitalGoods::mailReady($store->establishment_id, $store->branch_id) : false;
        $levels = DB::table('stock_levels')->whereIn('location_id', $store->stockLocationIds())->get(['location_id', 'product_id', 'quantity'])
            ->groupBy('location_id')->map(fn ($g) => $g->pluck('quantity', 'product_id'));

        $list = PriceLists::forStore($store->establishment_id, (int) $store->branch_id);
        $codes = DigitalGoods::available($products->where('digital_kind', 'codes')->where('type', 'digital')->pluck('id')->all());
        // سلسلة تصنيف كل صنف من الجذر (استعلامان مهما كان العمق): للفلترة بالتصنيف الأب ومسار التنقل
        // والتصنيفات الإضافية (TAS-3751): يظهر الصنف في كل تصنيف له وفروعه، ومسار التنقل من الأساسي
        $extras = Product::extraCategoryMap($products);
        CategoryTree::ancestorsOf([...$products->pluck('category_id')->all(), ...array_merge([], ...array_values($extras))]);
        $catRows = Category::where('establishment_id', $store->establishment_id)->get(['id', 'public_id', 'name', 'name_en'])->keyBy('id');
        $sold = $this->soldCounts($store, $products->pluck('id')->all());
        [$offers, $offerEnds] = $this->offerPrices($store, $products->pluck('id')->all());
        $gifts = $this->winningGifts($store, $products, app(SaleService::class)); // شارة «1+1 مجانًا» (TAS-3955)
        $deals = $this->qtyDeals($store, $products->whereNotIn('id', array_keys($gifts))); // شارة «2 بـ 159» (TAS-3959)
        // بطاقة السيارة (TAS-3952): أهم مواصفاتها، و«طلب شراء» يفتح صفحتها بدل الإضافة إلى السلة
        $cars = Vehicles::on($est);
        $carReq = $cars && Vehicles::requestMode($est);

        return $products->map(function (Product $p) use ($est, $store, $avail, $levels, $list, $codes, $catRows, $sold, $offers, $offerEnds, $gifts, $deals, $preLeft, $mailReady, $extras, $cars, $carReq) {
            $chain = collect(array_reverse(CategoryTree::ancestorIds($p->category_id)))->map(fn ($id) => $catRows[$id] ?? null)->filter();
            $extra = $extras[$p->id] ?? [];
            $direct = collect($p->allCategoryIds($extra))->map(fn ($id) => $catRows[$id] ?? null)->filter();

            $base = $p->salePrice(null, (int) $store->branch_id);
            $price = $list?->priceFor($p, null, 1, $base)['price'] ?? $base;
            $gross = Pricing::line(1, $price, 0, Tax::forSale($p, $est)['vat_rate'], (bool) $est->prices_include_vat)['line_total'];
            // السعر قبل الخصم (TAS-3771) بالضريبة نفسها، ويُشطب فقط حين يكون أكبر من سعر المتجر
            $was = (float) $p->compare_price > 0 ? Pricing::line(1, (float) $p->compare_price, 0, Tax::forSale($p, $est)['vat_rate'], (bool) $est->prices_include_vat)['line_total'] : null;
            $stock = $p->isBundle() ? $levels->sum(fn ($l) => $p->bundleAvailable($l)) : ($p->isStocked() ? max(0, $avail[$p->id] ?? 0) : ($p->digital_kind === 'codes' ? $codes[$p->id] ?? 0 : null));
            if ($pre = Preorders::info($p, $store)) {
                $stock = $preLeft[$p->id] ?? null;
            }

            return [
                'id' => $p->id, 'name' => $p->label(), 'img' => $p->imageUrl(), 'thumb' => $p->thumbUrl(), 'parent_id' => $p->parent_id, 'group' => $p->parent?->label(), 'variant' => $p->parent_id ? $p->variantLabel() : null,
                'url' => StoreDomain::route('store.product', [$store->slug, $p->parent?->public_id ?? $p->public_id]).($p->parent_id ? '?v='.$p->public_id : ''), 'pid' => $p->public_id, 'head' => $p->parent?->public_id ?? $p->public_id,
                'category' => $p->category?->label() ?? __('أخرى'), 'cat' => $p->category?->public_id ?? '',
                // سلسلة الأساسي من الجذر أولًا (للمشابهة ومسار التنقل)، ثم أسلاف التصنيفات الإضافية
                'cats' => array_values(array_unique([...$chain->pluck('public_id')->all(), ...array_filter(array_map(fn ($id) => $catRows[$id]->public_id ?? null, $p->categoryTreeIds($extra)))])),
                'dcats' => $direct->mapWithKeys(fn (Category $c) => [$c->public_id => $c->label()])->all(), // أقسامه المباشرة: الأساسي ثم الإضافية
                'crumbs' => $chain->map(fn (Category $c) => ['cat' => $c->public_id, 'name' => $c->label()])->values()->all(), 'brand' => $p->brand?->name, 'brand_label' => $p->brand?->label(), 'unit' => Product::unitLabel($p->unit), 'price' => $gross,
                'created' => ($p->parent ?? $p)->created_at?->timestamp ?? 0, 'desc' => $p->parent_id ? null : $p->descriptionLabel(),
                'vals' => $p->parent_id ? array_filter(array_map('strval', (array) $p->variant_values), 'strlen') : [], // قيم المتغير لفلتر الخيارات
                'vsort' => (int) $p->variant_sort, // ترتيب المتغير في قالبه (المقاسات بترتيبها القياسي، TAS-2872)
                'img_opt' => $p->parent?->option_images['option'] ?? null, // الخيار الذي تتبعه الصور (TAS-2871): دوائر البطاقة تُبنى عليه
                'stock' => $stock, // null = خدمة بدون مخزون
                'pre' => $pre, // طلب مسبق: {eta, eta_label, pay, pct} أو null
                'digital' => $p->isDigital(),
                'remote' => OnlineOrderService::remote($p, $store), // بلا استلام ولا توصيل: رقمي أو خدمة عن بُعد
                'dways' => $p->isDigital() ? DigitalGoods::ways($p, $store->branch_id, $mailReady, $est) : null,
                'dprep' => DigitalGoods::prepares($p), // يُجهَّز بعد الطلب (BUG-5113)
                'drefund' => $p->isDigital() ? \App\Services\DigitalRefunds::text($p) : null, // سياسة الاسترجاع تُعرض عند الدفع (TAS-3960)
                // خيار إجباري (مقاس، نوع تغليف…) يُختار من صفحة المنتج، فلا يُضاف من البطاقة مباشرة
                'choose' => $p->modifierGroups->contains(fn ($g) => $g->min_select > 0 && $g->options->isNotEmpty()) || OrderForms::needsInput(OrderForms::of($p)),
                // للبطاقة (TAS-2841): الصورة الثانية، وتقييم المنتج (على الأب للمتغير)، والمبيعات، والسعر بعد العرض التلقائي
                'img2' => $p->hoverThumbUrl(), 'rating_avg' => ($p->parent ?? $p)->rating_avg, 'rating_count' => (int) ($p->parent ?? $p)->rating_count,
                'sold' => $sold[$p->id] ?? 0, 'offer' => isset($gifts[$p->id]) ? null : ($offers[$p->id] ?? null), 'offer_ends' => isset($gifts[$p->id]) ? null : ($offerEnds[$p->id] ?? null), 'gift' => isset($gifts[$p->id]) ? [(int) $gifts[$p->id]->buy_qty, (int) $gifts[$p->id]->get_qty] : null, 'deal' => isset($deals[$p->id]) ? [$deals[$p->id][0]['qty'], $deals[$p->id][0]['total']] : null,
                'was' => $was !== null && $was > $gross + 0.004 ? $was : null,
                'car' => $cars && Vehicles::isVehicle($p->parent ?? $p) ? ['specs' => Vehicles::cardSpecs($est, $p->parent ?? $p), 'req' => $carReq] : null,
            ];
        })->filter(fn ($p) => $p['price'] > 0)->values()->all();
    }

    /** الكمية المبيعة من كل صنف في فواتير المنشأة (بعد المرتجعات) — لـ«تم شراؤه N مرة» في البطاقة */
    private function soldCounts(OnlineStore $store, array $ids): array
    {
        if (! $ids || ! $store->designed()['listing']['card']['sold']) {
            return [];
        }

        return DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where('invoices.establishment_id', $store->establishment_id)->whereIn('invoices.kind', ['sale', 'credit_note'])->where('invoices.status', 'issued')
            ->whereIn('invoice_items.product_id', $ids)->groupBy('invoice_items.product_id')
            ->selectRaw("invoice_items.product_id as pid, SUM(CASE WHEN invoices.kind = 'credit_note' THEN -invoice_items.quantity ELSE invoice_items.quantity END) as qty")
            ->pluck('qty', 'pid')->map(fn ($q) => max(0, (int) floor((float) $q)))->all();
    }

    /**
     * عروض الهدية التي يطبّقها الخادم فعلًا (TAS-3955): «اشترِ X واحصل على Y مجانًا» حين تكون الأفضل لكمية X+Y،
     * وإلا فالعرض الآخر (مثل خصم نسبة أكبر) هو الظاهر ولا هدية.
     *
     * @return array<int, \App\Models\Promotion>
     */
    private function winningGifts(OnlineStore $store, iterable $products, SaleService $sales): array
    {
        $gifts = Promotions::giftsFor($store->establishment_id, (int) $store->branch_id, $products);
        if (! $gifts) {
            return [];
        }
        try {
            $lines = $sales->priceLines($store->establishment, array_map(fn ($id) => ['product_id' => $id, 'quantity' => $gifts[$id]->buy_qty + $gifts[$id]->get_qty], array_keys($gifts)),
                (int) $store->branch_id, PriceLists::forStore($store->establishment_id, (int) $store->branch_id));
        } catch (ValidationException) {
            return [];
        }
        $won = array_column(array_filter($lines, fn ($l) => isset($gifts[$l['product_id']]) && ($l['promotion_id'] ?? null) === $gifts[$l['product_id']]->id), 'product_id');

        return array_intersect_key($gifts, array_flip($won));
    }

    /**
     * عروض الكمية لكل صنف (TAS-3959): «الحبة بـ 89 والحبتان بـ 159». سعر السطر عند كل كمية يبدأ بها عرض، بحساب الخادم نفسه (priceLines)،
     * ولا يظهر إلا ما يوفّر فعلًا (ريالًا على الأقل) عن شراء الحبات واحدة واحدة. لبطاقات صفحة المنتج وشارة البطاقة وعبارة «أضف 1 واحصل على العرض» في السلة.
     *
     * @param  iterable<Product>  $products
     * @return array<int, list<array{qty: int, total: float, was: float, saving: float, name: ?string}>>
     */
    private function qtyDeals(OnlineStore $store, iterable $products): array
    {
        $running = Promotions::running($store->establishment_id, (int) $store->branch_id);
        $items = [];
        foreach ($running->isEmpty() ? [] : $products as $p) {
            foreach (Promotions::qtySteps($running, $p) as $n) {
                $items[] = ['product_id' => $p->id, 'quantity' => $n];
            }
        }
        if (! $items) {
            return [];
        }
        $ones = array_map(fn ($id) => ['product_id' => $id, 'quantity' => 1], array_values(array_unique(array_column($items, 'product_id'))));
        try {
            $lines = app(SaleService::class)->priceLines($store->establishment, [...$ones, ...$items], (int) $store->branch_id, PriceLists::forStore($store->establishment_id, (int) $store->branch_id));
        } catch (ValidationException) {
            return [];
        }
        $unit = array_column(array_slice($lines, 0, count($ones)), 'line_total', 'product_id');
        $out = [];
        foreach (array_slice($lines, count($ones)) as $l) {
            $was = round($l['line_total'] + $l['promotion_discount'], 2); // السعر الأصلي مشطوبًا، كما في سعر القطعة
            $total = round($l['line_total'], 2);
            if ($l['promotion_discount'] > 0 && $total > 0 && $total <= ($single = $unit[$l['product_id']] * $l['quantity']) - min(1, $single * 0.05)) { // يوفّر ريالًا (أو 5% للرخيص) عن شراء القطع منفردة بعروضها
                $out[$l['product_id']][] = ['qty' => (int) $l['quantity'], 'total' => $total, 'was' => $was, 'saving' => round($was - $total, 2), 'name' => $l['promotion_name']];
            }
        }

        return $out;
    }

    /** سعر الوحدة بعد العروض التلقائية الجارية (لا شيء إن لم يكن هناك عرض) — للسعر المشطوب وشارة الخصم في البطاقة */
    /** سعر الصنف بعد العروض التلقائية، ونهاية العرض (unix) حين يكون له تاريخ انتهاء — لشارة «لفترة محدودة» (TAS-2976) */
    private function offerPrices(OnlineStore $store, array $ids): array
    {
        $running = $ids ? Promotions::running($store->establishment_id, (int) $store->branch_id) : collect();
        if ($running->isEmpty()) {
            return [[], []];
        }
        try {
            $lines = app(SaleService::class)->priceLines($store->establishment, array_map(fn ($id) => ['product_id' => $id, 'quantity' => 1], $ids), (int) $store->branch_id, PriceLists::forStore($store->establishment_id, (int) $store->branch_id));
        } catch (ValidationException) {
            return [[], []]; // صنف موقوف (استدعاء) في الكتالوج: تظهر الأسعار بلا عروض
        }
        $ends = $running->keyBy('id')->map(fn ($p) => $p->ends_at?->timestamp);
        $out = $until = [];
        foreach ($lines as $l) {
            if ($l['promotion_discount'] > 0 && $l['line_total'] > 0) {
                $out[$l['product_id']] = round($l['line_total'], 2);
                if ($end = $ends[$l['promotion_id'] ?? 0] ?? null) {
                    $until[$l['product_id']] = $end;
                }
            }
        }

        return [$out, $until];
    }

    /** بيانات تصميم المتجر لصفحات خارج هذا الكونترولر (صفحة التقييم TAS-2843) */
    public function sharedFor(OnlineStore $store): array
    {
        return $this->shared($store, null);
    }

    /** بيانات كل الصفحات: المتجر والمنشأة والعميل والتصنيفات وبيانات الكتالوج للسلة */
    private function shared(OnlineStore $store, ?array $products): array
    {
        $zones = $store->delivery ? $store->activeZones->each->setRelation('store', $store) : collect();
        $cats = $this->categoryNodes($store, $products);

        return ['store' => $store, 'est' => $store->establishment, 'products' => $products ?? [], 'zones' => $zones, 'cats' => $cats,
            'customer' => $customer = StoreCustomers::current($store->establishment_id), 'loginOn' => StoreCustomers::enabled(), 'loginRequired' => ! $customer && StoreCustomers::requiredBefore($store), 'verifyAtConfirm' => ! $customer && StoreCustomers::atConfirm($store), 'cur' => Currency::symbol($store->establishment->currency),
            'hasDigital' => $customer && (DigitalDelivery::where('party_id', $customer->id)->exists() || OrderDeliverable::where('establishment_id', $store->establishment_id)->whereHas('order', fn ($q) => $q->where('party_id', $customer->id))->exists()), 'favIds' => $customer ? StoreFavorites::ids($store, $customer) : null, 'alertIds' => $customer ? StockAlerts::ids($store, $customer) : null,
            'cartSync' => $customer && StoreCarts::on($store),
            'quickView' => $store->designed()['listing']['quick'], // زر العرض السريع في البطاقات (TAS-2817)
            // مصمم بطاقة المنتج (TAS-2841): الإعدادات، والتقييمات مفعّلة، وحد الشحن المجاني
            'card' => $store->designed()['listing']['card'], 'grid' => $store->designed()['listing'], 'reviewsOn' => ProductReviews::on($store), 'freeOver' => $store->freeShippingOver(),
            // المقارنة و«شوهدت مؤخرًا» (TAS-2936): null حين لا يقارن المتجر شيئًا
            'compare' => ($cs = StoreCompare::settings($store))['on'] && $cs['cats'] ? $cs : null, 'recentOn' => $cs['recent'],
            'themeBlocks' => $this->themeBlocks($store, $products)];
    }

    /** عمق ما يشترك فيه مساران من الجذر (0 = لا شيء، وبلا تصنيف يتشابه مع بلا تصنيف) */
    /** بطاقات المتجر للأصناف المرتبطة بالترتيب (المتغير يظهر ببطاقة صنفه الأب) */
    private function relatedTiles(Collection $tiles, array $ids, callable $kind, string $self): Collection
    {
        $keys = collect($ids)->filter(fn ($k) => $kind($k))->sortBy(fn ($k) => Alternatives::ORDER[$k] ?? 9)->keys(); // البديل ثم الجنيس ثم المشابه
        $parents = Product::withTemplates()->whereIn('id', $keys)->whereNotNull('parent_id')->pluck('parent_id', 'id');

        return $keys->map(fn ($id) => $tiles->firstWhere('key', 'p'.$id) ?? (isset($parents[$id]) ? $tiles->firstWhere('key', 'g'.$parents[$id]) : null))
            ->filter()->reject(fn ($t) => $t['key'] === $self)->unique('key')->take(8)->values();
    }

    private function sharedDepth(array $a, array $b): int
    {
        if (! $a && ! $b) {
            return 1;
        }
        $n = 0;
        while (isset($a[$n], $b[$n]) && $a[$n] === $b[$n]) {
            $n++;
        }

        return $n;
    }

    /** بطاقة لكل صنف، والمتغيرات (لون/مقاس) بطاقة واحدة لصنفها الأب */
    private function tiles(array $products): Collection
    {
        return collect($products)->groupBy(fn ($p) => $p['parent_id'] ? 'g'.$p['parent_id'] : 'p'.$p['id'])->map(function (Collection $g, string $key) {
            $first = $g->first();
            $stock = $g->contains(fn ($p) => $p['stock'] === null) ? null : $g->sum('stock');

            return [
                'key' => $key, 'pid' => $first['head'], 'ids' => $g->pluck('id')->all(), 'name' => $first['group'] ?? $first['name'], 'url' => $first['parent_id'] ? strtok($first['url'], '?') : $first['url'],
                'img' => $g->first(fn ($p) => $p['thumb'])['thumb'] ?? null, 'price' => $g->min('price'), 'price_max' => $g->max('price'),
                'stock' => $stock, 'pre' => $first['pre'] ?? null, 'options' => $first['parent_id'] ? $g->count() : 0, 'add' => $first['parent_id'] || $first['choose'] || ($first['car']['req'] ?? false) ? null : $first['id'],
                'car' => $first['car'] ?? null,
                'cat' => $first['cat'], 'cats' => $first['cats'], 'dcats' => $first['dcats'] ?? [], 'category' => $first['category'], 'brand' => $first['brand'], 'brand_label' => $first['brand_label'] ?? $first['brand'], 'created' => $first['created'],
                // أسماء المتغيرات والماركة والقسم وآبائه: «إلكترونيات» تجد الكيبلات والشواحن (TAS-2867)
                'search' => $g->pluck('name')->join(' ').' '.$first['brand'].' '.collect($first['crumbs'])->pluck('name')->join(' '),
                // قيم الخيارات في متغيرات البطاقة: {اللون: [أسود، أبيض]، المقاس: [42، 43]}
                'img_opt' => $first['img_opt'] ?? null,
                'opts' => $g->flatMap(fn ($p) => collect($p['vals'] ?? [])->map(fn ($v, $k) => [$k, $v])->values())->groupBy(0)->map(fn ($r) => $r->pluck(1)->unique()->values()->all())->all(),
                // البطاقة (TAS-2841): الصورة الثانية، والتقييم، والمبيعات، والسعر بعد العرض (الأقل بين الخيارات)
                'img2' => $g->first(fn ($p) => $p['img2'])['img2'] ?? null,
                'rating_avg' => $first['rating_avg'] !== null ? (float) $first['rating_avg'] : null, 'rating_count' => $first['rating_count'] ?? 0,
                'sold' => $g->sum('sold'),
                'offer' => $g->contains(fn ($p) => $p['offer'] !== null) ? $g->min(fn ($p) => $p['offer'] ?? $p['price']) : null,
                'was' => $g->sortBy('price')->first()['was'] ?? null, // السعر قبل الخصم للخيار الأرخص (سعر البطاقة)
                'offer_ends' => $g->max('offer_ends'), // أي خيار عليه عرض له تاريخ انتهاء (TAS-2976)
                'gift' => $g->first(fn ($p) => $p['gift'] ?? null)['gift'] ?? null, // «1+1 مجانًا» (TAS-3955)
                'deal' => $g->first(fn ($p) => $p['deal'] ?? null)['deal'] ?? null, // «2 بـ 159» (TAS-3959)
                'variants' => $first['parent_id'] ? $g->sortBy('vsort')->map(fn ($p) => ['id' => $p['id'], 'vals' => $p['vals'], 'label' => $p['variant'], 'img' => $p['thumb'], 'price' => $p['price'], 'offer' => $p['offer'], 'was' => $p['was'],
                    'stock' => $p['stock'], 'url' => $p['url'], 'add' => $p['choose'] || ($p['car']['req'] ?? false) ? null : $p['id']])->values()->all() : [],
            ];
        })->values();
    }

    /** مرشحو «قد يعجبك أيضًا» في السلة: ضعف الحد ليبقى ما يكفي بعد إخفاء ما في السلة، والأكثر مبيعًا ثم الأحدث */
    private function cartSuggestions(OnlineStore $store, array $products): Collection
    {
        $rank = array_flip($this->bestSellers($store));

        return $this->tiles($products)->filter(fn ($t) => $t['stock'] === null || $t['stock'] > 0)
            ->sortBy(fn ($t) => [min(array_map(fn ($id) => $rank[$id] ?? PHP_INT_MAX, $t['ids'])), -(int) $t['created']])
            ->take(OnlineStore::CART_SUGGEST_MAX * 2)->values();
    }

    /** الأكثر مبيعًا في 90 يومًا (كل فروع المنشأة) */
    private function bestSellers(OnlineStore $store): array
    {
        return DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where('invoices.establishment_id', $store->establishment_id)->where('invoices.kind', 'sale')->where('invoices.status', 'issued')
            ->where('invoices.issued_at', '>=', now()->subDays(90))->whereNotNull('invoice_items.product_id')
            ->groupBy('invoice_items.product_id')->orderByRaw('SUM(invoice_items.quantity) DESC')->limit(40)
            ->pluck('invoice_items.product_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * خيارات المنتج وخدماته الإضافية في صفحته (TAS-2786): مجموعات إضافات الصنف بحدها الأدنى والأعلى،
     * وسعر كل خيار شاملًا الضريبة كما يُعرض سعر المنتج (0 = مجانًا).
     */
    private function optionGroups(OnlineStore $store, Product $product): array
    {
        $est = $store->establishment;
        $vat = Tax::forSale($product, $est)['vat_rate'];

        return $product->modifierGroups->filter(fn ($g) => $g->options->isNotEmpty())->map(fn ($g) => [
            'id' => $g->id, 'name' => app()->getLocale() === 'en' && $g->name_en ? $g->name_en : $g->name, 'min' => (int) $g->min_select, 'max' => $g->max_select ? (int) $g->max_select : null, 'qty' => (bool) $g->allow_qty,
            'options' => $g->options->reject->isOut()->map(fn ($o) => ['id' => $o->id, 'name' => app()->getLocale() === 'en' && $o->name_en ? $o->name_en : $o->name, 'default' => (bool) $o->is_default, 'img' => $o->imageUrl(), 'max' => $o->max_qty,
                'price' => (float) $o->price > 0 ? Pricing::line(1, (float) $o->price, 0, $vat, (bool) $est->prices_include_vat)['line_total'] : 0.0])->values()->all(),
        ])->values()->all();
    }

    /** بيانات السيارة لصفحتها: الأوراق المختلفة بين الفئات (مع المتغيرات التي تخص كلًا منها)، وتصنيف الصور، والتمويل والعربون، وnull لغير السيارة */
    private function vehicle(OnlineStore $store, Product $head, Collection $models): ?array
    {
        $est = $store->establishment;
        if (! Vehicles::isVehicle($head) || ! Vehicles::on($est)) {
            return null;
        }
        $sheets = [];
        foreach ($models as $id => $m) {
            $sheet = Vehicles::sheet($est, $head, $m);
            $hash = md5(json_encode($sheet));
            $sheets[$hash] ??= ['ids' => [], 'sheet' => $sheet];
            $sheets[$hash]['ids'][] = (int) $id;
        }

        return [
            'sheets' => array_values($sheets),
            'photos' => Vehicles::photoCats($head),
            'showcase' => Vehicles::showcaseView($est, $head, array_map('intval', $models->keys()->all())) ?: null,
            'brochure_url' => StoreDomain::route('store.vehicle-brochure', [$store->slug, $head->public_id]),
            // تبويبا المعاينة 360° (TAS-3021 المرحلة 2): الدوران بعد الخارجية، والبانوراما بعد الداخلية
            'cats' => Vehicles::galleryCats(),
            'view360' => Vehicles::view360Urls($head),
            'finance' => Vehicles::finance($est),
            'deposit' => Vehicles::settings($est)['deposit'],
            'test_drive' => Vehicles::settings($est)['test_drive'],
            // التوفر حسب الفرع (#89): الفروع التي لها محل، ولكل متغير عدد المتاح والقادم في كل فرع
            'stock' => [
                'branches' => Vehicles::branches($est)->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])->values()->all(),
                'avail' => (object) Vehicles::availability($head),
                'store_branch' => (int) $store->branch_id,
            ] + ['transfer' => __(($st = Vehicles::settings($est)['stock'])['transfer']), 'order' => __($st['order'])] + $st,
            'lead_url' => StoreDomain::route('store.vehicle-lead', $store->slug),
            // «طلب شراء» بدل السلة، وتفصيل السعر قبل الضريبة وبعدها، وملاحظة السعر، وروابط صفحات المعرض (TAS-3952)
            'request' => Vehicles::requestMode($est),
            'vat' => $est->chargesVat() ? (float) Tax::forSale($head, $est)['vat_rate'] : 0.0,
            'price_note' => Vehicles::priceNote($est),
            'links' => self::vehicleLinks($store),
            'inspection' => ($ins = Vehicles::inspectionReport($head)) ? $ins + ['url' => StoreDomain::route('store.vehicle-report', [$store->slug, $head->public_id])] : null,
        ];
    }

    /** جدول المواصفات: ما كتبه التاجر والماركة والضمان والسعرات مع الرمز والوحدة، ولا يظهر إن لم يكتب التاجر شيئًا من ذلك (TAS-2786) */
    private function specs(Product $head, Product $selected): array
    {
        $written = Product::localizedSpecs($selected->specs ?: $head->specs ?: []);
        $storage = $head->storage_public ? $head->storageLabel() : null;
        if (! $written && ! $head->brand?->name && ! $head->warranty_months && ! $head->calories && ! $storage) {
            return [];
        }
        $rows = array_filter([
            __('الماركة') => $head->brand?->label(),
            __('رمز المنتج') => $selected->sku,
            __('الوحدة') => Vehicles::isVehicle($head) ? null : Product::unitLabel($selected->unit), // السيارة لا وحدة لها (TAS-2931)
            __('الضمان') => $head->warranty_months ? trans_choice('{1} شهر|{2} شهران|[3,10] :count أشهر|[11,*] :count شهرًا', $head->warranty_months) : null,
            __('السعرات الحرارية') => $head->calories ? $head->calories.' '.__('سعرة') : null,
            __('التخزين') => $storage ? $storage.' — '.__(Product::STORAGE[$head->storage][1]) : null,
        ]);
        foreach ($written as $label => $value) {
            $rows[$label] = $value;
        }

        return $rows;
    }
}
