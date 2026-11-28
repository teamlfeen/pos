<?php

namespace App\Reports\Purchases;

use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PurchasesByProduct extends Report
{
    public static function key(): string { return 'purchases-by-product'; }

    public static function title(): string { return __('المشتريات حسب الصنف'); }

    public static function group(): string { return 'purchases'; }

    public static function description(): string { return __('الكميات المشتراة ومتوسط سعر الشراء وآخر سعر لكل صنف.'); }

    public function filters(): array { return ['range', 'branch', 'supplier', 'product']; }

    public function columns(ReportContext $ctx): array
    {
        return ['name' => [__('الصنف'), 'text'], 'sku' => [__('الرمز'), 'text'], 'qty' => [__('الكمية'), 'qty'], 'amount' => [__('قبل الضريبة'), 'money'],
            'vat' => [__('الضريبة'), 'money'], 'avg_cost' => [__('متوسط سعر الشراء'), 'money'], 'min_cost' => [__('أقل سعر'), 'money'], 'max_cost' => [__('أعلى سعر'), 'money']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $s = "(CASE WHEN purchases.kind = 'purchase' THEN 1 ELSE -1 END)";

        return DB::table('purchase_items')->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->join('products', 'products.id', '=', 'purchase_items.product_id')
            ->where('purchases.establishment_id', $ctx->estId)->whereIn('purchases.branch_id', $ctx->branchIds)
            ->whereBetween('purchases.purchase_date', $ctx->range->dates())
            ->when($ctx->int('supplier'), fn ($q, $v) => $q->where('purchases.party_id', $v))
            ->when($ctx->int('product'), fn ($q, $v) => $q->where('purchase_items.product_id', $v))
            ->groupBy('products.id')
            ->selectRaw("MAX(products.name) name, MAX(products.sku) sku, SUM($s * purchase_items.quantity * purchase_items.unit_factor) qty,
                SUM($s * (purchase_items.line_total - purchase_items.vat)) amount, SUM($s * purchase_items.vat) vat,
                MIN(purchase_items.unit_cost / purchase_items.unit_factor) min_cost, MAX(purchase_items.unit_cost / purchase_items.unit_factor) max_cost")
            ->get()->map(fn ($r) => [
                'name' => $r->name, 'sku' => $r->sku, 'qty' => (float) $r->qty, 'amount' => round((float) $r->amount, 2), 'vat' => round((float) $r->vat, 2),
                'avg_cost' => $r->qty > 0 ? round($r->amount / $r->qty, 2) : 0, 'min_cost' => (float) $r->min_cost, 'max_cost' => (float) $r->max_cost,
            ])->sortByDesc('amount')->values();
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        $t = parent::totals($ctx, $rows);
        unset($t['avg_cost'], $t['min_cost'], $t['max_cost']);

        return $t;
    }
}
