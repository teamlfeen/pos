<?php

namespace App\PublicApi;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\PaymentTerminal;
use App\Models\User;
use App\Services\OnlineOrderService;
use App\Services\SaleService;
use App\Services\Tax;
use App\Support\Currency;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * الفواتير والطلبات الإلكترونية في الواجهة البرمجية العامة (TAS-3371، المرحلة 2).
 * الفاتورة تصدر من SaleService كما في نقطة البيع (الضريبة والمخزون والقيود وZATCA)، من صندوق له وردية مفتوحة.
 * الطلب يدخل قائمة «الطلبات الإلكترونية» كطلبات زد وسلة (OnlineOrderService::placeExternal) فيجهّزه الفرع ويفوتره.
 */
class Sales
{
    public const PAYMENT_METHODS = ['cash', 'card', 'transfer', 'credit'];

    public function __construct(private Establishment $est) {}

    public function invoices()
    {
        return Invoice::query()->where('invoices.establishment_id', $this->est->id)->where('invoices.status', '!=', 'draft');
    }

    public function orders()
    {
        return OnlineOrder::query()->where('online_orders.establishment_id', $this->est->id)->whereNotIn('online_orders.status', OnlineOrder::UNPAID);
    }

    public function findInvoice(string $id): Invoice
    {
        return $this->invoices()->where('public_id', $id)->first() ?? throw ApiError::notFound('invoice');
    }

    public function findOrder(string $id): OnlineOrder
    {
        return $this->orders()->where('public_id', $id)->first() ?? throw ApiError::notFound('order');
    }

    public function invoice(Invoice $i): array
    {
        $i->loadMissing(['items.product:id,public_id', 'payments.terminal:id,public_id', 'payments.financialAccount:id,public_id', 'party:id,public_id',
            'branch:id,public_id', 'cashRegister:id,public_id', 'originalInvoice:id,public_id']);

        return [
            'id' => $i->public_id, 'object' => 'invoice', 'number' => $i->number, 'type' => $i->type, 'kind' => $i->kind, 'status' => $i->status,
            'payment_status' => $i->payment_status, 'branch' => $i->branch?->public_id, 'register' => $i->cashRegister?->public_id,
            'customer' => $i->party?->public_id, 'original_invoice' => $i->originalInvoice?->public_id, 'order' => $i->online_order_id ? OnlineOrder::whereKey($i->online_order_id)->value('public_id') : null,
            'subtotal' => Catalog::money($i->subtotal), 'discount' => Catalog::money($i->discount), 'vat' => Catalog::money($i->vat),
            'total' => Catalog::money($i->total), 'paid' => Catalog::money($i->paid), 'currency' => Currency::code($this->est->currency),
            'items' => $i->items->map(fn ($l) => ['product' => $l->product?->public_id, 'name' => $l->name, 'quantity' => (float) $l->quantity,
                'unit_price' => Catalog::money($l->unit_price), 'discount' => Catalog::money($l->discount), 'vat_rate' => (float) $l->vat_rate,
                'vat' => Catalog::money($l->vat), 'total' => Catalog::money($l->line_total)])->values()->all(),
            'payments' => $i->payments->map(fn ($p) => ['method' => $p->method, 'amount' => Catalog::money($p->amount), 'reference' => $p->reference,
                'terminal' => $p->terminal?->public_id, 'account' => $p->financialAccount?->public_id])->values()->all(),
            'notes' => $i->notes, 'url' => $i->public_token ? route('invoices.public', $i->public_token) : null,
            'issued_at' => $i->issued_at?->toIso8601ZuluString(), 'created_at' => $i->created_at?->toIso8601ZuluString(),
        ];
    }

