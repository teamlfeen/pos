<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * فاتورة مشتريات من مورد تدخل مخزون الموقع المختار.
 * items: [{product_id, unit_id?, quantity, unit_cost (قبل الضريبة، لوحدة الشراء), vat_rate?}] — المخزون يزيد بالكمية × المعامل
 * payments: [{method: cash|transfer|credit, amount, financial_account_id?, reference?}] — النقد من صندوق cash_register_id
 */
class PurchaseService
{
    public function __construct(private readonly StockService $stock) {}

    public function create(array $data, User $user): Purchase
    {
        $estId = $user->establishment_id;
        $location = Location::with('branch')->whereHas('branch', fn ($q) => $q->where('establishment_id', $estId))->findOrFail($data['location_id']);
        $supplier = Party::where('establishment_id', $estId)->findOrFail($data['party_id']);
        $register = isset($data['cash_register_id']) ? CashRegister::with('openSession')->where('branch_id', $location->branch_id)->findOrFail($data['cash_register_id']) : null;
        $est = $location->branch->establishment;

        $products = Product::with('taxRate', 'units')->where('establishment_id', $estId)->whereIn('id', array_column($data['items'] ?? [], 'product_id'))->get()->keyBy('id');
        $lines = [];
        foreach ($data['items'] ?? [] as $row) {
            $product = $products[$row['product_id']] ?? null;
            $qty = (float) ($row['quantity'] ?? 0);
            $cost = (float) ($row['unit_cost'] ?? 0);
            $unit = $product && ! empty($row['unit_id']) ? $product->units->firstWhere('id', (int) $row['unit_id']) : null;
            if (! $product || $qty <= 0 || $cost < 0 || (! empty($row['unit_id']) && ! $unit)) {
                throw ValidationException::withMessages(['items' => 'تحقق من الأصناف والوحدات والكميات والتكلفة.']);
            }
            $tax = Tax::forPurchase($product, $est, $supplier, isset($row['vat_rate']) && $row['vat_rate'] !== '' ? (float) $row['vat_rate'] : null);
            $net = round($qty * $cost, 2);
            $vat = round($net * $tax['vat_rate'] / 100, 2);
            $lines[] = ['product' => $product, 'unit' => $unit, 'factor' => $unit ? (float) $unit->factor : 1.0, 'quantity' => $qty, 'unit_cost' => $cost, ...$tax, 'vat' => $vat, 'line_total' => round($net + $vat, 2), 'net' => $net];
        }
        if (! $lines) {
            throw ValidationException::withMessages(['items' => 'أضف صنفاً واحداً على الأقل.']);
        }

        $total = round(array_sum(array_column($lines, 'line_total')), 2);
        $payments = array_values(array_filter($data['payments'] ?? [], fn ($p) => (float) ($p['amount'] ?? 0) > 0));
        $sum = array_sum(array_map(fn ($p) => (float) $p['amount'], $payments));
        if ($sum - $total > 0.009) {
            throw ValidationException::withMessages(['payments' => 'المدفوع أكبر من إجمالي الفاتورة.']);
        }
        // الباقي يصير آجل على المورد
        if ($total - $sum > 0.009) {
            $payments[] = ['method' => 'credit', 'amount' => round($total - $sum, 2)];
        }

        return DB::transaction(function () use ($data, $user, $estId, $location, $supplier, $register, $lines, $total, $payments) {
            $purchase = Purchase::create([
                'establishment_id' => $estId,
                'branch_id' => $location->branch_id,
                'location_id' => $location->id,
                'cash_register_id' => $register?->id,
                'party_id' => $supplier->id,
                'number' => DocumentNumber::next($estId, $location->branch_id, 'purchase', $location->branch->code),
                'supplier_invoice_number' => $data['supplier_invoice_number'] ?? null,
                'kind' => 'purchase',
                'status' => 'received',
                'subtotal' => round(array_sum(array_column($lines, 'net')), 2),
                'vat' => round(array_sum(array_column($lines, 'vat')), 2),
                'total' => $total,
                'purchase_date' => $data['purchase_date'] ?? now()->toDateString(),
                'notes' => $data['notes'] ?? null,
                'user_id' => $user->id,
            ]);

            foreach ($lines as $line) {
                $product = $line['product'];
                $purchase->items()->create([
                    'product_id' => $product->id, 'quantity' => $line['quantity'], 'unit_cost' => $line['unit_cost'],
                    'product_unit_id' => $line['unit']?->id, 'unit_name' => $line['unit']?->name ?? Product::unitLabel($product->unit), 'unit_factor' => $line['factor'],
                    'vat_rate' => $line['vat_rate'], 'tax_category' => $line['tax_category'], 'tax_exemption_code' => $line['tax_exemption_code'], 'tax_exemption_reason' => $line['tax_exemption_reason'], 'vat' => $line['vat'], 'line_total' => $line['line_total'],
                ]);
                $baseQty = $line['quantity'] * $line['factor'];
                $baseCost = $line['unit_cost'] / $line['factor'];
                $this->stock->move($location->id, $product, $baseQty, 'purchase', $purchase, $user, $baseCost, true);
                $this->stock->updateAverageCost($product, $baseQty, $baseCost);
            }

            $paid = 0;
            foreach ($payments as $p) {
                $amount = round((float) $p['amount'], 2);
                if ($p['method'] === 'credit') {
                    $supplier->decrement('balance', $amount); // سالب = مستحق للمورد

                    continue;
                }
                $accountId = match ($p['method']) {
                    'cash' => $register?->cash_account_id ?? throw ValidationException::withMessages(['cash_register_id' => 'اختر الصندوق اللي يصرف النقد.']),
                    'transfer' => FinancialAccount::where('establishment_id', $estId)->findOrFail($p['financial_account_id'] ?? 0)->id,
                    default => throw ValidationException::withMessages(['payments' => 'طريقة دفع غير مدعومة للمشتريات.']),
                };
                CashMovement::create([
                    'establishment_id' => $estId,
                    'branch_id' => $location->branch_id,
                    'cash_register_id' => $p['method'] === 'cash' ? $register->id : null,
                    'register_session_id' => $p['method'] === 'cash' ? $register->openSession?->id : null,
                    'direction' => 'out',
                    'method' => $p['method'],
                    'amount' => $amount,
                    'financial_account_id' => $accountId,
                    'reference' => $p['reference'] ?? null,
                    'category' => 'purchase',
                    'source_type' => $purchase->getMorphClass(),
                    'source_id' => $purchase->id,
                    'party_id' => $supplier->id,
                    'description' => $purchase->number.' — '.$supplier->name,
                    'user_id' => $user->id,
                ]);
                $paid += $amount;
            }

            $purchase->update([
                'paid' => $paid,
                'payment_status' => $paid + 0.009 >= $total ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'),
            ]);

            return $purchase->load('items');
        });
    }
}
