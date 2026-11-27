<?php

namespace App\Reports\Finance;

use App\Models\CashMovement;
use App\Models\FinancialAccount;
use App\Models\User;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;

/**
 * تحصيلات المحصّلين: سندات القبض من العملاء في الفترة لكل محصّل حسب الطريقة،
 * والنقد الميداني (من التطبيق) المسلّم للصندوق مقابل اللي لسه في العهدة.
 */
class CollectorCollections extends Report
{
    public const CHANNELS = ['app' => 'ميداني (التطبيق)', 'register' => 'من الصندوق/النظام'];

    public const VIEWS = ['collector' => 'حسب المحصّل', 'details' => 'تفصيل السندات'];

    public static function key(): string { return 'collector-collections'; }

    public static function title(): string { return 'تحصيلات المحصّلين'; }

    public static function group(): string { return 'finance'; }

    public static function description(): string { return 'سندات القبض من العملاء لكل محصّل: نقد وشبكة وتحويل وشيكات، والنقد الميداني المسلّم للصندوق والذي ما زال في عهدته (العهدة القائمة الآن مهما كان تاريخها).'; }

    public function filters(): array { return ['range', 'branch', 'collector', 'collection_channel', 'collection_view']; }

    private function view(ReportContext $ctx): string
    {
        return $ctx->str('collection_view', array_keys(self::VIEWS), 'collector');
    }

    public function columns(ReportContext $ctx): array
    {
        if ($this->view($ctx) === 'details') {
            return ['at' => ['التاريخ', 'datetime'], 'collector' => ['المحصّل', 'text'], 'customer' => ['العميل', 'text'], 'channel' => ['القناة', 'text'],
                'method' => ['الطريقة', 'text'], 'via' => ['الجهاز/الحساب', 'text'], 'reference' => ['المرجع', 'code'], 'status' => ['الحالة', 'text'], 'amount' => ['المبلغ', 'money']];
        }

        return ['collector' => ['المحصّل', 'text'], 'count' => ['السندات', 'int'], 'customers' => ['العملاء', 'int'], 'cash' => ['نقدًا', 'money'], 'card' => ['شبكة', 'money'],
            'transfer' => ['تحويل', 'money'], 'cheque' => ['شيكات', 'money'], 'total' => ['الإجمالي', 'money'], 'settled' => ['نقد ميداني مسلّم', 'money'], 'custody' => ['في عهدته الآن', 'money']];
    }

    private function base(ReportContext $ctx)
    {
        return CashMovement::where('establishment_id', $ctx->estId)->whereIn('branch_id', $ctx->branchIds)
            ->where('category', 'customer_payment')->active()->where('direction', 'in')
            ->when($ctx->int('collector'), fn ($q, $v) => $q->where('user_id', $v))
            ->when($ctx->str('collection_channel', array_keys(self::CHANNELS)), fn ($q, $v) => $v === 'app' ? $q->where('channel', 'app') : $q->whereNull('channel'));
    }

    public function rows(ReportContext $ctx): Collection
    {
        $custodyAccounts = FinancialAccount::where('establishment_id', $ctx->estId)->whereNotNull('custodian_id')->pluck('id');
        $inCustody = fn (CashMovement $m) => $m->method === 'cash' && $custodyAccounts->contains($m->financial_account_id) && ! $m->custody_transfer_id;
        $period = $this->base($ctx)->whereBetween('created_at', $ctx->range->between())
            ->with('user:id,name', 'party:id,name', 'terminal:id,name', 'financialAccount:id,name', 'custodyTransfer:id,number')->orderBy('created_at')->get();

        if ($this->view($ctx) === 'details') {
            return $period->map(fn (CashMovement $m) => [
                'at' => $m->created_at, 'collector' => $m->user?->name, 'customer' => $m->party?->name ?? '—',
                'channel' => $m->channel === 'app' ? 'ميداني' : 'الصندوق', 'method' => CashMovement::VOUCHER_METHODS[$m->method] ?? $m->method,
                'via' => $m->method === 'card' ? ($m->terminal?->name ?? '—') : ($m->method === 'transfer' ? ($m->financialAccount?->name ?? '—') : ($m->channel === 'app' ? 'عهدة نقدية' : 'درج الصندوق')),
                'reference' => $m->reference ?: '—',
                'status' => $inCustody($m) ? 'في العهدة' : ($m->custodyTransfer ? 'مسلّم ('.$m->custodyTransfer->number.')' : 'مقبوض'),
                'amount' => (float) $m->amount, '_custody' => $inCustody($m) ? (float) $m->amount : 0,
            ])->values();
        }

        // العهدة القائمة الآن لكل محصّل (بغض النظر عن الفترة)
        $custody = $this->base($ctx)->where('method', 'cash')->whereIn('financial_account_id', $custodyAccounts)->whereNull('custody_transfer_id')
            ->selectRaw('user_id, SUM(amount) s')->groupBy('user_id')->pluck('s', 'user_id');
        $names = User::whereIn('id', $period->pluck('user_id')->merge($custody->keys())->unique())->pluck('name', 'id');

        return $names->map(function ($name, $id) use ($period, $custody) {
            $mine = $period->where('user_id', $id);

            return [
                'collector' => $name, 'count' => $mine->count(), 'customers' => $mine->pluck('party_id')->filter()->unique()->count(),
                'cash' => round((float) $mine->where('method', 'cash')->sum('amount'), 2),
                'card' => round((float) $mine->where('method', 'card')->sum('amount'), 2),
                'transfer' => round((float) $mine->where('method', 'transfer')->sum('amount'), 2),
                'cheque' => round((float) $mine->where('method', 'cheque')->sum('amount'), 2),
                'total' => round((float) $mine->sum('amount'), 2),
                'settled' => round((float) $mine->where('method', 'cash')->whereNotNull('custody_transfer_id')->sum('amount'), 2),
                'custody' => round((float) ($custody[$id] ?? 0), 2),
            ];
        })->sortByDesc('total')->values();
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        $t = parent::totals($ctx, $rows);
        if ($t && $this->view($ctx) === 'collector') {
            $t['customers'] = null; // نفس العميل ممكن يدفع لأكثر من محصّل
        }

        return $t;
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $totals): array
    {
        $details = $this->view($ctx) === 'details';
        $custody = $details ? $rows->sum('_custody') : $rows->sum('custody');

        return [
            ['المحصّل', round((float) $rows->sum($details ? 'amount' : 'total'), 2), 'money', 'good'],
            ['السندات', $details ? $rows->count() : (int) $rows->sum('count'), 'int', null],
            [$details ? 'منها في العهدة' : 'نقد في عهدة المحصّلين', round((float) $custody, 2), 'money', $custody > 0 ? 'warn' : null],
        ];
    }
}
