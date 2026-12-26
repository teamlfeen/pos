<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\PaymentTerminal;
use App\Services\OnlineOrderService;
use App\Shipping\Carrier;
use App\Shipping\Carriers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * طلب المتجر الإلكتروني شاشةً أصلية في وضع البيع بالتطبيق (طلب حسن 23/12: «صفحة أصلية في التطبيق، لا صفحة متصفح»):
 * بياناته وأصنافه وشحنته، وإجراءاته التالية كما في صفحة الطلب بالموقع (القبول، والجاهزية، والبوليصة، وتحديث الشحنة وإلغاؤها،
 * والتحصيل في صندوق الفرع، والإلغاء) من OnlineOrderService نفسه، ومفاتيح الطباعة على طابعات الجهاز
 */
class StoreOrderController extends Controller
{
    public function __construct(private readonly OnlineOrderService $service) {}

    public function show(Request $request, string $key): JsonResponse
    {
        return response()->json(['data' => $this->payload($request, $this->order($request, $key))]);
    }

    public function action(Request $request, string $key, string $action): JsonResponse
    {
        $order = $this->order($request, $key);
        $user = $request->user();
        abort_unless(in_array($action, array_column($this->actions($order), 'key'), true), 422, __('هذا الإجراء غير متاح لحالة الطلب الآن.'));
        $print = null;
        match ($action) {
            'accept' => $this->service->accept($order, $user),
            'ready' => $this->service->ready($order, $user),
            'ship' => $this->service->ship($order, $user, ...$request->validate(['awb' => ['nullable', 'string', 'max:60'], 'service' => ['nullable', 'string', 'max:40']])),
            'track' => $this->service->track($order),
            'cancel-shipment' => $this->service->cancelShipment($order, $user),
            'cancel' => $this->service->cancel($order, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'], $user),
            'collect' => $print = $this->collect($request, $order),
        };
        $order->refresh();
        $done = ['accept' => __('تم قبول الطلب وحجز الكمية.'), 'ready' => __('الطلب جاهز.'), 'ship' => __('أُنشئت البوليصة، والطلب مع شركة الشحن.'), 'track' => __('حُدّثت حالة الشحنة.'),
            'cancel-shipment' => __('أُلغيت الشحنة، والطلب جاهز للشحن من جديد.'), 'cancel' => __('تم إلغاء الطلب وفك الحجز.'), 'collect' => __('تم التسليم وصدرت الفاتورة.')];

        return response()->json(['message' => $done[$action], 'data' => $this->payload($request, $order),
            // الفاتورة بعد التحصيل، والبوليصة فور إصدارها: يطبعهما التطبيق على طابعته كما في الموقع (TAS-3834)
            'print' => $print ?? ($action === 'ship' && $order->awb ? 'waybill' : null)]);
    }

    /** التحصيل في صندوق الفرع: الباقي على العميل نقدًا أو بالشبكة، والمدفوع في المتجر يضيفه الخادم من دفعته */
    private function collect(Request $request, OnlineOrder $order): string
    {
        $data = $request->validate([
            'cash_register_id' => ['required', 'integer'],
            // المدفوع كاملًا في المتجر بلا طريقة تحصيل
            'method' => [Rule::requiredIf($order->dueOnDelivery() > 0.004), 'nullable', 'in:cash,card'],
            'payment_terminal_id' => ['nullable', 'integer', 'required_if:method,card'],
        ]);
        // فرع بلا محل (TAS-3923): صندوق القناة وحده، بلا وردية
        $channel = CashRegister::forOrders($order->branch);
        $register = $channel ?? CashRegister::forUser($request->user())->where('branch_id', $order->branch_id)->findOrFail($data['cash_register_id']);
        $due = $order->dueOnDelivery();
        $payments = $due > 0 ? [array_filter(['method' => $data['method'], 'amount' => $due, 'payment_terminal_id' => $data['method'] === 'card' ? (int) $data['payment_terminal_id'] : null])] : [];
        $this->service->invoice($order, $register, $payments, $request->user());

        return 'invoice';
    }

    private function order(Request $request, string $key): OnlineOrder
    {
        $user = $request->user();
        abort_unless($user->can('sell'), 403);
        $order = OnlineOrder::where('establishment_id', $user->establishment_id)->whereNotIn('status', OnlineOrder::UNPAID)->where('public_id', $key)->firstOrFail();
        abort_unless($user->canAccessBranch($order->branch_id), 403);

        return $order;
    }

    /** الإجراءات التالية كما في «الإجراء التالي» بصفحة الطلب، بترتيبها (التوصيل بمندوب والتحويل بين المواقع يبقيان في لوحة التحكم) */
    private function actions(OnlineOrder $order): array
    {
        if (! $order->isOpen() || $order->status === 'preorder') {
            return [];
        }
        $driver = $order->carrier ? Carriers::driver($order->carrier) : null;
        $out = [];
        $add = function (string $key, string $label, string $style = 'secondary', array $extra = []) use (&$out) {
            $out[] = ['key' => $key, 'label' => $label, 'style' => $style] + $extra;
        };
        if ($order->status === 'new') {
            $add('accept', __('قبول وبدء التجهيز'), 'primary');
        }
        if (in_array($order->status, ['new', 'accepted'], true)) {
            $add('ready', $order->shipping_carrier_id ? __('جاهز للشحن') : ($order->fulfilment === 'delivery' ? __('جاهز للتوصيل') : ($order->fulfilment === 'digital' ? __('جاهز للتسليم') : __('جاهز للاستلام'))));
        }
        if ($order->shipping_carrier_id && ! $order->awb && in_array($order->status, ['accepted', 'ready'], true) && $order->carrier) {
            $manual = ! $driver?->automatic();
            $add('ship', $manual ? __('حفظ البوليصة وتسليم الشحنة') : __('إنشاء البوليصة لدى :name', ['name' => $order->carrier_name]), 'primary', ['input' => $manual ? 'awb' : null]);
        }
        if ($order->awb && $driver?->automatic()) {
            $add('track', __('تحديث الحالة'));
        }
        if ($order->status === 'out_for_delivery' && $driver?->cancellable() && in_array($order->shipment_status, [null, 'created'], true)) {
            $add('cancel-shipment', __('إلغاء الشحنة'), 'danger', ['confirm' => __('إلغاء الشحنة :awb لدى شركة الشحن؟ يعود الطلب «جاهزًا» لتشحنه من جديد.', ['awb' => $order->awb])]);
        }
        // طلب شركة الشحن (BUG-4955): لا فاتورة قبل التسليم، فالمدفوع تصدر فاتورته آليًا عند وصول الشحنة، والمستحق يُحصَّل بعده
        if ($order->status !== 'pending_payment' && ! ($order->status === 'out_for_delivery' && $order->driver_id) && ! $order->awaitsShipment()) {
            $due = $order->dueOnDelivery();
            $add('collect', $due > 0.004 ? __('تحصيل :amount وإصدار الفاتورة', ['amount' => number_format($due, 2)])
                : ($order->shipping_carrier_id ? __('إصدار الفاتورة') : ($order->fulfilment === 'delivery' ? __('إصدار فاتورة التوصيل وطباعتها') : __('تسليم الطلب وإصدار الفاتورة'))),
                'primary', ['input' => 'payment', 'paid' => $due <= 0.004]);
        }
        $add('cancel', __('إلغاء الطلب'), 'danger', ['input' => 'reason']);

        return $out;
    }

    private function payload(Request $request, OnlineOrder $order): array
    {
        $order->load('items', 'carrier', 'invoice:id,public_id,number', 'branch');
        $tz = config('app.display_timezone');
        $at = fn ($v) => $v ? Carbon::parse($v)->timezone($tz)->format('Y-m-d H:i') : null;
        $actions = $this->actions($order);
        $collect = in_array('collect', array_column($actions, 'key'), true);

        return [
            'key' => $order->public_id,
            'number' => $order->number,
            'status' => $order->status,
            'status_label' => $order->statusLabel(),
            'fulfilment' => __(OnlineOrder::FULFILMENTS[$order->fulfilment] ?? $order->fulfilment),
            'branch' => $order->branch?->name,
            'created_at' => $at($order->created_at),
            'customer' => ['name' => $order->customer_name, 'phone' => $order->customer_phone],
            'address' => $order->address ? trim(($order->city ? $order->city.' — ' : '').$order->address) : $order->city,
            'map' => $order->lat && $order->lng ? 'https://maps.google.com/?q='.$order->lat.','.$order->lng : null,
            'notes' => $order->notes,
            'items' => $order->items->map(fn ($i) => [
                'name' => $i->name, 'unit' => $i->unit_name, 'quantity' => (float) $i->quantity, 'price' => round((float) $i->price, 2), 'total' => round((float) $i->line_total, 2),
                'options' => collect((array) $i->modifiers)->pluck('name')->filter()->values(), 'note' => $i->note,
            ])->values(),
            'subtotal' => round((float) $order->subtotal, 2),
            'delivery_fee' => round((float) $order->delivery_fee, 2),
            'total' => round((float) $order->total, 2),
            'due' => $order->dueOnDelivery(),
            'invoice' => $order->invoice ? ['key' => $order->invoice->public_id, 'number' => $order->invoice->number] : null,
            'shipping' => $order->shipping_carrier_id || $order->awb ? [
                'carrier' => $order->carrier?->displayName() ?? $order->carrier_name,
                'service' => $order->carrier_service,
                'awb' => $order->awb,
                'status' => $order->shipment_status ? __(Carrier::STATUSES[$order->shipment_status] ?? $order->shipment_status) : null,
                'cost' => $order->shipping_cost !== null ? round((float) $order->shipping_cost, 2) : null,
                'tracking_url' => $order->trackingUrl(),
                'events' => collect(array_slice(array_reverse((array) $order->shipment_events), 0, 5))->map(fn ($e) => ['at' => $at($e['at'] ?? null), 'text' => $e['text'] ?? '', 'city' => $e['city'] ?? null])->values(),
            ] : null,
            'actions' => $actions,
            // التحصيل: صناديق الفرع المفتوحة، وأجهزة الشبكة غير المربوطة آليًا (كما في نافذة التحصيل بالموقع)
            'registers' => $collect && ($channel = CashRegister::forOrders($order->branch)) ? [['id' => $channel->id, 'name' => __('البيع الإلكتروني')]] : ($collect ? CashRegister::forUser($request->user())->where('branch_id', $order->branch_id)->where('is_active', true)->whereHas('openSession')->get(['id', 'name'])->map(fn ($r) => ['id' => $r->id, 'name' => $r->name])->values() : []),
            'terminals' => $collect ? PaymentTerminal::where('branch_id', $order->branch_id)->where('is_active', true)->get()->reject(fn (PaymentTerminal $t) => $t->isIntegrated())->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->values() : [],
            'url' => route('online-orders.show', $order),
        ];
    }
}
