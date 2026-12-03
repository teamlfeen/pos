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
use App\Models\RentalRequest;
use App\Models\RentalUnit;
use App\Models\User;
use App\Services\RentalIdentity;
use App\Services\RentalMenu;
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
            'lines.*.period' => ['nullable', 'string', 'max:10', 'regex:/^(auto|hour|day|week|month|x\d{1,3})$/'],
            'down_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'identity' => ['nullable', 'array', 'max:30'],
            'identity.*' => ['nullable', 'string', 'max:150'],
            'services' => ['nullable', 'array', 'max:20'],
            'services.*' => ['string', 'max:20'],
            'request_id' => ['nullable', 'integer'],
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
        $contract->load('party', 'branch', 'user:id,name', 'invoice:id,public_id,number,total', 'rentInvoice:id,public_id,number,total', 'deposit:id,public_id,number,amount', 'lines.item', 'lines.unit', 'lines.location', 'establishment');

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
        // أول تسليم يصدر فاتورة الإيجار (طلب حسن #68): المتبقي بعد العربون يُدفع بطريقة التسليم
        $rentLeft = ! $contract->rent_invoice_id && ! $contract->invoice_id ? $this->rentals->rentDue($contract)['left'] : 0.0;
        $data = $request->validate(['amount' => [$due > 0.004 ? 'required' : 'nullable', 'numeric', 'min:0'], 'lines' => ['nullable', 'array'], 'lines.*' => ['integer']]
            + ($due > 0.004 || $rentLeft > 0.004 ? $this->payRules() : []));
        // فاتورة التسليم بلا مبلغ يُحصَّل (المدفوع عند العقد يغطيها): صندوق نقطة التأجير، أو المرسَل، أو أول صندوق مفتوح للمستخدم في فرع العقد
        $data['cash_register_id'] ??= $request->input('cash_register_id') ?: ($request->input('pos') ?: CashRegister::forUser($u)->where('branch_id', $contract->branch_id)
            ->where('is_active', true)->whereHas('openSession')->value('id'));
        $contract = $this->rentals->pickup($contract, $data, $u);
        $left = $contract->lines->whereNull('handed_at')->count();

        return back()->with('status', $left ? __('سُلّمت المعدات المختارة، وبقي :n بانتظار التسليم.', ['n' => $left]) : __('سُلّمت المعدات وصار العقد مؤجَّرًا.'));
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
            'lines.*.return' => ['nullable', 'boolean'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:1'],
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
        $contract->refresh();

        // الإيجار المفوتر مع العقد (TAS-3004) بلا رسوم ولا تمديد: لا فاتورة، ويُرد التأمين فقط. والإرجاع الجزئي يُبقي العقد على الباقي (TAS-3029)
        $left = $contract->status === 'active' ? (int) $contract->lines()->whereNull('returned_at')->sum('quantity') : 0;
        $msg = match (true) {
            $left > 0 && (bool) $invoice => __('أُرجع جزء من المعدات وصدرت الفاتورة :number، ويبقى العقد على :n قطعة.', ['number' => $invoice->number, 'n' => $left]),
            $left > 0 => __('أُرجع جزء من المعدات، ويبقى العقد على :n قطعة.', ['n' => $left]),
            (bool) $invoice => __('أُرجعت المعدات وصدرت الفاتورة :number.', ['number' => $invoice->number]),
            default => __('أُرجعت المعدات ورُدّ التأمين، ولا رسوم إضافية.'),
        };
        if (! $request->filled('pos')) {
            return redirect()->route('rentals.show', $contract)->with('status', $msg);
        }
        $back = redirect()->route('rentals.pos', ['register' => $request->integer('pos'), 'q' => $contract->number])->with('status', $msg);

        return $invoice ? $back->with('rental_print', route('invoices.print', $invoice)) : $back;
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
        $contract->load('party', 'branch', 'lines.item', 'lines.unit', 'invoice:id,number', 'rentInvoice:id,number', 'establishment');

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
        $contract?->load('party', 'branch', 'deposit:id,public_id,number,amount', 'rentInvoice:id,public_id,number,total', 'lines.item', 'lines.unit', 'lines.location', 'establishment');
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
                'id' => $i->id, 'name' => $i->displayName(), 'cat' => $i->category ?: '', 'rates' => $i->rates(), 'pricing' => $i->pricing(), 'deposit' => (float) $i->deposit,
                'serial' => $i->isSerial(), 'fleet' => $i->fleet(), 'units' => $i->units->map(fn ($x) => ['id' => $x->id, 'serial' => $x->serial])->values(),
            ])->values(),
            // مواقع الاستلام الأخرى (TAS-3004): مواقع فروع المستخدم غير موقع الصندوق
            'locations' => \App\Models\Location::with('branch:id,name')->whereIn('branch_id', $u->branchIds())->where('is_active', true)->where('id', '!=', (int) $register->location_id)
                ->orderBy('branch_id')->orderBy('name')->get()->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'branch' => $l->branch?->name])->values(),
            'parties' => Party::where('establishment_id', $u->establishment_id)->where('is_customer', true)->orderBy('name')->get(['id', 'public_id', 'name', 'phone']),
            'terminals' => PaymentTerminal::where('branch_id', $register->branch_id)->where('is_active', true)->orderBy('name')->get(),
            // طرق الدفع كنقطة البيع (طلب حسن #70): التحويل البنكي والمحفظة و«اشترِ الآن وادفع لاحقًا» كل منها بحساباته، بلا حسابات المتجر الآلية
            'accounts' => FinancialAccount::where('establishment_id', $u->establishment_id)->where('is_active', true)->whereIn('type', FinancialAccount::TRANSFER_TYPES)
                ->where(fn ($q) => $q->whereNull('system_key')->orWhereNotIn('system_key', \App\Services\StorePayments::SYSTEM_ACCOUNTS))->orderBy('name')->get(),
            'payPol' => \App\Support\SalesPolicy::for($u->establishment)['pos'],
            'contractPayment' => Rentals::settings($u->establishment)['contract_payment'],
            'registers' => collect([$register]),
            // TAS-3005: حقول هوية المستأجر، وخدمات التجهيز، وطلبات منيو التأجير
            'idFields' => RentalIdentity::visible($u->establishment),
            'services' => array_map(fn ($x) => ['key' => $x['key'], 'name' => Rentals::serviceName($x), 'price' => $x['price']], Rentals::services($u->establishment)),
            'menuOn' => RentalMenu::settings($u->establishment)['on'],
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

    /**
     * «الدفع» في نقطة التأجير (طلب حسن #116): mode=contract (الافتراضي، «إصدار عقد») يصدر العقد وحده، والمدفوع بطريقة أو أكثر عربون
     * يُخصم من فاتورة الإيجار عند التسليم، وما زاد على الإيجار تأمين محتجز. mode=invoice («فاتورة وعقد») يصدر العقد وفاتورة الإيجار
     * معًا بطرق دفع نقطة البيع (والآجل)، وما زاد على الفاتورة تأمين، ويُسلَّم ما يستلمه العميل الآن. reserve وبلا mode كما كانا (TAS-2881).
     */
    public function posCheckout(Request $request, CashRegister $register): RedirectResponse|JsonResponse
    {
        $u = $this->guard($request);
        abort_unless($u->canUseRegister($register) && $u->branchIds()->contains($register->branch_id), 403);
        $invoiceMode = $request->input('mode') === 'invoice';
        $pay = ['method' => ['required', Rule::in(array_keys(CashMovement::METHODS))],
            'payment_terminal_id' => ['nullable', 'required_if:method,card', 'integer'],
            'financial_account_id' => ['nullable', 'required_if:method,transfer', 'integer'],
            'reference' => ['nullable', 'string', 'max:100', 'required_if:method,transfer']];
        $data = $request->validate($this->cartRules() + [
            'mode' => ['nullable', Rule::in(['invoice', 'contract', 'reserve'])],
            'down_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'pickup_now' => ['nullable', 'boolean'],
            'with_security' => ['nullable', 'boolean'], // الواجهة: الدفعات تشمل التأمين، فلا يُحصَّل الناقص منه بطريقة افتراضية
            'payments' => [$invoiceMode ? 'present' : 'nullable', 'array', 'max:6'],
            'payments.*.method' => ['required', Rule::in(['cash', 'card', 'transfer', 'credit'])],
            'payments.*.amount' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'payments.*.tendered' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'payments.*.payment_terminal_id' => ['nullable', 'required_if:payments.*.method,card', 'integer'],
            'payments.*.financial_account_id' => ['nullable', 'required_if:payments.*.method,transfer', 'integer'],
            'payments.*.reference' => ['nullable', 'string', 'max:100', 'required_if:payments.*.method,transfer'],
        ] + (! $invoiceMode && ! $request->filled('payments') && ((float) $request->input('down_amount') > 0 || $request->boolean('pickup_now')) ? $pay : [])
          + ($invoiceMode && $request->boolean('pickup_now') && $request->filled('method') ? $pay : []), [
            'payments.*.reference.required_if' => __('رقم التحويل مطلوب.'),
        ]);
        $payment = ['cash_register_id' => $register->id] + collect($data)->only(['method', 'payment_terminal_id', 'financial_account_id', 'reference'])->all();
        $data['branch_id'] = $register->branch_id;
        $payments = collect($data['payments'] ?? [])->filter(fn ($p) => (float) $p['amount'] > 0.004)->values();
        $this->checkPayments($payments, $register, $u);
        $handNow = $request->boolean('pickup_now') && collect($data['lines'])->contains(fn ($l) => in_array($l['fulfilment'] ?? null, [null, 'now'], true) && empty($l['location_id']));
        if (! $invoiceMode) {
            // «إصدار عقد»: المدفوع عربون ثم تأمين، ولا آجل (العقد بلا فاتورة)
            if ($payments->contains('method', 'credit')) {
                throw ValidationException::withMessages(['payments' => __('الدفع على الحساب مع «فاتورة وعقد» فقط.')]);
            }
            if ($payments->isEmpty() && (float) ($data['down_amount'] ?? 0) > 0) {
                $payments = collect([['amount' => $data['down_amount']] + collect($payment)->except('cash_register_id')->all()]);
            }
            if ($payments->isNotEmpty()) {
                $data['down_payments'] = $payments->all();
                $data['down_register'] = $register->id;
            } elseif (Rentals::settings($u->establishment)['contract_payment'] !== 'optional') {
                throw ValidationException::withMessages(['down_amount' => __('الدفع مطلوب لإصدار العقد: ادفع الإيجار أو عربونًا.')]);
            }
        }
        $strict = $request->boolean('with_security');
        [$contract, $invoice] = DB::transaction(function () use ($data, $u, $payment, $payments, $register, $invoiceMode, $handNow, $strict) {
            $contract = $this->rentals->create($data, $u);
            $invoice = null;
            if ($invoiceMode) {
                // الفاتورة أولًا من الدفعات بترتيبها (والآجل للفاتورة وحدها)، وما زاد عليها تأمين محتجز
                [$rent, $security] = $this->allocate($payments, $this->rentals->rentDue($contract)['total']);
                $invoice = $this->rentals->invoiceRent($contract, $register, $rent, $u, $data['invoice_note'] ?? null);
                if ($security) {
                    $this->rentals->collectSecurity($contract, $register, $security, $u);
                }
            }
            // التسليم الآن: ما يستلمه العميل من فرع الصندوق (والمؤجَّل والتوصيل ومن موقع آخر يُسلَّم من العقد لاحقًا)، مع باقي التأمين
            $now = $contract->lines()->whereNull('fulfilment')->whereNull('location_id')->pluck('id')->all();
            if ($handNow && $now) {
                $this->rentals->pickup($contract->fresh(), $payment + ['lines' => $now, 'method' => $payment['method'] ?? 'cash'] + ($strict ? ['amount' => 0] : []), $u);
            }

            $contract = $contract->fresh();

            return [$contract, $invoice ?? ($contract->rent_invoice_id ? \App\Models\Invoice::find($contract->rent_invoice_id) : null)];
        });
        $msg = match (true) {
            $invoice && $contract->status === 'active' => __('صدرت الفاتورة :invoice والعقد :number، وسُلّمت المعدات.', ['invoice' => $invoice->number, 'number' => $contract->number]),
            (bool) $invoice => __('صدرت الفاتورة :invoice والعقد :number.', ['invoice' => $invoice->number, 'number' => $contract->number]),
            $contract->status === 'active' => __('صدر العقد :number وسُلّمت المعدات.', ['number' => $contract->number]),
            $contract->paidTotal() > 0 => __('صدر العقد :number واستُلم :amount، وتصدر الفاتورة عند التسليم.', ['number' => $contract->number, 'amount' => number_format($contract->paidTotal(), 2)]),
            default => __('صدر العقد :number بدون دفع، وتصدر الفاتورة عند التسليم.', ['number' => $contract->number]),
        };
        if ($request->expectsJson()) {
            return response()->json(['message' => $msg, 'contract' => ['number' => $contract->number, 'status' => $contract->status, 'url' => route('rentals.show', $contract), 'print' => route('rentals.print', $contract)],
                'invoice' => $invoice ? ['number' => $invoice->number, 'total' => (float) $invoice->total, 'url' => route('invoices.show', $invoice), 'print' => route('invoices.print', $invoice)] : null,
                'change' => round($payments->where('method', 'cash')->sum(fn ($p) => max(0, (float) ($p['tendered'] ?? 0) - (float) $p['amount'])), 2)]);
        }

        return redirect()->route('rentals.pos', ['register' => $register->id, 'done' => $contract->public_id])->with('status', $msg)
            ->with('rental_print', route('rentals.print', $contract));
    }

    /** جهاز الشبكة من فرع الصندوق، والحساب من حسابات المنشأة */
    private function checkPayments($payments, CashRegister $register, User $u): void
    {
        foreach ($payments as $i => $p) {
            if ($p['method'] === 'card' && ! PaymentTerminal::where('branch_id', $register->branch_id)->where('is_active', true)->whereKey($p['payment_terminal_id'] ?? 0)->exists()) {
                throw ValidationException::withMessages(["payments.$i.payment_terminal_id" => __('اختر جهاز الشبكة.')]);
            }
            if ($p['method'] === 'transfer' && ! FinancialAccount::where('establishment_id', $u->establishment_id)->where('is_active', true)->whereKey($p['financial_account_id'] ?? 0)->exists()) {
                throw ValidationException::withMessages(["payments.$i.financial_account_id" => __('اختر الحساب.')]);
            }
        }
    }

    /**
     * توزيع الدفعات على الفاتورة ثم التأمين: كل دفعة تغطي ما بقي من الفاتورة، والزائد منها تأمين (إلا الآجل).
     *
     * @return array{0: list<array>, 1: list<array>}
     */
    private function allocate($payments, float $total): array
    {
        $rent = $security = [];
        $left = $total;
        foreach ($payments as $p) {
            $amount = round((float) $p['amount'], 2);
            $take = $p['method'] === 'credit' ? $amount : round(min($amount, max(0, $left)), 2);
            if ($take > 0.004) {
                $row = ['amount' => $take] + $p;
                if (isset($p['tendered'])) {
                    $row['tendered'] = max($take, round((float) $p['tendered'] - ($amount - $take), 2));
                }
                $rent[] = $row;
                $left = round($left - $take, 2);
            }
            if ($p['method'] !== 'credit' && $amount - $take > 0.004) {
                $security[] = ['amount' => round($amount - $take, 2)] + collect($p)->except(['amount', 'tendered'])->all();
            }
        }

        return [$rent, $security];
    }

    /**
     * معاينة السلة (TAS-3004): سعر كل سطر وتركيبته ومتاحه، ثم إجمالي فاتورة الإيجار بالضريبة كما ستصدر، والتأمين.
     * لا يُحفظ شيء؛ الخطأ (فترة أو توفر) يرجع رسالة لتظهر في السلة.
     */
    public function posPreview(Request $request, CashRegister $register): JsonResponse
    {
        $u = $this->guard($request);
        abort_unless($u->canUseRegister($register) && $u->branchIds()->contains($register->branch_id), 403);
        $data = $request->validate(collect($this->cartRules())->except(['party_id'])->all() + ['party_id' => ['nullable', 'integer']]);
        try {
            return response()->json($this->rentals->preview($u->establishment, $register, $data));
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first()], 422);
        }
    }

    /** قواعد سلة نقطة التأجير المشتركة بين المعاينة والدفع */
    private function cartRules(): array
    {
        return [
            'party_id' => ['required', 'integer'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date'],
            'fulfilment' => ['nullable', Rule::in(array_keys(RentalContract::FULFILMENT))],
            'delivery_address' => ['nullable', 'string', 'max:500'],
            'address_id' => ['nullable', 'string', 'max:40'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'discount_type' => ['nullable', Rule::in(['amount', 'pct'])],
            'security_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'invoice_note' => ['nullable', 'string', 'max:300'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.unit_id' => ['nullable', 'integer'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'lines.*.period' => ['nullable', 'string', 'max:10', 'regex:/^(auto|hour|day|week|month|x\d{1,3})$/'],
            'lines.*.fulfilment' => ['nullable', Rule::in(array_keys(\App\Models\RentalContractLine::FULFILMENTS))],
            'lines.*.location_id' => ['nullable', 'integer'],
            'lines.*.discount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'lines.*.discount_type' => ['nullable', Rule::in(['amount', 'pct'])],
            'identity' => ['nullable', 'array', 'max:30'],
            'identity.*' => ['nullable', 'string', 'max:150'],
            'services' => ['nullable', 'array', 'max:20'],
            'services.*' => ['string', 'max:20'],
            'request_id' => ['nullable', 'integer'],
        ];
    }

    /** السعر والمتاح لسطر في نافذة العقد */
    public function quote(Request $request): JsonResponse
    {
        $u = $this->guard($request);
        $d = $request->validate(['item' => ['required', 'integer'], 'from' => ['required', 'date'], 'to' => ['required', 'date'],
            'period' => ['nullable', 'string', 'max:10', 'regex:/^(auto|hour|day|week|month|x\d{1,3})$/'], 'except' => ['nullable', 'string']]);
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
        $d = $request->validate(['grace_hours' => ['required', 'numeric', 'min:0', 'max:72'], 'late_multiplier' => ['required', 'numeric', 'min:0', 'max:10'], 'terms' => ['nullable', 'string', 'max:5000'],
            'contract_payment' => ['nullable', Rule::in(array_keys(Rentals::CONTRACT_PAYMENT))]]);
        $est = $u->establishment;
        $terms = collect(preg_split('/\r?\n/', (string) ($d['terms'] ?? '')))->map(fn ($t) => trim($t))->filter()->values()->take(30)->all();
        $this->saveRental($est, ['grace_hours' => (float) $d['grace_hours'], 'late_multiplier' => (float) $d['late_multiplier'], 'terms' => $terms ?: null,
            'contract_payment' => $d['contract_payment'] ?? Rentals::settings($est)['contract_payment']]);

        return back()->with('status', __('حُفظت إعدادات الإيجار.'));
    }

    /** يدمج جزءًا من إعدادات الإيجار مع الباقي (الهوية والخدمات والمنيو لا تُمسح بحفظ غيرها) */
    private function saveRental(\App\Models\Establishment $est, array $part): void
    {
        $settings = $est->settings ?? [];
        $settings['rental'] = array_merge((array) ($settings['rental'] ?? []), $part);
        $est->settings = $settings;
        $est->save();
    }

    /** حقول هوية المستأجر (TAS-3005): حالة كل حقل أساسي، والحقول الخاصة */
    public function identitySettings(Request $request): RedirectResponse
    {
        $u = $this->manager($request);
        $d = $request->validate([
            'modes' => ['nullable', 'array'],
            'modes.*' => ['nullable', Rule::in(array_keys(RentalIdentity::MODES))],
            'custom' => ['nullable', 'array', 'max:'.RentalIdentity::MAX_CUSTOM],
            'custom.*.key' => ['nullable', 'string', 'max:10'],
            'custom.*.label' => ['nullable', 'string', 'max:60'],
            'custom.*.label_en' => ['nullable', 'string', 'max:60'],
            'custom.*.type' => ['nullable', Rule::in(array_keys(RentalIdentity::TYPES))],
            'custom.*.mode' => ['nullable', Rule::in(array_keys(RentalIdentity::MODES))],
            'custom.*.options' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->saveRental($u->establishment, ['identity' => RentalIdentity::clean($d['modes'] ?? [], array_values($d['custom'] ?? []))]);

        return back()->with('status', __('حُفظت بيانات هوية المستأجر.'));
    }

    /** منيو التأجير وخدمات التجهيز (TAS-3005) */
    public function menuSettings(Request $request): RedirectResponse
    {
        $u = $this->manager($request);
        $d = $request->validate([
            'on' => ['nullable', 'boolean'], 'pickup' => ['nullable', 'boolean'], 'delivery' => ['nullable', 'boolean'], 'ask_identity' => ['nullable', 'boolean'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:99999'], 'lead_hours' => ['required', 'integer', 'min:0', 'max:168'],
            'note' => ['nullable', 'string', 'max:500'],
            'services' => ['nullable', 'array', 'max:20'],
            'services.*.key' => ['nullable', 'string', 'max:20'],
            'services.*.name' => ['nullable', 'string', 'max:80'],
            'services.*.name_en' => ['nullable', 'string', 'max:80'],
            'services.*.price' => ['nullable', 'numeric', 'min:0', 'max:999999'],
        ]);
        if (! $request->boolean('pickup') && ! $request->boolean('delivery')) {
            throw ValidationException::withMessages(['pickup' => __('اختر طريقة استلام واحدة على الأقل.')]);
        }
        $services = collect($d['services'] ?? [])->filter(fn ($x) => filled(trim((string) ($x['name'] ?? ''))))->take(20)->map(fn ($x) => [
            'key' => preg_match('/^s[a-z0-9]{6}$/', (string) ($x['key'] ?? '')) ? $x['key'] : 's'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6)),
            'name' => mb_substr(trim($x['name']), 0, 80), 'name_en' => filled($x['name_en'] ?? null) ? mb_substr(trim($x['name_en']), 0, 80) : null,
            'price' => round((float) ($x['price'] ?? 0), 2),
        ])->values()->all();
        $this->saveRental($u->establishment, ['services' => $services, 'menu' => [
            'on' => $request->boolean('on'), 'pickup' => $request->boolean('pickup'), 'delivery' => $request->boolean('delivery'), 'ask_identity' => $request->boolean('ask_identity'),
            'delivery_fee' => round((float) ($d['delivery_fee'] ?? 0), 2), 'lead_hours' => (int) $d['lead_hours'], 'note' => filled($d['note'] ?? null) ? trim($d['note']) : null,
        ]]);

        return back()->with('status', __('حُفظت إعدادات منيو التأجير.'));
    }

    /** بيانات هوية العميل المحفوظة في ملفه (نافذة الدفع تملؤها عند اختياره) */
    public function partyIdentity(Request $request): JsonResponse
    {
        $u = $this->guard($request);
        $party = Party::where('establishment_id', $u->establishment_id)->where('is_customer', true)->findOrFail($request->integer('party'));

        return response()->json(['values' => RentalIdentity::values($party)]);
    }

    /** طلبات منيو التأجير لفرع الصندوق: الجديدة وقيد التنفيذ، وآخر ما عولج اليوم */
    public function requests(Request $request): JsonResponse
    {
        $u = $this->guard($request);
        $register = CashRegister::forUser($u)->findOrFail($request->integer('register'));
        $tz = Rentals::tz();
        $rows = RentalRequest::where(['establishment_id' => $u->establishment_id, 'branch_id' => $register->branch_id])
            ->where(fn ($q) => $q->whereIn('status', ['pending', 'accepted'])->orWhere('updated_at', '>=', now()->subDay()))
            ->latest('id')->limit(40)->get();
        // أسماء المعدات بلغة العرض الحالية (الطلب يحفظ الاسم بلغة العميل)
        $names = RentalItem::where('establishment_id', $u->establishment_id)->whereIn('id', $rows->flatMap(fn ($r) => array_column((array) $r->items, 'item_id'))->unique())->get()->mapWithKeys(fn ($i) => [$i->id => $i->displayName()]);

        return response()->json(['pending' => $rows->where('status', 'pending')->count(), 'requests' => $rows->map(fn (RentalRequest $r) => [
            'id' => $r->id, 'number' => $r->public_id, 'status' => $r->status, 'status_label' => __(RentalRequest::STATUSES[$r->status]),
            'name' => $r->name, 'phone' => $r->phone, 'from' => $r->starts_at->timezone($tz)->format('Y-m-d H:i'), 'to' => $r->ends_at->timezone($tz)->format('Y-m-d H:i'),
            'items' => array_map(fn ($l) => ['name' => $names[$l['item_id']] ?? $l['name'], 'quantity' => (int) $l['quantity']], (array) $r->items),
            'delivery' => $r->fulfilment === 'delivery', 'address' => $r->address, 'services' => array_map(fn ($x) => Rentals::serviceName($x), (array) $r->services),
            'estimate' => (float) $r->estimate, 'notes' => $r->notes, 'at' => $r->created_at->timezone($tz)->format('Y-m-d H:i'),
            'contract' => $r->contract ? ['number' => $r->contract->number, 'url' => route('rentals.show', $r->contract)] : null,
        ])->values()]);
    }

    public function requestOpen(Request $request, RentalRequest $rentalRequest, RentalMenu $menu): JsonResponse
    {
        $u = $this->ownRequest($request, $rentalRequest);

        return response()->json($menu->open($rentalRequest, $u));
    }

    public function requestReject(Request $request, RentalRequest $rentalRequest, RentalMenu $menu): JsonResponse
    {
        $u = $this->ownRequest($request, $rentalRequest);
        $menu->reject($rentalRequest, $u, $request->validate(['reason' => ['nullable', 'string', 'max:300']])['reason'] ?? null);

        return response()->json(['message' => __('رُفض الطلب.')]);
    }

    private function ownRequest(Request $request, RentalRequest $r): User
    {
        $u = $this->guard($request);
        abort_unless($r->establishment_id === $u->establishment_id && $u->branchIds()->contains($r->branch_id), 404);

        return $u;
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
            'custom_rates' => ['nullable', 'array', 'max:12'],
            'custom_rates.*.key' => ['nullable', 'string', 'regex:/^x\d{1,3}$/'],
            'custom_rates.*.name' => ['nullable', 'string', 'max:40'],
            'custom_rates.*.name_en' => ['nullable', 'string', 'max:40'],
            'custom_rates.*.count' => ['nullable', 'integer', 'min:1', 'max:8760'],
            'custom_rates.*.per' => ['nullable', Rule::in(['hour', 'day'])],
            'custom_rates.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ]);
        // وحدات المدة التي يعرّفها التاجر (TAS-3004): الاسم والمدة (عدد ساعات أو أيام) والسعر، ومفتاح ثابت x1، x2… يبقى مع التعديل
        $custom = [];
        $used = collect($d['custom_rates'] ?? [])->pluck('key')->filter()->map(fn ($k) => (int) substr($k, 1));
        $next = max(0, (int) $used->max(), (int) collect($item?->custom_rates ?? [])->map(fn ($r) => (int) substr($r['key'] ?? 'x0', 1))->max());
        foreach (array_values($d['custom_rates'] ?? []) as $i => $r) {
            $name = trim((string) ($r['name'] ?? ''));
            if ($name === '' && empty($r['price'])) {
                continue;
            }
            if ($name === '' || (int) ($r['count'] ?? 0) < 1 || (float) ($r['price'] ?? 0) <= 0) {
                throw ValidationException::withMessages(['custom_rates.'.$i.'.name' => __('أكمل وحدة المدة: الاسم والمدة والسعر.')]);
            }
            $hours = (int) $r['count'] * (($r['per'] ?? 'hour') === 'day' ? 24 : 1);
            if ($hours > 24 * 366) {
                throw ValidationException::withMessages(['custom_rates.'.$i.'.count' => __('أطول وحدة مدة سنة.')]);
            }
            $custom[] = ['key' => $r['key'] ?? 'x'.(++$next), 'name' => mb_substr($name, 0, 40), 'name_en' => filled($r['name_en'] ?? null) ? mb_substr(trim($r['name_en']), 0, 40) : null,
                'hours' => $hours, 'price' => round((float) $r['price'], 2)];
        }
        if (! $custom && ! collect(array_keys(RentalItem::PERIODS))->contains(fn ($p) => (float) ($d['rate_'.$p] ?? 0) > 0)) {
            throw ValidationException::withMessages(['rate_day' => __('اكتب سعرًا واحدًا على الأقل (ساعة أو يوم أو أسبوع أو شهر أو وحدة تعرّفها).')]);
        }
        $serials = null;
        if ($d['tracking'] === 'serial') {
            $serials = collect(preg_split('/[\r\n,،]+/u', (string) ($d['serials'] ?? '')))->map(fn ($s) => mb_substr(trim($s), 0, 80))->filter()->unique()->values()->all();
            if (! $serials) {
                throw ValidationException::withMessages(['serials' => __('اكتب الأرقام التسلسلية للقطع (رقم في كل سطر).')]);
            }
        }
        $data = collect($d)->except(['serials', 'custom_rates'])->all();
        $data['custom_rates'] = $custom ?: null;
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
