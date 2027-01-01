<?php

namespace App\Http\Controllers;

use App\Accounting\Budgets;
use App\Models\CashbackTransaction;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\CustomerAccount;
use App\Models\CustomerDeposit;
use App\Models\CustomerGoalReward;
use App\Models\CustomerGroup;
use App\Models\DeliveryReceipt;
use App\Models\DigitalDelivery;
use App\Models\DisplaySignup;
use App\Models\Employee;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\GiftCard;
use App\Models\Invoice;
use App\Models\InvoiceRequest;
use App\Models\Location;
use App\Models\LoyaltyTransaction;
use App\Models\MedicalVisit;
use App\Models\OnlineOrder;
use App\Models\Party;
use App\Models\PartyAddress;
use App\Models\PayRequest;
use App\Models\PosVoid;
use App\Models\Product;
use App\Models\ProductLibrary as ProductLibraryModel;
use App\Models\ProductLibraryItem;
use App\Models\Promotion;
use App\Models\PurchaseRequest;
use App\Models\Quotation;
use App\Models\RestaurantOrder;
use App\Models\SerialNumber;
use App\Models\TableRequest;
use App\Models\User;
use App\Platform\LfeenPoints;
use App\Services\AccountTransferService;
use App\Services\AdvanceService;
use App\Services\Alternatives;
use App\Services\BelowCost;
use App\Services\Cashback;
use App\Services\CategoryTree;
use App\Services\CustomerGoals;
use App\Services\CustomerScreens;
use App\Services\DigitalGoods;
use App\Services\DiningLayout;
use App\Services\FreeItems;
use App\Services\LfeenPay;
use App\Services\Loyalty;
use App\Services\OfflineNumbers;
use App\Services\OnlineOrderService;
use App\Services\PartyAddressService;
use App\Services\PaymentMethods;
use App\Services\Pharmacy;
use App\Services\PosApprovalService;
use App\Services\PosDelivery;
use App\Services\PosFavorites;
use App\Services\PosPayLinks;
use App\Services\PriceLists;
use App\Services\ProductLibrary;
use App\Services\Promotions;
use App\Services\RegisterSessionService;
use App\Services\ReleaseSlips;
use App\Services\Reservations;
use App\Services\RestaurantOrders;
use App\Payments\Terminals\ScreenCard;
use App\Payments\Terminals\TerminalManager;
use App\Services\SaleService;
use App\Services\Seating;
use App\Services\StockService;
use App\Services\StorePayments;
use App\Services\Tax;
use App\Services\TouristSales;
use App\Support\Barcode;
use App\Support\BusinessDay;
use App\Support\Countries;
use App\Support\Currency;
use App\Support\RichText;
use App\Support\SalesPolicy;
use App\Support\ScaleBarcode;
use App\Support\StoreDomain;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PosController extends Controller
{
    /** تثبيت أصناف شريط «الأكثر استخدامًا» وترتيبها (TAS-3111) */
    public function favorites(Request $request): JsonResponse
    {
        $est = $request->user()->establishment;
        $data = $request->validate([
            'ids' => ['present', 'array', 'max:'.PosFavorites::PINNED_MAX],
            'ids.*' => ['integer', 'distinct', Rule::exists('products', 'id')->where('establishment_id', $est->id)],
        ]);

        return response()->json(['pinned' => PosFavorites::pin($est, $data['ids'])]);
    }

    /** رابط نقطة البيع لطلب منيو أو طلب مطعم من الإشعار (BUG-3557): صندوق فرعه المفتوح أولًا، ونافذة الطاولات مفتوحة */
    public static function restaurantUrl(User $user, string $type, int $id): string
    {
        $model = $type === 'table_request' ? TableRequest::class : RestaurantOrder::class;
        $ref = $model::query()->where('establishment_id', $user->establishment_id)->find($id);
        $reg = $ref ? CashRegister::with('openSession')->forUser($user)->where(['is_active' => true, 'branch_id' => $ref->branch_id])->get()
            ->sortByDesc(fn ($r) => (bool) $r->openSession)->first() : null;

        return $reg ? route('pos', ['register' => $reg->id, 'tables' => 1]) : route('pos');
    }

    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        // بلا صلاحية البيع لا تُفتح نقطة البيع (TAS-3072): من يطلب الفواتير يُحوَّل إلى طلباته ليرسل طلبًا للكاشير
        if (! $user->can('sell')) {
            abort_unless($user->can('request-invoice'), 403, __('ليست لديك صلاحية البيع. اطلبها من مدير المتجر.'));

            return redirect()->route('invoice-requests.index')->with('warning', __('إصدار الفاتورة يحتاج صلاحية البيع، فأرسل طلب فاتورة إلى الكاشير من هنا.'));
        }
        $registers = CashRegister::with('branch', 'location', 'openSession')
            ->forUser($user)->where('is_active', true)->get();
        // الدخول إلى نقطة البيع يبدأ باختيار الصندوق (المفتوح يدخل مباشرة، والمغلق يُفتح بجرد الدرج)
        // ?order=<id> من صفحة أمر البيع: يفتح صندوقًا من فرع الأمر (المفتوح أولًا) ويحمّل الأمر
        $order = $request->filled('order') ? Quotation::where('establishment_id', $user->establishment_id)->whereKey($request->integer('order'))->first() : null;
        if ($order && ! $request->filled('register')) {
            $pick = $registers->where('branch_id', $order->branch_id)->sortByDesc(fn ($r) => (bool) $r->openSession)->first();
            if ($pick) {
                return redirect()->route('pos', ['register' => $pick->id, 'order' => $order->id]);
            }
        }
        // ?rx=VIS-… من صفحة زيارة المجمع الطبي (TAS-2980): كذلك يفتح صندوقًا من فرع الزيارة (أو أي صندوق مفتوح) فلا تضيع الوصفة عند اختيار الصندوق
        $rxVisit = $request->filled('rx') && ! $request->filled('register')
            ? MedicalVisit::where('establishment_id', $user->establishment_id)->where('number', (string) $request->query('rx'))->first() : null;
        if ($rxVisit) {
            $open = $registers->sortByDesc(fn ($r) => (bool) $r->openSession);
            $pick = $open->firstWhere('branch_id', $rxVisit->branch_id) ?? $open->first(fn ($r) => $r->openSession);
            if ($pick) {
                return redirect()->route('pos', ['register' => $pick->id, 'rx' => $rxVisit->number]);
            }
        }
        if (! $request->filled('register') && ! $request->filled('online')) {
            $registers->load('openSession.opener:id,public_id,name', 'locker:id,public_id,name');

            return view('pos-registers', [
                'registers' => $registers->sortBy([fn ($a, $b) => $a->branch->name <=> $b->branch->name, fn ($a, $b) => $a->name <=> $b->name])->groupBy('branch_id'),
                'denominations' => RegisterSessionService::DENOMINATIONS,
                'openId' => $request->integer('open') ?: null,
            ]);
        }
        $register = $registers->firstWhere('id', (int) $request->query('register')) ?? $registers->first(fn ($r) => $r->openSession) ?? $registers->first();

        $products = collect();
        $catArt = [];
        if ($register) {
            OnlineOrderService::deliveryProduct($user->establishment_id); // سطر «رسوم التوصيل» من نافذة الدفع (TAS-2911)
            $stock = DB::table('stock_levels')->where('location_id', $register->location_id)->pluck('quantity', 'product_id');
            $reorder = DB::table('stock_levels')->where('location_id', $register->location_id)->where('reorder_level', '>', 0)->pluck('reorder_level', 'product_id'); // «قليل» في بطاقة الصنف (TAS-2998)
            $reserved = Reservations::reserved((int) $register->location_id); // محجوز لأوامر بيع
            $est = $user->establishment;
            $branchId = (int) $register->branch_id;
            $touristOut = TouristSales::on($est) ? TouristSales::excludedIds($est->id) : []; // تبقى عليها الضريبة للسائح
            // القطع المتوفرة بالرقم التسلسلي في موقع الصندوق (مسح الـIMEI يضيف الجهاز نفسه)
            $serials = SerialNumber::where(['location_id' => $register->location_id, 'status' => 'in_stock'])->orderBy('received_on')->orderBy('id')
                ->get(['product_id', 'serial'])->groupBy('product_id')->map(fn ($g) => $g->pluck('serial')->take(500)->values());
            $codes = DigitalGoods::available(Product::where('establishment_id', $user->establishment_id)->where('type', 'digital')->where('digital_kind', 'codes')->pluck('id')->all()); // رصيد الرموز الرقمية
            $cats = Category::where('establishment_id', $user->establishment_id)->get(['id', 'name', 'name_en', 'image_path', 'icon']);
            $catNames = $cats->mapWithKeys(fn ($c) => [$c->id => $c->label()]);
            // شكل التصنيف في شرائح اللمس وعمود المطعم (TAS-2914): الصورة أو الأيقونة
            $catArt = $cats->filter(fn ($c) => $c->image_path || $c->icon)->mapWithKeys(fn ($c) => [$c->id => $c->image_path ? ['img' => $c->imageUrl()] : ['svg' => (string) $c->iconSvg('size-5 shrink-0')]])->all();
            $alts = Alternatives::posMap($user->establishment_id); // البدائل والمشابهة (TAS-2980)
            $products = Product::with('barcodes:id,product_id,barcode,quantity,price', 'units', 'branchPrices', 'category:id,public_id,name', 'taxRate', 'parent:id,name,image_path,gallery,option_images,variant_options', 'components:id,public_id,name', 'brand:id,name', 'modifierGroups')
                ->where('establishment_id', $user->establishment_id)->where('is_active', true)->where('is_sellable', true)->inChannel('pos')->orderBy('name')->get()
                ->tap(function ($all) use (&$extraCats) {
                    $extraCats = Product::extraCategoryMap($all); // التصنيفات الإضافية (TAS-3751)
                    CategoryTree::ancestorsOf([...$all->pluck('category_id')->all(), ...array_merge([], ...array_values($extraCats))]); // أسلاف كل التصنيفات باستعلام واحد
                })
                ->map(fn (Product $p) => [
                    'digital' => $p->isDigital() ? $p->digital_kind : null,
                    'id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'img' => $p->imageUrl(), 'price' => $p->salePrice(null, $branchId), 'unit' => __(Product::unitLabel($p->unit)),
                    'min' => $p->min_price !== null ? (float) $p->min_price : null,
                    'nod' => (bool) $p->no_discount, // سعر نهائي: بلا زر خصم ولا نصيب من خصم الفاتورة
                    'desc' => $p->description ? Str::limit(RichText::plain($p->description), 160) : null, // بلا رموز التنسيق (** و#)
                    'en' => $p->name_en, 'brand' => $p->brand?->name, // يُبحث بهما في نقطة البيع
                    // المتغيرات تتجمع في الشاشة تحت بطاقة صنفها الأب
                    'parent_id' => $p->parent_id, 'group' => $p->parent?->name, 'variant' => $p->parent_id ? $p->variantLabel() : null, 'vsort' => $p->variant_sort,
                    // الأحجام (TAS-3404): متغيرات بخيار واحد تُختار في نافذة الإضافات نفسها، باسم القسم واسم الحجم بالإنجليزية
                    ...($p->parent_id && count((array) $p->parent?->variant_options) === 1 ? ['vtitle' => (string) ($p->parent->variant_options[0]['name'] ?? ''), 'ven' => $p->variant_en] : []),
                    'units' => $p->units->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'factor' => (float) $u->factor, 'price' => $p->salePrice($u, $branchId), 'code' => $u->barcode])->values(),
                    'vat' => Tax::forSale($p, $est)['vat_rate'], 'tfx' => isset($touristOut[$p->id]),
                    'category' => $p->category?->name, 'category_id' => $p->category_id,
                    // سلسلة التصنيف من الجذر [[id, الاسم]…] لتنقّل شرائح اللمس، وcat_ids للعروض على تصنيف أب (TAS-2798)
                    'cpath' => array_map(fn ($id) => [$id, $catNames[$id] ?? ''], array_reverse(CategoryTree::ancestorIds($p->category_id))), 'cat_ids' => $p->categoryTreeIds($extraCats[$p->id] ?? []),
                    // الصنف في أكثر من تصنيف (TAS-3751): مسار لكل تصنيف (الأساسي أولًا) فيظهر في شرائح كل منها
                    ...(($extraCats[$p->id] ?? []) ? ['cpaths' => array_map(fn ($c) => array_map(fn ($id) => [$id, $catNames[$id] ?? ''], array_reverse(CategoryTree::ancestorIds($c))), $p->allCategoryIds($extraCats[$p->id]))] : []),
                    'stocked' => $p->isStocked() || $p->isBundle() || isset($codes[$p->id]),
                    'ful' => $p->fulfilmentOptions() ?: null, // طرق الاستلام المتاحة لكل سطر (TAS-2903)
                    // الطقم: المتاح = أقل عدد أطقم تكمله المكونات في موقع الصندوق، والرموز الرقمية: المتاح منها
                    'stock' => isset($codes[$p->id]) ? $codes[$p->id] : ($p->isBundle() ? $p->bundleAvailable($stock) : round((float) ($stock[$p->id] ?? 0) - ($reserved[$p->id] ?? 0), 3)),
                    'bundle' => $p->isBundle() ? $p->components->map(fn ($c) => (float) $c->pivot->quantity.' × '.$c->name)->join(' + ') : null,
                    'reserved' => $reserved[$p->id] ?? 0,
                    'low' => isset($reorder[$p->id]) ? (float) $reorder[$p->id] : null,
                    'weighed' => (bool) $p->is_weighed, 'plu' => $p->is_weighed ? $p->scale_code : null,
                    'track' => (bool) $p->track_serials, 'sn' => $p->track_serials ? ($serials[$p->id] ?? []) : [],
                    'warranty' => $p->hasWarranty() ? ['months' => (int) $p->warranty_months, 'by' => $p->warranty_by ?: 'store'] : null,
                    // الإضافات: تُختار في نافذة عند إضافة الصنف، وسعر الخيار يزيد سعر الوحدة
                    'mods' => $p->modifierGroups->filter(fn ($g) => $g->options->isNotEmpty())->map(fn ($g) => ['id' => $g->id, 'name' => $g->name, 'min' => $g->min_select, 'max' => $g->max_select, 'qty' => $g->allow_qty,
                        'options' => $g->options->reject->isOut()->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'price' => (float) $o->price, 'def' => $o->is_default, 'max' => $o->max_qty, 'img' => $o->imageUrl()])->values()])->values(),
                    'barcodes' => $p->barcodes->map(fn ($b) => ['code' => $b->barcode, 'qty' => (float) $b->quantity, 'price' => $b->price ? (float) $b->price : null]),
                    // البدائل (TAS-2980): المحددة [[id, النوع]…]، ومفتاح الجنيس (المادة الفعالة والتركيز)، ووصف الدواء للبحث، ويُصرف بوصفة
                    'alts' => $alts[$p->id] ?? null, 'gk' => $p->drug_key, 'ing' => $p->drugLabel(), 'rx' => (bool) $p->rx_required,
                ]);
        }

        // مستوى كل عميل (خصمه يدخل في حساب السلة مثل العروض)
        $tiers = Loyalty::tiers($user->establishment);
        $partyTiers = $tiers ? collect(Loyalty::yearSpend($user->establishment_id))->map(fn ($spend) => Loyalty::tierOf($tiers, $spend))->filter()->all() : [];

        $libraryNames = $register && $user->can('stock') && app(ProductLibrary::class)->enabledIds($user->establishment) !== [];
        if ($register) {
            \App\Support\PrepStation::useBranch($register->branch); // «إرسال للمطبخ» باسم قسم فرع الصندوق (TAS-3925)
        }

        // الإضافة المجانية من الخامات (TAS-3965): الخامات من نوع «مكوّن»، والاختيار السريع، والإضافة على فاتورة صادرة بصلاحيتها
        $freeList = $register ? FreeItems::eligible($user->establishment_id)->orderBy('name')->get(['id', 'name', 'name_en', 'unit']) : collect();
        $freeCfg = $freeList->isEmpty() ? null : [
            'list' => $freeList->map(fn ($p) => ['id' => $p->id, 'name' => $p->label(), 'unit' => __((string) $p->unit)])->values(),
            'quick' => FreeItems::quick($user->establishment_id, (int) $register->branch_id),
            'after' => $user->can('free-items'),
        ];

        return view('pos', [
            'freeCfg' => $freeCfg,
            // مكتبة المنتجات المفعّلة (TAS-2978): نتائجها تظهر بعد أصناف المتجر
            // والباركود غير المعروف يُبحث عنه أيضًا في مكتبة المنتجات الاستهلاكية في السعودية ولو لم تُفعَّل (TAS-2983)
            'libraryOn' => $register && $user->can('stock') && ($libraryNames || ProductLibraryModel::query()->where('is_active', true)->where('barcode_lookup', true)->exists()),
            'libraryNames' => $libraryNames,
            'partyTiers' => $partyTiers,
            'registers' => $registers,
            'register' => $register,
            'products' => $products,
            'catArt' => $catArt,
            // شريط «الأكثر استخدامًا» (TAS-3111): المثبتة ثم الأكثر مبيعًا في فرع الصندوق، ويثبّتها من له صلاحية الإعدادات
            'favorites' => $register ? PosFavorites::for($user->establishment, (int) $register->branch_id) : ['pinned' => [], 'top' => []],
            'canPin' => $user->can('settings'),
            // صرف وصفة زيارة المجمع الطبي (?rx=VIS-…، TAS-2980): أدويتها غير المصروفة تُضاف إلى السلة ورقمها رقم الوصفة
            'rxLoad' => $register && $request->filled('rx') && ($visit = MedicalVisit::where('establishment_id', $user->establishment_id)->where('number', (string) $request->query('rx'))->first())
                ? Pharmacy::posLoad($visit) : null,
            'parties' => Party::where('establishment_id', $user->establishment_id)->where('is_customer', true)->orderBy('name')
                ->select(['id', 'public_id', 'name', 'kind', 'phone', 'vat_number', 'cr_number', 'address', 'balance', 'credit_limit', 'loyalty_points', 'cashback_balance', 'price_list_id', 'payment_terms_days'])
                ->selectSub(CustomerGroup::whereColumn('id', 'parties.customer_group_id')->select('price_list_id'), 'group_price_list_id')
                ->selectSub(CustomerDeposit::whereColumn('party_id', 'parties.id')->where('status', 'open')->selectRaw('COALESCE(SUM(amount - used_amount - refunded_amount), 0)'), 'deposit_balance')
                // الرصيد المدفوع مسبقًا (TAS-3372): رقم بطاقة العميل السارية، فتُملأ به نافذة البطاقة عند اختياره
                ->selectSub(CustomerAccount::join('customer_account_links', 'customer_account_links.customer_account_id', '=', 'customer_accounts.id')
                    ->whereColumn('customer_account_links.party_id', 'parties.id')->limit(1)->select('customer_accounts.lfeen_points'), 'lfeen_points')
                ->selectSub(GiftCard::whereColumn('party_id', 'parties.id')->where('type', 'prepaid')->where('status', 'active')->where('balance', '>', 0)->orderBy('id')->limit(1)->select('code'), 'prepaid_code')
                ->get(),
            // لكل جهاز وحساب حقوله ومرفقاته المطلوبة عند الدفع (req، طرق الدفع TAS-2696)
            // نير باي يعمل على تطبيق الموظف (TAS-4030)، ويظهر هنا «شبكة — على شاشة العميل» فقط (screenCard، TAS-4036)
            'terminals' => $register ? $register->branch->paymentTerminals()->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('driver')->orWhere('integration', '!=', 'integrated')->orWhereNotIn('driver', TerminalManager::APP))
                ->orderByRaw('cash_register_id = ? desc', [$register->id])->get(['id', 'name', 'terminal_id', 'provider', 'integration', 'driver', 'cash_register_id', 'requirements'])
                ->map(fn ($t) => $t->only('id', 'name', 'terminal_id', 'provider', 'integration', 'driver', 'cash_register_id') + ['req' => PaymentMethods::describe(PaymentMethods::rulesFor($user->establishment, 'card', $t), 'card')]) : collect(),
            // حسابات مدفوعات المتجر الإلكتروني (المحفظة ومستحقات البوابة وتابي وتمارا) تُسجَّل آليًا، فلا تظهر طرق دفع للكاشير (TAS-3003)
            'accounts' => self::payAccounts($user),
            // «شبكة — على شاشة العميل» بنير باي (TAS-4036): الجهاز وسبب التعطيل إن وُجد
            'screenCard' => $register && $user->can('sell') ? ScreenCard::forPos($register) : null,
            // رابط الدفع (TAS-3003): الطرق المفعّلة في متجر المنشأة، أو null فلا يظهر الخيار
            'payLink' => $register && $user->can('sell') ? app(PosPayLinks::class)->forPos($register) : null,
            'cashReq' => PaymentMethods::describe(PaymentMethods::rulesFor($user->establishment, 'cash', $register ? FinancialAccount::find($register->cash_account_id) : null), 'cash'),
            'requests' => $register ? InvoiceRequest::with('requester:id,public_id,name', 'party:id,public_id,name')->where('cash_register_id', $register->id)->where('status', 'pending')->latest()->get() : collect(),
            // طلبات المتجر الإلكتروني لفرع الصندوق (تتحمل للسلة وتتفوتر بنفس أسعار الطلب)
            'onlineOrders' => $register && $user->can('sell') ? self::onlineFor($register) : collect(),
            'autoOnline' => $request->integer('online') ?: null,
            'autoRequest' => $request->integer('request') ?: null, // «تحصيل» من صفحة طلبات الفواتير
            // أوامر البيع المؤكدة لفرع الصندوق: تُستدعى إلى السلة وتُقفل كلها أو ببعض بنودها
            'salesOrders' => $register ? PosOrderController::forRegister($register, $user) : collect(),
            'autoOrder' => $order && $register && $order->branch_id === $register->branch_id ? $order->id : null,
            // العروض المفعّلة لهذا الفرع وما انتهت؛ الشاشة تتحقق من اليوم والساعة لحظة الحساب
            'remoteScreens' => $register && CustomerScreens::hasScreens($register), // شاشات عميل مربوطة على أجهزة أخرى
            'discounts' => SalesPolicy::for($user->establishment)['discounts'], // أزرار الخصم الظاهرة (TAS-3702)
            'promoCodes' => $register && SalesPolicy::for($user->establishment)['discounts']['codes'] && Promotion::where('establishment_id', $user->establishment_id)->where('is_active', true)->whereNotNull('code')->exists(),
            'promotions' => $register ? Promotion::where('establishment_id', $user->establishment_id)->where('is_active', true)->whereNull('code')
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))->get()
                ->filter(fn ($p) => ! $p->exhausted() && (! $p->branch_ids || in_array((int) $register->branch_id, array_map('intval', $p->branch_ids), true)))
                ->map->forPos()->values() : collect(),
            // قوائم الأسعار السارية للفرع (الشاشة تحسب بنفس خوارزمية الخادم)
            'priceLists' => $register ? PriceLists::available($user->establishment_id, (int) $register->branch_id)->load('items')->map->forPos()->values() : collect(),
            'canPriceList' => $user->can('price-override'),
            // حسابات الطرف الثاني لسحب/إيداع الدرج (خزنة، بنك، صندوق آخر) — بدون درج هذا الصندوق
            // الترتيب: خزنة (نقدية غير مربوطة بصندوق) ثم البنوك والمحافظ ثم أدراج الصناديق الثانية؛ عهد المحصّلين لها شاشتها
            'drawerAccounts' => $register && $user->can('manage-cash') ? self::drawerAccounts($user->establishment_id, $register) : collect(),
            // الصرف النثري على موظف: سلفة (تُخصم من راتبه) لمن لديه صلاحية الموارد البشرية، أو عهدة تُسوّى لاحقًا
            'advanceEmployees' => $register && $user->can('manage-cash') && $user->can('hr')
                ? Employee::where('establishment_id', $user->establishment_id)->where('status', 'active')->whereIn('branch_id', $user->branchIds())->orderBy('name')->get(['id', 'public_id', 'name', 'code']) : collect(),
            'custodians' => $register && $user->can('manage-cash') ? self::custodians($user) : collect(),
            // دفعة لمورد من الدرج (TAS-4134): الموردون ومستحقهم (الرصيد السالب = مستحق للمورد)
            'cashSuppliers' => $register && $user->can('manage-cash')
                ? \App\Models\Party::where('establishment_id', $user->establishment_id)->where('is_supplier', true)->orderBy('name')->limit(500)->get(['id', 'name', 'balance']) : collect(),
            // عهد عليها رصيد: تُسترد نقدًا إلى الدرج من «إيداع في الدرج»
            'custodyAccounts' => $register && $user->can('manage-cash') ? self::custodyAccounts($user->establishment_id) : collect(),
            'discountLimit' => PosApprovalService::limit($user),
            'scale' => ScaleBarcode::settings($user->establishment),
            // بلا رقم ضريبي لا ضريبة، ولا يظهر في نقطة البيع شيء عنها
            'vatRate' => $user->establishment->vat_number ? (float) $user->establishment->vat_rate : 0.0,
            'taxFree' => ! $user->establishment->vat_number,
            // وضع السائح: فاتورة بلا ضريبة على السلع غير المستثناة (TouristSales)
            'tourist' => TouristSales::on($user->establishment) ? ['countries' => TouristSales::countries(), 'nationality' => TouristSales::settings($user->establishment)['nationality_required'], 'min' => TouristSales::settings($user->establishment)['min_total']] : null,
            'allowNegative' => (bool) ($user->establishment->settings['allow_negative_stock'] ?? false),
            'pricesIncludeVat' => (bool) $user->establishment->prices_include_vat,
            'loyalty' => Loyalty::enabled($user->establishment) ? Loyalty::settings($user->establishment) : null,
            'cashback' => Cashback::enabled($user->establishment) ? Cashback::settings($user->establishment) : null,
            // نقاط لفين (TAS-3375): تظهر فقط حين يفعّلها لفين والمتجر مشارك
            'lfeenPoints' => LfeenPoints::participates($user->establishment) ? Arr::only(LfeenPoints::settings(), ['point_value', 'min_redeem', 'max_redeem_pct', 'earn_rate']) : null,
            'goalOn' => (bool) CustomerGoals::settings($user->establishment),
            // طلبات العملاء المسبقة التي وصلت لفرع الصندوق (TAS-3661): تُعرض عند اختيار العميل، ويُخصم عربونها عند الاستلام
            'preordersReady' => $register ? PurchaseRequest::where('establishment_id', $user->establishment_id)->where('branch_id', $register->branch_id)
                ->where('reason', 'customer')->where('status', 'received')->whereNotNull('party_id')
                ->with(['items:id,purchase_request_id,product_id,quantity,approved_quantity', 'deposits' => fn ($q) => $q->where('status', 'open')])->latest('arrived_at')->limit(300)->get()
                ->map(fn (PurchaseRequest $r) => ['id' => $r->id, 'number' => $r->number, 'party' => $r->party_id,
                    'items' => $r->items->map(fn ($i) => ['p' => $i->product_id, 'q' => $i->finalQuantity()])->values(),
                    'deposit' => round((float) $r->deposits->sum(fn ($d) => $d->remaining()), 2)])->values() : [],
            // وضع المطعم: الطاولات والطلبات المفتوحة تُحمَّل من الخادم (يشترك فيها كل أجهزة الفرع والمطبخ)
            // توصيل سطور الفاتورة (TAS-2911): المندوبون وشركات الشحن، وعناوين العميل تُحمَّل عند الحاجة
            'delivery' => $register ? PosDelivery::options($user->establishment_id, (int) $register->branch_id) + [
                'channels' => array_map(fn ($c) => __($c), PosDelivery::CHANNELS),
                'addresses' => route('pos.addresses', ['party' => '__P__']),
            ] : null,
            'restaurant' => $register && RestaurantOrders::on($register) ? [
                'orders' => route('restaurant.orders', ['register' => $register->id]),
                'store' => route('restaurant.orders.store'),
                'sold_out' => route('restaurant.sold-out'),
                'services' => collect(array_intersect(array_keys(RestaurantOrder::SERVICES), RestaurantOrders::services($register->branch)))->mapWithKeys(fn ($s) => [$s => RestaurantOrder::serviceName($s)])->all(),
                'customer' => RestaurantOrders::customerField($register->branch), // أنواع يظهر فيها حقل العميل (TAS-3699)
                'map' => RestaurantOrders::mapConfig($register->branch), // عنوان التوصيل من الخريطة (TAS-2997)
                'payFirst' => array_keys(array_filter(RestaurantOrder::payRules($user->establishment), fn ($r) => $r === 'before')), // تُحفظ ولا تصل المطبخ حتى تُدفع
                'canCancel' => $user->can('approve'),
                'flow' => RestaurantOrders::flow($register->branch), // طريقة وصول الطلب إلى المطبخ (TAS-2969)
                'dining' => $dining = DiningLayout::hasDining($register->branch), // فيه صالة: الطاولات ومخططها (TAS-3616)
                'tables' => $dining && $user->can('settings') ? route('restaurant.tables.index', ['branch' => $register->branch_id]) : null,
                // طريقة الجلوس في «محلي» (TAS-3703): الطرق المفعّلة بأسمائها، وزر الاختيار بتسميتها
                'seating' => $dining ? Seating::payload($register->branch) : [],
                'pick' => Seating::pickLabel($register->branch),
                'pickHint' => __('اختر :unit الطلب، ثم اضغط «إرسال للمطبخ» مرة أخرى.', ['unit' => count(Seating::config($register->branch)) > 1 ? __('مكان') : Seating::unit($register->branch, array_key_first(Seating::config($register->branch)))]),
            ] : null,
        ]);
    }

    // كود الخصم: يُتحقق منه على الخادم ثم يدخل العرض في حساب السلة (والبيع يتحقق مرة أخرى)
    /** نافذة موقع التوصيل لتطبيق الموظف (TAS-3695): خريطة الفرع ومناطق توصيله، والبحث، والعنوان من الموقع؛ التأكيد يرسل {lat,lng,address,zone} إلى قناة LfeenMap */
    public function mapPick(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('sell'), 403);
        $register = CashRegister::with('branch')->forUser($user)->where('is_active', true)->findOrFail($request->integer('register'));
        $start = is_numeric($request->query('lat')) && is_numeric($request->query('lng')) ? [round((float) $request->query('lat'), 6), round((float) $request->query('lng'), 6)] : null;

        return view('pos.map-pick', ['map' => RestaurantOrders::mapConfig($register->branch), 'start' => $start]);
    }

    /** حسابات طرق الدفع بالتحويل (البنوك والمحافظ وتابي وتمارا وتطبيقات التوصيل) لنافذة الدفع في الموقع والتطبيق، بلا حسابات مدفوعات المتجر الآلية */
    public static function payAccounts(User $user): Collection
    {
        return FinancialAccount::where('establishment_id', $user->establishment_id)->where('is_active', true)->whereIn('type', FinancialAccount::TRANSFER_TYPES)
            ->where(fn ($q) => $q->whereNull('system_key')->orWhereNotIn('system_key', StorePayments::SYSTEM_ACCOUNTS))->orderBy('name')->get(['id', 'name', 'type', 'bank_name', 'requirements'])
            ->map(fn ($a) => $a->only('id', 'name', 'type', 'bank_name') + ['req' => PaymentMethods::describe(PaymentMethods::rulesFor($user->establishment, $a->type, $a), $a->type)]);
    }

    /** عناوين توصيل العميل لنافذة الدفع (TAS-2911) */
    public function addresses(Request $request, Party $party): JsonResponse
    {
        abort_unless($request->user()->can('sell') && $party->establishment_id === $request->user()->establishment_id, 404);

        return response()->json(['addresses' => $party->deliveryAddresses()->get()->map(fn (PartyAddress $a) => self::addressRow($a))->values()]);
    }

    /** إضافة عنوان للعميل من نافذة الدفع بحقول ملف العميل نفسها (PartyAddressService) */
    public function addressStore(Request $request, Party $party, PartyAddressService $service): JsonResponse
    {
        abort_unless($request->user()->can('sell') && $party->establishment_id === $request->user()->establishment_id, 404);
        $data = $request->validate(PartyAddressService::rules(), PartyAddressService::MESSAGES, PartyAddressService::attributes());
        $data['is_default'] = $request->boolean('is_default') || ! $party->deliveryAddresses()->exists();
        $a = $service->save($party, 'address', $data);

        return response()->json(['address' => self::addressRow($a->fresh())], 201);
    }

    private static function addressRow(PartyAddress $a): array
    {
        return ['id' => $a->public_id, 'label' => $a->label, 'line' => $a->line(), 'contact' => $a->contact_name, 'phone' => $a->phone, 'default' => (bool) $a->is_default, 'pin' => $a->hasPin(),
            // موقع العنوان المحفوظ يصير موقع طلب التوصيل في التطبيق (TAS-3695)، فتُحسب منطقة التوصيل منه
            'lat' => $a->lat, 'lng' => $a->lng];
    }

    public function promoCode(Request $request): JsonResponse
    {
        $user = $request->user();
        $register = CashRegister::forUser($user)->where('is_active', true)->findOrFail($request->integer('register'));
        abort_unless(SalesPolicy::for($user->establishment)['discounts']['codes'], 422, __('كود الخصم غير متاح في نقطة البيع (سياسات البيع).'));
        [$promo, $error] = Promotions::byCode($user->establishment_id, (int) $register->branch_id, (string) $request->query('code'));

        return $promo ? response()->json(['promotion' => $promo->forPos()]) : response()->json(['message' => $error], 422);
    }

    // شاشة العميل: نافذة ثانية (شاشة مقابل العميل) تتبع نقطة البيع على نفس الجهاز عبر BroadcastChannel
    public function display(Request $request): View
    {
        $user = $request->user();
        $register = CashRegister::with('branch')->forUser($user)->where('is_active', true)->findOrFail((int) $request->query('register'));

        return view('pos-display', CustomerScreens::viewData($register, $request->getHost()));
    }

    /** تسجيلات العملاء من رمز شاشة العميل على هذا الصندوق (آخر 15 دقيقة، لم تُلتقط بعد): نقطة البيع تختار العميل في الفاتورة الحالية */
    public function signups(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('sell'), 403);
        $register = CashRegister::forUser($user)->findOrFail((int) $request->query('register'));
        $rows = DisplaySignup::with('party')->where('cash_register_id', $register->id)->whereNull('picked_at')
            ->where('created_at', '>=', now()->subMinutes(15))->orderBy('id')->get();
        if ($rows->isNotEmpty()) {
            DisplaySignup::whereKey($rows->pluck('id'))->update(['picked_at' => now()]);
        }

        return response()->json(['signups' => $rows->map(fn ($s) => [
            'id' => $s->party->id, 'name' => $s->party->name, 'phone' => $s->party->phone, 'is_new' => $s->is_new,
            'points' => (int) $s->party->loyalty_points, 'deposit' => (float) $s->party->deposit_balance, 'vat' => $s->party->vat_number,
            'pl' => $s->party->price_list_id,
        ])->values()]);
    }

    public function store(Request $request, SaleService $sales): JsonResponse
    {
        abort_unless($request->user()->can('sell'), 403);
        $data = self::withoutOverrides($request, $request->validate(self::saleRules()));
        $data['enforce_discount_limit'] = true; // بدون صلاحية الخصم الحد صفر، وفوق الحد موافقة مدير
        $register = CashRegister::forUser($request->user())->findOrFail($data['cash_register_id']);
        $est = $request->user()->establishment_id;
        // نفس الفاتورة وصلت قبل (الرد ضاع مع انقطاع الشبكة، أو مزامنة مكررة) → نرجّعها بدل ما تتكرر
        if (! empty($data['client_uuid']) && ($existing = $this->byUuid($est, $data['client_uuid']))) {
            return response()->json(self::invoicePayload($existing) + ['duplicate' => true]);
        }
        $extra = array_filter([
            'client_uuid' => $data['client_uuid'] ?? null,
            // الجهاز يرسل toISOString() بتوقيت UTC، والقاعدة تحفظ الوقت كما هو بلا منطقة: يُحوَّل إلى توقيت التطبيق وإلا تأخر تاريخ الفاتورة 3 ساعات (BUG-3705)
            'offline_at' => ! empty($data['offline_at']) ? Carbon::parse($data['offline_at'])->setTimezone(config('app.timezone')) : null,
        ]);
        if (isset($extra['offline_at'])) {
            $extra['issued_at'] = $extra['offline_at']; // تاريخ الفاتورة = وقت البيع الفعلي، والرقم يتسلسل عند المزامنة
        }
        // الصيدلية (TAS-2980): الصنف الذي يُصرف بوصفة يحتاج رقمها، والوصفة تُكتب في الفاتورة (ومعها رابط الدفع)
        if ($rx = Pharmacy::prescription($est, $data['items'], $data['prescription'] ?? null)) {
            $extra['meta'] = ['prescription' => $rx];
        }
        // وضع المطعم: الطلب المفتوح يُغلق بالفاتورة نفسها، وما لم يصل المطبخ يُرسل إليه (في المعاملة نفسها)
        $food = ! empty($data['restaurant']) && RestaurantOrders::on($register) ? $data['restaurant'] : null;
        if ($food && ! empty($food['order_id'])) {
            abort_unless(RestaurantOrder::query()->where('branch_id', $register->branch_id)->whereKey($food['order_id'])->exists(), 404);
        }
        // إكمال مسودة «لم يتم الدفع» (TAS-3279): تُغلق بالفاتورة نفسها، ولقطة السلة تُحفظ مع رابط جديد لتُستعاد إن لم يُدفع
        $draftId = isset($data['draft_id']) ? (int) $data['draft_id'] : null;
        $cart = $data['pos_state'] ?? null;
        unset($data['draft_id'], $data['pos_state']);
        if ($draftId) {
            abort_unless(PayRequest::where('establishment_id', $est)->whereKey($draftId)->exists(), 404);
        }
        if ($cart !== null && strlen((string) json_encode($cart)) > 200_000) {
            $cart = null; // سلة ضخمة غير معتادة: تُستعاد من سطور الطلب
        }
        $link = self::payLink($data, $register, isset($extra['offline_at']));
        if ($link) {
            // رابط الدفع لا يُصدر الفاتورة قبل نجاح الدفع (TAS-3017): الطلب يُحفظ على الرابط ويُصدر عند تأكيد الدفعة
            $req = PosPayLinks::byUuid($register->id, (string) ($data['client_uuid'] ?? ''));
            $sent = null;
            if (! $req) {
                // «اشترِ الآن وادفع لاحقًا»: المزود يرسل رسالته إلى العميل بنفسه (TAS-3180)، فلا وسيلة إرسال من المتجر
                $direct = PosPayLinks::isDirect($link['methods']);
                $direct || PosPayLinks::checkVia(app(PosPayLinks::class)->store($register), $link['via']);
                $draftId && PosPayLinks::checkDraft($draftId);
                $req = app(PosPayLinks::class)->hold($register, $data, $request->user(), $extra, $food, $link['methods'], $link['phone'], $link['minutes'], $cart);
                $draftId && DB::transaction(fn () => PosPayLinks::closeDraft($draftId, null)); // المسودة صار لها رابط جديد يحمل سلتها
                // الإرسال بالوسيلة المختارة (TAS-3016)؛ الطلب محفوظ حتى لو فشلت الرسالة، والكاشير يعيد الإرسال من نافذة الانتظار
                $sent = $direct ? ['via' => 'provider', 'provider' => $link['methods'][0], 'auto' => true, 'ok' => true] : ($link['via'] ? app(PosPayLinks::class)->deliver($req, $link['via']) : null);
            }

            return response()->json(self::pendingPayload($req->fresh(), true) + ['sent' => $sent], 201);
        }
        $tickets = [];
        try {
            $invoice = DB::transaction(function () use ($sales, $register, $data, $request, $extra, $food, $draftId, &$tickets) {
                $data['payments'] = app(PaymentMethods::class)->checkAll($register, $data['payments'], $request->user(), isset($extra['offline_at']));
                // رقم محجوز للجهاز (BUG-5335): طُبعت به الفاتورة دون اتصال، أو يأخذه البيع المتصل فيتسلسل الجهاز 1، 2، 3 متصلًا
                // ودون اتصال. وإن لم يكن صالحًا فالتالي في سلسلة الصندوق (SaleService)
                if ($number = OfflineNumbers::claim($register, $data['offline_number'] ?? null)) {
                    $extra['number'] = $number;
                }
                $invoice = $sales->create($register, $data, $request->user(), $extra);
                $draftId && PosPayLinks::closeDraft($draftId, $invoice, isset($extra['offline_at']));
                Pharmacy::dispensed($invoice);
                if ($food) {
                    $tickets = app(RestaurantOrders::class)->settle($invoice, $request->user(), $register, $food);
                }

                return $invoice;
            });
        } catch (UniqueConstraintViolationException $e) {
            // طلبان بنفس المعرّف في نفس اللحظة: الثاني يرجّع فاتورة الأول
            $invoice = $this->byUuid($est, $data['client_uuid'] ?? '') ?? throw $e;

            return response()->json(self::invoicePayload($invoice) + ['duplicate' => true]);
        }

        $urls = RestaurantController::ticketUrls($tickets);

        return response()->json(self::invoicePayload($invoice) + ['kitchen_url' => $urls['ticket_url'], 'kitchen_urls' => $urls['ticket_urls'], 'kitchen_keys' => $urls['ticket_keys'], 'kitchen_print' => $urls['kitchen_print'],
            'pay_link' => null, 'labels_auto' => self::labelsAuto($invoice, $tickets)] + self::receiptHtml($request, $invoice), 201);
    }

    /**
     * الإيصال جاهزًا مع رد الإصدار (TAS-3643): نقطة البيع تطلبه بمقاس طباعتها (receipt = 80 أو 58 أو a4) فتطبعه لحظة وصول الرد،
     * بلا طلب ثانٍ لصفحة الطباعة. هو نفسه ما تعرضه صفحة الطباعة، والفشل لا يمس الفاتورة (يطبع الجهاز من الرابط كما كان).
     */
    private static function receiptHtml(Request $request, Invoice $invoice): array
    {
        $format = $request->input('receipt');
        if (! in_array($format, ['80', '58', 'a4'], true)) {
            return [];
        }
        $query = $format === 'a4' ? ['format' => 'a4'] : ['format' => 'thermal', 'width' => (int) $format];
        $page = Request::create(route('invoices.print', $invoice, false), 'GET', $query);
        $page->setUserResolver(fn () => $request->user());
        $locale = app()->getLocale();
        try {
            return ['print_html' => app(InvoiceController::class)->print($page, $invoice)->render(), 'print_format' => $format];
        } catch (\Throwable $e) {
            report($e);

            return [];
        } finally {
            app()->setLocale($locale); // الفاتورة المطبوعة بالعربية، والرد بلغة الكاشير
        }
    }

    /** طلب ينتظر الدفع بالرابط: الرابط وحالته ووسيلة إرساله، والفاتورة بعد صدورها (ورمز QR للعرض على الشاشة عند الطلب) */
    public static function pendingPayload(PayRequest $req, bool $qr = false): array
    {
        $req->loadMissing('invoice', 'party:id,name,phone');

        return [
            'pending' => $req->invoice_id === null, 'pay_request_id' => $req->id, 'reference' => $req->reference(), 'total' => (float) $req->amount,
            'draft' => $req->isUnpaidDraft(), // مسودة «لم يتم الدفع» تُكمل من نقطة البيع (TAS-3279)
            'code' => $req->sale['reference'] ?? $req->reference(), // رقم الطلب على الرابط (PL-…) حتى بعد صدور الفاتورة
            'error' => $req->sale['error'] ?? null, 'pay_link' => self::payLinkPayload($req) + ($qr && ! PosPayLinks::direct($req) ? ['qr' => Barcode::qrDataUri($req->shareUrl(), 240)] : []),
            'customer' => $req->party && $req->party->name !== $req->party->phone ? $req->party->name : null,
            'created_at' => $req->created_at?->timezone(config('app.display_timezone'))->format('H:i'),
            'invoice' => $req->invoice ? self::invoicePayload($req->invoice) : null,
            // المسودة دُفعت بطريقة أخرى من نقطة البيع (TAS-3279): فاتورتها للعرض فقط، بلا تنبيه دفع الرابط
            'completed' => $req->draft_invoice_id && $req->draftInvoice ? self::invoicePayload($req->draftInvoice) : null,
        ];
    }

    /**
     * روابط الصندوق المتابَعة في الخلفية (TAS-3016): المنتظرة، وما حُسم في آخر ساعتين (دُفع أو انتهى أو أُلغي)،
     * فيتابع الكاشير البيع ويصله التنبيه عند الدفع حتى بعد تحديث الصفحة.
     */
    public function payLinks(Request $request): JsonResponse
    {
        $data = $request->validate(['register' => ['required', 'integer']]);
        $register = CashRegister::forUser($request->user())->whereKey($data['register'])->first();
        abort_unless($request->user()->can('sell') && $register, 404);
        $links = PayRequest::with('invoice', 'party:id,name,phone')->where('cash_register_id', $register->id)
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('status', 'open')->where('expires_at', '>', now()->subHours(2)))
                ->orWhere('updated_at', '>=', now()->subHours(2)))
            ->latest('id')->limit(30)->get();
        // ومسودات «لم يتم الدفع» على الصندوق مهما قدمت، حتى تُكمل أو تُحذف (TAS-3279)
        $links = $links->merge(PayRequest::with('invoice', 'party:id,name,phone')->where('cash_register_id', $register->id)->unpaidDrafts()
            ->whereNotIn('id', $links->modelKeys())->latest('id')->limit(50)->get())->sortByDesc('id');

        return response()->json(['links' => $links->map(fn ($r) => self::pendingPayload($r))->values()]);
    }

    /** إعادة إرسال الرابط أو إرساله بوسيلة أخرى من نافذة الانتظار (TAS-3016) */
    public function payLinkSend(Request $request, PayRequest $payRequest, PosPayLinks $links): JsonResponse
    {
        abort_unless($request->user()->can('sell') && $payRequest->cash_register_id && CashRegister::forUser($request->user())->whereKey($payRequest->cash_register_id)->exists(), 404);
        $data = $request->validate(['via' => ['required', Rule::in(LfeenPay::SENDS)], 'phone' => ['nullable', 'string', 'max:30']]);
        // رابط صدر برمز QR أو بالنسخ بلا جوال (TAS-3361): الجوال يُكتب عند إرساله برسالة أو واتساب
        if (filled($data['phone'] ?? null) && $payRequest->state() === 'open') {
            $payRequest->update(['phone' => PosPayLinks::phone($data['phone'])]);
        }
        $sent = $links->deliver($payRequest, $data['via']);

        return response()->json(self::pendingPayload($payRequest->fresh(), $data['via'] === 'qr') + ['sent' => $sent]);
    }

    /** حالة رابط الطلب لنافذة الانتظار في نقطة البيع (تُستطلع حتى يُدفع) */
    public function payLinkStatus(Request $request, PayRequest $payRequest): JsonResponse
    {
        abort_unless($request->user()->can('sell') && $payRequest->cash_register_id && CashRegister::forUser($request->user())->whereKey($payRequest->cash_register_id)->exists(), 404);

        // الرابط المرسل برمز QR يعود برمزه (القائمة بلا رموز لتبقى خفيفة)
        return response()->json(self::pendingPayload($payRequest, $payRequest->sent_via === 'qr' && $payRequest->state() === 'open'));
    }

    /** الكاشير يغيّر صلاحية رابط مفتوح من نافذته (TAS-3097) */
    public function payLinkExpiry(Request $request, PayRequest $payRequest, PosPayLinks $links): JsonResponse
    {
        abort_unless($request->user()->can('sell') && $payRequest->cash_register_id && CashRegister::forUser($request->user())->whereKey($payRequest->cash_register_id)->exists(), 404);
        $data = $request->validate(['minutes' => ['required', 'integer', Rule::in(LfeenPay::MINUTES)]]);
        if (! $links->setExpiry($payRequest, (int) $data['minutes'])) {
            return response()->json(['message' => __('لا يمكن تغيير صلاحية هذا الرابط الآن.')] + self::pendingPayload($payRequest->fresh()), 409);
        }

        return response()->json(self::pendingPayload($payRequest->fresh()));
    }

    /** الكاشير يلغي رابطًا لم يُدفع: لا فاتورة ولا أثر */
    public function payLinkCancel(Request $request, PayRequest $payRequest, PosPayLinks $links): JsonResponse
    {
        abort_unless($request->user()->can('sell') && $payRequest->cash_register_id && CashRegister::forUser($request->user())->whereKey($payRequest->cash_register_id)->exists(), 404);
        if (! $links->cancel($payRequest)) {
            return response()->json(['message' => __('دفع العميل الآن عبر بوابة الدفع، وننتظر تأكيده، فلا يمكن إلغاء الرابط. تصدر الفاتورة فور التأكيد، أو تُسترد الدفعة إن رُفضت.')] + self::pendingPayload($payRequest->fresh()), 409);
        }

        return response()->json(self::pendingPayload($payRequest->fresh()));
    }

    /**
     * «إكمال الدفع» لمسودة «لم يتم الدفع» (TAS-3279): يُلغى رابطها المفتوح، وترجع سلتها لتُستعاد في نقطة البيع
     * وتُدفع بأي طريقة (يرسل البيع draft_id فتُغلق المسودة بفاتورتها).
     */
    public function payLinkResume(Request $request, PayRequest $payRequest, PosPayLinks $links): JsonResponse
    {
        $this->ownDraft($request, $payRequest);
        if (! $links->resume($payRequest)) {
            return response()->json(['message' => $payRequest->fresh()->status === 'open' || PosPayLinks::paying($payRequest)
                ? __('دفع العميل الآن عبر بوابة الدفع، وننتظر تأكيده، فلا يمكن إكمال الدفع بطريقة أخرى. تصدر الفاتورة فور التأكيد، أو تُسترد الدفعة إن رُفضت.')
                : __('أُكملت هذه المسودة أو حُذفت من جهاز آخر.')] + self::pendingPayload($payRequest->fresh()), 409);
        }
        $req = $payRequest->fresh();
        $data = $req->sale['data'] ?? [];

        return response()->json(self::pendingPayload($req) + [
            'cart' => $req->sale['cart'] ?? null,
            // لعميل بلا لقطة سلة (طلب قديم أو من التطبيق): السطور كما في البيع
            'items' => collect($data['items'] ?? [])->map(fn ($i) => array_intersect_key($i, array_flip(['product_id', 'quantity', 'unit_id', 'price', 'discount', 'serials'])))->values(),
            'party_id' => $req->party_id, 'notes' => $data['notes'] ?? null, 'type' => $data['type'] ?? null,
        ]);
    }

    /** حذف مسودة «لم يتم الدفع»: لا فاتورة ولا أثر (TAS-3279) */
    public function payLinkDiscard(Request $request, PayRequest $payRequest, PosPayLinks $links): JsonResponse
    {
        $this->ownDraft($request, $payRequest);
        if (! $links->discard($payRequest)) {
            return response()->json(['message' => __('لا يمكن حذف هذا الطلب الآن: دُفع أو دفعته قيد التأكيد أو حُذف من قبل.')] + self::pendingPayload($payRequest->fresh()), 409);
        }

        return response()->json(self::pendingPayload($payRequest->fresh()));
    }

    /** المسودة لمنشأة المستخدم وعلى صندوق من فروعه، ولمن يبيع */
    private function ownDraft(Request $request, PayRequest $payRequest): void
    {
        $user = $request->user();
        abort_unless($user->can('sell') && $payRequest->cash_register_id && $payRequest->establishment_id === $user->establishment_id
            && CashRegister::forUser($user)->whereKey($payRequest->cash_register_id)->exists(), 404);
    }

    /**
     * «رابط دفع» في نافذة الدفع (TAS-3003): بيع للعميل (المختار، أو الموجود بالجوال، أو جديد به) يغطي الإجمالي كله،
     * ولا تُصدر فاتورته إلا بعد نجاح الدفع (TAS-3017). يرجّع الطرق والجوال، أو null بلا رابط.
     *
     * @return array{methods: list<string>, phone: ?string, via: ?string, minutes: ?int}|null
     */
    private static function payLink(array &$data, CashRegister $register, bool $offline): ?array
    {
        $links = array_keys(array_filter($data['payments'], fn ($p) => $p['method'] === 'link' && (float) $p['amount'] > 0));
        $data['payments'] = array_values(array_filter($data['payments'], fn ($p) => $p['method'] !== 'link' || (float) $p['amount'] > 0));
        if (! $links) {
            unset($data['pay_link']);

            return null;
        }
        if ($offline) {
            throw ValidationException::withMessages(['payments' => __('رابط الدفع يحتاج اتصالًا بالإنترنت.')]);
        }
        if (count($links) === 1 && count($data['payments']) > 1) {
            throw ValidationException::withMessages(['payments' => __('رابط الدفع يغطي الفاتورة كاملة، ولا يُجمع مع طريقة دفع أخرى.')]);
        }
        if (count($links) > 1 || empty($data['pay_link'])) {
            throw ValidationException::withMessages(['pay_link' => __('اختر طرق الدفع في الرابط واكتب جوال العميل.')]);
        }
        // الجوال لما يصل العميل برسالة أو واتساب أو من مزود «ادفع لاحقًا»؛ رمز QR والنسخ لا يحتاجانه (TAS-3361)
        $via = $data['pay_link']['via'] ?? null;
        $raw = $data['pay_link']['phone'] ?? null;
        if (in_array($via, ['qr', 'copy'], true) && ! PosPayLinks::isDirect((array) $data['pay_link']['methods']) && blank($raw)) {
            $party = empty($data['party_id']) ? null : Party::find($data['party_id']); // جوال العميل المختار يبقى للإرسال لاحقًا
            $phone = Countries::normalize($party?->phone);
        } else {
            $phone = PosPayLinks::phone($raw);
        }
        $est = $register->branch->establishment_id;
        if (empty($data['party_id']) && $phone) {
            $data['party_id'] = PosPayLinks::customer($est, $phone)->id;
        }
        $today = now(config('app.display_timezone'))->toDateString();
        $data['payments'] = array_map(fn ($p) => $p['method'] === 'link' ? ['method' => 'credit', 'amount' => $p['amount'], 'link' => true, 'due_date' => $today] : $p, $data['payments']);

        return ['methods' => array_values(array_unique($data['pay_link']['methods'])), 'phone' => $phone, 'via' => $data['pay_link']['via'] ?? null,
            'minutes' => isset($data['pay_link']['minutes']) ? (int) $data['pay_link']['minutes'] : null];
    }

    /** الرابط ونص رسالته وروابط إرساله (واتساب ورسالة نصية) لنافذة «تم الإصدار» وصفحة الفاتورة */
    public static function payLinkPayload(PayRequest $req): array
    {
        $url = $req->shareUrl();
        $text = PosPayLinks::message($req, $url);
        $digits = preg_replace('/\D+/', '', (string) preg_replace('/^05/', '9665', (string) $req->phone));

        return [
            'url' => $url, 'phone' => $req->phone, 'amount' => (float) $req->amount, 'text' => $text, 'state' => $req->state(),
            'state_label' => $req->isUnpaidDraft() ? __('لم يتم الدفع') : ($req->draft_invoice_id ? __('دُفع بطريقة أخرى') : $req->stateLabel()),
            'via' => $req->sent_via, 'sent_at' => $req->sent_at?->timezone(config('app.display_timezone'))->format('H:i'),
            'expires_at' => $req->expires_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i'),
            // للعدّاد في نافذة الانتظار (TAS-2851)، وpaying = دفعة العميل وصلت البوابة وتنتظر التأكيد فلا يُلغى الرابط
            'expires_ts' => $req->expires_at->getTimestamp(), 'now_ts' => now()->getTimestamp(),
            'paying' => $req->state() === 'open' && PosPayLinks::paying($req),
            'failed' => $req->state() === 'open' ? PosPayLinks::lastFailure($req) : null, // العميل لم يستطع الدفع، وسببه (TAS-3361)
            'direct' => PosPayLinks::direct($req) ? $req->methods[0] : null, // رسالة تابي أو تمارا للعميل، لا رابط من المتجر (TAS-3180)
            'whatsapp' => 'https://wa.me/'.$digits.'?text='.rawurlencode($text),
            'sms' => 'sms:'.($digits ? '+'.$digits : '').'?&body='.rawurlencode($text),
        ];
    }

    /** موافقة المدير برمزه على خصم فوق حد الكاشير: يرجّع رمز يُرسل مع الفاتورة */
    /**
     * حركة نقدية من شاشة البيع أثناء الوردية: سحب من الدرج لخزنة/بنك، إيداع فكة في الدرج (تحويل بين الحسابات)،
     * أو مصروف نثري من الدرج. كلها تنربط بوردية هذا الصندوق فالنقد المتوقع عند الإغلاق يطلع صحيح.
     */
    public function cash(Request $request, AccountTransferService $transfers): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('manage-cash'), 403);
        $data = $request->validate([
            'cash_register_id' => ['required', 'integer'],
            // الصرف النثري أربعة: expense على المحل (مصروف أو شراء نثري)، وsupplier دفعة لمورد بسند صرف، وadvance سلفة على موظف، وcustody عهدة لموظف تُسوّى لاحقًا
            'kind' => ['required', Rule::in(['drop', 'pay_in', 'expense', 'supplier', 'advance', 'custody'])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'account_id' => ['nullable', 'required_if:kind,drop,pay_in', 'integer'],
            'expense_type' => ['nullable', 'required_if:kind,expense', Rule::in(array_keys(CashMovement::EXPENSE_TYPES))],
            'employee_id' => ['nullable', 'required_if:kind,advance', 'integer'],
            'installments' => ['nullable', 'integer', 'min:1', 'max:'.AdvanceService::MAX_INSTALLMENTS],
            'custodian_id' => ['nullable', 'required_if:kind,custody', 'integer'],
            'party_id' => ['nullable', 'required_if:kind,supplier', 'integer'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], ['account_id.required_if' => __('اختر الحساب.'), 'expense_type.required_if' => __('اختر نوع المصروف.'), 'party_id.required_if' => __('اختر المورد.'),
            'employee_id.required_if' => __('اختر الموظف.'), 'custodian_id.required_if' => __('اختر الموظف المستلم للعهدة.')]);
        $register = CashRegister::with('openSession', 'cashAccount')->forUser($user)->findOrFail($data['cash_register_id']);
        if (! $register->openSession) {
            throw ValidationException::withMessages(['amount' => __('افتح الوردية أولًا.')]);
        }
        if (! $register->cash_account_id) {
            throw ValidationException::withMessages(['amount' => __('الصندوق غير مربوط بحساب نقدية — اضبطه من الإعدادات.')]);
        }
        $amount = round((float) $data['amount'], 2);
        $notes = trim((string) ($data['notes'] ?? '')) ?: null;

        if (in_array($data['kind'], ['expense', 'supplier'], true)) {
            $cash = FinancialAccount::find($register->cash_account_id);
            if ($amount - (float) $cash->balance > 0.004) {
                throw ValidationException::withMessages(['amount' => __('رصيد «:account» (:balance) غير كافٍ.', ['account' => $cash->name, 'balance' => number_format((float) $cash->balance, 2)])]);
            }
        }
        if ($data['kind'] === 'supplier') {
            // دفعة لمورد نقدًا من الدرج (TAS-4134): سند صرف مرقّم يخفّض مستحق المورد ويُوزَّع على أقدم فواتيره، وقيده على حساب الموردين
            $supplier = \App\Models\Party::where('establishment_id', $user->establishment_id)->where('is_supplier', true)->find($data['party_id'])
                ?? throw ValidationException::withMessages(['party_id' => __('اختر المورد.')]);
            $m = app(\App\Services\PartyVoucherService::class)->create($supplier, $register, 'out', ['method' => 'cash', 'amount' => $amount], $user,
                $notes ?? __('دفعة نقدية من درج :register', ['register' => $register->name]), 'pos');
            $label = __('دفعة للمورد :name', ['name' => $supplier->name]);
            $ref = $m->voucher_number;
            $over = null;
        } elseif ($data['kind'] === 'expense') {
            $cash = FinancialAccount::find($register->cash_account_id);
            $overruns = rescue(fn () => app(Budgets::class)->overruns($user->establishment_id, 'expense_'.$data['expense_type'],
                $register->branch_id, $register->department_id, $amount), [], true);
            if (collect($overruns)->contains('control', 'block')) {
                throw ValidationException::withMessages(['amount' => __('المصروف يتجاوز الموازنة المعتمدة والموازنة تمنع التجاوز — اطلب من المحاسب تسجيله.')]);
            }
            $over = $overruns ? max(array_column($overruns, 'over')) : null;
            $m = CashMovement::create([
                'establishment_id' => $user->establishment_id, 'branch_id' => $register->branch_id,
                'cash_register_id' => $register->id, 'register_session_id' => $register->openSession->id,
                'direction' => 'out', 'method' => 'cash', 'category' => 'expense', 'expense_type' => $data['expense_type'],
                'amount' => $amount, 'financial_account_id' => $register->cash_account_id,
                'description' => $notes ?? 'مصروف نثري من نقطة البيع', 'user_id' => $user->id,
                'budget_overrun' => $over, 'budget_override_by' => $over ? $user->id : null,
            ]);
            $label = __('مصروف :type من الدرج', ['type' => __(CashMovement::EXPENSE_TYPES[$data['expense_type']])]);
            $ref = null;
        } elseif ($data['kind'] === 'advance') {
            // سلفة: ذمة على الموظف تُخصم من راتبه بالأقساط، وتُصرف من درج هذه الوردية
            abort_unless($user->can('hr'), 403);
            $employee = Employee::where('establishment_id', $user->establishment_id)->whereIn('branch_id', $user->branchIds())->find($data['employee_id'])
                ?? throw ValidationException::withMessages(['employee_id' => __('اختر الموظف.')]);
            $advance = app(AdvanceService::class)->issue($employee, [
                'amount' => $amount, 'installments' => $data['installments'] ?? 1, 'financial_account_id' => $register->cash_account_id,
                'reason' => $notes ?? __('سلفة من درج :register', ['register' => $register->name]),
            ], $user);
            $label = __('سلفة لـ :name (:n قسط)', ['name' => $employee->name, 'n' => $advance->installments]);
            $ref = $advance->number;
            $over = null;
        } elseif ($data['kind'] === 'custody') {
            // عهدة: النقد ينتقل من الدرج إلى حساب عهدة الموظف، ويُسوّى بإرجاع الباقي (إيداع في الدرج) وتسجيل المصروفات من حسابه
            $custodian = self::custodians($user)->firstWhere('id', (int) $data['custodian_id'])
                ?? throw ValidationException::withMessages(['custodian_id' => __('اختر الموظف المستلم للعهدة.')]);
            $custody = OnlineOrderService::custodyAccount($custodian, (int) $register->branch_id);
            $t = $transfers->create([
                'cash_register_id' => $register->id, 'from_account_id' => $register->cash_account_id, 'to_account_id' => $custody->id, 'amount' => $amount,
                'reference' => 'عهدة '.$custodian->name,
                'notes' => trim('صرف عهدة من درج '.$register->name.' إلى '.$custodian->name.($notes ? ' — '.$notes : '')),
            ], $user);
            $label = __('عهدة لـ :name', ['name' => $custodian->name]);
            $ref = $t->number;
            $over = null;
        } else {
            $other = self::drawerAccounts($user->establishment_id, $register)->firstWhere('id', (int) $data['account_id'])
                ?? ($data['kind'] === 'pay_in' ? self::custodyAccounts($user->establishment_id)->firstWhere('id', (int) $data['account_id']) : null);
            if (! $other) {
                throw ValidationException::withMessages(['account_id' => __('اختر حسابًا آخر غير درج الصندوق.')]);
            }
            $drop = $data['kind'] === 'drop';
            $t = $transfers->create([
                'cash_register_id' => $register->id,
                'from_account_id' => $drop ? $register->cash_account_id : $other->id,
                'to_account_id' => $drop ? $other->id : $register->cash_account_id,
                'amount' => $amount,
                'notes' => trim(($drop ? 'سحب من درج ' : 'إيداع في درج ').$register->name.' (نقطة البيع)'.($notes ? ' — '.$notes : '')),
            ], $user);
            $label = __($drop ? 'سحب إلى :account' : 'إيداع من :account', ['account' => $other->name]);
            $ref = $t->number;
            $over = null;
        }
        $summary = app(RegisterSessionService::class)->summary($register->openSession);

        return response()->json([
            'message' => $label.' · '.number_format($amount, 2).($ref ? ' — '.__('سند :number', ['number' => $ref]) : ''),
            'expected_cash' => $summary['expected_cash'],
            'warning' => $over ? __('المصروف تجاوز موازنة الشهر بـ :amount ر.س.', ['amount' => number_format($over, 2)]) : null,
        ], 201);
    }

    /** من يستلم عهدة نقدية: مستخدمو المنشأة الفعّالون */
    private static function custodians(User $user)
    {
        return User::where('establishment_id', $user->establishment_id)->where('is_active', true)->orderBy('name')->get(['id', 'public_id', 'name', 'establishment_id']);
    }

    /** حسابات العهد التي عليها رصيد (تُسترد إلى الدرج) */
    private static function custodyAccounts(int $estId)
    {
        return FinancialAccount::where('establishment_id', $estId)->whereNotNull('custodian_id')->where('is_active', true)->where('balance', '>', 0)
            ->orderBy('name')->get(['id', 'name', 'type', 'balance']);
    }

    private static function drawerAccounts(int $estId, CashRegister $register)
    {
        $drawers = CashRegister::whereNotNull('cash_account_id')->pluck('cash_account_id')->flip();

        return FinancialAccount::where('establishment_id', $estId)->selectable()->forBranches([$register->branch_id])->where('is_active', true)->whereNull('custodian_id')
            ->where(fn ($q) => $q->whereNull('system_key')->orWhereNotIn('system_key', StorePayments::SYSTEM_ACCOUNTS)) // مدفوعات المتجر تُسوّى من المنصة (TAS-3003)
            ->when($register->cash_account_id, fn ($q, $id) => $q->whereKeyNot($id))->orderBy('name')->get(['id', 'name', 'type'])
            ->sortBy(fn ($a) => $a->type === 'cash' ? (isset($drawers[$a->id]) ? 3 : 0) : ($a->type === 'bank' ? 1 : 2))->values();
    }

    /** سجل رقابة: أحداث الحذف/المسح من الجهاز (دفعة، وتتكرر بأمان بنفس المعرّف لو الجهاز كان أوفلاين) */
    public function voids(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('sell'), 403);
        $data = $request->validate([
            'cash_register_id' => ['required', 'integer'],
            'events' => ['required', 'array', 'min:1', 'max:100'],
            'events.*.id' => ['required', 'string', 'max:40'],
            'events.*.action' => ['required', Rule::in(array_keys(PosVoid::ACTIONS))],
            'events.*.product_id' => ['nullable', 'integer'],
            'events.*.item' => ['nullable', 'string', 'max:200'],
            'events.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'events.*.amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'events.*.lines' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'events.*.reason' => ['nullable', 'string', 'max:200'],
            'events.*.at' => ['nullable', 'date'],
        ]);
        $user = $request->user();
        $register = CashRegister::with('openSession')->forUser($user)->findOrFail($data['cash_register_id']);
        $products = Product::where('establishment_id', $user->establishment_id)
            ->whereIn('id', collect($data['events'])->pluck('product_id')->filter())->pluck('id')->flip();
        $saved = 0;
        foreach ($data['events'] as $e) {
            // وقت الجهاز مقبول لو ما هو بالمستقبل ولا أقدم من يومين (أحداث الأوفلاين)
            $at = isset($e['at']) ? Carbon::parse($e['at'])->setTimezone(config('app.timezone')) : now();
            if ($at->isFuture() || $at->lt(now()->subDays(2))) {
                $at = now();
            }
            $row = PosVoid::firstOrCreate(['cash_register_id' => $register->id, 'client_id' => $e['id']], [
                'establishment_id' => $user->establishment_id,
                'register_session_id' => $register->openSession?->id,
                'user_id' => $user->id,
                'action' => $e['action'],
                'product_id' => isset($e['product_id'], $products[$e['product_id']]) ? $e['product_id'] : null,
                'item' => $e['item'] ?? null,
                'quantity' => $e['quantity'] ?? 0,
                'amount' => $e['amount'] ?? 0,
                'lines' => $e['lines'] ?? 0,
                'reason' => $e['reason'] ?? null,
                'occurred_at' => $at,
            ]);
            $saved += (int) $row->wasRecentlyCreated;
        }

        return response()->json(['saved' => $saved, 'ids' => collect($data['events'])->pluck('id')]);
    }

    public function approve(Request $request, PosApprovalService $approvals): JsonResponse
    {
        abort_unless($request->user()->can('sell'), 403);
        $data = $request->validate([
            'cash_register_id' => ['required', 'integer'],
            'pin' => ['required', 'digits_between:4,6'],
            'percent' => ['required', 'numeric', 'gt:0', 'max:100'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'reason' => ['nullable', 'string', 'max:200'],
        ], ['pin.digits_between' => __('الرمز من 4 إلى 6 أرقام.')]);
        $register = CashRegister::forUser($request->user())->findOrFail($data['cash_register_id']);
        $key = 'pos-approve:'.$request->user()->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['pin' => __('محاولات كثيرة — انتظر :seconds ثانية.', ['seconds' => RateLimiter::availableIn($key)])]);
        }
        try {
            [$approval, $token] = $approvals->authorize($register, $request->user(), $data['pin'], (float) $data['percent'], (float) ($data['amount'] ?? 0), $data['reason'] ?? null);
        } catch (ValidationException $e) {
            RateLimiter::hit($key, 60);
            throw $e;
        }
        RateLimiter::clear($key);

        return response()->json([
            'token' => $token,
            'approver' => $approval->approver->name,
            'percent' => (float) $approval->percent,
            'expires_at' => $approval->expires_at->toIso8601String(),
        ]);
    }

    /** طلب أونلاين بشكل طلب الموظف في الشاشة: البنود بسعرها المثبّت + رسوم التوصيل، والمحجوز له (يرجع متاح لما يتحمل) */
    public static function onlinePayload(OnlineOrder $o): array
    {
        $items = $o->saleItems();
        if ((float) $o->delivery_fee > 0) {
            $items[] = ['product_id' => OnlineOrderService::deliveryProduct($o->establishment_id)->id, 'unit_id' => null, 'quantity' => 1, 'price' => (float) $o->delivery_fee, 'discount' => 0];
        }

        return [
            'key' => 'w'.$o->id, 'id' => $o->id, 'number' => $o->number, 'party_id' => $o->party_id, 'items' => $items,
            'accept' => route('online-orders.invoice', $o), 'status' => $o->status, 'status_label' => OnlineOrder::STATUSES[$o->status], 'tone' => OnlineOrder::TONES[$o->status], 'customer' => $o->customer_name, 'total' => (float) $o->total, 'fulfilment' => $o->fulfilment,
            // بطاقة الطلب في نقطة البيع (يبقى طلبًا حتى التسليم)
            'fulfilment_label' => OnlineOrder::FULFILMENTS[$o->fulfilment] ?? $o->fulfilment, 'phone' => $o->customer_phone, 'paid' => $o->settledUpfront(), 'prepaid' => (StorePayments::invoicePayment($o) ? $o->prepaid() : 0) + (float) $o->balance_used + (float) $o->deposit_paid, 'items_count' => $o->items->count(),
            'lines' => $o->items->map(fn ($i) => ['name' => $i->name, 'quantity' => (float) $i->quantity, 'total' => round((float) $i->price * (float) $i->quantity - (float) $i->discount, 2)])->all(),
            'delivery_fee' => (float) $o->delivery_fee,
            'awaits_shipment' => $o->awaitsShipment(), // طلب شركة الشحن قبل التسليم (BUG-4955): لا فاتورة ولا تحصيل بعد
            'show_url' => route('online-orders.show', $o), 'action_url' => route('online-orders.action', [$o, '__A__']),
            'hold' => in_array($o->status, OnlineOrder::HOLDING, true) ? $o->items->groupBy('product_id')->map(fn ($g) => round($g->sum(fn ($i) => (float) $i->quantity * (float) $i->unit_factor), 3))->all() : (object) [],
        ];
    }

    /** فحص الاتصال لنقطة البيع: يرجّع رمز CSRF الحالي (لو انتهت الصفحة المخزّنة) ووقت الخادم */
    /** فحص السعر: توفر الصنف في كل مواقع المنشأة (عشان الكاشير يوجّه العميل لفرع ثاني) */
    /**
     * إضافة صنف جديد من نقطة البيع (البحث ما لقاه): ينشأ بنفس الإضافة السريعة للأصناف،
     * والكمية المتوفرة (اختياري) تنضاف تعبئة يدوية في موقع الصندوق عشان يتباع على طول.
     * يرجع الصنف بنفس شكل أصناف الشاشة.
     */
    public function quickProduct(Request $request, CashRegister $register, StockService $stock): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('stock'), 403, __('إضافة الأصناف تحتاج صلاحية المخزون.'));
        abort_unless($user->branchIds()->contains($register->branch_id), 404);
        $request->validate(['opening_qty' => ['nullable', 'numeric', 'min:0', 'max:1000000']], [], ['opening_qty' => __('الكمية المتوفرة')]);
        $res = app(ProductController::class)->quick($request);
        $product = Product::findOrFail($res->getData(true)['product']['id']);
        $qty = round((float) $request->input('opening_qty'), 3);
        if ($qty > 0 && $product->isStocked()) {
            DB::transaction(fn () => $stock->move((int) $register->location_id, $product, $qty, 'manual_fill', null, $user, (float) $product->cost));
        }

        return response()->json(['product' => $this->posRow($product, $register, $qty)], 201);
    }

    /** صنف من مكتبة المنتجات (TAS-2978): يُنشأ في حساب التاجر بسعره المقترح ويُعاد بشكل أصناف الشاشة */
    public function libraryProduct(Request $request, CashRegister $register, ProductLibraryItem $item, ProductLibrary $library): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('stock'), 403, __('إضافة الأصناف تحتاج صلاحية المخزون.'));
        abort_unless($user->branchIds()->contains($register->branch_id), 404);
        $data = $request->validate(['price' => ['nullable', 'numeric', 'min:0', 'max:9999999']], [], ['price' => __('السعر')]);
        $product = $library->adopt($user->establishment, $item, isset($data['price']) ? (float) $data['price'] : null);

        return response()->json(['product' => $this->posRow($product, $register, (float) DB::table('stock_levels')->where('product_id', $product->id)->where('location_id', $register->location_id)->value('quantity'))], 201);
    }

    /** صنف جديد بشكل أصناف الشاشة (بلا وحدات ولا متغيرات) */
    private function posRow(Product $product, CashRegister $register, float $qty): array
    {
        $product->load('barcodes');
        $est = $product->establishment ?? request()->user()->establishment;

        return [
            'id' => $product->id, 'name' => $product->name, 'sku' => $product->sku, 'img' => $product->imageUrl(), 'price' => $product->salePrice(null, (int) $register->branch_id),
            'unit' => __(Product::unitLabel($product->unit)), 'min' => null, 'parent_id' => null, 'group' => null, 'variant' => null, 'vsort' => 0, 'units' => [],
            'vat' => Tax::forSale($product, $est)['vat_rate'], 'tfx' => TouristSales::excluded($product), 'category' => $product->category?->name, 'category_id' => $product->category_id,
            'stocked' => $product->isStocked(), 'stock' => $product->isStocked() ? $qty : 0, 'bundle' => null, 'reserved' => 0,
            'weighed' => false, 'plu' => null, 'track' => false, 'sn' => [], 'warranty' => null,
            'barcodes' => $product->barcodes->map(fn ($b) => ['code' => $b->barcode, 'qty' => (float) $b->quantity, 'price' => $b->price ? (float) $b->price : null])->values(),
        ];
    }

    public function availability(Request $request, Product $product): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('sell') && $product->establishment_id === $user->establishment_id, 404);

        $levels = DB::table('stock_levels')->where('product_id', $product->id)->pluck('quantity', 'location_id');
        $rows = Location::with('branch:id,public_id,name')->where('is_active', true)
            ->whereHas('branch', fn ($b) => $b->where('establishment_id', $user->establishment_id))
            ->orderBy('branch_id')->orderBy('id')->get()
            ->map(function ($l) use ($levels, $product) {
                $qty = (float) ($levels[$l->id] ?? 0);
                $held = (float) (Reservations::reserved($l->id, [$product->id])[$product->id] ?? 0);

                return ['location_id' => $l->id, 'branch' => $l->branch?->name, 'location' => $l->name, 'type' => Location::TYPES[$l->type] ?? null,
                    'quantity' => round($qty, 3), 'reserved' => round($held, 3), 'available' => round($qty - $held, 3)];
            })->filter(fn ($r) => $r['quantity'] != 0 || $r['reserved'] != 0)->values();

        return response()->json(['product_id' => $product->id, 'locations' => $rows, 'total' => round($rows->sum('available'), 3)])
            ->header('Cache-Control', 'no-store');
    }

    /** أرقام الفواتير المحجوزة لهذا الجهاز (BUG-5335): يطبع بها الفاتورة الضريبية المبسطة إن انقطع الاتصال */
    public function offlineNumbers(Request $request, CashRegister $register): JsonResponse
    {
        abort_unless($request->user()->can('sell'), 403);
        $register = CashRegister::forUser($request->user())->findOrFail($register->id);
        $device = $request->validate(['device' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{8,40}$/']])['device'];

        return response()->json(['numbers' => OfflineNumbers::pool($register, $device)])->header('Cache-Control', 'no-store');
    }

    public function ping(Request $request): JsonResponse
    {
        $user = $request->user();
        // طلبات المتجر الإلكتروني المفتوحة لفرع الصندوق (الشاشة تنبّه على الجديد بدون إعادة تحميل)
        $register = $request->integer('register') && $user->can('sell') ? CashRegister::forUser($user)->find($request->integer('register')) : null;

        return response()->json(['ok' => true, 'csrf' => csrf_token(), 'time' => now()->toIso8601String(), 'build' => self::build()] + ($register ? ['online' => self::onlineFor($register), 'orders' => PosOrderController::forRegister($register, $user)] : []))
            ->header('Cache-Control', 'no-store');
    }

    /**
     * نسخة الواجهة المنشورة (TAS-3278): تتغير مع كل نشر (ملفات Vite أو صفحة نقطة البيع)، فتعرف الصفحة المفتوحة منذ ما قبل النشر
     * أنها قديمة وتُحدّث نفسها وهي خاملة، فيصل الإصلاح إلى الكاشير دون أن يُطلب منه تحديث الصفحة.
     */
    public static function build(): string
    {
        return substr(md5((string) @md5_file(public_path('build/manifest.json')).'|'.@filemtime(resource_path('views/pos.blade.php'))), 0, 12);
    }

    /** طلبات المتجر المفتوحة لفرع الصندوق: الجاهز أولًا ثم مع المندوب ثم قيد التجهيز ثم الجديد */
    public static function onlineFor(CashRegister $register): Collection
    {
        return OnlineOrder::with('items')->where('branch_id', $register->branch_id)->whereNull('invoice_id')
            ->whereIn('status', ['new', ...OnlineOrder::HOLDING])->orderByRaw("CASE status WHEN 'ready' THEN 0 WHEN 'out_for_delivery' THEN 1 WHEN 'accepted' THEN 2 ELSE 3 END")->oldest()->get()
            ->map(fn ($o) => self::onlinePayload($o))->values();
    }

    private function byUuid(int $establishmentId, string $uuid): ?Invoice
    {
        return $uuid === '' ? null : Invoice::where('establishment_id', $establishmentId)->where('client_uuid', $uuid)->first();
    }

    /** رسالة الفاتورة للعميل: اسم البراند (أو المنشأة) والفرع، ورقم الفاتورة ومبلغها */
    /**
     * فواتير نقطة البيع (TAS-2892): آخر فاتورة على الصندوق، والقائمة حسب النطاق — الوردية الحالية (الافتراضي)،
     * أو اليوم في الفرع، أو الصندوق كله — مع البحث برقم الفاتورة أو اسم العميل أو جواله. إعادة الطباعة بعلامة «نسخة».
     */
    public function invoices(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('sell'), 403);
        $data = $request->validate([
            'register' => ['required', 'integer'],
            'scope' => ['nullable', Rule::in(['shift', 'today', 'register'])],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);
        $register = CashRegister::with('openSession')->forUser($user)->findOrFail($data['register']);
        $scope = $data['scope'] ?? 'shift';
        $base = fn () => Invoice::query()->with('party:id,name,phone', 'cashRegister:id,name')
            ->where('establishment_id', $user->establishment_id)->where('branch_id', $register->branch_id)->whereIn('kind', Invoice::SALES_KINDS);

        $query = $base();
        match ($scope) {
            'shift' => $register->openSession ? $query->where('register_session_id', $register->openSession->id) : $query->whereRaw('1 = 0'),
            'today' => $query->where('created_at', '>=', BusinessDay::start(BusinessDay::hour($user->establishment))),
            default => $query->where('cash_register_id', $register->id),
        };
        if ($q = trim((string) ($data['q'] ?? ''))) {
            $digits = preg_replace('/\D/', '', $q);
            $query->where(fn ($w) => $w->where('number', 'like', "%$q%")
                ->orWhereHas('party', fn ($p) => $p->where('name', 'like', "%$q%")->when(strlen($digits) >= 3, fn ($p) => $p->orWhere('phone', 'like', "%$digits%"))));
        }
        $per = 25;
        $page = (int) ($data['page'] ?? 1);
        $rows = $query->orderByDesc('id')->skip(($page - 1) * $per)->take($per + 1)->get();
        $last = $base()->where('cash_register_id', $register->id)->where('kind', 'sale')->latest('id')->first();
        $canReturn = $user->can('return');

        return response()->json([
            'last' => $last ? $this->invoiceRow($last, $canReturn) : null,
            'items' => $rows->take($per)->map(fn ($i) => $this->invoiceRow($i, $canReturn))->values(),
            'more' => $rows->count() > $per,
            'page' => $page,
        ]);
    }

    private function invoiceRow(Invoice $i, bool $canReturn): array
    {
        $tz = config('app.display_timezone');
        $at = ($i->issued_at ?? $i->created_at)->timezone($tz);
        $phone = preg_replace('/\D/', '', (string) $i->party?->phone);

        return [
            'id' => $i->id,
            'key' => $i->public_id, // روابط الطباعة على جهاز الكاشير (TAS-3284)
            'number' => $i->number,
            'kind' => $i->kind,
            'status' => $i->status,
            'date' => $at->format('Y-m-d'),
            'time' => $at->format('H:i'),
            'today' => $at->isToday(),
            'party' => $i->party?->name,
            'phone' => $i->party?->phone,
            'register' => $i->cashRegister?->name,
            'total' => round((float) $i->total, 2),
            'reprints' => count($i->meta['reprints'] ?? []),
            'show_url' => route('invoices.show', $i),
            'free_url' => $i->kind === 'sale' && $i->status === 'issued' ? route('invoices.free-items', $i) : null, // الإضافة المجانية بعد الإصدار (TAS-3965)
            'print_url' => route('invoices.print', [$i, 'copy' => 'reprint', 'autoprint' => 1]), // مقاس طابعة الصندوق
            // المعاينة بمقاس طابعة الصندوق بلا طباعة تلقائية، ومنها يختار الكاشير المقاس (TAS-3608)
            'preview_url' => route('invoices.print', [$i, 'copy' => 'reprint', 'log' => 'print']), // تُسجَّل عند «طباعة» في المعاينة لا بفتحها
            'thermal_url' => route('invoices.print', [$i, 'format' => 'thermal', 'copy' => 'reprint', 'autoprint' => 1]),
            'a4_url' => route('invoices.print', [$i, 'format' => 'a4', 'copy' => 'reprint']),
            'wa' => ['phone' => $phone ? preg_replace('/^0/', '966', $phone) : '', 'text' => self::shareText($i)],
            'can_return' => $canReturn && $i->kind === 'sale' && $i->status === 'issued',
        ];
    }

    /** متغيرات نص المشاركة الذي يكتبه التاجر (TAS-3280) */
    public const SHARE_VARIABLES = ['{name}', '{store}', '{number}', '{total}'];

    public static function shareText(Invoice $invoice): string
    {
        $est = $invoice->establishment;
        $store = trim(($est?->brand_name ?: $est?->name).($invoice->branch?->name ? ' – '.$invoice->branch->name : ''));
        $name = $invoice->party?->name;
        $custom = trim((string) ($est?->settings['invoice']['share_text'] ?? ''));
        if ($custom !== '') {
            // السطر الذي فيه اسم العميل يُحذف حين لا عميل للفاتورة
            $lines = array_filter(preg_split('/\R/u', $custom), fn ($l) => $name || ! str_contains($l, '{name}'));

            return trim(strtr(implode("\n", $lines), ['{name}' => (string) $name, '{store}' => $store, '{number}' => (string) $invoice->number,
                '{total}' => number_format((float) $invoice->total, 2).' '.Currency::text($est?->currency)]));
        }

        return implode("\n", array_filter([
            $name ? __('مرحبًا :name،', ['name' => $name]) : null,
            __('شكرًا لتسوقك من :store.', ['store' => $store]),
            __('مرفق فاتورتك رقم :number بمبلغ :amount :cur.', ['cur' => Currency::text($est?->currency), 'number' => $invoice->number, 'amount' => number_format((float) $invoice->total, 2)]),
        ]));
    }

    /**
     * طباعة الملصقات تلقائيًا بعد البيع (TAS-3948): للبيع المباشر، ولطلب المطعم الذي أُرسل للمطبخ في الدفع نفسه.
     * دفع طلب أُرسل من قبل لا يطبعها مرة ثانية (طُبعت مع إرساله).
     */
    private static function labelsAuto(Invoice $invoice, array $tickets): ?string
    {
        $est = \App\Models\Establishment::find($invoice->establishment_id);
        if (! \App\Support\OrderLabels::on($est) || ! \App\Support\OrderLabels::settings($est)['pos_auto']) {
            return null;
        }
        if (! empty($invoice->meta['restaurant']) && ! $tickets) { // دفع طلب مطعم (كله أو جزء منه) أُرسل للمطبخ من قبل
            return null;
        }

        return route('order-labels.invoice', [$invoice, 'autoprint' => 1]);
    }

    public static function invoicePayload(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'total' => (float) $invoice->total,
            'change_due' => (float) $invoice->change_due,
            // طلب المطعم الذي أغلقته الفاتورة: رقمه اليومي للنداء ونوعه وطاولته (TAS-3624)
            'restaurant' => $invoice->meta['restaurant'] ?? null,
            // ملصقات الطلب (TAS-3948): ملصق لكل كوب وعلبة في الفاتورة متى فعّلها التاجر
            'labels_url' => \App\Support\OrderLabels::on($invoice->establishment_id) ? route('order-labels.invoice', $invoice) : null,
            'show_url' => route('invoices.show', $invoice),
            'print_url' => route('invoices.print', [$invoice, 'autoprint' => 1]),
            'a4_url' => route('invoices.print', [$invoice, 'format' => 'a4', 'autoprint' => 1]),
            'pdf_url' => route('invoices.pdf', $invoice),
            'release_slips' => ReleaseSlips::links($invoice), // أوراق الفسح للأسطر المصروفة من مستودع أو فرع آخر
            // قسيمة المنتجات الرقمية (TAS-2775): الرموز والتراخيص وQR التحميل، حرارية منفصلة
            'digital_url' => ($n = DigitalDelivery::where('invoice_id', $invoice->id)->count()) ? route('invoices.digital', $invoice) : null,
            'digital_count' => $n,
            'accounting_url' => ! empty($invoice->establishment->settings['invoice']['accounting_copy']) ? route('invoices.print', [$invoice, 'copy' => 'accounting']) : null,
            // سند استلام العميل حين يتطلبه الإعداد (TAS-2757): شاشة التوقيع وطباعته
            'receipt' => ($r = DeliveryReceipt::where('invoice_id', $invoice->id)->first(['id', 'number'])) ? [
                'number' => $r->number, 'sign_url' => route('invoices.receipt.sign', $invoice), 'print_url' => route('invoices.receipt', [$invoice, 'autoprint' => 1]),
            ] : null,
            'public_url' => StoreDomain::route('invoices.public', $invoice->public_token),
            // واتساب من نافذة «تم الإصدار»: الجوال من العميل أو يكتبه الكاشير
            'phone' => $invoice->party?->phone,
            // نص الرسالة باسم البراند والفرع (وآخر سطر رابط PDF احتياطًا لنسخه)، والملف نفسه يُرفق من الجهاز
            'share_text' => self::shareText($invoice)."\n".StoreDomain::route('invoices.public.pdf', $invoice->public_token),
            // ملف PDF يشاركه الجهاز مباشرة (navigator.share)، أو يُنزَّل ليُرفق في محادثة واتساب
            'share_pdf_url' => route('invoices.pdf', [$invoice, 'format' => 'a4']),
            'download_pdf_url' => route('invoices.pdf', [$invoice, 'format' => 'a4', 'download' => 1]),
            'public_qr' => Barcode::qrDataUri(StoreDomain::route('invoices.public', $invoice->public_token), 240), // لشاشة العميل
            'points_earned' => (int) LoyaltyTransaction::where('invoice_id', $invoice->id)->where('type', 'earn')->sum('points'),
            'points_balance' => $invoice->party_id ? (int) Party::whereKey($invoice->party_id)->value('loyalty_points') : null,
            'cashback_earned' => round((float) CashbackTransaction::where('invoice_id', $invoice->id)->where('type', 'earn')->sum('amount'), 2),
            'cashback_balance' => $invoice->party_id ? round((float) Party::whereKey($invoice->party_id)->value('cashback_balance'), 2) : null,
            // مكافآت هدف الشراء التي استحقها العميل بهذه الفاتورة
            'goal_rewards' => ($rw = CustomerGoalReward::with('giftCard:id,public_id,code,public_token')->where('invoice_id', $invoice->id)->get())->isEmpty() ? collect() : $rw
                ->map(function ($r) use ($invoice) {
                    $stamp = (collect(CustomerGoals::all(Establishment::find($invoice->establishment_id)))->firstWhere('key', $r->goal_key)['metric'] ?? 'spend') !== 'spend';

                    if ($r->reward_type === 'item') {
                        return __($stamp ? '🎉 اكتملت بطاقة الأختام: :r (يُستبدل في زيارة قادمة أو الآن)' : '🎉 بلغ العميل هدف الشراء: :r (يُستبدل في زيارة قادمة أو الآن)', ['r' => CustomerGoals::itemLabel($r->product_id, (float) $r->quantity)]);
                    }

                    return $r->reward_type === 'voucher'
                        ? __($stamp ? '🎉 اكتملت بطاقة الأختام: قسيمة :x ر.س (:code)' : '🎉 بلغ العميل هدف الشراء: قسيمة :x ر.س (:code)', ['x' => number_format((float) $r->amount, 2), 'code' => $r->giftCard?->code])
                        : __($stamp ? '🎉 اكتملت بطاقة الأختام: :x نقطة' : '🎉 بلغ العميل هدف الشراء: :x نقطة', ['x' => number_format($r->points)]);
                })->values(),
        ];
    }

    /** تقدّم العميل المختار نحو هدف الشراء (نقطة البيع تعرضه وترسله لشاشة العميل) */
    public function goal(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('sell'), 403);
        $party = Party::where('establishment_id', $user->establishment_id)->findOrFail($request->integer('party'));

        // ومكافآت «صنف مجاني» المعلّقة يضيفها الكاشير سطرًا مجانيًا (TAS-3407)
        return response()->json(['goal' => CustomerGoals::progress($party, $user->establishment), 'free_items' => CustomerGoals::pendingItems($party)]);
    }

    /** تعديل السعر للمدير والمالك فقط، إلا الصنف بلا سعر (صفر) فيكتب الكاشير سعره */
    private static function withoutOverrides(Request $request, array $data): array
    {
        if (! $request->user()->can('price-override')) {
            unset($data['price_list_id']); // اختيار القائمة يدويًا مثل تعديل السعر؛ قائمة العميل تنطبق تلقائيًا
            $open = Product::where('establishment_id', $request->user()->establishment_id)->whereIn('id', array_column($data['items'], 'product_id'))->where('price', '<=', 0)->pluck('id')->all();
            $data['items'] = array_map(fn ($i) => in_array((int) $i['product_id'], $open, true) ? $i : array_diff_key($i, ['price' => 1]), $data['items']);
        }

        return $data;
    }

    /**
     * فحص السلة قبل الدفع (TAS-3219): الأسطر التي سعرها بعد الخصم أقل من تكلفتها، بتسعير البيع نفسه، لتعلّمها نقطة البيع
     * وتنبّه أو تمنع قبل نافذة الدفع. خطأ في السلة (صنف موقوف، استدعاء…) يظهر عند الدفع كما هو، فلا يُرد هنا.
     */
    public function belowCost(Request $request, SaleService $sales): JsonResponse
    {
        abort_unless($request->user()->can('sell'), 403);
        $keys = ['cash_register_id', 'party_id', 'price_list_id', 'promo_code', 'tourist'];
        $rules = array_filter(self::saleRules(), fn ($k) => str_starts_with($k, 'items') || in_array(strtok($k, '.'), $keys, true), ARRAY_FILTER_USE_KEY);
        $data = self::withoutOverrides($request, $request->validate($rules));
        $register = CashRegister::forUser($request->user())->findOrFail($data['cash_register_id']);
        try {
            return response()->json($sales->belowCostPreview($register, $data, $request->user()));
        } catch (ValidationException) {
            return response()->json(['mode' => BelowCost::mode($register->branch->establishment), 'blocked' => false, 'lines' => []]);
        }
    }

    public static function saleRules(): array
    {
        return [
            'cash_register_id' => ['required', 'integer'],
            'client_uuid' => ['nullable', 'uuid'],
            'approval_token' => ['nullable', 'string', 'size:40'],
            'below_cost_ok' => ['sometimes', 'boolean'], // تأكيد الكاشير للبيع بأقل من التكلفة حين يكون الإعداد «تنبيه» (TAS-3045)
            // بيع بدون اتصال: يُقبل خلال 72 ساعة (زاتكا تطلب الإبلاغ خلال 24 ساعة من المزامنة)
            'offline_at' => ['nullable', 'date', 'after:-72 hours', 'before:+5 minutes'],
            'expected_total' => ['nullable', 'numeric', 'min:0'],
            'offline_number' => ['nullable', 'string', 'max:60'], // رقم محجوز للجهاز: المطبوع دون اتصال، أو أول رقم عنده في البيع المتصل (BUG-5335)
            'party_id' => ['nullable', 'integer'],
            'price_list_id' => ['nullable', 'integer'],
            'promo_code' => ['nullable', 'string', 'max:40'],
            'type' => ['nullable', Rule::in(['simplified', 'standard'])],
            'buyer_name' => ['nullable', 'string', 'max:255'],
            'buyer_vat_number' => ['nullable', 'digits:15'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.location_id' => ['nullable', 'integer'],
            'items.*.fulfilment' => ['nullable', Rule::in(array_keys(Product::FULFILMENTS))],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
            // عنوان التوصيل ومنفذه حين في الفاتورة سطر توصيل (TAS-2911، PosDelivery)
            'delivery' => ['nullable', 'array'],
            'delivery.address_id' => ['nullable', 'string', 'max:24'],
            'delivery.channel' => ['nullable', Rule::in(array_keys(PosDelivery::CHANNELS))],
            'delivery.driver_id' => ['nullable', 'integer', 'required_if:delivery.channel,driver'],
            'delivery.carrier_id' => ['nullable', 'integer', 'required_if:delivery.channel,carrier'],
            'delivery.fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'delivery.notes' => ['nullable', 'string', 'max:300'],
            'items.*.price' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'items.*.serial_number' => ['nullable', 'string', 'max:100'],
            'items.*.serials' => ['nullable', 'array', 'max:1000'],
            'items.*.serials.*' => ['string', 'max:60'],
            'items.*.modifiers' => ['nullable', 'array', 'max:100'],
            'items.*.modifiers.*' => ['integer'],
            'items.*.goal_reward_id' => ['nullable', 'integer'], // استبدال مكافأة «صنف مجاني» (TAS-3407، CustomerGoals::claim)
            // الإضافة المجانية من الخامات (TAS-3965): line = رقم السطر في items، وبلا سطر = على الفاتورة كلها
            'free' => ['nullable', 'array', 'max:50'],
            'free.*.product_id' => ['required', 'integer'],
            'free.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'free.*.line' => ['nullable', 'integer', 'min:0', 'max:299'],
            'payments' => ['required', 'array', 'min:1', 'max:10'],
            'payments.*.method' => ['required', Rule::in([...SaleService::METHODS, 'link'])],
            'payments.*.amount' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'payments.*.payment_terminal_id' => ['nullable', 'integer'],
            'payments.*.terminal_transaction' => ['nullable', 'uuid'],
            'payments.*.financial_account_id' => ['nullable', 'integer'],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
            'payments.*.due_date' => ['nullable', 'date_format:Y-m-d'],
            // حقول الطريقة ومرفقاتها المرفوعة مسبقًا (PaymentMethods)
            'payments.*.details' => ['nullable', 'array:'.implode(',', array_keys(PaymentMethods::FIELDS))],
            'payments.*.details.*' => ['nullable', 'string', 'max:100'],
            'payments.*.attachments' => ['nullable', 'array:'.implode(',', array_keys(PaymentMethods::ATTACHMENTS))],
            'payments.*.attachments.*' => ['nullable', 'string', 'max:24'],
            'payments.*.gift_card' => ['nullable', 'string', 'max:40', 'required_if:payments.*.method,gift_card'],
            'payments.*.gift_card_pin' => ['nullable', 'string', 'max:8'],
            // رابط دفع (TAS-3003): الطرق المسموحة للعميل وجواله، والفاتورة على حسابه حتى يدفع
            'pay_link' => ['nullable', 'array:methods,phone,via,minutes'],
            // مسودة «لم يتم الدفع» يكملها الكاشير (TAS-3279)، وسلة نقطة البيع تُحفظ مع رابط الدفع لتُستعاد كما هي
            'draft_id' => ['nullable', 'integer'],
            'pos_state' => ['nullable', 'array'],
            'pay_link.minutes' => ['nullable', 'integer', Rule::in(LfeenPay::MINUTES)], // صلاحية يختارها الكاشير (TAS-3097)
            'pay_link.via' => ['nullable', Rule::in(LfeenPay::SENDS)], // وسيلة الإرسال (TAS-3016)
            'pay_link.methods' => ['required_with:pay_link', 'array', 'min:1', 'max:5'],
            'pay_link.methods.*' => ['string', Rule::in([...PosPayLinks::METHODS, PosPayLinks::CARDS])],
            'pay_link.phone' => ['nullable', 'string', 'max:30'],
            // فاتورة سائح: بياناته من جوازه (TouristSales::buyer يتحقق منها)
            'tourist' => ['nullable', 'array:name,passport,nationality'],
            'tourist.name' => ['nullable', 'string', 'max:120'],
            'tourist.passport' => ['nullable', 'string', 'max:30'],
            'tourist.nationality' => ['nullable', 'string', 'size:2'],
            // وضع المطعم: الطلب المفتوح (أو طلب جديد سفري/توصيل يُدفع مباشرة) وسطوره بملاحظات المطبخ
            'prescription' => ['nullable', 'array:number,doctor'],
            'prescription.number' => ['nullable', 'string', 'max:40'],
            'prescription.doctor' => ['nullable', 'string', 'max:120'],
            'preorder_id' => ['nullable', 'integer'], // استلام طلب مسبق وصل (TAS-3661)
            'restaurant' => ['nullable', 'array'],
            'restaurant.order_id' => ['nullable', 'integer'],
            'restaurant.revision' => ['nullable', 'integer'],
            'restaurant.split' => ['nullable', 'boolean'],
            'restaurant.service' => ['required_with:restaurant', Rule::in(array_keys(RestaurantOrder::SERVICES))],
            'restaurant.table_id' => ['nullable', 'integer'],
            'restaurant.seat_type' => ['nullable', 'string', 'max:8'], 'restaurant.seat_label' => ['nullable', 'string', 'max:50'],
            'restaurant.guests' => ['nullable', 'integer', 'min:1', 'max:500'],
            'restaurant.delivery' => ['nullable', 'array'],
            'restaurant.delivery.name' => ['nullable', 'string', 'max:120'],
            'restaurant.delivery.phone' => ['nullable', 'string', 'max:30'],
            'restaurant.delivery.address' => ['nullable', 'string', 'max:300'],
            'restaurant.delivery.landmark' => ['nullable', 'string', 'max:150'],
            'restaurant.delivery.lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:restaurant.delivery.lng'],
            'restaurant.delivery.lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:restaurant.delivery.lat'],
            'restaurant.delivery.time' => ['nullable', 'date_format:H:i'],
            'restaurant.items' => ['nullable', 'array', 'max:300'],
            'restaurant.items.*.product_id' => ['required', 'integer'],
            'restaurant.items.*.unit_id' => ['nullable', 'integer'],
            'restaurant.items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'restaurant.items.*.note' => ['nullable', 'string', 'max:120'],
            'restaurant.items.*.modifiers' => ['nullable', 'array', 'max:100'],
            'restaurant.items.*.modifiers.*' => ['integer'],
            'restaurant.items.*.free' => ['nullable', 'array', 'max:20'],
            'restaurant.items.*.free.*.product_id' => ['required', 'integer'],
            'restaurant.items.*.free.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
        ];
    }
}
