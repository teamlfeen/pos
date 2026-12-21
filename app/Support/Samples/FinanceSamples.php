<?php

namespace App\Support\Samples;

use App\Models\AccountTransfer;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\CustomerDeposit;
use App\Models\CustomerDepositUse;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\Party;
use App\Models\RegisterSession;
use App\Models\User;
use App\Support\Barcode;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * عيّنات المستندات المالية في الذاكرة (لا يُحفظ منها شيء): سند القبض والصرف، وسند العربون، وسند التحويل بين الحسابات،
 * وكشف الحساب، وقيد اليومية، وتقرير الوردية. المنشأة وفرعها وصندوقها حقيقية (قراءة فقط)، والباقي تجريبي.
 */
class FinanceSamples
{
    public static function view(string $doc, Establishment $est, User $user, string $format): View
    {
        $branch = Branch::where('establishment_id', $est->id)->orderBy('id')->first() ?? (new Branch)->forceFill(['name' => __('الفرع الرئيسي')]);
        $register = ($branch->exists ? CashRegister::where('branch_id', $branch->id)->orderBy('id')->first() : null)
            ?? (new CashRegister)->forceFill(['name' => __('الصندوق 1')]);
        $register->setRelation('branch', $branch);

        return match ($doc) {
            'voucher' => self::voucher($est, $user, $register, $format),
            'deposit' => self::deposit($est, $user, $branch),
            'account_transfer' => self::transfer($est, $user, $branch),
            'statement' => self::statement($est),
            'journal_entry' => self::journal($est, $user, $branch),
            'z_report' => self::zReport($est, $user, $register, $format),
        };
    }

    private static function id(): string
    {
        return Str::lower(Str::random(20));
    }

    private static function party(): Party
    {
        return (new Party)->forceFill([
            'public_id' => self::id(), 'name' => __('شركة الأفق التجارية'), 'code' => 'C-0042', 'phone' => '0501234567',
            'is_customer' => true, 'is_supplier' => false, 'balance' => 1250, 'payment_terms_days' => 30, 'credit_limit' => 5000,
            'address' => ['street' => __('طريق الملك فهد'), 'district' => __('العليا'), 'city' => __('الرياض')],
        ]);
    }

    private static function sampleLinks(string $doc): array
    {
        $a4 = route('print-templates.sample', [$doc, 'a4']);

        return ['a4' => $a4, 'thermal' => route('print-templates.sample', [$doc, '80']), 'pdf' => $a4];
    }

    private static function voucher(Establishment $est, User $user, CashRegister $register, string $format): View
    {
        $party = self::party();
        $tz = config('app.display_timezone');
        $date = fn (int $days) => now($tz)->subDays($days)->format('Y-m-d');
        $v = (new CashMovement)->forceFill([
            'public_id' => self::id(), 'voucher_number' => 'RV-2026-000045', 'voucher_token' => Str::random(40), 'direction' => 'in',
            'method' => 'cash', 'amount' => 1250, 'reference' => null, 'description' => __('سداد فواتير شهر نوفمبر'),
            'allocations' => [
                ['number' => 'INV-2026-000098', 'date' => $date(40), 'due' => $date(10), 'open' => 850, 'applied' => 850],
                ['number' => 'INV-2026-000117', 'date' => $date(12), 'due' => $date(-18), 'open' => 600, 'applied' => 300],
            ],
            'cancelled_at' => null,
        ]);
        $v->created_at = now();
        $v->setRelation('party', $party)->setRelation('cashRegister', $register)->setRelation('terminal', null)->setRelation('financialAccount', null)
            ->setRelation('user', $user)->setRelation('cancelledBy', null)->setRelation('cheque', null);
        $data = ['forPdf' => false, 'v' => $v, 'party' => $party, 'est' => $est, 'public' => false, 'width' => $format === '58' ? 58 : 80,
            'links' => self::sampleLinks('voucher')];

        return $format === 'a4' ? view('vouchers.a4', $data) : view('vouchers.thermal', $data);
    }

