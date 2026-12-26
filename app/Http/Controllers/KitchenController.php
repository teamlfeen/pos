<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\KitchenStation;
use App\Models\KitchenTicket;
use App\Models\RestaurantOrder;
use App\Models\OnlineOrder;
use App\Models\OrderEvent;
use App\Models\Product;
use App\Models\SoldOutItem;
use App\Services\OnlineOrderService;
use App\Services\RestaurantOrders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** شاشة المطبخ: تذاكر الفرع بأعمدة (جديد، قيد التحضير، جاهز)، تتحدث تلقائيًا، وكل تذكرة تتقدم بلمسة */
class KitchenController extends Controller
{
    public function index(Request $request): View
    {
        $branches = $this->branches($request);

        $stations = KitchenStation::query()->where(['establishment_id' => $request->user()->establishment_id, 'is_active' => true])->orderBy('sort')->orderBy('id')->get(['id', 'public_id', 'name']);
        $branchId = $this->branchId($request, $branches);
        // اسم الشاشة وكلماتها من نشاط الفرع: مطبخ، أو ركن تحضير، أو معمل، أو قسم تجهيز (TAS-3925)
        \App\Support\PrepStation::useBranch($branches->firstWhere('id', $branchId));

        return view('restaurant.kitchen', [
            'branches' => $branches,
            'branchId' => $branchId,
            // طريقة وصول الطلب للمطبخ (TAS-2969): «مباشر للطابعة» يشغّل الطباعة التلقائية افتراضيًا على جهاز القسم
            'flow' => ($b = $branches->firstWhere('id', $branchId)) ? \App\Services\RestaurantOrders::flow($b) : 'screen',
            // ملصقات الطلب (TAS-3948): مفعّلة؟ والطباعة التلقائية الافتراضية لأجهزة المطبخ
            'labels' => \App\Support\OrderLabels::settings($request->user()->establishment),
            'stations' => $stations,
            // جهاز المطبخ يطبع طابور الفرع على طابعات الأقسام متى كان فيه وسيط الطباعة (TAS-2886)
            'printCfg' => \App\Services\Printing::kitchenClient($request->user(), $branchId),
            // شاشة قسم: رقم القسم، أو main للمطبخ العام، أو فارغ لكل الأقسام
            'station' => $request->query('station') === 'main' ? 'main' : ($stations->firstWhere('id', $request->integer('station'))?->id ?? ''),
            // أصناف القائمة لنافذة «الأصناف النافدة» (يعلّمها المطبخ للفرع كما يعلّمها الكاشير)
            'menu' => Product::query()->where(['products.establishment_id' => $request->user()->establishment_id, 'products.is_active' => true, 'products.is_sellable' => true])
                ->where('products.sku', '!=', 'DELIVERY')->leftJoin('categories', 'categories.id', '=', 'products.category_id')
                ->orderBy('products.name')->limit(2000)->get(['products.id', 'products.name', 'categories.name as category'])
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'category' => $p->category]),
            'soldOutUrl' => route('kitchen.sold-out'),
        ]);
    }

    public function feed(Request $request): JsonResponse
    {
        $branchId = $this->branchId($request, $this->branches($request));
        $station = $request->query('station');
        $tickets = KitchenTicket::with('order.diningTable:id,public_id,name,open_seating', 'order.party:id,public_id,name', 'user:id,public_id,name', 'station:id,public_id,name',
            'order.invoice:id,public_id,number', 'order.onlineOrder:id,public_id,number', 'order.menuRequest:id,public_id,restaurant_order_id,service', 'order.deliveryOrder.channel')
            ->withExists('printJobs')->where('branch_id', $branchId)
            ->when($station === 'main', fn ($q) => $q->whereNull('kitchen_station_id'))
            ->when($station && $station !== 'main', fn ($q) => $q->where('kitchen_station_id', (int) $station))
            // المقدَّم يبقى ظاهرًا 10 دقائق للتراجع عن لمسة خاطئة
            ->where(fn ($q) => $q->whereIn('status', ['new', 'preparing', 'ready'])->orWhere('served_at', '>=', now()->subMinutes(10)))
            ->orderBy('created_at')->limit(200)->get();

        $canCancel = $request->user()->can('approve');
        $labels = \App\Support\OrderLabels::on($request->user()->establishment_id);
        $today = now(config('app.display_timezone'))->startOfDay(); // يوم العمل بتوقيت المنشأة

        return response()->json(['now' => now()->toIso8601String(), 'sold_out' => SoldOutItem::ids($branchId), 'tickets' => $tickets->map(fn (KitchenTicket $t) => [
            'id' => $t->id, 'status' => $t->status, 'seq' => $t->seq, 'items' => $t->items, 'kitchen_station_id' => $t->kitchen_station_id, 'station' => $t->station?->name, 'queued' => (bool) $t->print_jobs_exists,
            'number' => $t->order->number, 'service' => $t->order->service, 'place' => $t->order->place(), 'guests' => $t->order->guests,
            'notes' => $t->order->notes, 'party' => $t->order->party?->name, 'by' => $t->order->sender($t->user?->name),
            'order_status' => $t->order->status, 'void_slip' => $t->isVoidSlip(),
            // طلب تطبيق التوصيل يُلغى من التطبيق نفسه، فلا زر له هنا
            // والمدفوع (فاتورته صادرة) يُرفض أيضًا، ثم يُرد مبلغه بمرتجع من فاتورته (TAS-3929)
            'can_cancel' => $canCancel && in_array($t->order->status, ['open', 'paid'], true) && ! $t->order->delivery_order_id && ! $t->isVoidSlip() && ! in_array($t->status, ['served', KitchenTicket::CANCELLED], true),
            'paid' => $t->order->status === 'paid',
            // طلب مدفوع من يوم سابق ولم تكتمل تذكرته (TAS-3934): يُفصل في «من أيام سابقة»، فالغالب أنه سُلّم ولم تُحرَّك تذكرته
            'stale' => self::stale($t, $today),
            'cancel_url' => route('kitchen.tickets.cancel', $t),
            // رقم الفاتورة أو طلب القناة، وتاريخ الطلب وآخر تحديث (TAS-3931)
            'refs' => $t->order->refs(), 'ordered_at' => $t->order->created_at->toIso8601String(), 'updated_at' => $t->order->lastUpdate($t)->toIso8601String(),
            'at' => $t->created_at->toIso8601String(), 'ready_at' => $t->ready_at?->toIso8601String(),
            'update_url' => route('kitchen.tickets.update', $t), 'print_url' => route('restaurant.tickets.print', [$t, 'autoprint' => 1]),
            // ملصقات التذكرة (TAS-3948) ورمز باركود الطلب الذي يمسحه المطبخ
            'code' => \App\Support\OrderLabels::code($t->order), 'labels_url' => $labels ? route('order-labels.ticket', [$t, 'autoprint' => 1]) : null,
        ])]);
    }

    /**
     * مسح باركود ملصق الطلب (TAS-3948): تذاكره الجديدة وقيد التحضير تصير «جاهز»، والجاهزة «قُدّم» (التسليم).
     * $station: شاشة قسم تحرّك تذاكر قسمها فقط.
     */
    public function scan(Request $request, RestaurantOrders $service): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('kitchen'), 403);
        $data = $request->validate(['code' => ['required', 'string', 'max:40'], 'station' => ['nullable', 'string', 'max:10']]);
        abort_unless(preg_match('/^O(\d{1,12})$/i', trim($data['code']), $m), 404);
        $order = RestaurantOrder::query()->where('establishment_id', $user->establishment_id)->find((int) $m[1]);
        abort_unless($order && $user->canAccessBranch($order->branch_id), 404);
        $tickets = $order->tickets()->whereIn('status', ['new', 'preparing', 'ready'])
            ->when(($data['station'] ?? '') === 'main', fn ($q) => $q->whereNull('kitchen_station_id'))
            ->when(ctype_digit((string) ($data['station'] ?? '')), fn ($q) => $q->where('kitchen_station_id', (int) $data['station']))
            ->get()->reject(fn (KitchenTicket $t) => $t->isVoidSlip());
        abort_if($tickets->isEmpty(), 404);
        $to = $tickets->contains(fn ($t) => $t->status !== 'ready') ? 'ready' : 'served';
        foreach ($tickets->filter(fn ($t) => $to === 'served' || $t->status !== 'ready') as $t) {
            $service->advance($t->setRelation('order', $order), $to, $user);
        }

        return response()->json(['status' => $to, 'number' => $order->number, 'ids' => $tickets->pluck('id')->values()]);
    }

    public function update(Request $request, KitchenTicket $ticket, RestaurantOrders $service): JsonResponse
    {
        abort_unless($request->user()->can('kitchen') && $request->user()->canAccessBranch($ticket->branch_id), 404);
        $data = $request->validate(['status' => ['nullable', Rule::in(array_keys(KitchenTicket::STATUSES))]]);
        $ticket = $service->advance($ticket, $data['status'] ?? null, $request->user());

        return response()->json(['id' => $ticket->id, 'status' => $ticket->status]);
    }

    /**
     * إلغاء الطلب من شاشة المطبخ (TAS-3928): بصلاحية الاعتماد وسبب. طلب المتجر الإلكتروني يُلغى من مصدره (فك الحجز والرد وإشعار العميل)،
     * وطلب المنيو أو نقطة البيع يُلغى كما يُلغى من صفحة الطلبات (رد المدفوع مسبقًا، وتذكرة إلغاء للمطبخ).
     */
    public function cancelOrder(Request $request, KitchenTicket $ticket, RestaurantOrders $service, OnlineOrderService $online): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('kitchen') && $user->canAccessBranch($ticket->branch_id), 404);
        abort_unless($user->can('approve'), 403, __('إلغاء طلب وصل المطبخ يحتاج صلاحية الاعتماد.'));
        $reason = $request->validate(['reason' => ['required', 'string', 'max:200']])['reason'];
        $order = $ticket->order;
        if ($order->status === 'paid' && ! $order->delivery_order_id) {
            return $this->rejectPaid($ticket, $reason, $user);
        }
        if ($order->status !== 'open') {
            throw ValidationException::withMessages(['order' => __('الطلب رقم :n ليس مفتوحًا.', ['n' => $order->number])]);
        }
        if ($order->delivery_order_id) {
            throw ValidationException::withMessages(['order' => __('طلب تطبيق التوصيل يُلغى من صفحة طلبات التطبيقات.')]);
        }
        if ($order->online_order_id && ($source = OnlineOrder::find($order->online_order_id))) {
            $online->cancel($source, $reason, $user); // يلغي طلب المطعم المربوط به ويُرسل تذكرة الإلغاء ويسجّل السبب
        } else {
            $service->cancel($order, $user, null, $reason);
        }

        return response()->json(['message' => __($ticket->status === 'new' ? 'رُفض الطلب رقم :n.' : 'أُلغي الطلب رقم :n.', ['n' => $order->number])]);
    }

    /**
     * رفض طلب مدفوع من المطبخ (TAS-3929): فاتورته صادرة، فلا يُلغى الطلب نفسه، بل تخرج تذاكره من المطبخ ويُسجَّل الرفض وسببه،
     * ثم يُرد المبلغ بمرتجع كامل من صفحة الفاتورة (تُفتح بكل الأصناف والسبب) بطريقة الدفع المناسبة وصلاحية المرتجع.
     */
    private function rejectPaid(KitchenTicket $ticket, string $reason, $user): JsonResponse
    {
        $order = $ticket->order;
        $closed = DB::transaction(function () use ($order, $reason, $user, $ticket) {
            $n = KitchenTicket::query()->where('restaurant_order_id', $order->id)->whereIn('status', ['new', 'preparing', 'ready'])->lockForUpdate()->update(['status' => KitchenTicket::CANCELLED]);
            if ($n) {
                OrderEvent::log($order, $ticket->status === 'new' ? 'rejected' : 'cancelled', $user, __('من المطبخ: :reason', ['reason' => $reason]));
            }

            return $n;
        });
        if (! $closed) {
            throw ValidationException::withMessages(['order' => __('الطلب رقم :n لم يعد في المطبخ.', ['n' => $order->number])]);
        }
        $invoice = $order->invoice;
        $returnUrl = $invoice && $invoice->kind === 'sale' && $invoice->status === 'issued' && $user->can('return')
            ? route('invoices.show', [$invoice, 'return' => 1, 'all' => 1, 'reason' => mb_substr(__('رفضه المطبخ: :reason', ['reason' => $reason]), 0, 255)]) : null;

        return response()->json([
            'message' => $invoice
                ? __($ticket->status === 'new' ? 'رُفض الطلب رقم :n. أصدر مرتجع الفاتورة :inv لرد المبلغ.' : 'أُلغي الطلب رقم :n. أصدر مرتجع الفاتورة :inv لرد المبلغ.', ['n' => $order->number, 'inv' => $invoice->number])
                : __($ticket->status === 'new' ? 'رُفض الطلب رقم :n.' : 'أُلغي الطلب رقم :n.', ['n' => $order->number]),
            'return_url' => $returnUrl,
        ]);
    }

    /**
     * «قُدّمت كلها» لتذاكر الأيام السابقة (TAS-3934): تذاكر الطلبات المدفوعة التي لم تُحرَّك من يوم سابق تُغلق «قُدّم» دفعة واحدة،
     * ويُسجَّل في سجل كل طلب من أغلقها. لا تُغلق تلقائيًا، فقد يكون الطلب لم يُسلَّم فعلًا، ويقرر ذلك من في المطبخ.
     */
    public function closeStale(Request $request, RestaurantOrders $service): JsonResponse
    {
        abort_unless($request->user()->can('kitchen'), 403);
        $branchId = $this->branchId($request, $this->branches($request));
        $station = $request->input('station');
        $today = now(config('app.display_timezone'))->startOfDay(); // يوم العمل بتوقيت المنشأة
        $tickets = KitchenTicket::with('order')->where('branch_id', $branchId)->whereIn('status', ['new', 'preparing', 'ready'])->where('created_at', '<', $today)
            ->when($station === 'main', fn ($q) => $q->whereNull('kitchen_station_id'))
            ->when($station && $station !== 'main', fn ($q) => $q->where('kitchen_station_id', (int) $station))
            ->orderBy('id')->limit(500)->get()->filter(fn (KitchenTicket $t) => self::stale($t, $today));
        foreach ($tickets as $t) {
            $service->advance($t, 'served', $request->user());
        }

        return response()->json(['closed' => $tickets->count(), 'message' => __('أُغلقت :n تذكرة من أيام سابقة «قُدّم».', ['n' => $tickets->count()])]);
    }

    private static function stale(KitchenTicket $t, $today): bool
    {
        return $t->order->status === 'paid' && ! $t->isVoidSlip() && in_array($t->status, ['new', 'preparing', 'ready'], true) && $t->created_at->lt($today);
    }

    /** «نفد» / «متاح» من شاشة المطبخ لفرعها (حتى نهاية اليوم) */
    public function soldOut(Request $request): JsonResponse
    {
        $data = $request->validate(['branch' => ['required', 'integer'], 'product_id' => ['required', 'integer'], 'sold_out' => ['required', 'boolean']]);
        $branch = $this->branches($request)->firstWhere('id', (int) $data['branch']) ?? abort(404);
        abort_unless(Product::query()->where('establishment_id', $branch->establishment_id)->whereKey($data['product_id'])->exists(), 404);
        SoldOutItem::mark($branch, (int) $data['product_id'], (bool) $data['sold_out'], $request->user());

        return response()->json(['sold_out' => SoldOutItem::ids($branch->id)]);
    }

    private function branches(Request $request)
    {
        abort_unless($request->user()->can('kitchen'), 403);

        return Branch::with('activity:id,mode,kind')->where('establishment_id', $request->user()->establishment_id)
            ->whereIn('id', $request->user()->branchIds())->orderBy('name')->get(['id', 'public_id', 'name', 'activity_id', 'establishment_id', 'kitchen_flow']);
    }

    private function branchId(Request $request, $branches): int
    {
        $id = $request->integer('branch');

        return (int) ($branches->firstWhere('id', $id)?->id
            ?? $branches->first(fn ($b) => $b->activity?->mode === 'restaurant')?->id
            ?? $branches->first()?->id ?? abort(404));
    }
}
