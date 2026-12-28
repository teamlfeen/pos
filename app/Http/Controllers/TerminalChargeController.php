<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\PaymentTerminal;
use App\Models\TerminalTransaction;
use App\Payments\Terminals\TerminalManager;
use App\Payments\Terminals\TerminalPaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** إرسال مبلغ من الصندوق لجهاز الشبكة المربوط */
class TerminalChargeController extends Controller
{
    public function __invoke(Request $request, PaymentTerminal $terminal, TerminalPaymentService $payments): RedirectResponse
    {
        $branchIds = Branch::where('establishment_id', $request->user()->establishment_id)->pluck('id');
        abort_unless($branchIds->contains($terminal->branch_id), 404);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        if (! $terminal->isIntegrated()) {
            return back()->withErrors(['amount' => __('الجهاز غير مربوط بالصندوق؛ سجّل العملية يدويًا من حركة الصندوق.')]);
        }

        if (app(TerminalManager::class)->runsOnApp($terminal)) {
            return back()->withErrors(['amount' => __('هذا الجهاز يقبل الدفع من تطبيق الموظف على الجوال فقط.')]);
        }

        if (app(TerminalManager::class)->bridged($terminal)) {
            return back()->withErrors(['amount' => __('هذا الجهاز على شبكة المحل ويتصل به المتصفح؛ أعد تحميل الصفحة وحاول مرة أخرى.')]);
        }

        $register = $terminal->cash_register_id
            ? CashRegister::findOrFail($terminal->cash_register_id)
            : CashRegister::where('branch_id', $terminal->branch_id)->firstOrFail();

        $tx = $payments->charge($terminal, $register, (float) $data['amount'], $request->user(),
            category: 'deposit', description: $data['description'] ?? null);

        $label = __(TerminalTransaction::STATUSES[$tx->status]);

        return $tx->status === 'approved'
            ? back()->with('status', __(':label: :amount ر.س — RRN :rrn — رقم الموافقة :code', ['label' => $label, 'amount' => $tx->amount, 'rrn' => $tx->rrn, 'code' => $tx->auth_code]))
            : back()->withErrors(['amount' => "{$label}: {$tx->message}"]);
    }
}
