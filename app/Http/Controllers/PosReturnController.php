<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\GiftCard;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Services\ReturnService;
use App\Support\SalesPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * المرتجع والاستبدال السريع من نقطة البيع: مسح باركود الإيصال (رقم الفاتورة) أو رابطها العام،
 * اختيار الكميات، ثم الرد بطريقة الدفع أو «استبدال» = رصيد استرجاع يُخصم من السلة الحالية.
 * البضاعة ترجع لموقع الصندوق (ولو الفاتورة من فرع ثاني في نفس المنشأة).
 */
class PosReturnController extends Controller
{
    public const REASONS = ['تغيير رأي العميل', 'مقاس/لون غير مناسب', 'عيب مصنعي', 'تالف عند الاستلام', 'خطأ في الفاتورة'];

    public function lookup(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('return'), 403);
        $q = trim((string) $request->validate(['q' => ['required', 'string', 'max:300']])['q']);
        $invoice = $this->find($request->user()->establishment_id, $q);
        if (! $invoice) {
            throw ValidationException::withMessages(['q' => __('لم يُعثر على فاتورة بهذا الرقم.')]);
        }
        if ($invoice->kind !== 'sale' || $invoice->status !== 'issued') {
            throw ValidationException::withMessages(['q' => __('المستند :number ليس فاتورة بيع قابلة للإرجاع.', ['number' => $invoice->number])]);
        }

