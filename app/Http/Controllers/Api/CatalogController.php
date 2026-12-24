<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\GiftCardController;
use App\Http\Controllers\PartyController;
use App\Http\Controllers\PosController as WebPos;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Party;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Services\CategoryTree;
use App\Services\GiftCardService;
use App\Services\PartyAddressService;
use App\Services\PosFavorites;
use App\Services\PriceLists;
use App\Services\RestaurantOrders;
use App\Services\Tax;
use App\Support\CategoryIcons;
use App\Support\NoteHints;
use App\Support\SalesPolicy;
use App\Support\ProductImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** بيانات البيع في التطبيق: الصناديق، الأصناف بوحداتها وسعر فرع الصندوق ورصيد معرضه، والعملاء */
class CatalogController extends Controller
{
    public function registers(Request $request): JsonResponse
    {
        $registers = CashRegister::with('branch.establishment', 'branch.activity', 'location:id,public_id,name', 'openSession')
            ->whereIn('branch_id', $request->user()->branchIds())->where('is_active', true)->orderBy('branch_id')->orderBy('code')->get();

        return response()->json(['data' => $registers->map(fn ($r) => [
            'id' => $r->id, 'key' => $r->public_id, 'code' => $r->code, 'name' => $r->name,
            'branch' => $r->branch->only(['id', 'code', 'name']),
            'location' => $r->location?->only(['id', 'name']),
            'is_open' => (bool) $r->openSession,
            'restaurant' => RestaurantOrders::on($r), // وضع المطعم: الطاولات وإرسال الطلب للمطبخ من التطبيق
            // أنواع الطلب المتاحة في فرع الصندوق كما في نقطة البيع بالويب (الفرع السحابي: توصيل، واستلام إن فُعّل)
            'services' => RestaurantOrders::on($r) ? RestaurantOrders::services($r->branch) : [],
            // شريط نقطة البيع في التطبيق كما في الويب (TAS-3695): وقت فتح الوردية، ومكان التصنيفات (عمود جانبي أو صف أعلى الأصناف)
            'opened_at' => $r->openSession?->opened_at?->toIso8601String(),
            'cat_layout' => $r->cat_layout === 'top' ? 'top' : 'side',
            // تلميح ملاحظة المطبخ واقتراحاتها حسب نشاط الفرع كما في الويب (TAS-3700): للمقهى «سكر خفيف، ثلج قليل» لا «بدون بصل»
            'note_hint' => RestaurantOrders::on($r) ? Arr::only(NoteHints::forBranch($r->branch), ['kitchen', 'chips']) : null,
            // اسم قسم التجهيز من نشاط الفرع (TAS-3925): المطبخ، أو ركن التحضير، أو المعمل، أو قسم التجهيز
            'prep_name' => RestaurantOrders::on($r) ? \App\Support\PrepStation::name($r->branch->activity?->kind) : null,
            // شريط «الأكثر استخدامًا» كما في الويب (TAS-3111، TAS-3700): المثبتة بترتيب التاجر ثم الأكثر مبيعًا في فرع الصندوق
            // أزرار الخصم الظاهرة في نقطة البيع من سياسات البيع (TAS-3702): خصم السطر وخصم الفاتورة وكود الخصم
            'discounts' => SalesPolicy::for($r->branch->establishment)['discounts'],
            'favorites' => ($fav = PosFavorites::for($r->branch->establishment, (int) $r->branch_id)) + [
                'ids' => array_slice(array_values(array_unique([...$fav['pinned'], ...$fav['top']])), 0, PosFavorites::MAX),
            ],
        ])]);
    }

