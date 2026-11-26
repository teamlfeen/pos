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

        return view('purchases', [
            'purchases' => Purchase::with('supplier', 'location.branch', 'user')->where('establishment_id', $user->establishment_id)
                ->whereIn('branch_id', $branchIds)->latest('id')->paginate(20),
            'suppliers' => Party::where('establishment_id', $user->establishment_id)->where('is_supplier', true)->orderBy('name')->get(),
            'locations' => Location::with('branch')->whereIn('branch_id', $branchIds)->where('is_active', true)->get(),
            'registers' => CashRegister::with('branch')->whereIn('branch_id', $branchIds)->where('is_active', true)->get(),
            'accounts' => FinancialAccount::where('establishment_id', $user->establishment_id)->where('is_active', true)->where('type', '!=', 'cash')->get(),
            'products' => Product::where('establishment_id', $user->establishment_id)->where('type', 'stock')->orderBy('name')->get(['id', 'name', 'sku', 'cost']),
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