    public function order(OnlineOrder $o): array
    {
        $o->loadMissing(['items.product:id,public_id', 'party:id,public_id', 'branch:id,public_id', 'store:id,public_id', 'invoice:id,public_id']);

        return [
            'id' => $o->public_id, 'object' => 'order', 'number' => $o->number, 'status' => $o->status, 'source' => $o->source ?: 'store',
            'external_id' => $o->external_id, 'external_number' => $o->external_number, 'store' => $o->store?->public_id, 'branch' => $o->branch?->public_id,
            'customer' => $o->party?->public_id, 'customer_name' => $o->customer_name, 'customer_phone' => $o->customer_phone,
            'fulfilment' => $o->fulfilment, 'address' => $o->address, 'notes' => $o->notes,
            'subtotal' => Catalog::money($o->subtotal), 'delivery_fee' => Catalog::money($o->delivery_fee), 'total' => Catalog::money($o->total),
            'currency' => Currency::code($this->est->currency), 'paid' => (bool) $o->paid_online, 'invoice' => $o->invoice?->public_id,
            'items' => $o->items->map(fn ($l) => ['product' => $l->product?->public_id, 'name' => $l->name, 'quantity' => (float) $l->quantity,
                'price' => Catalog::money($l->price), 'total' => Catalog::money($l->line_total)])->values()->all(),
            'created_at' => $o->created_at?->toIso8601ZuluString(), 'updated_at' => $o->updated_at?->toIso8601ZuluString(),
            'completed_at' => $o->completed_at?->toIso8601ZuluString(),
        ];
    }

