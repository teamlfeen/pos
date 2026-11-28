<?php

namespace App\Reports\Purchases;

use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PurchasesBySupplier extends Report
{
    public static function key(): string { return 'purchases-by-supplier'; }

    public static function title(): string { return __('المشتريات حسب المورد'); }

    public static function group(): string { return 'purchases'; }

    public static function description(): string { return __('فواتير ومرتجعات كل مورد، الضريبة، المدفوع والمتبقي.'); }

    public function filters(): array { return ['range', 'branch', 'supplier']; }

    public function columns(ReportContext $ctx): array
    {
        return ['name' => [__('المورد'), 'text'], 'vat_number' => [__('الرقم الضريبي'), 'text'], 'count' => [__('الفواتير'), 'int'], 'purchases' => [__('المشتريات'), 'money'],
            'returns' => [__('المرتجعات'), 'money'], 'vat' => [__('ضريبة المدخلات'), 'money'], 'net' => [__('الصافي'), 'money'], 'due' => [__('غير مدفوع'), 'money']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        return DB::table('purchases')->join('parties', 'parties.id', '=', 'purchases.party_id')
            ->where('purchases.establishment_id', $ctx->estId)->whereIn('purchases.branch_id', $ctx->branchIds)
            ->whereBetween('purchases.purchase_date', $ctx->range->dates())
            ->when($ctx->int('supplier'), fn ($q, $v) => $q->where('purchases.party_id', $v))
            ->groupBy('purchases.party_id')
            ->selectRaw("MAX(parties.name) name, MAX(parties.vat_number) vat_number,
                SUM(CASE WHEN purchases.kind = 'purchase' THEN 1 ELSE 0 END) count,
                SUM(CASE WHEN purchases.kind = 'purchase' THEN purchases.total ELSE 0 END) purchases,
                SUM(CASE WHEN purchases.kind = 'purchase' THEN 0 ELSE purchases.total END) returns,
                SUM(CASE WHEN purchases.kind = 'purchase' THEN purchases.vat ELSE -purchases.vat END) vat,
                SUM(CASE WHEN purchases.kind = 'purchase' THEN purchases.total - purchases.paid ELSE 0 END) due")
            ->get()->map(fn ($r) => [
                'name' => $r->name, 'vat_number' => $r->vat_number ?? '—', 'count' => (int) $r->count, 'purchases' => (float) $r->purchases,
                'returns' => (float) $r->returns, 'vat' => (float) $r->vat, 'net' => (float) $r->purchases - (float) $r->returns, 'due' => (float) $r->due,
            ])->sortByDesc('net')->values();
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        return $t ? [[__('صافي المشتريات'), $t['net'], 'money', null], [__('ضريبة المدخلات'), $t['vat'], 'money', null], [__('غير مدفوع'), $t['due'], 'money', 'warn'], [__('الموردين'), $rows->count(), 'int', null]] : [];
    }
}
