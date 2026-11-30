<?php

namespace App\Http\Controllers;

use App\Models\AccountTransfer;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Cheque;
use App\Models\FinancialAccount;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\OnlineStoreZone;
use App\Models\PaymentTerminal;
use App\Models\Product;
use App\Models\StockAlert;
use App\Models\User;
use App\Services\OnlineOrderService;
use App\Services\StockAlerts;
use App\Shipping\Carrier;
use App\Support\Barcode;
use App\Support\ProductImage;
use App\Support\StoreDomain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** لوحة طلبات المتجر الإلكتروني للفرع: قبول ← تجهيز ← توصيل، والتسليم يصير فاتورة من نقطة البيع */
class OnlineOrderController extends Controller
{
    /** تبويبات اللوحة: active = كل المفتوح */
    public const TABS = ['active' => 'المفتوحة', 'new' => 'جديدة', 'accepted' => 'قيد التجهيز', 'ready' => 'جاهزة', 'out_for_delivery' => 'مع المندوب', 'completed' => 'مكتملة', 'cancelled' => 'ملغاة'];

    public function __construct(private readonly OnlineOrderService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? $request->query('tab') : 'active';
        $scoped = OnlineOrder::where('establishment_id', $user->establishment_id)->whereIn('branch_id', $user->branchIds())->whereNotIn('status', OnlineOrder::UNPAID)
            ->when($request->integer('store'), fn ($q, $v) => $q->where('online_store_id', $v))
            ->when(trim((string) $request->query('q')), fn ($q, $v) => $q->where(fn ($w) => $w->where('number', 'like', "%{$v}%")->orWhere('customer_phone', 'like', '%'.(OnlineOrderService::phone($v) ?? $v).'%')->orWhere('customer_name', 'like', "%{$v}%")));
        $counts = (clone $scoped)->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');
        $counts['active'] = $counts->only(['new', ...OnlineOrder::HOLDING])->sum();
        $today = now(config('app.display_timezone'))->startOfDay()->tz(config('app.timezone'));

        return view('online-orders.index', [
            'tab' => $tab,
            'counts' => $counts,
            'orders' => (clone $scoped)->with('store:id,public_id,name', 'driver:id,public_id,name', 'items:id,online_order_id,name,quantity,unit_name', 'invoice:id,public_id,number')
                ->when($tab === 'active', fn ($q) => $q->whereIn('status', ['new', ...OnlineOrder::HOLDING]), fn ($q) => $q->where('status', $tab))
                ->orderByRaw("CASE status WHEN 'new' THEN 0 WHEN 'accepted' THEN 1 WHEN 'ready' THEN 2 WHEN 'out_for_delivery' THEN 3 ELSE 4 END")
                ->when(in_array($tab, ['completed', 'cancelled'], true), fn ($q) => $q->latest('updated_at'), fn ($q) => $q->oldest())
                ->paginate(30)->withQueryString(),
            'stores' => OnlineStore::where('establishment_id', $user->establishment_id)->whereIn('branch_id', $user->branchIds())->get(),
            'today' => [
                'count' => (clone $scoped)->where('created_at', '>=', $today)->where('status', '!=', 'cancelled')->count(),
                'sales' => (float) (clone $scoped)->where('completed_at', '>=', $today)->where('status', 'completed')->sum('total'),
            ],
        ]);
    }

    public function show(Request $request, OnlineOrder $order): View
    {
        $this->authorizeOrder($request, $order);
        $order->load('items.product:id,public_id,sku', 'carrier', 'store', 'branch', 'location', 'party', 'invoice', 'processor:id,public_id,name', 'driver:id,public_id,name,phone', 'settlement:id,public_id,number');

        return view('online-orders.show', [
            'order' => $order,
            'drivers' => $order->fulfilment === 'delivery' && ! $order->shipping_carrier_id ? OnlineOrderService::drivers($order->establishment_id, (int) $order->branch_id) : collect(),
            'terminals' => PaymentTerminal::where('branch_id', $order->branch_id)->where('is_active', true)->where('integration', '!=', 'integrated')->get(['id', 'public_id', 'name', 'terminal_id']),
            'registers' => CashRegister::where('branch_id', $order->branch_id)->where('is_active', true)->whereHas('openSession')->get(['id', 'public_id', 'name']),
            'trackQr' => Barcode::qrDataUri(StoreDomain::route('store.track', $order->public_token), 140),
            'sources' => $this->service->sourceOptions($order),
        ]);
    }

