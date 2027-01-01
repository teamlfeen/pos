<?php

namespace App\Reports\Stock;

use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** دفتر حركة المخزون: كل دخول وخروج بسببه ومصدره */
class StockMovements extends Report
{
    public const REASONS = [
        'sale' => 'بيع', 'sale_return' => 'مرتجع بيع', 'free_item' => 'إضافة مجانية', 'purchase' => 'شراء', 'purchase_return' => 'مرتجع شراء',
        'transfer_in' => 'تحويل وارد', 'transfer_out' => 'تحويل صادر', 'transfer_cancel' => 'إلغاء تحويل', 'transfer_reject' => 'مرفوض عند الاستلام (مُعاد للمرسل)', 'adjustment' => 'تعديل يدوي', 'count' => 'جرد مخزون',
        'manual_fill' => 'تعبئة يدوية', 'production' => 'إنتاج', 'production_use' => 'استهلاك في إنتاج', 'waste' => 'إتلاف',
    ];

    public static function key(): string { return 'stock-movements'; }

    public static function title(): string { return __('حركة المخزون (كرت الصنف)'); }

    public static function group(): string { return 'stock'; }

    public static function description(): string { return __('كل حركة دخول وخروج لصنف أو موقع: البيع، الشراء، التحويل، الجرد، الإنتاج، الإتلاف.'); }

    public function filters(): array { return ['range', 'branch', 'location', 'product', 'reason']; }

    public function columns(ReportContext $ctx): array
    {
        return ['date' => [__('التاريخ'), 'datetime'], 'product' => [__('الصنف'), 'text'], 'location' => [__('الموقع'), 'text'], 'reason' => [__('الحركة'), 'text'],
            'in' => [__('وارد'), 'qty'], 'out' => [__('صادر'), 'qty'], 'unit_cost' => [__('تكلفة الوحدة'), 'money'], 'value' => [__('القيمة'), 'money'], 'user' => [__('بواسطة'), 'text']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        return DB::table('stock_movements')->join('products', 'products.id', '=', 'stock_movements.product_id')
            ->join('locations', 'locations.id', '=', 'stock_movements.location_id')->join('branches', 'branches.id', '=', 'locations.branch_id')
            ->leftJoin('users', 'users.id', '=', 'stock_movements.user_id')
            ->where('products.establishment_id', $ctx->estId)->whereIn('locations.branch_id', $ctx->branchIds)
            ->whereBetween('stock_movements.created_at', $ctx->range->between())
            ->when($ctx->int('location'), fn ($q, $v) => $q->where('stock_movements.location_id', $v))
            ->when($ctx->int('product'), fn ($q, $v) => $q->where('stock_movements.product_id', $v))
            ->when($ctx->str('reason', array_keys(self::REASONS)), fn ($q, $v) => $q->where('stock_movements.reason', $v))
            ->orderBy('stock_movements.created_at')->orderBy('stock_movements.id')->limit(5000)
            ->get(['stock_movements.created_at as date', 'products.name as product', 'branches.code', 'locations.name as loc', 'stock_movements.reason',
                'stock_movements.quantity', 'stock_movements.unit_cost', 'users.name as user'])
            ->map(fn ($r) => [
                'date' => $r->date, 'product' => $r->product, 'location' => $r->code.' · '.$r->loc, 'reason' => __(self::REASONS[$r->reason] ?? $r->reason),
                'in' => $r->quantity > 0 ? (float) $r->quantity : 0, 'out' => $r->quantity < 0 ? -(float) $r->quantity : 0,
                'unit_cost' => (float) $r->unit_cost, 'value' => round((float) $r->quantity * (float) $r->unit_cost, 2), 'user' => $r->user ?? '—',
            ]);
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        $t = parent::totals($ctx, $rows);
        unset($t['unit_cost']);

        return $t;
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        return $t ? [[__('الحركات'), $rows->count(), 'int', null], [__('وارد'), $t['in'], 'qty', 'good'], [__('صادر'), $t['out'], 'qty', 'bad'], [__('صافي القيمة'), $t['value'], 'money', null]] : [];
    }
}
