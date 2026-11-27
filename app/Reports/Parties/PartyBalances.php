<?php

namespace App\Reports\Parties;

use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** أرصدة العملاء والموردين الحالية + مبيعات/مشتريات الفترة */
class PartyBalances extends Report
{
    public static function key(): string { return 'party-balances'; }

    public static function title(): string { return 'أرصدة العملاء والموردين'; }

    public static function group(): string { return 'parties'; }

    public static function description(): string { return 'المستحق لنا من العملاء والمستحق علينا للموردين، وآخر حركة لكل طرف.'; }

    public function filters(): array { return ['party_type']; }

    public function columns(ReportContext $ctx): array
    {
        return ['code' => ['الرقم', 'text'], 'name' => ['الاسم', 'text'], 'kind' => ['النوع', 'text'], 'phone' => ['الجوال', 'text'],
            'receivable' => ['مستحق لنا', 'money'], 'payable' => ['مستحق علينا', 'money'], 'last' => ['آخر فاتورة', 'date']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $type = $ctx->str('party_type', ['customers', 'suppliers'], null);
        $last = DB::table('invoices')->where('establishment_id', $ctx->estId)->whereNotNull('party_id')->groupBy('party_id')->selectRaw('party_id, MAX(issued_at) d')->pluck('d', 'party_id');

        return DB::table('parties')->where('establishment_id', $ctx->estId)->whereNull('deleted_at')->where('balance', '!=', 0)
            ->when($type === 'customers', fn ($q) => $q->where('balance', '>', 0))
            ->when($type === 'suppliers', fn ($q) => $q->where('balance', '<', 0))
            ->orderByDesc(DB::raw('ABS(balance)'))
            ->get()->map(fn ($p) => [
                'code' => $p->code, 'name' => $p->name, 'kind' => trim(($p->is_customer ? 'عميل ' : '').($p->is_supplier ? 'مورد' : '')).($p->kind === 'company' ? ' · شركة' : ''),
                'phone' => $p->phone ?? '—', 'receivable' => $p->balance > 0 ? (float) $p->balance : 0, 'payable' => $p->balance < 0 ? -(float) $p->balance : 0,
                'last' => isset($last[$p->id]) ? substr($last[$p->id], 0, 10) : null,
            ]);
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        return [['مستحق لنا', $t['receivable'] ?? 0, 'money', 'warn'], ['مستحق علينا', $t['payable'] ?? 0, 'money', 'bad'], ['الصافي', ($t['receivable'] ?? 0) - ($t['payable'] ?? 0), 'money', null]];
    }
}
