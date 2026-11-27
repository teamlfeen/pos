<?php

namespace App\Http\Controllers;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Party;
use App\Models\PaymentTerminal;
use App\Services\PartyVoucherService;
use App\Support\DateRange;
use App\Support\InvoicePdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** سندات القبض (من العملاء) والصرف (للموردين): القائمة، الإصدار، الطباعة A4/حراري/PDF، الرابط العام، الإلغاء */
class PartyVoucherController extends Controller
{
    public function index(Request $request): View
    {
        $u = $request->user();
        abort_unless($u->can('manage-cash') || $u->can('reports'), 403);
        $range = DateRange::fromRequest($request, 'month');
        $type = in_array($request->query('type'), ['in', 'out'], true) ? $request->query('type') : null;
        $status = $request->query('status', 'active');
        $base = CashMovement::where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds())->whereNotNull('voucher_number')
            ->whereBetween('created_at', $range->between())
            ->when($type, fn ($q, $v) => $q->where('direction', $v))
            ->when($request->query('method'), fn ($q, $v) => $q->where('method', $v))
            ->when($request->query('channel') === 'app', fn ($q) => $q->where('channel', 'app'))
            ->when($request->query('channel') === 'office', fn ($q) => $q->whereNull('channel'))
            ->when(trim((string) $request->query('q')), fn ($q, $s) => $q->where(fn ($w) => $w->where('voucher_number', 'like', "%$s%")->orWhere('reference', 'like', "%$s%")
                ->orWhereHas('party', fn ($p) => $p->where('name', 'like', "%$s%")->orWhere('phone', 'like', "%$s%")->orWhere('code', 'like', "%$s%"))));

        $active = (clone $base)->whereNull('cancelled_at');
        $sum = fn ($dir) => round((float) (clone $active)->where('direction', $dir)->sum('amount'), 2);

