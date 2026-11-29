<?php

namespace App\Reports\Finance;

use App\Models\Cheque;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * الشيكات حسب الاستحقاق: المستلمة (تدفق داخل) مقابل الصادرة (تدفق خارج) القائمة الآن موزعة على فترات الاستحقاق،
 * أو تفصيل كل شيك، أو سجل كل طرف (المحصّل والمرتد ونسبة الارتداد) لتقييم مخاطر قبول شيكاته.
 */
class ChequesMaturity extends Report
{
    public const VIEWS = ['maturity' => 'حسب الاستحقاق', 'details' => 'تفصيل الشيكات', 'party' => 'حسب الطرف'];

    public const BUCKETS = ['overdue' => 'حلّ تاريخها أو تجاوزته', 'week' => 'خلال 7 أيام', 'd30' => '8 - 30 يوم', 'd60' => '31 - 60 يوم', 'd90' => '61 - 90 يوم', 'later' => 'أكثر من 90 يوم'];

    public static function key(): string { return 'cheques-maturity'; }

    public static function title(): string { return __('الشيكات حسب الاستحقاق'); }

    public static function group(): string { return 'finance'; }

    public static function description(): string { return __('الشيكات المستلمة تحت التحصيل مقابل الصادرة غير المصروفة حسب تاريخ الاستحقاق (توقع التدفق النقدي)، وتفصيل كل شيك، وسجل كل عميل/مورد مع نسبة الارتداد.'); }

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
            'details' => ['due' => [__('الاستحقاق'), 'date'], 'days' => [__('بعد (يوم)'), 'text'], 'type' => [__('النوع'), 'text'], 'number' => [__('رقم الشيك'), 'code'], 'bank' => [__('البنك'), 'text'],
                'party' => [__('الطرف'), 'text'], 'voucher' => [__('السند'), 'code'], 'paper' => [__('الورقة'), 'text'], 'in' => [__('مستلم'), 'money'], 'out' => [__('صادر'), 'money']],
            'party' => ['party' => [__('الطرف'), 'text'], 'type' => [__('النوع'), 'text'], 'pending_count' => [__('قائمة'), 'int'], 'pending' => [__('مبلغ القائمة'), 'money'],
                'collected' => [__('محصّل/مصروف'), 'money'], 'bounced_count' => [__('مرتدة'), 'int'], 'bounced' => [__('مبلغ المرتد'), 'money'], 'rate' => [__('نسبة الارتداد'), 'text']],
            default => ['bucket' => [__('الاستحقاق'), 'text'], 'in_count' => [__('مستلمة'), 'int'], 'in' => [__('مبلغ المستلمة'), 'money'], 'in_held' => [__('منها مع المحصّلين'), 'money'],
                'out_count' => [__('صادرة'), 'int'], 'out' => [__('مبلغ الصادرة'), 'money'], 'net' => [__('صافي التدفق'), 'money']],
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
            return $this->base($ctx)->whereIn('status', ['pending', 'collected', 'bounced'])->with('party:id,public_id,name')->get()->groupBy('party_id')->map(function ($g) {
                $sum = fn ($s) => round((float) $g->where('status', $s)->sum('amount'), 2);
                $done = $g->whereIn('status', ['collected', 'bounced'])->count();

                return ['party' => $g->first()->party?->name, 'type' => $g->first()->direction === 'in' ? __('عميل') : __('مورد'),
                    'pending_count' => $g->where('status', 'pending')->count(), 'pending' => $sum('pending'), 'collected' => $sum('collected'),
                    'bounced_count' => $g->where('status', 'bounced')->count(), 'bounced' => $sum('bounced'),
                    'rate' => $done ? round(100 * $g->where('status', 'bounced')->count() / $done).'%' : '—', '_risk' => $g->where('status', 'bounced')->count()];
            })->sortByDesc(fn ($r) => [$r['_risk'], $r['pending']])->values();
        }

        $pending = $this->base($ctx)->where('status', 'pending')->with('party:id,public_id,name', 'voucher:id,public_id,voucher_number', 'holder:id,public_id,name')->orderBy('due_date')->get()
            ->each(fn (Cheque $c) => $c->setAttribute('_days', (int) $today->diffInDays($c->due_date, false)));

        if ($view === 'details') {
            return $pending->map(fn (Cheque $c) => [
                'due' => $c->due_date->toDateString(), 'days' => $c->_days < 0 ? __('فات :days', ['days' => abs($c->_days)]) : ($c->_days === 0 ? __('اليوم') : (string) $c->_days),
                'type' => $c->direction === 'in' ? __('مستلم') : __('صادر'), 'number' => $c->number, 'bank' => $c->bank_name, 'party' => $c->party?->name,
                'voucher' => $c->voucher?->voucher_number, 'paper' => $c->direction === 'out' ? '—' : ($c->isWithCollector() ? __('مع :name', ['name' => (string) $c->holder?->name]) : __('في المكتب')),
                'in' => $c->direction === 'in' ? (float) $c->amount : 0.0, 'out' => $c->direction === 'out' ? (float) $c->amount : 0.0,
            ])->values();
        }

        return collect(self::BUCKETS)->map(function ($label, $key) use ($pending) {
            $g = $pending->filter(fn ($c) => self::bucket($c->_days) === $key);
            $in = $g->where('direction', 'in');
            $out = $g->where('direction', 'out');

            return ['bucket' => __($label), 'in_count' => $in->count(), 'in' => round((float) $in->sum('amount'), 2),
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
            [__('مستلمة تحت التحصيل'), $in, 'money', 'good'],
            [__('صادرة غير مصروفة'), $out, 'money', $out > 0 ? 'warn' : null],
            [__('صافي التدفق المتوقع'), round($in - $out, 2), 'money', $in - $out < 0 ? 'bad' : null],
            [__('مستلمة جاهزة للإيداع'), $due, 'money', $due > 0 ? 'warn' : null],
        ];
    }
}
