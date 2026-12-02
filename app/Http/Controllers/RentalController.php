<?php

namespace App\Http\Controllers;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Party;
use App\Models\PaymentTerminal;
use App\Models\RentalContract;
use App\Models\RentalContractLine;
use App\Models\RentalItem;
use App\Models\RentalUnit;
use App\Models\User;
use App\Services\Rentals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** إيجار المعدات (إضافة rental): العقود، والمعدات وقطعها، وتقويم التوفر، وطباعة العقد */
class RentalController extends Controller
{
    public function __construct(private readonly Rentals $rentals) {}

    private function guard(Request $request): User
    {
        $u = $request->user();
        abort_unless($u->can('sell'), 403);

        return $u;
    }

    /** إدارة المعدات وأسعارها: المخزون أو الإعدادات */
    private function manager(Request $request): User
    {
        $u = $request->user();
        abort_unless($u->can('stock') || $u->can('settings'), 403);

        return $u;
    }

    private function own(Request $request, RentalContract $contract): User
    {
        $u = $this->guard($request);
        abort_unless($contract->establishment_id === $u->establishment_id && $u->branchIds()->contains($contract->branch_id), 404);

        return $u;
    }

    private function scoped(User $u)
    {
        return RentalContract::where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds());
    }

    public function index(Request $request): View
    {
        $u = $this->guard($request);
        $state = (string) $request->query('state', 'open');
        $q = trim((string) $request->query('q'));
        $counts = collect(array_keys(RentalContract::STATUSES))->mapWithKeys(fn ($s) => [$s => $this->scoped($u)->state($s)->count()]);
        // الفلاتر: الفترة على تاريخ الإصدار أو بداية الإيجار (بتوقيت العرض)، والفرع، والتسليم، والترتيب
        $tz = config('app.display_timezone');
        $by = $request->query('by') === 'starts' ? 'starts_at' : 'created_at';
        $day = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? \Carbon\Carbon::parse($v, $tz) : null;
        $from = $day($request->query('from'));
        $to = $day($request->query('to'));
        $branch = $request->integer('branch') ?: null;
        $fulfilment = isset(RentalContract::FULFILMENT[$request->query('fulfilment')]) ? $request->query('fulfilment') : null;
        $sort = in_array($request->query('sort'), ['newest', 'oldest', 'return'], true) ? $request->query('sort') : 'urgent';

        return view('rentals.index', [
            'state' => $state,
            'counts' => $counts,
            'held' => round((float) $this->scoped($u)->whereIn('status', RentalContract::HOLDING)->sum(DB::raw('security_paid - security_applied - security_refunded')), 2),
            'contracts' => $this->scoped($u)->with('party:id,public_id,name,phone', 'lines.item:id,name,name_en', 'lines.unit:id,serial')
                ->when($state === 'open', fn ($x) => $x->whereIn('status', RentalContract::HOLDING))
                ->when(isset(RentalContract::STATUSES[$state]), fn ($x) => $x->state($state))
                ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('number', 'like', "%{$q}%")
                    ->orWhereHas('party', fn ($p) => $p->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%"))
                    ->orWhereHas('lines.unit', fn ($p) => $p->where('serial', 'like', "%{$q}%"))))
                ->when($from, fn ($x) => $x->where($by, '>=', $from->copy()->startOfDay()->timezone(config('app.timezone'))))
                ->when($to, fn ($x) => $x->where($by, '<', $to->copy()->addDay()->startOfDay()->timezone(config('app.timezone'))))
                ->when($branch, fn ($x) => $x->where('branch_id', $branch))
                ->when($fulfilment, fn ($x) => $x->where('fulfilment', $fulfilment))
                ->when($sort === 'urgent', fn ($x) => $x->orderByRaw("CASE WHEN status = 'active' AND ends_at < ? THEN 0 WHEN status = 'reserved' THEN 1 WHEN status = 'active' THEN 2 ELSE 3 END", [now()])->orderBy('starts_at'))
                ->when($sort === 'newest', fn ($x) => $x->latest('created_at')->latest('id'))
                ->when($sort === 'oldest', fn ($x) => $x->oldest('created_at')->oldest('id'))
                ->when($sort === 'return', fn ($x) => $x->orderBy('ends_at'))
                ->paginate(25)->withQueryString(),
            'filters' => ['by' => $by === 'starts_at' ? 'starts' : 'issued', 'from' => $from?->toDateString(), 'to' => $to?->toDateString(), 'branch' => $branch, 'fulfilment' => $fulfilment, 'sort' => $sort],
        ] + $this->formData($u) + $this->payOptions($u));
    }

    public function store(Request $request): RedirectResponse
    {
        $u = $this->guard($request);
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'party_id' => ['required', 'integer'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date'],
            'fulfilment' => ['required', Rule::in(array_keys(RentalContract::FULFILMENT))],
            'delivery_address' => ['nullable', 'string', 'max:500'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'security_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.item_id' => ['nullable', 'integer'],
            'lines.*.unit_id' => ['nullable', 'integer'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'lines.*.period' => ['nullable', Rule::in(['auto', ...array_keys(RentalItem::PERIODS)])],
            'down_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ] + ((float) $request->input('down_amount') > 0 ? $this->payRules() : [])); // بلا عربون لا تلزم حقول الدفع (تُخفى وتُعطَّل في النافذة)
        if ((float) ($data['down_amount'] ?? 0) > 0) {
            $data['down_payment'] = ['amount' => $data['down_amount']] + collect($data)->only(['cash_register_id', 'method', 'payment_terminal_id', 'financial_account_id', 'reference'])->all();
        }
        $contract = $this->rentals->create($data, $u);

        return redirect()->route('rentals.show', $contract)->with('status', __('حُجز العقد :number.', ['number' => $contract->number]));
    }

    public function show(Request $request, RentalContract $contract): View
    {
        $u = $this->own($request, $contract);
        $contract->load('party', 'branch', 'user:id,name', 'invoice:id,public_id,number,total', 'deposit:id,public_id,number,amount', 'lines.item', 'lines.unit', 'establishment');

        return view('rentals.show', [
            'c' => $contract,
            'late' => $contract->status === 'active' ? Rentals::lateFees($contract, now()) : [],
            'settings' => Rentals::settings($contract->establishment),
        ] + $this->payOptions($u));
    }

    public function pickup(Request $request, RentalContract $contract): RedirectResponse
    {
        $u = $this->own($request, $contract);
        $due = (float) $contract->security_amount - (float) $contract->security_paid;
        $data = $request->validate(['amount' => [$due > 0.004 ? 'required' : 'nullable', 'numeric', 'min:0']] + ($due > 0.004 ? $this->payRules() : []));
        $this->rentals->pickup($contract, $data, $u);

        return back()->with('status', __('سُلّمت المعدات وصار العقد مؤجَّرًا.'));
    }

    public function extend(Request $request, RentalContract $contract): RedirectResponse
    {
        $u = $this->own($request, $contract);
        $data = $request->validate(['ends_at' => ['required', 'date']]);
        $this->rentals->extend($contract, $data['ends_at'], $u);

        return back()->with('status', __('مُدّد العقد حتى :date.', ['date' => $contract->fresh()->ends_at->timezone(Rentals::tz())->format('Y-m-d H:i')]));
    }

    public function return(Request $request, RentalContract $contract): RedirectResponse
    {
        $u = $this->own($request, $contract);
        $data = $request->validate([
            'lines' => ['nullable', 'array'],
            'lines.*.condition' => ['nullable', Rule::in(array_keys(RentalContractLine::CONDITIONS))],
            'lines.*.missing_qty' => ['nullable', 'integer', 'min:0'],
            'lines.*.damage_fee' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'lines.*.note' => ['nullable', 'string', 'max:255'],
            'return_notes' => ['nullable', 'string', 'max:2000'],
            'use_security' => ['nullable', 'boolean'],
            'refund_method' => ['nullable', Rule::in(['cash', 'transfer'])],
            'amount' => ['nullable', 'numeric', 'min:0'],
        ] + $this->payRules(false));
        $pay = collect($data)->only(['method', 'payment_terminal_id', 'financial_account_id', 'reference'])->all();
        $data['payments'] = (float) ($data['amount'] ?? 0) > 0 ? [['amount' => $data['amount']] + $pay] : [];
        $data['refund'] = ['method' => $data['refund_method'] ?? 'cash'] + (($data['refund_method'] ?? '') === 'transfer' ? collect($data)->only(['financial_account_id', 'reference'])->all() : []);
        $data['use_security'] = $request->boolean('use_security');
        $invoice = $this->rentals->return($contract, $data, $u);

        $msg = __('أُرجعت المعدات وصدرت الفاتورة :number.', ['number' => $invoice->number]);

        return $request->filled('pos') // من نقطة التأجير: يبقى على الصندوق مع العقد المُرجَع
            ? redirect()->route('rentals.pos', ['register' => $request->integer('pos'), 'q' => $contract->number])->with('status', $msg)->with('rental_print', route('invoices.print', $invoice))
            : redirect()->route('rentals.show', $contract)->with('status', $msg);
    }

    public function cancel(Request $request, RentalContract $contract): RedirectResponse
    {
        $this->own($request, $contract);
        $this->rentals->cancel($contract);

        return back()->with('status', $contract->down_payment > 0
            ? __('أُلغي الحجز، والعربون باقٍ رصيدًا للعميل في «العربون والدفعات المقدمة».') : __('أُلغي الحجز.'));
    }

    public function print(Request $request, RentalContract $contract): View
    {
        $this->own($request, $contract);
        $contract->load('party', 'branch', 'lines.item', 'lines.unit', 'invoice:id,number', 'establishment');

        return view('rentals.print', ['c' => $contract, 'est' => $contract->establishment, 'terms' => Rentals::settings($contract->establishment)['terms']]);
    }

    // ───────────────────────── نقطة التأجير (TAS-2881) ─────────────────────────

    /**
     * نقطة التأجير: تبدأ باختيار صندوق (المغلق يُفتح بجرد الدرج كما في نقطة البيع)، ثم شاشة المعدات وسلة العقد.
     * ?q=<رقم العقد> يفتح عقدًا قائمًا للتسليم أو التمديد أو الإرجاع على الصندوق نفسه.
     */
    public function pos(Request $request): View|RedirectResponse
    {
        $u = $this->guard($request);
        $registers = CashRegister::with('branch', 'location', 'openSession')->forUser($u)->where('is_active', true)->get();
        if (! $request->filled('register')) {
            $registers->load('openSession.opener:id,public_id,name', 'locker:id,public_id,name');

            return view('pos-registers', [
                'registers' => $registers->sortBy([fn ($a, $b) => $a->branch->name <=> $b->branch->name, fn ($a, $b) => $a->name <=> $b->name])->groupBy('branch_id'),
                'denominations' => \App\Services\RegisterSessionService::DENOMINATIONS,
                'openId' => $request->integer('open') ?: null,
                'enter' => 'rentals.pos',
            ]);
        }
        $register = $registers->firstWhere('id', $request->integer('register'));
        abort_unless($register, 404);
        if (! $register->openSession) {
            return redirect()->route('rentals.pos', ['open' => $register->id]);
        }
        $q = trim((string) $request->query('q'));
        $found = collect();
        $contract = null;
        if ($q !== '') {
            $base = $this->scoped($u)->where('branch_id', $register->branch_id)->with('party:id,public_id,name,phone');
            $contract = (clone $base)->where('number', $q)->first();
            $found = $contract ? collect() : (clone $base)->where(fn ($w) => $w->where('number', 'like', "%{$q}%")
                ->orWhereHas('party', fn ($p) => $p->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")))
                ->whereIn('status', RentalContract::HOLDING)->latest('id')->limit(8)->get();
            if (! $contract && $found->count() === 1) {
                $contract = $found->first();
            }
        }
        $contract?->load('party', 'branch', 'deposit:id,public_id,number,amount', 'lines.item', 'lines.unit', 'establishment');
        $items = RentalItem::where('establishment_id', $u->establishment_id)->where('is_active', true)->with(['units' => fn ($x) => $x->where('status', 'available')->orderBy('serial')])
            ->orderBy('category')->orderBy('name')->get();

        return view('rentals.pos', [
            'register' => $register,
            'q' => $q,
            'found' => $found,
            'c' => $contract,
            'late' => $contract?->status === 'active' ? Rentals::lateFees($contract, now()) : [],
            'done' => $request->filled('done') ? $this->scoped($u)->where('public_id', (string) $request->query('done'))->first() : null,
            'items' => $items->map(fn (RentalItem $i) => [
                'id' => $i->id, 'name' => $i->displayName(), 'cat' => $i->category ?: '', 'rates' => $i->rates(), 'deposit' => (float) $i->deposit,
                'serial' => $i->isSerial(), 'fleet' => $i->fleet(), 'units' => $i->units->map(fn ($x) => ['id' => $x->id, 'serial' => $x->serial])->values(),
            ])->values(),
            'parties' => Party::where('establishment_id', $u->establishment_id)->where('is_customer', true)->orderBy('name')->get(['id', 'public_id', 'name', 'phone']),
            'terminals' => PaymentTerminal::where('branch_id', $register->branch_id)->where('is_active', true)->orderBy('name')->get(),
            'accounts' => FinancialAccount::where('establishment_id', $u->establishment_id)->where('is_active', true)->whereIn('type', FinancialAccount::TRANSFER_TYPES)->orderBy('name')->get(),
            'registers' => collect([$register]),
        ]);
    }

    /** المتاح والسعر لكل المعدات في فترة واحدة (شبكة نقطة التأجير) */
    public function availability(Request $request): JsonResponse
    {
        $u = $this->guard($request);
        $d = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date']]);
        $from = Rentals::at($d['from']);
        $to = Rentals::at($d['to']);
        if ($to->lte($from)) {
            return response()->json(['error' => __('موعد الإرجاع بعد بداية الإيجار.')], 422);
        }
        $out = [];
        foreach (RentalItem::where('establishment_id', $u->establishment_id)->where('is_active', true)->get() as $item) {
            $av = Rentals::available($item, $from, $to);
            try {
                $q = Rentals::quote($item, $from, $to);
            } catch (ValidationException) {
                $q = null;
            }
            $out[$item->id] = ['available' => $av['count'], 'units' => $av['units']->pluck('id')->values(), 'amount' => $q['amount'] ?? null, 'breakdown' => $q['breakdown'] ?? null];
        }

        return response()->json(['hours' => Rentals::hours($from, $to), 'items' => $out]);
    }

    /** «تحصيل» في نقطة التأجير: يُحجز العقد بالعربون، ويُسلَّم في الحال بتحصيل التأمين إن اختار الموظف ذلك */
    public function posCheckout(Request $request, CashRegister $register): RedirectResponse
    {
        $u = $this->guard($request);
        abort_unless($u->canUseRegister($register) && $u->branchIds()->contains($register->branch_id), 403);
        $pay = ['method' => ['required', Rule::in(array_keys(CashMovement::METHODS))],
            'payment_terminal_id' => ['nullable', 'required_if:method,card', 'integer'],
            'financial_account_id' => ['nullable', 'required_if:method,transfer', 'integer'],
            'reference' => ['nullable', 'string', 'max:100', 'required_if:method,transfer']];
        $data = $request->validate([
            'party_id' => ['required', 'integer'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date'],
            'fulfilment' => ['required', Rule::in(array_keys(RentalContract::FULFILMENT))],
            'delivery_address' => ['nullable', 'string', 'max:500'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'security_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.unit_id' => ['nullable', 'integer'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'lines.*.period' => ['nullable', Rule::in(['auto', ...array_keys(RentalItem::PERIODS)])],
            'down_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'pickup_now' => ['nullable', 'boolean'],
        ] + ((float) $request->input('down_amount') > 0 || $request->boolean('pickup_now') ? $pay : []));
        $payment = ['cash_register_id' => $register->id] + collect($data)->only(['method', 'payment_terminal_id', 'financial_account_id', 'reference'])->all();
        $data['branch_id'] = $register->branch_id;
        if ((float) ($data['down_amount'] ?? 0) > 0) {
            $data['down_payment'] = ['amount' => $data['down_amount']] + $payment;
        }
        $contract = DB::transaction(function () use ($data, $u, $payment, $request) {
            $contract = $this->rentals->create($data, $u);
            if ($request->boolean('pickup_now')) {
                $this->rentals->pickup($contract, $payment, $u); // التأمين كاملًا بالطريقة نفسها
            }

            return $contract->fresh();
        });

        return redirect()->route('rentals.pos', ['register' => $register->id, 'done' => $contract->public_id])
            ->with('status', $contract->status === 'active' ? __('صدر العقد :number وسُلّمت المعدات.', ['number' => $contract->number]) : __('حُجز العقد :number.', ['number' => $contract->number]))
            ->with('rental_print', route('rentals.print', $contract));
    }

    /** السعر والمتاح لسطر في نافذة العقد */
    public function quote(Request $request): JsonResponse
    {
        $u = $this->guard($request);
        $d = $request->validate(['item' => ['required', 'integer'], 'from' => ['required', 'date'], 'to' => ['required', 'date'],
            'period' => ['nullable', Rule::in(['auto', ...array_keys(RentalItem::PERIODS)])], 'except' => ['nullable', 'string']]);
        $item = RentalItem::where('establishment_id', $u->establishment_id)->findOrFail($d['item']);
        $from = Rentals::at($d['from']);
        $to = Rentals::at($d['to']);
        if ($to->lte($from)) {
            return response()->json(['error' => __('موعد الإرجاع بعد بداية الإيجار.')], 422);
        }
        $except = ! empty($d['except']) ? $this->scoped($u)->where('public_id', $d['except'])->value('id') : null;
        try {
            $q = Rentals::quote($item, $from, $to, $d['period'] ?? 'auto');
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first()], 422);
        }
        $av = Rentals::available($item, $from, $to, $except);

        return response()->json(['amount' => $q['amount'], 'breakdown' => $q['breakdown'], 'deposit' => (float) $item->deposit, 'available' => $av['count'],
            'units' => $av['units']->map(fn ($x) => ['id' => $x->id, 'serial' => $x->serial])->values()]);
    }

    /** تقويم التوفر: صف لكل قطعة (أو صنف كمية) وعمود لكل يوم، والعقود أشرطة بحالتها */
    public function calendar(Request $request): View
    {
        $u = $this->guard($request);
        $tz = Rentals::tz();
        $days = in_array((int) $request->query('days'), [7, 14, 30], true) ? (int) $request->query('days') : 14;
        $from = rescue(fn () => Carbon::parse((string) $request->query('from', ''), $tz), null, false) ?? now($tz);
        $from = $from->copy()->startOfDay();
        $to = $from->copy()->addDays($days);
        $items = RentalItem::where('establishment_id', $u->establishment_id)->where('is_active', true)->with('units')->orderBy('category')->orderBy('name')->get();
        $lines = RentalContractLine::whereIn('rental_item_id', $items->pluck('id'))
            ->whereHas('contract', fn ($c) => $c->whereIn('branch_id', $u->branchIds())->whereIn('status', ['reserved', 'active', 'returned'])
                ->where('starts_at', '<', $to->copy()->timezone(config('app.timezone')))->where(fn ($q) => $q->where('ends_at', '>', $from->copy()->timezone(config('app.timezone')))->orWhere('status', 'active')))
            ->with('contract:id,public_id,number,status,starts_at,ends_at,returned_at,party_id', 'contract.party:id,name')->get();

        return view('rentals.calendar', compact('items', 'lines', 'from', 'to', 'days'));
    }

    // ───────────────────────── المعدات ─────────────────────────

    public function items(Request $request): View
    {
        $u = $this->manager($request);
        $now = now();
        $out = RentalContractLine::whereHas('contract', fn ($c) => $c->where('establishment_id', $u->establishment_id)->where('status', 'active'))
            ->selectRaw('rental_item_id, SUM(quantity) q')->groupBy('rental_item_id')->pluck('q', 'rental_item_id');

        return view('rentals.items', [
            'items' => RentalItem::where('establishment_id', $u->establishment_id)->with('units')->orderByDesc('is_active')->orderBy('category')->orderBy('name')->get(),
            'out' => $out,
            'settings' => Rentals::settings($u->establishment),
        ]);
    }

    public function itemStore(Request $request): RedirectResponse
    {
        $u = $this->manager($request);
        $item = DB::transaction(function () use ($request, $u) {
            [$data, $serials] = $this->itemData($request, null);
            $item = RentalItem::create($data + ['establishment_id' => $u->establishment_id]);
            $this->syncUnits($item, $serials);
            $this->rentals->productFor($item);

            return $item;
        });

        return back()->with('status', __('أُضيفت المعدة «:name».', ['name' => $item->name]));
    }

    public function itemUpdate(Request $request, RentalItem $item): RedirectResponse
    {
        $u = $this->manager($request);
        abort_unless($item->establishment_id === $u->establishment_id, 404);
        DB::transaction(function () use ($request, $item) {
            [$data, $serials] = $this->itemData($request, $item);
            $item->update($data);
            $this->syncUnits($item, $serials, (array) $request->input('unit_status', []));
            $this->rentals->productFor($item);
        });

        return back()->with('status', __('حُفظت المعدة «:name».', ['name' => $item->name]));
    }

    public function settings(Request $request): RedirectResponse
    {
        $u = $this->manager($request);
        $d = $request->validate(['grace_hours' => ['required', 'numeric', 'min:0', 'max:72'], 'late_multiplier' => ['required', 'numeric', 'min:0', 'max:10'], 'terms' => ['nullable', 'string', 'max:5000']]);
        $est = $u->establishment;
        $terms = collect(preg_split('/\r?\n/', (string) ($d['terms'] ?? '')))->map(fn ($t) => trim($t))->filter()->values()->take(30)->all();
        $est->settings = array_merge($est->settings ?? [], ['rental' => ['grace_hours' => (float) $d['grace_hours'], 'late_multiplier' => (float) $d['late_multiplier'], 'terms' => $terms ?: null]]);
        $est->save();

        return back()->with('status', __('حُفظت إعدادات الإيجار.'));
    }

    /** @return array{0: array, 1: ?list<string>} */
    private function itemData(Request $request, ?RentalItem $item): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'name_en' => ['nullable', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:80'],
            'tracking' => ['required', Rule::in(array_keys(RentalItem::TRACKING))],
            'quantity' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'serials' => ['nullable', 'string', 'max:20000'],
            'rate_hour' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'rate_day' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'rate_week' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'rate_month' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'deposit' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'replacement_value' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        if (! collect(array_keys(RentalItem::PERIODS))->contains(fn ($p) => (float) ($d['rate_'.$p] ?? 0) > 0)) {
            throw ValidationException::withMessages(['rate_day' => __('اكتب سعرًا واحدًا على الأقل (ساعة أو يوم أو أسبوع أو شهر).')]);
        }
        $serials = null;
        if ($d['tracking'] === 'serial') {
            $serials = collect(preg_split('/[\r\n,،]+/u', (string) ($d['serials'] ?? '')))->map(fn ($s) => mb_substr(trim($s), 0, 80))->filter()->unique()->values()->all();
            if (! $serials) {
                throw ValidationException::withMessages(['serials' => __('اكتب الأرقام التسلسلية للقطع (رقم في كل سطر).')]);
            }
        }
        $data = collect($d)->except(['serials'])->all();
        foreach (['rate_hour', 'rate_day', 'rate_week', 'rate_month', 'replacement_value'] as $k) {
            $data[$k] = isset($d[$k]) && (float) $d[$k] > 0 ? round((float) $d[$k], 2) : null;
        }
        $data['deposit'] = round((float) ($d['deposit'] ?? 0), 2);
        $data['quantity'] = $serials !== null ? count($serials) : (int) ($d['quantity'] ?? 1);
        $data['is_active'] = $request->boolean('is_active', $item?->is_active ?? true);

        return [$data, $serials];
    }

    /** القطع التسلسلية: تُضاف الجديدة، والمحذوفة من القائمة تُحذف إن لم تُستخدم في عقد وإلا تخرج من الخدمة */
    private function syncUnits(RentalItem $item, ?array $serials, array $statuses = []): void
    {
        if ($serials === null) {
            return;
        }
        $existing = $item->units()->get()->keyBy('serial');
        foreach ($serials as $s) {
            $unit = $existing[$s] ?? $item->units()->create(['serial' => $s]);
            $st = $statuses[$unit->id] ?? null;
            if (isset(RentalUnit::STATUSES[$st]) && $unit->status !== $st) {
                $unit->update(['status' => $st]);
            } elseif (isset($existing[$s]) && $unit->status === 'retired' && $st === null) {
                $unit->update(['status' => 'available']); // أُعيد إلى القائمة
            }
        }
        foreach ($existing->except($serials) as $gone) {
            RentalContractLine::where('rental_unit_id', $gone->id)->exists() ? $gone->update(['status' => 'retired']) : $gone->delete();
        }
    }

    private function formData(User $u): array
    {
        return [
            'branches' => $u->establishment->branches()->whereIn('id', $u->branchIds())->orderBy('id')->get(['id', 'public_id', 'name']),
            'parties' => Party::where('establishment_id', $u->establishment_id)->where('is_customer', true)->orderBy('name')->get(['id', 'public_id', 'name', 'phone']),
            'rentalItems' => RentalItem::where('establishment_id', $u->establishment_id)->where('is_active', true)->orderBy('category')->orderBy('name')->get(),
        ];
    }

    private function payOptions(User $u): array
    {
        return [
            'registers' => CashRegister::with('branch', 'openSession')->forUser($u)->where('is_active', true)->get(),
            'terminals' => PaymentTerminal::whereIn('branch_id', $u->branchIds())->where('is_active', true)->orderBy('name')->get(),
            'accounts' => FinancialAccount::where('establishment_id', $u->establishment_id)->where('is_active', true)->whereIn('type', FinancialAccount::TRANSFER_TYPES)->orderBy('name')->get(),
        ];
    }

    private function payRules(bool $required = true): array
    {
        return [
            'cash_register_id' => ['required', 'integer'],
            'method' => [$required ? 'required' : 'nullable', Rule::in(array_keys(CashMovement::METHODS))],
            'payment_terminal_id' => ['nullable', 'required_if:method,card', 'integer'],
            'financial_account_id' => ['nullable', 'required_if:method,transfer', 'integer'],
            'reference' => ['nullable', 'string', 'max:100', 'required_if:method,transfer'],
        ];
    }
}
