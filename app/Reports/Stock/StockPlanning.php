<?php

namespace App\Reports\Stock;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Services\StockPlanning as Planner;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** تخطيط المخزون: الشراء المقترح حسب سرعة البيع، الأصناف الراكدة، وتصنيف ABC */
class StockPlanning extends Report
{
    public const VIEWS = ['buy' => 'الشراء المقترح', 'dead' => 'الراكد (بدون بيع)', 'abc' => 'تصنيف ABC'];

    public static function key(): string { return 'stock-planning'; }

    public static function title(): string { return 'تخطيط المخزون'; }

    public static function group(): string { return 'stock'; }

    public static function description(): string { return 'من حركة البيع الفعلية: سرعة البيع اليومية وأيام التغطية والمطلوب في أوامر شراء مفتوحة ← الكمية المقترح شراؤها. «الراكد» = رصيد بدون أي بيع في الفترة وقيمته المجمّدة. «ABC» = الأصناف حسب مساهمتها في المبيعات (A أعلى 80%).'; }

    public function filters(): array { return ['branch', 'location', 'category', 'plan_view', 'plan_days', 'plan_target']; }

    private function view(ReportContext $ctx): string { return $ctx->str('plan_view', array_keys(self::VIEWS), 'buy'); }

    private function days(ReportContext $ctx): int { return (int) $ctx->str('plan_days', array_map('strval', array_keys(Planner::DAYS)), '30'); }

    private function target(ReportContext $ctx): int { return (int) $ctx->str('plan_target', array_map('strval', array_keys(Planner::TARGETS)), '30'); }

    public function columns(ReportContext $ctx): array
    {
        return match ($this->view($ctx)) {
            'dead' => ['product' => ['الصنف', 'text'], 'sku' => ['الرمز', 'text'], 'location' => ['الموقع', 'text'], 'qty' => ['الرصيد', 'qty'],
                'value' => ['القيمة بالتكلفة', 'money'], 'last_sale' => ['آخر بيع', 'date'], 'idle' => ['أيام بدون بيع', 'text']],
            'abc' => ['product' => ['الصنف', 'text'], 'sku' => ['الرمز', 'text'], 'qty' => ['الكمية المباعة', 'qty'], 'revenue' => ['المبيعات', 'money'],
                'share' => ['النسبة', 'percent'], 'cumulative' => ['التراكمي', 'percent'], 'class' => ['الفئة', 'text'], 'stock' => ['الرصيد الحالي', 'qty']],
            default => ['product' => ['الصنف', 'text'], 'sku' => ['الرمز', 'text'], 'location' => ['الموقع', 'text'], 'qty' => ['المتوفر', 'qty'],
                'on_order' => ['في أوامر شراء', 'qty'], 'velocity' => ['البيع / يوم', 'qty'], 'cover' => ['يكفي (يوم)', 'text'],
                'suggested' => ['المقترح شراؤه', 'qty'], 'cost' => ['التكلفة التقديرية', 'money']],
        };
    }

    private function locations(ReportContext $ctx): Collection
    {
        return DB::table('locations')->whereIn('branch_id', $ctx->branchIds)
            ->when($ctx->int('location'), fn ($q, $v) => $q->where('id', $v))->pluck('id');
    }

    public function rows(ReportContext $ctx): Collection
    {
        $view = $this->view($ctx);
        if ($view === 'abc') {
            return $this->abc($ctx);
        }
        $plan = Planner::plan($ctx->estId, $this->locations($ctx), $this->days($ctx), $this->target($ctx), $ctx->int('category'));
        $loc = fn ($r) => $r->code.' · '.$r->loc;

        if ($view === 'dead') {
            return $plan->filter(fn ($r) => $r->stock > 0 && $r->used <= 0)
                ->map(fn ($r) => ['product' => $r->name, 'sku' => $r->sku, 'location' => $loc($r), 'qty' => $r->stock,
                    'value' => round($r->stock * (float) $r->cost, 2), 'last_sale' => $r->last_sale ?? '—',
                    'idle' => $r->last_sale ? (string) (int) \Illuminate\Support\Carbon::parse($r->last_sale)->diffInDays(now()) : 'لم يُبع إطلاقًا'])
                ->sortByDesc('value')->values();
        }

        return $plan->filter(fn ($r) => $r->suggested > 0)->sortBy(fn ($r) => $r->cover ?? -1)
            ->map(fn ($r) => ['product' => $r->name, 'sku' => $r->sku, 'location' => $loc($r), 'qty' => $r->stock, 'on_order' => $r->on_order,
                'velocity' => $r->velocity, 'cover' => $r->stock <= 0 ? 'نفد' : ($r->cover === null ? '—' : ($r->cover < 1 ? 'أقل من يوم' : (string) floor($r->cover))),
                'suggested' => $r->suggested, 'cost' => round($r->suggested * (float) $r->cost, 2)])
            ->values();
    }

