<?php

namespace App\Reports\Sales;

use App\Reports\ReportContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** مبيعات وضع المطعم: الفاتورة تُنسب إلى طلبها (والمرتجع إلى طلب فاتورته الأصلية)، مع عدد الأشخاص (مرة لكل طلب، على فاتورة إغلاقه) ومتوسط الشخص */
abstract class RestaurantBreakdown extends SalesBreakdown
{
    /** يظهر في الكتالوج فقط لمنشأة فعّلت إضافة المطعم */
    public static function addon(): string { return 'restaurant'; }

    public function filters(): array { return ['range', 'branch', 'cashier']; }

    protected function joinOrder(Builder $q): void
    {
        // الطلب من الفاتورة الأصلية (المرتجع يُنسب إلى طلب أصله)، والطلب المقسّم له أكثر من فاتورة
        $q->leftJoin('invoices as oi', 'oi.id', '=', DB::raw('COALESCE(invoices.original_invoice_id, invoices.id)'))
            ->leftJoin('restaurant_orders as ro', 'ro.id', '=', 'oi.restaurant_order_id');
    }

    public function columns(ReportContext $ctx): array
    {
        $c = parent::columns($ctx);

        return array_slice($c, 0, 6, true) + ['guests' => [__('الأشخاص'), 'int'], 'per_guest' => [__('متوسط الشخص'), 'money']] + array_slice($c, 6, null, true);
    }

    public function rows(ReportContext $ctx): Collection
    {
        $q = $ctx->invoices(DB::table('invoices'))->where('invoices.kind', 'sale');
        [$key] = $this->dimension($q);
        $guests = $q->groupBy(DB::raw($key))->selectRaw("$key k, SUM(CASE WHEN ro.invoice_id = invoices.id THEN COALESCE(ro.guests, 0) ELSE 0 END) g, SUM(CASE WHEN ro.guests > 0 THEN invoices.total ELSE 0 END) s")->get()->keyBy('k');

        return parent::rows($ctx)->map(function ($r) use ($guests) {
            $g = $guests[$r['_k']] ?? null;
            $r['guests'] = (int) ($g->g ?? 0);
            $r['per_guest'] = $r['guests'] ? round((float) $g->s / $r['guests'], 2) : null;
            $r['_guest_sales'] = (float) ($g->s ?? 0);

            return $r;
        });
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        $t = parent::totals($ctx, $rows);
        if ($t) {
            $t['guests'] = (int) $rows->sum('guests');
            $t['per_guest'] = $t['guests'] ? round($rows->sum('_guest_sales') / $t['guests'], 2) : null;
        }

        return $t;
    }
}