    private static function deposit(Establishment $est, User $user, Branch $branch): View
    {
        $rate = $est->vat_number ? 15.0 : 0.0;
        $amount = 1250.0;
        $vat = round($amount * $rate / (100 + $rate), 2);
        $d = (new CustomerDeposit)->forceFill([
            'public_id' => self::id(), 'number' => 'DEP-2026-000012', 'status' => 'open', 'amount' => $amount, 'vat' => $vat, 'vat_rate' => $rate,
            'taxable' => $rate > 0, 'used_amount' => 400, 'refunded_amount' => 0, 'purpose' => __('حجز طقم ضيافة فاخر'),
            'received_on' => now()->subDays(5)->toDateString(), 'expires_on' => now()->addDays(85)->toDateString(),
        ]);
        $d->created_at = now()->subDays(5);
        $use = (new CustomerDepositUse)->forceFill(['kind' => 'invoice', 'amount' => 400, 'vat' => round(400 * $rate / (100 + $rate), 2), 'note' => null]);
        $use->created_at = now()->subDay();
        $use->setRelation('invoice', (new Invoice)->forceFill(['number' => 'INV-2026-000123']))->setRelation('creditNote', null)->setRelation('user', $user);
        $d->setRelation('party', self::party())->setRelation('branch', $branch)->setRelation('user', $user)
            ->setRelation('invoice', $rate > 0 ? (new Invoice)->forceFill(['number' => 'INV-2026-000119']) : null)
            ->setRelation('uses', collect([$use]));
        $receipt = (new CashMovement)->forceFill(['method' => 'cash', 'reference' => null]);
        $receipt->setRelation('terminal', null)->setRelation('financialAccount', null);

        return view('deposit-voucher', ['d' => $d, 'receipt' => $receipt, 'est' => $est]);
    }

    private static function transfer(Establishment $est, User $user, Branch $branch): View
    {
        $from = (new FinancialAccount)->forceFill(['name' => __('صندوق الفرع الرئيسي'), 'type' => 'cash', 'iban' => null]);
        $from->setRelation('branch', $branch);
        $to = (new FinancialAccount)->forceFill(['name' => __('مصرف الراجحي'), 'type' => 'bank', 'iban' => 'SA0380000000608010167519']);
        $to->setRelation('branch', null);
        $t = (new AccountTransfer)->forceFill([
            'public_id' => self::id(), 'number' => 'TRF-2026-000007', 'status' => 'posted', 'amount' => 1250, 'fee' => 5.75,
            'reference' => 'FT2026112900417', 'notes' => __('إيداع النقد اليومي في البنك'), 'transfer_date' => now()->toDateString(),
        ]);
        $t->created_at = now();
        $t->setRelation('from', $from)->setRelation('to', $to)->setRelation('user', $user)->setRelation('canceller', null);

        return view('account-transfer-voucher', ['t' => $t, 'est' => $est]);
    }

    private static function statement(Establishment $est): View
    {
        $party = self::party();
        $tz = config('app.display_timezone');
        $day = fn (int $days) => now($tz)->subDays($days)->startOfDay()->tz(config('app.timezone'));
        $rows = collect([
            ['date' => $day(45), 'doc' => '—', 'url' => null, 'desc' => __('رصيد افتتاحي'), 'debit' => 0, 'credit' => 0, 'balance' => 500.0, 'opening' => true],
            ['date' => $day(40), 'doc' => 'INV-2026-000098', 'url' => null, 'desc' => __('فاتورة مبيعات آجلة'), 'debit' => 850.0, 'credit' => 0, 'balance' => 1350.0],
            ['date' => $day(12), 'doc' => 'INV-2026-000117', 'url' => null, 'desc' => __('فاتورة مبيعات آجلة'), 'debit' => 1000.0, 'credit' => 0, 'balance' => 2350.0],
            ['date' => $day(3), 'doc' => 'RV-2026-000045', 'url' => null, 'desc' => __('سند قبض نقدًا'), 'debit' => 0, 'credit' => 1100.0, 'balance' => 1250.0],
        ]);
        $aging = ['overdue' => 250.0, 'docs' => [
            ['number' => 'INV-2026-000098', 'date' => now($tz)->subDays(40)->format('Y-m-d'), 'due' => now($tz)->subDays(10)->format('Y-m-d'), 'open' => 250.0, 'days' => 10],
            ['number' => 'INV-2026-000117', 'date' => now($tz)->subDays(12)->format('Y-m-d'), 'due' => now($tz)->addDays(18)->format('Y-m-d'), 'open' => 1000.0, 'days' => -18],
        ]];

        return view('parties.public-statement', [
            'party' => $party, 'est' => $est, 'rows' => $rows, 'from' => null, 'aging' => $aging, 'token' => Str::random(40),
            'contact' => Branch::where('establishment_id', $est->id)->whereNotNull('phone')->orderBy('id')->value('phone'), 'forPdf' => false,
        ]);
    }

