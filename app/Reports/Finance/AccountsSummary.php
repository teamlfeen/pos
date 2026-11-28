<?php

namespace App\Reports\Finance;

use App\Models\FinancialAccount;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** حركة كل حساب مالي (صندوق نقدي، بنك، محفظة) في الفترة مع الرصيد الحالي */
class AccountsSummary extends Report
{
    public static function key(): string { return 'accounts-summary'; }

    public static function title(): string { return __('حركة الحسابات المالية'); }

    public static function group(): string { return 'finance'; }

    public static function description(): string { return __('الوارد والصادر لكل حساب (نقدية الفروع، البنوك) بالفترة، والرصيد الحالي.'); }

    public function filters(): array { return ['range', 'branch']; }

    public function columns(ReportContext $ctx): array
    {
        return ['name' => [__('الحساب'), 'text'], 'type' => [__('النوع'), 'text'], 'count' => [__('الحركات'), 'int'], 'in' => [__('داخل'), 'money'],
            'out' => [__('خارج'), 'money'], 'net' => [__('صافي الفترة'), 'money'], 'balance' => [__('الرصيد الحالي'), 'money']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $mov = DB::table('cash_movements')->where('establishment_id', $ctx->estId)->whereIn('branch_id', $ctx->branchIds)
            ->whereBetween('created_at', $ctx->range->between())->groupBy('financial_account_id')
            ->selectRaw("financial_account_id a, COUNT(*) c, SUM(CASE WHEN direction = 'in' THEN amount ELSE 0 END) i, SUM(CASE WHEN direction = 'out' THEN amount ELSE 0 END) o")
            ->get()->keyBy('a');
        $types = FinancialAccount::LABELS;

        return FinancialAccount::where('establishment_id', $ctx->estId)->orderBy('type')->orderBy('name')->get()
            ->filter(fn ($a) => isset($mov[$a->id]) || $a->is_active)
            ->map(fn ($a) => [
                'name' => $a->name, 'type' => __($types[$a->type] ?? $a->type), 'count' => (int) ($mov[$a->id]->c ?? 0),
                'in' => (float) ($mov[$a->id]->i ?? 0), 'out' => (float) ($mov[$a->id]->o ?? 0),
                'net' => (float) ($mov[$a->id]->i ?? 0) - (float) ($mov[$a->id]->o ?? 0), 'balance' => (float) $a->balance,
            ])->values();
    }
}
