<?php

namespace App\Accounting;

use App\Models\Establishment;
use App\Models\User;
use App\Notifications\StaffUpdate;
use Illuminate\Support\Facades\DB;

/**
 * فحص سلامة الدفاتر: كل قيد متوازن، والمستندات المرحّلة لها قيود، وحسابات المراقبة
 * (الذمم، المخزون، بطاقات الهدايا، العربون) مطابقة لأرصدتها الفعلية في النظام.
 */
class LedgerAudit
{
    /** فرق مقبول من تقريب الكسور (ر.س) */
    public const TOLERANCE = 1.0;

    /** @return list<array{key: string, label: string, ok: bool, ledger: ?float, actual: ?float, diff: ?float, note: string}> */
    public static function run(int $estId): array
    {
        $checks = [];
        $add = function (string $key, string $label, ?float $ledger, ?float $actual, string $note, ?bool $ok = null) use (&$checks) {
            $diff = $ledger !== null && $actual !== null ? round($ledger - $actual, 2) : null;
            $checks[] = ['key' => $key, 'label' => $label, 'ok' => $ok ?? abs((float) $diff) < self::TOLERANCE,
                'ledger' => $ledger !== null ? round($ledger, 2) : null, 'actual' => $actual !== null ? round($actual, 2) : null, 'diff' => $diff, 'note' => $note];
        };

        // 1) كل قيد مرحّل: المدين = الدائن
        $unbalanced = DB::table('journal_lines')->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
            ->where('e.establishment_id', $estId)->where('e.status', 'posted')
            ->groupBy('journal_lines.journal_entry_id')->havingRaw('ABS(SUM(debit) - SUM(credit)) > 0.005')->pluck('journal_lines.journal_entry_id');
        $add('entries', 'توازن القيود (المدين = الدائن)', null, null,
            $unbalanced->isEmpty() ? __('كل القيود متوازنة.') : __(':count قيد غير متوازن.', ['count' => $unbalanced->count()]), $unbalanced->isEmpty());

        // 2) مستندات مرحّلة بدون قيد (المستند الصفري بلا تكلفة لا قيد له أصلًا، BUG-3571)
        $missing = fn (string $table, string $morph, array $where, string $items, string $cost) => DB::table($table)->where('establishment_id', $estId)->where($where)
            ->whereNotExists(fn ($q) => $q->from('journal_entries')->where('source_type', $morph)->whereColumn('source_id', $table.'.id'))
            ->where(fn ($w) => $w->where($table.'.total', '!=', 0)
                ->orWhereExists(fn ($q) => $q->from($items)->whereColumn($items.'.'.$morph.'_id', $table.'.id')->whereRaw("ABS({$items}.quantity * {$items}.{$cost}) >= 0.005")))
            ->count();
        $inv = $missing('invoices', 'invoice', [['status', '=', 'issued']], 'invoice_items', 'unit_cost');
        $pur = $missing('purchases', 'purchase', [['status', '=', 'received']], 'purchase_items', 'unit_cost');
        $add('missing', 'مستندات بدون قيد', null, null,
            $inv + $pur ? __(':docs بدون قيد — شغّل إعادة الترحيل.', ['docs' => trim(($inv ? __(':count فاتورة بيع', ['count' => $inv]).' ' : '').($pur ? __(':count فاتورة مشتريات', ['count' => $pur]) : ''))]) : __('كل الفواتير المصدرة والمشتريات المستلمة لها قيود.'), ($inv + $pur) === 0);

        // أرصدة حسابات المراقبة (مدين − دائن)
        $bal = DB::table('journal_lines')->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
            ->join('ledger_accounts as a', 'a.id', '=', 'journal_lines.ledger_account_id')
            ->where('e.establishment_id', $estId)->where('e.status', 'posted')
            ->whereIn('a.system_key', ['receivable', 'payable', 'inventory', 'gift_cards', 'customer_deposits', 'cashback_liability', 'lfeen_points_account'])
            ->groupBy('a.system_key')->selectRaw('a.system_key k, SUM(debit) - SUM(credit) b')->pluck('b', 'k')->map(fn ($v) => (float) $v);

        // 3) الذمم: صافي حسابي العملاء والموردين = مجموع أرصدة الأطراف (مستحق لنا +)
        $parties = (float) DB::table('parties')->where('establishment_id', $estId)->whereNull('deleted_at')->sum('balance');
        $add('parties', 'أرصدة العملاء والموردين', ($bal['receivable'] ?? 0) + ($bal['payable'] ?? 0), $parties,
            __('صافي حسابي العملاء والموردين مقابل مجموع أرصدة الأطراف.'));

        // 4) المخزون: حساب المخزون = الكميات × متوسط التكلفة
        $stock = (float) DB::table('stock_levels')->join('products as p', 'p.id', '=', 'stock_levels.product_id')
            ->where('p.establishment_id', $estId)->where('p.type', 'stock')->selectRaw('SUM(stock_levels.quantity * p.cost) v')->value('v');
        $add('inventory', 'المخزون', $bal['inventory'] ?? 0, $stock, __('حساب المخزون مقابل الكميات الحالية × متوسط التكلفة.'));

        // 5) بطاقات الهدايا: الالتزام = أرصدة البطاقات السارية
        $cards = (float) DB::table('gift_cards')->where('establishment_id', $estId)->where('status', 'active')->sum('balance');
        $add('gift_cards', 'التزام بطاقات الهدايا', -($bal['gift_cards'] ?? 0), $cards, __('حساب الالتزام مقابل أرصدة البطاقات السارية.'));

        // الكاش باك (TAS-3373): الالتزام = مجموع أرصدة العملاء
        $cashback = (float) DB::table('parties')->where('establishment_id', $estId)->sum('cashback_balance');
        $add('cashback_liability', 'التزام الكاش باك', -($bal['cashback_liability'] ?? 0), $cashback, __('حساب الالتزام مقابل أرصدة الكاش باك للعملاء.'));

        // 6) العربون: الالتزام (بدون الضريبة اللي استحقت وقت القبض) = المتبقي من العربون المفتوح
        $deposits = (float) DB::table('customer_deposits')->where('establishment_id', $estId)->where('status', 'open')
            ->selectRaw('SUM((amount - used_amount - refunded_amount) * 100.0 / (100 + vat_rate)) v')->value('v');
        $add('deposits', 'التزام العربون', -($bal['customer_deposits'] ?? 0), $deposits, __('حساب العربون مقابل المتبقي من العربون المفتوح (قبل الضريبة).'));

        // نقاط لفين (TAS-3375): رصيد «حساب نقاط لفين» = قيمة المستبدل − رسوم المنح فيما لم تُدفع تسويته (لمتجر له حركات فقط)
        $lfeen = DB::table('lfeen_point_transactions')->where('establishment_id', $estId)->whereIn('type', ['earn', 'reverse', 'redeem', 'refund'])
            ->where(fn ($q) => $q->whereNull('lfeen_settlement_id')->orWhereIn('lfeen_settlement_id', DB::table('lfeen_settlements')->where('status', 'open')->select('id')))
            ->selectRaw('COUNT(*) n, COALESCE(SUM(value), 0) - COALESCE(SUM(fee), 0) v')->first();
        if ($lfeen->n || abs($bal['lfeen_points_account'] ?? 0) >= 0.005) {
            $add('lfeen_points', 'حساب نقاط لفين', $bal['lfeen_points_account'] ?? 0, (float) $lfeen->v,
                __('رصيد الحساب مقابل صافي حركات نقاط لفين التي لم تُدفع تسويتها (المستبدل − رسوم المنح).'));
        }

        return $checks;
    }

