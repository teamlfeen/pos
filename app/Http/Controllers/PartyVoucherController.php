<?php

namespace App\Http\Controllers;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\ChequeBook;
use App\Models\FinancialAccount;
use App\Models\Party;
use App\Models\PaymentTerminal;
use App\Services\Aging;
use App\Services\PartyVoucherService;
use App\Support\DateRange;
use App\Support\InvoicePdf;
use Illuminate\Http\JsonResponse;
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
                ->with('party:id,public_id,name,phone,code', 'cashRegister.branch', 'terminal', 'financialAccount', 'user:id,public_id,name', 'cheque')->latest()->latest('id')->paginate(25)->withQueryString(),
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
            'cash_register_id' => ['required', Rule::in($u->branchIds()->isEmpty() ? [] : CashRegister::forUser($u)->pluck('id')->all())],
        ] + PartyVoucherService::paymentRules(), PartyVoucherService::PAYMENT_MESSAGES + ['party_id.required' => __('اختر العميل أو المورد.')]);

        $voucher = $vouchers->create(Party::findOrFail($data['party_id']), CashRegister::with('branch', 'openSession')->findOrFail($data['cash_register_id']),
            $data['direction'], $data, $u, $data['description'] ?? null);

        return redirect()->route('vouchers.index', ['type' => $data['direction']])
            ->with('status', __('تم تسجيل :title :number بمبلغ :amount.', ['title' => $voucher->voucherTitle(), 'number' => $voucher->voucher_number, 'amount' => number_format((float) $voucher->amount, 2)]))
            ->with('print_voucher', $voucher->id);
    }

    /** المستندات المفتوحة على الطرف لاختيار الفواتير في السند (أعمار الذمم، الأقدم أول) */
    public function openDocs(Request $request, Party $party): JsonResponse
    {
        $u = $request->user();
        abort_unless($u->can('manage-cash') && $party->establishment_id === $u->establishment_id, 404);
        $side = $request->query('direction') === 'out' ? 'suppliers' : 'customers';
        $aging = Aging::parties($party->establishment_id, $side, $party->id)->first();
        $register = $request->filled('register') ? CashRegister::forUser($u)->with('branch.establishment')->find($request->integer('register')) : null;
        $branches = $register ? PartyVoucherService::branchScope($register) : null;

        return response()->json(['data' => [
            'balance' => $aging['total'] ?? 0, 'unlinked' => $aging['unlinked'] ?? 0,
            'docs' => collect($aging['docs'] ?? [])->when($branches !== null, fn ($c) => $c->whereIn('branch_id', $branches))->map(fn ($d) => [
                'id' => $d['id'], 'number' => $d['number'], 'branch' => $d['branch'], 'date' => $d['date'], 'due' => $d['due'], 'days' => $d['days'],
                'total' => $d['total'], 'open' => $d['open'],
            ])->values(),
        ]]);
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
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => __('اكتب سبب الإلغاء.')]);
        $vouchers->cancel($voucher, $u, $data['reason']);

        return back()->with('status', __('تم إلغاء :title :number وأُعيد رصيد :party.', ['title' => $voucher->voucherTitle(), 'number' => $voucher->voucher_number, 'party' => $voucher->party?->name]));
    }

    private function render(Request $request, CashMovement $voucher, bool $public): View|Response
    {
        $voucher->load('party.establishment', 'cashRegister.branch', 'terminal', 'financialAccount', 'user:id,public_id,name', 'cancelledBy:id,public_id,name', 'cheque');
        $format = in_array($request->query('format'), ['thermal', 'pdf'], true) ? $request->query('format') : 'a4';
        $data = [
            'forPdf' => $format === 'pdf',
            'v' => $voucher, 'party' => $voucher->party, 'est' => $voucher->party->establishment, 'public' => $public,
            'width' => (int) $request->query('width') === 58 ? 58 : 80,
            'links' => $public
                ? ['a4' => \App\Support\StoreDomain::route('vouchers.public', $voucher->voucher_token), 'thermal' => \App\Support\StoreDomain::route('vouchers.public', [$voucher->voucher_token, 'format' => 'thermal']), 'pdf' => \App\Support\StoreDomain::route('vouchers.public', [$voucher->voucher_token, 'format' => 'pdf'])]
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
            'registers' => CashRegister::with('branch', 'openSession')->forUser($u)->where('is_active', true)->get(),
            'terminals' => PaymentTerminal::whereIn('branch_id', $u->branchIds())->where('is_active', true)->get(),
            'accounts' => FinancialAccount::where('establishment_id', $u->establishment_id)->where('is_active', true)->whereIn('type', FinancialAccount::TRANSFER_TYPES)->get(),
            'customers' => Party::where('establishment_id', $u->establishment_id)->where('is_customer', true)->orderBy('name')->get(['id', 'public_id', 'name', 'phone', 'balance']),
            'suppliers' => Party::where('establishment_id', $u->establishment_id)->where('is_supplier', true)->orderBy('name')->get(['id', 'public_id', 'name', 'phone', 'balance']),
            'books' => ChequeBook::with('account:id,name')->where('establishment_id', $u->establishment_id)->where('is_active', true)->orderBy('id')->get(),
        ];
    }
}
