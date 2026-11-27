<?php

namespace App\Reports\Finance;

use App\Models\Cheque;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;

/**
 * الشيكات حسب الاستحقاق: المستلمة (تدفق داخل) مقابل الصادرة (تدفق خارج) القائمة الآن موزعة على فترات الاستحقاق،
 * أو تفصيل كل شيك، أو سجل كل طرف (المحصّل والمرتد ونسبة الارتداد) لتقييم مخاطر قبول شيكاته.
 */
class ChequesMaturity extends Report
{
    public const VIEWS = ['maturity' => 'حسب الاستحقاق', 'details' => 'تفصيل الشيكات', 'party' => 'حسب الطرف'];

    public const BUCKETS = ['overdue' => 'حلّ تاريخها أو تجاوزته', 'week' => 'خلال 7 أيام', 'd30' => '8 - 30 يوم', 'd60' => '31 - 60 يوم', 'd90' => '61 - 90 يوم', 'later' => 'أكثر من 90 يوم'];

    public static function key(): string { return 'cheques-maturity'; }

    public static function title(): string { return 'الشيكات حسب الاستحقاق'; }

    public static function group(): string { return 'finance'; }

    public static function description(): string { return 'الشيكات المستلمة تحت التحصيل مقابل الصادرة غير المصروفة حسب تاريخ الاستحقاق (توقع التدفق النقدي)، وتفصيل كل شيك، وسجل كل عميل/مورد مع نسبة الارتداد.'; }

    public function filters(): array { return ['branch', 'cheque_view']; }

    private function view(ReportContext $ctx): string
    {
        return $ctx->str('cheque_view', array_keys(self::VIEWS), 'maturity');
    }

    public static function bucket(int $days): string
    {
        return match (true) { $days <= 0 => 'overdue', $days <= 7 => 'week', $days <= 30 => 'd30', $days <= 60 => 'd60', $days <= 90 => 'd90', default => 'later' };
    }

    public function columns(ReportContext $ctx): array
    {
        return match ($this->view($ctx)) {
            'details' => ['due' => ['الاستحقاق', 'date'], 'days' => ['بعد (يوم)', 'text'], 'type' => ['النوع', 'text'], 'number' => ['رقم الشيك', 'code'], 'bank' => ['البنك', 'text'],
                'party' => ['الطرف', 'text'], 'voucher' => ['السند', 'code'], 'paper' => ['الورقة', 'text'], 'in' => ['مستلم', 'money'], 'out' => ['صادر', 'money']],
            'party' => ['party' => ['الطرف', 'text'], 'type' => ['النوع', 'text'], 'pending_count' => ['قائمة', 'int'], 'pending' => ['مبلغ القائمة', 'money'],
                'collected' => ['محصّل/مصروف', 'money'], 'bounced_count' => ['مرتدة', 'int'], 'bounced' => ['مبلغ المرتد', 'money'], 'rate' => ['نسبة الارتداد', 'text']],
            default => ['bucket' => ['الاستحقاق', 'text'], 'in_count' => ['مستلمة', 'int'], 'in' => ['مبلغ المستلمة', 'money'], 'in_held' => ['منها مع المحصّلين', 'money'],
                'out_count' => ['صادرة', 'int'], 'out' => ['مبلغ الصادرة', 'money'], 'net' => ['صافي التدفق', 'money']],
        };
    }

    private function base(ReportContext $ctx)
    {
        return Cheque::where('establishment_id', $ctx->estId)->whereIn('branch_id', $ctx->branchIds);
    }

    public function rows(ReportContext $ctx): Collection
    {
        $today = now(config('app.display_timezone'))->startOfDay();
        $view = $this->view($ctx);

        if ($view === 'party') {
            return $this->base($ctx)->whereIn('status', ['pending', 'collected', 'bounced'])->with('party:id,name')->get()->groupBy('party_id')->map(function ($g) {
                $sum = fn ($s) => round((float) $g->where('status', $s)->sum('amount'), 2);
                $done = $g->whereIn('status', ['collected', 'bounced'])->count();

                return ['party' => $g->first()->party?->name, 'type' => $g->first()->direction === 'in' ? 'عميل' : 'مورد',
                    'pending_count' => $g->where('status', 'pending')->count(), 'pending' => $sum('pending'), 'collected' => $sum('collected'),
                    'bounced_count' => $g->where('status', 'bounced')->count(), 'bounced' => $sum('bounced'),
                    'rate' => $done ? round(100 * $g->where('status', 'bounced')->count() / $done).'%' : '—', '_risk' => $g->where('status', 'bounced')->count()];
            })->sortByDesc(fn ($r) => [$r['_risk'], $r['pending']])->values();
        }

        $pending = $this->base($ctx)->where('status', 'pending')->with('party:id,name', 'voucher:id,voucher_number', 'holder:id,name')->orderBy('due_date')->get()
            ->each(fn (Cheque $c) => $c->setAttribute('_days', (int) $today->diffInDays($c->due_date, false)));

        if ($view === 'details') {
            return $pending->map(fn (Cheque $c) => [
                'due' => $c->due_date->toDateString(), 'days' => $c->_days < 0 ? 'فات '.abs($c->_days) : ($c->_days === 0 ? 'اليوم' : (string) $c->_days),
                'type' => $c->direction === 'in' ? 'مستلم' : 'صادر', 'number' => $c->number, 'bank' => $c->bank_name, 'party' => $c->party?->name,
                'voucher' => $c->voucher?->voucher_number, 'paper' => $c->direction === 'out' ? '—' : ($c->isWithCollector() ? 'مع '.$c->holder?->name : 'في المكتب'),
                'in' => $c->direction === 'in' ? (float) $c->amount : 0.0, 'out' => $c->direction === 'out' ? (float) $c->amount : 0.0,
            ])->values();
        }

        return collect(self::BUCKETS)->map(function ($label, $key) use ($pending) {
            $g = $pending->filter(fn ($c) => self::bucket($c->_days) === $key);
            $in = $g->where('direction', 'in');
            $out = $g->where('direction', 'out');

            return ['bucket' => $label, 'in_count' => $in->count(), 'in' => round((float) $in->sum('amount'), 2),
                'in_held' => round((float) $in->filter->isWithCollector()->sum('amount'), 2),
                'out_count' => $out->count(), 'out' => round((float) $out->sum('amount'), 2),
                'net' => round((float) $in->sum('amount') - (float) $out->sum('amount'), 2)];
        })->values();
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        $t = parent::totals($ctx, $rows);
        if ($t && $this->view($ctx) === 'party') {
            $t['rate'] = null;
        }

        return $t;
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $totals): array
    {
        $pending = $this->base($ctx)->where('status', 'pending');
        $in = round((float) (clone $pending)->where('direction', 'in')->sum('amount'), 2);
        $out = round((float) (clone $pending)->where('direction', 'out')->sum('amount'), 2);
        $due = round((float) (clone $pending)->where('direction', 'in')->where(fn ($q) => $q->whereNull('holder_id')->orWhereNotNull('received_at'))->whereDate('due_date', '<=', now(config('app.display_timezone'))->toDateString())->sum('amount'), 2);

        return [
            ['مستلمة تحت التحصيل', $in, 'money', 'good'],
            ['صادرة غير مصروفة', $out, 'money', $out > 0 ? 'warn' : null],
            ['صافي التدفق المتوقع', round($in - $out, 2), 'money', $in - $out < 0 ? 'bad' : null],
            ['مستلمة جاهزة للإيداع', $due, 'money', $due > 0 ? 'warn' : null],
        ];
    }
}
