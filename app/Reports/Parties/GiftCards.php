<?php

namespace App\Reports\Parties;

use App\Models\GiftCard;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * حركة بطاقات الهدايا والقسائم في الفترة لكل بطاقة: رصيد أول المدة + الإصدار والشحن − المستخدم + المرتجع لها − المنتهي والملغى = رصيد آخر المدة.
 * مجموع آخر المدة = رصيد ح/2109 في نفس التاريخ.
 */
class GiftCards extends Report
{
    public static function key(): string { return 'gift-cards'; }

    public static function title(): string { return __('بطاقات الهدايا والقسائم'); }

    public static function group(): string { return 'parties'; }

    public static function description(): string { return __('رصيد كل بطاقة أول وآخر الفترة مع المبيع والمستخدم والمرتجع والمنتهي — يطابق التزام بطاقات الهدايا في الدفاتر.'); }

    public function filters(): array { return ['range', 'branch', 'card_type']; }

    public function columns(ReportContext $ctx): array
    {
        return ['code' => [__('البطاقة'), 'code'], 'type' => [__('النوع'), 'text'], 'holder' => [__('الحامل'), 'text'], 'issued' => [__('تاريخ الإصدار'), 'date'],
            'opening' => [__('رصيد أول المدة'), 'money'], 'in' => [__('إصدار وشحن'), 'money'], 'used' => [app()->getLocale() === 'en' ? 'Used' : 'المستخدم', 'money'], 'back' => [__('مرتجع للبطاقة'), 'money'],
            'lapsed' => [__('منتهي / ملغى'), 'money'], 'closing' => [__('رصيد آخر المدة'), 'money'], 'expires' => [__('الصلاحية'), 'date'], 'status' => [__('الحالة'), 'text']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        [$from, $to] = $ctx->range->between();
        $type = $ctx->str('card_type', array_keys(GiftCard::TYPES));
        $sum = fn (string $cond) => "COALESCE(SUM(CASE WHEN {$cond} THEN t.amount ELSE 0 END), 0)";
        $in = "t.created_at >= '{$from->format('Y-m-d H:i:s')}' AND t.created_at <= '{$to->format('Y-m-d H:i:s')}'";

        return DB::table('gift_cards as c')->join('gift_card_transactions as t', 't.gift_card_id', '=', 'c.id')
            ->leftJoin('parties as p', 'p.id', '=', 'c.party_id')
            ->where('c.establishment_id', $ctx->estId)
            ->where(fn ($q) => $q->whereNull('c.branch_id')->orWhereIn('c.branch_id', $ctx->branchIds))
            ->when($ctx->int('branch'), fn ($q, $v) => $q->where('c.branch_id', $v))
            ->when($type, fn ($q, $v) => $q->where('c.type', $v))
            ->where('t.created_at', '<=', $to)
            ->groupBy('c.id', 'c.code', 'c.type', 'c.recipient_name', 'p.name', 'c.created_at', 'c.expires_on', 'c.status')
            ->orderBy('c.id')
            ->selectRaw("c.id, c.code, c.type, c.recipient_name, p.name party_name, c.created_at, c.expires_on, c.status,
                {$sum("t.created_at < '{$from->format('Y-m-d H:i:s')}'")} opening,
                {$sum("{$in} AND t.type IN ('issue','topup')")} amount_in,
                {$sum("{$in} AND t.type = 'redeem'")} used,
                {$sum("{$in} AND t.type = 'refund'")} back,
                {$sum("{$in} AND t.type IN ('expire','cancel')")} lapsed,
                COUNT(CASE WHEN {$in} THEN 1 END) moves")
            ->get()
            ->filter(fn ($r) => abs((float) $r->opening) >= 0.005 || $r->moves > 0)
            ->map(function ($r) {
                $closing = round((float) $r->opening + (float) $r->amount_in + (float) $r->used + (float) $r->back + (float) $r->lapsed, 2);

                return ['code' => trim(chunk_split($r->code, 4, ' ')), 'type' => __(GiftCard::TYPES[$r->type] ?? $r->type), 'holder' => $r->party_name ?? $r->recipient_name ?? '—',
                    'issued' => substr((string) $r->created_at, 0, 10), 'opening' => round((float) $r->opening, 2), 'in' => round((float) $r->amount_in, 2),
                    'used' => round(-(float) $r->used, 2), 'back' => round((float) $r->back, 2), 'lapsed' => round(-(float) $r->lapsed, 2), 'closing' => $closing,
                    'expires' => $r->expires_on, 'status' => __(GiftCard::STATUSES[$r->status] ?? $r->status), '_type' => $r->type];
            })->values();
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        $in = (float) ($t['in'] ?? 0);

        return [
            [__('الالتزام آخر المدة (2109)'), $t['closing'] ?? 0, 'money', 'warn'],
            [__('المبيع والمشحون'), (float) $rows->where('_type', '!=', 'promo')->sum('in'), 'money', null],
            [__('المستخدم في الفواتير'), $t['used'] ?? 0, 'money', 'good'],
            [__('نسبة الاستخدام'), $in + (float) ($t['opening'] ?? 0) > 0 ? round(100 * (float) ($t['used'] ?? 0) / ($in + (float) ($t['opening'] ?? 0)), 1) : 0, 'percent', null],
        ];
    }
}
