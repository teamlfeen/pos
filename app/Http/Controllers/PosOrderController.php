<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\Quotation;
use App\Models\User;
use App\Services\QuotationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * إقفال أوامر البيع في نقطة البيع: الأمر المؤكد يُستدعى إلى السلة بأسعاره المثبتة،
 * ويُقفل بكل بنوده أو ببعضها (تسليم جزئي)، والفاتورة تتبع الأمر (invoices.quotation_id).
 */
class PosOrderController extends Controller
{
    public function __construct(private readonly QuotationService $service) {}

    /** أوامر البيع المؤكدة التي بقي منها شيء في فرع الصندوق (الأقرب تسليمًا أولًا) */
    public static function forRegister(CashRegister $register, User $user): Collection
    {
        if (! $user->can('sell')) {
            return collect();
        }

        return Quotation::with('items', 'party:id,public_id,name')->where('establishment_id', $user->establishment_id)
            ->where('branch_id', $register->branch_id)->where('status', 'ordered')
            ->orderByRaw('CASE WHEN delivery_on IS NULL THEN 1 ELSE 0 END')->orderBy('delivery_on')->orderBy('id')->limit(100)->get()
            ->map(fn (Quotation $q) => self::payload($q))->filter(fn ($o) => $o['items'])->values();
    }

    public static function payload(Quotation $q): array
    {
        $items = $q->items->filter(fn ($i) => $i->remaining() > 0.0005)->values();
        // خصم السطر وخصم العرض الترويجي يتوزعان على الكمية؛ الشاشة تعرض نصيب الكمية المقفلة والخادم يحسبه بالطريقة نفسها
        $lines = $items->map(function ($i) {
            $ratio = $i->remaining() / max(0.001, (float) $i->quantity);

            return ['qid' => $i->id, 'product_id' => $i->product_id, 'unit_id' => $i->product_unit_id, 'name' => $i->name,
                'quantity' => $i->remaining(), 'price' => (float) $i->list_price,
                'discount' => round(((float) $i->discount + (float) $i->promotion_discount) * $ratio, 2)];
        });

        return [
            'key' => 'q'.$q->id, 'id' => $q->id, 'number' => $q->order_number, 'accept' => route('pos.orders.invoice', $q),
            'party_id' => $q->party_id, 'customer' => $q->customerName(), 'delivery_on' => $q->delivery_on?->toDateString(),
            'partial' => $q->items->contains(fn ($i) => (float) $i->delivered_quantity > 0),
            'total' => round($lines->sum(fn ($l) => $l['quantity'] * $l['price'] - $l['discount']), 2),
            'items' => $lines->all(), 'show_url' => route('quotations.show', $q),
            // الكمية محجوزة لهذا الأمر في موقعه: تُضاف إلى المتاح عند إقفاله
            'hold' => $items->groupBy('product_id')->map(fn ($g) => round($g->sum(fn ($i) => $i->baseQuantity()), 3))->all() ?: (object) [],
        ];
    }

    public function invoice(Request $request, Quotation $quotation): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('sell') && $quotation->establishment_id === $user->establishment_id && $user->canAccessBranch($quotation->branch_id), 403);
        $data = $request->validate([
            'cash_register_id' => ['required', 'integer'],
            'type' => ['nullable', 'in:simplified,standard'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.qid' => ['nullable', 'integer'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
            ...array_intersect_key(PosController::saleRules(), array_flip(['payments', 'payments.*.method', 'payments.*.amount', 'payments.*.payment_terminal_id', 'payments.*.terminal_transaction', 'payments.*.financial_account_id', 'payments.*.reference', 'payments.*.due_date', 'payments.*.gift_card', 'payments.*.gift_card_pin', 'payments.*.details', 'payments.*.details.*', 'payments.*.attachments', 'payments.*.attachments.*'])),
        ]);
        $register = CashRegister::forUser($user)->findOrFail($data['cash_register_id']);
        if ($quotation->status !== 'ordered') {
            throw ValidationException::withMessages(['quotation' => __('أمر البيع :number لم يعد مفتوحًا للإقفال.', ['number' => $quotation->displayNumber()])]);
        }
        $data['payments'] = app(\App\Services\PaymentMethods::class)->checkAll($register, $data['payments'], $user);
        $invoice = $this->service->invoice($quotation, $register, $data['payments'], $user, $data['type'] ?? 'simplified', self::quantities($quotation, $data['items']));

        return response()->json(PosController::invoicePayload($invoice) + ['order' => ['number' => $quotation->order_number, 'open' => $quotation->fresh()->status === 'ordered']], 201);
    }

    /**
     * كميات السلة ← بنود الأمر: البند المحدد (qid) أولًا ثم بنود الصنف نفسه ووحدته بالترتيب،
     * فسطر السلة الذي جمع بندين للصنف نفسه يتوزع عليهما. الصنف الذي ليس في الأمر يُرفض.
     */
    private static function quantities(Quotation $q, array $items): array
    {
        $rows = $q->items()->get();
        $left = $rows->mapWithKeys(fn ($i) => [$i->id => $i->remaining()])->all();
        $out = [];
        foreach ($items as $it) {
            $need = round((float) $it['quantity'], 3);
            $unit = isset($it['unit_id']) ? (int) $it['unit_id'] : null;
            $match = $rows->filter(fn ($i) => (int) $i->product_id === (int) $it['product_id'] && ($i->product_unit_id ? (int) $i->product_unit_id : null) === $unit)
                ->sortBy(fn ($i) => (int) $i->id === (int) ($it['qid'] ?? 0) ? 0 : 1, SORT_REGULAR, false);
            if ($match->isEmpty()) {
                throw ValidationException::withMessages(['items' => __('الصنف ليس من بنود أمر البيع :number. أقفل الأمر وحده ثم أضف الصنف في فاتورة أخرى.', ['number' => $q->order_number])]);
            }
            foreach ($match as $i) {
                $take = min($need, $left[$i->id]);
                if ($take > 0) {
                    $out[$i->id] = round(($out[$i->id] ?? 0) + $take, 3);
                    $left[$i->id] = round($left[$i->id] - $take, 3);
                    $need = round($need - $take, 3);
                }
            }
            if ($need > 0.0005) {
                $first = $match->first();
                throw ValidationException::withMessages(['items' => __('كمية «:name» أكبر من الباقي في أمر البيع (:remaining).', ['name' => $first->name, 'remaining' => rtrim(rtrim(number_format($match->sum(fn ($i) => $i->remaining()), 3, '.', ''), '0'), '.')])]);
            }
        }

        return $out;
    }
}
