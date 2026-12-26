<?php

namespace App\Reports;

use Illuminate\Support\Collection;

/**
 * تقرير: عنوان + فلاتر + أعمدة + صفوف. العرض والتصدير والطباعة موحّدة في ReportController.
 * أنواع الأعمدة: text | money | qty | int | percent | date | datetime
 */
abstract class Report
{
    /** المفتاح في الرابط */
    abstract public static function key(): string;

    abstract public static function title(): string;

    /** sales | finance | tax | stock | purchases | parties */
    abstract public static function group(): string;

    /** مفتاح الإضافة التي يتبعها التقرير (null = متاح دائمًا) */
    public static function addon(): ?string { return null; }

    public static function description(): string
    {
        return '';
    }

    /** range, branch, department, cashier, register, party, supplier, product, category, location, group_by, invoice_type, reason, method */
    public function filters(): array
    {
        return ['range', 'branch'];
    }

    /** @return array<string, array{0:string,1:string}> key => [label, type] */
    abstract public function columns(ReportContext $ctx): array;

    abstract public function rows(ReportContext $ctx): Collection;

    /** أعمدة تنجمع في سطر الإجمالي (افتراضيًا كل المبالغ والكميات) */
    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        $sum = collect($this->columns($ctx))->filter(fn ($c) => in_array($c[1], ['money', 'qty', 'int'], true))->keys();
        if ($sum->isEmpty() || $rows->isEmpty()) {
            return null;
        }

        return $sum->mapWithKeys(fn ($k) => [$k => $rows->sum($k)])->all();
    }

    /** أزرار إجراء فوق التقرير: [[label, url], ...] */
    public function actions(ReportContext $ctx): array
    {
        return [];
    }

    /** مؤشرات فوق الجدول: [label, value, type, tone] */
    public function cards(ReportContext $ctx, Collection $rows, ?array $totals): array
    {
        return [];
    }

    /** اسم التقرير ووصفه وقسمه ورابط تصديره في العرض (التقرير المخصص يأخذها من تعريفه) */
    public function name(): string
    {
        return static::title();
    }

    public function about(): string
    {
        return static::description();
    }

    public function groupLabel(): string
    {
        return __(\App\Http\Controllers\ReportController::GROUPS[static::group()][0]);
    }

    public function exportUrl(string $format, array $query = []): string
    {
        return route('reports.export', [static::key(), $format] + $query);
    }

    /** تقارير بدون فترة (أرصدة حالية) */
    public function usesRange(): bool
    {
        return in_array('range', $this->filters(), true);
    }

    protected static function margin(float $profit, float $base): ?float
    {
        return abs($base) > 0.004 ? round($profit / $base * 100, 1) : null;
    }
}
