<?php

namespace App\Http\Controllers;

use App\Models\AccountTransfer;
use App\Models\FinancialAccount;
use App\Services\AccountTransferService;
use App\Support\DateRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** التحويل بين الحسابات المالية (إيداع نقدية الصندوق في البنك، تغذية الصندوق، بين البنوك والمحافظ) */
class AccountTransferController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('manage-cash'), 403);
        $accounts = $this->accounts($request);
        $range = DateRange::fromRequest($request, 'month');
        $account = (int) $request->query('account');
        $query = AccountTransfer::with('from', 'to', 'user')->where('establishment_id', $request->user()->establishment_id)
            ->where(fn ($q) => $q->whereIn('from_account_id', $accounts->pluck('id'))->orWhereIn('to_account_id', $accounts->pluck('id')))
            ->whereDate('transfer_date', '>=', $range->from->toDateString())->whereDate('transfer_date', '<=', $range->to->toDateString())
            ->when($account, fn ($q) => $q->where(fn ($w) => $w->where('from_account_id', $account)->orWhere('to_account_id', $account)))
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v));
        $posted = (clone $query)->where('status', 'posted');

        return view('account-transfers', [
            'transfers' => $query->latest('transfer_date')->latest('id')->paginate(25)->withQueryString(),
            'accounts' => $accounts,
            'range' => $range,
            'summary' => ['count' => (clone $posted)->count(), 'amount' => (float) (clone $posted)->sum('amount'), 'fees' => (float) (clone $posted)->sum('fee'),
                'cancelled' => (clone $query)->where('status', 'cancelled')->count()],
        ]);
    }

    public function store(Request $request, AccountTransferService $service): RedirectResponse
    {
        abort_unless($request->user()->can('manage-cash'), 403);
        $ids = $this->accounts($request)->pluck('id')->all();
        $data = $request->validate([
            'from_account_id' => ['required', Rule::in($ids)],
            'to_account_id' => ['required', Rule::in($ids), 'different:from_account_id'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'transfer_date' => ['nullable', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['to_account_id.different' => __('الحساب المحوَّل إليه يجب أن يختلف عن المصدر.')]);
        $t = $service->create($data, $request->user());

        return redirect()->route('account-transfers.index')->with('status', __('تم التحويل :number بمبلغ :amount.', ['number' => $t->number, 'amount' => number_format((float) $t->amount, 2)]))->with('print', $t->id);
    }

    public function cancel(Request $request, AccountTransfer $transfer, AccountTransferService $service): RedirectResponse
    {
        abort_unless($request->user()->can('manage-cash') && $transfer->establishment_id === $request->user()->establishment_id, 403);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => __('اكتب سبب الإلغاء.')]);
        $service->cancel($transfer, $request->user(), $data['reason']);

        return back()->with('status', __('تم إلغاء السند :number وعكس الحركات.', ['number' => $transfer->number]));
    }

    public function voucher(Request $request, AccountTransfer $transfer): View
    {
        abort_unless($request->user()->can('manage-cash') && $transfer->establishment_id === $request->user()->establishment_id, 403);

        return view('account-transfer-voucher', ['t' => $transfer->load('from.branch', 'to.branch', 'user', 'canceller'), 'est' => $request->user()->establishment]);
    }

    /** الحسابات المتاحة: المالك كلها، والباقي حسابات فروعه وحسابات المنشأة العامة */
    private function accounts(Request $request)
    {
        $u = $request->user();

        return FinancialAccount::with('branch')->where('establishment_id', $u->establishment_id)
            ->when(! $u->isOwner(), fn ($q) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhereIn('branch_id', $u->branchIds())))
            ->orderBy('type')->orderBy('name')->get();
    }
}