    public function categories(Request $request): JsonResponse
    {
        // مرتبة شجريًا: parent_id وdepth لبناء الشجرة، وimage (TAS-2798). الفلترة بـ category_id في products تشمل الفروع
        return response()->json(['data' => CategoryTree::flat($request->user()->establishment_id)->map(fn (Category $c) => [
            'id' => $c->id, 'public_id' => $c->public_id, 'name' => $c->name, 'name_en' => $c->name_en, 'parent_id' => $c->parent_id, 'depth' => $c->depth, 'path' => $c->path_label, 'image' => $c->imageUrl(),
            // الأيقونة (TAS-2914): المفتاح وSVG جاهز للعرض، والصورة أولى منها
            'icon' => $c->icon, 'icon_svg' => $c->icon ? (string) $c->iconSvg('') : null,
        ])->values()]);
    }

    /** تعديل التصنيف من التطبيق (TAS-2914): الاسم والأيقونة، والأيقونة تحل محل الصورة. صلاحية المخزون */
    public function updateCategory(Request $request, Category $category): JsonResponse
    {
        abort_unless($request->user()->can('stock') && $category->establishment_id === $request->user()->establishment_id, 404);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('categories', 'name')->where('establishment_id', $category->establishment_id)->ignore($category->id)],
            'name_en' => ['sometimes', 'nullable', 'string', 'max:100'],
            'icon' => ['sometimes', 'nullable', CategoryIcons::rule()],
        ]);
        DB::transaction(function () use ($category, $data) {
            $category->update($data);
            if ($category->icon && $category->image_path) {
                ProductImage::deleteCategoryImage($category->image_path);
                $category->forceFill(['image_path' => null])->saveQuietly();
            }
        });

        return response()->json(['data' => ['id' => $category->id, 'public_id' => $category->public_id, 'name' => $category->name, 'name_en' => $category->name_en,
            'image' => $category->imageUrl(), 'icon' => $category->icon, 'icon_svg' => $category->icon ? (string) $category->iconSvg('') : null]]);
    }

    /** مكتبة أيقونات التصنيفات بمجموعاتها */
    public function categoryIcons(): JsonResponse
    {
        $all = CategoryIcons::all();

        return response()->json(['data' => collect(CategoryIcons::GROUPS)->map(fn ($g, $key) => ['group' => $key, 'name' => __($g[0]),
            'icons' => collect($g[1])->map(fn ($k) => ['key' => $k, 'name' => __($all[$k][0]), 'svg' => (string) CategoryIcons::svg($k, '')])->all()])->values()]);
    }

    public function products(Request $request): JsonResponse
    {
        $register = $this->register($request);
        $this->usePriceList($request, $register);
        $q = trim((string) $request->query('q'));
        $page = Product::with('units', 'branchPrices', 'barcodes:id,product_id,barcode', 'category:id,public_id,name', 'extraCategories:id', 'parent.extraCategories:id', 'taxRate', 'parent:id,image_path,gallery,option_images', 'components', 'modifierGroups')
            ->where('establishment_id', $request->user()->establishment_id)->where('is_active', true)->where('is_sellable', true)->inChannel('pos')
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('name', 'like', "%{$q}%")->orWhere('name_en', 'like', "%{$q}%")->orWhere('sku', $q)
                ->orWhereHas('barcodes', fn ($b) => $b->where('barcode', $q))->orWhereHas('units', fn ($b) => $b->where('barcode', $q))))
            ->when($request->query('category_id'), fn ($w, $v) => $w->inCategory((int) $v)) // بكل تصنيفات الصنف (TAS-3751)
            // ids=1,2,3: أصناف السلة بعينها (لإعادة تسعيرها عند تغيير العميل)
            ->when($request->query('ids'), fn ($w, $v) => $w->whereIn('id', array_slice(array_map('intval', explode(',', (string) $v)), 0, 100)))
            // grouped=1 بدون بحث: كل صنف بمتغيرات يظهر مرة وحدة (أول متغير يمثله) والتطبيق يفتح اختيار المتغير
            ->when($grouped = $request->boolean('grouped') && $q === '' && ! $request->query('ids'), fn ($w) => $w->where(fn ($g) => $g->whereNull('parent_id')
                ->orWhereIn('id', Product::selectRaw('MIN(id)')->whereNotNull('parent_id')->where('is_active', true)->groupBy('parent_id'))))
            ->orderBy('name')->paginate(min(100, max(1, (int) $request->query('per_page', 50))));

        $stock = DB::table('stock_levels')->where('location_id', $register->location_id)->whereIn('product_id', $page->pluck('id'))->pluck('quantity', 'product_id');
        $groups = $grouped ? $this->groups($page->getCollection()->pluck('parent_id')->filter()->unique()->all(), $register) : [];

        return response()->json([
            'data' => $page->getCollection()->map(fn ($p) => $this->product($p, $register, $stock[$p->id] ?? 0) + ($p->parent_id && isset($groups[$p->parent_id]) ? ['group' => $groups[$p->parent_id]] : []))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    /** مسح باركود: يرجّع الصنف والوحدة (باركود الكرتون = كرتون) */
    /** متغيرات صنف أب: الخيارات وكل تركيبة بسعرها ومخزونها في موقع الصندوق */
    public function variants(Request $request, string $parent): JsonResponse
    {
        $register = $this->register($request);
        $this->usePriceList($request, $register);
        $template = Product::withoutGlobalScope('templates')->where('establishment_id', $request->user()->establishment_id)->where('has_variants', true)->where('public_id', $parent)->firstOrFail();
        $variants = Product::with('units', 'branchPrices', 'barcodes:id,product_id,barcode', 'category:id,public_id,name', 'extraCategories:id', 'parent.extraCategories:id', 'taxRate', 'parent:id,image_path,gallery,option_images', 'modifierGroups')
            ->where('parent_id', $template->id)->where('is_active', true)->orderBy('variant_sort')->orderBy('id')->get();
        $stock = DB::table('stock_levels')->where('location_id', $register->location_id)->whereIn('product_id', $variants->pluck('id'))->pluck('quantity', 'product_id');

        return response()->json([
            // sizes (TAS-3404): متغيرات بخيار واحد (الحجم) تُختار مع إضافاتها في نافذة واحدة
            'parent' => ['id' => $template->id, 'key' => $template->public_id, 'name' => $template->name, 'options' => array_values((array) $template->variant_options), 'sizes' => count((array) $template->variant_options) === 1],
            'data' => $variants->map(fn ($p) => $this->product($p, $register, $stock[$p->id] ?? 0))->values(),
        ]);
    }

    /** ملخص كل مجموعة متغيرات: الاسم، العدد، مدى السعر، ومجموع المخزون */
    private function groups(array $parentIds, CashRegister $register): array
    {
        if (! $parentIds) {
            return [];
        }
        $branchId = (int) $register->branch_id;
        $variants = Product::with('branchPrices')->whereIn('parent_id', $parentIds)->where('is_active', true)->get();
        $stock = DB::table('stock_levels')->where('location_id', $register->location_id)->whereIn('product_id', $variants->pluck('id'))->pluck('quantity', 'product_id');
        $parents = Product::withoutGlobalScope('templates')->whereIn('id', $parentIds)->get(['id', 'public_id', 'name', 'image_path'])->keyBy('id');

        return $variants->groupBy('parent_id')->map(function ($list, $parentId) use ($branchId, $stock, $parents) {
            $prices = $list->map(fn ($p) => $p->salePrice(null, $branchId));

            return [
                'parent_id' => (int) $parentId, 'parent_key' => $parents[$parentId]->public_id ?? null, 'name' => $parents[$parentId]->name ?? '', 'count' => $list->count(),
                'image' => $parents[$parentId]?->imageUrl() ?? $list->map(fn ($p) => $p->imageUrl())->filter()->first(),
                'price_min' => (float) $prices->min(), 'price_max' => (float) $prices->max(),
                // null = لا يتتبع المخزون (أحجام صنف يُحضَّر عند البيع أو خدمة) كما في الصنف المفرد، فلا يظهر «نفد»
                'stock' => $list->contains(fn ($p) => $p->isStocked()) ? round((float) $list->filter(fn ($p) => $p->isStocked())->sum(fn ($p) => $stock[$p->id] ?? 0), 3) : null,
            ];
        })->all();
    }

    public function barcode(Request $request, string $code): JsonResponse
    {
        $register = $this->register($request);
        $this->usePriceList($request, $register);
        $estId = $request->user()->establishment_id;
        $unitRow = DB::table('product_units')->where('establishment_id', $estId)->where('barcode', $code)->first();
        $productId = $unitRow->product_id
            ?? DB::table('product_barcodes')->where('establishment_id', $estId)->where('barcode', $code)->value('product_id')
            ?? Product::where('establishment_id', $estId)->where('sku', $code)->value('id');
        $product = $productId ? Product::with('units', 'branchPrices', 'barcodes:id,product_id,barcode', 'category:id,public_id,name', 'extraCategories:id', 'parent.extraCategories:id', 'taxRate', 'parent:id,image_path,gallery,option_images')->where('is_active', true)->find($productId) : null;
        abort_unless($product, 404, __('الباركود غير معروف.'));
        $stock = DB::table('stock_levels')->where(['location_id' => $register->location_id, 'product_id' => $product->id])->value('quantity') ?? 0;

        return response()->json(['data' => $this->product($product, $register, $stock), 'unit_id' => $unitRow->id ?? null]);
    }

    public function customers(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q'));

        return response()->json(['data' => Party::where('establishment_id', $request->user()->establishment_id)->where('is_customer', true)
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")->orWhere('vat_number', $q)))
            ->orderBy('name')->limit(30)->get(['id', 'public_id', 'name', 'kind', 'phone', 'vat_number', 'loyalty_points', 'balance', 'price_list_id', 'customer_group_id'])
            ->map(function ($p) {
                $list = ($id = $p->priceListId()) ? PriceList::find($id, ['id', 'name']) : null;

                return $p->only(['id', 'name', 'kind', 'phone', 'vat_number', 'loyalty_points']) + ['key' => $p->public_id, 'balance' => (float) $p->balance, 'price_list' => $list?->only(['id', 'name'])];
            })]);
    }

    /** عميل جديد من نقطة البيع في التطبيق (TAS-3695): الإضافة السريعة نفسها في الموقع (الاسم والجوال، والجوال المسجل لعميل آخر يرجع به existing) */
    public function storeCustomer(Request $request): JsonResponse
    {
        $request->merge(['type' => 'customer', 'kind' => $request->input('kind') === 'company' ? 'company' : 'individual']);

        return app(PartyController::class)->quick($request);
    }

    /** عناوين توصيل العميل، والعنوان الافتراضي أولًا (يملأ عنوان طلب التوصيل في التطبيق) */
    public function customerAddresses(Request $request, Party $party): JsonResponse
    {
        return app(WebPos::class)->addresses($request, $party);
    }

    /** عنوان جديد للعميل بحقول ملفه نفسها، ومعه الموقع من الخريطة */
    public function storeCustomerAddress(Request $request, Party $party, PartyAddressService $service): JsonResponse
    {
        return app(WebPos::class)->addressStore($request, $party, $service);
    }

    private function product(Product $p, CashRegister $register, $stock): array
    {
        $branchId = (int) $register->branch_id;
        $list = $this->priceList;
        $price = function (?ProductUnit $u) use ($p, $branchId, $list) {
            $base = $p->salePrice($u, $branchId);

            return $list ? ($list->priceFor($p, $u, 1, $base)['price'] ?? $base) : $base;
        };

        return [
            'id' => $p->id, 'key' => $p->public_id, 'sku' => $p->sku, 'name' => $p->name, 'name_en' => $p->name_en, 'image' => $p->imageUrl(),
            'category' => $p->category?->only(['id', 'name']),
            // كل تصنيفات الصنف (TAS-3751): الأساسي أولًا، وcategory_id يبقى للتوافق
            'category_id' => $p->category_id, 'category_ids' => $p->allCategoryIds(),
            'type' => $p->type, 'unit' => Product::unitLabel($p->unit),
            'parent_id' => $p->parent_id, 'variant' => $p->parent_id ? $p->variant_values : null, 'variant_en' => $p->parent_id ? $p->variant_en : null,
            'price' => $price(null),
            'base_price' => $list ? $p->salePrice(null, $branchId) : null, // سعر التجزئة لو فيه قائمة أسعار للعميل
            'vat_rate' => Tax::forSale($p, $register->branch->establishment)['vat_rate'],
            'stock' => $p->isStocked() ? (float) $stock : ($p->isBundle() ? $this->bundleStock($p, $register) : null),
            'bundle' => $p->isBundle() ? $p->components->map(fn ($c) => ['name' => $c->name, 'quantity' => (float) $c->pivot->quantity])->values() : null,
            'barcodes' => $p->barcodes->pluck('barcode')->values(),
            'units' => $p->units->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'factor' => (float) $u->factor, 'price' => $price($u), 'barcode' => $u->barcode])->values(),
            'warranty_months' => $p->hasWarranty() ? (int) $p->warranty_months : null,
            // الشحن (TAS-3759): الوزن بالكيلوجرام، ورمز التنسيق الجمركي، وبلد المنشأ ISO2
            'weight' => $p->weight !== null ? (float) $p->weight : null, 'hs_code' => $p->hs_code, 'origin_country' => $p->origin_country,
            // الإضافات (وضع المطعم): min/max لكل مجموعة، وسعر الخيار يزيد سعر الوحدة. allow_qty: يتكرر الخيار بعدد (يُرسل رقمه مكررًا)،
            // والحدّان على مجموع الأعداد، وmax_qty حد الخيار الواحد
            'modifiers' => $p->relationLoaded('modifierGroups') ? $p->modifierGroups->filter(fn ($g) => $g->options->isNotEmpty())->map(fn ($g) => [
                'id' => $g->id, 'name' => $g->name, 'min' => (int) $g->min_select, 'max' => $g->max_select ? (int) $g->max_select : null, 'allow_qty' => (bool) $g->allow_qty,
                'options' => $g->options->reject->isOut()->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'price' => (float) $o->price, 'default' => (bool) $o->is_default, 'max_qty' => $o->max_qty, 'image' => $o->imageUrl()])->values(),
            ])->values() : [],
        ];
    }

    /** فحص رصيد بطاقة هدية (للموظف في الصالة) — بالرمز السري لو مفعّل */
    public function giftCard(Request $request, GiftCardService $cards): JsonResponse
    {
        $card = $cards->find($request->user()->establishment_id, $request->query('code'), $request->query('pin'));

        return response()->json(['data' => GiftCardController::payload($card) + ['message' => $card->message]]);
    }

    /** كم طقم تكفي مكوناته في موقع الصندوق */
    private function bundleStock(Product $p, CashRegister $register): float
    {
        $p->loadMissing('components');

        return $p->bundleAvailable(DB::table('stock_levels')->where('location_id', $register->location_id)->whereIn('product_id', $p->components->pluck('id'))->pluck('quantity', 'product_id'));
    }

    /** الأسعار والرصيد حسب الصندوق (فرعه ومعرضه)؛ بدون صندوق = أول صندوق متاح */
    /** قائمة أسعار العميل (?party_id=) — الأسعار المعروضة في التطبيق تطابق الصندوق */
    private ?PriceList $priceList = null;

    private function usePriceList(Request $request, CashRegister $register): void
    {
        $party = $request->query('party_id') ? Party::where('establishment_id', $request->user()->establishment_id)->find((int) $request->query('party_id')) : null;
        $this->priceList = $party ? PriceLists::resolve($request->user()->establishment_id, $party, (int) $register->branch_id) : null;
    }

    private function register(Request $request): CashRegister
    {
        $q = CashRegister::with('branch.establishment')->forUser($request->user())->where('is_active', true);
        $register = $request->query('register_id') ? (clone $q)->find($request->query('register_id')) : $q->first();
        abort_unless($register, 422, __('لا يوجد صندوق متاح لك.'));

        return $register;
    }
}
