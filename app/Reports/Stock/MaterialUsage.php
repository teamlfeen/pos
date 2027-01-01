<?php

namespace App\Reports\Stock;

use App\Models\Category;
use App\Models\Location;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * استهلاك الخامات النظري والفعلي (TAS-3967): النظري = ما خصمته الوصفات والإضافات والمجاني وأوامر الإنتاج،
 * والفعلي = النظري + الهدر + فرق الجرد. والفرق بينهما يكشف الهدر غير المسجل أو الوصفة غير الدقيقة.
 */
class MaterialUsage extends Report
{
    /** مصادر الاستهلاك النظري من حركات المخزون */
    private const THEORETICAL = ['sale', 'sale_return', 'free_item', 'production_use'];

    public static function key(): string { return 'material-usage'; }

    public static function title(): string { return __('استهلاك الخامات: النظري والفعلي'); }

    public static function group(): string { return 'stock'; }

    public static function description(): string
    {
        return __('لكل خامة في الفترة: ما يفترض أن يُستهلك حسب الوصفات والإضافات والمجاني، والهدر المسجل، وفرق الجرد، فالاستهلاك الفعلي. والفرق الكبير يعني هدرًا غير مسجل أو وصفة تحتاج إلى تعديل.');
    }

    public function filters(): array { return ['range', 'branch', 'location', 'category', 'product']; }

    public function columns(ReportContext $ctx): array
    {
        return [
            'name' => [__('الخامة'), 'text'], 'unit' => [__('الوحدة'), 'text'], 'recipe' => [__('بالوصفات والبيع'), 'qty'], 'free' => [__('مجاني'), 'qty'],
            'theoretical' => [__('الاستهلاك النظري'), 'qty'], 'waste' => [__('هدر'), 'qty'], 'count' => [__('فرق الجرد'), 'qty'], 'actual' => [__('الاستهلاك الفعلي'), 'qty'],
            'variance' => [__('نسبة الفرق'), 'percent'], 'cost' => [__('تكلفة الفرق'), 'money'],
        ];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $locations = $ctx->int('location') ? collect([$ctx->int('location')]) : Location::whereIn('branch_id', $ctx->branchIds)->pluck('id');
        $sum = fn (array $reasons) => 'SUM(CASE WHEN m.reason IN ('.implode(', ', array_map(fn ($r) => "'$r'", $reasons)).') THEN -m.quantity ELSE 0 END)';

        return DB::table('stock_movements as m')->join('products as p', 'p.id', '=', 'm.product_id')
            ->where('p.establishment_id', $ctx->estId)->where('p.type', 'stock')->where('p.is_sellable', false)
            ->whereIn('m.location_id', $locations)->whereBetween('m.created_at', $ctx->range->between())
            ->whereIn('m.reason', [...self::THEORETICAL, 'waste', 'count', 'adjustment'])
            ->when($ctx->int('category'), fn ($q, $v) => $q->whereIn('p.category_id', Category::subtree($v)))
            ->when($ctx->int('product'), fn ($q, $v) => $q->where('m.product_id', $v))
            ->groupBy('m.product_id')
            ->selectRaw('MAX(p.name) name, MAX(p.name_en) name_en, MAX(p.unit) unit, MAX(p.cost) cost, '
                .$sum(['sale', 'sale_return', 'production_use']).' recipe, '.$sum(['free_item']).' free, '.$sum(['waste']).' waste, '.$sum(['count', 'adjustment']).' count_diff')
            ->get()
            ->map(function ($r) {
                $theory = (float) $r->recipe + (float) $r->free;
                $diff = (float) $r->waste + (float) $r->count_diff;

                return [
                    'name' => app()->getLocale() !== 'ar' && filled($r->name_en) ? $r->name_en : $r->name, 'unit' => __((string) $r->unit),
                    'recipe' => round((float) $r->recipe, 3), 'free' => round((float) $r->free, 3), 'theoretical' => round($theory, 3),
                    'waste' => round((float) $r->waste, 3), 'count' => round((float) $r->count_diff, 3), 'actual' => round($theory + $diff, 3),
                    'variance' => self::margin($diff, $theory), 'cost' => round($diff * (float) $r->cost, 2),
                ];
            })->sortByDesc(fn ($r) => abs($r['cost']))->values();
    }

    /** الكميات بوحدات مختلفة لا تُجمع: الإجمالي لتكلفة الفرق فقط */
    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        return $rows->isEmpty() ? null : ['cost' => round($rows->sum('cost'), 2)];
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        return $t ? [
            [__('تكلفة الفرق'), $t['cost'], 'money', $t['cost'] > 0 ? 'bad' : null],
            [__('خامات فرقها أكثر من 5%'), $rows->filter(fn ($r) => abs((float) $r['variance']) > 5)->count(), 'int', null],
        ] : [];
    }
}
