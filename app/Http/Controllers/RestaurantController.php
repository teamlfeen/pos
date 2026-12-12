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
use App\Services\MenuOrderChanges;
use App\Services\MenuPayments;
use App\Services\RestaurantOrders;
use App\Services\SaleService;
use App\Services\TableRequests;
use App\Support\Barcode;
use App\Support\InvoiceTerms;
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
        $orders = RestaurantOrder::with('diningTable:id,public_id,name', 'user:id,public_id,name', 'party:id,public_id,name', 'prepaidRequest', 'menuRequest')
            ->where(['branch_id' => $register->branch_id, 'status' => 'open'])->whereNull('online_order_id')->whereNull('delivery_order_id')->orderBy('created_at')->get();

        return response()->json([
            'tables' => DiningTable::query()->where(['branch_id' => $register->branch_id, 'is_active' => true])->orderBy('sort')->orderBy('id')
                ->get(['id', 'name', 'area', 'seats'])->map(fn ($t) => $t->only('id', 'name', 'area', 'seats') + ['order_id' => ($o = $orders->firstWhere('dining_table_id', $t->id))?->id, 'order_key' => $o?->public_id]),
            'orders' => $orders->map(fn ($o) => self::payload($o)),
            'sold_out' => SoldOutItem::ids($register->branch_id),
            // طلبات الضيوف من رمز QR الطاولة بانتظار التأكيد، والاستدعاءات
            'requests' => TableRequest::with('diningTable:id,public_id,name')->where(['branch_id' => $register->branch_id, 'status' => 'pending'])->orderBy('id')->limit(100)->get()
                ->map(fn ($r) => TableRequests::payload($r) + ['accept_url' => route('restaurant.requests.accept', $r), 'reject_url' => route('restaurant.requests.reject', $r)]),
        ]);
    }

    /** تأكيد طلب الطاولة: يُضاف إلى طلبها المفتوح ويُرسل إلى المطبخ (والاستدعاء يُعلَّم «تم») */
    public function acceptRequest(Request $request, TableRequest $tableRequest, TableRequests $service): JsonResponse
    {
        abort_unless($request->user()->can('sell'), 403);
        $register = $this->register($request, (int) $request->validate(['register' => ['required', 'integer']])['register']);
        [$order, $tickets] = $service->accept($tableRequest, $request->user(), $register, $this->cashier);
        $order?->load('diningTable:id,public_id,name', 'user:id,public_id,name', 'party:id,public_id,name');

        return response()->json(['ok' => true, 'order' => $order ? self::payload($order) : null] + self::ticketUrls($tickets));
    }

    public function rejectRequest(Request $request, TableRequest $tableRequest, TableRequests $service): JsonResponse
    {
        abort_unless($request->user()->can('sell'), 403);
        $register = $this->register($request, (int) $request->validate(['register' => ['required', 'integer']])['register']);
        $service->reject($tableRequest, $request->user(), $register);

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
            $cards = collect([['name' => __('قائمة الطعام'), 'area' => $branch->name, 'qr' => Barcode::qrDataUri($branch->menuUrl(), 320, true), 'hint' => __('امسح الرمز لعرض القائمة'), 'small' => __('الأسعار والإضافات والأصناف المتاحة اليوم')]]);
        } else {
            $tables = $branch->diningTables()->where('is_active', true)->when($request->integer('table'), fn ($q, $id) => $q->whereKey($id))->orderBy('sort')->orderBy('id')->get();
            abort_if($tables->isEmpty(), 404);
            $hint = TableRequests::ordering($branch) ? __('امسح الرمز لتطلب من القائمة') : __('امسح الرمز لعرض القائمة');
            $cards = $tables->map(fn ($t) => ['table' => true, 'name' => $t->name, 'area' => $t->area, 'qr' => Barcode::qrDataUri($t->menuUrl(), 320, true), 'hint' => $hint, 'small' => __('وتستدعي النادل أو تطلب الحساب من جوالك')]);
        }

        return view('restaurant.qr', ['branch' => $branch, 'est' => $est, 'logo' => InvoiceTerms::for($est)['logo'], 'cards' => $cards]);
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
        ] + (isset($i['modifiers']) ? ['modifiers' => array_column($i['modifiers'], 'id')] : []), $order->items), $order->branch_id);
        $total = round(array_sum(array_column($lines, 'line_total')), 2);

        return view('restaurant.bill', [
            'order' => $order, 'est' => $est, 'lines' => $lines, 'total' => $total,
            'net' => round(array_sum(array_column($lines, 'net')), 2), 'vat' => round(array_sum(array_column($lines, 'vat')), 2),
            'saving' => round(array_sum(array_map(fn ($l) => (float) $l['discount'], $lines)), 2),
            'terms' => InvoiceTerms::for($est), 'width' => in_array($request->integer('width'), [58, 80], true) ? $request->integer('width') : 80,
        ]);
    }

    public function tables(Request $request): View
    {
        $user = $request->user();
        $branches = Branch::with(['activity:id,mode', 'diningTables' => fn ($q) => $q->with('openOrder:id,public_id,dining_table_id,number,total,created_at')->orderBy('sort')->orderBy('id')])
            ->where('establishment_id', $user->establishment_id)->whereIn('id', $user->branchIds())->orderBy('name')->get();

        return view('restaurant.tables', ['branches' => $branches, 'branchId' => $request->integer('branch') ?: $branches->first(fn ($b) => $b->activity?->mode === 'restaurant')?->id ?? $branches->first()?->id]);
    }

    /** إضافة طاولة، أو مجموعة مرقّمة دفعة واحدة (من رقم إلى رقم) */
    public function storeTable(Request $request): RedirectResponse
    {
        $data = $this->tableData($request, true);
        $branch = $this->branch($request, (int) $data['branch_id']);
        $count = max(1, min(100, (int) ($data['count'] ?? 1)));
        $sort = (int) DiningTable::query()->where('branch_id', $branch->id)->max('sort');
        if ($count === 1) {
            DiningTable::create(['establishment_id' => $branch->establishment_id, 'branch_id' => $branch->id, 'sort' => $sort + 1] + collect($data)->only('name', 'area', 'seats')->all());
        } else {
            // الاسم بادئة والأرقام تكمل بعد آخر طاولة بالاسم نفسه: «طاولة 11»، «طاولة 12»…
            $prefix = trim($data['name']);
            $taken = DiningTable::query()->where('branch_id', $branch->id)->pluck('name')->all();
            for ($n = 1, $made = 0; $made < $count; $n++) {
                if (in_array("$prefix $n", $taken, true)) {
                    continue;
                }
                DiningTable::create(['establishment_id' => $branch->establishment_id, 'branch_id' => $branch->id, 'name' => "$prefix $n", 'area' => $data['area'] ?? null, 'seats' => $data['seats'], 'sort' => $sort + ++$made]);
            }
        }

        return redirect()->route('restaurant.tables.index', ['branch' => $branch->id])->with('status', $count === 1 ? __('أُضيفت الطاولة.') : __('أُضيفت :n طاولة.', ['n' => $count]));
    }

    public function updateTable(Request $request, DiningTable $table): RedirectResponse
    {
        $this->branch($request, $table->branch_id);
        $data = $this->tableData($request, false);
        $table->update(collect($data)->only('name', 'area', 'seats', 'sort')->all() + ['is_active' => $request->boolean('is_active', true)]);

        return redirect()->route('restaurant.tables.index', ['branch' => $table->branch_id])->with('status', __('حُفظت الطاولة.'));
    }

    public function destroyTable(Request $request, DiningTable $table): RedirectResponse
    {
        $this->branch($request, $table->branch_id);
        if ($table->openOrder()->exists()) {
            return back()->with('error', __('على الطاولة طلب مفتوح. ادفعه أو انقله أولًا.'));
        }
        RestaurantOrder::query()->where('dining_table_id', $table->id)->exists() ? $table->update(['is_active' => false]) : $table->delete();

        return back()->with('status', __('حُذفت الطاولة.'));
    }

    public static function payload(RestaurantOrder $o): array
    {
        return [
            'id' => $o->id, 'key' => $o->public_id, 'number' => $o->number, 'service' => $o->service, 'service_label' => $o->serviceLabel(), 'place' => $o->place(),
            'table_id' => $o->dining_table_id, 'guests' => $o->guests, 'party_id' => $o->party_id, 'party' => $o->party?->name,
            'delivery' => $o->contact(),
            'notes' => $o->notes, 'items' => $o->items, 'held' => (bool) $o->held,
            // المجدول من المنيو: محجوز حتى وقت تحضيره، ويظهر بموعده
            'scheduled' => $o->held && $o->release_at?->isFuture() ? ($o->delivery['time'] ?? $o->release_at->tz(config('app.display_timezone'))->format('H:i')) : null, 'waiting' => $o->awaitsCashier(), 'total' => (float) $o->total, 'paid' => (float) $o->paid, 'revision' => (int) $o->revision,
            'user' => $o->user?->name, 'minutes' => (int) $o->created_at->diffInMinutes(now()),
            'update_url' => route('restaurant.orders.update', $o), 'cancel_url' => route('restaurant.orders.cancel', $o),
            'bill_url' => route('restaurant.orders.bill', $o),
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
        return ['ticket_url' => $urls[0] ?? null, 'ticket_urls' => $urls, 'kitchen_print' => $branch ? RestaurantOrders::printAt($branch) : 'device'];
    }

    private function saved(RestaurantOrder $order, array $tickets, int $status = 200): JsonResponse
    {
        $order->load('diningTable:id,public_id,name', 'user:id,public_id,name', 'party:id,public_id,name');

        return response()->json(['order' => self::payload($order)] + self::ticketUrls($tickets), $status);
    }

    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'cash_register_id' => ['required', 'integer'],
            'service' => ['required', Rule::in(array_keys(RestaurantOrder::SERVICES))],
            'table_id' => ['nullable', 'integer'],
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
            'items.*.modifiers' => ['nullable', 'array', 'max:40'],
            'items.*.modifiers.*' => ['integer'],
        ], [], ['items' => __('الأصناف'), 'guests' => __('عدد الأشخاص'), 'delivery.name' => __('اسم المستلم'), 'delivery.phone' => __('جوال العميل'), 'delivery.address' => __('عنوان التوصيل')]);
        if (! empty($data['party_id']) && ! Party::query()->where('establishment_id', $request->user()->establishment_id)->whereKey($data['party_id'])->exists()) {
            $data['party_id'] = null;
        }

        return $data;
    }

    private function tableData(Request $request, bool $new): array
    {
        return $request->validate([
            'branch_id' => [$new ? 'required' : 'nullable', 'integer'],
            'name' => ['required', 'string', 'max:50'],
            'area' => ['nullable', 'string', 'max:60'],
            'seats' => ['required', 'integer', 'min:1', 'max:100'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'count' => ['nullable', 'integer', 'min:1', 'max:100'],
        ], [], ['name' => __('اسم الطاولة'), 'area' => __('المنطقة'), 'seats' => __('عدد المقاعد'), 'count' => __('العدد')]);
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
