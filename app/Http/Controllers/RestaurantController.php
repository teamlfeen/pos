<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\DiningTable;
use App\Models\KitchenTicket;
use App\Models\MenuOrderChange;
use App\Models\Party;
use App\Models\PrintJob;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\SoldOutItem;
use App\Models\TableRequest;
use App\Services\DiningLayout;
use App\Services\MenuOrderChanges;
use App\Services\MenuPayments;
use App\Services\Modifiers;
use App\Services\RestaurantOrders;
use App\Services\SaleService;
use App\Services\Seating;
use App\Services\TableRequests;
use App\Support\Barcode;
use App\Support\InvoiceTerms;
use App\Wallet\OrderPass;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** وضع المطعم: الطاولات وطلباتها المفتوحة من نقطة البيع، وطباعة تذكرة المطبخ، وإدارة الطاولات */
class RestaurantController extends Controller
{
    /** الطلب من نقطة البيع يرسله الكاشير؛ وتطبيق الموظف (الصنف الفرعي) طلب نادل */
    protected bool $cashier = true;

    /** خريطة الطاولات والطلبات المفتوحة لفرع الصندوق (نافذة «الطاولات» في نقطة البيع) */
    public function orders(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('sell'), 403);
        $register = $this->register($request, $request->integer('register'));
        $orders = RestaurantOrder::with('diningTable:id,public_id,name,open_seating', 'user:id,public_id,name', 'party:id,public_id,name', 'prepaidRequest', 'menuRequest')
            ->where(['branch_id' => $register->branch_id, 'status' => 'open'])->whereNull('online_order_id')->whereNull('delivery_order_id')->orderBy('created_at')->get();

