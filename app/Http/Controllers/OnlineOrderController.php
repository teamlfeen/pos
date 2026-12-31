<?php

namespace App\Http\Controllers;

use App\Models\AccountTransfer;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Cheque;
use App\Models\DigitalDelivery;
use App\Models\DigitalRefundRequest;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\Influencer;
use App\Models\Location;
use App\Models\McpUpload;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\OnlineStoreZone;
use App\Models\Party;
use App\Models\PaymentTerminal;
use App\Models\Product;
use App\Models\StockAlert;
use App\Models\StoreCart;
use App\Models\StorePage;
use App\Models\StoreSubscriber;
use App\Models\User;
use App\Services\CategoryTree;
use App\Services\Influencers;
use App\Services\LfeenPay;
use App\Services\MessageCredits;
use App\Services\DigitalRefunds;
use App\Services\OnlineOrderService;
use App\Services\OrderDeliverables;
use App\Services\Outbox;
use App\Services\PaymentAccount;
use App\Services\PartyAddressService;
use App\Services\PosApprovalService;
use App\Services\PosFavorites;
use App\Services\Preorders;
use App\Services\SaleService;
use App\Services\StockAlerts;
use App\Services\StoreBranch;
use App\Services\StoreCarts;
use App\Services\StoreCustomers;
use App\Services\StoreLanding;
use App\Services\StoreLook;
use App\Services\StoreOpenAlerts;
use App\Services\StorePageBlocks;
use App\Services\StorePopups;
use App\Services\StoreThemes;
use App\Shipping\Carrier;
use App\Shipping\Carriers;
use App\Support\Barcode;
use App\Support\CustomTheme;
use App\Support\FulfilmentWays;
use App\Support\OrderUpdates;
use App\Support\ProductImage;
use App\Support\SalesPolicy;
use App\Support\SaudiCities;
use App\Support\Sms;
use App\Support\SocialBrand;
use App\Support\StoreDomain;
use App\Support\StoreIcons;
use App\Support\StoreMarks;
use App\Support\StoreMotion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** لوحة طلبات المتجر الإلكتروني للفرع: قبول ← تجهيز ← توصيل، والتسليم يصير فاتورة من نقطة البيع */
class OnlineOrderController extends Controller
{
    /** إطارات المشهد بالتمرير في كل طلب رفع (TAS-4253) */
    public const FRAMES_PER_BATCH = 12;

    /** تبويبات اللوحة: active = كل المفتوح */
    public const TABS = ['active' => 'المفتوحة', 'awaiting_pay' => 'بانتظار الدفع', 'new' => 'جديدة', 'accepted' => 'قيد التجهيز', 'ready' => 'جاهزة', 'out_for_delivery' => 'مع المندوب', 'preorder' => 'طلبات مسبقة', 'completed' => 'مكتملة', 'cancelled' => 'ملغاة'];

    public function __construct(private readonly OnlineOrderService $service) {}

    /** أنواع حسابات «الدفع الآن» في الطلب اليدوي (TAS-4033) كنقطة البيع: البنك والمحفظة، ومزودو التقسيط إن سمحت بهم سياسة البيع @return list<string> */
    private static function manualPayTypes(\App\Models\Establishment $est): array
    {
        return SalesPolicy::for($est)['pos']['bnpl'] ? ['bank', 'wallet', 'bnpl'] : ['bank', 'wallet'];
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? $request->query('tab') : 'active';
        $base = OnlineOrder::where('establishment_id', $user->establishment_id)->whereIn('branch_id', $user->branchIds())
            ->when($request->integer('store'), fn ($q, $v) => $q->where('online_store_id', $v))
            ->when(trim((string) $request->query('q')), fn ($q, $v) => $q->where(fn ($w) => $w->where('number', 'like', "%{$v}%")->orWhere('customer_phone', 'like', '%'.(OnlineOrderService::phone($v) ?? $v).'%')->orWhere('customer_name', 'like', "%{$v}%")));
        $scoped = (clone $base)->whereNotIn('status', OnlineOrder::UNPAID);
        // طلبات LFEEN Pay التي تنتظر دافعها (مراجعة TAS-2824): تبويب مستقل لا يختلط بالجديدة، ومنه إرسال الرابط أو إلغاؤه
        $awaiting = (clone $base)->where('status', 'pending_payment')->whereHas('payRequests');
        $counts = (clone $scoped)->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');
        $counts['awaiting_pay'] = (clone $awaiting)->count();
        $counts['active'] = $counts->only(['new', ...OnlineOrder::HOLDING])->sum();
        $today = now(config('app.display_timezone'))->startOfDay()->tz(config('app.timezone'));

        return view('online-orders.index', [
            'tab' => $tab,
            'counts' => $counts,
            'orders' => ($tab === 'awaiting_pay' ? (clone $awaiting) : (clone $scoped))->with('store:id,public_id,name', 'driver:id,public_id,name', 'items:id,online_order_id,name,quantity,unit_name', 'invoice:id,public_id,number')
                ->when($tab === 'active', fn ($q) => $q->whereIn('status', ['new', ...OnlineOrder::HOLDING]), fn ($q) => $tab === 'awaiting_pay' ? $q : $q->where('status', $tab))
                ->orderByRaw("CASE status WHEN 'new' THEN 0 WHEN 'accepted' THEN 1 WHEN 'ready' THEN 2 WHEN 'out_for_delivery' THEN 3 ELSE 4 END")
                ->when(in_array($tab, ['completed', 'cancelled'], true), fn ($q) => $q->latest('updated_at'), fn ($q) => $q->oldest())
                ->paginate(30)->withQueryString(),
            'stores' => $stores = OnlineStore::with('branch:id,name')->where('establishment_id', $user->establishment_id)->whereIn('branch_id', $user->branchIds())->get(),
            'manual' => $stores->contains('is_active', true), // «طلب جديد» صفحة مستقلة (TAS-3956)
            // الشراء المسبق (TAS-2878): المنتجات المسبقة وطلباتها المنتظرة، و«وصل المنتج»
            'preorders' => $tab === 'preorder' ? Preorders::summary($user->establishment_id) : collect(),
            'today' => [
                'count' => (clone $scoped)->where('created_at', '>=', $today)->where('status', '!=', 'cancelled')->count(),
                'sales' => (float) (clone $scoped)->where('completed_at', '>=', $today)->where('status', 'completed')->sum('total'),
            ],
        ]);
    }

    /** صفحة «طلب جديد» (TAS-3956) بتخطيط نقطة البيع: البحث والأكثر استخدامًا والأصناف، ولوحة العميل والاستلام أو التوصيل والدفع */
    public function create(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $stores = OnlineStore::with('branch:id,name')->where('establishment_id', $user->establishment_id)->whereIn('branch_id', $user->branchIds())->where('is_active', true)->get();
        $manual = $this->manualForm($user, $stores);
        if (! $manual) {
            return redirect()->route('online-orders.index')->with('error', __('فعّل متجرًا إلكترونيًا أولًا لتسجيل طلباته.'));
        }
        // الأكثر استخدامًا في فرع كل متجر: المثبتة ثم الأكثر مبيعًا، مما يظهر في أصناف الطلب
        $ids = collect($manual['products'])->pluck('id')->flip();
        $manual['favorites'] = $stores->mapWithKeys(fn ($s) => [$s->id => collect(PosFavorites::for($user->establishment, (int) $s->branch_id))->flatten()->filter(fn ($id) => $ids->has($id))->take(9)->values()])->all();
        $manual['addresses'] = route('pos.addresses', ['party' => '__P__']);
        $manual['addressStore'] = route('pos.addresses.store', ['party' => '__P__']);
        // مركز خريطة العنوان الجديد: موقع فرع المتجر إن حُدّد، وإلا الرياض
        $pin = \App\Models\Branch::whereIn('id', $stores->pluck('branch_id'))->whereNotNull('lat')->whereNotNull('lng')->first(['lat', 'lng']);
        $manual['center'] = $pin ? [(float) $pin->lat, (float) $pin->lng] : null;

        return view('online-orders.create', ['manual' => $manual, 'party' => $request->integer('party') ?: null]);
    }

