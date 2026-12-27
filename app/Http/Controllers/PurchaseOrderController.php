<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Location;
use App\Models\Party;
use App\Models\PartyAddress;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderAdvance;
use App\Models\PurchaseRequest;
use App\Services\PurchaseOrderService;
use App\Services\PurchaseRequestService;
use App\Services\StockPlanning;
use App\Services\Tax;
use App\Support\Barcode;
use App\Support\InvoicePdf;
use Illuminate\Http\JsonResponse;
use App\Support\Spreadsheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** أوامر الشراء للموردين */
class PurchaseOrderController extends Controller
{
    public function __construct(private readonly PurchaseOrderService $service) {}

    public function index(Request $request): View|\Symfony\Component\HttpFoundation\Response
    {
        $u = $request->user();
        $base = PurchaseOrder::where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds());
        $tab = $request->query('tab', 'open');
        $today = now(config('app.display_timezone'))->toDateString();
        $orders = (clone $base)->with('supplier:id,public_id,name', 'location.branch', 'items')
            ->when($tab === 'open', fn ($q) => $q->whereIn('status', ['draft', ...PurchaseOrder::OPEN]))
            ->when($tab === 'late', fn ($q) => $q->whereIn('status', PurchaseOrder::OPEN)->whereNotNull('expected_on')->where('expected_on', '<', $today))
            ->when(in_array($tab, ['draft', 'received', 'closed', 'cancelled'], true), fn ($q) => $q->where('status', $tab === 'closed' ? 'closed' : $tab))
            ->when($request->integer('supplier'), fn ($q, $v) => $q->where('party_id', $v))
            ->when(trim((string) $request->query('q')), fn ($q, $v) => $q->where(fn ($w) => $w->where('number', 'like', "%{$v}%")->orWhere('supplier_reference', 'like', "%{$v}%")))
            ->latest('id');
        if ($format = Spreadsheet::format($request->query('export'))) {
            return Spreadsheet::download('purchase-orders-'.$today, [__('الرقم'), __('التاريخ'), __('المورد'), __('رقم عرض المورد'), __('يُستلم في'), __('الحالة'), __('التسليم المتوقع'), __('عدد الأصناف'), __('قبل الضريبة'), __('الضريبة'), __('الإجمالي'), __('نسبة الاستلام %')],
                $orders->get()->map(fn ($o) => [$o->number, $o->order_date?->toDateString(), $o->supplier?->name, $o->supplier_reference, $o->location?->branch?->code.' · '.$o->location?->name,
                    PurchaseOrder::STATUSES[$o->status] ?? $o->status, $o->expected_on?->toDateString(), $o->items->count(), (float) $o->subtotal, (float) $o->vat, (float) $o->total, round($o->receivedPct(), 1)]),
                $format, __('أوامر الشراء'));
        }
        $orders = $orders->paginate(20)->withQueryString();
        $open = (clone $base)->whereIn('status', PurchaseOrder::OPEN)->with('items')->get();

