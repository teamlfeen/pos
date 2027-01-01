<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseOrder;
use App\Models\SerialNumber;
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
        // النقد يُصرف من أي صندوق في المنشأة (ولو في فرع غير فرع الاستلام)، فتُسجَّل الحركة على فرع الصندوق
        $register = isset($data['cash_register_id']) ? CashRegister::with('openSession')->whereIn('branch_id', $user->branchIds())->where('is_active', true)->findOrFail($data['cash_register_id']) : null;
        $est = $location->branch->establishment;

        $products = Product::with('taxRate', 'units')->where('establishment_id', $estId)->whereIn('id', array_column($data['items'] ?? [], 'product_id'))->get()->keyBy('id');
        $lines = [];
        foreach ($data['items'] ?? [] as $row) {
            $product = $products[$row['product_id']] ?? null;
            $qty = (float) ($row['quantity'] ?? 0);
            $cost = (float) ($row['unit_cost'] ?? 0);
            $unit = $product && ! empty($row['unit_id']) ? $product->units->firstWhere('id', (int) $row['unit_id']) : null;
            if (! $product || $qty <= 0 || $cost < 0 || (! empty($row['unit_id']) && ! $unit)) {
                throw ValidationException::withMessages(['items' => __('تحقق من الأصناف والوحدات والكميات والتكلفة.')]);
            }
            $tax = Tax::forPurchase($product, $est, $supplier, isset($row['vat_rate']) && $row['vat_rate'] !== '' ? (float) $row['vat_rate'] : null);
            $net = round($qty * $cost, 2);
            $vat = round($net * $tax['vat_rate'] / 100, 2);
            // الصنف المتتبَّع يُستلم بدفعة وتاريخ انتهاء
            $batchNo = trim((string) ($row['batch_no'] ?? ''));
            if ($product->track_batches && ($batchNo === '' || empty($row['expires_on']))) {
                throw ValidationException::withMessages(['items' => __('«:name» يتتبع الدفعات: اكتب رقم الدفعة وتاريخ الانتهاء.', ['name' => $product->name])]);
            }
            // الصنف المتتبَّع بالرقم التسلسلي: رقم لكل قطعة (بالوحدة الأساسية)، ورقم الدفعة اختياري يُكتب على كل القطع
            $serials = $product->track_serials ? SerialNumber::parse($row['serials'] ?? []) : null;
            if ($product->track_serials) {
                $pieces = $qty * ($unit ? (float) $unit->factor : 1.0);
                if (abs($pieces - round($pieces)) > 0.0005 || count($serials) !== (int) round($pieces)) {
                    throw ValidationException::withMessages(['items' => __('«:name» يتتبع الأرقام التسلسلية: اكتب رقمًا لكل قطعة (:pieces رقم، مكتوب :written).', ['name' => $product->name, 'pieces' => (int) round($pieces), 'written' => count($serials)])]);
                }
            }
            $lines[] = ['serials' => $serials, 'purchase_order_item_id' => $row['purchase_order_item_id'] ?? null, 'batch_no' => $product->track_batches || ($product->track_serials && $batchNo !== '') ? mb_substr($batchNo, 0, 40) : null, 'expires_on' => $product->track_batches ? $row['expires_on'] : null, 'product' => $product, 'unit' => $unit, 'factor' => $unit ? (float) $unit->factor : 1.0, 'quantity' => $qty, 'unit_cost' => $cost, ...$tax, 'vat' => $vat, 'line_total' => round($net + $vat, 2), 'net' => $net];
        }
        if (! $lines) {
            throw ValidationException::withMessages(['items' => __('أضف صنفًا واحدًا على الأقل.')]);
        }

        $total = round(array_sum(array_column($lines, 'line_total')), 2);
        // advance: خصم من الدفعة المقدمة لأمر الشراء (المبلغ الفاضي = الأقل من المتاح والإجمالي)
        foreach ($data['payments'] ?? [] as $k => $p) {
            if (($p['method'] ?? null) !== 'advance') {
                continue;
            }
            $po = PurchaseOrder::where('establishment_id', $estId)->find($data['purchase_order_id'] ?? 0)
                ?? throw ValidationException::withMessages(['payments' => __('الخصم من الدفعة المقدمة لفواتير أوامر الشراء فقط.')]);
            $available = $po->advanceBalance();
            $want = isset($p['amount']) && $p['amount'] !== '' ? round((float) $p['amount'], 2) : min($available, $total);
            if ($want - $available > 0.009) {
                throw ValidationException::withMessages(['payments' => __('الدفعة المقدمة المتاحة على :order هي :amount فقط.', ['order' => $po->number, 'amount' => number_format($available, 2)])]);
            }
            $data['payments'][$k]['amount'] = $want;
        }
        $payments = array_values(array_filter($data['payments'] ?? [], fn ($p) => (float) ($p['amount'] ?? 0) > 0));
        $sum = array_sum(array_map(fn ($p) => (float) $p['amount'], $payments));
        if ($sum - $total > 0.009) {
            throw ValidationException::withMessages(['payments' => __('المدفوع أكبر من إجمالي الفاتورة.')]);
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
                'purchase_order_id' => $data['purchase_order_id'] ?? null,
                'kind' => 'purchase',
                'status' => 'received',
                'subtotal' => round(array_sum(array_column($lines, 'net')), 2),
                'vat' => round(array_sum(array_column($lines, 'vat')), 2),
                'total' => $total,
                'purchase_date' => $data['purchase_date'] ?? now()->toDateString(),
                'due_date' => $data['due_date'] ?? \Illuminate\Support\Carbon::parse($data['purchase_date'] ?? now()->toDateString())->addDays((int) $supplier->payment_terms_days)->toDateString(),
                'notes' => $data['notes'] ?? null,
                'user_id' => $user->id,
            ]);

            foreach ($lines as $line) {
                $product = $line['product'];
                $purchase->items()->create([
                    'product_id' => $product->id, 'quantity' => $line['quantity'], 'unit_cost' => $line['unit_cost'],
                    'product_unit_id' => $line['unit']?->id, 'unit_name' => $line['unit']?->name ?? Product::unitLabel($product->unit), 'unit_factor' => $line['factor'],
                    'vat_rate' => $line['vat_rate'], 'tax_category' => $line['tax_category'], 'tax_exemption_code' => $line['tax_exemption_code'], 'tax_exemption_reason' => $line['tax_exemption_reason'], 'vat' => $line['vat'], 'line_total' => $line['line_total'],
                    'batch_no' => $line['batch_no'], 'expires_on' => $line['expires_on'], 'purchase_order_item_id' => $line['purchase_order_item_id'], 'serials' => $line['serials'],
                ]);
                $baseQty = $line['quantity'] * $line['factor'];
                $baseCost = $line['unit_cost'] / $line['factor'];
                $this->stock->move($location->id, $product, $baseQty, 'purchase', $purchase, $user, $baseCost, true,
                    array_filter(['batch_no' => $line['batch_no'], 'expires_on' => $line['expires_on'], 'serials' => $line['serials']]) ?: null);
                $this->stock->updateAverageCost($product, $baseQty, $baseCost);
            }

            $paid = 0;
            foreach ($payments as $p) {
                $amount = round((float) $p['amount'], 2);
                if ($p['method'] === 'advance') {
                    $purchase->increment('advance_applied', $amount);
                    $paid += $amount;

                    continue;
                }
                if ($p['method'] === 'credit') {
                    $supplier->decrement('balance', $amount); // سالب = مستحق للمورد

                    continue;
                }
                $accountId = match ($p['method']) {
                    'cash' => $register?->cash_account_id ?? throw ValidationException::withMessages(['cash_register_id' => __('اختر الصندوق الذي يصرف النقد.')]),
                    'transfer' => FinancialAccount::where('establishment_id', $estId)->selectable()->findOrFail($p['financial_account_id'] ?? 0)->id,
                    default => throw ValidationException::withMessages(['payments' => __('طريقة دفع غير مدعومة للمشتريات.')]),
                };
                CashMovement::create([
                    'establishment_id' => $estId,
                    'branch_id' => $p['method'] === 'cash' ? $register->branch_id : $location->branch_id,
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

    /**
     * مردود مشتريات من فاتورة: lines [original_item_id => qty] بنفس وحدة الشراء وتكلفتها وضريبتها،
     * يخرج من نفس الموقع، والتسوية: credit يخفض المستحق للمورد، cash يدخل صندوق الموقع، transfer يدخل حسابًا.
     */
    public function createReturn(Purchase $original, array $data, User $user): Purchase
    {
        if ($original->isReturn()) {
            throw ValidationException::withMessages(['lines' => __('لا يمكن عمل مردود من مردود.')]);
        }

        return DB::transaction(function () use ($original, $data, $user) {
            $original = Purchase::with('items.product', 'location.branch', 'supplier')->lockForUpdate()->findOrFail($original->id);
            $returned = $original->returnedQuantities();
            $back = PurchaseItem::whereIn('purchase_id', $original->returns()->select('id'))->whereNotNull('original_item_id')
                ->groupBy('original_item_id')->selectRaw('original_item_id, SUM(line_total) as line_total, SUM(vat) as vat')->get()->keyBy('original_item_id');
            $lines = [];
            foreach ($original->items as $item) {
                $qty = round((float) ($data['lines'][$item->id] ?? 0), 3);
                if ($qty <= 0) {
                    continue;
                }
                $left = round((float) $item->quantity - ($returned[$item->id] ?? 0), 3);
                if ($qty - $left > 0.0005) {
                    throw ValidationException::withMessages(['lines' => __('كمية مردود «:name» أكبر من المتبقي (:left).', ['name' => $item->product->name, 'left' => $left])]);
                }
                // الحصة تراكمية من قيمة السطر وضريبته: مردود السطر كله على دفعات يساوي قيمته بلا فرق تقريب مع المورد
                $ratio = min(1, (($returned[$item->id] ?? 0) + $qty) / (float) $item->quantity);
                $before = $back[$item->id] ?? null;
                $vat = round(round((float) $item->vat * $ratio, 2) - (float) ($before->vat ?? 0), 2);
                $total = round(round((float) $item->line_total * $ratio, 2) - (float) ($before->line_total ?? 0), 2);
                $net = round($total - $vat, 2);
                // الصنف المتتبَّع: القطع المختارة للمردود، وإلا الأقدم من نفس فاتورة الشراء
                $lines[] = compact('item', 'qty', 'net', 'vat', 'total') + ['serials' => SerialNumber::parse($data['serials'][$item->id] ?? [])];
            }
            if (! $lines) {
                throw ValidationException::withMessages(['lines' => __('حدد كمية مردود لصنف واحد على الأقل.')]);
            }

            $total = round(array_sum(array_column($lines, 'total')), 2);
            $method = $data['refund_method'] ?? 'credit';
            $register = null;
            $accountId = null;
            if ($method === 'cash') {
                $register = CashRegister::with('openSession')->where('branch_id', $original->branch_id)->find($data['cash_register_id'] ?? 0)
                    ?? throw ValidationException::withMessages(['cash_register_id' => __('اختر الصندوق الذي يستلم النقد من المورد.')]);
                $accountId = $register->cash_account_id;
            } elseif ($method === 'transfer') {
                $accountId = FinancialAccount::where('establishment_id', $original->establishment_id)->whereIn('type', FinancialAccount::TRANSFER_TYPES)->find($data['financial_account_id'] ?? 0)?->id
                    ?? throw ValidationException::withMessages(['financial_account_id' => __('اختر الحساب الذي استلم التحويل.')]);
            }

            $branch = $original->location->branch;
            $return = Purchase::create([
                'establishment_id' => $original->establishment_id,
                'branch_id' => $original->branch_id,
                'location_id' => $original->location_id,
                'cash_register_id' => $register?->id,
                'party_id' => $original->party_id,
                'number' => DocumentNumber::next($original->establishment_id, $branch->id, 'purchase_return', $branch->code),
                'supplier_invoice_number' => $data['supplier_reference'] ?? null,
                'kind' => 'purchase_return',
                'original_purchase_id' => $original->id,
                'return_reason' => $data['reason'] ?? 'other',
                'refund_method' => $method,
                'status' => 'received',
                'subtotal' => round(array_sum(array_column($lines, 'net')), 2),
                'vat' => round(array_sum(array_column($lines, 'vat')), 2),
                'total' => $total,
                'paid' => $method === 'credit' ? 0 : $total,
                'payment_status' => $method === 'credit' ? 'credit' : 'paid',
                'purchase_date' => $data['return_date'] ?? now()->toDateString(),
                'notes' => $data['notes'] ?? null,
                'user_id' => $user->id,
            ]);

            foreach ($lines as $l) {
                $item = $l['item'];
                $factor = (float) ($item->unit_factor ?: 1);
                $return->items()->create([
                    'product_id' => $item->product_id, 'original_item_id' => $item->id, 'quantity' => $l['qty'], 'unit_cost' => $item->unit_cost,
                    'product_unit_id' => $item->product_unit_id, 'unit_name' => $item->unit_name, 'unit_factor' => $factor,
                    'vat_rate' => $item->vat_rate, 'tax_category' => $item->tax_category, 'tax_exemption_code' => $item->tax_exemption_code, 'tax_exemption_reason' => $item->tax_exemption_reason,
                    'vat' => $l['vat'], 'line_total' => $l['total'],
                ]);
                $baseQty = $l['qty'] * $factor;
                $baseCost = (float) $item->unit_cost / $factor;
                // مردود صنف متتبَّع يخرج من نفس دفعة الاستلام
                $this->stock->move($original->location_id, $item->product, -$baseQty, 'purchase_return', $return, $user, $baseCost, false, array_filter(['batch_no' => $item->batch_no, 'serials' => $l['serials'] ?? null, 'prefer_purchase' => $original->id]));
                $this->stock->updateAverageCost($item->product->refresh(), -$baseQty, $baseCost);
            }

            if ($method === 'credit') {
                $original->supplier->increment('balance', $total); // يقل المستحق للمورد (أو يصير له رصيد علينا)
            } else {
                CashMovement::create([
                    'establishment_id' => $original->establishment_id,
                    'branch_id' => $original->branch_id,
                    'cash_register_id' => $register?->id,
                    'register_session_id' => $register?->openSession?->id,
                    'direction' => 'in',
                    'method' => $method,
                    'amount' => $total,
                    'financial_account_id' => $accountId,
                    'reference' => $data['reference'] ?? null,
                    'category' => 'purchase',
                    'source_type' => $return->getMorphClass(),
                    'source_id' => $return->id,
                    'party_id' => $original->party_id,
                    'description' => 'مردود مشتريات '.$return->number.' — '.$original->supplier->name,
                    'user_id' => $user->id,
                ]);
            }

            return $return->load('items');
        });
    }
}