    /** بيانات نافذة «طلب جديد» (TAS-3924): المتاجر المفعّلة، والأصناف، والعملاء، وأجهزة الشبكة والحسابات البنكية لفروعها */
    private function manualForm(User $user, $stores): ?array
    {
        if ($stores->isEmpty()) {
            return null;
        }
        $est = $user->establishment_id;
        $lfeen = app(LfeenPay::class);

        return [
            'stores' => $stores->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'branch_id' => $s->branch_id, 'branch' => $s->branch?->name, 'pickup' => $s->offersPickup(), 'delivery' => (bool) $s->delivery, 'link' => $lfeen->forStaff($s),
                // طرق رابط الدفع المفعّلة (مدى، Apple Pay، تابي…) تحت زر «رابط دفع» (TAS-4033)
                'linkLabels' => collect($lfeen->tree($s, 'merchant'))->flatMap(fn ($g) => array_column($g['children'], 'label'))->unique()->values(),
                'own' => $s->delivery && $s->ownDelivery(), 'carriers' => $s->carriers()->count(),
                'zones' => $s->delivery ? $s->activeZones()->get()->map(fn ($z) => ['id' => $z->id, 'name' => $z->name, 'fee' => (float) $z->fee, 'eta' => $z->eta_minutes])->values() : []])->values(),
            'products' => Product::with('units')->where('establishment_id', $est)->where('is_active', true)->where('is_sellable', true)->where('has_variants', false)
                ->where('track_serials', false)->where('track_batches', false)->orderBy('name')->get()
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->label(), 'sku' => $p->sku, 'barcode' => $p->barcode ?? null, 'price' => (float) $p->price, 'unit' => Product::unitLabel($p->unit), 'nod' => (bool) $p->no_discount,
                    'units' => $p->units->map(fn ($x) => ['id' => $x->id, 'name' => $x->name, 'factor' => (float) $x->factor])->values()])->values(),
            'myBranches' => $user->branchIds()->values(),
            'parties' => Party::where('establishment_id', $est)->where('is_customer', true)->orderBy('name')->get(['id', 'name', 'phone']),
            'terminals' => PaymentTerminal::whereIn('branch_id', $stores->pluck('branch_id'))->where('is_active', true)->where('integration', '!=', 'integrated')->get(['id', 'branch_id', 'name']),
            // حسابات التحويل المفعّلة كنقطة البيع (TAS-4033): البنك والمحفظة الإلكترونية ومزودو «اشترِ الآن وادفع لاحقًا» إن سمحت بهم سياسة البيع
            'accounts' => PosController::payAccounts($user)->filter(fn ($a) => in_array($a['type'], self::manualPayTypes($user->establishment), true))->map(fn ($a) => array_intersect_key($a, array_flip(['id', 'name', 'type'])))->values(),
            'bnpl' => (bool) SalesPolicy::for($user->establishment)['pos']['bnpl'],
            'canPrice' => $user->can('price-override'),
            'canDiscount' => PosApprovalService::limit($user) !== 0.0,
        ];
    }

    /** قواعد «طلب جديد» اليدوي (TAS-3924) */
    private function manualRules(Request $request, bool $preview = false): array
    {
        $u = $request->user();

        return [
            'online_store_id' => ['required', 'integer', Rule::exists('online_stores', 'id')->where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds()->all())],
            'party_id' => ['nullable', 'integer'],
            'items' => [$preview ? 'array' : 'required', 'array', 'max:'.OnlineOrderService::MAX_LINES],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'items.*.price' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'order_discount' => ['nullable', 'numeric', 'min:0'],
            'fulfilment' => ['required', 'in:pickup,delivery'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            // التوصيل (TAS-3956): عنوان العميل المحفوظ أو عنوان جديد بالخريطة، وشركة الشحن المفعّلة أو مندوب المتجر بمنطقته
            'address' => ['nullable', 'string', 'max:500'],
            'address_id' => ['nullable', 'string', 'max:40'],
            'new_address' => ['nullable', 'array'],
            ...collect(PartyAddressService::rules())->except(['is_default', 'phone', 'contact_name'])->mapWithKeys(fn ($r, $k) => ['new_address.'.$k => $k === 'label' ? ['nullable', 'string', 'max:100'] : $r])->all(),
            'city' => ['nullable', 'string', 'max:100'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'zone_id' => ['nullable', 'integer'],
            'carrier_id' => ['nullable', 'integer'],
            'courier_id' => ['nullable', 'string', 'max:20'],
            // فرع الطلب (تصحيح حسن #12): الموظف من فروعه فقط، والمالك أو مدير أكثر من فرع يختار أيها
            'pickup_branch_id' => ['nullable', 'integer', Rule::in($u->branchIds()->all())],
            'split' => ['nullable', 'boolean'],
            // العميل يحدد عنوانه وطريقة التوصيل من رابط الدفع (TAS-4033)
            'customer_address' => ['nullable', 'boolean'],
            'payment' => [$preview ? 'nullable' : 'required', 'in:later,now,link'],
        ] + ($preview ? [] : [
            'name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:500'],
            'payments' => ['array', 'max:6', 'required_if:payment,now'],
            'payments.*.method' => ['required', 'in:cash,card,transfer'],
            'payments.*.amount' => ['required', 'numeric', 'gt:0'],
            'payments.*.payment_terminal_id' => ['nullable', 'integer', 'required_if:payments.*.method,card'],
            'payments.*.financial_account_id' => ['nullable', 'integer', 'required_if:payments.*.method,transfer', Rule::exists('financial_accounts', 'id')->where('establishment_id', $request->user()->establishment_id)->where('is_active', true)->whereIn('type', self::manualPayTypes($request->user()->establishment))],
            'payments.*.reference' => ['nullable', 'string', 'max:60', 'required_if:payments.*.method,transfer'],
        ]);
    }

    /** معاينة الطلب اليدوي: الأسطر والإجماليات بتسعير البيع نفسه وخصم الطلب ورسوم التوصيل */
    public function manualPreview(Request $request): JsonResponse
    {
        $data = $request->validate($this->manualRules($request, true));
        $store = OnlineStore::with('establishment', 'branch')->findOrFail($data['online_store_id']);
        $party = filled($data['party_id'] ?? null) ? Party::where('establishment_id', $store->establishment_id)->where('is_customer', true)->find($data['party_id']) : null;
        $lines = $items = [];
        if (! empty($data['items'])) {
            try {
                [$items, $lines] = $this->service->manualLines($store, $request->user(), $data, $party);
            } catch (ValidationException $e) {
                return response()->json(['error' => collect($e->errors())->flatten()->first()], 422);
            }
        }
        $sub = round(array_sum(array_column($lines, 'line_total')), 2);
        // التوصيل كما يُحفظ (TAS-3956): الشركات المفعّلة بأسعارها لهذا الطلب ومدينة العنوان، ورسوم المندوب ومنطقته
        $ship = $data['fulfilment'] === 'delivery' && ! OnlineOrderService::customerAddress($data) ? $this->service->manualDelivery($store, $data, $party, $items, $sub, false) : null;
        $fee = $ship['fee'] ?? 0.0;
        $feeLine = $fee > 0 ? app(SaleService::class)->priceLines($store->establishment, [['product_id' => OnlineOrderService::deliveryProduct($store->establishment_id)->id, 'quantity' => 1, 'price' => $fee]], (int) $store->branch_id)[0] : null;
        $feeTotal = $feeLine ? $feeLine['line_total'] : 0.0;
        $vat = round(array_sum(array_column($lines, 'vat')) + ($feeLine['vat'] ?? 0), 2);

        return response()->json([
            'lines' => array_map(fn ($l) => ['list_price' => round($l['list_price'], 4), 'discount' => $l['discount'], 'promotion_name' => $l['promotion_name'], 'line_total' => $l['line_total']], $lines),
            'totals' => ['subtotal' => round(array_sum(array_map(fn ($l) => $l['quantity'] * $l['list_price'], $lines)), 2), 'discount' => round(array_sum(array_column($lines, 'discount')), 2),
                'vat' => $vat, 'net' => round($sub + $feeTotal - $vat, 2), 'fee' => round($feeTotal, 2), 'total' => round($sub + $feeTotal, 2)],
            'delivery' => $ship ? ['carriers' => $ship['carriers'], 'couriers' => (object) $ship['couriers'], 'own' => $ship['own'], 'city' => $ship['city'], 'zone_required' => $ship['zone_required'],
                'courier' => $ship['courier']['id'] ?? null] : null,
            // فروع الاستلام والمتوفر فيها من أصناف الطلب المخزنية
            'pickup' => $data['fulfilment'] === 'pickup' && $store->offersPickup() ? $store->pickupBranches(collect($lines)->filter(fn ($l) => $l['product']->isStocked())->pluck('product_id')->unique()->values()->all()) : [],
        ]);
    }

    /** حفظ الطلب اليدوي: يدخل مراحل المتجر، ومع «رابط دفع» يفتح صفحة الطلب على الرابط ليرسله للعميل */
    public function manualStore(Request $request): RedirectResponse
    {
        $data = $request->validate($this->manualRules($request));
        $store = OnlineStore::with('establishment', 'branch')->findOrFail($data['online_store_id']);
        $order = $this->service->placeManual($store, $request->user(), $data);

        return redirect()->to(route('online-orders.show', $order).($data['payment'] === 'link' ? '#lfeen-pay' : ''))
            ->with('status', $data['payment'] === 'link' ? (OnlineOrderService::customerAddress($data) ? __('أُنشئ الطلب :number ورابط الدفع جاهز. أرسله للعميل ليحدد عنوانه ويدفع.', ['number' => $order->number]) : __('أُنشئ الطلب :number ورابط الدفع جاهز. أرسله للعميل.', ['number' => $order->number])) : __('أُنشئ الطلب :number.', ['number' => $order->number]));
    }

    /** تأكيد دفع مسودة الطلب اليدوي بطريقة أخرى (TAS-3956): نقد أو شبكة أو تحويل، فيصير الطلب «جديدًا» */
    public function payDraft(Request $request, OnlineOrder $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $data = $request->validate([
            'payments' => ['required', 'array', 'min:1', 'max:6'],
            'payments.*.method' => ['required', 'in:cash,card,transfer'],
            'payments.*.amount' => ['required', 'numeric', 'gt:0'],
            'payments.*.payment_terminal_id' => ['nullable', 'integer', 'required_if:payments.*.method,card', Rule::exists('payment_terminals', 'id')->where('branch_id', $order->branch_id)],
            'payments.*.financial_account_id' => ['nullable', 'integer', 'required_if:payments.*.method,transfer', Rule::exists('financial_accounts', 'id')->where('establishment_id', $order->establishment_id)->whereIn('type', self::manualPayTypes($request->user()->establishment))],
            'payments.*.reference' => ['nullable', 'string', 'max:60', 'required_if:payments.*.method,transfer'],
        ]);
        $order = $this->service->payDraft($order, $request->user(), $data['payments']);

        return redirect()->route('online-orders.show', $order)->with('status', __('تأكد دفع الطلب :number وصار جديدًا.', ['number' => $order->number]));
    }

    /** وصل المنتج المسبق: تتحوّل طلباته المنتظرة إلى طلبات جديدة ويصل العملاء تنبيه */
    public function arrive(Request $request, Product $product, Preorders $preorders): RedirectResponse
    {
        abort_unless($request->user()->can('stock') && $product->establishment_id === $request->user()->establishment_id, 403);
        $n = $preorders->arrive($product, $request->user());

        return back()->with('status', $n ? __('وصل «:name»: تحوّل :n طلب إلى «جديد» ووصل أصحابها تنبيه.', ['name' => $product->label(), 'n' => $n]) : __('أُوقف الشراء المسبق لـ«:name».', ['name' => $product->label()]));
    }

    public function show(Request $request, OnlineOrder $order): View
    {
        $this->authorizeOrder($request, $order);
        $order->load('items.product:id,public_id,sku,storage', 'deliverables.item', 'deliverables.grant.client', 'deliverables.user:id,name', 'carrier', 'store', 'branch', 'location', 'party', 'invoice', 'processor:id,public_id,name', 'creator:id,public_id,name', 'driver:id,public_id,name,phone', 'settlement:id,public_id,number');

        return view('online-orders.show', [
            'order' => $order, 'history' => \App\Services\OrderTimeline::online($order),
            'drivers' => $order->fulfilment === 'delivery' && ! $order->shipping_carrier_id ? OnlineOrderService::drivers($order->establishment_id, (int) $order->branch_id) : collect(),
            'terminals' => PaymentTerminal::where('branch_id', $order->branch_id)->where('is_active', true)->where('integration', '!=', 'integrated')->get(['id', 'public_id', 'name', 'terminal_id']),
            'registers' => CashRegister::where('branch_id', $order->branch_id)->where('is_active', true)->whereHas('openSession')->get(['id', 'public_id', 'name']),
            // فرع بلا محل (TAS-3923): تصدر الفاتورة من هنا على صندوق القناة، بلا نقطة بيع ولا وردية
            'channelInvoice' => $channel = ! $order->branch->hasChannel('shop'),
            'bankAccounts' => $channel || ($order->status === 'pending_payment' && $order->created_by) ? FinancialAccount::where('establishment_id', $order->establishment_id)->where('is_active', true)->where('type', 'bank')->get(['id', 'name']) : collect(),
            'trackQr' => Barcode::qrDataUri(StoreDomain::route('store.track', $order->public_token), 140),
            'sources' => $this->service->sourceOptions($order),
            // LFEEN Pay (TAS-2824): روابط الدفع للطلب وحالتها
            'payRequests' => $order->payRequests()->with('user:id,name')->latest('id')->get(),
            'lfeenOn' => $order->status === 'pending_payment' && app(LfeenPay::class)->forStaff($order->store),
            // TAS-3561: ما سُلِّم رقميًا، وإرساله بواتساب من هنا
            'digital' => DigitalDelivery::with('product', 'code')->where('online_order_id', $order->id)->orderBy('id')->get(),
            // TAS-3960: طلبات الاسترجاع من العميل، وإلغاء الطلب الرقمي في أي حالة
            'refunds' => DigitalRefundRequest::with('decider:id,name', 'creditNote:id,public_id,number,total')->where('online_order_id', $order->id)->latest('id')->get(),
            'digitalCancel' => self::digitalOrder($order) && $order->status !== 'cancelled',
        ]);
    }

    /** طلب رقمي من المتجر نفسه (لا من زد أو سلة): يلغيه التاجر في أي حالة بمرتجع ورد المبلغ (TAS-3960) */
    private static function digitalOrder(OnlineOrder $order): bool
    {
        return $order->fulfilment === 'digital' && ! $order->source && Product::whereIn('id', $order->items()->pluck('product_id'))->where('type', 'digital')->exists();
    }

    /** موافقة التاجر على طلب استرجاع رقمي أو رفضه بسبب (TAS-3960) */
    public function refundDecide(Request $request, OnlineOrder $order, DigitalRefundRequest $refund, string $decision): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        abort_unless($refund->online_order_id === $order->id, 404);
        abort_if($decision === 'approve' && $request->user()->cannot('return'), 403); // الموافقة مرتجع ورد مبلغ
        $data = $request->validate(['note' => [$decision === 'reject' ? 'required' : 'nullable', 'string', 'max:500']], [], ['note' => __('السبب')]);
        $svc = app(DigitalRefunds::class);
        $r = $decision === 'approve' ? $svc->approve($refund, $request->user(), $data['note'] ?? null) : $svc->reject($refund, $request->user(), $data['note']);

        return back()->with('status', $decision === 'approve'
            ? __('وافقت على الاسترجاع: صدر المرتجع :n ويُرد المبلغ للعميل، وأُلغي وصوله إلى المنتج.', ['n' => $r->creditNote?->number ?? '—'])
            : __('رفضت طلب الاسترجاع، وأُبلغ العميل بالسبب.'));
    }

    /**
     * ورقة التجهيز (TAS-3779): رقم الطلب وباركوده، والأصناف بكمياتها وأكوادها وخياراتها وملاحظاتها، بلا أسعار.
     * حراري 80/58 أو A4، وتُطبع حسب إعداد «قائمة التجهيز» في صندوق الجهاز (مباشرة على طابعة أو معاينة يُختار فيها المقاس)
     */
    public function pickList(Request $request, OnlineOrder $order): View
    {
        $this->authorizeOrder($request, $order);
        $order->load('items.product:id,public_id,sku,storage', 'items.product.barcodes', 'items.product.units', 'branch.establishment', 'store', 'location');
        $a4 = $request->query('format') === 'a4';
        $width = $request->integer('width') === 58 ? 58 : 80;
        $url = fn (array $q) => route('online-orders.pick-list', $order).'?'.http_build_query($q);
        $formats = [
            ['label' => __('80 ملم'), 'url' => $url(['format' => 'thermal', 'width' => 80]), 'active' => ! $a4 && $width === 80],
            ['label' => __('58 ملم'), 'url' => $url(['format' => 'thermal', 'width' => 58]), 'active' => ! $a4 && $width === 58],
            ['label' => 'A4', 'url' => $url(['format' => 'a4']), 'active' => $a4],
        ];

        return view('online-orders.pick-list', ['order' => $order, 'a4' => $a4, 'width' => $width, 'formats' => $formats, 'est' => $order->branch->establishment]);
    }

    /** أسعار شركات الشحن عبر طرود للطلب (JSON لنافذة الشحن) */
    public function quotes(Request $request, OnlineOrder $order): JsonResponse
    {
        $this->authorizeOrder($request, $order);
        abort_unless($order->carrier && $order->status !== 'cancelled' && ! $order->awb, 404);

        return response()->json(['quotes' => $this->service->shippingQuotes($order), 'cur' => __('ر.س')]);
    }

    public function label(Request $request, OnlineOrder $order): Response|RedirectResponse|View
    {
        $this->authorizeOrder($request, $order);
        abort_unless($order->awb, 404);
        // ملف الشركة على رابطها: يُنزَّل مرة ويُحفظ عندنا (TAS-3779)، فيُطبع من النافذة أو على الطابعة كأي مستند من الموقع
        if ($order->label_path && str_starts_with($order->label_path, 'https://') && ! $this->keepLabel($order)) {
            return redirect()->away($order->label_path);
        }
        if ($order->label_path && Storage::disk('local')->exists($order->label_path)) {
            return response(Storage::disk('local')->get($order->label_path), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$order->awb.'.pdf"']);
        }
        $order->load('branch.establishment', 'store', 'items');

        // تبدأ الطباعة تلقائيًا مع ?autoprint=1 فقط (الإطار المخفي وصفحة مستقلة)، لا في نافذة المعاينة
        return view('online-orders.shipping-label', ['order' => $order, 'preview' => ! $request->boolean('autoprint')]);
    }

    /** نسخة محلية من ملف البوليصة (PDF) بدل رابط الشركة؛ false إن تعذر تنزيله أو لم يكن PDF، فيبقى الرابط */
    private function keepLabel(OnlineOrder $order): bool
    {
        try {
            $res = Http::timeout(15)->get($order->label_path);
        } catch (\Throwable) {
            return false;
        }
        if (! $res->successful() || ! str_starts_with($res->body(), '%PDF')) {
            return false;
        }
        $path = 'shipping-labels/'.$order->public_id.'.pdf';
        Storage::disk('local')->put($path, $res->body());
        $order->forceFill(['label_path' => $path])->save();

        return true;
    }

    public function action(Request $request, OnlineOrder $order, string $action): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $user = $request->user();
        // الطلب الرقمي يُلغى في أي حالة (TAS-3960)، والمفوتر منه مرتجع ورد مبلغ فيحتاج صلاحية المرتجع
        $digital = $action === 'cancel' && self::digitalOrder($order);
        abort_if($digital && $order->invoice_id && $user->cannot('return'), 403);
        match ($action) {
            'accept' => $this->service->accept($order, $user),
            'ready' => $this->service->ready($order, $user),
            'dispatch' => $this->service->dispatch($order, $user, $request->validate(['driver_id' => ['nullable', 'integer']])['driver_id'] ?? null),
            'assign' => $this->service->assign($order, $user, (int) $request->validate(['driver_id' => ['required', 'integer']])['driver_id']),
            'complete' => $this->complete($request, $order, $user),
            'deliver' => $this->service->deliver($order, $user, ...array_values($request->validate(['method' => ['required', 'in:cash,card'], 'payment_terminal_id' => ['nullable', 'integer', 'required_if:method,card']]) + ['payment_terminal_id' => null])),
            'cancel' => $digital
                ? app(DigitalRefunds::class)->cancel($order, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'], $user)
                : $this->service->cancel($order, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'], $user),
            'relocate' => $this->service->relocate($order, $user, (int) $request->validate(['location_id' => ['required', 'integer']])['location_id']),
            'ship' => $this->service->ship($order, $user, ...$request->validate(['awb' => ['nullable', 'string', 'max:60'], 'service' => ['nullable', 'string', 'max:40']])),
            'cancel-shipment' => $this->service->cancelShipment($order, $user),
            'track' => $this->service->track($order, $request->validate(['status' => ['nullable', Rule::in(array_keys(Carrier::STATUSES))]])['status'] ?? null),
        };
        $done = ['accept' => __('تم قبول الطلب وحجز الكمية.'), 'ready' => __('الطلب جاهز.'), 'dispatch' => __('الطلب مع المندوب.'), 'assign' => __('تم تعيين المندوب وإشعاره.'), 'deliver' => __('تم التسليم وصدرت الفاتورة.'), 'complete' => __('تم التسليم وصدرت الفاتورة.'), 'cancel' => __('تم إلغاء الطلب وفك الحجز.'), 'relocate' => __('حُوّل الطلب إلى موقع التجهيز الجديد.'), 'ship' => __('أُنشئت البوليصة، والطلب مع شركة الشحن.'), 'track' => __('حُدّثت حالة الشحنة.'), 'cancel-shipment' => __('أُلغيت الشحنة، والطلب جاهز للشحن من جديد.')];

        if ($action === 'relocate' && ! $user->canAccessBranch($order->fresh()->branch_id)) {
            return redirect()->route('online-orders.index')->with('status', $order->number.': '.$done[$action]);
        }

        // البوليصة تُطبع فور إصدارها على طابعة التطبيق أو طابعة الصندوق (TAS-3834)
        return back()->with('status', $order->number.': '.$done[$action])->with('print_label', $action === 'ship');
    }

    /** تسليم طلب فرع بلا محل وإصدار فاتورته على صندوق القناة (TAS-3923) */
    private function complete(Request $request, OnlineOrder $order, User $user): Invoice
    {
        $data = $request->validate(['method' => ['nullable', 'in:cash,transfer'], 'financial_account_id' => ['nullable', 'integer', 'required_if:method,transfer'],
            'reference' => ['nullable', 'string', 'max:60', 'required_if:method,transfer']]);

        return $this->service->complete($order, $user, $data['method'] ?? null, isset($data['financial_account_id']) ? (int) $data['financial_account_id'] : null, $data['reference'] ?? null);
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
            'registers' => $this->settleRegisters($branchIds),
            'settlements' => AccountTransfer::whereIn('id', OnlineOrder::whereIn('branch_id', $branchIds)->whereNotNull('driver_settlement_id')->distinct()->pluck('driver_settlement_id')
                ->merge(CashMovement::whereIn('branch_id', $branchIds)->whereNotNull('custody_transfer_id')->distinct()->pluck('custody_transfer_id')))
                ->with('from.custodian:id,public_id,name', 'to:id,name', 'user:id,public_id,name')->latest()->take(15)->get(),
        ]);
    }

    /**
     * أين تُستلم العهدة: صناديق المحل بوردية مفتوحة، وفي فرع بلا محل نقدية الفرع عبر صندوق القناة بلا وردية (TAS-3923)
     *
     * @return \Illuminate\Support\Collection<int, CashRegister>
     */
    private function settleRegisters($branchIds, bool $open = true)
    {
        $branches = Branch::whereIn('id', $branchIds)->get();
        $shops = CashRegister::whereIn('branch_id', $branches->filter->hasChannel('shop')->pluck('id'))->where('is_active', true)
            ->when($open, fn ($q) => $q->whereHas('openSession'))->with('branch:id,public_id,name')->get();

        return $shops->concat($branches->filter(fn (Branch $b) => ! $b->hasChannel('shop') && ($b->hasChannel('store') || $b->hasChannel('menu')))->map(fn (Branch $b) => CashRegister::forOrders($b)->setRelation('branch', $b)->load('cashAccount:id,name')));
    }

    public function settle(Request $request, User $driver): RedirectResponse
    {
        $user = $request->user();
        abort_unless($driver->establishment_id === $user->establishment_id, 404);
        $data = $request->validate(['cash_register_id' => ['required', 'integer'], 'orders' => ['array', 'required_without:payments'], 'orders.*' => ['integer'], 'payments' => ['array'], 'payments.*' => ['integer']],
            ['orders.required_without' => __('اختر الطلبات أو التحصيلات التي استلمت نقدها.')]);
        $register = $this->settleRegisters($user->branchIds(), false)->firstWhere('id', (int) $data['cash_register_id']) ?? abort(404);
        $transfer = $this->service->settle($driver, $register, array_map('intval', $data['orders'] ?? []), $user, array_map('intval', $data['payments'] ?? []));

        return redirect()->route('online-orders.drivers')->with('status', __('استلمت :amount من :driver في :register — سند :number.', ['amount' => number_format((float) $transfer->amount, 2), 'driver' => $driver->name, 'register' => $register->is_channel ? ($register->cashAccount?->name ?? __('النقدية')) : $register->name, 'number' => $transfer->number]));
    }

    /** التحصيل من نقطة البيع (نفس شكل تحصيل طلبات الموظفين) */
    public function invoice(Request $request, OnlineOrder $order): JsonResponse
    {
        $this->authorizeOrder($request, $order);
        $data = $request->validate([
            'cash_register_id' => ['required', 'integer'],
            'party_id' => ['nullable', 'integer'],
            'type' => ['nullable', 'in:simplified,standard'],
            'payments.*.method' => ['required', Rule::in([...SaleService::METHODS, 'online'])],
            'items' => ['nullable', 'array'], 'items.*.product_id' => ['nullable', 'integer'], 'items.*.serials' => ['nullable', 'array'], 'items.*.serials.*' => ['string', 'max:60'],
            ...array_intersect_key(PosController::saleRules(), array_flip(['payments', 'payments.*.amount', 'payments.*.payment_terminal_id', 'payments.*.terminal_transaction', 'payments.*.financial_account_id', 'payments.*.reference', 'payments.*.gift_card', 'payments.*.gift_card_pin'])),
        ]);
        $register = CashRegister::forUser($request->user())->findOrFail($data['cash_register_id']);
        $data['payments'] = array_values(array_filter($data['payments'], fn ($p) => $p['method'] !== 'online')); // المدفوع في المتجر يضيفه الخادم من دفعته
        $invoice = $this->service->invoice($order, $register, $data['payments'], $request->user(), array_filter([
            'party_id' => $data['party_id'] ?? null, 'type' => $data['type'] ?? null,
            'serials' => collect($data['items'] ?? [])->filter(fn ($i) => ! empty($i['serials']))->mapWithKeys(fn ($i) => [(int) $i['product_id'] => $i['serials']])->all(),
        ]));

        return response()->json(PosController::invoicePayload($invoice), 201);
    }

    /** تسليم عمل الطلب للعميل (BUG-4238): ملف أو رابط أو نص يظهر في صفحة طلبه، ويصله تنبيه */
    public function deliverableStore(Request $request, OnlineOrder $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $kind = $request->input('kind');
        $data = $request->validate([
            'kind' => ['required', 'in:file,link,text'],
            'item' => ['nullable', 'integer'],
            'name' => ['nullable', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:500'],
            'file' => [Rule::requiredIf($kind === 'file'), 'nullable', 'file', 'max:'.OrderDeliverables::FILE_KB, 'extensions:'.implode(',', McpUpload::FILE_EXT)],
            'link' => [Rule::requiredIf($kind === 'link'), 'nullable', 'url:https', 'max:500'],
            'body' => [Rule::requiredIf($kind === 'text'), 'nullable', 'string', 'max:20000'],
        ]);
        $d = OrderDeliverables::add($order, $data, $kind === 'file' ? $request->file('file') : null, ['user_id' => $request->user()->id]);

        return back()->with('status', __('سُلِّم «:name» للعميل، ويجده في صفحة طلبه.', ['name' => $d->name]));
    }

    public function deliverableDestroy(Request $request, OnlineOrder $order, int $deliverable): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        OrderDeliverables::remove($order->deliverables()->findOrFail($deliverable));

        return back()->with('status', __('حُذف ما سُلِّم، ولم يعد يظهر للعميل.'));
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
            'stores' => OnlineStore::with('branch', 'location', 'zones')->where('establishment_id', $user->establishment_id)->shops()->withCount(['orders', 'orders as open_count' => fn ($q) => $q->whereIn('status', ['new', ...OnlineOrder::HOLDING])])->get(),
            'branches' => $user->establishment->branches()->with(['locations' => fn ($q) => $q->where('is_active', true)])->where('is_active', true)->get(),
        ]);
    }

    /** السلال المتروكة (TAS-2754): المتروكة والمستعادة لكل متجر فيه الإضافة، مع إحصاءات الفترة والتذكير */
    public function abandonedCarts(Request $request): View
    {
        $est = $request->user()->establishment_id;
        $all = OnlineStore::with('establishment')->where('establishment_id', $est)->orderBy('id')->get();
        $stores = $all->filter(fn (OnlineStore $s) => StoreCarts::on($s))->keyBy('id');
        $store = $stores->get((int) $request->query('store'));
        $tab = in_array($request->query('tab'), ['abandoned', 'recovered', 'active'], true) ? $request->query('tab') : 'abandoned';
        $days = in_array((int) $request->query('days'), [7, 30, 90], true) ? (int) $request->query('days') : 30;
        $ids = $store ? [$store->id] : $stores->keys()->all();
        $since = now()->subDays($days);
        $base = fn () => StoreCart::whereIn('online_store_id', $ids);
        $stats = [
            'abandoned' => $base()->whereNotNull('abandoned_at')->where('abandoned_at', '>=', $since)->count(),
            'open' => $base()->whereNull('online_order_id')->whereNotNull('abandoned_at')->sum('total'),
            'recovered' => $base()->whereNotNull('recovered_at')->where('recovered_at', '>=', $since)->count(),
            'recovered_total' => $base()->whereNotNull('recovered_at')->where('recovered_at', '>=', $since)->sum('recovered_total'),
            'reminded' => $base()->where('reminders', '>', 0)->where('abandoned_at', '>=', $since)->count(),
        ];
        $stats['rate'] = $stats['abandoned'] ? round($stats['recovered'] / $stats['abandoned'] * 100) : 0;
        $counts = [
            'abandoned' => $base()->whereNull('online_order_id')->whereNotNull('abandoned_at')->count(),
            'recovered' => $base()->whereNotNull('recovered_at')->count(),
            'active' => $base()->whereNull('online_order_id')->whereNull('abandoned_at')->count(),
        ];
        $carts = $base()->with('party:id,name,phone', 'order:id,public_id,number', 'store.establishment')
            ->when($tab === 'abandoned', fn ($q) => $q->whereNull('online_order_id')->whereNotNull('abandoned_at')->orderByDesc('last_activity_at'))
            ->when($tab === 'recovered', fn ($q) => $q->whereNotNull('recovered_at')->orderByDesc('recovered_at'))
            ->when($tab === 'active', fn ($q) => $q->whereNull('online_order_id')->whereNull('abandoned_at')->orderByDesc('last_activity_at'))
            ->paginate(25)->withQueryString();

        return view('online-stores-carts', ['all' => $all, 'stores' => $stores, 'store' => $store, 'tab' => $tab, 'days' => $days, 'stats' => $stats, 'counts' => $counts, 'carts' => $carts,
            'codes' => StoreCarts::codes($est), 'smsOn' => \App\Services\OwnSms::available($est),
            // رصيد الرسائل وحد رموز التحقق المجاني ظاهران هنا (TAS-3778)، مع حال الرموز حين ينفد الرصيد
            'sms' => ['balance' => MessageCredits::balance($est), 'price' => MessageCredits::price('sms'), 'today' => MessageCredits::basicToday($est),
                'limits' => MessageCredits::basicLimits($est), 'blocked' => $stores->first() && StoreCustomers::codesBlocked($stores->first())]]);
    }

    /** إعدادات السلة المتروكة للمتجر: مدة الترك، والتذكير التلقائي، وكود الخصم */
    public function cartRecovery(Request $request, OnlineStore $store): RedirectResponse
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id, 404);
        $data = $request->validate([
            'delay' => ['required', 'integer', Rule::in(StoreCarts::DELAYS)],
            'auto' => ['required', 'integer', 'in:0,1,2'],
            'second' => ['required', 'integer', 'min:1', 'max:168'],
            'code' => ['nullable', 'string', Rule::exists('promotions', 'code')->where('establishment_id', $store->establishment_id)],
        ]);
        $store->update(['cart_recovery' => ['delay' => (int) $data['delay'], 'auto' => (int) $data['auto'], 'second' => (int) $data['second'], 'code' => $data['code'] ?: null]]);

        return back()->with('status', __('حُفظت إعدادات السلة المتروكة.'));
    }

    /** تذكير العميل بسلته: رسالة نصية الآن، أو واتساب يفتح من جهاز التاجر برسالة جاهزة */
    public function remindCart(Request $request, int $cart): RedirectResponse
    {
        $cart = StoreCart::with('store.establishment', 'party')->findOrFail($cart);
        abort_if($cart->store->establishment_id !== $request->user()->establishment_id, 404);
        $via = $request->validate(['via' => ['required', 'in:sms,whatsapp']])['via'];
        if ($cart->online_order_id) {
            return back()->with('warning', __('طلب العميل هذه السلة، فلا حاجة للتذكير.'));
        }
        if ($cart->reminders >= StoreCarts::MAX_REMINDERS) {
            return back()->with('warning', __('وصلت هذه السلة إلى الحد الأقصى للتذكير (:n مرات).', ['n' => StoreCarts::MAX_REMINDERS]));
        }
        if ($via === 'whatsapp') {
            $url = StoreCarts::whatsapp($cart);
            if (! $url) {
                return back()->with('error', __('جوال العميل غير صالح للتذكير.'));
            }
            StoreCarts::remind($cart, 'whatsapp');

            return redirect()->away($url);
        }

        return StoreCarts::remind($cart, 'sms')
            ? back()->with('status', __('أُرسل التذكير إلى :phone.', ['phone' => $cart->party->phone]))
            : back()->with('error', Outbox::canSend($cart->store->establishment_id, 'abandoned_cart') ? __('تعذّر إرسال الرسالة. تأكد من ضبط مزوّد الرسائل أو استخدم واتساب.') : __('رصيد الرسائل لا يكفي. اشحن الرصيد من «رصيد الرسائل» أو استخدم واتساب.'));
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

    /** مشتركو العروض من النوافذ المنبثقة (TAS-2833): بحث بالجوال أو الاسم، وتصدير CSV، وإلغاء الاشتراك */
    public function subscribers(Request $request): View|StreamedResponse
    {
        $est = $request->user()->establishment_id;
        $stores = OnlineStore::where('establishment_id', $est)->orderBy('id')->get()->keyBy('id');
        $store = $stores->get((int) $request->query('store'));
        $q = trim((string) $request->query('q'));
        $status = in_array($request->query('status'), ['active', 'off'], true) ? $request->query('status') : 'active';
        $query = StoreSubscriber::with('party')->whereIn('online_store_id', $store ? [$store->id] : $stores->keys())
            ->when($status === 'active', fn ($w) => $w->whereNull('unsubscribed_at'), fn ($w) => $w->whereNotNull('unsubscribed_at'))
            ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('phone', 'like', '%'.$q.'%')->orWhereHas('party', fn ($p) => $p->where('name', 'like', '%'.$q.'%'))))
            ->latest('id');
        $tz = config('app.display_timezone');
        if ($request->query('export') === 'csv') {
            return response()->streamDownload(function () use ($query, $stores, $tz) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, [__('الجوال'), __('العميل'), __('المصدر'), __('المتجر'), __('تاريخ الاشتراك')]);
                $query->chunk(500, function ($rows) use ($out, $stores, $tz) {
                    foreach ($rows as $r) {
                        fputcsv($out, [$r->phone, $r->party?->name, $r->source_title, $stores[$r->online_store_id]->name ?? '', $r->created_at->timezone($tz)->format('Y-m-d H:i')]);
                    }
                });
                fclose($out);
            }, 'subscribers-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }
        $base = StoreSubscriber::whereIn('online_store_id', $store ? [$store->id] : $stores->keys());

        return view('online-stores-subscribers', ['stores' => $stores, 'store' => $store, 'q' => $q, 'status' => $status, 'rows' => $query->paginate(50)->withQueryString(),
            'active' => (clone $base)->whereNull('unsubscribed_at')->count(), 'week' => (clone $base)->whereNull('unsubscribed_at')->where('created_at', '>=', now()->subDays(7))->count(),
            'off' => (clone $base)->whereNotNull('unsubscribed_at')->count()]);
    }

    public function unsubscribe(Request $request, StoreSubscriber $subscriber): RedirectResponse
    {
        abort_unless($subscriber->store?->establishment_id === $request->user()->establishment_id, 404);
        StorePopups::unsubscribe($subscriber);

        return back()->with('status', __('أُلغي اشتراك :phone.', ['phone' => $subscriber->phone]));
    }

    public function saveStore(Request $request, ?OnlineStore $store = null): RedirectResponse
    {
        $est = $request->user()->establishment;
        abort_if($store && $store->establishment_id !== $est->id, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'slug' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('online_stores', 'slug')->ignore($store?->id)],
            // المتجر فرع «متجر إلكتروني» (TAS-3866): فرع جديد باسمه (new)، أو فرع إلكتروني لا متجر عليه، أو فرعه الحالي
            'branch_id' => ['required', $request->input('branch_id') === 'new' ? 'in:new' : 'integer', Rule::when($request->input('branch_id') !== 'new', [Rule::exists('branches', 'id')->where('establishment_id', $est->id)->whereNull('deleted_at')])],
            // موقع التجهيز من مخزون أي فرع للمنشأة: المتجر بلا مقر يُجهَّز من المحل
            'location_id' => ['required', 'integer', Rule::exists('locations', 'id')->whereIn('branch_id', $est->branches()->pluck('id')->all())],
            'stock_source' => ['nullable', Rule::in(array_keys(OnlineStore::STOCK_SOURCES))],
            'reserve_on' => ['nullable', Rule::in(array_keys(OnlineStore::RESERVE_ON))],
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
            // يُطلب صراحة مع الاستلام حين يأتي من النافذة (TAS-3771)، ومن لا يرسله يبقى كما هو
            'prep_minutes' => ['nullable', Rule::requiredIf(fn () => $request->has('prep_minutes') && $request->boolean('pickup')), 'integer', 'min:0', 'max:1440'],
            'state' => ['nullable', Rule::in(array_keys(OnlineStore::STATES))],
            'login_at' => ['nullable', 'in:start,confirm'],
            'order_updates' => ['nullable', 'array'],
            'order_updates.*.text' => ['nullable', 'string', 'max:300'],
        ], ['slug.regex' => __('الرابط حروف إنجليزية صغيرة وأرقام وشرطة فقط.')]);
        $data += ['is_active' => $request->boolean('is_active'), 'pickup' => $request->boolean('pickup'), 'delivery' => $request->boolean('delivery'), 'own_delivery' => $request->boolean('own_delivery', true), 'require_login' => $request->boolean('require_login'),
            // سياسة تعديل الطلب: ما يستطيعه العميل في صفحة طلبه قبل التجهيز
            'customer_cancel_items' => $request->boolean('customer_cancel_items', true), 'customer_cancel_order' => $request->boolean('customer_cancel_order', true), 'customer_notes' => $request->boolean('customer_notes', true)];
        $data['login_at'] = $request->input('login_at') === 'confirm' ? 'confirm' : 'start'; // وقت التحقق من جوال العميل (TAS-3778)
        // رسائل حالة الطلب للعميل (TAS-3280): تُحفظ حين ترسلها النافذة فقط
        if ($request->has('order_updates')) {
            $data['order_updates'] = OrderUpdates::clean((array) $request->input('order_updates'));
        } else {
            unset($data['order_updates']);
        }
        // حالة المتجر (TAS-2920): مفتوح أو مغلق مؤقتًا أو صيانة، و«يستقبل طلبات» القديم = مفتوح أو مغلق
        $data = array_merge($data, OnlineStore::stateFields($data['state'] ?? ($data['is_active'] ? 'open' : 'closed')));
        unset($data['state']);
        $wasOpen = $store?->state() === 'open';
        if (! $data['pickup'] && ! $data['delivery']) {
            return back()->withErrors(['pickup' => __('فعّل الاستلام أو التوصيل على الأقل.')])->withInput();
        }
        $data['stock_source'] ??= 'location';
        // ما ثبّتته المنصة لا يغيّره التاجر (الحقل مخفي عنه)
        if (OnlineStore::reserveLockFor($request->user()->establishment) || ! isset($data['reserve_on'])) {
            unset($data['reserve_on']);
        }
        // النافذة ترسل المواقع المؤشَّرة (يُباع منها)، والمستثنى = بقية مواقع المنشأة
        if ($request->boolean('stock_included_sent')) {
            $all = Location::whereIn('branch_id', $est->branches()->pluck('id'))->where('type', '!=', 'service_center')->pluck('id')->map(fn ($id) => (int) $id)->all();
            $data['stock_excluded'] = array_values(array_diff($all, array_map('intval', $data['stock_included'] ?? [])));
        }
        unset($data['stock_included']);
        $data['stock_excluded'] = array_values(array_diff(array_map('intval', $data['stock_excluded'] ?? []), [(int) $data['location_id']])) ?: null; // موقع التجهيز لا يُستثنى
        $data['delivery_fee'] = (float) ($data['delivery_fee'] ?? 0);
        $data['min_order'] = (float) ($data['min_order'] ?? 0);
        if ($request->has('prep_minutes') || ! $store) {
            $data['prep_minutes'] = isset($data['prep_minutes']) ? (int) $data['prep_minutes'] : null; // بلا افتراضي: لا يُعرض للعميل قبل ضبطه
        } else {
            unset($data['prep_minutes']);
        }
        if (filled($data['phone'] ?? null)) {
            $data['phone'] = OnlineOrderService::phone($data['phone']) ?? $data['phone'];
        }
        // المتجر الإلكتروني فرع مستقل في المنشأة (TAS-3866): فرع جديد باسمه، أو فرع «متجر إلكتروني» لا متجر عليه.
        // المتجر القائم يبقى على فرعه، ولو كان محلًا
        if ($data['branch_id'] !== 'new' && (int) $data['branch_id'] !== (int) $store?->branch_id && ! StoreBranch::isFree(Branch::findOrFail($data['branch_id']), $store)) {
            return back()->withErrors(['branch_id' => __('كل متجر إلكتروني فرع: اختر «فرع جديد للمتجر»، أو فرعًا فيه قناة «متجر إلكتروني» لا متجر عليه.')])->withInput();
        }
        DB::transaction(function () use (&$store, &$data, $est) {
            $data['branch_id'] === 'new' && $data['branch_id'] = StoreBranch::create($est, $data['name'])->id;
            // أول متجر لمنشأة لها «حساب دفع» داخلي (TAS-3233) يأخذ سجله، فتبقى إعدادات الدفع والمحفظة كما هي
            $store ??= PaymentAccount::hidden($est);
            $store ? $store->update($data + ['payment_only' => false]) : OnlineStore::create($data + ['establishment_id' => $est->id]);
        });
        $sent = $store && ! $wasOpen ? StoreOpenAlerts::notify($store) : 0;

        return redirect()->route('online-stores.index')->with('status', $sent ? __('تم حفظ المتجر، وأُبلغ :n ممن طلبوا التنبيه بالافتتاح.', ['n' => $sent]) : __('تم حفظ المتجر.'));
    }

    /** صفحة الصيانة التي يراها العملاء حين يكون المتجر في «صيانة»، وحالة المتجر، ومن ينتظرون الافتتاح (TAS-2920) */
    public function maintenance(Request $request, OnlineStore $store): View
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id, 404);

        return view('online-store-maintenance', [
            'store' => $store,
            'page' => $store->maintenancePage(),
            'waiting' => $store->openAlerts()->whereNull('notified_at')->count(),
            'alerts' => $store->openAlerts()->latest('id')->limit(50)->get(),
        ]);
    }

    public function saveMaintenance(Request $request, OnlineStore $store): RedirectResponse
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id, 404);
        $d = $request->validate([
            'state' => ['required', Rule::in(array_keys(OnlineStore::STATES))],
            'title' => ['nullable', 'string', 'max:120'], 'title_en' => ['nullable', 'string', 'max:120'],
            'text' => ['nullable', 'string', 'max:1000'], 'text_en' => ['nullable', 'string', 'max:1000'],
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'return_at' => ['nullable', 'date'],
            'phone' => ['nullable', 'string', 'max:20'], 'whatsapp' => ['nullable', 'string', 'max:20'],
        ], ['image.max' => __('الصورة أكبر من 8 ميغابايت.')]);
        $old = $store->maintenancePage();
        $page = [
            'title' => $d['title'] ?? null, 'title_en' => $d['title_en'] ?? null, 'text' => $d['text'] ?? null, 'text_en' => $d['text_en'] ?? null,
            'image' => $old['image'], 'logo' => $request->boolean('logo'), 'countdown' => $request->boolean('countdown'), 'notify' => $request->boolean('notify'),
            'return_at' => filled($d['return_at'] ?? null) ? Carbon::parse($d['return_at'])->format('Y-m-d H:i') : null,
            'phone' => filled($d['phone'] ?? null) ? (OnlineOrderService::phone($d['phone']) ?? $d['phone']) : null,
            'whatsapp' => filled($d['whatsapp'] ?? null) ? (OnlineOrderService::phone($d['whatsapp']) ?? $d['whatsapp']) : null,
        ];
        if ($request->hasFile('image') || $request->boolean('remove_image')) {
            if ($old['image']) {
                Storage::disk('local')->delete($old['image']);
            }
            $page['image'] = $request->hasFile('image') ? ProductImage::storeBanner($store->establishment_id, $request->file('image')) : null;
        }
        $wasOpen = $store->state() === 'open';
        $store->update(['maintenance_page' => $page] + OnlineStore::stateFields($d['state']));
        $sent = ! $wasOpen ? StoreOpenAlerts::notify($store) : 0;

        return redirect()->route('online-stores.maintenance', $store)->with('status', $sent ? __('تم الحفظ، وأُبلغ :n ممن طلبوا التنبيه بالافتتاح.', ['n' => $sent]) : __('تم الحفظ.'));
    }

    /** تصميم رئيسية المتجر: ترتيب الأقسام وإظهارها وعناوينها، وشريط الإعلان، والبنرات، والأصناف المميزة */
    public function design(Request $request, OnlineStore $store): View
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id, 404);
        $products = OnlineOrderService::catalogQuery($store)->with('parent:id,name')->orderBy('name')->get(['id', 'public_id', 'name', 'parent_id', 'variant_values']);
        // قسم الصفحة (TAS-2862): سطح المكتب أو الجوال أو «عام»، والروابط القديمة ?tab= تذهب إلى قسمها
        $general = ['style', 'featured', 'footer', 'cart', 'checkout', 'popups', 'pages'];
        $device = $request->query('device');
        $device = in_array($device, ['desktop', 'mobile', 'general'], true) ? $device : (in_array($request->query('tab'), $general, true) ? 'general' : ($request->query('tab') === 'nav' ? 'mobile' : 'desktop'));
        $panels = $device === 'general' ? $general : array_merge(['home', 'categories', 'listing', 'product', 'icons'], $device === 'mobile' ? ['nav'] : []);
        $design = $store->designed($device === 'general' ? null : $device);
        // صف الأقسام: الأقسام التي فيها منتجات في المتجر، بترتيب التاجر ثم البقية بترتيبها في الكتالوج
        // عدد كل قسم يشمل فروعه (TAS-2788)، والقائمة بترتيب الشجرة مع مسار القسم
        $direct = OnlineOrderService::catalogQuery($store)->whereNotNull('category_id')->selectRaw('category_id, count(distinct coalesce(parent_id, id)) as n')->reorder()->groupBy('category_id')->pluck('n', 'category_id'); // المتغيرات بطاقة واحدة كما في المتجر
        $counts = [];
        foreach (CategoryTree::ancestorsOf($direct->keys()->all()) as $id => $chain) {
            foreach ($chain as $a) {
                $counts[$a] = ($counts[$a] ?? 0) + $direct[$id];
            }
        }
        $saved = collect($design['catrow']['items'])->keyBy('cat');
        $cats = CategoryTree::flat($store->establishment_id)
            ->map(fn ($c) => ['cat' => $c->public_id, 'name' => $c->label(), 'path' => $c->path_label, 'depth' => (int) $c->depth, 'count' => (int) ($counts[$c->id] ?? 0),
                'image' => $saved[$c->public_id]['image'] ?? null, 'own' => $c->imageUrl(), 'on' => $saved[$c->public_id]['on'] ?? true])
            ->sortBy(fn ($c) => ($i = $saved->keys()->search($c['cat'])) === false ? 1000 : $i)->values();

        return view('online-store-design', ['store' => $store, 'design' => $design, 'cats' => $cats, 'pages' => $store->pages()->get(), 'pageStats' => StoreLanding::stats($store),
            'device' => $device, 'panels' => $panels, 'jump' => in_array($request->query('tab'), $panels, true) ? $request->query('tab') : null,
            'branches' => Branch::where('establishment_id', $store->establishment_id)->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'products' => $products->map(fn ($p) => ['id' => $p->id, 'pid' => $p->public_id, 'name' => $p->parent ? $p->parent->name.' — '.$p->variantLabel() : $p->name])]);
    }

    public function saveDesign(Request $request, OnlineStore $store): RedirectResponse
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id, 404);
        // قسم الجهاز (TAS-2862): يُحفظ لذلك الجهاز وحده، و«عام» يحفظ المشترك
        $device = isset(OnlineStore::DESIGN_DEVICES[$request->input('device')]) ? $request->input('device') : null;
        $before = (array) ($store->design ?? []);
        $live = $store;
        $store = clone $live;
        $store->design = $live->rawDesign($device);
        $link = ['nullable', 'string', 'max:300', 'regex:#^(https?://|/)#i'];
        if (is_array($social = $request->input('footer.social'))) { // اسم المستخدم يصير رابط الحساب (TAS-2785)
            $request->merge(['footer' => ['social' => collect($social)->map(fn ($v, $k) => is_string($v) ? SocialBrand::profileUrl((string) $k, $v) : $v)->all()] + $request->input('footer')]);
        }
        $data = $request->validate([
            'sections' => ['nullable', 'array'],
            // وأقسام المحرر المرئي المضافة (TAS-3757) بمفتاح b:<id>: تُرتَّب هنا ويبقى محتواها كما حُفظ
            'sections.*.key' => ['required', 'string', function ($attr, $v, $fail) {
                if (! isset(OnlineStore::SECTIONS[$v]) && ! preg_match('/^b:[a-z0-9]{6,12}$/', (string) $v)) {
                    $fail(__('validation.in', ['attribute' => $attr]));
                }
            }],
            'sections.*.on' => ['nullable', 'boolean'],
            'sections.*.removed' => ['nullable', 'boolean'],
            'sections.*.title' => ['nullable', 'string', 'max:60'], 'sections.*.title_en' => ['nullable', 'string', 'max:60'],
            'sections.*.subtitle' => ['nullable', 'string', 'max:120'], 'sections.*.subtitle_en' => ['nullable', 'string', 'max:120'],
            'announcement_text' => ['nullable', 'string', 'max:160'],
            'announcement_link' => $link,
            'banners' => ['nullable', 'array', 'max:'.OnlineStore::MAX_BANNERS],
            'banners.*.keep' => ['nullable', 'string', 'max:40'],
            'banners.*.file' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'banners.*.title' => ['nullable', 'string', 'max:80'],
            'banners.*.subtitle' => ['nullable', 'string', 'max:140'],
            'banners.*.link' => $link,
            'banners.*.remove' => ['nullable', 'boolean'],
            'banners.*.mobile_file' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'banners.*.remove_mobile' => ['nullable', 'boolean'],
            'banners.*.starts_at' => ['nullable', 'date'],
            'banners.*.ends_at' => ['nullable', 'date'],
            'announcements' => ['nullable', 'array', 'max:'.OnlineStore::MAX_ANNOUNCEMENTS],
            'announcements.*.text' => ['nullable', 'string', 'max:160'],
            'announcements.*.text_en' => ['nullable', 'string', 'max:160'],
            'announcements.*.link' => $link,
            'announcements.*.brand' => ['nullable', 'boolean'],
            'announcements.*.tone' => ['nullable', 'in:accent'],
            'announcements.*.bg' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'announcements.*.fg' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'announcements.*.starts_at' => ['nullable', 'date'],
            'announcements.*.ends_at' => ['nullable', 'date'],
            'announce_mode' => ['nullable', Rule::in(array_keys(OnlineStore::ANNOUNCE_MODES))],
            'announce_shape' => ['nullable', Rule::in(array_keys(OnlineStore::ANNOUNCE_SHAPES))],
            'announce_close' => ['nullable', 'boolean'],
            'announcements.*.cta' => ['nullable', 'string', 'max:30'],
            'announcements.*.cta_en' => ['nullable', 'string', 'max:30'],
            ...$this->heroRules(), ...$this->lookRules(),
            'featured' => ['nullable', 'array', 'max:'.OnlineStore::MAX_FEATURED],
            'featured.*' => ['integer'],
            'branches_shown' => ['nullable', 'array'],
            'branches_shown.*' => ['integer'],
            'branches_page.view' => ['nullable', Rule::in(array_keys(OnlineStore::BRANCH_VIEWS))],
            'branches_page.wa_text' => ['nullable', 'string', 'max:300'],
            ...$this->catRowRules(), ...$this->footerRules(), ...$this->bottomNavRules(), ...$this->checkoutRules(), ...$this->cartRules(), ...$this->iconRules(), ...$this->buyBarRules(), ...$this->popupRules(),
        ], ['announcement_link.regex' => __('الرابط يبدأ بـ https:// أو /.'), 'banners.*.link.regex' => __('الرابط يبدأ بـ https:// أو /.'), 'banners.*.file.max' => __('الصورة أكبر من 8 ميغابايت.'), 'banners.*.mobile_file.max' => __('الصورة أكبر من 8 ميغابايت.'), 'announcements.*.link.regex' => __('الرابط يبدأ بـ https:// أو /.'), 'popups.*.link.regex' => __('الرابط يبدأ بـ https:// أو /.'), 'popups.*.file.max' => __('الصورة أكبر من 8 ميغابايت.'),
            ...collect(OnlineStore::SOCIALS)->mapWithKeys(fn ($l, $k) => ["footer.social.$k.regex" => __('اكتب اسم حسابك في :name أو رابط الحساب كاملًا.', ['name' => __($l)]),
                "footer.social.$k.max" => __('رابط :name طويل جدًا.', ['name' => __($l)])])->all()]);
        $this->assertPeriods($data);

        $old = collect($store->designed()['banners'])->keyBy(fn ($b) => basename($b['image']));
        $banners = [];
        $bannersSent = $request->has('hero_form') || $request->has('banners');
        foreach ($bannersSent ? $data['banners'] ?? [] : $old->values()->all() as $i => $b) {
            if (! $bannersSent) { // بلا قسم البنرات في الطلب تبقى كما هي
                $banners[] = $b;

                continue;
            }
            $kept = $old[$b['keep'] ?? ''] ?? null;
            if (! empty($b['remove'])) {
                continue;
            }
            $file = $request->file("banners.$i.file");
            $image = $file ? ProductImage::storeBanner($store->establishment_id, $file) : $kept['image'] ?? null;
            // صورة الجوال (TAS-3771): اختيارية، تظهر على الشاشات الضيقة بدل صورة سطح المكتب
            $mobileFile = $request->file("banners.$i.mobile_file");
            $mobile = $mobileFile ? ProductImage::storeBanner($store->establishment_id, $mobileFile) : (empty($b['remove_mobile']) ? $kept['mobile_image'] ?? null : null);
            if ($image) {
                $banners[] = ['image' => $image, 'mobile_image' => $mobile, 'title' => $b['title'] ?? null, 'subtitle' => $b['subtitle'] ?? null, 'link' => $b['link'] ?? null,
                    'starts_at' => $this->riyadhTime($b['starts_at'] ?? null), 'ends_at' => $this->riyadhTime($b['ends_at'] ?? null)];
            }
        }

        $popups = $request->has('pp_form') ? $this->popupsFrom($request, $store, $data['popups'] ?? []) : ($store->design['popups'] ?? []);

        $ids = OnlineOrderService::catalogQuery($store)->whereIn('id', $data['featured'] ?? [])->pluck('id')->all();
        $design = [
            'sections' => ! isset($data['sections']) ? ($store->design['sections'] ?? []) : $this->sectionsFrom($data['sections'], (array) ($store->design['sections'] ?? [])),
            'announcement' => $request->has('announcement_text') ? ['text' => $data['announcement_text'] ?? null, 'link' => $data['announcement_link'] ?? null] : ($store->design['announcement'] ?? null),
            // أشرطة الإعلان (TAS-2802): من النموذج الجديد، أو الحقل القديم الواحد، وإلا تبقى كما هي
            'announcements' => $request->has('an_form') ? $this->announcementsFrom($data['announcements'] ?? [])
                : ($request->has('announcement_text') ? $this->announcementsFrom([['text' => $data['announcement_text'] ?? null, 'link' => $data['announcement_link'] ?? null, 'brand' => 1]]) : $store->designed()['announcements']),
            'announce_mode' => $data['announce_mode'] ?? $store->designed()['announce_mode'],
            'banners' => $banners,
            'hero' => $request->has('hero_form') ? $this->heroFrom($data) : ($store->design['hero'] ?? null),
            // الواجهة الرئيسية وعبارات الخدمات والرأس (لكل جهاز) والخلفية والخطوط (مشتركة) (TAS-2923)
            'intro' => $request->has('intro_form') ? $this->introFrom($request, $store, $data['intro'] ?? []) : ($store->design['intro'] ?? null),
            'perks' => $request->has('perks_form') ? $this->perksFrom($data['perks'] ?? []) : ($store->design['perks'] ?? null),
            // الشاشة الافتتاحية (TAS-3838)
            'splash' => $request->has('splash_form') ? $this->splashFrom($request, $store, $data['splash'] ?? []) : ($store->design['splash'] ?? null),
            'steps' => $request->has('steps_form') ? StoreLook::steps($data['steps'] ?? []) : ($store->design['steps'] ?? null),
            'header' => $request->has('header_form') ? StoreLook::header(self::colorsFrom($data['header'] ?? [], ['bg', 'fg', 'bg_dark', 'fg_dark']) + ['name' => $request->boolean('header.name'), 'search' => $request->boolean('header.search')]) : ($store->design['header'] ?? null),
            'style' => $request->has('style_form') ? StoreLook::style(['font_file' => $this->fontFrom($request, $store)] + self::colorsFrom($data['style'] ?? [], ['bg', 'bg_dark'])) : ($store->design['style'] ?? null),
            'featured' => ! $request->has('featured_form') && ! $request->has('featured') ? ($store->design['featured'] ?? []) : array_values(array_filter(array_map('intval', $data['featured'] ?? []), fn ($id) => in_array($id, $ids, true))),
            // الفروع غير المختارة تُخفى من «التوفر في الفروع» في صفحة المنتج (بلا الحقل = كما هي)
            // صفحة مواقع الفروع (TAS-2917): العرض والرسالة الجاهزة لواتساب
            'branches_page' => $request->has('branches_page_form') ? OnlineStore::branchesPageDesign($data['branches_page'] ?? []) : ($store->design['branches_page'] ?? null),
            'hidden_branches' => $request->has('branches_form') ? Branch::where('establishment_id', $store->establishment_id)->whereNotIn('id', array_map('intval', $data['branches_shown'] ?? []))->pluck('id')->all() : $store->designed()['hidden_branches'],
            // صف الأقسام والتذييل (TAS-2785): بلا حقولهما في الطلب يبقيان كما هما
            'catrow' => $request->has('catrow_form') ? $this->saveCatRow($request, $store, $data) : ($store->design['catrow'] ?? null),
            'footer' => $request->has('footer_form') ? $this->footerFrom($data['footer'] ?? []) : ($store->design['footer'] ?? null),
            // شريط التنقل السفلي (TAS-2804)
            'bottomnav' => $request->has('bnav_form') ? $this->bottomNavFrom($data['bnav'] ?? []) : ($store->design['bottomnav'] ?? null),
            // قائمة الجوال وزرها البارز (TAS-3950)
            'menu' => $request->has('bnav_form') ? $this->menuFrom($data['menu'] ?? []) : ($store->design['menu'] ?? null),
            // صفحة السلة (TAS-2756)
            'cart' => $request->has('ct_form') ? $this->cartFrom($data['ct'] ?? []) : ($store->design['cart'] ?? null),
            // صفحة إتمام الطلب (TAS-2789)
            'checkout' => $request->has('co_form') ? $this->checkoutFrom($data['co'] ?? []) : ($store->design['checkout'] ?? null),
            // صفحة الأقسام والبحث (TAS-2756)
            'listing' => $request->has('ls_form') ? $this->listingFrom($data['ls'] ?? []) : ($store->design['listing'] ?? null),
            // شريط الشراء في صفحة المنتج (TAS-2816)
            'buybar' => $request->has('bb_form') ? $this->buyBarFrom($data['bb'] ?? []) : ($store->design['buybar'] ?? null),
            // عناصر صفحة المنتج والعرض السريع (TAS-2842)
            'pdp' => $request->has('pdp_form') ? OnlineStore::pdpDesign(collect(OnlineStore::PDP_SHOW)->map(fn ($_, $k) => (bool) ($data['pdp'][$k] ?? false))->all() + (array) ($data['pdp'] ?? [])) : ($store->design['pdp'] ?? null),
            // أيقونات الرأس وعناصر الشريط العلوي (TAS-2790)
            'icons' => $request->has('icons_form') ? OnlineStore::iconSet($data['icons'] ?? []) : ($store->design['icons'] ?? null),
            'toplinks' => $request->has('icons_form') ? $this->topLinksFrom($data['toplinks'] ?? []) : ($store->design['toplinks'] ?? []),
            // الشريط العلوي الخفيف (TAS-2832): «ألوان محايدة» = بلا لون محفوظ
            'strip' => $request->has('icons_form') ? OnlineStore::stripDesign(! empty($data['strip']['neutral']) ? array_diff_key($data['strip'] ?? [], ['bg' => 1, 'fg' => 1]) : ($data['strip'] ?? [])) : ($store->design['strip'] ?? null),
            // شكل أشرطة الإعلان وإغلاقها (TAS-2832)
            'announce_shape' => $request->has('an_form') ? ($data['announce_shape'] ?? 'full') : $store->designed()['announce_shape'],
            'announce_close' => $request->has('an_form') ? $request->boolean('announce_close') : $store->designed()['announce_close'],
            // النوافذ المنبثقة (TAS-2833)
            'popups' => $popups,
        ];
        if ($device) {
            $after = $before;
            $after['devices'][$device] = array_intersect_key($design, array_flip($this->deviceKeys($device)));
            // خطوات «كيف نعمل؟» مشتركة بين الأجهزة وإن عُدّلت من صفحة جهاز (TAS-3301)
            $after['steps'] = $design['steps'];
            $after['splash'] = $design['splash']; // والشاشة الافتتاحية كذلك (TAS-3838)
        } else {
            $after = $design + (isset($before['devices']) ? ['devices' => $before['devices']] : []);
        }
        $this->storeDesign($live, $before, $after);

        // يعود إلى القسم والإعداد الذي كان أمام التاجر
        $tab = in_array($request->input('tab'), ['home', 'categories', 'listing', 'product', 'icons', 'nav', 'style', 'featured', 'footer', 'cart', 'checkout', 'popups'], true) ? $request->input('tab') : null;

        return redirect()->route('online-stores.design', array_filter([$live, 'device' => $device ?? 'general', 'tab' => $tab]))->with('status', __('تم حفظ تصميم المتجر.'));
    }

    /** ترتيب أقسام الرئيسية من النموذج: الأساسية بعناوينها، والمضافة من المحرر (b:) بمحتواها المحفوظ، وما لا محتوى له يسقط */
    private function sectionsFrom(array $sent, array $saved): array
    {
        $blocks = collect($saved)->filter(fn ($s) => isset($s['block']))->keyBy('key');

        return collect($sent)->unique('key')->map(function ($s) use ($blocks) {
            if (str_starts_with($s['key'], 'b:')) {
                return isset($blocks[$s['key']]) ? ['key' => $s['key'], 'on' => (bool) ($s['on'] ?? false), 'block' => $blocks[$s['key']]['block']] : null;
            }

            return ['key' => $s['key'], 'on' => (bool) ($s['on'] ?? false)] + (! empty($s['removed']) && empty($s['on']) ? ['removed' => true] : [])
                + collect(['title', 'title_en', 'subtitle', 'subtitle_en'])->mapWithKeys(fn ($f) => [$f => filled($s[$f] ?? null) ? trim($s[$f]) : null])->all();
        })->filter()->values()->all();
    }

    /** ما يحفظه الجهاز لنفسه: شريط التنقل السفلي للجوال وحده */
    private function deviceKeys(string $device): array
    {
        return $device === 'mobile' ? OnlineStore::DEVICE_KEYS : array_values(array_diff(OnlineStore::DEVICE_KEYS, ['bottomnav', 'menu']));
    }

    /** يحفظ التصميم ويحذف من القرص الصور التي لم يعد أي جهاز يستعملها */
    private function storeDesign(OnlineStore $store, array $before, array $after): void
    {
        $store->update(['design' => $after]);
        // صور يستعملها ثيم أو نسخة منشورة (TAS-3757) تبقى
        Storage::disk('local')->delete(array_values(array_diff($store->designImages($before), $store->designImages($after), StoreThemes::keptImages($store))));
    }

    /** نسخ إعدادات جهاز من الآخر، أو إعادته إلى المشتركة (TAS-2862) */
    public function designDevice(Request $request, OnlineStore $store): RedirectResponse
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id, 404);
        $data = $request->validate(['device' => ['required', Rule::in(array_keys(OnlineStore::DESIGN_DEVICES))], 'action' => ['required', Rule::in(['copy', 'reset'])]]);
        $before = $after = (array) ($store->design ?? []);
        $from = $data['device'] === 'mobile' ? 'desktop' : 'mobile';
        if ($data['action'] === 'copy') {
            $after['devices'][$data['device']] = array_intersect_key($store->rawDesign($from), array_flip($this->deviceKeys($data['device'])))
                + array_intersect_key($store->rawDesign($data['device']), ['bottomnav' => 1]);
        } else {
            unset($after['devices'][$data['device']]);
        }
        $this->storeDesign($store, $before, $after);

        return redirect()->route('online-stores.design', [$store, 'device' => $data['device']])->with('status', $data['action'] === 'copy'
            ? __('نُسخت إعدادات :from إلى :to.', ['from' => __(OnlineStore::DESIGN_DEVICES[$from]), 'to' => __(OnlineStore::DESIGN_DEVICES[$data['device']])])
            : __('صار :to يتبع الإعدادات المشتركة.', ['to' => __(OnlineStore::DESIGN_DEVICES[$data['device']])]));
    }

    private function heroRules(): array
    {
        $size = ['nullable', Rule::in(array_keys(OnlineStore::HERO_SIZES))];

        return [
            'hero_mobile' => $size, 'hero_desktop' => $size,
            'hero_mobile_px' => ['nullable', 'required_if:hero_mobile,custom', 'integer', 'between:'.implode(',', OnlineStore::HERO_LIMITS['mobile'])],
            'hero_desktop_px' => ['nullable', 'required_if:hero_desktop,custom', 'integer', 'between:'.implode(',', OnlineStore::HERO_LIMITS['desktop'])],
            'hero_fit' => ['nullable', Rule::in(array_keys(OnlineStore::HERO_FITS))],
            'hero_position' => ['nullable', Rule::in(array_keys(OnlineStore::HERO_POSITIONS))],
            'hero_bg' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'hero_bg_auto' => ['nullable', 'boolean'],
            'hero_radius' => ['nullable', Rule::in(array_keys(OnlineStore::HERO_RADII))],
            'hero_width' => ['nullable', Rule::in(array_keys(OnlineStore::HERO_WIDTHS))],
            'hero_cols' => ['nullable', Rule::in(StoreLook::BANNER_COLS)],
            'hero_dots' => ['nullable', Rule::in(array_keys(OnlineStore::HERO_DOTS))],
            'hero_arrows' => ['nullable', Rule::in(array_keys(OnlineStore::HERO_ARROWS))],
            'hero_interval' => ['nullable', Rule::in(OnlineStore::HERO_INTERVALS)],
        ];
    }

    /** حقول الواجهة الرئيسية وعبارات الخدمات والرأس والخلفية والخطوط (TAS-2923) */
    private function lookRules(): array
    {
        $in = fn (array $list) => ['nullable', Rule::in(array_keys($list))];

        return [
            'intro' => ['nullable', 'array'],
            'intro.show' => $in(StoreLook::INTRO_SHOW),
            'intro.file' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'intro.remove_image' => ['nullable', 'boolean'],
            'intro.title' => ['nullable', 'string', 'max:80'], 'intro.title_en' => ['nullable', 'string', 'max:80'],
            'intro.text' => ['nullable', 'string', 'max:200'], 'intro.text_en' => ['nullable', 'string', 'max:200'],
            'intro.cta_on' => ['nullable', 'boolean'],
            'intro.cta' => ['nullable', 'string', 'max:30'], 'intro.cta_en' => ['nullable', 'string', 'max:30'],
            'intro.link' => ['nullable', 'string', 'max:300', 'regex:#^(https?://|/(?!/)|\#)#i'],
            'intro.align' => $in(StoreLook::INTRO_ALIGN), 'intro.valign' => $in(StoreLook::INTRO_VALIGN),
            'intro.height' => $in(StoreLook::INTRO_HEIGHTS), 'intro.title_size' => $in(StoreLook::INTRO_TITLE_SIZES),
            'intro.anim' => $in(StoreMotion::TITLE_ANIMS), 'intro.words' => ['nullable', 'string', 'max:200'], 'intro.words_en' => ['nullable', 'string', 'max:200'],
            'intro.overlay' => ['nullable', Rule::in(StoreLook::INTRO_OVERLAYS)],
            ...$this->colorRules('intro', ['bg', 'fg']),
            'splash' => ['nullable', 'array'],
            'splash.on' => ['nullable', 'boolean'], 'splash.skip' => ['nullable', 'boolean'],
            'splash.size' => $in(StoreLook::SPLASH_SIZES), 'splash.every' => $in(StoreLook::SPLASH_EVERY),
            'splash.seconds' => ['nullable', Rule::in(StoreLook::SPLASH_SECONDS)],
            ...$this->colorRules('splash', ['bg']),
            'splash.slides' => ['nullable', 'array', 'max:'.StoreLook::SPLASH_MAX],
            'splash.slides.*.file' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'splash.slides.*.mobile_file' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'splash.slides.*.logo_file' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'splash.slides.*.remove' => ['nullable', 'boolean'], 'splash.slides.*.remove_image' => ['nullable', 'boolean'],
            'splash.slides.*.remove_mobile' => ['nullable', 'boolean'], 'splash.slides.*.remove_logo' => ['nullable', 'boolean'],
            'splash.slides.*.fit' => $in(StoreLook::SPLASH_FITS), 'splash.slides.*.overlay' => ['nullable', 'boolean'], 'splash.slides.*.logo' => ['nullable', 'boolean'],
            'splash.slides.*.title' => ['nullable', 'string', 'max:80'], 'splash.slides.*.title_en' => ['nullable', 'string', 'max:80'],
            'splash.slides.*.text' => ['nullable', 'string', 'max:200'], 'splash.slides.*.text_en' => ['nullable', 'string', 'max:200'],
            'splash.slides.*.cta' => ['nullable', 'string', 'max:30'], 'splash.slides.*.cta_en' => ['nullable', 'string', 'max:30'],
            'splash.slides.*.product' => ['nullable', 'string', 'max:40'],
            'splash.slides.*.link' => ['nullable', 'string', 'max:300', 'regex:#^(https?://|/(?!/)|\#)#i'],
            'perks' => ['nullable', 'array'],
            'perks.on' => ['nullable', 'boolean'],
            'perks.auto' => ['nullable', 'array'],
            'perks.auto.*' => ['nullable', 'boolean'],
            'perks.items' => ['nullable', 'array', 'max:'.StoreLook::MAX_PERKS],
            'perks.items.*.text' => ['nullable', 'string', 'max:60'], 'perks.items.*.text_en' => ['nullable', 'string', 'max:60'],
            'perks.style' => $in(StoreLook::PERK_STYLES), 'perks.align' => $in(StoreLook::INTRO_ALIGN),
            // «كيف نعمل؟» (TAS-3301)
            'steps' => ['nullable', 'array'],
            'steps.items' => ['nullable', 'array', 'max:'.StoreLook::MAX_STEPS],
            'steps.items.*.icon' => ['nullable', Rule::in(StoreIcons::keys())],
            'steps.items.*.title' => ['nullable', 'string', 'max:40'], 'steps.items.*.title_en' => ['nullable', 'string', 'max:40'],
            'steps.items.*.text' => ['nullable', 'string', 'max:140'], 'steps.items.*.text_en' => ['nullable', 'string', 'max:140'],
            'steps.note' => ['nullable', 'string', 'max:80'], 'steps.note_en' => ['nullable', 'string', 'max:80'],
            'steps.items.*.tag' => ['nullable', 'string', 'max:30'], 'steps.items.*.tag_en' => ['nullable', 'string', 'max:30'],
            'steps.items.*.link' => ['nullable', 'string', 'max:300', 'regex:#^(https?://|/(?!/)|\#)#i'],
            'steps.layout' => $in(StoreLook::STEP_LAYOUTS), 'steps.marker' => $in(StoreLook::STEP_MARKERS), 'steps.shape' => $in(StoreLook::STEP_SHAPES),
            'steps.size' => $in(StoreLook::STEP_SIZES), 'steps.line' => $in(StoreLook::STEP_LINES), 'steps.tone' => $in(StoreLook::STEP_COLORS),
            'steps.tone_hex' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'], 'steps.card' => $in(StoreLook::STEP_CARDS), 'steps.head_align' => $in(StoreLook::INTRO_ALIGN),
            'header' => ['nullable', 'array'],
            ...$this->colorRules('header', ['bg', 'fg', 'bg_dark', 'fg_dark']),
            'header.logo' => $in(StoreLook::LOGO_SIZES), 'header.logo_at' => $in(StoreLook::LOGO_PLACES), 'header.logo_tone' => $in(StoreLook::LOGO_TONES), 'header.name' => ['nullable', 'boolean'], 'header.name_size' => $in(StoreLook::NAME_SIZES),
            'header.search' => ['nullable', 'boolean'], 'header.account' => $in(StoreLook::ACCOUNT_STYLES), 'header.account_tone' => $in(StoreLook::ACCOUNT_TONES),
            'header.name_text' => ['nullable', 'string', 'max:'.StoreLook::NAME_MAX], 'header.name_text_en' => ['nullable', 'string', 'max:'.StoreLook::NAME_MAX],
            'style' => ['nullable', 'array'],
            ...$this->colorRules('style', ['bg', 'bg_dark']),
            'style.font' => ['nullable', Rule::in([...array_keys(CustomTheme::FONTS), 'custom'])],
            'style.font_upload' => ['nullable', 'file', 'max:'.StoreLook::FONT_MAX_KB],
            'style.font_name' => ['nullable', 'string', 'max:40'],
            'style.scale' => $in(StoreLook::TEXT_SCALES), 'style.heading' => $in(StoreLook::HEADING_SIZES), 'style.head_align' => $in(StoreLook::HEAD_ALIGN), 'style.more_at' => $in(StoreLook::MORE_PLACES), 'style.mode' => $in(StoreLook::THEME_MODES),
            'style.reveal' => $in(StoreMotion::REVEALS), 'style.cursor' => $in(StoreMotion::CURSORS), 'style.counter' => $in(StoreMotion::COUNTERS),
        ];
    }

    /** لون اختياري: الحقل ومعه {k}_on (مخصص)، وبلا _on يُحفظ null فيتبع الألوان التلقائية */
    private function colorRules(string $prefix, array $keys): array
    {
        return collect($keys)->flatMap(fn ($k) => ["$prefix.$k" => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'], "$prefix.{$k}_on" => ['nullable', 'boolean']])->all();
    }

    private static function colorsFrom(array $a, array $keys): array
    {
        foreach ($keys as $k) {
            $a[$k] = ! empty($a[$k.'_on']) && isset($a[$k]) ? strtolower($a[$k]) : null;
            unset($a[$k.'_on']);
        }

        return $a;
    }

    private function introFrom(Request $request, OnlineStore $store, array $i): array
    {
        $old = $store->designed()['intro']['image'];
        $file = $request->file('intro.file');
        $i = self::colorsFrom($i, ['bg', 'fg']);
        $i['image'] = $file ? ProductImage::storeBanner($store->establishment_id, $file) : (empty($i['remove_image']) ? $old : null);
        $i['cta_on'] = ! empty($i['cta_on']);
        unset($i['file'], $i['remove_image']);

        return StoreLook::intro($i);
    }

    /**
     * صفحات الترحيب (TAS-3838): كل صفحة بترتيبها في النموذج تقابل الصفحة المحفوظة في الموضع نفسه، فتبقى صورها ما لم تُستبدل أو تُحذف.
     * المنتج من كتالوج المتجر وحده
     */
    private function splashFrom(Request $request, OnlineStore $store, array $s): array
    {
        $old = $store->designed()['splash']['slides'];
        $s = self::colorsFrom($s, ['bg']);
        $s['on'] = ! empty($s['on']);
        $s['skip'] = ! empty($s['skip']);
        $slides = [];
        $sent = (array) ($s['slides'] ?? []);
        ksort($sent); // الحقول والملفات تُدمج في الطلب فقد يختلف ترتيب المفاتيح
        foreach (array_slice($sent, 0, StoreLook::SPLASH_MAX, true) as $i => $x) {
            if (! empty($x['remove'])) {
                continue;
            }
            $was = $old[$i] ?? [];
            foreach (['image' => ['file', 'remove_image'], 'mobile_image' => ['mobile_file', 'remove_mobile'], 'logo_image' => ['logo_file', 'remove_logo']] as $k => [$f, $rm]) {
                $file = $request->file("splash.slides.$i.$f");
                $x[$k] = $file ? ProductImage::storeBanner($store->establishment_id, $file) : (empty($x[$rm]) ? $was[$k] ?? null : null);
            }
            $x['logo'] = ! empty($x['logo']);
            $x['overlay'] = ! empty($x['overlay']);
            $x['product'] = filled($x['product'] ?? null) && OnlineOrderService::catalogQuery($store)->where('public_id', $x['product'])->exists() ? $x['product'] : null;
            $slides[] = $x;
        }
        $s['slides'] = $slides;

        return StoreLook::splash($s);
    }

    private function perksFrom(array $p): array
    {
        $p['on'] = ! empty($p['on']);
        $p['auto'] = collect(StoreLook::PERKS)->map(fn ($_, $k) => ! empty($p['auto'][$k]))->all();

        return StoreLook::perks($p);
    }

    /**
     * ملف الخط الخاص (TAS-3771): الملف الجديد بعد التحقق من توقيعه، وإلا ملف المتجر الحالي. المسار من الخادم وحده لا من الطلب.
     * «خط خاص» بلا ملف مرفوع خطأ تحقق.
     */
    private function fontFrom(Request $request, OnlineStore $store): ?string
    {
        $old = StoreLook::fontFile($store->design['style']['font_file'] ?? null);
        $file = $request->file('style.font_upload');
        if ($file) {
            $ext = strtolower($file->getClientOriginalExtension());
            $fh = fopen($file->getRealPath(), 'rb');
            $head = (string) fread($fh, 4);
            fclose($fh);
            if (! StoreLook::isFont($head, $ext)) {
                throw ValidationException::withMessages(['style.font_upload' => __('ملف الخط غير صالح. الصيغ المقبولة: woff2، woff، ttf، otf.')]);
            }
            $path = 'store-fonts/'.$store->establishment_id.'/'.Str::lower(Str::random(16)).'.'.$ext;
            Storage::disk('local')->put($path, file_get_contents($file->getRealPath()));

            return $path;
        }
        if ($request->input('style.font') === 'custom' && ! $old) {
            throw ValidationException::withMessages(['style.font_upload' => __('ارفع ملف الخط الخاص أولًا.')]);
        }

        return $old;
    }

    private function heroFrom(array $data): array
    {
        return [
            'mobile' => $data['hero_mobile'] ?? 'auto', 'desktop' => $data['hero_desktop'] ?? 'auto',
            'mobile_px' => isset($data['hero_mobile_px']) ? (int) $data['hero_mobile_px'] : null, 'desktop_px' => isset($data['hero_desktop_px']) ? (int) $data['hero_desktop_px'] : null,
            'fit' => $data['hero_fit'] ?? 'cover', 'position' => $data['hero_position'] ?? 'center',
            'bg' => empty($data['hero_bg_auto']) && isset($data['hero_bg']) ? strtolower($data['hero_bg']) : null,
            'radius' => $data['hero_radius'] ?? 'lg', 'width' => $data['hero_width'] ?? 'content',
            'cols' => (int) ($data['hero_cols'] ?? 1),
            'dots' => $data['hero_dots'] ?? 'over', 'arrows' => $data['hero_arrows'] ?? 'none',
            'interval' => (int) ($data['hero_interval'] ?? 5),
        ];
    }

    private function announcementsFrom(array $rows): array
    {
        return array_values(array_map(fn ($a) => [
            'text' => trim($a['text']), 'text_en' => filled($a['text_en'] ?? null) ? trim($a['text_en']) : null, 'link' => $a['link'] ?? null,
            // «ألوان الهوية» = بلا لون محفوظ فيتبع المظهر
            'bg' => empty($a['brand']) && isset($a['bg']) ? strtolower($a['bg']) : null, 'fg' => empty($a['brand']) && isset($a['fg']) ? strtolower($a['fg']) : null,
            // TAS-2864: ألوان الهوية بالأساسي (null) أو الثانوي
            'tone' => ! empty($a['brand']) && ($a['tone'] ?? null) === 'accent' ? 'accent' : null,
            'cta' => filled($a['cta'] ?? null) ? trim($a['cta']) : null, 'cta_en' => filled($a['cta_en'] ?? null) ? trim($a['cta_en']) : null,
            'starts_at' => $this->riyadhTime($a['starts_at'] ?? null), 'ends_at' => $this->riyadhTime($a['ends_at'] ?? null),
        ], array_filter($rows, fn ($a) => filled($a['text'] ?? null))));
    }

    /** التاريخ والوقت كما أدخله التاجر بتوقيت الرياض، محفوظًا «Y-m-d H:i» */
    /** حقول النوافذ المنبثقة (TAS-2833) */
    private function popupRules(): array
    {
        $S = StorePopups::class;

        return [
            'popups' => ['nullable', 'array', 'max:'.$S::MAX],
            'popups.*.id' => ['nullable', 'regex:/^[a-z0-9]{8}$/'],
            'popups.*.on' => ['nullable', 'boolean'],
            'popups.*.name' => ['nullable', 'string', 'max:60'],
            'popups.*.file' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'popups.*.remove_image' => ['nullable', 'boolean'],
            'popups.*.title' => ['nullable', 'string', 'max:80'], 'popups.*.title_en' => ['nullable', 'string', 'max:80'],
            'popups.*.body' => ['nullable', 'string', 'max:300'], 'popups.*.body_en' => ['nullable', 'string', 'max:300'],
            'popups.*.note' => ['nullable', 'string', 'max:120'], 'popups.*.note_en' => ['nullable', 'string', 'max:120'],
            'popups.*.action' => ['nullable', Rule::in(array_keys($S::ACTIONS))],
            'popups.*.button' => ['nullable', 'string', 'max:30'], 'popups.*.button_en' => ['nullable', 'string', 'max:30'],
            'popups.*.link' => ['nullable', 'string', 'max:300', 'regex:#^(https?://|/)#i', 'required_if:popups.*.action,link'],
            'popups.*.coupon' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/', 'required_if:popups.*.action,coupon,signup'],
            'popups.*.shape' => ['nullable', Rule::in(array_keys($S::SHAPES))], 'popups.*.audience' => ['nullable', Rule::in(array_keys($S::AUDIENCES))],
            'popups.*.trigger' => ['nullable', Rule::in(array_keys($S::TRIGGERS))],
            'popups.*.delay' => ['nullable', 'integer', 'min:1', 'max:120'],
            'popups.*.repeat' => ['nullable', Rule::in(array_keys($S::REPEATS))],
            'popups.*.days' => ['nullable', 'integer', 'min:1', 'max:90'],
            'popups.*.pages' => ['nullable', 'array'], 'popups.*.pages.*' => [Rule::in(array_keys($S::PAGES))],
            'popups.*.devices' => ['nullable', Rule::in(array_keys($S::DEVICES))],
            'popups.*.starts_at' => ['nullable', 'date'], 'popups.*.ends_at' => ['nullable', 'date'],
            'popups.*.reopen' => ['nullable', 'string', 'max:40'], 'popups.*.reopen_en' => ['nullable', 'string', 'max:40'],
        ];
    }

    /** النوافذ بالترتيب الظاهر: الصورة الجديدة تُرفع، والقديمة تبقى بمعرّف النافذة، وغير المستعملة تُحذف من القرص */
    private function popupsFrom(Request $request, OnlineStore $store, array $rows): array
    {
        $old = collect($store->designed()['popups'])->keyBy('id');
        $list = [];
        foreach (array_slice($rows, 0, StorePopups::MAX, true) as $i => $p) {
            $id = isset($p['id'], $old[$p['id']]) ? $p['id'] : strtolower(Str::random(8));
            $file = $request->file("popups.$i.file");
            $image = $file ? ProductImage::storeBanner($store->establishment_id, $file) : (empty($p['remove_image']) ? $old[$id]['image'] ?? null : null);
            $list[] = ['id' => $id, 'on' => (bool) ($p['on'] ?? false), 'image' => $image] + array_intersect_key($p, array_flip(['name', 'title', 'title_en', 'body', 'body_en', 'note', 'note_en', 'action', 'button', 'button_en', 'link', 'coupon', 'trigger', 'delay', 'repeat', 'days', 'pages', 'devices', 'reopen', 'reopen_en', 'shape', 'audience']))
                + ['starts_at' => $this->riyadhTime($p['starts_at'] ?? null), 'ends_at' => $this->riyadhTime($p['ends_at'] ?? null)];
        }
        $list = StorePopups::all($list);

        return $list;
    }

    private function riyadhTime(?string $v): ?string
    {
        return filled($v) ? Carbon::parse($v, 'Asia/Riyadh')->format('Y-m-d H:i') : null;
    }

    /** نهاية المدة بعد بدايتها، لكل بنر وشريط */
    private function assertPeriods(array $data): void
    {
        $errors = [];
        foreach (['banners', 'announcements', 'popups'] as $list) {
            foreach ($data[$list] ?? [] as $i => $row) {
                if (filled($row['starts_at'] ?? null) && filled($row['ends_at'] ?? null) && $this->riyadhTime($row['ends_at']) <= $this->riyadhTime($row['starts_at'])) {
                    $errors["$list.$i.ends_at"] = __('وقت الانتهاء بعد وقت البداية.');
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function catRowRules(): array
    {
        return [
            'catrow_shape' => ['nullable', Rule::in(array_keys(OnlineStore::CAT_SHAPES))],
            'catrow_size' => ['nullable', Rule::in(array_keys(OnlineStore::CAT_SIZES))],
            'catrow_fit' => ['nullable', Rule::in(array_keys(OnlineStore::CAT_FITS))],
            'catrow_count' => ['nullable', 'boolean'],
            'catrow_arrows' => ['nullable', 'boolean'],
            'catrow_layout' => ['nullable', Rule::in(array_keys(OnlineStore::CAT_LAYOUTS))],
            'catrow_align' => ['nullable', Rule::in(array_keys(OnlineStore::CAT_ALIGN))],
            'catrow_tone' => ['nullable', Rule::in(array_keys(OnlineStore::CAT_TONES))],
            'catrow_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'catrow_subs' => ['nullable', 'boolean'],
            'catrow_nav' => ['nullable', Rule::in(array_keys(OnlineStore::CAT_NAV))],
            'catrow_nav_top' => ['nullable', 'boolean'],
            'catrow_menu' => ['nullable', Rule::in(array_keys(OnlineStore::CAT_MENUS))],
            // صفحة الأقسام والبحث (TAS-2756)
            'ls' => ['nullable', 'array'],
            'ls.sort' => ['nullable', Rule::in(array_keys(OnlineStore::LIST_SORTS))],
            'ls.cols' => ['nullable', Rule::in(OnlineStore::LIST_COLS)],
            'ls.cols_mobile' => ['nullable', Rule::in(OnlineStore::LIST_COLS_MOBILE)],
            'ls.one_width' => ['nullable', Rule::in(array_keys(OnlineStore::ONE_WIDTHS))],
            'ls.one_layout' => ['nullable', Rule::in(array_keys(OnlineStore::ONE_LAYOUTS))],
            'ls.per_page' => ['nullable', Rule::in(OnlineStore::LIST_PER_PAGE)],
            'ls.filters' => ['nullable', 'array'],
            'ls.filters.*' => ['nullable', 'boolean'],
            'ls.subcats' => ['nullable', 'boolean'],
            'ls.quick' => ['nullable', 'boolean'],
            'ls.search' => ['nullable', 'boolean'],
            'ls.view' => ['nullable', Rule::in(array_keys(OnlineStore::LIST_VIEWS))],
            'ls.view_toggle' => ['nullable', 'boolean'],
            'ls.toolbar' => ['nullable', Rule::in(array_keys(OnlineStore::LIST_TOOLBARS))],
            'ls.cats_mode' => ['nullable', Rule::in(array_keys(OnlineStore::CATS_MODES))],
            // مصمم بطاقة المنتج (TAS-2841)
            'ls.card' => ['nullable', 'array'],
            ...collect(OnlineStore::CARD_SHOW)->mapWithKeys(fn ($_, $k) => ["ls.card.$k" => ['nullable', 'boolean']])->all(),
            'ls.card.sold_min' => ['nullable', Rule::in(OnlineStore::CARD_SOLD_MIN)],
            'ls.card.cart' => ['nullable', Rule::in(array_keys(OnlineStore::CARD_CART))],
            'ls.card.align' => ['nullable', Rule::in(array_keys(OnlineStore::CARD_ALIGN))],
            'ls.card.radius' => ['nullable', Rule::in(array_keys(OnlineStore::CARD_RADIUS))],
            'ls.card.shadow' => ['nullable', Rule::in(array_keys(OnlineStore::CARD_SHADOW))],
            'ls.card.frame' => ['nullable', Rule::in(array_keys(OnlineStore::CARD_FRAMES))],
            'ls.card.ratio' => ['nullable', Rule::in(array_keys(OnlineStore::CARD_RATIOS))],
            'ls.card.actions' => ['nullable', Rule::in(array_keys(OnlineStore::CARD_ACTIONS))],
            'ls.card.sw_shape' => ['nullable', Rule::in(array_keys(OnlineStore::SW_SHAPES))],
            'ls.card.sw_size' => ['nullable', Rule::in(array_keys(OnlineStore::SW_SIZES))],
            'ls.card.sw_place' => ['nullable', Rule::in(array_keys(OnlineStore::SW_PLACES))],
            'ls.card.sw_max' => ['nullable', Rule::in(OnlineStore::SW_MAX)],
            'ls.card.sw_switch' => ['nullable', Rule::in(array_keys(OnlineStore::SW_SWITCH))],
            // ألوان البطاقة وأبعادها (TAS-2923)
            ...$this->colorRules('ls.card', ['bg', 'bg_dark', 'fg', 'border', 'btn_bg', 'btn_bg_dark']),
            'ls.card.btn' => ['nullable', Rule::in(array_keys(StoreLook::CARD_BTN_STYLES))], 'ls.card.btn_shape' => ['nullable', Rule::in(array_keys(StoreLook::CARD_BTN_SHAPES))],
            'ls.card.pad' => ['nullable', Rule::in(array_keys(StoreLook::CARD_PADS))],
            'ls.card.fit' => ['nullable', Rule::in(array_keys(StoreLook::CARD_FITS))],
            'catrow' => ['nullable', 'array', 'max:200'],
            'catrow.*.cat' => ['required', 'string', 'max:40'],
            'catrow.*.on' => ['nullable', 'boolean'],
            'catrow.*.file' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'catrow.*.remove_image' => ['nullable', 'boolean'],
        ];
    }

    public static function footerRules(): array
    {
        $https = ['nullable', 'string', 'max:300', 'regex:#^https?://#i'];

        return [
            'footer' => ['nullable', 'array'],
            'footer.about' => ['nullable', 'string', 'max:400'],
            'footer.about_en' => ['nullable', 'string', 'max:400'],
            'footer.logo' => ['nullable', 'boolean'],
            'footer.social' => ['nullable', 'array'],
            ...collect(OnlineStore::SOCIALS)->mapWithKeys(fn ($l, $k) => ["footer.social.$k" => $https])->all(),
            'footer.contact.whatsapp' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'footer.contact.phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ]{3,20}$/'],
            'footer.contact.telegram' => ['nullable', 'string', 'max:100', 'regex:#^(@?[A-Za-z0-9_]{4,64}|https://t\.me/[A-Za-z0-9_/+-]+)$#'],
            'footer.contact.email' => ['nullable', 'email', 'max:120'],
            'footer.brands.on' => ['nullable', 'boolean'],
            'footer.brands.title' => ['nullable', 'string', 'max:60'],
            'footer.brands.title_en' => ['nullable', 'string', 'max:60'],
            'footer.brands.layout' => ['nullable', Rule::in(array_keys(StoreMarks::LAYOUTS))],
            'footer.brands.place' => ['nullable', Rule::in(array_keys(StoreMarks::PLACES))],
            'footer.groups' => ['nullable', 'array', 'max:'.OnlineStore::MAX_LINK_GROUPS],
            'footer.groups.*.title' => ['nullable', 'string', 'max:60'],
            'footer.groups.*.title_en' => ['nullable', 'string', 'max:60'],
            'footer.groups.*.links' => ['nullable', 'array', 'max:'.OnlineStore::MAX_GROUP_LINKS],
            'footer.groups.*.links.*.kind' => ['required', Rule::in(array_keys(OnlineStore::LINK_KINDS))],
            'footer.groups.*.links.*.target' => ['nullable', 'string', 'max:300', 'required_if:footer.groups.*.links.*.kind,page,category,product,url'],
            'footer.groups.*.links.*.label' => ['nullable', 'string', 'max:60'],
            'footer.groups.*.links.*.label_en' => ['nullable', 'string', 'max:60'],
            'footer.badges' => ['nullable', 'array'],
            'footer.badges.*' => ['nullable', Rule::in(OnlineStore::BADGE_KEYS)],
            'footer.copyright' => ['nullable', 'string', 'max:160'],
            'footer.whatsapp_float' => ['nullable', 'boolean'],
            'footer.social_style' => ['nullable', Rule::in(array_keys(SocialBrand::STYLES))],
        ];
    }

    /** صف الأقسام: الترتيب كما أُرسل، وصورة كل قسم (رفع جديد، أو حذف، أو تبقى). الصور غير المستعملة تُحذف من القرص */
    private function saveCatRow(Request $request, OnlineStore $store, array $data): array
    {
        $old = collect($store->designed()['catrow']['items'])->keyBy('cat');
        $valid = Category::where('establishment_id', $store->establishment_id)->pluck('public_id')->flip();
        $items = [];
        foreach ($data['catrow'] ?? [] as $i => $row) {
            if (! isset($valid[$row['cat']]) || isset($items[$row['cat']])) {
                continue;
            }
            $file = $request->file("catrow.$i.file");
            $image = $file ? ProductImage::storeCategoryImage($store->establishment_id, $file) : (empty($row['remove_image']) ? $old[$row['cat']]['image'] ?? null : null);
            $items[$row['cat']] = ['cat' => $row['cat'], 'image' => $image, 'on' => (bool) ($row['on'] ?? false)];
        }

        return ['shape' => $data['catrow_shape'] ?? 'circle', 'size' => $data['catrow_size'] ?? 'md', 'fit' => $data['catrow_fit'] ?? 'cover', 'count' => (bool) ($data['catrow_count'] ?? false),
            'arrows' => (bool) ($data['catrow_arrows'] ?? false), 'layout' => $data['catrow_layout'] ?? 'row', 'align' => $data['catrow_align'] ?? 'start', 'tone' => $data['catrow_tone'] ?? 'plain',
            'color' => strtolower($data['catrow_color'] ?? '#f1f5f9'), 'subs' => (bool) ($data['catrow_subs'] ?? false), 'nav' => $data['catrow_nav'] ?? 'start',
            'nav_top' => (bool) ($data['catrow_nav_top'] ?? false), 'menu' => $data['catrow_menu'] ?? 'button', 'items' => array_values($items)];
    }

    /** التذييل كما يحفظ: الروابط الخارجية https فقط، والمجموعة بلا روابط ولا عنوان تسقط */
    /** صفحة الأقسام والبحث كما تُحفظ: الفلتر أو الشريط غير المؤشر عليه متوقف */
    private function listingFrom(array $ls): array
    {
        $ls['filters'] = array_map('boolval', (array) ($ls['filters'] ?? [])) + array_map(fn () => false, OnlineStore::LIST_FILTERS);
        $ls['subcats'] ??= false;
        $ls['quick'] ??= false;
        $ls['search'] ??= false;
        $ls['view_toggle'] ??= false;
        $ls['card'] = self::colorsFrom((array) ($ls['card'] ?? []), ['bg', 'bg_dark', 'fg', 'border', 'btn_bg', 'btn_bg_dark']);

        return OnlineStore::listingDesign($ls);
    }

    private function buyBarRules(): array
    {
        return [
            'bb' => ['nullable', 'array'],
            'bb.buttons' => ['nullable', 'array', 'max:'.count(OnlineStore::BUY_BUTTONS)],
            'bb.buttons.*.key' => ['required', Rule::in(array_keys(OnlineStore::BUY_BUTTONS))],
            'bb.buttons.*.on' => ['nullable', 'boolean'],
            'bb.buttons.*.style' => ['nullable', Rule::in(array_keys(OnlineStore::BUY_STYLES))],
            'bb.buttons.*.content' => ['nullable', Rule::in(array_keys(OnlineStore::BUY_CONTENTS))],
            'bb.radius' => ['nullable', Rule::in(array_keys(OnlineStore::BUY_RADII))],
            'bb.qty' => ['nullable', 'boolean'],
            'bb.sticky' => ['nullable', 'boolean'],
            'pdp' => ['nullable', 'array'],
            ...collect(OnlineStore::PDP_SHOW)->mapWithKeys(fn ($_, $k) => ['pdp.'.$k => ['nullable', 'boolean']])->all(),
            'pdp.sold_min' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'pdp.last_days' => ['nullable', 'integer', 'min:0', 'max:1000'],
            // طريقة فتح المنتج وترتيب أقسام صفحته (TAS-2925)
            'pdp.open' => ['nullable', Rule::in(array_keys(OnlineStore::PDP_OPEN))],
            'pdp.order' => ['nullable', 'array', 'max:'.count(OnlineStore::PDP_SECTIONS)],
            'pdp.order.*' => ['string', Rule::in(array_keys(OnlineStore::PDP_SECTIONS))],
            'pdp.trust' => ['nullable', 'array'], 'pdp.trust.on' => ['nullable', 'boolean'],
            'pdp.trust.items' => ['nullable', 'array', 'max:'.OnlineStore::TRUST_MAX],
            'pdp.trust.items.*.icon' => ['nullable', Rule::in(OnlineStore::TRUST_ICONS)],
            'pdp.trust.items.*.text' => ['nullable', 'string', 'max:40'], 'pdp.trust.items.*.text_en' => ['nullable', 'string', 'max:40'],
        ];
    }

    /** شريط الشراء كما يُحفظ: الزر أو الخيار غير المؤشر عليه متوقف */
    private function buyBarFrom(array $bb): array
    {
        $bb['buttons'] = array_map(fn ($x) => ['on' => (bool) ($x['on'] ?? false)] + $x, array_values((array) ($bb['buttons'] ?? [])));
        $bb['qty'] = (bool) ($bb['qty'] ?? false);
        $bb['sticky'] = (bool) ($bb['sticky'] ?? false);

        return OnlineStore::buyBarDesign($bb);
    }

    private function bottomNavRules(): array
    {
        return [
            'menu' => ['nullable', 'array'],
            'menu.style' => ['nullable', Rule::in(array_keys(OnlineStore::MENU_STYLES))],
            'menu.cta_on' => ['nullable', 'boolean'],
            'menu.cta_label' => ['nullable', 'string', 'max:40'], // بلا نص يظهر اسم الوجهة
            'menu.cta_label_en' => ['nullable', 'string', 'max:40'],
            'menu.brand_color' => ['nullable', 'boolean'],
            'menu.cta_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'menu.cta_kind' => ['nullable', Rule::in(array_keys(OnlineStore::TOP_LINK_KINDS))],
            'menu.cta_target' => ['nullable', 'string', 'max:300'],
            'bnav' => ['nullable', 'array'],
            'bnav.on' => ['nullable', 'boolean'],
            'bnav.style' => ['nullable', Rule::in(array_keys(OnlineStore::NAV_STYLES))],
            'bnav.labels' => ['nullable', 'boolean'],
            'bnav.active' => ['nullable', Rule::in(array_keys(OnlineStore::NAV_ACTIVE))],
            'bnav.height' => ['nullable', Rule::in(array_keys(OnlineStore::NAV_HEIGHTS))],
            'bnav.logo' => ['nullable', Rule::in(array_keys(OnlineStore::NAV_LOGO))],
            'bnav.cart_place' => ['nullable', Rule::in(array_keys(OnlineStore::NAV_CART_PLACES))],
            'bnav.theme_colors' => ['nullable', 'boolean'],
            'bnav.bg' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'bnav.brand_active' => ['nullable', 'boolean'],
            'bnav.brand_tone' => ['nullable', 'in:secondary'],
            'bnav.accent' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'bnav.opacity' => ['nullable', 'integer', 'min:30', 'max:100'],
            'bnav.radius' => ['nullable', 'integer', 'min:0', 'max:32'],
            'bnav.center' => ['nullable', Rule::in(array_keys(OnlineStore::NAV_CENTER))],
            'bnav.auto_fg' => ['nullable', 'boolean'],
            'bnav.fg' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'bnav.icon_size' => ['nullable', Rule::in(array_keys(OnlineStore::NAV_ICON_SIZES))],
            'bnav.shadow' => ['nullable', Rule::in(array_keys(OnlineStore::NAV_SHADOWS))],
            'bnav.border' => ['nullable', 'boolean'],
            'bnav.inset' => ['nullable', 'integer', 'min:0', 'max:32'],
            'bnav.items' => ['nullable', 'array', 'max:'.count(OnlineStore::NAV_ITEMS)],
            'bnav.items.*.key' => ['required', 'distinct', Rule::in(array_keys(OnlineStore::NAV_ITEMS))],
            'bnav.items.*.on' => ['nullable', 'boolean'],
            'bnav.items.*.label' => ['nullable', 'string', 'max:20'],
            'bnav.items.*.label_en' => ['nullable', 'string', 'max:20'],
            'bnav.items.*.icon' => ['nullable', Rule::in(StoreIcons::keys())],
        ];
    }

    private function iconRules(): array
    {
        $icon = ['nullable', Rule::in(StoreIcons::keys())];

        return [
            'icons' => ['nullable', 'array'],
            ...collect(OnlineStore::ICON_SLOTS)->mapWithKeys(fn ($s, $k) => ["icons.$k" => $k === 'lang' ? ['nullable', Rule::in([...StoreIcons::keys(), 'flag'])] : $icon])->all(),
            'toplinks' => ['nullable', 'array', 'max:'.OnlineStore::MAX_TOP_LINKS],
            'toplinks.*.on' => ['nullable', 'boolean'],
            'toplinks.*.icon' => $icon,
            'toplinks.*.label' => ['nullable', 'string', 'max:30'],
            'toplinks.*.label_en' => ['nullable', 'string', 'max:30'],
            'toplinks.*.text' => ['nullable', 'boolean'],
            'toplinks.*.kind' => ['required', Rule::in(array_keys(OnlineStore::TOP_LINK_KINDS))],
            'toplinks.*.target' => ['nullable', 'string', 'max:300', 'required_if:toplinks.*.kind,page,category,product,url'],
            'toplinks.*.devices' => ['nullable', Rule::in(array_keys(OnlineStore::TOP_DEVICES))],
            'toplinks.*.place' => ['nullable', Rule::in(array_keys(OnlineStore::TOP_PLACES))],
            // الشريط العلوي الخفيف (TAS-2832)
            'strip' => ['nullable', 'array'],
            'strip.neutral' => ['nullable', 'boolean'],
            'strip.bg' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'strip.fg' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'strip.lang' => ['nullable', 'boolean'],
            'strip.currency' => ['nullable', 'boolean'],
            'strip.head_lang' => ['nullable', 'boolean'],
            'strip.head_currency' => ['nullable', 'boolean'],
            'strip.contact' => ['nullable', 'string', 'max:80'],
            'strip.devices' => ['nullable', Rule::in(['all', 'desktop'])],
        ];
    }

    /** عناصر الشريط العلوي كما رتّبها التاجر: الخارجي https فقط، والعنصر يحتاج أيقونة أو اسمًا */
    private function topLinksFrom(array $links): array
    {
        $out = [];
        foreach (array_values($links) as $i => $l) {
            $target = trim((string) ($l['target'] ?? ''));
            if ($l['kind'] === 'url' && ! preg_match('#^https?://#i', $target)) {
                throw ValidationException::withMessages(["toplinks.$i.target" => __('الرابط الخارجي يبدأ بـ https://')]);
            }
            if (blank($l['icon'] ?? null) && blank($l['label'] ?? null) && $l['kind'] === 'url') {
                throw ValidationException::withMessages(["toplinks.$i.label" => __('اختر أيقونة أو اكتب اسمًا للعنصر.')]);
            }
            $out[] = OnlineStore::topLink(['target' => $target ?: null] + $l);
        }

        return array_values(array_filter($out));
    }

    private function checkoutRules(): array
    {
        $text = ['nullable', 'string', 'max:300'];

        return [
            'co' => ['nullable', 'array'],
            'co.layout' => ['nullable', Rule::in(array_keys(OnlineStore::CO_LAYOUTS))],
            'co.summary' => ['nullable', Rule::in(array_keys(OnlineStore::CO_SUMMARY))],
            'co.flow' => ['nullable', Rule::in(array_keys(OnlineStore::CO_FLOWS))],
            'co.tone' => ['nullable', Rule::in(array_keys(OnlineStore::CO_TONES))],
            'co.notes' => ['nullable', 'boolean'], 'co.trust' => ['nullable', 'boolean'], 'co.thumbs' => ['nullable', 'boolean'],
            'co.notice' => $text, 'co.notice_en' => $text, 'co.footnote' => $text, 'co.footnote_en' => $text,
            'co.ways' => ['nullable', 'array'],
            'co.ways.*.icon' => ['nullable', Rule::in(['auto', 'none', 'logo', ...array_keys(FulfilmentWays::ICONS)])],
            'co.ways.*.title' => ['nullable', 'string', 'max:40'], 'co.ways.*.title_en' => ['nullable', 'string', 'max:40'],
            'co.ways.*.sub' => ['nullable', 'string', 'max:90'], 'co.ways.*.sub_en' => ['nullable', 'string', 'max:90'],
        ];
    }

    private function checkoutFrom(array $c): array
    {
        $text = fn ($k) => filled($c[$k] ?? null) ? trim(strip_tags((string) $c[$k])) : null;

        return [
            'layout' => $c['layout'] ?? 'split', 'summary' => $c['summary'] ?? 'end', 'flow' => $c['flow'] ?? 'guided', 'tone' => $c['tone'] ?? 'info',
            'notes' => (bool) ($c['notes'] ?? false), 'trust' => (bool) ($c['trust'] ?? false), 'thumbs' => (bool) ($c['thumbs'] ?? false),
            'notice' => $text('notice'), 'notice_en' => $text('notice_en'), 'footnote' => $text('footnote'), 'footnote_en' => $text('footnote_en'),
            'ways' => FulfilmentWays::clean((array) ($c['ways'] ?? [])),
        ];
    }

    private function cartRules(): array
    {
        $text = ['nullable', 'string', 'max:300'];

        return [
            'ct' => ['nullable', 'array'],
            'ct.layout' => ['nullable', Rule::in(array_keys(OnlineStore::CART_LAYOUTS))],
            'ct.tone' => ['nullable', Rule::in(array_keys(OnlineStore::CO_TONES))],
            'ct.coupon' => ['nullable', 'boolean'], 'ct.continue' => ['nullable', 'boolean'], 'ct.free_bar' => ['nullable', 'boolean'], 'ct.suggest' => ['nullable', 'boolean'],
            'ct.notice' => $text, 'ct.notice_en' => $text,
        ];
    }

    private function cartFrom(array $c): array
    {
        $text = fn ($k) => filled($c[$k] ?? null) ? trim(strip_tags((string) $c[$k])) : null;

        return [
            'layout' => $c['layout'] ?? 'side', 'tone' => $c['tone'] ?? 'info',
            'coupon' => (bool) ($c['coupon'] ?? false), 'continue' => (bool) ($c['continue'] ?? false), 'free_bar' => (bool) ($c['free_bar'] ?? false), 'suggest' => (bool) ($c['suggest'] ?? false),
            'notice' => $text('notice'), 'notice_en' => $text('notice_en'),
        ];
    }

    /** الشريط كما رتّبه التاجر؛ الحد MAX_NAV_ITEMS عنصرًا ظاهرًا وعنصر واحد على الأقل حين يكون مفعّلًا */
    /** قائمة الجوال (TAS-3950): الزر البارز يحتاج وجهة صالحة، والرابط الخارجي يبدأ بـ https://، و«لون المتجر» = بلا لون محفوظ */
    private function menuFrom(array $m): array
    {
        $kind = $m['cta_kind'] ?? 'products';
        $target = trim((string) ($m['cta_target'] ?? ''));
        if (! empty($m['cta_on'])) {
            if (in_array($kind, ['page', 'category', 'product', 'url'], true) && $target === '') {
                throw ValidationException::withMessages(['menu.cta_target' => __('اختر وجهة الزر.')]);
            }
            if ($kind === 'url' && ! preg_match('#^https?://#i', $target)) {
                throw ValidationException::withMessages(['menu.cta_target' => __('الرابط الخارجي يبدأ بـ https://')]);
            }
        }

        return OnlineStore::menuDesign(['cta_target' => $target ?: null, 'cta_color' => ! empty($m['brand_color']) ? null : ($m['cta_color'] ?? null)] + $m);
    }

    private function bottomNavFrom(array $n): array
    {
        $items = array_map(fn ($i) => ['key' => $i['key'], 'on' => (bool) ($i['on'] ?? false), 'label' => filled($i['label'] ?? null) ? trim($i['label']) : null,
            'label_en' => filled($i['label_en'] ?? null) ? trim($i['label_en']) : null, 'icon' => $i['icon'] ?? null], array_values($n['items'] ?? []));
        $shown = count(array_filter($items, fn ($i) => $i['on']));
        $on = (bool) ($n['on'] ?? false);
        if ($shown > OnlineStore::MAX_NAV_ITEMS || ($on && $items && ! $shown)) {
            throw ValidationException::withMessages(['bnav.items' => __('اختر من عنصر إلى :n عناصر للشريط.', ['n' => OnlineStore::MAX_NAV_ITEMS])]);
        }

        // TAS-2835: «ألوان المظهر» و«لون المتجر للنشط» = بلا لون محفوظ
        return ['on' => $on, 'style' => $n['style'] ?? 'docked', 'labels' => (bool) ($n['labels'] ?? false), 'items' => $items,
            'active' => $n['active'] ?? null, 'height' => $n['height'] ?? null, 'logo' => $n['logo'] ?? null, 'cart_place' => $n['cart_place'] ?? null,
            'bg' => empty($n['theme_colors']) ? ($n['bg'] ?? null) : null, 'accent' => empty($n['brand_active']) ? ($n['accent'] ?? null) : (($n['brand_tone'] ?? null) === 'secondary' ? 'secondary' : null),
            'opacity' => isset($n['opacity']) ? (int) $n['opacity'] : null, 'radius' => isset($n['radius']) ? (int) $n['radius'] : null,
            // TAS-2870: «لون الأيقونات تلقائي» = بلا لون محفوظ
            'center' => $n['center'] ?? null, 'fg' => empty($n['auto_fg']) ? ($n['fg'] ?? null) : null, 'icon_size' => $n['icon_size'] ?? null,
            'shadow' => $n['shadow'] ?? null, 'border' => (bool) ($n['border'] ?? true), 'inset' => isset($n['inset']) ? (int) $n['inset'] : null];
    }

    public static function footerFrom(array $f): array
    {
        $groups = [];
        foreach ($f['groups'] ?? [] as $gi => $g) {
            $links = [];
            foreach ($g['links'] ?? [] as $li => $l) {
                $target = trim((string) ($l['target'] ?? ''));
                if ($l['kind'] === 'url' && ! preg_match('#^https?://#i', $target)) {
                    throw ValidationException::withMessages(["footer.groups.$gi.links.$li.target" => __('الرابط الخارجي يبدأ بـ https://')]);
                }
                $links[] = array_filter(['kind' => $l['kind'], 'target' => $target ?: null, 'label' => $l['label'] ?? null, 'label_en' => $l['label_en'] ?? null], fn ($v) => $v !== null && $v !== '');
            }
            if ($links || filled($g['title'] ?? null)) {
                $groups[] = ['title' => $g['title'] ?? null, 'title_en' => $g['title_en'] ?? null, 'links' => $links];
            }
        }

        return [
            'saved' => true,
            'about' => $f['about'] ?? null, 'about_en' => $f['about_en'] ?? null, 'logo' => (bool) ($f['logo'] ?? false),
            'social' => array_filter((array) ($f['social'] ?? [])),
            'contact' => array_filter((array) ($f['contact'] ?? [])),
            'groups' => $groups,
            'badges' => array_values(array_filter((array) ($f['badges'] ?? []))),
            'copyright' => $f['copyright'] ?? null,
            'whatsapp_float' => (bool) ($f['whatsapp_float'] ?? false),
            'social_style' => $f['social_style'] ?? null,
            'brands' => ['on' => (bool) ($f['brands']['on'] ?? false), 'title' => $f['brands']['title'] ?? null, 'title_en' => $f['brands']['title_en'] ?? null,
                'layout' => $f['brands']['layout'] ?? null, 'place' => $f['brands']['place'] ?? null],
        ];
    }

    /**
     * صفحات المتجر (TAS-2785) بالأقسام (TAS-2837): الإنشاء من نافذة «+ صفحة» بعنوان وقالب، ثم المحرر يحفظ الأقسام
     * (blocks نص JSON) وأين تظهر. الحفظ من النافذة القديمة بلا blocks يبقي الأقسام كما هي.
     */
    public function savePage(Request $request, OnlineStore $store, ?StorePage $page = null): RedirectResponse
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id || ($page && $page->online_store_id !== $store->id), 404);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'title_en' => ['nullable', 'string', 'max:120'],
            'body' => ['nullable', 'string', 'max:20000'],
            'body_en' => ['nullable', 'string', 'max:20000'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['nullable', 'boolean'],
            'template' => ['nullable', Rule::in(array_keys(StorePageBlocks::TEMPLATES))],
            'blocks' => ['nullable', 'string', 'max:200000', 'json'],
            'show_in' => ['nullable', 'array'], 'show_in.*' => [Rule::in(array_keys(StorePageBlocks::SHOW_IN))],
            // صفحة الهبوط (TAS-2977): بلا رأس المتجر وتذييله، ومؤثر يُسند إليه من يدخل بالرابط القصير
            'hide_chrome' => ['nullable', 'boolean'],
            'influencer_id' => ['nullable', 'integer', Rule::exists('influencers', 'id')->where('establishment_id', $store->establishment_id)],
        ]);
        $data['is_active'] = (bool) ($data['is_active'] ?? false);
        $data['sort'] = (int) ($data['sort'] ?? ($page->sort ?? $store->pages()->count() + 1));
        $template = $data['template'] ?? null;
        unset($data['template']);
        if ($request->has('blocks')) {
            $data['blocks'] = StorePageBlocks::normalize(json_decode((string) $request->input('blocks'), true));
            $data['show_in'] = array_values(array_unique($data['show_in'] ?? [])) ?: null;
            $data['hide_chrome'] = (bool) ($data['hide_chrome'] ?? false);
            $data['influencer_id'] ??= null;
        } else {
            unset($data['blocks'], $data['show_in'], $data['hide_chrome'], $data['influencer_id']);
        }
        if (! $page) {
            // الرابط من العنوان الإنجليزي إن وُجد، ثم العربي، ولا يتغير بعد الإنشاء كي لا تنكسر الروابط إليه
            $base = Str::limit(Str::slug($data['title_en'] ?? '') ?: Str::slug($data['title'], '-', 'ar') ?: 'page', 50, '');
            $slug = $base;
            for ($n = 2; $store->pages()->where('slug', $slug)->exists(); $n++) {
                $slug = $base.'-'.$n;
            }
            $data['slug'] = $slug;
            $data['code'] = StoreLanding::newCode($store);
            $data['hide_chrome'] = in_array($template, StorePageBlocks::LANDING, true);
            // صفحة جديدة بلا نص: تبدأ بأقسام القالب المختار (فارغة = قسم نص واحد)
            if (blank($data['body'] ?? null) && ! isset($data['blocks'])) {
                $data['blocks'] = StorePageBlocks::template($template ?? 'blank', $store);
                $data['template'] = $template ?? 'blank';
            }
        }
        $page ? $page->update($data) : $page = $store->pages()->create($data);
        if (isset($data['blocks'])) {
            StorePageBlocks::pruneImages($store->establishment_id);
        }

        // من المحرر يعود إليه، ومن الإنشاء يفتح المحرر مباشرة
        return $request->has('blocks') || $page->wasRecentlyCreated
            ? redirect()->route('online-stores.pages.edit', [$store, $page])->with('status', __('تم حفظ الصفحة.'))
            : redirect()->route('online-stores.design', [$store, 'device' => 'general'])->with('status', __('تم حفظ الصفحة.'));
    }

    public function deletePage(Request $request, OnlineStore $store, StorePage $page): RedirectResponse
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id || $page->online_store_id !== $store->id, 404);
        $page->delete();
        StorePageBlocks::pruneImages($store->establishment_id);

        return redirect()->route('online-stores.design', [$store, 'device' => 'general'])->with('status', __('تم حذف الصفحة.'));
    }

    /** محرر الصفحة بالأقسام مع المعاينة الفورية (TAS-2837) */
    public function editPage(Request $request, OnlineStore $store, StorePage $page): View
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id || $page->online_store_id !== $store->id, 404);

        // الصفحات الأقدم من الرابط القصير تأخذ رمزها عند أول فتح للمحرر
        $page->code ?? $page->forceFill(['code' => StoreLanding::newCode($store)])->save();

        return view('online-store-page-builder', ['store' => $store, 'page' => $page, 'blocks' => $page->sections(),
            'options' => StorePageBlocks::editorOptions($store),
            'stats' => StoreLanding::stats($store)[$page->id] ?? null,
            'influencers' => Influencers::on($store->establishment) ? Influencer::where('establishment_id', $store->establishment_id)->orderBy('name')->get(['id', 'name', 'ref', 'is_active']) : collect()]);
    }

    /** المعاينة: الصفحة بأقسام المحرر قبل حفظها، بلغة المحرر، داخل إطار المحرر */
    public function previewPage(Request $request, OnlineStore $store, StorefrontController $front)
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id, 404);
        $request->validate(['blocks' => ['required', 'string', 'max:200000', 'json'], 'title' => ['nullable', 'string', 'max:120'], 'title_en' => ['nullable', 'string', 'max:120'], 'lang' => ['nullable', Rule::in(['ar', 'en'])], 'hide_chrome' => ['nullable', 'boolean']]);
        app()->setLocale($request->input('lang', 'ar'));
        $page = new StorePage(['title' => $request->input('title') ?: __('صفحة'), 'title_en' => $request->input('title_en'), 'slug' => 'preview', 'hide_chrome' => $request->boolean('hide_chrome'),
            'blocks' => StorePageBlocks::normalize(json_decode((string) $request->input('blocks'), true))]);

        return $front->pageView($store, $page, true);
    }

    /** صورة قسم: تُرفع فور اختيارها لتظهر في المعاينة، وما لا يُحفظ يُحذف بعد يوم */
    public function pageImage(Request $request, OnlineStore $store): JsonResponse
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id, 404);
        $request->validate(['image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192']]);
        $path = ProductImage::storePageImage($store->establishment_id, $request->file('image'));

        return response()->json(['path' => $path, 'url' => StorePageBlocks::imageUrl($store, $path)]);
    }

    /**
     * إطارات المشهد بالتمرير (TAS-4253): يستخرجها المتصفح من الفيديو ويرفعها دفعات بترتيبها،
     * وكل إطار صورة صفحة عادية (تُعرض وتُحذف مثلها حين لا تُحفظ)
     */
    public function pageFrames(Request $request, OnlineStore $store): JsonResponse
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id, 404);
        $request->validate([
            'frames' => ['required', 'array', 'min:1', 'max:'.self::FRAMES_PER_BATCH],
            'frames.*' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);
        // صور مراحل المشهد تبقى بدقتها حتى 2560 بكسل كي تُرسم واضحة على الشاشات الكبيرة (طلب حسن #14)، وإطارات الفيديو أصغر من ذلك أصلًا
        $paths = array_map(fn ($f) => ProductImage::storePageImage($store->establishment_id, $f, 2560), $request->file('frames'));

        return response()->json(['paths' => $paths]);
    }

    /** منطقة توصيل: رسومها وحدها الأدنى ومجاني فوق ومدتها (الفاضي = شروط المتجر) */
    public function saveZone(Request $request, OnlineStore $store, ?OnlineStoreZone $zone = null): RedirectResponse
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id || ($zone && $zone->online_store_id !== $store->id), 404);
        // المدن من القائمة (TAS-3388)، والاسم اختياري: الفارغ = أسماء المدن
        $request->merge(['name' => trim((string) $request->input('name')) ?: implode('، ', array_slice(array_values(array_intersect(array_keys(SaudiCities::LIST), (array) $request->input('cities', []))), 0, 6))]);
        $data = $request->validate([
            'cities' => ['required', 'array', 'min:1', 'max:60'],
            'cities.*' => ['string', 'distinct', Rule::in(array_keys(SaudiCities::LIST))],
            'name' => ['required', 'string', 'max:120', Rule::unique('online_store_zones', 'name')->where('online_store_id', $store->id)->ignore($zone?->id)],
            'areas' => ['nullable', 'string', 'max:500'],
            'fee' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'min_order' => ['nullable', 'numeric', 'min:0'],
            'free_over' => ['nullable', 'numeric', 'min:0'],
            'eta_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
            // شركات الشحن للمنطقة (TAS-3723): all = كل شركات المتجر، وpick = المختارة فقط (لا شيء = مندوب المتجر وحده)
            'carriers_mode' => ['nullable', Rule::in(['all', 'pick', 'none'])],
            'carriers' => ['nullable', 'array', 'max:30'],
            'carriers.*' => ['string', 'distinct', Rule::in(array_keys(Carriers::LIST))],
        ], ['name.unique' => __('توجد منطقة بنفس الاسم في هذا المتجر.'), 'cities.required' => __('اختر مدينة واحدة على الأقل.')]);
        // من يوصل المنطقة: شركات الشحن (رسوم كل شركة من سعرها) و/أو مندوب المتجر (برسوم المنطقة)
        $mode = $data['carriers_mode'] ?? 'all';
        $data['carriers'] = match ($mode) {
            'pick' => array_values($data['carriers'] ?? []), 'none' => [], default => null
        };
        $data['own_delivery'] = $request->boolean('own_delivery', true);
        if (! $data['own_delivery'] && ($data['carriers'] === [] || ($data['carriers'] === null && $store->shippingCarriers()->where('is_active', true)->doesntExist()))) {
            throw ValidationException::withMessages(['carriers_mode' => __('اختر شركة شحن واحدة على الأقل للمنطقة، أو فعّل مندوب المتجر.')]);
        }
        if (! $data['own_delivery']) {
            $data = array_merge($data, ['fee' => 0, 'min_order' => null, 'free_over' => null, 'eta_minutes' => null]); // لا رسوم للمنطقة
        }
        unset($data['carriers_mode']);
        $data['cities'] = array_values(array_intersect(array_keys(SaudiCities::LIST), $data['cities'])); // ترتيب القائمة
        $data['fee'] = (float) ($data['fee'] ?? 0);
        $data['sort'] = (int) ($data['sort'] ?? ($zone?->sort ?? $store->zones()->max('sort') + 1));
        $data['is_active'] = $request->boolean('is_active');
        $zone ? $zone->update($data) : $store->zones()->create($data);

        return $this->zonesPage($request, $store)->with('status', __('تم حفظ منطقة «:name».', ['name' => $data['name']]));
    }

    /** الحذف: المنطقة اللي عليها طلبات تتوقف بدل ما تنحذف (الطلبات القديمة تحتفظ باسمها) */
    public function deleteZone(Request $request, OnlineStore $store, OnlineStoreZone $zone): RedirectResponse
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id || $zone->online_store_id !== $store->id, 404);
        if (OnlineOrder::where('zone_id', $zone->id)->exists()) {
            $zone->update(['is_active' => false]);

            return $this->zonesPage($request, $store)->with('status', __('المنطقة عليها طلبات سابقة — تم إيقافها بدل الحذف.'));
        }
        $zone->delete();

        return $this->zonesPage($request, $store)->with('status', __('تم حذف المنطقة.'));
    }

    /** العودة إلى مناطق المتجر في قسم «الشحن والتوصيل» (TAS-3723، وصفحة شحن المتجر دُمجت فيه في TAS-3760) */
    private function zonesPage(Request $request, OnlineStore $store): RedirectResponse
    {
        return redirect()->route('shipping.zones', ['store' => $store->public_id]);
    }
}
