<?php

namespace App\Http\Controllers;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\CustomerDeposit;
use App\Models\CustomerDepositUse;
use App\Models\Department;
use App\Models\FinancialAccount;
use App\Models\JournalEntry;
use App\Models\Party;
use App\Models\PaymentTerminal;
use App\Models\PrepaidAmortization;
use App\Models\PrepaidExpense;
use App\Services\PrepaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** العربون (مقبوضات مقدمة من العملاء) والمصروفات المدفوعة مقدمًا */
class PrepaymentController extends Controller
{
    public function __construct(private readonly PrepaymentService $service) {}

    // ───────────────────────── العربون ─────────────────────────

    public function deposits(Request $request): View
    {
        $u = $request->user();
        abort_unless($u->can('sell') || $u->can('manage-cash'), 403);
        $base = CustomerDeposit::where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds());
        $status = $request->query('status', 'open');
        $list = (clone $base)->with('party', 'branch', 'user', 'invoice:id,public_id,number')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($request->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('number', 'like', "%{$v}%")->orWhere('purpose', 'like', "%{$v}%")
                ->orWhereHas('party', fn ($p) => $p->where('name', 'like', "%{$v}%")->orWhere('phone', 'like', "%{$v}%"))))
            ->latest('received_on')->latest('id')->paginate(25)->withQueryString();
        $open = (clone $base)->where('status', 'open');
        $today = now(config('app.display_timezone'))->toDateString();

        return view('deposits', [
            'list' => $list,
            'status' => $status,
            'summary' => [
                'open' => round((float) (clone $open)->selectRaw('COALESCE(SUM(amount - used_amount - refunded_amount), 0) v')->value('v'), 2),
                'count' => (clone $open)->count(),
                'customers' => (clone $open)->distinct()->count('party_id'),
                'expired' => (clone $open)->whereNotNull('expires_on')->where('expires_on', '<', $today)->count(),
                'month_used' => round((float) CustomerDepositUse::whereIn('customer_deposit_id', (clone $base)->select('id'))->where('kind', 'invoice')
                    ->where('created_at', '>=', now(config('app.display_timezone'))->startOfMonth()->tz(config('app.timezone')))->sum('amount'), 2),
            ],
            ...$this->payOptions($request),
            'vatRegistered' => (bool) $u->establishment->vat_number, 'prepaymentInvoice' => $u->establishment->vat_number && $u->establishment->prepayment_invoice,
            'parties' => Party::where('establishment_id', $u->establishment_id)->where('is_customer', true)->orderBy('name')->get(['id', 'public_id', 'name', 'phone']),
        ]);
    }

    public function storeDeposit(Request $request): RedirectResponse
    {
        $u = $request->user();
        abort_unless($u->can('sell') || $u->can('manage-cash'), 403);
        $data = $request->validate([
            'party_id' => ['required', Rule::exists('parties', 'id')->where('establishment_id', $u->establishment_id)->where('is_customer', true)],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'purpose' => ['nullable', 'string', 'max:255'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:today'],
            'taxable' => ['nullable', 'boolean'],
            'work_order_id' => ['nullable', Rule::exists('work_orders', 'id')->where('establishment_id', $u->establishment_id)->where('party_id', $request->input('party_id'))->whereNotIn('status', ['delivered', 'cancelled'])],
            'purchase_request_id' => ['nullable', Rule::exists('purchase_requests', 'id')->where('establishment_id', $u->establishment_id)->where('party_id', $request->input('party_id'))->where('reason', 'customer')->whereNotIn('status', ['delivered', 'rejected', 'cancelled'])],
            'quotation_id' => ['nullable', Rule::exists('quotations', 'id')->where('establishment_id', $u->establishment_id)->where('party_id', $request->input('party_id'))->whereIn('status', ['draft', 'sent', 'accepted', 'order_draft', 'ordered'])],
            ...$this->payRules($request),
        ], ['reference.required_if' => __('اكتب رقم التحويل.'), 'party_id.required' => __('اختر العميل.'), 'quotation_id.exists' => __('العرض لا يخص هذا العميل أو أنه مغلق.'), 'work_order_id.exists' => __('الأمر لا يخص هذا العميل أو أنه مغلق.'), 'purchase_request_id.exists' => __('الطلب المسبق لا يخص هذا العميل أو أنه مغلق.')], ['expires_on' => __('تاريخ الصلاحية')]);
        $deposit = $this->service->receiveDeposit($this->register($request, $data), $data, $u);
        if ($deposit->work_order_id) {
            return redirect()->route('work-orders.show', $deposit->workOrder)->with('status', __('تم قبض العربون :number على الأمر.', ['number' => $deposit->number]))->with('print_deposit', $deposit->id);
        }
        if ($deposit->purchase_request_id) {
            return redirect()->route('purchase-requests.show', \App\Models\PurchaseRequest::find($deposit->purchase_request_id))->with('status', __('تم قبض العربون :number على الطلب المسبق.', ['number' => $deposit->number]))->with('print_deposit', $deposit->id);
        }
        if ($deposit->quotation_id) {
            return redirect()->route('quotations.show', $deposit->quotation)->with('status', __('تم قبض العربون :number على الطلب.', ['number' => $deposit->number]))->with('print_deposit', $deposit->id);
        }

        return redirect()->route('deposits.index')->with('status', __('تم قبض العربون :number بمبلغ :amount.', ['number' => $deposit->number, 'amount' => number_format((float) $deposit->amount, 2)]))->with('print', $deposit->id);
    }

    public function refundDeposit(Request $request, CustomerDeposit $deposit): RedirectResponse
    {
        $u = $request->user();
        abort_unless($deposit->establishment_id === $u->establishment_id && $u->can('manage-cash'), 403);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'note' => ['nullable', 'string', 'max:255'],
            ...$this->payRules($request),
        ], ['reference.required_if' => __('اكتب رقم التحويل.')]);
        $this->service->refundDeposit($deposit, $this->register($request, $data), $data, $u);

        return back()->with('status', __('تم رد :amount من العربون :number.', ['amount' => number_format((float) $data['amount'], 2), 'number' => $deposit->number]));
    }

    public function voucher(Request $request, CustomerDeposit $deposit): View
    {
        $u = $request->user();
        abort_unless($deposit->establishment_id === $u->establishment_id && ($u->can('sell') || $u->can('manage-cash')), 403);

        return view('deposit-voucher', [
            'd' => $deposit->load('party', 'branch', 'user', 'invoice', 'uses.invoice', 'uses.creditNote', 'uses.user'),
            'receipt' => $deposit->movements()->where('category', 'customer_deposit')->with('terminal', 'financialAccount')->first(),
            'est' => $u->establishment,
        ]);
    }

    // ───────────────────────── المصروفات المقدمة ─────────────────────────

    public function prepaids(Request $request): View
    {
        $u = $request->user();
        $base = PrepaidExpense::where('establishment_id', $u->establishment_id);
        $status = $request->query('status', 'active');
        $month = now(config('app.display_timezone'))->format('Y-m');

        return view('accounting.prepaids', [
            'list' => (clone $base)->with('branch', 'department', 'party')->when($status !== 'all', fn ($q) => $q->where('status', $status))
                ->latest('paid_on')->latest('id')->paginate(25)->withQueryString(),
            'status' => $status,
            'summary' => [
                'balance' => round((float) (clone $base)->sum('amount') - (float) (clone $base)->sum('amortized_amount'), 2),
                'active' => (clone $base)->where('status', 'active')->count(),
                'month' => round((float) PrepaidAmortization::whereIn('prepaid_expense_id', (clone $base)->select('id'))->where('month', $month)->sum('amount'), 2),
                'ending' => (clone $base)->where('status', 'active')->get()->filter(fn ($p) => $p->endMonth() <= now(config('app.display_timezone'))->addMonths(2)->format('Y-m'))->count(),
            ],
            ...$this->payOptions($request),
            'departments' => Department::with('branch')->whereIn('branch_id', $u->branchIds())->where('is_active', true)->orderBy('branch_id')->get(),
            'suppliers' => Party::where('establishment_id', $u->establishment_id)->where('is_supplier', true)->orderBy('name')->get(['id', 'public_id', 'name']),
        ]);
    }

    public function storePrepaid(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'expense_type' => ['required', Rule::in(array_keys(CashMovement::EXPENSE_TYPES))],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'months' => ['required', 'integer', 'min:2', 'max:120'],
            'start_month' => ['required', 'date_format:Y-m'],
            'department_id' => ['nullable', 'integer'],
            'party_id' => ['nullable', Rule::exists('parties', 'id')->where('establishment_id', $request->user()->establishment_id)],
            ...$this->payRules($request),
        ], ['reference.required_if' => __('اكتب رقم التحويل.'), 'months.min' => __('يُوزَّع المصروف المقدم على شهرين على الأقل — إذا كان لشهر واحد فسجّله مصروفًا عاديًا.')],
            ['start_month' => __('شهر البداية'), 'months' => __('عدد الأشهر'), 'description' => __('البيان')]);
        $p = $this->service->createPrepaid($this->register($request, $data), $data, $request->user());

        return redirect()->route('accounting.prepaids.show', $p)->with('status', __('سُجّل :number وأُطفئ المستحق حتى الشهر الحالي (:amount).', ['number' => $p->number, 'amount' => number_format((float) $p->amortized_amount, 2)]));
    }

    public function showPrepaid(Request $request, PrepaidExpense $prepaid): View
    {
        abort_unless($prepaid->establishment_id === $request->user()->establishment_id, 404);

        return view('accounting.prepaid', [
            'p' => $prepaid->load('branch', 'department', 'party', 'user'),
            'schedule' => $this->service->schedule($prepaid),
            'payment' => $prepaid->movements()->with('financialAccount', 'terminal')->first(),
            'entries' => JournalEntry::where('source_type', 'prepaid_amortization')->whereIn('source_id', $prepaid->amortizations()->select('id'))->get()->keyBy('source_id'),
            'rows' => $prepaid->amortizations()->get()->keyBy('month'),
        ]);
    }

    public function closePrepaid(Request $request, PrepaidExpense $prepaid): RedirectResponse
    {
        abort_unless($prepaid->establishment_id === $request->user()->establishment_id, 404);
        $rest = $prepaid->remaining();
        $this->service->closeEarly($prepaid);

        return back()->with('status', __('أُنهي :number وتحمّل الشهر الحالي المتبقي (:amount).', ['number' => $prepaid->number, 'amount' => number_format($rest, 2)]));
    }

    // ───────────────────────── مشترك ─────────────────────────

    private function registers(Request $request)
    {
        return CashRegister::with('branch', 'openSession')->forUser($request->user())->where('is_active', true)->get();
    }

    private function payOptions(Request $request): array
    {
        return [
            'registers' => $this->registers($request),
            'terminals' => PaymentTerminal::whereIn('branch_id', $request->user()->branchIds())->where('is_active', true)->orderBy('name')->get(),
            'accounts' => FinancialAccount::where('establishment_id', $request->user()->establishment_id)->where('is_active', true)->whereIn('type', FinancialAccount::TRANSFER_TYPES)->orderBy('name')->get(),
        ];
    }

    private function payRules(Request $request): array
    {
        return [
            'cash_register_id' => ['required', Rule::in($this->registers($request)->pluck('id')->all())],
            'method' => ['required', Rule::in(array_keys(CashMovement::METHODS))],
            'payment_terminal_id' => ['nullable', 'required_if:method,card', 'integer'],
            'financial_account_id' => ['nullable', 'required_if:method,transfer', 'integer'],
            'reference' => ['nullable', 'string', 'max:100', 'required_if:method,transfer'],
        ];
    }

    private function register(Request $request, array $data): CashRegister
    {
        return CashRegister::with('branch', 'openSession')->findOrFail($data['cash_register_id']);
    }
}