    /**
     * فاتورة بيع من صندوق (register) له وردية مفتوحة. السعر اختياري لكل سطر (بدونه سعر الصنف أو قائمة أسعار العميل والعروض)،
     * والدفعات cash وcard (بجهاز شبكة terminal) وtransfer (إلى حساب account برقم مرجع) وcredit (آجل على العميل).
     */
    public function createInvoice(array $in, Catalog $catalog, Inventory $inventory, Customers $customers, User $actor): Invoice
    {
        $d = Validator::make($in, [
            'register' => ['required', 'string', 'max:40'], 'customer' => ['nullable', 'string', 'max:40'], 'type' => ['nullable', 'in:simplified,standard'],
            'items' => ['required', 'array', 'min:1', 'max:200'], 'items.*.product' => ['required', 'string', 'max:40'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'], 'items.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'payments' => ['required', 'array', 'min:1', 'max:10'], 'payments.*.method' => ['required', Rule::in(self::PAYMENT_METHODS)],
            'payments.*.amount' => ['required', 'numeric', 'gt:0', 'max:9999999'], 'payments.*.reference' => ['nullable', 'string', 'max:100'],
            'payments.*.terminal' => ['nullable', 'string', 'max:40'], 'payments.*.account' => ['nullable', 'string', 'max:40'],
            'payments.*.due_date' => ['nullable', 'date_format:Y-m-d'], 'notes' => ['nullable', 'string', 'max:500'],
        ])->validate();
        $register = $inventory->findRegister($d['register']);
        $party = filled($d['customer'] ?? null) ? $customers->find($d['customer']) : null;

        $items = array_map(fn ($l) => array_filter(['product_id' => $catalog->findProduct($l['product'])->id, 'quantity' => (float) $l['quantity'],
            'price' => isset($l['price']) ? (float) $l['price'] : null, 'discount' => isset($l['discount']) ? (float) $l['discount'] : null], fn ($v) => $v !== null), $d['items']);
        $payments = array_map(function ($p, $n) use ($register) {
            $row = ['method' => $p['method'], 'amount' => (float) $p['amount'], 'reference' => $p['reference'] ?? null, 'due_date' => $p['due_date'] ?? null];
            if ($p['method'] === 'card') {
                $row['payment_terminal_id'] = PaymentTerminal::where('branch_id', $register->branch_id)->where('is_active', true)->where('public_id', $p['terminal'] ?? '')->value('id')
                    ?? throw new ApiError(422, 'invalid_request_error', 'terminal_missing', __('اختر جهاز شبكة تابعًا لفرع الصندوق.'), "payments.$n.terminal");
            }
            if ($p['method'] === 'transfer') {
                $row['financial_account_id'] = $this->paymentAccounts()->where('public_id', $p['account'] ?? '')->value('id')
                    ?? throw new ApiError(422, 'invalid_request_error', 'account_missing', __('اختر الحساب المحوَّل إليه.'), "payments.$n.account");
            }

            return array_filter($row, fn ($v) => $v !== null);
        }, $d['payments'], array_keys($d['payments']));

        $invoice = app(SaleService::class)->create($register, array_filter([
            'party_id' => $party?->id, 'type' => $d['type'] ?? null, 'items' => $items, 'payments' => $payments, 'notes' => $d['notes'] ?? null,
        ], fn ($v) => $v !== null), $actor);

        return $invoice->fresh();
    }

    /** حسابات التحويل المتاحة لدفعات transfer: البنوك والمحافظ واشتر الآن وادفع لاحقًا */
    public function paymentAccounts()
    {
        return FinancialAccount::query()->where('establishment_id', $this->est->id)->where('is_active', true)->whereIn('type', ['bank', 'wallet', 'bnpl']);
    }

    public function terminals()
    {
        return PaymentTerminal::query()->whereIn('branch_id', Branch::where('establishment_id', $this->est->id)->select('id'))->where('is_active', true);
    }

    /**
     * طلب من قناة بيع خارجية: يدخل «الطلبات الإلكترونية» بحالة «جديد» ويحجز الكمية، ثم يقبله الفرع ويفوتره كطلبات المتجر.
     * external_id فريد لكل منشأة، والسعر شامل الضريبة كما دفعه العميل (بدونه سعر الصنف).
     */
    public function createOrder(array $in, Catalog $catalog): OnlineOrder
    {
        $d = Validator::make($in, [
            'external_id' => ['required', 'string', 'max:64'], 'external_number' => ['nullable', 'string', 'max:40'], 'store' => ['nullable', 'string', 'max:40'],
            'customer_name' => ['required', 'string', 'max:120'], 'customer_phone' => ['required', 'string', 'max:20'],
            'fulfilment' => ['required', 'in:pickup,delivery'], 'address' => ['required_if:fulfilment,delivery', 'nullable', 'string', 'max:500'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:100000'], 'paid' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:200'], 'items.*.product' => ['required', 'string', 'max:40'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'], 'items.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ])->validate();
        $stores = OnlineStore::where('establishment_id', $this->est->id);
        $store = filled($d['store'] ?? null) ? (clone $stores)->where('public_id', $d['store'])->first() : (clone $stores)->orderBy('id')->first();
        if (! $store) {
            throw new ApiError(filled($d['store'] ?? null) ? 404 : 409, 'invalid_request_error', 'store_missing', __('أنشئ المتجر الإلكتروني أولًا: الطلبات تُجهَّز من فرعه.'), 'store');
        }
        if ($existing = $this->orders()->where('source', 'api')->where('external_id', $d['external_id'])->first()) {
            throw new ApiError(409, 'invalid_request_error', 'order_exists', __('الطلب :external مسجّل من قبل (:id).', ['external' => $d['external_id'], 'id' => $existing->public_id]), 'external_id');
        }

        $mapped = array_map(function ($l) use ($catalog) {
            $p = $catalog->findProduct($l['product']);
            $price = isset($l['price']) ? (float) $l['price']
                : ($this->est->prices_include_vat ? (float) $p->price : round((float) $p->price * (1 + Tax::forSale($p, $this->est)['vat_rate'] / 100), 2));

            return ['product' => $p, 'quantity' => (float) $l['quantity'], 'price' => $price];
        }, $d['items']);

        try {
            return app(OnlineOrderService::class)->placeExternal($store, 'api', [
                'id' => $d['external_id'], 'number' => $d['external_number'] ?? $d['external_id'], 'customer_name' => $d['customer_name'],
                'customer_phone' => $d['customer_phone'], 'delivery' => $d['fulfilment'] === 'delivery', 'address' => $d['address'] ?? null,
                'shipping' => (float) ($d['delivery_fee'] ?? 0), 'paid' => (bool) ($d['paid'] ?? false),
            ], $mapped)->fresh();
        } catch (UniqueConstraintViolationException) {
            throw new ApiError(409, 'invalid_request_error', 'order_exists', __('الطلب :external مسجّل من قبل.', ['external' => $d['external_id']]), 'external_id');
        }
    }

    /** إلغاء طلب أنشأته الواجهة البرمجية ولم يُفوتر بعد (طلبات المتجر وزد وسلة تُلغى من مصدرها) */
    public function cancelOrder(OnlineOrder $o, array $in): OnlineOrder
    {
        $d = Validator::make($in, ['reason' => ['required', 'string', 'max:255']])->validate();
        if ($o->source !== 'api') {
            throw new ApiError(409, 'invalid_request_error', 'order_not_cancellable', __('هذا الطلب لم يُنشأ من الواجهة البرمجية، فيُلغى من مصدره.'));
        }
        if ($o->status === 'cancelled' || $o->status === 'completed' || $o->invoice_id) {
            throw new ApiError(409, 'invalid_request_error', 'order_not_cancellable', __('الطلب :status فلا يُلغى.', ['status' => __(OnlineOrder::STATUSES[$o->status])]));
        }

        return app(OnlineOrderService::class)->cancel($o, $d['reason'], null, external: true)->fresh();
    }
}
