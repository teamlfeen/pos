<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CashMovement;
use App\Models\FinancialAccount;
use App\Models\OnlineOrder;
use App\Models\OnlineStoreZone;
use App\Models\PaymentTerminal;
use App\Services\OnlineOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** توصيلات المندوب في التطبيق: طلباته في الطريق، التسليم والتحصيل، وعهدته */
class DeliveryController extends Controller
{
    public function __construct(private readonly OnlineOrderService $orders) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('deliver'), 403);
        $today = now(config('app.display_timezone'))->startOfDay()->tz(config('app.timezone'));
        $mine = OnlineOrder::with('items', 'store:id,public_id,name,phone', 'branch:id,public_id,name', 'invoice:id,public_id,number,public_token')->where('driver_id', $user->id);
        // الترتيب: اللي معه في الطريق أول (حسب المنطقة ثم الأقدم خروجًا)، بعدها الجاهز ثم قيد التجهيز
        $rank = ['out_for_delivery' => 0, 'ready' => 1, 'accepted' => 2];
        $zones = OnlineStoreZone::whereIn('id', (clone $mine)->whereIn('status', OnlineOrder::HOLDING)->pluck('zone_id')->filter())->pluck('sort', 'id');
        $active = (clone $mine)->whereIn('status', OnlineOrder::HOLDING)->get()
            ->sortBy([fn ($a, $b) => $rank[$a->status] <=> $rank[$b->status], fn ($a, $b) => ($zones[$a->zone_id] ?? PHP_INT_MAX) <=> ($zones[$b->zone_id] ?? PHP_INT_MAX),
                fn ($a, $b) => ($a->out_at ?? $a->assigned_at) <=> ($b->out_at ?? $b->assigned_at), fn ($a, $b) => $a->id <=> $b->id]);
        $done = (clone $mine)->where('status', 'completed')->where(fn ($q) => $q->where('delivered_at', '>=', $today)->orWhere(fn ($w) => $w->where('collected_method', 'cash')->whereNull('driver_settlement_id')))
            ->latest('delivered_at')->get();
        $custody = $done->filter->inCustody();
        // تحصيلات عملاء نقدية من التطبيق في عهدته (ما تسلّمت للصندوق)
        $collections = CashMovement::whereIn('financial_account_id', FinancialAccount::where('custodian_id', $user->id)->pluck('id'))
            ->where('category', 'customer_payment')->active()->whereNull('custody_transfer_id')->get(['id', 'amount']);

        return response()->json([
            'data' => $active->map(fn ($o) => $this->payload($o))->values(),
            'done' => $done->map(fn ($o) => $this->payload($o))->values(),
            'custody' => ['amount' => round((float) $custody->sum('collected_amount') + (float) $collections->sum('amount'), 2), 'count' => $custody->count() + $collections->count(),
                'balance' => (float) (FinancialAccount::where('custodian_id', $user->id)->value('balance') ?? 0), 'limit' => $user->custody_limit === null ? null : (float) $user->custody_limit],
            'terminals' => PaymentTerminal::whereIn('branch_id', $user->branchIds())->where('is_active', true)->where('integration', '!=', 'integrated')->orderBy('name')
                ->get(['id', 'name', 'terminal_id', 'branch_id']),
        ]);
    }

    public function show(Request $request, OnlineOrder $order): JsonResponse
    {
        $this->own($request, $order);

        return response()->json(['data' => $this->payload($order->load('items', 'store:id,public_id,name,phone', 'branch:id,public_id,name', 'invoice:id,public_id,number,public_token'))]);
    }

    /** المندوب استلم الطلب من الفرع وطلع */
    public function pickup(Request $request, OnlineOrder $order): JsonResponse
    {
        $this->own($request, $order);
        $this->orders->dispatch($order, $request->user(), $request->user()->id);

        return response()->json(['data' => $this->payload($order->fresh()->load('items', 'store:id,public_id,name,phone', 'branch:id,public_id,name', 'invoice:id,public_id,number,public_token'))]);
    }

    public function deliver(Request $request, OnlineOrder $order): JsonResponse
    {
        $this->own($request, $order);
        $data = $request->validate(['method' => ['required', 'in:cash,card'], 'payment_terminal_id' => ['nullable', 'integer', 'required_if:method,card']]);
        if ($data['method'] === 'card') {
            abort_unless(PaymentTerminal::whereIn('branch_id', $request->user()->branchIds())->whereKey($data['payment_terminal_id'])->exists(), 422, __('جهاز الشبكة ليس من فرعك.'));
        }
        $this->orders->deliver($order, $request->user(), $data['method'], $data['payment_terminal_id'] ?? null);

        return response()->json(['data' => $this->payload($order->fresh()->load('items', 'store:id,public_id,name,phone', 'branch:id,public_id,name', 'invoice:id,public_id,number,public_token'))]);
    }

    /**
     * توقيع العميل على سند الاستلام عند المندوب (TAS-2757): بعد التسليم وحين يكون للفاتورة سند.
     * signature صورة PNG بصيغة data URI، أو photo صورة السند الورقي الموقّع.
     */
    public function receipt(Request $request, OnlineOrder $order): JsonResponse
    {
        $this->own($request, $order);
        $receipt = $order->invoice_id ? \App\Models\DeliveryReceipt::where('invoice_id', $order->invoice_id)->first() : null;
        abort_unless($receipt, 422, __('لا يوجد سند استلام لهذا الطلب.'));
        abort_if($receipt->isSigned(), 422, __('وُقّع سند الاستلام من قبل.'));
        $data = $request->validate([
            'recipient_name' => ['required', 'string', 'max:120'],
            'recipient_id_number' => ['nullable', 'string', 'max:30'],
            'recipient_phone' => ['nullable', 'string', 'max:20'],
            'signature' => ['nullable', 'string', 'required_without:photo'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192'],
        ]);
        \App\Services\DeliveryReceipts::sign($receipt, $data, $data['signature'] ?? null, $request->file('photo'), $request->user());

        return response()->json(['data' => $this->payload($order->fresh()->load('items', 'store:id,public_id,name,phone', 'branch:id,public_id,name', 'invoice:id,public_id,number,public_token'))]);
    }

    /** المندوب وصل عند العميل: يتسجل الوقت (يظهر للعميل في التتبع) ويرجع رابط واتساب برسالة جاهزة */
    public function arrived(Request $request, OnlineOrder $order): JsonResponse
    {
        $this->own($request, $order);
        abort_unless($order->status === 'out_for_delivery', 422, __('الطلب ليس في الطريق.'));
        $order->arrived_at ??= now();
        $order->save();

        return response()->json(['data' => $this->payload($order->fresh()->load('items', 'store:id,public_id,name,phone', 'branch:id,public_id,name', 'invoice:id,public_id,number,public_token')),
            'whatsapp_url' => $order->arrivalWhatsappUrl($request->user()->name)]);
    }

    private function own(Request $request, OnlineOrder $order): void
    {
        abort_unless($request->user()->can('deliver') && $order->driver_id === $request->user()->id, 404);
    }

    private function payload(OnlineOrder $o): array
    {
        return [
            'id' => $o->id, 'key' => $o->public_id, 'number' => $o->number, 'status' => $o->status, 'status_label' => OnlineOrder::STATUSES[$o->status],
            'customer' => $o->customer_name, 'phone' => $o->customer_phone, 'address' => $o->address, 'zone' => $o->zone_name, 'notes' => $o->notes,
            'map_url' => $o->mapUrl(), 'lat' => $o->lat, 'lng' => $o->lng, 'pinned' => $o->hasPin(),
            'store' => $o->store?->name, 'branch' => $o->branch?->name,
            'total' => (float) $o->total, 'delivery_fee' => (float) $o->delivery_fee,
            'items' => $o->items->map(fn ($i) => ['name' => $i->name, 'quantity' => (float) $i->quantity, 'unit' => $i->unit_name, 'total' => (float) $i->line_total])->values(),
            'assigned_at' => $o->assigned_at?->toIso8601String(), 'out_at' => $o->out_at?->toIso8601String(),
            'eta_at' => $o->out_at && $o->eta_minutes ? $o->out_at->copy()->addMinutes($o->eta_minutes)->toIso8601String() : null,
            'delivered_at' => $o->delivered_at?->toIso8601String(), 'arrived_at' => $o->arrived_at?->toIso8601String(),
            // سند استلام العميل إن وُجد: يوقّعه العميل بعد التسليم (POST deliveries/{id}/receipt)
            'receipt' => ($r = $o->invoice_id ? \App\Models\DeliveryReceipt::where('invoice_id', $o->invoice_id)->first(['id', 'number', 'signed_at', 'recipient_name']) : null)
                ? ['number' => $r->number, 'signed' => $r->isSigned(), 'signed_at' => $r->signed_at?->toIso8601String(), 'recipient_name' => $r->recipient_name] : null,
            'late' => $o->isLate(),
            'can_arrive' => $o->status === 'out_for_delivery' && ! $o->arrived_at,
            'collected_method' => $o->collected_method, 'collected_amount' => $o->collected_amount !== null ? (float) $o->collected_amount : null,
            'in_custody' => $o->inCustody(), 'settled' => (bool) $o->driver_settlement_id,
            'can_pickup' => in_array($o->status, ['accepted', 'ready'], true),
            'can_deliver' => $o->status === 'out_for_delivery',
            'invoice' => $o->invoice ? ['number' => $o->invoice->number, 'url' => \App\Support\StoreDomain::route('invoices.public', $o->invoice->public_token)] : null,
        ];
    }
}