        return view('purchase-orders.index', [
            'orders' => $orders, 'tab' => $tab,
            'counts' => (clone $base)->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status'),
            'late' => $open->filter->isLate()->count(),
            // قيمة الباقي المنتظر من الموردين
            'pending' => $open->sum(fn ($o) => $o->items->sum(fn ($i) => $i->remaining() * $i->unit_cost * (1 + $i->vat_rate / 100))),
            'month' => (float) DB::table('purchases')->where('establishment_id', $u->establishment_id)->whereNotNull('purchase_order_id')
                ->where('purchase_date', '>=', now(config('app.display_timezone'))->startOfMonth()->toDateString())->sum('total'),
            'suppliers' => Party::where('establishment_id', $u->establishment_id)->where('is_supplier', true)->orderBy('name')->get(['id', 'public_id', 'name']),
        ]);
    }

    public function create(Request $request): View
    {
        $po = new PurchaseOrder(['party_id' => $request->integer('supplier') ?: null, 'location_id' => $request->integer('location') ?: null]);
        $rows = [];
        if ($request->filled('low') && ($loc = Location::whereIn('branch_id', $request->user()->branchIds())->find($request->integer('low')))) {
            $po->location_id = $loc->id;
            $rows = array_map(fn ($s) => ['product_id' => $s['product_id'], 'quantity' => $s['quantity']], PurchaseOrderService::suggestions($loc->id));
        }
        // من تخطيط المخزون: حسب سرعة البيع وأيام التغطية بعد خصم المطلوب في أوامر مفتوحة
        if ($request->filled('plan') && ($loc = Location::whereIn('branch_id', $request->user()->branchIds())->find($request->integer('plan')))) {
            $po->location_id = $loc->id;
            $days = in_array($request->integer('days'), array_keys(StockPlanning::DAYS), true) ? $request->integer('days') : 30;
            $target = in_array($request->integer('target'), array_keys(StockPlanning::TARGETS), true) ? $request->integer('target') : 30;
            $rows = StockPlanning::suggestions($request->user()->establishment_id, $loc->id, $days, $target);
            $request->attributes->set('plan_note', __('الكميات مقترحة حسب بيع آخر :days يوم لتغطي :target يوم، بعد خصم المتوفر والمطلوب في أوامر مفتوحة — راجعها قبل الإرسال.', ['days' => $days, 'target' => $target]));
        }
        // من قائمة الخامة أو الصنف (⋮ «أمر شراء»): سطر واحد بوحدة الشراء الافتراضية
        if ($request->filled('product') && ($p = Product::with('units')->where('establishment_id', $request->user()->establishment_id)->where('is_purchasable', true)->find($request->integer('product')))) {
            $rows = [['product_id' => $p->id, 'unit_id' => $p->units->firstWhere('is_default_purchase', true)?->id, 'quantity' => 1]];
        }
        if ($request->filled('from') && ($src =PurchaseOrder::with('items')->where('establishment_id', $request->user()->establishment_id)->find($request->integer('from')))) {
            $po->fill($src->only(['party_id', 'supplier_branch_id', 'location_id', 'payment_terms', 'notes', 'terms']));
            $rows = $src->items->map(fn ($i) => ['product_id' => $i->product_id, 'unit_id' => $i->product_unit_id, 'quantity' => $i->quantity, 'unit_cost' => $i->unit_cost, 'description' => $i->description])->all();
        }

        if ($request->filled('requests')) {
            $from = app(PurchaseRequestService::class)->toOrder(array_map('intval', (array) $request->query('requests')), $request->user());
            $po->location_id = $from['location_id'];
            $po->notes = 'من طلبات الشراء: '.$from['requests']->pluck('number')->implode('، ');
            $rows = $from['rows'];
            $request->attributes->set('requests', $from['requests']);
        }

        return $this->editor($request, $po, $rows);
    }

    public function edit(Request $request, PurchaseOrder $purchaseOrder): View|RedirectResponse
    {
        $this->own($request, $purchaseOrder);
        if (! $purchaseOrder->isEditable()) {
            return redirect()->route('purchase-orders.show', $purchaseOrder)->withErrors(['order' => __('الأمر :status — لا يمكن تعديله.', ['status' => __(PurchaseOrder::STATUSES[$purchaseOrder->status])])]);
        }

        return $this->editor($request, $purchaseOrder, $purchaseOrder->items->map(fn ($i) => ['product_id' => $i->product_id, 'unit_id' => $i->product_unit_id, 'quantity' => $i->quantity, 'unit_cost' => $i->unit_cost, 'description' => $i->description])->all());
    }

    /** آخر سعر شراء من المورد لكل صنف + أرخص آخر سعر عند غيره (بالوحدة الأساسية قبل الضريبة) */
    public function lastCosts(Request $request): JsonResponse
    {
        $estId = $request->user()->establishment_id;
        $supplier = Party::where('establishment_id', $estId)->where('is_supplier', true)->findOrFail((int) $request->query('supplier'));

        return response()->json($this->service->lastCosts($estId, $supplier->id));
    }

    private function editor(Request $request, PurchaseOrder $po, array $rows): View
    {
        $u = $request->user();
        $est = $u->establishment;
        $stock = $po->location_id ? DB::table('stock_levels')->where('location_id', $po->location_id)->pluck('quantity', 'product_id') : collect();

        return view('purchase-orders.edit', [
            'po' => $po,
            'fromRequests' => $request->attributes->get('requests') ?? PurchaseRequest::whereIn('id', array_map('intval', (array) old('purchase_request_ids', [])))->get(['id', 'public_id', 'number']),
            'rows' => old('items', $rows),
            'suppliers' => Party::where('establishment_id', $u->establishment_id)->where('is_supplier', true)->orderBy('name')->get(['id', 'public_id', 'name', 'vat_number']),
            // فروع كل مورد (للاختيار في المحرر)
            'branches' => PartyAddress::whereIn('party_id', Party::where('establishment_id', $u->establishment_id)->where('is_supplier', true)->select('id'))
                ->where('kind', 'branch')->orderByDesc('is_default')->orderBy('label')->get()
                ->groupBy('party_id')->map(fn ($g) => $g->map(fn ($a) => ['id' => $a->id, 'label' => $a->label, 'line' => collect([$a->line(), $a->contact_name, $a->phone])->filter()->implode(' · '), 'default' => $a->is_default])->values()),
            'locations' => Location::with('branch')->whereIn('branch_id', $u->branchIds())->where('is_active', true)->get(),
            'products' => Product::with('taxRate', 'units')->where('establishment_id', $u->establishment_id)->where('type', 'stock')->where('is_active', true)->where('is_purchasable', true)->orderBy('name')->get()
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'cost' => (float) $p->cost, 'unit' => Product::unitLabel($p->unit), 'stock' => (float) ($stock[$p->id] ?? 0),
                    'units' => $p->units->map(fn ($x) => ['id' => $x->id, 'name' => $x->name, 'factor' => (float) $x->factor, 'cost' => $x->cost !== null ? (float) $x->cost : round((float) $p->cost * (float) $x->factor, 4), 'default' => $x->is_default_purchase])->values(),
                    'vat' => Tax::forPurchase($p, $est, new Party(['vat_number' => 'x']))['vat_rate']])->values(),
            'defaultTerms' => $est->settings['po_terms'] ?? "يرجى ذكر رقم أمر الشراء في فاتورتكم.\nالتسليم إلى العنوان المذكور في الموعد المتفق عليه، والكميات الزائدة لا تُستلم.\nالأسعار شاملة التوصيل ما لم يُذكر غير ذلك.",
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $ids = array_map('intval', (array) $request->input('purchase_request_ids', []));
        $requests = app(PurchaseRequestService::class);
        if ($ids) {
            $requests->toOrder($ids, $request->user()); // تحقق قبل الحفظ
        }
        $data = $this->validated($request);
        $po = DB::transaction(function () use ($data, $ids, $requests, $request) {
            $po = $this->service->save(null, $data, $request->user());
            if ($ids) {
                $requests->markOrdered($ids, $po, $request->user());
            }

            return $po;
        });
        if ($request->input('then') === 'send') {
            $this->service->send($po);
        }

        return redirect()->route('purchase-orders.show', $po)->with('status', __('تم حفظ أمر الشراء :number.', ['number' => $po->number]));
    }

    public function update(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->own($request, $purchaseOrder);
        $po = $this->service->save($purchaseOrder, $this->validated($request), $request->user());
        if ($request->input('then') === 'send') {
            $this->service->send($po);
        }

        return redirect()->route('purchase-orders.show', $po)->with('status', __('تم تحديث أمر الشراء :number.', ['number' => $po->number]));
    }

    public function show(Request $request, PurchaseOrder $purchaseOrder): View|\Symfony\Component\HttpFoundation\Response
    {
        $this->own($request, $purchaseOrder);
        $po = $purchaseOrder->load('items.product:id,public_id,track_batches,track_serials,sku', 'supplier', 'location.branch', 'user', 'purchases.user', 'advances.user', 'advances.movement');
        if ($format = Spreadsheet::format($request->query('export'))) {
            return Spreadsheet::download($po->number, ['#', __('الصنف'), __('رمز الصنف'), __('الوحدة'), __('الكمية'), __('المستلم'), __('المتبقي'), __('تكلفة الوحدة'), __('نسبة الضريبة %'), __('الضريبة'), __('الإجمالي')],
                $po->items->values()->map(fn ($i, $n) => [$n + 1, $i->name, $i->product?->sku, $i->unit_name, (float) $i->quantity, (float) $i->received_quantity, (float) $i->remaining(),
                    (float) $i->unit_cost, (float) $i->vat_rate, (float) $i->vat, (float) $i->line_total]), $format, __('أمر الشراء'));
        }

        return view('purchase-orders.show', [
            'po' => $po,
            'advance' => ['balance' => $po->advanceBalance(), 'paid' => $po->advancePaid(), 'applied' => round((float) $po->purchases->sum('advance_applied'), 2), 'limit' => $this->service->advanceLimit($po)],
            'link' => $po->public_token ? \App\Support\StoreDomain::route('purchase-orders.public', $po->public_token) : null,
            'registers' => CashRegister::with('openSession', 'terminals')->where('branch_id', $po->branch_id)->where('is_active', true)->get(),
            'accounts' => FinancialAccount::where('establishment_id', $po->establishment_id)->where('is_active', true)->whereIn('type', FinancialAccount::TRANSFER_TYPES)->get(),
        ]);
    }

    public function send(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->own($request, $purchaseOrder);
        $this->service->send($purchaseOrder);

        return back()->with('status', __('أمر الشراء جاهز للإرسال — شارك الرابط أو PDF مع المورد.'));
    }

    public function receive(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->own($request, $purchaseOrder);
        $d = $request->validate([
            'lines' => ['required', 'array'], 'lines.*' => ['nullable', 'numeric', 'min:0'],
            'costs' => ['nullable', 'array'], 'costs.*' => ['nullable', 'numeric', 'min:0'],
            'batches' => ['nullable', 'array'], 'batches.*.batch_no' => ['nullable', 'string', 'max:40'], 'batches.*.expires_on' => ['nullable', 'date'],
            'serials' => ['nullable', 'array'], 'serials.*' => ['nullable', 'string', 'max:20000'],
            'supplier_invoice_number' => ['nullable', 'string', 'max:50'],
            'purchase_date' => ['nullable', 'date', 'before_or_equal:today'],
            'cash_register_id' => ['nullable', 'integer'],
            'pay_method' => ['nullable', Rule::in(['credit', 'cash', 'transfer'])],
            'pay_amount' => ['nullable', 'numeric', 'min:0'],
            'financial_account_id' => ['nullable', 'required_if:pay_method,transfer', 'integer'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:300'],
            'use_advance' => ['nullable', 'boolean'],
        ], [], ['purchase_date' => __('تاريخ الاستلام')]);
        if (! $request->user()->can('settings')) {
            unset($d['costs']); // تغيير التكلفة عن الأمر للمدير
        }
        $method = $d['pay_method'] ?? 'credit';
        $d['payments'] = $method !== 'credit' && (float) ($d['pay_amount'] ?? 0) > 0
            ? [['method' => $method, 'amount' => (float) $d['pay_amount'], 'financial_account_id' => $d['financial_account_id'] ?? null, 'reference' => $d['reference'] ?? null]] : [];
        if ($method !== 'cash') {
            unset($d['cash_register_id']);
        }
        $purchase = $this->service->receive($purchaseOrder, $d['lines'], $d, $request->user());

        return redirect()->route('purchase-orders.show', $purchaseOrder)->with('status', __('تم الاستلام وصدرت فاتورة المشتريات :number — دخلت الكميات :location.', ['number' => $purchase->number, 'location' => $purchaseOrder->location->name]));
    }

    /** دفعة مقدمة / استرداد / تحويل لرصيد المورد — صرف الفلوس يحتاج manage-cash */
    public function advance(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->own($request, $purchaseOrder);
        $user = $request->user();
        $d = $request->validate([
            'action' => ['required', Rule::in(['pay', 'refund', 'credit'])],
            'amount' => ['required_unless:action,credit', 'nullable', 'numeric', 'gt:0', 'max:9999999'],
            'cash_register_id' => ['required_unless:action,credit', 'nullable', 'integer'],
            'method' => ['required_unless:action,credit', 'nullable', Rule::in(['cash', 'card', 'transfer'])],
            'financial_account_id' => ['nullable', 'integer', 'required_if:method,transfer'],
            'payment_terminal_id' => ['nullable', 'integer'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['financial_account_id.required_if' => __('اختر الحساب.')], ['amount' => __('المبلغ'), 'cash_register_id' => __('الصندوق')]);
        abort_unless($user->can('manage-cash'), 403);
        $a = match ($d['action']) {
            'pay' => $this->service->payAdvance($purchaseOrder, $d, $user),
            'refund' => $this->service->refundAdvance($purchaseOrder, $d, $user),
            'credit' => $this->service->creditAdvance($purchaseOrder, isset($d['amount']) ? (float) $d['amount'] : null, $d['note'] ?? null, $user),
        };

        return back()->with('status', __(':kind بمبلغ :amount — المتبقي على الأمر :balance.', ['kind' => __(PurchaseOrderAdvance::KINDS[$a->kind]), 'amount' => number_format($a->amount, 2), 'balance' => number_format($purchaseOrder->advanceBalance(), 2)]));
    }

    public function cancel(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->own($request, $purchaseOrder);
        $po = $this->service->cancel($purchaseOrder, $request->validate(['reason' => ['nullable', 'string', 'max:255']])['reason'] ?? null);

        return back()->with('status', $po->status === 'closed' ? __('تم إغلاق الأمر — لن يُنتظر استلام الباقي.') : __('تم إلغاء أمر الشراء.'));
    }

    public function print(Request $request, PurchaseOrder $purchaseOrder): View
    {
        $this->own($request, $purchaseOrder);

        return view('purchase-orders.a4', self::docData($purchaseOrder) + ['pdfUrl' => route('purchase-orders.pdf', $purchaseOrder), 'backUrl' => route('purchase-orders.show', $purchaseOrder)]);
    }

    public function pdf(Request $request, PurchaseOrder $purchaseOrder): Response
    {
        $this->own($request, $purchaseOrder);

        return $this->pdfResponse($purchaseOrder);
    }

    /** رابط المورد (بدون دخول): عرض الأمر وتحميله، ويسجّل أول اطلاع */
    public function publicShow(string $token): View
    {
        $po = PurchaseOrder::where('public_token', $token)->whereNotIn('status', ['draft', 'cancelled'])->firstOrFail();
        if (! $po->supplier_seen_at) {
            $po->forceFill(['supplier_seen_at' => now()])->save();
        }

        return view('purchase-orders.a4', self::docData($po) + ['pdfUrl' => \App\Support\StoreDomain::route('purchase-orders.public.pdf', $token), 'public' => true]);
    }

    public function publicPdf(string $token): Response
    {
        return $this->pdfResponse(PurchaseOrder::where('public_token', $token)->whereNotIn('status', ['draft', 'cancelled'])->firstOrFail());
    }

    public static function docData(PurchaseOrder $po, bool $forPdf = false): array
    {
        $po->loadMissing('items', 'supplier', 'location.branch', 'user', 'branch.establishment');

        return [
            'po' => $po, 'est' => $po->branch->establishment, 'forPdf' => $forPdf,
            'linkQr' => $po->public_token ? Barcode::qrDataUri(\App\Support\StoreDomain::route('purchase-orders.public', $po->public_token)) : null,
        ];
    }

    private function pdfResponse(PurchaseOrder $po): Response
    {
        $data = self::docData($po, true);

        return response(InvoicePdf::fromHtml(view('purchase-orders.a4', $data)->render(), __('أمر شراء :number', ['number' => $po->number])), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$po->number.'.pdf"',
        ]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'party_id' => ['required', 'integer'],
            'location_id' => ['required', 'integer'],
            'order_date' => ['nullable', 'date'],
            'expected_on' => ['nullable', 'date'],
            'supplier_branch_id' => ['nullable', 'integer'],
            'supplier_reference' => ['nullable', 'string', 'max:60'],
            'payment_terms' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'terms' => ['nullable', 'string', 'max:3000'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.description' => ['nullable', 'string', 'max:500'],
        ], ['party_id.required' => __('اختر المورد.'), 'items.required' => __('أضف صنفًا واحدًا على الأقل.')]);
    }

    private function own(Request $request, PurchaseOrder $po): void
    {
        abort_unless($po->establishment_id === $request->user()->establishment_id && $request->user()->canAccessBranch($po->branch_id), 404);
    }
}
