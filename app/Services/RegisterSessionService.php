<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\PaymentTerminal;
use App\Models\RegisterSession;
use App\Models\User;
use App\Support\InvoiceView;
use App\Support\SalesPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegisterSessionService
{
    /** الافتتاح: العهدة النقدية مكتوبة، أو مجموع جرد الفئات [القيمة => العدد] إن وُجد. الصندوق المقفل لا يُفتح */
    public function open(CashRegister $register, float $openingCash, User $user, array $denominations = []): RegisterSession
    {
        return DB::transaction(function () use ($register, $openingCash, $user, $denominations) {
            $locked = CashRegister::whereKey($register->id)->lockForUpdate()->first();
            if ($locked->is_locked) {
                throw ValidationException::withMessages(['cash_register_id' => __('الصندوق مقفل من الإدارة — لا يمكن فتح وردية عليه.')]);
            }
            if ($locked->openSession()->exists()) {
                throw ValidationException::withMessages(['cash_register_id' => __('يوجد وردية مفتوحة على هذا الصندوق.')]);
            }
            $denoms = self::countDenominations($denominations);
            if ($denoms) {
                $openingCash = array_sum(array_column($denoms, 'total'));
            }

            return RegisterSession::create([
                'cash_register_id' => $register->id,
                'opened_by' => $user->id,
                'opened_at' => now(),
                'opening_cash' => round($openingCash, 2),
                'opening_denominations' => $denoms ?: null,
            ]);
        });
    }

    /** ملخص الوردية: النقد المتوقع، وكل طريقة، وكل جهاز شبكة، والمبيعات والمرتجعات */
    public function summary(RegisterSession $session): array
    {
        $method = CashMovement::reportMethodSql('cash_movements.method', 'fa.system_key');
        $rows = CashMovement::with('terminal:id,public_id,name,terminal_id')
            ->leftJoin('financial_accounts as fa', 'fa.id', '=', 'cash_movements.financial_account_id')
            ->where('cash_movements.register_session_id', $session->id)
            ->selectRaw("{$method} as method, cash_movements.direction, cash_movements.payment_terminal_id, SUM(cash_movements.amount) as total, COUNT(*) as count")
            ->groupByRaw("{$method}, cash_movements.direction, cash_movements.payment_terminal_id")->get();

        // الطرق الثلاث دائمًا، و«دفع إلكتروني» إن وُجد (BUG-5123)
        $byMethod = [];
        foreach (array_keys(CashMovement::REPORT_METHODS) as $m) {
            $in = (float) $rows->where('method', $m)->where('direction', 'in')->sum('total');
            $out = (float) $rows->where('method', $m)->where('direction', 'out')->sum('total');
            if ($m === 'online' && ! $in && ! $out) continue;
            $byMethod[$m] = ['in' => round($in, 2), 'out' => round($out, 2), 'net' => round($in - $out, 2)];
        }

        $terminals = $rows->where('method', 'card')->groupBy('payment_terminal_id')->map(fn ($g) => [
            'id' => $g->first()->payment_terminal_id,
            'terminal' => $g->first()->terminal?->name,
            'tid' => $g->first()->terminal?->terminal_id,
            'in' => round((float) $g->where('direction', 'in')->sum('total'), 2),
            'out' => round((float) $g->where('direction', 'out')->sum('total'), 2),
            'count' => (int) $g->sum('count'),
        ])->values()->all();

        $docs = Invoice::where('register_session_id', $session->id)->where('status', 'issued')
            ->selectRaw('kind, COUNT(*) as count, SUM(total) as total, SUM(vat) as vat')->groupBy('kind')->get()->keyBy('kind');

        $voids = \App\Models\PosVoid::where('register_session_id', $session->id)
            ->selectRaw('action, COUNT(*) as count, SUM(amount) as amount')->groupBy('action')->get()->keyBy('action');

        return [
            'payments' => $this->payments($session),
            'online_cards' => $this->onlineCards($session),
            'card_schemes' => $this->cardSchemes($session),
            'movements' => $this->movements($session),
            'voids' => ['count' => (int) $voids->sum('count'), 'amount' => round((float) $voids->sum('amount'), 2),
                'cleared' => (int) ($voids['sale_cleared']->count ?? 0)],
            'opening_cash' => (float) $session->opening_cash,
            'expected_cash' => round((float) $session->opening_cash + $byMethod['cash']['net'], 2),
            'methods' => $byMethod,
            'terminals' => $terminals,
            'sales' => ['count' => (int) ($docs['sale']->count ?? 0), 'total' => round((float) ($docs['sale']->total ?? 0), 2), 'vat' => round((float) ($docs['sale']->vat ?? 0), 2)],
            'returns' => ['count' => (int) ($docs['credit_note']->count ?? 0), 'total' => round((float) ($docs['credit_note']->total ?? 0), 2)],
        ];
    }

    /**
     * طرق الدفع الفعلية في الوردية (TAS-3705): كل حساب استُخدم (نقد، مدى، تحويل، تابي، تمارا…) وكل طريقة بلا حساب (آجل، بطاقة هدية، نقاط…)،
     * البيع والمرتجع والصافي، بترتيب أول ظهور للطريقة. لا تُعرض طريقة لم تُستخدم.
     *
     * @return list<array{key: string, method: string, label: string, sales: float, refunds: float, net: float, count: int}>
     */
    /** الدفع الإلكتروني في الوردية حسب نوع البطاقة (TAS-3933): مدى، فيزا، Apple Pay (مدى)…، وتابي وتمارا بأسمائهما */
    public function onlineCards(RegisterSession $session): array
    {
        $rows = InvoicePayment::query()->join('invoices', 'invoices.id', '=', 'invoice_payments.invoice_id')
            ->join('financial_accounts as fa', 'fa.id', '=', 'invoice_payments.financial_account_id')
            ->where('invoices.register_session_id', $session->id)->where('invoices.status', 'issued')->where('invoice_payments.method', 'transfer')
            ->get(['invoice_payments.amount', 'invoice_payments.meta', 'invoices.kind as doc_kind', 'fa.system_key'])
            ->filter(fn ($p) => CashMovement::isOnlineAccount($p->system_key) && ! empty($p->meta['provider']));
        // دفعة بلا شبكة محفوظة في الفاتورة (Apple Pay قبل TAS-3933): شبكتها من الدفعة الإلكترونية نفسها (TAS-4134)
        $missing = $rows->filter(fn ($p) => empty($p->meta['network']))->pluck('meta.online_payment_id')->filter()->unique();
        $networks = $missing->isEmpty() ? collect() : \App\Models\OnlinePayment::whereKey($missing)->get(['id', 'brand', 'card_network', 'card_bin'])
            ->mapWithKeys(fn ($o) => [$o->id => $o->card_network ?? StorePayments::network($o->brand === 'APPLEPAY' ? null : $o->brand, $o->card_bin)]);

        return $rows
            ->groupBy(fn ($p) => StorePayments::labelFor($p->meta['provider'], $p->meta['brand'] ?? null, $p->meta['network'] ?? $networks[$p->meta['online_payment_id'] ?? 0] ?? null))
            ->map(fn ($g, $label) => ['label' => $label, 'count' => $g->count(),
                'net' => round((float) $g->sum(fn ($p) => $p->doc_kind === 'credit_note' ? -$p->amount : $p->amount), 2)])
            ->sortByDesc('net')->values()->all();
    }

    /**
     * الشبكة في الوردية حسب نوع البطاقة (TAS-4134): الجهاز المربوط يرجع النوع (meta.card_scheme)، والجهاز اليدوي بما اختاره الكاشير
     * (details.card_scheme). البيع موجب والمرتجع سالب. فارغة إن لم يُعرف نوع أي عملية، فلا يتكرر سطر «غير محدد» وحده.
     *
     * @return list<array{scheme: string, label: string, count: int, net: float}>
     */
    public function cardSchemes(RegisterSession $session): array
    {
        $rows = InvoicePayment::query()->join('invoices', 'invoices.id', '=', 'invoice_payments.invoice_id')
            ->leftJoin('cash_movements as cm', 'cm.id', '=', 'invoice_payments.cash_movement_id')
            ->where('invoices.register_session_id', $session->id)->where('invoices.status', 'issued')->where('invoice_payments.method', 'card')
            ->get(['invoice_payments.amount', 'invoice_payments.meta', 'cm.details as mv_details', 'invoices.kind as doc_kind']);
        $scheme = fn ($p) => PaymentMethods::cardScheme($p->meta['card_scheme'] ?? null) ?? strtolower((string) ($p->meta['card_scheme'] ?? ''))
            ?: (PaymentMethods::cardScheme(json_decode((string) $p->mv_details, true)['card_scheme'] ?? null) ?? '');
        $groups = $rows->groupBy($scheme);
        if ($groups->keys()->filter()->isEmpty()) {
            return [];
        }

        return $groups->map(fn ($g, $k) => ['scheme' => (string) $k, 'label' => PaymentMethods::cardSchemeLabel($k ?: null), 'count' => $g->count(),
            'net' => round((float) $g->sum(fn ($p) => $p->doc_kind === 'credit_note' ? -$p->amount : $p->amount), 2)])
            ->sortBy(fn ($r) => [$r['scheme'] === '' ? 1 : 0, -$r['net']])->values()->all();
    }

    public function payments(RegisterSession $session): array
    {
        $rows = InvoicePayment::query()->join('invoices', 'invoices.id', '=', 'invoice_payments.invoice_id')
            ->where('invoices.register_session_id', $session->id)->where('invoices.status', 'issued')
            ->selectRaw('invoice_payments.method as pay_method, invoice_payments.financial_account_id as account_id, invoices.kind as doc_kind, SUM(invoice_payments.amount) as amount, COUNT(*) as n, MIN(invoice_payments.id) as first_id')
            ->groupBy('invoice_payments.method', 'invoice_payments.financial_account_id', 'invoices.kind')->get();
        // حساب الدفع الإلكتروني باسم «دفع إلكتروني» (BUG-5123)، وتابي وتمارا وغيرهما باسم حسابهما
        $names = FinancialAccount::whereIn('id', $rows->pluck('account_id')->filter()->unique())->get(['id', 'name', 'type', 'system_key'])
            ->mapWithKeys(fn ($a) => [$a->id => $a->type === 'wallet' && CashMovement::isOnlineAccount($a->system_key)
                ? __(CashMovement::REPORT_METHODS['online']).($a->system_key === 'store_test' ? ' — '.__('تجربة') : '') : $a->name]);

        // النقد والشبكة طريقة واحدة لكل منهما (أجهزة الشبكة لها قسمها)، وغيرهما باسم حسابه كأزرار نافذة الدفع (بنك، تابي، تمارا، محفظة)
        $byAccount = fn ($r) => $r->account_id && ! in_array($r->pay_method, ['cash', 'card'], true);

        return $rows->groupBy(fn ($r) => $r->pay_method.':'.($byAccount($r) ? $r->account_id : ''))->map(function ($g, $key) use ($names, $byAccount) {
            $r = $g->first();
            $sales = round((float) $g->where('doc_kind', '!=', 'credit_note')->sum('amount'), 2);
            $refunds = round((float) $g->where('doc_kind', 'credit_note')->sum('amount'), 2);

            return ['key' => $key, 'method' => $r->pay_method, 'first' => (int) $g->min('first_id'),
                'label' => ($byAccount($r) ? $names[$r->account_id] ?? null : null) ?? __(InvoiceView::PAYMENT_METHODS[$r->pay_method] ?? $r->pay_method),
                'sales' => $sales, 'refunds' => $refunds, 'net' => round($sales - $refunds, 2), 'count' => (int) $g->sum('n')];
        })->sortBy('first')->map(fn ($p) => collect($p)->except('first')->all())->values()->all();
    }

    /**
     * حركات الصندوق غير البيع والمرتجع (TAS-3705): المشتريات والمصروفات والإيداع والسحب والعربون… كل نوع داخل وخارج، بكل الطرق.
     *
     * @return list<array{category: string, label: string, in: float, out: float, count: int}>
     */
    public function movements(RegisterSession $session): array
    {
        // المصروف بنوعه (TAS-4134): «مصروف — مستلزمات تشغيل»، فيظهر الشراء النثري والضيافة وغيرهما منفصلة
        return CashMovement::where('register_session_id', $session->id)->whereNotIn('category', ['sale', 'sale_return'])
            ->selectRaw("category, CASE WHEN category = 'expense' THEN COALESCE(expense_type, 'other') ELSE NULL END as etype, direction, SUM(amount) as total, COUNT(*) as n")
            ->groupByRaw("category, CASE WHEN category = 'expense' THEN COALESCE(expense_type, 'other') ELSE NULL END, direction")->get()
            ->groupBy(fn ($r) => $r->category.($r->etype ? ':'.$r->etype : ''))->map(fn ($g, $key) => [
                'category' => (string) $g->first()->category,
                'label' => $g->first()->etype ? __('مصروف — :type', ['type' => __(CashMovement::EXPENSE_TYPES[$g->first()->etype] ?? $g->first()->etype)])
                    : __(CashMovement::CATEGORIES[$g->first()->category] ?? (string) $g->first()->category),
                'in' => round((float) $g->where('direction', 'in')->sum('total'), 2),
                'out' => round((float) $g->where('direction', 'out')->sum('total'), 2),
                'count' => (int) $g->sum('n'),
            ])->sortBy(fn ($m) => array_search($m['category'], array_keys(CashMovement::CATEGORIES), true))->values()->all();
    }

    /** أجهزة المطابقة: المستخدمة في الوردية + النشطة المربوطة بالصندوق */
    public function terminalsFor(RegisterSession $session, array $summary)
    {
        $used = array_filter(array_column($summary['terminals'], 'id'));

        return PaymentTerminal::where('branch_id', $session->cashRegister->branch_id)
            ->where(fn ($q) => $q->whereIn('id', $used)->orWhere(fn ($q) => $q->where('cash_register_id', $session->cash_register_id)->where('is_active', true)))
            ->orderBy('name')->get();
    }

    /**
     * تحقق مدخلات الإغلاق (الويب والتطبيق): الفئات المعدودة [قيمة => عدد] بلا الأصفار، أو النقد المكتوب.
     * إن فرض التاجر عدّ الفئات (shift_denominations، TAS-3705) لا يكفي المجموع المكتوب.
     */
    public function assertCount(RegisterSession $session, array $data): array
    {
        $denoms = array_filter($data['denominations'] ?? [], fn ($n) => (int) $n > 0);
        $est = $session->cashRegister->branch->establishment;
        if (! $denoms && SalesPolicy::for($est)['pos']['shift_denominations']) {
            throw ValidationException::withMessages(['denominations' => __('عُدّ النقد بالفئات قبل الإغلاق.')]);
        }
        if (! $denoms && ($data['counted_cash'] ?? null) === null) {
            throw ValidationException::withMessages(['counted_cash' => __('اكتب النقد المعدود أو عُدّ الفئات.')]);
        }

        return $denoms;
    }

    /** فئات الريال للعدّ (ورق ثم معدن) */
    public const DENOMINATIONS = [500, 200, 100, 50, 20, 10, 5, 2.0, 1, 0.5, 0.25];

    /** [القيمة => العدد] → [{value, count, total}] للفئات المعروفة فقط، بترتيب الفئات */
    public static function countDenominations(array $denominations): array
    {
        $out = [];
        foreach (self::DENOMINATIONS as $v) {
            $n = (int) ($denominations[(string) $v] ?? $denominations[$v] ?? 0);
            if ($n > 0) {
                $out[] = ['value' => $v, 'count' => $n, 'total' => round($v * $n, 2)];
            }
        }

        return $out;
    }

    /**
     * الإغلاق: النقد المعدود (أو مجموع الفئات [قيمة => عدد])، ومطابقة كل جهاز شبكة مع تقرير الجهاز (terminalCounts [id => المبلغ])،
     * والفرق النقدي يُسجَّل حركة «عجز/زيادة الصندوق» فيصير رصيد حساب الصندوق = المعدود فعلًا.
     */
    public function close(RegisterSession $session, float $countedCash, User $user, ?string $notes = null, array $denominations = [], array $terminalCounts = []): RegisterSession
    {
        return DB::transaction(function () use ($session, $countedCash, $user, $notes, $denominations, $terminalCounts) {
            $session = RegisterSession::with('cashRegister.branch')->lockForUpdate()->findOrFail($session->id);
            if (! $session->isOpen()) {
                throw ValidationException::withMessages(['session' => __('الوردية مغلقة مسبقًا.')]);
            }
            $summary = $this->summary($session);

            $denoms = [];
            foreach (self::DENOMINATIONS as $v) {
                $n = (int) ($denominations[(string) $v] ?? $denominations[$v] ?? 0);
                if ($n > 0) {
                    $denoms[] = ['value' => $v, 'count' => $n, 'total' => round($v * $n, 2)];
                }
            }
            if ($denoms) {
                $countedCash = round(array_sum(array_column($denoms, 'total')), 2);
            }
            $summary['denominations'] = $denoms;
            $summary['difference'] = round($countedCash - $summary['expected_cash'], 2);

            // مطابقة أجهزة الشبكة: المتوقع من النظام مقابل تقرير الجهاز (الإجمالي في إيصال التسوية)
            $expected = collect($summary['terminals'])->keyBy('id');
            $summary['terminal_check'] = $this->terminalsFor($session, $summary)
                ->map(function ($t) use ($expected, $terminalCounts) {
                    $exp = round((float) ($expected[$t->id]['in'] ?? 0) - (float) ($expected[$t->id]['out'] ?? 0), 2);
                    $rep = array_key_exists($t->id, $terminalCounts) && $terminalCounts[$t->id] !== null && $terminalCounts[$t->id] !== '' ? round((float) $terminalCounts[$t->id], 2) : null;

                    return ['id' => $t->id, 'terminal' => $t->name, 'tid' => $t->terminal_id, 'count' => (int) ($expected[$t->id]['count'] ?? 0),
                        'expected' => $exp, 'reported' => $rep, 'difference' => $rep === null ? null : round($rep - $exp, 2)];
                })->values()->all();

            $session->update([
                'closed_by' => $user->id,
                'closed_at' => now(),
                'expected_cash' => $summary['expected_cash'],
                'counted_cash' => round($countedCash, 2),
                'totals' => $summary,
                'notes' => $notes,
            ]);

            if (abs($summary['difference']) >= 0.01 && $session->cashRegister->cash_account_id) {
                $r = $session->cashRegister;
                CashMovement::create([
                    'establishment_id' => $r->branch->establishment_id, 'branch_id' => $r->branch_id, 'cash_register_id' => $r->id,
                    'register_session_id' => $session->id, 'direction' => $summary['difference'] > 0 ? 'in' : 'out', 'method' => 'cash',
                    'amount' => abs($summary['difference']), 'financial_account_id' => $r->cash_account_id, 'category' => 'cash_over_short',
                    'source_type' => $session->getMorphClass(), 'source_id' => $session->id, 'reference' => 'SES-'.$session->id,
                    'description' => ($summary['difference'] > 0 ? 'زيادة' : 'عجز').' عند إغلاق وردية '.$r->name.' — '.$user->name, 'user_id' => $user->id,
                ]);
            }

            return $session;
        });
    }
}