    private static function journal(Establishment $est, User $user, Branch $branch): View
    {
        $party = self::party();
        $line = function (string $code, string $name, float $debit, float $credit, ?string $desc, ?Party $p) use ($branch) {
            $l = (new JournalLine)->forceFill(['debit' => $debit, 'credit' => $credit, 'description' => $desc]);

            return $l->setRelation('account', (new LedgerAccount)->forceFill(['code' => $code, 'name' => $name]))
                ->setRelation('party', $p)->setRelation('branch', $branch)->setRelation('department', null);
        };
        $entry = (new JournalEntry)->forceFill([
            'public_id' => self::id(), 'number' => 'JV-2026-000231', 'kind' => 'manual', 'status' => 'posted',
            'description' => __('تسوية رصيد العميل وقيد مصروف الإيجار'), 'reference' => 'ADJ-11', 'total' => 1250,
            'entry_date' => now()->toDateString(),
        ]);
        $entry->created_at = now();
        $entry->setRelation('branch', $branch)->setRelation('user', $user)->setRelation('lines', collect([
            $line('5110', __('مصروف الإيجار'), 1000, 0, __('إيجار المستودع لشهر نوفمبر'), null),
            $line('1130', __('العملاء'), 250, 0, null, $party),
            $line('1110', __('الصندوق'), 0, 1250, __('صرف نقدي'), null),
        ]));

        return view('accounting.entry-print', ['entry' => $entry, 'est' => $est]);
    }

    private static function zReport(Establishment $est, User $user, CashRegister $register, string $format): View
    {
        $session = (new RegisterSession)->forceFill([
            'public_id' => self::id(), 'id' => 128, 'opening_cash' => 500, 'counted_cash' => 1745,
            'opened_at' => now()->subHours(9), 'closed_at' => now(), 'notes' => __('سُلّم النقد إلى المدير'),
        ]);
        $session->setRelation('cashRegister', $register)->setRelation('opener', $user)->setRelation('closer', $user);
        $summary = [
            'sales' => ['count' => 42, 'total' => 3850.00, 'vat' => $est->vat_number ? 502.17 : 0.0],
            'returns' => ['count' => 1, 'total' => 115.00],
            'voids' => ['count' => 2, 'amount' => 69.00, 'cleared' => 1],
            'methods' => [
                'cash' => ['in' => 1365.00, 'out' => 115.00, 'net' => 1250.00],
                'card' => ['in' => 2185.00, 'out' => 0.0, 'net' => 2185.00],
                'transfer' => ['in' => 300.00, 'out' => 0.0, 'net' => 300.00],
            ],
            'payments' => [
                ['key' => 'cash:', 'method' => 'cash', 'label' => __('نقد'), 'sales' => 1365.00, 'refunds' => 115.00, 'net' => 1250.00, 'count' => 15],
                ['key' => 'card:', 'method' => 'card', 'label' => __('مدى'), 'sales' => 2185.00, 'refunds' => 0.0, 'net' => 2185.00, 'count' => 27],
                ['key' => 'transfer:', 'method' => 'transfer', 'label' => __('تابي'), 'sales' => 300.00, 'refunds' => 0.0, 'net' => 300.00, 'count' => 1],
            ],
            'movements' => [['category' => 'expense', 'label' => __('مصروف'), 'in' => 0.0, 'out' => 35.0, 'count' => 1]],
            'terminals' => [['id' => null, 'terminal' => __('جهاز الشبكة 1'), 'tid' => '60012345', 'in' => 2185.00, 'out' => 0.0, 'count' => 27]],
            'opening_cash' => 500.0, 'expected_cash' => 1750.0, 'difference' => -5.0,
            'denominations' => [
                ['value' => 500, 'count' => 2, 'total' => 1000.0], ['value' => 100, 'count' => 7, 'total' => 700.0],
                ['value' => 10, 'count' => 4, 'total' => 40.0], ['value' => 5, 'count' => 1, 'total' => 5.0],
            ],
        ];
        $back = route('print-templates.index', ['doc' => 'z_report']);

        return view('sessions.z-report', ['session' => $session, 'est' => $est, 'forPdf' => false, 'summary' => $summary,
            'width' => $format === '58' ? 58 : 80, 'pdfUrl' => $back, 'backUrl' => $back,
            'number' => 'Z-POS1-00128', 'barcode' => Barcode::code128DataUri('Z-POS1-00128', 40)]);
    }
}
