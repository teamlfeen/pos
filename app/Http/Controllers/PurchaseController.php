<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Services\PurchaseService;
use Illuminate\Http\RedirectResponse;
use App\Support\DateRange;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PurchaseController extends Controller
{
    public function index(Request $request): View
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
        $sums = (clone $filtered)->selectRaw("kind, COUNT(*) c, SUM(total) t, SUM(vat) v, SUM(total - paid) due")->groupBy('kind')->get()->keyBy('kind');

        return view('purchases', [
            'range' => $range,
            'stats' => [
                'count' => (int) ($sums['purchase']->c ?? 0),
                'total' => (float) ($sums['purchase']->t ?? 0),
                'returns' => (float) ($sums['purchase_return']->t ?? 0),
                'vat' => (float) ($sums['purchase']->v ?? 0) - (float) ($sums['purchase_return']->v ?? 0),
                'due' => (float) ($sums['purchase']->due ?? 0),
            ],
            'branches' => \App\Models\Branch::whereIn('id', $branchIds)->get(['id', 'name']),
            'purchases' => (clone $filtered)->with('supplier', 'location.branch', 'user')->latest('purchase_date')->latest('id')->paginate(20)->withQueryString(),
            'suppliers' => Party::where('establishment_id', $user->establishment_id)->where('is_supplier', true)->orderBy('name')->get(),
            'locations' => Location::with('branch')->whereIn('branch_id', $branchIds)->where('is_active', true)->get(),
            'registers' => CashRegister::with('branch')->whereIn('branch_id', $branchIds)->where('is_active', true)->get(),
            'accounts' => FinancialAccount::where('establishment_id', $user->establishment_id)->where('is_active', true)->where('type', '!=', 'cash')->get(),
            'products' => Product::with('taxRate', 'units')->where('establishment_id', $user->establishment_id)->where('type', 'stock')->orderBy('name')->get()
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'cost' => (float) $p->cost, 'unit' => Product::unitLabel($p->unit),
                    'units' => $p->units->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'factor' => (float) $u->factor, 'cost' => $u->cost !== null ? (float) $u->cost : round((float) $p->cost * (float) $u->factor, 4), 'default' => $u->is_default_purchase])->values(),
                    'vat' => \App\Services\Tax::forPurchase($p, $user->establishment, new Party(['vat_number' => 'x']))['vat_rate']]),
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
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'payments' => ['nullable', 'array'],
            'payments.*.method' => ['required', Rule::in(['cash', 'transfer'])],
            'payments.*.amount' => ['nullable', 'numeric', 'min:0'],
            'payments.*.financial_account_id' => ['nullable', 'integer'],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
        ]);
        $data['items'] = array_values(array_filter($data['items'], fn ($i) => ! empty($i['product_id']) && (float) ($i['quantity'] ?? 0) > 0));
        $purchase = $service->create($data, $request->user());

        return redirect()->route('purchases.index')->with('status', 'تم تسجيل فاتورة المشتريات '.$purchase->number.' وإدخالها للمخزون.');
    }
}
