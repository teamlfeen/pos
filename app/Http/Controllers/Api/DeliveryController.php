<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FinancialAccount;
use App\Models\OnlineOrder;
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
        $today = now(config('app.display_timezone'))->startOfDay()->utc();
        $mine = OnlineOrder::with('items', 'store:id,name,phone', 'branch:id,name', 'invoice:id,number,public_token')->where('driver_id', $user->id);
        $active = (clone $mine)->whereIn('status', OnlineOrder::HOLDING)->orderBy('assigned_at')->get();
        $done = (clone $mine)->where('status', 'completed')->where(fn ($q) => $q->where('delivered_at', '>=', $today)->orWhere(fn ($w) => $w->where('collected_method', 'cash')->whereNull('driver_settlement_id')))
            ->latest('delivered_at')->get();
        $custody = $done->filter->inCustody();

        return response()->json([
            'data' => $active->map(fn ($o) => $this->payload($o))->values(),
            'done' => $done->map(fn ($o) => $this->payload($o))->values(),
            'custody' => ['amount' => round((float) $custody->sum('collected_amount'), 2), 'count' => $custody->count(),
                'balance' => (float) (FinancialAccount::where('custodian_id', $user->id)->value('balance') ?? 0)],
            'terminals' => PaymentTerminal::whereIn('branch_id', $user->branchIds())->where('is_active', true)->where('integration', '!=', 'integrated')->orderBy('name')
                ->get(['id', 'name', 'terminal_id', 'branch_id']),
        ]);
    }

    public function show(Request $request, OnlineOrder $order): JsonResponse
    {
        $this->own($request, $order);

        return response()->json(['data' => $this->payload($order->load('items', 'store:id,name,phone', 'branch:id,name', 'invoice:id,number,public_token'))]);
    }

    /** المندوب استلم الطلب من الفرع وطلع */
    public function pickup(Request $request, OnlineOrder $order): JsonResponse
    {
        $this->own($request, $order);
        $this->orders->dispatch($order, $request->user(), $request->user()->id);

        return response()->json(['data' => $this->payload($order->fresh()->load('items', 'store:id,name,phone', 'branch:id,name', 'invoice:id,number,public_token'))]);
    }

    public function deliver(Request $request, OnlineOrder $order): JsonResponse
    {
        $this->own($request, $order);
        $data = $request->validate(['method' => ['required', 'in:cash,card'], 'payment_terminal_id' => ['nullable', 'integer', 'required_if:method,card']]);
        if ($data['method'] === 'card') {
            abort_unless(PaymentTerminal::whereIn('branch_id', $request->user()->branchIds())->whereKey($data['payment_terminal_id'])->exists(), 422, 'جهاز الشبكة مو من فرعك.');
        }
        $this->orders->deliver($order, $request->user(), $data['method'], $data['payment_terminal_id'] ?? null);

        return response()->json(['data' => $this->payload($order->fresh()->load('items', 'store:id,name,phone', 'branch:id,name', 'invoice:id,number,public_token'))]);
    }

    private function own(Request $request, OnlineOrder $order): void
    {
        abort_unless($request->user()->can('deliver') && $order->driver_id === $request->user()->id, 404);
    }

    private function payload(OnlineOrder $o): array
    {
        return [
            'id' => $o->id, 'number' => $o->number, 'status' => $o->status, 'status_label' => OnlineOrder::STATUSES[$o->status],
            'customer' => $o->customer_name, 'phone' => $o->customer_phone, 'address' => $o->address, 'zone' => $o->zone_name, 'notes' => $o->notes,
            'map_url' => $o->address ? 'https://maps.google.com/?q='.rawurlencode($o->address) : null,
            'store' => $o->store?->name, 'branch' => $o->branch?->name,
            'total' => (float) $o->total, 'delivery_fee' => (float) $o->delivery_fee,
            'items' => $o->items->map(fn ($i) => ['name' => $i->name, 'quantity' => (float) $i->quantity, 'unit' => $i->unit_name, 'total' => (float) $i->line_total])->values(),
            'assigned_at' => $o->assigned_at?->toIso8601String(), 'out_at' => $o->out_at?->toIso8601String(),
            'eta_at' => $o->out_at && $o->eta_minutes ? $o->out_at->copy()->addMinutes($o->eta_minutes)->toIso8601String() : null,
            'delivered_at' => $o->delivered_at?->toIso8601String(),
            'collected_method' => $o->collected_method, 'collected_amount' => $o->collected_amount !== null ? (float) $o->collected_amount : null,
            'in_custody' => $o->inCustody(), 'settled' => (bool) $o->driver_settlement_id,
            'can_pickup' => in_array($o->status, ['accepted', 'ready'], true),
            'can_deliver' => $o->status === 'out_for_delivery',
            'invoice' => $o->invoice ? ['number' => $o->invoice->number, 'url' => route('invoices.public', $o->invoice->public_token)] : null,
        ];
    }
}