        return view('vouchers.index', [
            'list' => (clone $base)->when($status === 'active', fn ($q) => $q->whereNull('cancelled_at'))->when($status === 'cancelled', fn ($q) => $q->whereNotNull('cancelled_at'))
                ->with('party:id,name,phone,code', 'cashRegister.branch', 'terminal', 'financialAccount', 'user:id,name')->latest()->latest('id')->paginate(25)->withQueryString(),
            'range' => $range, 'type' => $type, 'status' => $status,
            'summary' => [
                'in' => $sum('in'), 'out' => $sum('out'),
                'count' => (clone $active)->count(),
                'by_method' => (clone $active)->selectRaw('method, direction, SUM(amount) t')->groupBy('method', 'direction')->get()
                    ->groupBy('method')->map(fn ($r) => ['in' => (float) $r->firstWhere('direction', 'in')?->t, 'out' => (float) $r->firstWhere('direction', 'out')?->t]),
                'cancelled' => (clone $base)->whereNotNull('cancelled_at')->count(),
            ],
        ] + ($u->can('manage-cash') ? $this->formData($request) : []));
    }

    /** إصدار سند من القائمة (اختيار الطرف في النافذة) — نفس قواعد سند صفحة الطرف */
    public function store(Request $request, PartyVoucherService $vouchers): RedirectResponse
    {
        $u = $request->user();
        abort_unless($u->can('manage-cash'), 403);
        $data = $request->validate([
            'direction' => ['required', Rule::in(['in', 'out'])],
            'party_id' => ['required', 'integer', Rule::exists('parties', 'id')->where('establishment_id', $u->establishment_id)->whereNull('deleted_at')],
            'cash_register_id' => ['required', Rule::in($u->branchIds()->isEmpty() ? [] : CashRegister::whereIn('branch_id', $u->branchIds())->pluck('id')->all())],
            'method' => ['required', Rule::in(array_keys(CashMovement::METHODS))],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'payment_terminal_id' => ['nullable', 'integer'],
            'financial_account_id' => ['nullable', 'integer'],
            'reference' => ['nullable', 'string', 'max:100', 'required_if:method,transfer'],
            'description' => ['nullable', 'string', 'max:255'],
        ], ['reference.required_if' => 'اكتب رقم التحويل.', 'party_id.required' => 'اختر العميل أو المورد.']);

        $voucher = $vouchers->create(Party::findOrFail($data['party_id']), CashRegister::with('branch', 'openSession')->findOrFail($data['cash_register_id']),
            $data['direction'], $data, $u, $data['description'] ?? null);

        return redirect()->route('vouchers.index', ['type' => $data['direction']])
            ->with('status', 'تم تسجيل '.$voucher->voucherTitle().' '.$voucher->voucher_number.' بمبلغ '.number_format((float) $voucher->amount, 2).'.')
            ->with('print_voucher', $voucher->id);
    }

    public function show(Request $request, CashMovement $voucher): View|Response
    {
        $u = $request->user();
        abort_unless($voucher->isVoucher() && $voucher->establishment_id === $u->establishment_id
            && ($u->can('manage-cash') || $u->can('reports') || $voucher->user_id === $u->id), 404);

        return $this->render($request, $voucher, false);
    }

    public function publicShow(Request $request, string $token): View|Response
    {
        return $this->render($request, CashMovement::where('voucher_token', $token)->whereNotNull('voucher_number')->firstOrFail(), true);
    }

    public function cancel(Request $request, CashMovement $voucher, PartyVoucherService $vouchers): RedirectResponse
    {
        $u = $request->user();
        abort_unless($voucher->isVoucher() && $voucher->establishment_id === $u->establishment_id && $u->can('manage-cash')
            && $u->branchIds()->contains($voucher->branch_id), 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'اكتب سبب الإلغاء.']);
        $vouchers->cancel($voucher, $u, $data['reason']);

        return back()->with('status', 'تم إلغاء '.$voucher->voucherTitle().' '.$voucher->voucher_number.' ورجع رصيد '.$voucher->party?->name.'.');
    }

    private function render(Request $request, CashMovement $voucher, bool $public): View|Response
    {
        $voucher->load('party.establishment', 'cashRegister.branch', 'terminal', 'financialAccount', 'user:id,name', 'cancelledBy:id,name');
        $format = in_array($request->query('format'), ['thermal', 'pdf'], true) ? $request->query('format') : 'a4';
        $data = [
            'forPdf' => $format === 'pdf',
            'v' => $voucher, 'party' => $voucher->party, 'est' => $voucher->party->establishment, 'public' => $public,
            'width' => (int) $request->query('width') === 58 ? 58 : 80,
            'links' => $public
                ? ['a4' => route('vouchers.public', $voucher->voucher_token), 'thermal' => route('vouchers.public', [$voucher->voucher_token, 'format' => 'thermal']), 'pdf' => route('vouchers.public', [$voucher->voucher_token, 'format' => 'pdf'])]
                : ['a4' => route('vouchers.show', $voucher), 'thermal' => route('vouchers.show', [$voucher, 'format' => 'thermal']), 'pdf' => route('vouchers.show', [$voucher, 'format' => 'pdf'])],
        ];
        if ($format === 'thermal') {
            return view('vouchers.thermal', $data);
        }
        if ($format === 'pdf') {
            return response(InvoicePdf::fromHtml(view('vouchers.a4', $data)->render(), $voucher->voucherTitle().' '.$voucher->voucher_number), 200, [
                'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$voucher->voucher_number.'.pdf"',
            ]);
        }

        return view('vouchers.a4', $data);
    }

    private function formData(Request $request): array
    {
        $u = $request->user();

        return [
            'registers' => CashRegister::with('branch', 'openSession')->whereIn('branch_id', $u->branchIds())->where('is_active', true)->get(),
            'terminals' => PaymentTerminal::whereIn('branch_id', $u->branchIds())->where('is_active', true)->get(),
            'accounts' => FinancialAccount::where('establishment_id', $u->establishment_id)->where('is_active', true)->where('type', '!=', 'cash')->get(),
            'customers' => Party::where('establishment_id', $u->establishment_id)->where('is_customer', true)->orderBy('name')->get(['id', 'name', 'phone', 'balance']),
            'suppliers' => Party::where('establishment_id', $u->establishment_id)->where('is_supplier', true)->orderBy('name')->get(['id', 'name', 'phone', 'balance']),
        ];
    }
}