    private function abc(ReportContext $ctx): Collection
    {
        $since = now()->subDays($this->days($ctx));
        $rows = DB::table('invoice_items as it')->join('invoices', 'invoices.id', '=', 'it.invoice_id')->join('products as p', 'p.id', '=', 'it.product_id')
            ->where('invoices.establishment_id', $ctx->estId)->whereIn('invoices.branch_id', $ctx->branchIds)->where('invoices.status', 'issued')
            ->whereIn('invoices.kind', \App\Models\Invoice::SALES_KINDS)->where('invoices.issued_at', '>=', $since)
            ->where('p.type', '!=', 'service') // الخدمات ما لها مخزون
            ->when($ctx->int('category'), fn ($q, $v) => $q->where('p.category_id', $v))
            ->groupBy('p.id', 'p.name', 'p.sku')
            ->selectRaw('p.id, p.name, p.sku, SUM('.ReportContext::sign().' * it.quantity * COALESCE(it.unit_factor, 1)) as qty, SUM('.ReportContext::sign().' * it.line_total) as revenue')
            ->havingRaw('SUM('.ReportContext::sign().' * it.line_total) > 0')->orderByDesc('revenue')->get();
        $total = (float) $rows->sum('revenue');
        $stock = DB::table('stock_levels')->whereIn('location_id', $this->locations($ctx))->whereIn('product_id', $rows->pluck('id'))
            ->groupBy('product_id')->selectRaw('product_id, SUM(quantity) as q')->pluck('q', 'product_id');
        $cum = 0.0;

        return $rows->map(function ($r) use ($total, $stock, &$cum) {
            $share = $total > 0 ? (float) $r->revenue / $total * 100 : 0;
            $before = $cum;
            $cum += $share;

            return ['product' => $r->name, 'sku' => $r->sku, 'qty' => (float) $r->qty, 'revenue' => round((float) $r->revenue, 2),
                'share' => round($share, 2), 'cumulative' => round(min(100, $cum), 2),
                // الفئة حسب التراكمي قبل الصنف: أول ما يتجاوز الحد يبقى في الفئة الأعلى
                'class' => $before < 80 ? 'A' : ($before < 95 ? 'B' : 'C'), 'stock' => (float) ($stock[$r->id] ?? 0)];
        });
    }

    public function actions(ReportContext $ctx): array
    {
        $loc = $ctx->int('location');
        if ($this->view($ctx) !== 'buy' || ! $loc) {
            return [];
        }
        $out = [];
        if ($ctx->user->can('stock')) {
            $out[] = ['اضبط حدود الطلب من سرعة البيع', route('stock-planning.reorder-levels', ['location' => $loc, 'days' => $this->days($ctx)]), 'post',
                'يصبح حد الطلب لكل صنف بِيع في الفترة = مبيعات 10 أيام (7 توريد + 3 أمان). الأصناف التي لم تُبع لن تتغير. هل أنت متأكد؟'];
        }
        if ($ctx->user->can('purchase')) {
            $out[] = ['أمر شراء بالمقترح لهذا الموقع', route('purchase-orders.create', ['plan' => $loc, 'days' => $this->days($ctx), 'target' => $this->target($ctx)])];
        }

        return $out;
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        return match ($this->view($ctx)) {
            'dead' => [
                ['أصناف راكدة', $rows->count(), 'int', null],
                ['قيمة مجمّدة', $rows->sum('value'), 'money', 'bad'],
                ['لم تُبع إطلاقًا', $rows->where('last_sale', '—')->count(), 'int', null],
            ],
            'abc' => [
                ['فئة A', $rows->where('class', 'A')->count(), 'int', null],
                ['فئة B', $rows->where('class', 'B')->count(), 'int', null],
                ['فئة C', $rows->where('class', 'C')->count(), 'int', null],
                ['المبيعات', $rows->sum('revenue'), 'money', null],
            ],
            default => [
                ['أصناف تحتاج شراء', $rows->count(), 'int', null],
                ['تخلص خلال أسبوع', $rows->filter(fn ($r) => is_numeric($r['cover']) ? $r['cover'] < 7 : in_array($r['cover'], ['نفد', 'أقل من يوم'], true))->count(), 'int', 'bad'],
                ['تكلفة المقترح', $rows->sum('cost'), 'money', null],
            ],
        };
    }
}