        return response()->json($this->payload($invoice));
    }

    public function store(Request $request, ReturnService $returns): JsonResponse
    {
        abort_unless($request->user()->can('return'), 403);
        $data = $request->validate([
            'cash_register_id' => ['required', 'integer'],
            'invoice_id' => ['required', 'integer'],
            'items' => ['required', 'array', 'max:300'],
            'items.*.invoice_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.serials' => ['nullable', 'array', 'max:1000'],
            'items.*.serials.*' => ['string', 'max:60'],
            'refund.method' => ['required', Rule::in(['cash', 'card', 'transfer', 'credit', 'gift_card', 'exchange', 'bnpl', 'online'])],
            'refund.payment_terminal_id' => ['nullable', 'integer'],
            'refund.terminal_transaction' => ['nullable', 'uuid'], // استرداد نير باي من شاشة العميل (BUG-5211)
            'refund.financial_account_id' => ['nullable', 'integer'],
            'refund.reference' => ['nullable', 'string', 'max:100'],
            'reason' => ['nullable', 'string', 'max:255'],
            'restock_codes' => ['boolean'], // رموز المنتجات الرقمية المرتجعة تعود إلى المخزون (إن لم يُعرض الرمز في صفحة التسليم)
        ]);
        $user = $request->user();
        $register = CashRegister::forUser($user)->findOrFail($data['cash_register_id']);
        $invoice = Invoice::where('establishment_id', $user->establishment_id)->findOrFail($data['invoice_id']);

        $exchange = $data['refund']['method'] === 'exchange';
        if ($exchange) {
            $data['refund'] = ['method' => 'gift_card']; // رصيد استرجاع (أو نفس بطاقة الهدية لو الأصل مدفوع بها)
        }
        $note = $returns->create($invoice, $register, [...$data, 'location_id' => $register->location_id, 'exchange' => $exchange], $user);

        $cardId = $note->payments->where('method', 'gift_card')->sortByDesc('amount')->first()?->gift_card_id;
        $card = $cardId ? GiftCard::find($cardId) : null;

        return response()->json([
            'id' => $note->id,
            'number' => $note->number,
            'total' => (float) $note->total,
            'refunds' => $note->payments->map(fn ($p) => ['method' => $p->method, 'amount' => (float) $p->amount, 'label' => isset($p->meta['card_of']) ? $p->methodLabel([]) : (isset($p->meta['bnpl_of']) ? $p->meta['label'] : null)])->values(),
            'show_url' => route('invoices.show', $note),
            'print_url' => route('invoices.print', [$note, 'autoprint' => 1]),
            'pdf_url' => route('invoices.pdf', $note),
            'exchange' => $exchange,
            // الاستبدال: نقطة البيع تضيف القسيمة كدفعة على السلة (الرمز السري للكاشير فقط)
            'credit' => $card ? [
                'code' => $card->code,
                'pin' => $exchange && $card->invoice_id === $note->id ? $card->pin : null, // رمز بطاقة العميل نفسها ما ينعرض
                'new' => $card->invoice_id === $note->id,
                'masked' => $card->maskedCode(),
                'balance' => (float) $card->fresh()->balance,
                'print_url' => route('gift-cards.print', $card),
            ] : null,
            'party_id' => $note->party_id,
        ], 201);
    }

    /** رقم الفاتورة (كامل أو بدون حساسية حروف) أو الرابط العام /i/{token} أو الرمز نفسه */
    private function find(int $establishmentId, string $q): ?Invoice
    {
        $base = Invoice::where('establishment_id', $establishmentId);
        if (preg_match('~/i/([A-Za-z0-9]{40})~', $q, $m) || preg_match('~^([A-Za-z0-9]{40})$~', $q, $m)) {
            if ($hit = (clone $base)->where('public_token', $m[1])->first()) {
                return $hit;
            }
        }
        $number = strtoupper(preg_replace('/\s+/', '', $q));

        return (clone $base)->whereRaw('UPPER(number) = ?', [$number])->first()
            // آخر جزء فقط (مثلًا 35 أو 000035) — لو تطابق فاتورة وحدة بالضبط
            ?? (ctype_digit($number) ? $this->bySuffix($base, $number) : null);
    }

    private function bySuffix($base, string $digits): ?Invoice
    {
        $hits = (clone $base)->where('kind', 'sale')->where('number', 'like', '%-'.str_pad(ltrim($digits, '0'), 6, '0', STR_PAD_LEFT))->limit(2)->get();

        return $hits->count() === 1 ? $hits->first() : null;
    }

    private function payload(Invoice $invoice): array
    {
        $invoice->load('items.product:id,public_id,track_serials,return_rule,return_days', 'party:id,public_id,name,phone', 'branch:id,public_id,name', 'payments');
        $notes = Invoice::where('original_invoice_id', $invoice->id)->where('status', 'issued')->get(['id', 'public_id', 'number', 'total', 'issued_at']);
        $back = InvoiceItem::whereIn('invoice_id', $notes->pluck('id'))->get(['original_item_id', 'quantity', 'serials', 'line_total'])->groupBy('original_item_id');
        $tz = config('app.display_timezone');

        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'issued_at' => $invoice->issued_at->timezone($tz)->format('Y-m-d H:i'),
            'age_days' => (int) $invoice->issued_at->startOfDay()->diffInDays(now()->startOfDay()),
            'branch' => $invoice->branch?->name,
            'party' => $invoice->party ? ['id' => $invoice->party->id, 'name' => $invoice->party->name] : null,
            'buyer' => $invoice->buyer_name,
            'total' => (float) $invoice->total,
            'paid_by' => $invoice->payments->pluck('method')->unique()->values(),
            // تابي وتمارا (TAS-3200): الرد عبر المزود حسب سياسة المنشأة
            'bnpl' => collect(ReturnService::bnplPayments($invoice))->map(fn ($b) => ['name' => $b['name'], 'amount' => $b['amount'], 'left' => $b['left'], 'online' => (bool) $b['online_payment_id']])->values(),
            // رابط الدفع بالبطاقة (TAS-3358): الرد إلى البطاقة نفسها عبر البوابة
            'cards' => collect(ReturnService::cardPayments($invoice))->map(fn ($c) => ['name' => $c['name'], 'amount' => $c['amount'], 'left' => $c['left']])->values(),
            // «شبكة» بنير باي (BUG-5211): تُرد إلى البطاقة نفسها على شاشة العميل
            'tap' => collect(ReturnService::tapPayments($invoice))->map(fn ($t) => ['amount' => $t['amount'], 'left' => $t['left'], 'label' => $t['label'], 'masked_pan' => $t['masked_pan']])->values(),
            'tap_url' => route('pos.returns.tap', $invoice),
            'bnpl_refund' => SalesPolicy::for($invoice->establishment)['returns']['bnpl_refund'],
            'returned_total' => (float) $notes->sum('total'),
            'returns' => $notes->map(fn ($n) => ['number' => $n->number, 'total' => (float) $n->total, 'url' => route('invoices.show', $n)])->values(),
            'show_url' => route('invoices.show', $invoice),
            'items' => $invoice->items->map(function (InvoiceItem $item) use ($back) {
                $prev = $back[$item->id] ?? collect();
                $returnedSerials = $prev->flatMap(fn ($r) => $r->serials ?? [])->all();

                return [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'factor' => (float) $item->unit_factor ?: 1,
                    'name' => $item->name.$item->unitSuffix(),
                    'quantity' => (float) $item->quantity,
                    'returned' => (float) $prev->sum('quantity'),
                    'available' => round((float) $item->quantity - (float) $prev->sum('quantity'), 3),
                    'unit_refund' => (float) $item->quantity > 0 ? round((float) $item->line_total / (float) $item->quantity, 4) : 0,
                    // لحساب الرد كما يحسبه ReturnService (حصة تراكمية): قيمة السطر وما رُدّ منها سابقًا
                    'line_total' => (float) $item->line_total,
                    'refunded' => round((float) $prev->sum('line_total'), 2),
                    'track' => (bool) $item->product?->track_serials,
                    // قاعدة الصنف (TAS-3606) تظهر بجانب اسمه قبل المحاولة، والخادم يفرضها
                    'return_note' => match ($item->product?->return_rule) {
                        'none' => __('لا يُسترجع'),
                        'days' => __('ضمان استرجاع :period', ['period' => SalesPolicy::days((int) $item->product->return_days)]),
                        default => null,
                    },
                    'serials' => array_values(array_diff($item->serials ?? [], $returnedSerials)),
                ];
            })->values(),
        ];
    }
}
