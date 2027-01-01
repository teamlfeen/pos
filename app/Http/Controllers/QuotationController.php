<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Location;
use App\Models\Party;
use App\Models\PartyAddress;
use App\Models\PaymentTerminal;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Services\BelowCost;
use App\Services\PrepaymentService;
use App\Services\QuotationService;
use App\Services\Reservations;
use App\Support\Barcode;
use App\Support\InvoicePdf;
use App\Support\Spreadsheet;
use App\Support\StoreDomain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** عروض الأسعار وأوامر البيع */
class QuotationController extends Controller
{
    public function __construct(private readonly QuotationService $service) {}

    public function index(Request $request): View|\Symfony\Component\HttpFoundation\Response
    {
        $u = $request->user();
        $tz = config('app.display_timezone');
        $today = now($tz)->toDateString();
        $base = Quotation::where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds())
            ->when($request->query('branch'), fn ($q, $v) => $q->where('branch_id', $v));
        $tab = $request->query('tab', 'open');
        $open = fn ($q) => $q->whereIn('status', Quotation::OPEN)->where(fn ($w) => $w->whereNull('valid_until')->orWhere('valid_until', '>=', $today));
        $list = (clone $base)->with('party', 'branch', 'user', 'invoice:id,public_id,number')
            ->when($tab === 'open', $open)
            ->when($tab === 'order_draft', fn ($q) => $q->where('status', 'order_draft'))
            ->when($tab === 'ordered', fn ($q) => $q->where('status', 'ordered'))
            ->when($tab === 'invoiced', fn ($q) => $q->where('status', 'invoiced'))
            ->when($tab === 'expired', fn ($q) => $q->whereIn('status', Quotation::OPEN)->where('valid_until', '<', $today))
            ->when($tab === 'closed', fn ($q) => $q->whereIn('status', ['rejected', 'cancelled']))
            ->when($request->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('number', 'like', "%{$v}%")->orWhere('order_number', 'like', "%{$v}%")
                ->orWhere('buyer_name', 'like', "%{$v}%")->orWhere('buyer_phone', 'like', "%{$v}%")))
            ->latest('issued_on')->latest('id');
        if ($format = Spreadsheet::format($request->query('export'))) {
            return Spreadsheet::download('quotations-'.$today, [__('رقم العرض'), __('رقم أمر البيع'), __('التاريخ'), __('صالح حتى'), __('العميل'), __('الجوال'), __('الفرع'), __('الحالة'), __('قبل الضريبة'), __('الخصم'), __('الضريبة'), __('الإجمالي'), __('الفاتورة'), __('المستخدم')],
                $list->get()->map(fn ($q) => [$q->number, $q->order_number, $q->issued_on?->toDateString(), $q->valid_until?->toDateString(), $q->party?->name ?? $q->buyer_name, $q->party?->phone ?? $q->buyer_phone,
                    $q->branch?->name, Quotation::STATUSES[$q->status] ?? $q->status, (float) $q->subtotal, (float) $q->discount, (float) $q->vat, (float) $q->total, $q->invoice?->number, $q->user?->name]),
                $format, __('عروض الأسعار'));
        }
        $list = $list->paginate(25)->withQueryString();

        // معدل التحويل آخر 90 يوم: العروض اللي صارت أمر بيع أو فاتورة من كل العروض المحسومة
        $since = now($tz)->subDays(90)->toDateString();
        $decided = (clone $base)->where('issued_on', '>=', $since)->where(fn ($w) => $w->whereNotIn('status', Quotation::OPEN)->orWhere('valid_until', '<', $today));
        $won = (clone $decided)->whereIn('status', ['order_draft', 'ordered', 'invoiced'])->count();
        $all = (clone $decided)->count();

        return view('quotations.index', [
            'list' => $list,
            'tab' => $tab,
            'branches' => Branch::whereIn('id', $u->branchIds())->orderBy('id')->get(['id', 'public_id', 'name', 'code']),
            'counts' => [
                'open' => $open(clone $base)->count(),
                'order_draft' => (clone $base)->where('status', 'order_draft')->count(),
                'ordered' => (clone $base)->where('status', 'ordered')->count(),
                'expired' => (clone $base)->whereIn('status', Quotation::OPEN)->where('valid_until', '<', $today)->count(),
            ],
            'summary' => [
                'open_value' => round((float) $open(clone $base)->sum('total'), 2),
                'ordered_value' => round((float) (clone $base)->where('status', 'ordered')->sum('total'), 2),
                'rate' => $all ? round($won / $all * 100) : null,
                'won' => $won,
                'all' => $all,
                'month_invoiced' => round((float) (clone $base)->where('status', 'invoiced')->where('closed_at', '>=', now($tz)->startOfMonth()->tz(config('app.timezone')))->sum('total'), 2),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        $source = null;
        if ($request->query('party')) {
            $source = new Quotation(['party_id' => (int) $request->query('party')]);
        }

        return $this->editor($request, $source ?? new Quotation);
    }

    public function edit(Request $request, Quotation $quotation): View|RedirectResponse
    {
        $this->authorizeQuote($request, $quotation);
        if (! $quotation->isEditable()) {
            return redirect()->route('quotations.show', $quotation)->with('error', __('العرض :status — لا يمكن تعديله.', ['status' => __(Quotation::STATUSES[$quotation->status])]));
        }

        return $this->editor($request, $quotation->load('items'));
    }

    private function editor(Request $request, Quotation $q): View
    {
        $u = $request->user();
        $branches = Branch::with(['locations' => fn ($l) => $l->where('is_active', true)->orderBy('id')])->whereIn('id', $u->branchIds())->orderBy('id')->get();
        $est = $u->establishment;

        return view('quotations.edit', [
            'q' => $q,
            'branches' => $branches,
            'parties' => Party::where('establishment_id', $u->establishment_id)->where('is_customer', true)->orderBy('name')->get(['id', 'public_id', 'name', 'phone', 'vat_number']),
            // عناوين التوصيل لكل عميل (للاختيار في المحرر)
            'addresses' => PartyAddress::whereIn('party_id', Party::where('establishment_id', $u->establishment_id)->where('is_customer', true)->select('id'))
                ->where('kind', 'address')->orderByDesc('is_default')->orderBy('label')->get()
                ->groupBy('party_id')->map(fn ($g) => $g->map(fn ($a) => ['id' => $a->id, 'label' => $a->label, 'line' => $a->line(), 'default' => $a->is_default])->values()),
            'products' => Product::with('units')->where('establishment_id', $u->establishment_id)->where('is_active', true)->where('is_sellable', true)->orderBy('name')->get()
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'barcode' => $p->barcode ?? null, 'price' => (float) $p->price, 'unit' => Product::unitLabel($p->unit),
                    'units' => $p->units->map(fn ($x) => ['id' => $x->id, 'name' => $x->name, 'factor' => (float) $x->factor])->values()])->values(),
            'defaults' => [
                'valid_days' => (int) ($est->settings['quote_valid_days'] ?? 15),
                'terms' => $est->settings['quote_terms'] ?? "الأسعار بالريال السعودي.\nالعرض صالح حتى التاريخ المذكور، والكميات حسب التوفر وقت التأكيد.\nالتسليم بعد تأكيد الطلب ودفع العربون المتفق عليه.",
            ],
            'canPrice' => $u->can('price-override'),
            'canDiscount' => $u->can('discount'),
            'priceLists' => PriceList::where('establishment_id', $u->establishment_id)->where('is_active', true)->withCount('items')->orderBy('name')->get(),
            'salespeople' => User::where('establishment_id', $u->establishment_id)->where('is_active', true)->orderBy('name')->get(['id', 'public_id', 'name']),
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', Rule::in($request->user()->branchIds()->all())],
            'party_id' => ['nullable', 'integer'],
            'price_list_id' => ['nullable', 'integer'],
            'items' => ['array', 'max:300'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'items.*.price' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
        ]);
        $items = $this->guardItems($request, $data['items'] ?? []);
        if (! array_filter($items, fn ($i) => ! empty($i['product_id']))) {
            return response()->json(['lines' => [], 'totals' => ['subtotal' => 0, 'discount' => 0, 'vat' => 0, 'total' => 0]]);
        }
        try {
            return response()->json($this->service->preview(Branch::findOrFail($data['branch_id']), $items, $data['party_id'] ?? null, $request->user()->can('price-override') ? ($data['price_list_id'] ?? null) : null));
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first()], 422);
        }
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $q = $this->service->save(null, $data, $request->user());
        if ($request->input('after') === 'send') {
            $this->service->markSent($q);
        }
        if ($request->input('after') === 'order') {
            $q = $this->service->toOrder($q, $request->user());

            return redirect()->route('quotations.show', $q)->with('status', __('تم حفظ أمر البيع :number كمسودة — أكّده عندما تريد حجز الكميات.', ['number' => $q->order_number]))->with('warning', $this->belowCostWarning());
        }

        return redirect()->route('quotations.show', $q)->with('status', __('تم حفظ عرض السعر :number.', ['number' => $q->number]))->with('warning', $this->belowCostWarning());
    }

    public function update(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorizeQuote($request, $quotation);
        $q = $this->service->save($quotation, $this->validated($request, true), $request->user());
        if ($request->input('after') === 'send' && $q->status !== 'order_draft') {
            $this->service->markSent($q);
        }
        if ($request->input('after') === 'order' && $q->status !== 'order_draft') {
            $q = $this->service->toOrder($q, $request->user());
        }

        return redirect()->route('quotations.show', $q)->with('status', ($q->order_number ? __('تم تحديث أمر البيع :number.', ['number' => $q->order_number]) : __('تم تحديث العرض :number.', ['number' => $q->number])))->with('warning', $this->belowCostWarning());
    }

    /** تنبيه البيع بأقل من التكلفة بعد الحفظ (TAS-3045) */
    private function belowCostWarning(): ?string
    {
        return $this->service->belowCost ? implode(' ', BelowCost::messages($this->service->belowCost)) : null;
    }

    public function show(Request $request, Quotation $quotation): View|\Symfony\Component\HttpFoundation\Response
    {
        $this->authorizeQuote($request, $quotation);
        $q = $quotation->load('items.product', 'party', 'branch', 'location', 'user', 'salesperson', 'orderedBy', 'invoice', 'invoices:id,public_id,quotation_id,number,total,issued_at', 'source:id,number', 'deposits.uses');
        if ($format = Spreadsheet::format($request->query('export'))) {
            return Spreadsheet::download($q->number, ['#', __('الصنف'), __('رمز الصنف'), __('الوحدة'), __('الكمية'), __('سعر الوحدة'), __('الخصم'), __('قبل الضريبة'), __('نسبة الضريبة %'), __('الضريبة'), __('الإجمالي'), __('المسلَّم')],
                $q->items->values()->map(fn ($i, $n) => [$n + 1, $i->name, $i->product?->sku, $i->unit_name, (float) $i->quantity, (float) $i->unit_price, (float) $i->discount + (float) $i->promotion_discount,
                    (float) $i->net, (float) $i->vat_rate, (float) $i->vat, (float) $i->line_total, (float) $i->delivered_quantity]), $format, __('عرض السعر'));
        }
        $u = $request->user();
        $stocked = $q->items->filter(fn ($i) => $i->product?->isStocked());
        $stock = $q->location_id && $stocked->isNotEmpty()
            ? Reservations::available($q->location_id, $stocked->pluck('product_id')->unique()->values()->all(), $q->id) : [];
        $registers = CashRegister::with('branch', 'openSession')->where('branch_id', $q->branch_id)->where('is_active', true)->get();

        return view('quotations.show', [
            'q' => $q,
            'stock' => $stock,
            'needs' => $stocked->groupBy('product_id')->map(fn ($r) => $r->sum(fn ($i) => $i->baseQuantity())),
            'registers' => $registers,
            'allRegisters' => CashRegister::with('branch', 'openSession')->forUser($u)->where('is_active', true)->get(),
            'terminals' => PaymentTerminal::whereIn('branch_id', $u->branchIds())->where('is_active', true)->orderBy('name')->get(),
            'accounts' => FinancialAccount::where('establishment_id', $u->establishment_id)->where('is_active', true)->whereIn('type', FinancialAccount::TRANSFER_TYPES)->orderBy('name')->get(),
            'depositAvailable' => app(PrepaymentService::class)->available($q->party),
            'orderDeposit' => round((float) $q->deposits->where('status', 'open')->sum(fn ($d) => $d->remaining()), 2),
            'publicUrl' => StoreDomain::route('quotations.public', $q->public_token),
            'locations' => Location::where('branch_id', $q->branch_id)->where('is_active', true)->get(),
        ]);
    }

    public function send(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorizeQuote($request, $quotation);
        $this->service->markSent($quotation);

        return back()->with('status', __('أصبح العرض «مرسل للعميل» — شارك الرابط أو PDF.'));
    }

    public function accept(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorizeQuote($request, $quotation);
        $this->service->accept($quotation);

        return back()->with('status', __('سُجّل قبول العميل للعرض :number.', ['number' => $quotation->number]));
    }

    public function reject(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorizeQuote($request, $quotation);
        $this->service->reject($quotation, $request->validate(['reason' => ['nullable', 'string', 'max:255']])['reason'] ?? null);

        return back()->with('status', __('سُجّل رفض العرض.'));
    }

    public function toOrder(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorizeQuote($request, $quotation);
        $q = $this->service->toOrder($quotation, $request->user());

        return redirect()->route('quotations.show', $q)->with('status', __('أصبح العرض :number أمر بيع مسودة :order — عدّله كما تشاء، ثم أكّده عندما تريد حجز الكميات.', ['number' => $q->number, 'order' => $q->order_number]));
    }

    public function confirm(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorizeQuote($request, $quotation);
        $data = $request->validate([
            'location_id' => ['nullable', Rule::exists('locations', 'id')->where('branch_id', $quotation->branch_id)],
            'delivery_on' => ['nullable', 'date', 'after_or_equal:today'],
        ], [], ['delivery_on' => __('تاريخ التسليم')]);
        if (! empty($data['location_id']) && in_array($quotation->status, [...Quotation::OPEN, 'order_draft'], true)) {
            $quotation->update(['location_id' => $data['location_id']]);
        }
        $q = $this->service->confirm($quotation, $request->user(), $data['delivery_on'] ?? null);

        return back()->with('status', __('تم تأكيد أمر البيع :number وحُجزت الكميات في :location.', ['number' => $q->order_number, 'location' => $q->location->name]));
    }

    public function invoice(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorizeQuote($request, $quotation);
        abort_unless($request->user()->can('sell'), 403);
        $data = $request->validate([
            'cash_register_id' => ['required', Rule::exists('cash_registers', 'id')->where('branch_id', $quotation->branch_id)],
            'type' => ['nullable', Rule::in(['simplified', 'standard'])],
            'deposit_amount' => ['nullable', 'numeric', 'min:0'],
            'method' => ['nullable', Rule::in(['cash', 'card', 'transfer', 'credit'])],
            'payment_terminal_id' => ['nullable', 'required_if:method,card', 'integer'],
            'financial_account_id' => ['nullable', 'required_if:method,transfer', 'integer'],
            'reference' => ['nullable', 'string', 'max:100', 'required_if:method,transfer'],
            'tendered' => ['nullable', 'numeric', 'min:0'],
            'quantities' => ['nullable', 'array'],
            'quantities.*' => ['nullable', 'numeric', 'min:0'],
        ], ['reference.required_if' => __('اكتب رقم التحويل.')]);
        $register = CashRegister::forUser($request->user())->findOrFail($data['cash_register_id']);
        $partial = $quotation->status === 'ordered' && $request->boolean('partial');
        $invoice = $this->service->invoice($quotation, $register, $data, $request->user(), $data['type'] ?? 'simplified', $partial ? array_map('floatval', $data['quantities'] ?? []) : null);

        $left = $quotation->fresh()->status === 'ordered';

        return redirect()->route('invoices.show', $invoice)->with('status', __($left ? 'صدرت الفاتورة :invoice من :source — تسليم جزئي، والباقي ما زال محجوزًا على الأمر.' : 'صدرت الفاتورة :invoice من :source.', ['invoice' => $invoice->number, 'source' => $quotation->displayNumber()]));
    }

    public function cancel(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorizeQuote($request, $quotation);
        $this->service->cancel($quotation, $request->validate(['reason' => ['nullable', 'string', 'max:255']])['reason'] ?? null);
        $open = $quotation->deposits()->where('status', 'open')->count();

        return back()->with('status', __('أُلغي :number وفُك الحجز.', ['number' => $quotation->displayNumber()]).($open ? ' '.__('عربون الأمر ما زال قائمًا للعميل — رده أو استخدمه من صفحة العربون.') : ''));
    }

    public function duplicate(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorizeQuote($request, $quotation);
        $copy = $this->service->duplicate($quotation, $request->user());

        return redirect()->route('quotations.edit', $copy)->with('status', __('نسخة جديدة :number بأسعار اليوم — راجعها واحفظ.', ['number' => $copy->number]));
    }

    public function print(Request $request, Quotation $quotation): View
    {
        $this->authorizeQuote($request, $quotation);

        return view('quotations.a4', self::docData($quotation) + ['pdfUrl' => route('quotations.pdf', $quotation), 'backUrl' => route('quotations.show', $quotation)]);
    }

    public function pdf(Request $request, Quotation $quotation): Response
    {
        $this->authorizeQuote($request, $quotation);

        return $this->pdfResponse($quotation);
    }

    // ───────────────────────── الرابط العام ─────────────────────────

    public function publicShow(string $token): View
    {
        $q = Quotation::where('public_token', $token)->whereNot('status', 'draft')->firstOrFail();

        return view('quotations.a4', self::docData($q) + ['pdfUrl' => StoreDomain::route('quotations.public.pdf', $token), 'respond' => $q->canRespond(), 'public' => true]);
    }

    public function publicPdf(string $token): Response
    {
        return $this->pdfResponse(Quotation::where('public_token', $token)->whereNot('status', 'draft')->firstOrFail());
    }

    public function publicRespond(Request $request, string $token): RedirectResponse
    {
        $q = Quotation::where('public_token', $token)->firstOrFail();
        $data = $request->validate(['decision' => ['required', Rule::in(['accept', 'reject'])], 'reason' => ['nullable', 'string', 'max:255']]);
        DB::transaction(fn () => $data['decision'] === 'accept'
            ? $this->service->accept($q, 'link')
            : $this->service->reject($q, $data['reason'] ?? null, 'link'));

        return back()->with('status', $data['decision'] === 'accept' ? __('شكرًا لك، تم تسجيل موافقتك على العرض وسيتواصل معك فريقنا.') : __('تم تسجيل رفض العرض. شكرًا لوقتك.'));
    }

    // ───────────────────────── مشترك ─────────────────────────

    public static function docData(Quotation $q, bool $forPdf = false): array
    {
        $q->loadMissing('items.product:id,public_id,sku', 'party', 'branch', 'establishment', 'user', 'salesperson', 'deposits');
        $url = StoreDomain::route('quotations.public', $q->public_token);
        $isOrder = (bool) $q->order_number;

        return [
            'q' => $q,
            'est' => $q->establishment,
            'title' => $isOrder ? __('أمر بيع') : __('عرض سعر'),
            'titleEn' => $isOrder ? 'Sales Order' : 'Quotation',
            'publicUrl' => $url,
            'linkQr' => Barcode::qrDataUri($url, 160),
            'barcode' => Barcode::code128DataUri($q->displayNumber(), 40),
            'deposit' => round((float) $q->deposits->sum('amount') - (float) $q->deposits->sum('refunded_amount'), 2),
            'forPdf' => $forPdf,
        ];
    }

    private function pdfResponse(Quotation $q): Response
    {
        $data = self::docData($q, true);

        return response(InvoicePdf::fromHtml(view('quotations.a4', $data)->render(), $data['title'].' '.$q->displayNumber()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$q->displayNumber().'.pdf"',
        ]);
    }

    private function validated(Request $request, bool $updating = false): array
    {
        $u = $request->user();
        $data = $request->validate([
            'branch_id' => [$updating ? 'nullable' : 'required', Rule::in($u->branchIds()->all())],
            'location_id' => ['nullable', 'integer'],
            'party_id' => ['nullable', 'integer'],
            'price_list_id' => ['nullable', 'integer'],
            'buyer_name' => ['nullable', 'required_without:party_id', 'string', 'max:150'],
            'buyer_phone' => ['nullable', 'string', 'max:30'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:today'],
            'delivery_on' => ['nullable', 'date'],
            'delivery_address_id' => ['nullable', 'integer'],
            'customer_ref' => ['nullable', 'string', 'max:60'],
            'salesperson_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('establishment_id', $u->establishment_id)],
            'payment_terms' => ['nullable', Rule::in(array_keys(Quotation::PAYMENT_TERMS))],
            'payment_days' => ['nullable', 'required_if:payment_terms,credit', 'integer', 'min:1', 'max:365'],
            'advance_percent' => ['nullable', 'numeric', 'min:1', 'max:99'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'terms' => ['nullable', 'string', 'max:3000'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'items.*.price' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'items.*.description' => ['nullable', 'string', 'max:500'],
        ], ['buyer_name.required_without' => __('اختر العميل أو اكتب اسمه.'), 'items.required' => __('أضف صنفًا واحدًا على الأقل.'), 'payment_days.required_if' => __('حدد مدة الأجل بالأيام.')], ['valid_until' => __('تاريخ الصلاحية')]);
        if (($data['payment_terms'] ?? null) === 'credit' && empty($data['party_id'])) {
            throw ValidationException::withMessages(['payment_terms' => __('الدفع الآجل يحتاج عميلًا مسجلًا.')]);
        }
        $data['items'] = $this->guardItems($request, $data['items']);
        if (! $u->can('price-override')) {
            unset($data['price_list_id']); // القائمة اليدوية مثل تعديل السعر
        }

        return $data;
    }

    /** السعر المعدّل لصلاحية تعديل السعر، والخصم لصلاحية الخصم */
    private function guardItems(Request $request, array $items): array
    {
        $u = $request->user();
        if (! $u->can('price-override')) {
            $items = array_map(fn ($i) => array_diff_key($i, ['price' => 1]), $items);
        }
        if (! $u->can('discount') && collect($items)->sum(fn ($i) => (float) ($i['discount'] ?? 0)) > 0) {
            abort(422, __('ليس لديك صلاحية الخصم.'));
        }

        return $items;
    }

    private function authorizeQuote(Request $request, Quotation $q): void
    {
        $u = $request->user();
        abort_unless($q->establishment_id === $u->establishment_id && $u->canAccessBranch($q->branch_id), 404);
    }
}
