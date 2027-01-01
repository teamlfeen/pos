<?php

namespace App\Services;

use App\Models\Invoice;
use App\Support\BusinessDay;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** سلاسل زمنية للمبيعات (يومي/أسبوعي/شهري) يستخدمها رسم اللوحة والتقارير */
class SalesAnalytics
{
    public const GROUPS = ['day' => 'يومي', 'week' => 'أسبوعي', 'month' => 'شهري'];

    public const METRICS = [
        'sales' => 'المبيعات', 'net' => 'صافي المبيعات', 'returns' => 'المرتجعات',
        'profit' => 'مجمل الربح', 'count' => 'عدد الفواتير', 'vat' => 'الضريبة',
    ];

    /** بداية الأسبوع: الأحد (المعمول به في السعودية) */
    public static function weekStart(CarbonInterface $d): CarbonImmutable
    {
        return CarbonImmutable::instance($d)->startOfWeek(CarbonInterface::SUNDAY)->startOfDay();
    }

    /**
     * @return Collection<int, array{key:string,label:string,from:string,to:string,sales:float,returns:float,net:float,count:int,vat:float,profit:float}>
     */
    public function series(int $estId, Collection $branchIds, CarbonImmutable $from, CarbonImmutable $to, string $group = 'day', ?\Closure $scope = null, int $hour = 0): Collection
    {
        $base = fn () => DB::table('invoices')->where('invoices.establishment_id', $estId)->whereIn('invoices.branch_id', $branchIds)
            ->where('invoices.status', 'issued')->whereIn('invoices.kind', Invoice::SALES_KINDS)->whereBetween('invoices.issued_at', BusinessDay::window($from->startOfDay(), $to->endOfDay(), $hour))
            ->when($scope, fn ($q) => $scope($q));

        // اليوم التجاري (TAS-3280): فاتورة 02:00 تُحسب على يوم أمس حين يبدأ اليوم 04:00
        $day = BusinessDay::dateSql('invoices.issued_at', $hour);
        $daily = $base()->selectRaw("$day d, kind, COUNT(*) c, SUM(total) t, SUM(vat) v")->groupBy('d', 'kind')->get();
        $cogs = $base()->join('invoice_items', 'invoice_items.invoice_id', '=', 'invoices.id')
            ->selectRaw("$day d, SUM(CASE WHEN invoices.kind = 'sale' THEN 1 ELSE -1 END * invoice_items.quantity * invoice_items.unit_cost) c")
            ->groupBy('d')->pluck('c', 'd');

        $bucket = fn (CarbonImmutable $d) => match ($group) {
            'week' => self::weekStart($d),
            'month' => $d->startOfMonth(),
            default => $d->startOfDay(),
        };
        $rows = [];
        foreach (CarbonPeriod::create($from->startOfDay(), $to->startOfDay()) as $day) {
            $start = $bucket(CarbonImmutable::instance($day));
            $key = $start->toDateString();
            $end = match ($group) {
                'week' => $start->addDays(6), 'month' => $start->endOfMonth(), default => $start
            };
            $rows[$key] ??= [
                'key' => $key,
                'label' => match ($group) {
                    'month' => $start->format('m/Y'), default => $start->format('d/m')
                },
                'from' => max($start, $from->startOfDay())->toDateString(),
                'to' => min($end, $to->startOfDay())->toDateString(),
                'sales' => 0.0, 'returns' => 0.0, 'count' => 0, 'vat' => 0.0, 'cogs' => 0.0,
            ];
        }
        foreach ($daily as $r) {
            $key = $bucket(CarbonImmutable::parse($r->d))->toDateString();
            if (! isset($rows[$key])) {
                continue;
            }
            if ($r->kind === 'sale') {
                $rows[$key]['sales'] += (float) $r->t;
                $rows[$key]['count'] += (int) $r->c;
                $rows[$key]['vat'] += (float) $r->v;
            } else {
                $rows[$key]['returns'] += (float) $r->t;
                $rows[$key]['vat'] -= (float) $r->v;
            }
        }
        foreach ($cogs as $d => $c) {
            $key = $bucket(CarbonImmutable::parse($d))->toDateString();
            if (isset($rows[$key])) {
                $rows[$key]['cogs'] += (float) $c;
            }
        }

        return collect($rows)->map(function ($r) {
            $r['net'] = $r['sales'] - $r['returns'];
            $r['profit'] = round($r['net'] - $r['vat'] - $r['cogs'], 2);

            return $r;
        })->values();
    }
}
