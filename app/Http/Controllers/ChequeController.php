<?php

namespace App\Http\Controllers;

use App\Models\Cheque;
use App\Models\ChequeBook;
use App\Models\FinancialAccount;
use App\Services\ChequeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** الشيكات المستلمة والصادرة: المتابعة حسب الاستحقاق، التحصيل في البنك، الارتداد */
class ChequeController extends Controller
{
    public function index(Request $request): View
    {
        $u = $request->user();
        abort_unless($u->can('manage-cash') || $u->can('reports'), 403);
        $dir = $request->query('dir') === 'out' ? 'out' : 'in';
        $status = array_key_exists((string) $request->query('status'), Cheque::STATUSES) || $request->query('status') === 'all' ? $request->query('status') : 'pending';
        $tz = config('app.display_timezone');
        $today = now($tz)->toDateString();
        $base = Cheque::where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds());
        $q = trim((string) $request->query('q'));

        $list = (clone $base)->where('direction', $dir)
            ->when($status !== 'all', fn ($w) => $w->where('status', $status))
            ->when($request->query('due') === 'overdue', fn ($w) => $w->whereDate('due_date', '<=', $today))
            ->when($request->query('due') === 'week', fn ($w) => $w->whereDate('due_date', '>=', $today)->whereDate('due_date', '<=', now($tz)->addDays(7)->toDateString()))
            ->when($request->query('holder') === 'collector', fn ($w) => $w->withCollector())
            ->when($request->filled('holder_id'), fn ($w) => $w->where('holder_id', (int) $request->query('holder_id')))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('number', 'like', "%$q%")->orWhere('bank_name', 'like', "%$q%")
                ->orWhereHas('party', fn ($p) => $p->where('name', 'like', "%$q%")->orWhere('phone', 'like', "%$q%"))))
            ->with('party:id,public_id,name,phone', 'voucher:id,public_id,voucher_number,created_at,cash_register_id', 'bankAccount:id,name', 'branch:id,public_id,code', 'transfer:id,public_id,number', 'holder:id,public_id,name', 'receivedBy:id,public_id,name', 'representedFrom:id,public_id,number,cash_movement_id', 'representation:id,public_id,represented_from_id,status')
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 ELSE 1 END")->orderBy($status === 'pending' ? 'due_date' : 'updated_at', $status === 'pending' ? 'asc' : 'desc')
            ->paginate(25)->withQueryString();

        $pending = (clone $base)->where('status', 'pending');
        $stat = fn ($d, $w = null) => (object) ['count' => ($x = (clone $pending)->where('direction', $d)->when($w, $w))->count(), 'sum' => round((float) $x->sum('amount'), 2)];

        return view('cheques.index', [
            'list' => $list, 'dir' => $dir, 'status' => $status,
            'summary' => [
                'in' => $stat('in'), 'out' => $stat('out'),
                'in_due' => $stat('in', fn ($w) => $w->whereDate('due_date', '<=', now($tz)->addDays(7)->toDateString())),
                'out_due' => $stat('out', fn ($w) => $w->whereDate('due_date', '<=', now($tz)->addDays(7)->toDateString())),
                'held' => (object) ['count' => ($h = (clone $pending)->where('direction', 'in')->withCollector())->count(), 'sum' => round((float) $h->sum('amount'), 2)],
                'bounced' => (clone $base)->where('status', 'bounced')->where('bounced_at', '>=', now($tz)->startOfMonth()->tz(config('app.timezone')))->count(),
            ],
            // المحصّلين اللي معهم أوراق (فلتر + الاستلام الجماعي)
            'holders' => (clone $base)->where('direction', 'in')->where('status', 'pending')->withCollector()->with('holder:id,public_id,name')->get(['id', 'holder_id', 'amount'])
                ->groupBy('holder_id')->map(fn ($g) => (object) ['user' => $g->first()->holder, 'count' => $g->count(), 'sum' => round((float) $g->sum('amount'), 2)])->values(),
            'books' => ChequeBook::with('account:id,name')->where('establishment_id', $u->establishment_id)->orderByDesc('is_active')->latest('id')->get(),
            'banks' => FinancialAccount::where('establishment_id', $u->establishment_id)->where('is_active', true)->whereIn('type', FinancialAccount::TRANSFER_TYPES)->orderBy('name')->get(['id', 'name', 'balance', 'type']),
            'holding' => collect(['in', 'out'])->mapWithKeys(fn ($d) => [$d => FinancialAccount::where('establishment_id', $u->establishment_id)->where('type', $d === 'in' ? 'cheque_in' : 'cheque_out')->value('balance')]),
        ]);
    }

    public function collect(Request $request, Cheque $cheque, ChequeService $cheques): RedirectResponse
    {
        $u = $this->authorizeAction($request, $cheque);
        $data = $request->validate([
            'bank_account_id' => ['required', 'integer'],
            'settled_on' => ['required', 'date', 'before_or_equal:today'],
        ], ['bank_account_id.required' => __('اختر الحساب البنكي.'), 'settled_on.before_or_equal' => __('لا يمكن أن يكون تاريخ التحصيل في المستقبل.')]);
        $cheques->collect($cheque, (int) $data['bank_account_id'], $data['settled_on'], $u);

        return back()->with('status', __($cheque->direction === 'in' ? 'تم تحصيل الشيك :number بمبلغ :amount.' : 'تم تسجيل صرف الشيك :number بمبلغ :amount.', ['number' => $cheque->number, 'amount' => number_format((float) $cheque->amount, 2)]));
    }

    /** استلام أوراق الشيكات من المحصّل في المكتب (المحددة، أو كل اللي مع محصّل معيّن) */
    public function receive(Request $request, ChequeService $cheques): RedirectResponse
    {
        $u = $request->user();
        abort_unless($u->can('manage-cash'), 403);
        $data = $request->validate(['ids' => ['nullable', 'array'], 'ids.*' => ['integer'], 'holder_id' => ['nullable', 'integer']]);
        abort_if(empty($data['ids']) && empty($data['holder_id']), 422);
        $list = Cheque::where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds())->where('direction', 'in')
            ->when(! empty($data['ids']), fn ($w) => $w->whereIn('id', $data['ids']))
            ->when(! empty($data['holder_id']), fn ($w) => $w->where('holder_id', $data['holder_id'])->withCollector()->where('status', 'pending'))
            ->get();
        if ($list->isEmpty()) {
            return back()->withErrors(['cheque' => __('لا توجد شيكات لدى المحصّل للاستلام.')]);
        }
        $n = $cheques->receive($list, $u);

        return back()->with('status', __($n === 1 ? 'تم استلام :count شيك في المكتب بمبلغ :amount — جاهزة للإيداع.' : 'تم استلام :count شيكات في المكتب بمبلغ :amount — جاهزة للإيداع.', ['count' => $n, 'amount' => number_format((float) $list->sum('amount'), 2)]));
    }

    public function represent(Request $request, Cheque $cheque, ChequeService $cheques): RedirectResponse
    {
        $u = $this->authorizeAction($request, $cheque);
        $data = $request->validate(['due_date' => ['required', 'date', 'after:2000-01-01', 'before:+5 years']], ['due_date.required' => __('حدد تاريخ الاستحقاق الجديد.')]);
        $new = $cheques->represent($cheque, $data['due_date'], $u);

        return redirect()->route('cheques.index', ['dir' => 'in'])->with('status', __('أُعيد تقديم الشيك :number بسند :voucher وعاد تحت التحصيل.', ['number' => $cheque->number, 'voucher' => $new->voucher->voucher_number]));
    }

    /** دفتر شيكات جديد لحساب بنكي */
    public function storeBook(Request $request): RedirectResponse
    {
        $u = $request->user();
        abort_unless($u->can('manage-cash'), 403);
        $data = $request->validate([
            'financial_account_id' => ['required', 'integer', Rule::exists('financial_accounts', 'id')->where('establishment_id', $u->establishment_id)->where('type', 'bank')],
            'first_number' => ['required', 'regex:/^\d{1,12}$/', 'not_regex:/^0+$/'],
            'leaves' => ['required', 'integer', 'min:1', 'max:500'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], ['financial_account_id.required' => __('اختر الحساب البنكي.'), 'first_number.required' => __('اكتب رقم أول ورقة.'), 'first_number.regex' => __('رقم الورقة أرقام فقط.'), 'first_number.not_regex' => __('رقم الورقة أرقام فقط.')]);
        $first = (int) $data['first_number'];
        $last = $first + (int) $data['leaves'] - 1;
        $overlap = ChequeBook::where('financial_account_id', $data['financial_account_id'])->where('first_number', '<=', $last)->where('last_number', '>=', $first)->exists();
        if ($overlap) {
            return back()->withErrors(['first_number' => __('أرقام الدفتر تتداخل مع دفتر مسجل لنفس الحساب.')])->withInput();
        }
        ChequeBook::create(['establishment_id' => $u->establishment_id, 'financial_account_id' => $data['financial_account_id'], 'first_number' => $first, 'last_number' => $last,
            'next_number' => $first, 'digits' => max(6, strlen((string) $request->input('first_number'))), 'notes' => $data['notes'] ?? null, 'created_by' => $u->id]);

        return back()->with('status', __('تم تسجيل دفتر شيكات بـ:count ورقة.', ['count' => $data['leaves']]));
    }

    public function toggleBook(Request $request, ChequeBook $book): RedirectResponse
    {
        $u = $request->user();
        abort_unless($u->can('manage-cash') && $book->establishment_id === $u->establishment_id, 404);
        abort_if(! $book->is_active && $book->remaining() < 1, 422);
        $book->update(['is_active' => ! $book->is_active]);

        return back()->with('status', $book->is_active ? __('تم تفعيل الدفتر.') : __('تم إيقاف الدفتر.'));
    }

    /** طباعة الشيك الصادر على ورقة البنك (التاريخ، المستفيد، المبلغ رقمًا وتفقيطًا) */
    public function print(Request $request, Cheque $cheque): View
    {
        $this->authorizeAction($request, $cheque);
        abort_unless($cheque->direction === 'out' && $cheque->status !== 'cancelled', 404);

        return view('cheques.print', ['c' => $cheque->load('party:id,public_id,name', 'voucher:id,public_id,voucher_number')]);
    }

    public function bounce(Request $request, Cheque $cheque, ChequeService $cheques): RedirectResponse
    {
        $u = $this->authorizeAction($request, $cheque);
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']], ['reason.required' => __('اكتب سبب الارتداد.')]);
        $cheques->bounce($cheque, $data['reason'], $u);

        return back()->with('status', __('تم تسجيل ارتداد الشيك :number وأُعيد المبلغ إلى حساب :party.', ['number' => $cheque->number, 'party' => $cheque->party?->name]));
    }

    private function authorizeAction(Request $request, Cheque $cheque)
    {
        $u = $request->user();
        abort_unless($cheque->establishment_id === $u->establishment_id && $u->can('manage-cash') && $u->branchIds()->contains($cheque->branch_id), 404);

        return $u;
    }
}