        return response()->json([
            // الطابق والقسم والسعة والنوع لمخطط الطاولات (TAS-3616)، والفرع السحابي بلا صالة فبلا طاولات
            'tables' => (DiningLayout::hasDining($register->branch) ? DiningLayout::tables($register->branch) : collect())
                // المنطقة بلا ترقيم (TAS-3937) لا تُشغل بطلب: طلباتها المفتوحة كلها في orders
                ->map(fn ($t) => DiningLayout::payload($t) + ['order_id' => $t->open_seating ? null : ($o = $orders->firstWhere('dining_table_id', $t->id))?->id, 'order_key' => $t->open_seating ? null : $o?->public_id,
                    'orders' => $t->open_seating ? $orders->where('dining_table_id', $t->id)->pluck('id')->values() : null,
                    'qr' => Seating::qr($register->branch, $t->unit_type) ? $t->qr_token : null])->values(), // المسح في نقطة البيع يختار الوحدة (TAS-3703)
            'seating' => DiningLayout::hasDining($register->branch) ? Seating::payload($register->branch) : [],
            'orders' => $orders->map(fn ($o) => self::payload($o)),
            'sold_out' => SoldOutItem::ids($register->branch_id),
            // طلبات الضيوف من رمز QR الطاولة بانتظار التأكيد، والاستدعاءات
            'requests' => TableRequest::with('diningTable:id,public_id,name,open_seating')->where(['branch_id' => $register->branch_id, 'status' => 'pending'])->orderBy('id')->limit(100)->get()
                ->map(fn ($r) => TableRequests::payload($r) + ['accept_url' => route('restaurant.requests.accept', $r), 'reject_url' => route('restaurant.requests.reject', $r)]),
        ]);
    }

    /** تأكيد طلب الطاولة: يُضاف إلى طلبها المفتوح ويُرسل إلى المطبخ (والاستدعاء يُعلَّم «تم») */
    public function acceptRequest(Request $request, TableRequest $tableRequest, TableRequests $service): JsonResponse
    {
        abort_unless($request->user()->can('sell'), 403);
        $register = $this->register($request, (int) $request->validate(['register' => ['required', 'integer']])['register']);
        [$order, $tickets] = $service->accept($tableRequest, $request->user(), $register, $this->cashier);
        $order?->load('diningTable:id,public_id,name,open_seating', 'user:id,public_id,name', 'party:id,public_id,name');

        return response()->json(['ok' => true, 'order' => $order ? self::payload($order) : null] + self::ticketUrls($tickets));
    }

    public function rejectRequest(Request $request, TableRequest $tableRequest, TableRequests $service): JsonResponse
    {
        abort_unless($request->user()->can('sell'), 403);
        // سبب الرفض إجباري في نقطة البيع (طلب حسن، TAS-3657) فلا يُرفض طلب بضغطة خاطئة، واختياري لنسخ التطبيق القديمة
        $data = $request->validate(['register' => ['required', 'integer'], 'reason' => [$request->is('api/*') ? 'nullable' : 'required', 'string', 'max:200']], [], ['reason' => __('سبب الرفض')]);
        $register = $this->register($request, (int) $data['register']);
        $service->reject($tableRequest, $request->user(), $register, $data['reason'] ?? null);

        return response()->json(['ok' => true]);
    }

    /** بيانات نافذة «اقتراح تعديل» لطلب مجدول من المنيو (TAS-3403) */
    public function changeForm(Request $request, TableRequest $tableRequest): JsonResponse
    {
        abort_unless($request->user()->can('sell'), 403);
        $register = $this->register($request, (int) $request->validate(['register' => ['required', 'integer']])['register']);
        abort_unless($tableRequest->branch_id === $register->branch_id, 404);

        return response()->json(MenuOrderChanges::form($tableRequest));
    }

    /** التاجر يقترح تعديل طلب مجدول (الأصناف أو الموعد أو الملاحظة) بسبب، ويقبله العميل أو يرفضه من إيصاله */
    public function proposeChange(Request $request, TableRequest $tableRequest, MenuOrderChanges $changes): JsonResponse
    {
        abort_unless($request->user()->can('sell'), 403);
        $data = $request->validate(['register' => ['required', 'integer']] + MenuOrderChanges::rules(true), [], ['reason' => __('سبب التعديل')]);
        $register = $this->register($request, (int) $data['register']);
        abort_unless($tableRequest->branch_id === $register->branch_id, 404);
        $c = $changes->propose($tableRequest, 'merchant', $data, $request->user());

        return response()->json(['ok' => true, 'change' => MenuOrderChanges::payload($c)]);
    }

    /** قرار التاجر على طلب تعديل من العميل (قبول أو رفض)، أو سحب عرضه */
    public function decideChange(Request $request, MenuOrderChange $change, string $action, MenuOrderChanges $changes): JsonResponse
    {
        abort_unless($request->user()->can('sell'), 403);
        $register = $this->register($request, (int) $request->validate(['register' => ['required', 'integer']])['register']);
        abort_unless($change->establishment_id === $register->branch->establishment_id && $change->tableRequest?->branch_id === $register->branch_id, 404);
        match ($action) {
            'accept' => $changes->accept($change, 'merchant', $request->user()),
            'reject' => $changes->reject($change, 'merchant', $request->user(), $request->string('reason')->trim()->value() ?: null),
            default => $changes->cancel($change, 'merchant'),
        };

        return response()->json(['ok' => true]);
    }

    /** بطاقات QR للطباعة: لكل طاولة (أو طاولة واحدة) بطاقة فيها الشعار واسم الطاولة والرمز */
    public function qrCards(Request $request): View
    {
        $branch = $this->branch($request, $request->integer('branch'));
        $est = $branch->establishment;
        // ?menu=1: بطاقة قائمة الفرع (بلا طاولة) للواجهة والكاونتر ووسائل التواصل
        if ($request->boolean('menu')) {
            $cards = collect([['name' => __('قائمة الطعام'), 'area' => $branch->name, 'qr' => Barcode::qrBranded($branch->menuUrl(), 320, $est), 'hint' => __('امسح الرمز لعرض القائمة'), 'small' => __('الأسعار والإضافات والأصناف المتاحة اليوم')]]);
        } else {
            // الطريقة التي أوقف التاجر رمزها (TAS-3703) لا تُطبع بطاقاتها
            $tables = DiningLayout::tables($branch)->when($request->integer('table'), fn ($c, $id) => $c->where('id', $id))
                ->filter(fn ($t) => Seating::qr($branch, $t->unit_type))->values();
            abort_if($tables->isEmpty(), 404);
            $hint = TableRequests::ordering($branch) ? __('امسح الرمز لتطلب من القائمة') : __('امسح الرمز لعرض القائمة');
            $cards = $tables->map(fn ($t) => ['table' => true, 'name' => $t->name, 'area' => $t->place(), 'qr' => Barcode::qrBranded($t->menuUrl(), 320, $est), 'hint' => $hint, 'small' => __('وتستدعي النادل أو تطلب الحساب من جوالك')]);
        }

        // الشعار داخل الرمز (QrLogo، TAS-3806)، وإلا حرف المتجر فوقه ما لم يوقف التاجر الشعار
        return view('restaurant.qr', ['branch' => $branch, 'est' => $est, 'logo' => InvoiceTerms::for($est)['logo'], 'cards' => $cards,
            'mark' => \App\Support\QrLogo::settings($est)['on'] && ! \App\Support\QrLogo::path($est)]);
    }

    /** رمز جديد لقائمة الفرع: الرابط المنشور والبطاقة المطبوعة القديمان يتوقفان */
    public function renewMenuQr(Request $request): RedirectResponse
    {
        $branch = $this->branch($request, $request->integer('branch'));
        $branch->renewMenuToken();

        return back()->with('status', __('جُدّد رابط قائمة «:name». انشر الرابط الجديد واطبع بطاقته.', ['name' => $branch->name]));
    }

    /** رمز جديد للطاولة (إذا انتشر الرابط أو تلفت البطاقة): البطاقة المطبوعة القديمة تتوقف */
    public function renewQr(Request $request, DiningTable $table): RedirectResponse
    {
        $this->branch($request, $table->branch_id);
        $table->renewToken();

        return back()->with('status', __('جُدّد رمز «:name». اطبع بطاقته من جديد.', ['name' => $table->name]));
    }

    /** متى يدفع الزبون لكل نوع طلب: «before» = لا يصل المطبخ حتى يُدفع، و«after» = يُحضَّر ثم يُدفع */
    public function payRules(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        $rules = $request->validate(array_map(fn () => ['sometimes', Rule::in(['before', 'after'])], RestaurantOrder::PAY_DEFAULTS));
        $est = $request->user()->establishment;
        $est->settings = ['restaurant_pay' => array_intersect_key($rules, RestaurantOrder::PAY_DEFAULTS) + RestaurantOrder::payRules($est)] + ($est->settings ?? []); // ما لم يُرسل يبقى كما هو
        $est->save();

        return back()->with('status', __('حُفظ وقت الدفع لكل نوع طلب.'));
    }

    /**
     * بطاقة الطلب في محفظة الجوال بدل البيجر (TAS-3936): رمز في الفاتورة وزر في إيصال المنيو، وإشعار حين يجهز الطلب.
     * وتقديم الطلب المحلي (dine_in_pickup): إلى الطاولة، أو يستلمه الزبون بنفسه فتقول البطاقة والإيصال «جاهز للاستلام».
     */
    public function orderPager(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        $request->validate(['order_pager' => ['sometimes', 'boolean'], 'dine_in_pickup' => ['sometimes', 'boolean']]);
        $est = $request->user()->establishment;
        $set = collect($request->only('order_pager', 'dine_in_pickup'))->map(fn ($v, $k) => $request->boolean($k))->all(); // ما لم يُرسل يبقى كما هو
        $est->settings = $set + ($est->settings ?? []);
        $est->save();

        return back()->with('status', match (true) {
            $request->has('dine_in_pickup') => $set['dine_in_pickup'] ? __('الطلب المحلي يستلمه الزبون بنفسه حين يجهز.') : __('الطلب المحلي يُقدَّم إلى الطاولة.'),
            $set['order_pager'] ?? false => __('فُعّل تنبيه جاهزية الطلب في محفظة الجوال.'),
            default => __('أُوقف تنبيه جاهزية الطلب في محفظة الجوال.'),
        });
    }

    /** قسيمة «رمز التنبيه» لطلب لم يُدفع بعد (السفري يدفع عند الاستلام، والمحلي بلا خدمة طاولات): رقم الطلب ورمز بطاقة المحفظة */
    public function pager(Request $request, RestaurantOrder $order): View
    {
        abort_unless($request->user()->can('sell') && $request->user()->canAccessBranch($order->branch_id), 404);
        $pager = OrderPass::slip($order);
        abort_unless($pager, 404);

        return view('restaurant.pager', ['order' => $order, 'pager' => $pager, 'est' => $order->branch->establishment,
            'width' => in_array($request->integer('width'), [58, 80], true) ? $request->integer('width') : 80]);
    }

    /** طريقة الجلوس في «محلي» (TAS-3703): طاولات أو جلسات أو غرف، ولكل طريقة قائمة منظمة أو إدخال حر، واسمها، ورمز QR */
    public function posSeating(Request $request): RedirectResponse
    {
        $types = array_keys(Seating::TYPES);
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'types' => ['required', 'array', 'min:1'], 'types.*' => ['string', Rule::in($types)],
            'mode' => ['nullable', 'array'], 'mode.*' => [Rule::in(array_keys(Seating::MODES))],
            'qr' => ['nullable', 'array'],
            'name' => ['nullable', 'array'], 'name.*' => ['nullable', 'string', 'max:30'],
            'name_en' => ['nullable', 'array'], 'name_en.*' => ['nullable', 'string', 'max:30'],
        ], ['types.required' => __('اختر طريقة جلوس واحدة على الأقل.'), 'types.min' => __('اختر طريقة جلوس واحدة على الأقل.')], ['name.*' => __('الاسم'), 'name_en.*' => __('الاسم بالإنجليزية')]);
        $branch = $this->branch($request, (int) $data['branch_id']);
        abort_if($branch->isCloud(), 422);
        $branch->forceFill(['pos_seating' => Seating::normalize($data['types'], $data['mode'] ?? [], $data['qr'] ?? [], $data['name'] ?? [], $data['name_en'] ?? [])])->save();

        return back()->withFragment('posSeating')->with('status', __('حُفظت طريقة الجلوس لفرع «:name».', ['name' => $branch->name]));
    }

    /** أنواع الطلب التي يقدّمها الفرع في نقطة البيع (TAS-3699): نوع واحد على الأقل، ونوع واحد = بلا شريط أنواع، وحقل العميل لكل نوع */
    public function posServices(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'services' => ['required', 'array', 'min:1'],
            'services.*' => ['string', Rule::in(array_keys(RestaurantOrder::SERVICES))],
            'customer' => ['nullable', 'array'],
            'customer.*' => ['string', Rule::in(array_keys(RestaurantOrder::SERVICES))],
        ], ['services.required' => __('اختر نوع طلب واحدًا على الأقل.'), 'services.min' => __('اختر نوع طلب واحدًا على الأقل.')]);
        $branch = $this->branch($request, (int) $data['branch_id']);
        abort_if($branch->isCloud(), 422, __('أنواع طلب الفرع السحابي من إعدادات المنيو.'));
        $set = array_values(array_intersect(array_keys(RestaurantOrder::SERVICES), $data['services']));
        // الأنواع كلها = بلا إعداد، فيبقى الفرع على الافتراضي إن أُضيف نوع جديد مستقبلًا
        // حقل العميل ظاهر افتراضيًا، والمحفوظ هو ما أخفاه التاجر من الأنواع (null = ظاهر في كلها)
        $off = array_values(array_diff(array_keys(RestaurantOrder::SERVICES), (array) ($data['customer'] ?? [])));
        $branch->forceFill(['pos_services' => count($set) === count(RestaurantOrder::SERVICES) ? null : $set, 'pos_customer_off' => $off ?: null])->save();

        return back()->with('status', __('حُفظت أنواع الطلب في نقطة البيع لفرع «:name».', ['name' => $branch->name]));
    }

    /** ما يتيحه رمز QR للضيف: الطلب من الطاولة، أو عرض القائمة فقط */
    public function qrMode(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        $mode = $request->validate(['mode' => ['required', Rule::in(TableRequests::MODES)]])['mode'];
        $est = $request->user()->establishment;
        $est->settings = ['table_qr' => $mode] + ($est->settings ?? []);
        $est->save();

        return back()->with('status', match ($mode) {
            'auto' => __('يطلب الضيف من الطاولة، ويصل طلبه إلى المطبخ مباشرة.'),
            'confirm' => __('يطلب الضيف من الطاولة، ويصل طلبه إلى المطبخ بعد تأكيده.'),
            default => __('رمز الطاولة يعرض القائمة فقط.'),
        });
    }

    /** «نفد» / «متاح» لصنف في فرع الصندوق (حتى نهاية اليوم) — للكاشير والمطبخ */
    public function soldOut(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('sell') || $request->user()->can('kitchen'), 403);
        $data = $request->validate(['register' => ['required', 'integer'], 'product_id' => ['required', 'integer'], 'sold_out' => ['required', 'boolean']]);
        $register = $this->register($request, (int) $data['register']);
        abort_unless(Product::query()->where('establishment_id', $register->branch->establishment_id)->whereKey($data['product_id'])->exists(), 404);
        SoldOutItem::mark($register->branch, (int) $data['product_id'], (bool) $data['sold_out'], $request->user());

        return response()->json(['sold_out' => SoldOutItem::ids($register->branch_id)]);
    }

    public function store(Request $request, RestaurantOrders $service): JsonResponse
    {
        abort_unless($request->user()->can('sell'), 403);
        $data = $this->validated($request);
        $register = $this->register($request, (int) $data['cash_register_id']);
        [$order, $tickets] = $service->save($request->user(), $register, $data, null, $this->cashier);

        return $this->saved($order, $tickets, 201);
    }

    public function update(Request $request, RestaurantOrder $order, RestaurantOrders $service): JsonResponse
    {
        abort_unless($request->user()->can('sell'), 403);
        $data = $this->validated($request);
        $register = $this->register($request, (int) $data['cash_register_id']);
        abort_unless($order->branch_id === $register->branch_id, 404);
        [$order, $tickets] = $service->save($request->user(), $register, $data, $order, $this->cashier);

        return $this->saved($order, $tickets);
    }

    /** إلغاء الطلب: إذا وصل شيء منه إلى المطبخ يلزم صلاحية الموافقة (المدير) */
    public function cancel(Request $request, RestaurantOrder $order, RestaurantOrders $service): JsonResponse
    {
        abort_unless($request->user()->can('sell') && $request->user()->canAccessBranch($order->branch_id), 404);
        if ($order->tickets()->exists() && ! $request->user()->can('approve')) {
            return response()->json(['message' => __('وصل الطلب إلى المطبخ، وإلغاؤه يحتاج إلى المدير.')], 403);
        }
        $tickets = $service->cancel($order, $request->user(), $request->filled('revision') ? $request->integer('revision') : null);

        return response()->json(['ok' => true] + self::ticketUrls($tickets));
    }

    /** تسليم طلب المنيو المدفوع مسبقًا (TAS-3398): تصدر فاتورته بالدفعة الإلكترونية من صندوق الكاشير ويُغلق */
    public function deliver(Request $request, RestaurantOrder $order, RestaurantOrders $service): JsonResponse
    {
        abort_unless($request->user()->can('sell'), 403);
        $register = $this->register($request, $request->integer('register'));
        abort_unless($order->branch_id === $register->branch_id, 404);
        $invoice = $service->deliver($order, $request->user(), $register, $request->filled('revision') ? $request->integer('revision') : null);

        return response()->json(['ok' => true, 'invoice' => ['id' => $invoice->id, 'number' => $invoice->number, 'total' => (float) $invoice->total],
            'print_url' => route('invoices.print', $invoice)]);
    }

    /** تذكرة المطبخ للطابعة الحرارية: رقم الطلب كبيرًا، والمكان، والأصناف بملاحظاتها، والملغى مشطوبًا */
    public function ticket(Request $request, KitchenTicket $ticket): View
    {
        abort_unless($request->user()->canAccessBranch($ticket->branch_id), 404);
        $ticket->load('order.diningTable', 'order.party', 'user:id,public_id,name', 'order.branch', 'station:id,public_id,name');

        \App\Support\PrepStation::useBranch(\App\Models\Branch::with('activity')->find($ticket->branch_id)); // «تذكرة المطبخ» باسم قسم الفرع (TAS-3925)

        return view('restaurant.ticket', ['ticket' => $ticket, 'order' => $ticket->order, 'width' => in_array($request->integer('width'), [58, 80], true) ? $request->integer('width') : 80]);
    }

    /**
     * الحساب قبل الدفع (للطاولة): سطور الطلب بأسعار الفاتورة نفسها (SaleService::priceLines: الفرع والإضافات والعروض)،
     * وما دُفع منه بتقسيم الحساب والباقي، ونصيب الشخص. ليس فاتورة ضريبية؛ الفاتورة تُصدر عند الدفع.
     */
    public function bill(Request $request, RestaurantOrder $order, SaleService $sales): View
    {
        abort_unless($request->user()->can('sell') && $request->user()->canAccessBranch($order->branch_id), 404);
        abort_unless($order->status === 'open' && $order->items, 404);
        $order->load('diningTable', 'party', 'branch.establishment', 'user:id,public_id,name');
        $est = $order->branch->establishment;
        $lines = $sales->priceLines($est, array_map(fn ($i) => [
            'product_id' => $i['product_id'], 'unit_id' => $i['unit_id'] ?? null, 'quantity' => $i['quantity'], 'price' => $i['price'] ?? null, 'discount' => $i['discount'] ?? 0,
        ] + (isset($i['modifiers']) ? ['modifiers' => Modifiers::ids($i['modifiers'])] : []), $order->items), $order->branch_id);
        $total = round(array_sum(array_column($lines, 'line_total')), 2);

        return view('restaurant.bill', [
            'order' => $order, 'est' => $est, 'lines' => $lines, 'total' => $total,
            'net' => round(array_sum(array_column($lines, 'net')), 2), 'vat' => round(array_sum(array_column($lines, 'vat')), 2),
            'saving' => round(array_sum(array_map(fn ($l) => (float) $l['discount'], $lines)), 2),
            'terms' => InvoiceTerms::for($est), 'pager' => OrderPass::slip($order), 'width' => in_array($request->integer('width'), [58, 80], true) ? $request->integer('width') : 80,
        ]);
    }

    public static function payload(RestaurantOrder $o): array
    {
        return [
            'id' => $o->id, 'key' => $o->public_id, 'number' => $o->number, 'service' => $o->service, 'service_label' => $o->serviceLabel(), 'place' => $o->place(),
            'table_id' => $o->dining_table_id, 'seat_type' => $o->seat_type, 'seat_label' => $o->seat_label, 'guests' => $o->guests, 'party_id' => $o->party_id, 'party' => $o->party?->name,
            'delivery' => $o->contact(),
            'notes' => $o->notes, 'items' => $o->items, 'held' => (bool) $o->held,
            // المجدول من المنيو: محجوز حتى وقت تحضيره، ويظهر بموعده
            'scheduled' => $o->held && $o->release_at?->isFuture() ? ($o->delivery['time'] ?? $o->release_at->tz(config('app.display_timezone'))->format('H:i')) : null, 'waiting' => $o->awaitsCashier(), 'total' => (float) $o->total, 'paid' => (float) $o->paid, 'revision' => (int) $o->revision,
            'user' => $o->user?->name, 'minutes' => (int) $o->created_at->diffInMinutes(now()),
            'update_url' => route('restaurant.orders.update', $o), 'cancel_url' => route('restaurant.orders.cancel', $o),
            'bill_url' => route('restaurant.orders.bill', $o),
            'labels_url' => \App\Support\OrderLabels::on($o->establishment_id) ? route('order-labels.order', $o) : null,
            // رمز بطاقة الطلب في المحفظة بدل البيجر (TAS-3936) لطلب لم يُدفع بعد
            'pager_url' => OrderPass::on(auth()->user()?->establishment ?? $o->branch->establishment) ? route('restaurant.orders.pager', $o) : null,
            // مدفوع من المنيو بانتظار التسليم (TAS-3398): لا يُفتح في السلة، ويُسلَّم فتصدر فاتورته
            'prepaid' => $o->awaitsDelivery() ? MenuPayments::paidLabel($o->prepaidRequest) : null,
            'deliver_url' => route('restaurant.orders.deliver', $o),
            'menu_change' => self::menuChange($o),
        ];
    }

    /** المجدول من المنيو قبل وصوله المطبخ (TAS-3403): «اقتراح تعديل»، والعرض المفتوح من التاجر أو العميل */
    private static function menuChange(RestaurantOrder $o): ?array
    {
        $req = $o->held && $o->release_at?->isFuture() ? $o->menuRequest : null;
        if (! $req || ! (($req->contact ?? [])['at'] ?? null)) {
            return null;
        }
        $open = MenuOrderChanges::open($req);

        return [
            'form_url' => route('restaurant.requests.change.form', $req), 'propose_url' => route('restaurant.requests.change', $req),
            'decide_url' => $open ? route('restaurant.changes.decide', [$open->id, 'ACTION']) : null,
            'open' => $open ? MenuOrderChanges::payload($open) : null,
        ];
    }

    /** روابط طباعة التذاكر (واحدة لكل قسم مطبخ)، وticket_url أولها */
    public static function ticketUrls(array $tickets): array
    {
        // تذاكر الأقسام التي تستلم على طابعة في طابور الفرع (TAS-2886)، فلا يطبعها الكاشير مرة ثانية
        $queued = $tickets ? PrintJob::query()->whereIn('kitchen_ticket_id', array_map(fn ($t) => $t->id, $tickets))->pluck('kitchen_ticket_id')->all() : [];
        $tickets = array_values(array_filter($tickets, fn ($t) => ! in_array($t->id, $queued, true)));
        $urls = array_map(fn ($t) => route('restaurant.tickets.print', [$t, 'autoprint' => 1]), $tickets);
        $branch = $tickets ? Branch::find($tickets[0]->branch_id) : null;

        // kitchen_print: أين تُطبع حسب طريقة الفرع (always | device | none)
        // ticket_keys: مفاتيح التذاكر نفسها لطباعتها على طابعة الجهاز من التطبيق (GET /api/v1/print/kitchen/{key}، TAS-3624)
        return ['ticket_url' => $urls[0] ?? null, 'ticket_urls' => $urls, 'ticket_keys' => array_map(fn ($t) => $t->public_id, $tickets),
            'kitchen_print' => $branch ? RestaurantOrders::printAt($branch) : 'device'];
    }

    /**
     * ملصقات الطلب (TAS-3948): رابطها متى فُعّلت، وتُطبع تلقائيًا من نقطة البيع مع الإرسال للمطبخ إن اختار التاجر ذلك
     * (ملصقات الإرسال نفسه فقط: الإضافة اللاحقة تطبع ملصقاتها بأرقامها الأخيرة).
     */
    public static function labelUrls(RestaurantOrder $order, array $tickets): array
    {
        if (! \App\Support\OrderLabels::on($order->establishment_id)) {
            return ['labels_url' => null, 'labels_auto' => null];
        }
        $auto = \App\Support\OrderLabels::settings(\App\Models\Establishment::find($order->establishment_id))['pos_auto'];
        $first = $tickets[0] ?? null;

        return ['labels_url' => route('order-labels.order', $order),
            'labels_auto' => $auto && $first ? route('order-labels.order', [$order, 'autoprint' => 1] + ($first->seq > 1 ? ['seq' => $first->seq] : [])) : null];
    }

    private function saved(RestaurantOrder $order, array $tickets, int $status = 200): JsonResponse
    {
        $order->load('diningTable:id,public_id,name,open_seating', 'user:id,public_id,name', 'party:id,public_id,name');

        return response()->json(['order' => self::payload($order)] + self::ticketUrls($tickets) + self::labelUrls($order, $tickets), $status);
    }

    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'cash_register_id' => ['required', 'integer'],
            'service' => ['required', Rule::in(array_keys(RestaurantOrder::SERVICES))],
            'table_id' => ['nullable', 'integer'],
            'seat_type' => ['nullable', 'string', 'max:8'], 'seat_label' => ['nullable', 'string', 'max:50'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:500'],
            'party_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:500'],
            'delivery' => ['nullable', 'array'],
            'delivery.name' => ['nullable', 'string', 'max:120'],
            'delivery.phone' => ['nullable', 'string', 'max:30'],
            'delivery.address' => ['nullable', 'string', 'max:300'],
            'delivery.landmark' => ['nullable', 'string', 'max:150'],
            'delivery.lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:delivery.lng'],
            'delivery.lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:delivery.lat'],
            'delivery.time' => ['nullable', 'date_format:H:i'],
            'total' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'revision' => ['nullable', 'integer'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'items.*.price' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'items.*.note' => ['nullable', 'string', 'max:120'],
            'items.*.modifiers' => ['nullable', 'array', 'max:100'],
            'items.*.modifiers.*' => ['integer'],
            'items.*.free' => ['nullable', 'array', 'max:20'], // الإضافة المجانية من الخامات (TAS-3965)
            'items.*.free.*.product_id' => ['required', 'integer'],
            'items.*.free.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
        ], [], ['items' => __('الأصناف'), 'guests' => __('عدد الأشخاص'), 'delivery.name' => __('اسم المستلم'), 'delivery.phone' => __('جوال العميل'), 'delivery.address' => __('عنوان التوصيل')]);
        if (! empty($data['party_id']) && ! Party::query()->where('establishment_id', $request->user()->establishment_id)->whereKey($data['party_id'])->exists()) {
            $data['party_id'] = null;
        }

        return $data;
    }

    protected function register(Request $request, int $id): CashRegister
    {
        return CashRegister::with('branch.establishment', 'branch.activity')->forUser($request->user())->findOrFail($id);
    }

    private function branch(Request $request, int $id): Branch
    {
        abort_unless($request->user()->can('settings'), 403);

        return Branch::query()->where('establishment_id', $request->user()->establishment_id)->whereIn('id', $request->user()->branchIds())->findOrFail($id);
    }
}
