<?php

namespace App\Reports\Parties;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Services\Aging;
use Illuminate\Support\Collection;

/** أعمار الذمم: المستحق لنا من العملاء (أو علينا للموردين) حسب أيام التأخير عن تاريخ الاستحقاق */
class ReceivablesAging extends Report
{
    public static function key(): string { return 'receivables-aging'; }

    public static function title(): string { return 'أعمار الذمم والمتأخرات'; }

    public static function group(): string { return 'parties'; }

    public static function description(): string { return 'رصيد كل عميل أو مورد موزّع على فترات التأخير من تاريخ الاستحقاق (حسب مدة السداد) — للتحصيل والمتابعة.'; }

    public function filters(): array { return ['party_type']; }

    public function columns(ReportContext $ctx): array
    {
        return ['code' => ['الرقم', 'code'], 'name' => ['الاسم', 'text'], 'phone' => ['الجوال', 'code'], 'terms' => ['مدة السداد', 'text'],
            ...collect(Aging::BUCKETS)->map(fn ($l) => [$l, 'money'])->all(),
            'unlinked' => ['غير مرتبط بفاتورة', 'money'], 'total' => ['الرصيد', 'money'], 'max_days' => ['أقدم تأخير (يوم)', 'int']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $side = $ctx->str('party_type', ['customers', 'suppliers'], 'customers');

        return Aging::parties($ctx->estId, $side)->map(fn ($r) => [
            'code' => $r['party']->code, 'name' => $r['party']->name, 'phone' => $r['party']->phone ?? '—',
            'terms' => $r['party']->payment_terms_days ? $r['party']->payment_terms_days.' يوم' : 'فوري',
            ...$r['buckets'], 'unlinked' => $r['unlinked'], 'total' => $r['total'], 'max_days' => max(0, $r['max_days']),
            '_over' => $r['buckets']['over'] > 0,
        ]);
    }

    /** الأيام ما تنجمع */
    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        $t = parent::totals($ctx, $rows);
        unset($t['max_days']);

        return $t;
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        $overdue = ($t['d30'] ?? 0) + ($t['d60'] ?? 0) + ($t['d90'] ?? 0) + ($t['over'] ?? 0);

        return [['إجمالي الرصيد', $t['total'] ?? 0, 'money', null], ['غير مستحق بعد', $t['current'] ?? 0, 'money', null],
            ['متأخر', $overdue, 'money', 'warn'], ['متأخر أكثر من 90 يوم', $t['over'] ?? 0, 'money', 'bad']];
    }
}
