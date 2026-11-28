<?php

namespace App\Reports\Parties;

use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** أعمار العربون القائم: المتبقي لكل عربون موزّع على فترات من تاريخ القبض، مع المنتهي الصلاحية */
class DepositAging extends Report
{
    public const BUCKETS = ['b30' => [0, 30, '0-30 يوم'], 'b60' => [31, 60, '31-60 يوم'], 'b90' => [61, 90, '61-90 يوم'], 'b180' => [91, 180, '91-180 يوم'], 'older' => [181, PHP_INT_MAX, 'أكثر من 180 يوم']];

    public static function key(): string
    {
        return 'deposit-aging';
    }

    public static function title(): string
    {
        return __('أعمار العربون');
    }

    public static function group(): string
    {
        return 'parties';
    }

    public static function description(): string
    {
        return __('العربون القائم لكل عميل حسب عمره من تاريخ القبض، والمنتهي صلاحيته — لمتابعة الاستلام أو الرد.');
    }

    public function filters(): array
    {
        return ['branch', 'party'];
    }

    public function columns(ReportContext $ctx): array
    {
        return ['number' => [__('العربون'), 'code'], 'name' => [__('العميل'), 'text'], 'phone' => [__('الجوال'), 'code'], 'received' => [__('تاريخ القبض'), 'date'],
            'age' => [__('العمر (يوم)'), 'int'], 'expires' => [__('صالح حتى'), 'date'], 'state' => [__('الحالة'), 'text'], 'invoice' => [__('فاتورة الدفعة'), 'code'],
            ...collect(self::BUCKETS)->map(fn ($b) => [__($b[2]), 'money'])->all(), 'remaining' => [__('المتبقي'), 'money']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $tz = config('app.display_timezone');
        $today = Carbon::now($tz)->startOfDay();

        return DB::table('customer_deposits')->join('parties', 'parties.id', '=', 'customer_deposits.party_id')
            ->leftJoin('invoices', 'invoices.id', '=', 'customer_deposits.invoice_id')
            ->where('customer_deposits.establishment_id', $ctx->estId)->whereIn('customer_deposits.branch_id', $ctx->branchIds)
            ->where('customer_deposits.status', 'open')
            ->when($ctx->int('party'), fn ($q, $v) => $q->where('customer_deposits.party_id', $v))
            ->orderBy('customer_deposits.received_on')->orderBy('customer_deposits.id')
            ->selectRaw('customer_deposits.*, parties.name party_name, parties.phone party_phone, invoices.number invoice_number')
            ->get()->map(function ($d) use ($today, $tz) {
                $days = (int) Carbon::parse($d->received_on, $tz)->startOfDay()->diffInDays($today);
                $left = round((float) $d->amount - (float) $d->used_amount - (float) $d->refunded_amount, 2);
                $expired = $d->expires_on && Carbon::parse($d->expires_on, $tz)->lt($today);

                return ['number' => $d->number, 'name' => $d->party_name, 'phone' => $d->party_phone ?? '—', 'received' => $d->received_on,
                    'age' => $days, 'expires' => $d->expires_on, 'state' => $expired ? __('منتهي الصلاحية') : ($days > 90 ? __('متأخر') : __('قائم')),
                    'invoice' => $d->invoice_number ?? '—',
                    ...collect(self::BUCKETS)->map(fn ($b) => $days >= $b[0] && $days <= $b[1] ? $left : 0)->all(),
                    'remaining' => $left, '_expired' => $expired, '_days' => $days];
            });
    }

    /** العمر ما ينجمع */
    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        $t = parent::totals($ctx, $rows);
        unset($t['age']);

        return $t;
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        $expired = $rows->where('_expired', true);

        return [
            [__('العربون القائم'), $t['remaining'] ?? 0, 'money', 'warn'],
            [__('عدد العملاء'), $rows->pluck('name')->unique()->count(), 'int', null],
            [__('منتهي الصلاحية'), (float) $expired->sum('remaining'), 'money', $expired->isNotEmpty() ? 'bad' : null],
            [__('أقدم من 90 يوم'), (float) $rows->where('_days', '>', 90)->sum('remaining'), 'money', null],
        ];
    }
}
