<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\SerialNumber;
use App\Services\PurchaseService;
use App\Services\Tax;
use App\Support\DateRange;
use App\Support\Spreadsheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PurchaseController extends Controller
{
    public function index(Request $request): View|Response
    {
        $user = $request->user();
        abort_unless($user->can('purchase'), 403);
        $branchIds = $user->branchIds();
        $range = DateRange::fromRequest($request);
        $filtered = Purchase::where('establishment_id', $user->establishment_id)->whereIn('branch_id', $branchIds)
            ->whereBetween('purchase_date', $range->dates())
            ->when($request->integer('supplier'), fn ($q, $v) => $q->where('party_id', $v))
            ->when($request->integer('branch'), fn ($q, $v) => $q->where('branch_id', $v))
            ->when(in_array($request->query('payment'), ['paid', 'partial', 'unpaid'], true), fn ($q) => $q->where('payment_status', $request->query('payment')))
            ->when(trim((string) $request->query('q')), fn ($q, $v) => $q->where(fn ($q) => $q->where('number', 'like', "%{$v}%")->orWhere('supplier_invoice_number', 'like', "%{$v}%")));
        if ($format = Spreadsheet::format($request->query('export'))) {
            $pay = ['paid' => __('مدفوعة'), 'partial' => __('جزئي'), 'unpaid' => __('آجل')];

            return Spreadsheet::download('purchases-'.implode('_', $range->dates()),
                [__('الرقم'), __('التاريخ'), __('النوع'), __('المورد'), __('فاتورة المورد'), __('الفرع / الموقع'), __('قبل الضريبة'), __('الضريبة'), __('الإجمالي'), __('المدفوع'), __('المتبقي'), __('حالة الدفع'), __('المستخدم')],
                (clone $filtered)->with('supplier', 'location.branch', 'user')->latest('purchase_date')->latest('id')->get()->map(fn ($p) => [
                    $p->number, $p->purchase_date?->toDateString(), $p->kind === 'purchase_return' ? __('مرتجع') : __('شراء'), $p->supplier?->name, $p->supplier_invoice_number,
                    trim(($p->location?->branch?->name ?? '').' · '.($p->location?->name ?? ''), ' ·'),
                    round((float) $p->total - (float) $p->vat, 2), (float) $p->vat, (float) $p->total, (float) $p->paid, round((float) $p->total - (float) $p->paid, 2),
                    $pay[$p->payment_status] ?? $p->payment_status, $p->user?->name,
                ]), $format, __('المشتريات'));
        }
        $sums = (clone $filtered)->selectRaw('kind, COUNT(*) c, SUM(total) t, SUM(vat) v, SUM(total - paid) due')->groupBy('kind')->get()->keyBy('kind');

        return view('purchases', [
            'range' => $range,
            'stats' => [
                'count' => (int) ($sums['purchase']->c ?? 0),
                'total' => (float) ($sums['purchase']->t ?? 0),
                'returns' => (float) ($sums['purchase_return']->t ?? 0),
                'vat' => (float) ($sums['purchase']->v ?? 0) - (float) ($sums['purchase_return']->v ?? 0),
                // المستحق = غير المدفوع من الفواتير − مرتجعات خُصمت من رصيد المورد
                'due' => max(0, (float) ($sums['purchase']->due ?? 0) - (float) ($sums['purchase_return']->due ?? 0)),
            ],
            'branches' => Branch::whereIn('id', $branchIds)->get(['id', 'public_id', 'name']),
            'purchases' => (clone $filtered)->with('supplier', 'location.branch', 'user')->latest('purchase_date')->latest('id')->paginate(20)->withQueryString(),
            'suppliers' => Party::where('establishment_id', $user->establishment_id)->where('is_supplier', true)->orderBy('name')->get(),
            'locations' => Location::with('branch')->whereIn('branch_id', $branchIds)->where('is_active', true)->get(),
            'registers' => CashRegister::with('branch')->whereIn('branch_id', $branchIds)->where('is_active', true)->get(),
            'accounts' => FinancialAccount::where('establishment_id', $user->establishment_id)->where('is_active', true)->whereIn('type', FinancialAccount::TRANSFER_TYPES)->get(),
            'products' => Product::with('taxRate', 'units')->where('establishment_id', $user->establishment_id)->where('type', 'stock')->where('is_purchasable', true)->orderBy('name')->get()
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'cost' => (float) $p->cost, 'unit' => Product::unitLabel($p->unit), 'batches' => (bool) $p->track_batches, 'serials' => (bool) $p->track_serials,
                    'units' => $p->units->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'factor' => (float) $u->factor, 'cost' => $u->cost !== null ? (float) $u->cost : round((float) $p->cost * (float) $u->factor, 4), 'default' => $u->is_default_purchase])->values(),
                    'vat' => Tax::forPurchase($p, $user->establishment, new Party(['vat_number' => 'x']))['vat_rate']]),
        ]);
    }

    public function store(Request $request, PurchaseService $service): RedirectResponse
    {
        abort_unless($request->user()->can('purchase'), 403);
        $data = $request->validate([
            'party_id' => ['required', 'integer'],
            'location_id' => ['required', 'integer', Rule::in($request->user()->branchIds()->isEmpty() ? [] : Location::whereIn('branch_id', $request->user()->branchIds())->pluck('id'))],
            'cash_register_id' => ['nullable', 'integer'],
            'supplier_invoice_number' => ['nullable', 'string', 'max:50'],
            'purchase_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.batch_no' => ['nullable', 'string', 'max:40'],
            'items.*.expires_on' => ['nullable', 'date'],
            'items.*.serials' => ['nullable', 'string', 'max:20000'],
            'payments' => ['nullable', 'array'],
            'payments.*.method' => ['required', Rule::in(['cash', 'transfer'])],
            'payments.*.amount' => ['nullable', 'numeric', 'min:0'],
            'payments.*.financial_account_id' => ['nullable', 'integer'],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
            'pay_mode' => ['nullable', Rule::in(['cash', 'transfer', 'later'])],
        ]);
        // «ادفع لاحقًا»: الفاتورة كلها آجلة على المورد مهما وصل من مبالغ
        if (($data['pay_mode'] ?? null) === 'later') {
            $data['payments'] = [];
            unset($data['cash_register_id']);
        }
        unset($data['pay_mode']);
        $data['items'] = array_values(array_filter($data['items'], fn ($i) => ! empty($i['product_id']) && (float) ($i['quantity'] ?? 0) > 0));
        $purchase = $service->create($data, $request->user());

        return redirect()->route('purchases.show', $purchase)->with('status', __('تم تسجيل فاتورة المشتريات :number وإدخالها للمخزون.', ['number' => $purchase->number]));
    }

    public function show(Request $request, Purchase $purchase): View
    {
        $this->authorizePurchase($request, $purchase);
        $purchase->load('items.product', 'supplier', 'location.branch', 'user', 'original', 'returns.user', 'movements.financialAccount', 'cashRegister');
        $returned = $purchase->isReturn() ? [] : $purchase->returnedQuantities();
        $stock = DB::table('stock_levels')->where('location_id', $purchase->location_id)->whereIn('product_id', $purchase->items->pluck('product_id'))->pluck('quantity', 'product_id');

        return view('purchase', [
            'p' => $purchase,
            'returned' => $returned,
            'stock' => $stock,
            // قطع هذه الفاتورة اللي لسه في المخزون بنفس الموقع (اختيارها في المردود)
            'serialsInStock' => SerialNumber::where(['purchase_id' => $purchase->id, 'location_id' => $purchase->location_id, 'status' => 'in_stock'])->orderBy('serial')->get(['id', 'product_id', 'serial'])->groupBy('product_id'),
            'canReturn' => ! $purchase->isReturn() && $purchase->items->contains(fn ($i) => (float) $i->quantity - ($returned[$i->id] ?? 0) > 0.0005),
            'registers' => CashRegister::where('branch_id', $purchase->branch_id)->where('is_active', true)->get(),
            'accounts' => FinancialAccount::where('establishment_id', $purchase->establishment_id)->where('is_active', true)->whereIn('type', FinancialAccount::TRANSFER_TYPES)->get(),
        ]);
    }

    public function storeReturn(Request $request, Purchase $purchase, PurchaseService $service): RedirectResponse
    {
        $this->authorizePurchase($request, $purchase);
        $data = $request->validate([
            'lines' => ['required', 'array'],
            'lines.*' => ['nullable', 'numeric', 'min:0'],
            'serials' => ['nullable', 'array'],
            'serials.*' => ['nullable', 'array'],
            'serials.*.*' => ['string', 'max:60'],
            'reason' => ['required', Rule::in(array_keys(Purchase::RETURN_REASONS))],
            'refund_method' => ['required', Rule::in(array_keys(Purchase::REFUND_METHODS))],
            'cash_register_id' => ['nullable', 'required_if:refund_method,cash', 'integer'],
            'financial_account_id' => ['nullable', 'required_if:refund_method,transfer', 'integer'],
            'reference' => ['nullable', 'string', 'max:100'],
            'supplier_reference' => ['nullable', 'string', 'max:50'],
            'return_date' => ['nullable', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $return = $service->createReturn($purchase, $data, $request->user());

        return redirect()->route('purchases.show', $return)->with('status', __('صدر إشعار مردود المشتريات :number وخرجت الكميات من :location.', ['number' => $return->number, 'location' => $purchase->location->name]));
    }

    /** فاتورة مشتريات أو إشعار مردود A4 للطباعة */
    public function voucher(Request $request, Purchase $purchase): View
    {
        $this->authorizePurchase($request, $purchase);
        $purchase->load('items.product', 'supplier', 'location.branch', 'user', 'original', 'movements.financialAccount');

        return view('purchase-voucher', ['p' => $purchase, 'est' => $request->user()->establishment]);
    }

    private function authorizePurchase(Request $request, Purchase $purchase): void
    {
        $user = $request->user();
        abort_unless($user->can('purchase') && $purchase->establishment_id === $user->establishment_id && $user->branchIds()->contains($purchase->branch_id), 403);
    }
}