    /**
     * الفحص اليومي المجدول: يحفظ آخر نتيجة في إعدادات المنشأة (settings.ledger_audit)، ويُشعر
     * أصحاب صلاحية المحاسبة عند ظهور فرق جديد أو تغيّر الفحوص التي فيها فرق (لا يكرر الإشعار نفسه كل يوم).
     *
     * @return list<string> عناوين الفحوص التي فيها فرق
     */
    public static function daily(Establishment $est): array
    {
        $failed = collect(self::run($est->id))->where('ok', false);
        $labels = $failed->pluck('label')->values()->all();
        $prev = $est->settings['ledger_audit']['failed'] ?? [];
        $est->update(['settings' => array_merge($est->settings ?? [], ['ledger_audit' => ['at' => now()->toIso8601String(), 'failed' => $labels]])]);

        if ($labels && $labels !== $prev) {
            $body = $failed->map(fn ($c) => $c['label'].($c['diff'] !== null ? ' '.__('(الفرق :diff)', ['diff' => number_format($c['diff'], 2)]) : ''))->implode('، ');
            User::where('establishment_id', $est->id)->where('is_active', true)->get()->filter(fn ($u) => $u->can('accounting'))
                ->each(fn ($u) => StaffUpdate::send($u, null, new StaffUpdate('ledger_audit', __(':count فحص في سلامة الدفاتر يحتاج مراجعة', ['count' => count($labels)]), $body, 'ledger_audit', 0, 'bad')));
        }

        return $labels;
    }

    /**
     * فحص فوري (صفحة المحاسبة): يرجّع النتيجة، وإذا سبق فحص مجدول يحدّث قائمة الفروق المحفوظة
     * دون إشعار، فيختفي التنبيه بمجرد معالجة الفرق.
     */
    public static function refresh(Establishment $est): array
    {
        $checks = self::run($est->id);
        $failed = collect($checks)->where('ok', false)->pluck('label')->values()->all();
        $last = self::last($est);
        if ($last !== null && ($last['failed'] ?? []) !== $failed) {
            $est->update(['settings' => array_merge($est->settings ?? [], ['ledger_audit' => ['at' => $last['at'], 'failed' => $failed]])]);
        }

        return $checks;
    }

    /** نتيجة آخر فحص مجدول: [at, failed] أو null إذا لم يعمل بعد */
    public static function last(Establishment $est): ?array
    {
        return $est->settings['ledger_audit'] ?? null;
    }
}