    /** ملصق الشحنة: ملف الشركة (PDF أو رابطها)، وإلا ملصق من النظام برقم البوليصة وباركودها */
    public function label(Request $request, OnlineOrder $order): Response|RedirectResponse|View
    {
        $this->authorizeOrder($request, $order);
        abort_unless($order->awb, 404);
        if ($order->label_path && str_starts_with($order->label_path, 'https://')) {
            return redirect()->away($order->label_path);
        }
        if ($order->label_path && Storage::disk('local')->exists($order->label_path)) {
            return response(Storage::disk('local')->get($order->label_path), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$order->awb.'.pdf"']);
        }
        $order->load('branch.establishment', 'store', 'items');

        return view('online-orders.shipping-label', ['order' => $order]);
    }

    public function action(Request $request, OnlineOrder $order, string $action): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $user = $request->user();
        match ($action) {
            'accept' => $this->service->accept($order, $user),
            'ready' => $this->service->ready($order, $user),
            'dispatch' => $this->service->dispatch($order, $user, $request->validate(['driver_id' => ['nullable', 'integer']])['driver_id'] ?? null),
            'assign' => $this->service->assign($order, $user, (int) $request->validate(['driver_id' => ['required', 'integer']])['driver_id']),
            'deliver' => $this->service->deliver($order, $user, ...array_values($request->validate(['method' => ['required', 'in:cash,card'], 'payment_terminal_id' => ['nullable', 'integer', 'required_if:method,card']]) + ['payment_terminal_id' => null])),
            'cancel' => $this->service->cancel($order, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'], $user),
            'relocate' => $this->service->relocate($order, $user, (int) $request->validate(['location_id' => ['required', 'integer']])['location_id']),
            'ship' => $this->service->ship($order, $user, $request->validate(['awb' => ['nullable', 'string', 'max:60']])['awb'] ?? null),
            'track' => $this->service->track($order, $request->validate(['status' => ['nullable', Rule::in(array_keys(Carrier::STATUSES))]])['status'] ?? null),
        };
        $done = ['accept' => __('تم قبول الطلب وحجز الكمية.'), 'ready' => __('الطلب جاهز.'), 'dispatch' => __('الطلب مع المندوب.'), 'assign' => __('تم تعيين المندوب وإشعاره.'), 'deliver' => __('تم التسليم وصدرت الفاتورة.'), 'cancel' => __('تم إلغاء الطلب وفك الحجز.'), 'relocate' => __('حُوّل الطلب إلى موقع التجهيز الجديد.'), 'ship' => __('أُنشئت البوليصة، والطلب مع شركة الشحن.'), 'track' => __('حُدّثت حالة الشحنة.')];

        if ($action === 'relocate' && ! $user->canAccessBranch($order->fresh()->branch_id)) {
            return redirect()->route('online-orders.index')->with('status', $order->number.': '.$done[$action]);
        }

        return back()->with('status', $order->number.': '.$done[$action]);
    }

    /** عهدة المندوبين: نقد حصّلوه من طلبات التوصيل ولسه ما سلّموه، وطلباتهم الحالية */
    public function drivers(Request $request): View
    {
        $user = $request->user();
        $branchIds = $user->branchIds();
        $orders = OnlineOrder::with('invoice:id,public_id,number')->where('establishment_id', $user->establishment_id)->whereIn('branch_id', $branchIds)->whereNotNull('driver_id')
            ->where(fn ($q) => $q->where('status', 'out_for_delivery')->orWhere(fn ($w) => $w->where('collected_method', 'cash')->whereNull('driver_settlement_id')))
            ->orderBy('delivered_at')->get()->groupBy('driver_id');
        // تحصيلات العملاء النقدية من التطبيق على حسابات العهد (ما تسلّمت للصندوق)
        $custodyAccounts = FinancialAccount::where('establishment_id', $user->establishment_id)->whereNotNull('custodian_id')->pluck('custodian_id', 'id');
        $payments = CashMovement::with('party:id,public_id,name')->whereIn('financial_account_id', $custodyAccounts->keys())->whereIn('branch_id', $branchIds)
            ->where('category', 'customer_payment')->active()->where('direction', 'in')->whereNull('custody_transfer_id')->orderBy('created_at')->get()
            ->groupBy(fn ($m) => $custodyAccounts[$m->financial_account_id]);
        // أوراق شيكات مع المحصّلين (تُستلم من شاشة الشيكات)
        $heldCheques = Cheque::where('establishment_id', $user->establishment_id)->whereIn('branch_id', $branchIds)->where('status', 'pending')->withCollector()
            ->get(['id', 'holder_id', 'amount'])->groupBy('holder_id');
        // مندوبو فروعي + أي موظف عليه طلبات أو عهدة (حتى لو تغيّرت صلاحيته)
        $drivers = $branchIds->flatMap(fn ($b) => OnlineOrderService::drivers($user->establishment_id, $b))
            ->merge(User::where('establishment_id', $user->establishment_id)->whereIn('id', $orders->keys()->merge($payments->keys())->merge($heldCheques->keys()))->get())->unique('id')->sortBy('name')->values();
        $accounts = FinancialAccount::whereIn('custodian_id', $drivers->pluck('id'))->get()->keyBy('custodian_id');
        $today = now(config('app.display_timezone'))->startOfDay()->tz(config('app.timezone'));

        return view('online-orders.drivers', [
            'drivers' => $drivers->map(fn (User $d) => [
                'user' => $d,
                'out' => ($orders[$d->id] ?? collect())->where('status', 'out_for_delivery')->values(),
                'custody' => ($orders[$d->id] ?? collect())->filter->inCustody()->values(),
                'payments' => $payments[$d->id] ?? collect(),
                'cheques' => $heldCheques[$d->id] ?? collect(),
                'balance' => (float) ($accounts[$d->id]->balance ?? 0),
                'account' => $accounts[$d->id] ?? null,
                'today' => OnlineOrder::where('driver_id', $d->id)->where('delivered_at', '>=', $today)->count(),
            ]),
            'registers' => CashRegister::whereIn('branch_id', $branchIds)->where('is_active', true)->whereHas('openSession')->with('branch:id,public_id,name')->get(),
            'settlements' => AccountTransfer::whereIn('id', OnlineOrder::whereIn('branch_id', $branchIds)->whereNotNull('driver_settlement_id')->distinct()->pluck('driver_settlement_id')
                ->merge(CashMovement::whereIn('branch_id', $branchIds)->whereNotNull('custody_transfer_id')->distinct()->pluck('custody_transfer_id')))
                ->with('from.custodian:id,public_id,name', 'to:id,name', 'user:id,public_id,name')->latest()->take(15)->get(),
        ]);
    }

    public function settle(Request $request, User $driver): RedirectResponse
    {
        $user = $request->user();
        abort_unless($driver->establishment_id === $user->establishment_id, 404);
        $data = $request->validate(['cash_register_id' => ['required', 'integer'], 'orders' => ['array', 'required_without:payments'], 'orders.*' => ['integer'], 'payments' => ['array'], 'payments.*' => ['integer']],
            ['orders.required_without' => __('اختر الطلبات أو التحصيلات التي استلمت نقدها.')]);
        $register = CashRegister::forUser($user)->findOrFail($data['cash_register_id']);
        $transfer = $this->service->settle($driver, $register, array_map('intval', $data['orders'] ?? []), $user, array_map('intval', $data['payments'] ?? []));

        return redirect()->route('online-orders.drivers')->with('status', __('استلمت :amount من :driver في :register — سند :number.', ['amount' => number_format((float) $transfer->amount, 2), 'driver' => $driver->name, 'register' => $register->name, 'number' => $transfer->number]));
    }

    /** التحصيل من نقطة البيع (نفس شكل تحصيل طلبات الموظفين) */
    public function invoice(Request $request, OnlineOrder $order): JsonResponse
    {
        $this->authorizeOrder($request, $order);
        $data = $request->validate([
            'cash_register_id' => ['required', 'integer'],
            'party_id' => ['nullable', 'integer'],
            'type' => ['nullable', 'in:simplified,standard'],
            'items' => ['nullable', 'array'], 'items.*.product_id' => ['nullable', 'integer'], 'items.*.serials' => ['nullable', 'array'], 'items.*.serials.*' => ['string', 'max:60'],
            ...array_intersect_key(PosController::saleRules(), array_flip(['payments', 'payments.*.method', 'payments.*.amount', 'payments.*.payment_terminal_id', 'payments.*.terminal_transaction', 'payments.*.financial_account_id', 'payments.*.reference', 'payments.*.gift_card', 'payments.*.gift_card_pin'])),
        ]);
        $register = CashRegister::forUser($request->user())->findOrFail($data['cash_register_id']);
        $invoice = $this->service->invoice($order, $register, $data['payments'], $request->user(), array_filter([
            'party_id' => $data['party_id'] ?? null, 'type' => $data['type'] ?? null,
            'serials' => collect($data['items'] ?? [])->filter(fn ($i) => ! empty($i['serials']))->mapWithKeys(fn ($i) => [(int) $i['product_id'] => $i['serials']])->all(),
        ]));

        return response()->json(PosController::invoicePayload($invoice), 201);
    }

    private function authorizeOrder(Request $request, OnlineOrder $order): void
    {
        $u = $request->user();
        abort_unless($u->can('sell') && $order->establishment_id === $u->establishment_id && $u->canAccessBranch($order->branch_id), 403);
    }

    /** إعدادات المتاجر (تحت /settings) */
    public function stores(Request $request): View
    {
        $user = $request->user();

        return view('online-stores', [
            'stores' => OnlineStore::with('branch', 'location', 'zones')->where('establishment_id', $user->establishment_id)->withCount(['orders', 'orders as open_count' => fn ($q) => $q->whereIn('status', ['new', ...OnlineOrder::HOLDING])])->get(),
            'branches' => $user->establishment->branches()->with(['locations' => fn ($q) => $q->where('is_active', true)])->where('is_active', true)->get(),
        ]);
    }

    /** طلبات «نبّهني عند التوفر» (TAS-2781): لكل صنف في كل متجر — المعلّق والمرسَل وآخر طلب والمتاح الآن */
    public function stockAlerts(Request $request): View
    {
        $est = $request->user()->establishment_id;
        $stores = OnlineStore::with('establishment')->where('establishment_id', $est)->orderBy('id')->get()->keyBy('id');
        $store = $stores->get((int) $request->query('store'));
        $rows = StockAlert::query()->whereIn('online_store_id', $store ? [$store->id] : $stores->keys())
            ->selectRaw('online_store_id, product_id, SUM(CASE WHEN notified_at IS NULL THEN 1 ELSE 0 END) AS waiting, COUNT(*) AS total, MAX(created_at) AS last_at, MAX(notified_at) AS last_sent')
            ->groupBy('online_store_id', 'product_id')->orderByDesc('waiting')->orderByDesc('last_at')->limit(300)->get();
        $products = Product::withTemplates()->with('parent:id,name,name_en')->whereIn('id', $rows->pluck('product_id'))->get()->keyBy('id');
        $rows = $rows->filter(fn ($r) => $products->has($r->product_id))->map(function ($r) use ($stores, $products) {
            $p = $products[$r->product_id];
            $avail = StockAlerts::available($stores[$r->online_store_id], $p);

            return (object) ['store' => $stores[$r->online_store_id], 'product' => $p, 'name' => $p->parent_id ? ($p->parent?->label() ?? $p->label()) : $p->label(), 'variant' => $p->has_variants ? __('أي خيار') : ($p->parent_id ? $p->variantLabel() : null),
                'waiting' => (int) $r->waiting, 'sent' => (int) $r->total - (int) $r->waiting, 'last_at' => $r->last_at ? Carbon::parse($r->last_at) : null, 'available' => is_infinite($avail) ? null : $avail];
        })->values();

        return view('online-stores-alerts', ['stores' => $stores, 'store' => $store, 'rows' => $rows]);
    }

    public function saveStore(Request $request, ?OnlineStore $store = null): RedirectResponse
    {
        $est = $request->user()->establishment;
        abort_if($store && $store->establishment_id !== $est->id, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('online_stores', 'slug')->ignore($store?->id)],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('establishment_id', $est->id)],
            'location_id' => ['required', 'integer', Rule::exists('locations', 'id')->where('branch_id', $request->integer('branch_id'))],
            'stock_source' => ['nullable', Rule::in(array_keys(OnlineStore::STOCK_SOURCES))],
            'stock_excluded' => ['nullable', 'array'],
            'stock_excluded.*' => ['integer', Rule::exists('locations', 'id')->whereIn('branch_id', $est->branches()->pluck('id')->all())],
            'stock_included' => ['nullable', 'array'],
            'stock_included.*' => ['integer'],
            'tagline' => ['nullable', 'string', 'max:255'],
            'notice' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:20'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'free_delivery_over' => ['nullable', 'numeric', 'min:0'],
            'min_order' => ['nullable', 'numeric', 'min:0'],
            'prep_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
        ], ['slug.regex' => __('الرابط حروف إنجليزية صغيرة وأرقام وشرطة فقط.')]);
        $data += ['is_active' => $request->boolean('is_active'), 'pickup' => $request->boolean('pickup'), 'delivery' => $request->boolean('delivery'), 'own_delivery' => $request->boolean('own_delivery', true), 'require_login' => $request->boolean('require_login'),
            // سياسة تعديل الطلب: ما يستطيعه العميل في صفحة طلبه قبل التجهيز
            'customer_cancel_items' => $request->boolean('customer_cancel_items', true), 'customer_cancel_order' => $request->boolean('customer_cancel_order', true), 'customer_notes' => $request->boolean('customer_notes', true)];
        if (! $data['pickup'] && ! $data['delivery']) {
            return back()->withErrors(['pickup' => __('فعّل الاستلام أو التوصيل على الأقل.')])->withInput();
        }
        $data['stock_source'] ??= 'location';
        // النافذة ترسل المواقع المؤشَّرة (يُباع منها)، والمستثنى = بقية مواقع المنشأة
        if ($request->boolean('stock_included_sent')) {
            $all = \App\Models\Location::whereIn('branch_id', $est->branches()->pluck('id'))->where('type', '!=', 'service_center')->pluck('id')->map(fn ($id) => (int) $id)->all();
            $data['stock_excluded'] = array_values(array_diff($all, array_map('intval', $data['stock_included'] ?? [])));
        }
        unset($data['stock_included']);
        $data['stock_excluded'] = array_values(array_diff(array_map('intval', $data['stock_excluded'] ?? []), [(int) $data['location_id']])) ?: null; // موقع التجهيز لا يُستثنى
        $data['delivery_fee'] = (float) ($data['delivery_fee'] ?? 0);
        $data['min_order'] = (float) ($data['min_order'] ?? 0);
        $data['prep_minutes'] = (int) ($data['prep_minutes'] ?? 30);
        if (filled($data['phone'] ?? null)) {
            $data['phone'] = OnlineOrderService::phone($data['phone']) ?? $data['phone'];
        }
        $store ? $store->update($data) : OnlineStore::create($data + ['establishment_id' => $est->id]);

        return redirect()->route('online-stores.index')->with('status', __('تم حفظ المتجر.'));
    }

    /** تصميم رئيسية المتجر: ترتيب الأقسام وإظهارها وعناوينها، وشريط الإعلان، والبنرات، والأصناف المميزة */
    public function design(Request $request, OnlineStore $store): View
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id, 404);
        $products = OnlineOrderService::catalogQuery($store)->with('parent:id,name')->orderBy('name')->get(['id', 'name', 'parent_id', 'variant_values']);

        return view('online-store-design', ['store' => $store, 'design' => $store->designed(),
            'branches' => Branch::where('establishment_id', $store->establishment_id)->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'products' => $products->map(fn ($p) => ['id' => $p->id, 'name' => $p->parent ? $p->parent->name.' — '.$p->variantLabel() : $p->name])]);
    }

    public function saveDesign(Request $request, OnlineStore $store): RedirectResponse
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id, 404);
        $link = ['nullable', 'string', 'max:300', 'regex:#^(https?://|/)#i'];
        $data = $request->validate([
            'sections' => ['required', 'array'],
            'sections.*.key' => ['required', Rule::in(array_keys(OnlineStore::SECTIONS))],
            'sections.*.on' => ['nullable', 'boolean'],
            'sections.*.title' => ['nullable', 'string', 'max:60'],
            'announcement_text' => ['nullable', 'string', 'max:160'],
            'announcement_link' => $link,
            'banners' => ['nullable', 'array', 'max:'.OnlineStore::MAX_BANNERS],
            'banners.*.keep' => ['nullable', 'string', 'max:40'],
            'banners.*.file' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'banners.*.title' => ['nullable', 'string', 'max:80'],
            'banners.*.subtitle' => ['nullable', 'string', 'max:140'],
            'banners.*.link' => $link,
            'banners.*.remove' => ['nullable', 'boolean'],
            'featured' => ['nullable', 'array', 'max:'.OnlineStore::MAX_FEATURED],
            'featured.*' => ['integer'],
            'branches_shown' => ['nullable', 'array'],
            'branches_shown.*' => ['integer'],
        ], ['announcement_link.regex' => __('الرابط يبدأ بـ https:// أو /.'), 'banners.*.link.regex' => __('الرابط يبدأ بـ https:// أو /.'), 'banners.*.file.max' => __('الصورة أكبر من 8 ميغابايت.')]);

        $old = collect($store->designed()['banners'])->keyBy(fn ($b) => basename($b['image']));
        $banners = [];
        foreach ($data['banners'] ?? [] as $i => $b) {
            $kept = $old[$b['keep'] ?? ''] ?? null;
            if (! empty($b['remove'])) {
                continue;
            }
            $file = $request->file("banners.$i.file");
            $image = $file ? ProductImage::storeBanner($store->establishment_id, $file) : $kept['image'] ?? null;
            if ($image) {
                $banners[] = ['image' => $image, 'title' => $b['title'] ?? null, 'subtitle' => $b['subtitle'] ?? null, 'link' => $b['link'] ?? null];
            }
        }
        // الصور التي لم تعد مستعملة تُحذف من القرص
        $used = array_column($banners, 'image');
        Storage::disk('local')->delete($old->pluck('image')->reject(fn ($p) => in_array($p, $used, true))->values()->all());

        $ids = OnlineOrderService::catalogQuery($store)->whereIn('id', $data['featured'] ?? [])->pluck('id')->all();
        $store->update(['design' => [
            'sections' => collect($data['sections'])->unique('key')->map(fn ($s) => ['key' => $s['key'], 'on' => (bool) ($s['on'] ?? false), 'title' => filled($s['title'] ?? null) ? trim($s['title']) : null])->values()->all(),
            'announcement' => ['text' => $data['announcement_text'] ?? null, 'link' => $data['announcement_link'] ?? null],
            'banners' => $banners,
            'featured' => array_values(array_filter(array_map('intval', $data['featured'] ?? []), fn ($id) => in_array($id, $ids, true))),
            // الفروع غير المختارة تُخفى من «التوفر في الفروع» في صفحة المنتج (بلا الحقل = كما هي)
            'hidden_branches' => $request->has('branches_form') ? Branch::where('establishment_id', $store->establishment_id)->whereNotIn('id', array_map('intval', $data['branches_shown'] ?? []))->pluck('id')->all() : $store->designed()['hidden_branches'],
        ]]);

        return redirect()->route('online-stores.design', $store)->with('status', __('تم حفظ تصميم المتجر.'));
    }

    /** منطقة توصيل: رسومها وحدها الأدنى ومجاني فوق ومدتها (الفاضي = شروط المتجر) */
    public function saveZone(Request $request, OnlineStore $store, ?OnlineStoreZone $zone = null): RedirectResponse
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id || ($zone && $zone->online_store_id !== $store->id), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('online_store_zones', 'name')->where('online_store_id', $store->id)->ignore($zone?->id)],
            'areas' => ['nullable', 'string', 'max:500'],
            'fee' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'min_order' => ['nullable', 'numeric', 'min:0'],
            'free_over' => ['nullable', 'numeric', 'min:0'],
            'eta_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], ['name.unique' => __('توجد منطقة بنفس الاسم في هذا المتجر.')]);
        $data['fee'] = (float) ($data['fee'] ?? 0);
        $data['sort'] = (int) ($data['sort'] ?? ($zone?->sort ?? $store->zones()->max('sort') + 1));
        $data['is_active'] = $request->boolean('is_active');
        $zone ? $zone->update($data) : $store->zones()->create($data);

        return redirect()->route('online-stores.index')->with('status', __('تم حفظ منطقة «:name».', ['name' => $data['name']]));
    }

    /** الحذف: المنطقة اللي عليها طلبات تتوقف بدل ما تنحذف (الطلبات القديمة تحتفظ باسمها) */
    public function deleteZone(Request $request, OnlineStore $store, OnlineStoreZone $zone): RedirectResponse
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id || $zone->online_store_id !== $store->id, 404);
        if (OnlineOrder::where('zone_id', $zone->id)->exists()) {
            $zone->update(['is_active' => false]);

            return redirect()->route('online-stores.index')->with('status', __('المنطقة عليها طلبات سابقة — تم إيقافها بدل الحذف.'));
        }
        $zone->delete();

        return redirect()->route('online-stores.index')->with('status', __('تم حذف المنطقة.'));
    }
}
