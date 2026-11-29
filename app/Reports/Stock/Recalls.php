<?php

namespace App\Reports\Stock;

use App\Models\ProductRecall;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** متابعة استدعاءات المنتجات: الوصول للعملاء، والقطع المرتجعة وقيمتها، ومدة بقاء الاستدعاء مفتوحًا */
class Recalls extends Report
{
    public const STATUSES = ['open' => 'مفتوح', 'closed' => 'مغلق'];

    public static function key(): string { return 'recalls'; }

    public static function title(): string { return __('استدعاءات المنتجات'); }

    public static function group(): string { return 'stock'; }

    public static function description(): string { return __('لكل استدعاء: العملاء المتأثرون وحالة التواصل، ونسبة الوصول، والقطع المرتجعة وقيمة إشعارات الدائن، ومدة الاستدعاء.'); }

    public function filters(): array { return ['range', 'branch', 'product', 'recall_status']; }

    public function columns(ReportContext $ctx): array
    {
        return ['number' => [__('الاستدعاء'), 'code'], 'product' => [__('الصنف'), 'text'], 'reason' => [__('السبب'), 'text'], 'opened' => [__('تاريخ الفتح'), 'date'], 'status' => [__('الحالة'), 'text'],
            'contacts' => [__('عملاء متأثرون'), 'int'], 'pending' => [__('لم يُتواصل'), 'int'], 'contacted' => [__('تم التواصل'), 'int'], 'returned' => [__('أرجع القطعة'), 'int'],
            'resolved' => [__('تمت المعالجة'), 'int'], 'unreachable' => [__('تعذّر الوصول'), 'int'], 'reach' => [__('نسبة الوصول'), 'percent'],
            'sold_qty' => [__('قطع مباعة'), 'qty'], 'returned_qty' => [__('قطع مرتجعة'), 'qty'], 'refunds' => [__('قيمة المرتجعات'), 'money'], 'days' => [__('أيام الاستدعاء'), 'int']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $tz = config('app.display_timezone');
        $count = fn (string $s) => "SUM(CASE WHEN c.status = '$s' THEN 1 ELSE 0 END)";
        // العملاء في فروع المستخدم فقط (فاتورة البيع)
        $contacts = DB::table('product_recall_contacts as c')->join('invoices as i', 'i.id', '=', 'c.invoice_id')->whereIn('i.branch_id', $ctx->branchIds)
            // قيمة سطر القطعة المتأثرة في إشعار الدائن فقط (لا باقي أصناف الإشعار)
            ->leftJoin('invoice_items as ni', fn ($j) => $j->on('ni.invoice_id', '=', 'c.credit_note_id')->on('ni.original_item_id', '=', 'c.invoice_item_id'))
            ->groupBy('c.product_recall_id')
            ->selectRaw('c.product_recall_id rid, COUNT(*) contacts, '.$count('pending').' pending, '.$count('contacted').' contacted, '.$count('returned').' returned, '
                .$count('resolved').' resolved, '.$count('unreachable').' unreachable, SUM(c.quantity) sold_qty, '
                ."SUM(CASE WHEN c.status = 'returned' THEN c.quantity ELSE 0 END) returned_qty, COALESCE(SUM(ABS(ni.line_total)), 0) refunds");

        return ProductRecall::query()->with('product:id,public_id,name')->where('establishment_id', $ctx->estId)
            ->whereBetween('created_at', $ctx->range->between())
            ->when($ctx->int('product'), fn ($q, $v) => $q->where('product_id', $v))
            ->when($ctx->str('recall_status', array_keys(self::STATUSES)), fn ($q, $v) => $q->where('status', $v))
            ->leftJoinSub($contacts, 'x', 'x.rid', '=', 'product_recalls.id')
            ->select('product_recalls.*', 'x.contacts', 'x.pending', 'x.contacted', 'x.returned', 'x.resolved', 'x.unreachable', 'x.sold_qty', 'x.returned_qty', 'x.refunds')
            ->latest('product_recalls.created_at')->get()
            ->map(function (ProductRecall $r) use ($tz) {
                $n = (int) $r->contacts;
                $end = $r->closed_at ?? now();

                return ['number' => $r->number, 'product' => $r->product?->name, 'reason' => __(ProductRecall::REASONS[$r->reason] ?? $r->reason),
                    'opened' => $r->created_at->timezone($tz)->toDateString(), 'status' => __(self::STATUSES[$r->status] ?? $r->status),
                    'contacts' => $n, 'pending' => (int) $r->pending, 'contacted' => (int) $r->contacted, 'returned' => (int) $r->returned,
                    'resolved' => (int) $r->resolved, 'unreachable' => (int) $r->unreachable,
                    'reach' => $n ? round(($n - (int) $r->pending - (int) $r->unreachable) / $n * 100, 1) : null,
                    'sold_qty' => round((float) $r->sold_qty, 3), 'returned_qty' => round((float) $r->returned_qty, 3), 'refunds' => round((float) $r->refunds, 2),
                    'days' => (int) $r->created_at->diffInDays($end)];
            })->values();
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        $t = parent::totals($ctx, $rows);
        if ($t) {
            unset($t['days']);
            $t['reach'] = $t['contacts'] ? round(($t['contacts'] - $t['pending'] - $t['unreachable']) / $t['contacts'] * 100, 1) : null;
        }

        return $t;
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        if (! $t) {
            return [];
        }

        return [[__('استدعاءات مفتوحة'), $rows->where('status', __(self::STATUSES['open']))->count(), 'int', 'bad'], [__('عملاء لم يُتواصل معهم'), $t['pending'], 'int', $t['pending'] ? 'bad' : 'good'],
            [__('نسبة الوصول للعملاء'), $t['reach'] ?? 0, 'percent', null], [__('قيمة المرتجعات'), $t['refunds'], 'money', null]];
    }

    public function actions(ReportContext $ctx): array
    {
        return [[__('صفحة الاستدعاءات'), route('recalls.index')]];
    }
}
