<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\InvoiceRequest;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\InvoiceRequestService;
use App\Services\PaymentMethods;
use App\Support\DateRange;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** طلبات إصدار الفاتورة: الموظف يرسل، والكاشير يحصّل من شاشة البيع أو يرفض */
class InvoiceRequestController extends Controller
{
    public function __construct(private readonly InvoiceRequestService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        $range = DateRange::fromRequest($request, '30d');
        $scoped = InvoiceRequest::whereIn('invoice_requests.branch_id', $user->branchIds())
            ->when(! $user->can('sell'), fn ($q) => $q->where('requested_by', $user->id))
            ->whereBetween('invoice_requests.created_at', $range->between())
            ->when($request->integer('register'), fn ($q, $v) => $q->where('invoice_requests.cash_register_id', $v))
            ->when($request->integer('requester'), fn ($q, $v) => $q->where('requested_by', $v))
            ->when(trim((string) $request->query('q')), fn ($q, $v) => $q->where('invoice_requests.number', 'like', "%{$v}%"));
        $counts = (clone $scoped)->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');

        return view('invoice-requests', [
            'range' => $range,
            'counts' => $counts,
            'invoiced' => (float) (clone $scoped)->where('invoice_requests.status', 'accepted')->join('invoices', 'invoices.id', '=', 'invoice_requests.invoice_id')->sum('invoices.total'),
            'requesters' => User::where('establishment_id', $user->establishment_id)->orderBy('name')->get(['id', 'public_id', 'name']),
            'requests' => (clone $scoped)->with('cashRegister.branch', 'requester', 'party', 'invoice')
                ->when(array_key_exists((string) $request->query('status'), InvoiceRequest::STATUSES), fn ($q) => $q->where('invoice_requests.status', $request->query('status')))
                ->latest()->paginate(25)->withQueryString(),
            'registers' => CashRegister::with('branch')->forUser($user)->where('is_active', true)->get(),
            'products' => Product::with('units')->where('establishment_id', $user->establishment_id)->where('is_active', true)->where('is_sellable', true)->orderBy('name')->get()
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'price' => (float) $p->price, 'unit' => Product::unitLabel($p->unit),
                    'units' => $p->units->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'price' => $p->salePrice($u)])->values()]),
            'parties' => Party::where('establishment_id', $user->establishment_id)->where('is_customer', true)->orderBy('name')->get(['id', 'public_id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('request-invoice'), 403);
        $data = $request->validate(self::rules());
        $register = CashRegister::forUser($request->user())->findOrFail($data['cash_register_id']);
        $data['items'] = array_values(array_filter($data['items'], fn ($i) => ! empty($i['product_id']) && (float) ($i['quantity'] ?? 0) > 0));
        $req = $this->service->submit($register, $data, $request->user());

        return redirect()->route('invoice-requests.index')->with('status', __('تم إرسال الطلب :number إلى :register.', ['number' => $req->number, 'register' => $register->name]));
    }

    public function accept(Request $request, InvoiceRequest $invoiceRequest): JsonResponse
    {
        $user = $request->user();
        // يُحصَّل في صندوق الطلب، فلا يقبله إلا من يعمل على هذا الصندوق (كما تعرضه نقطة البيع)
        abort_unless($user->can('sell') && $invoiceRequest->cashRegister && $user->canUseRegister($invoiceRequest->cashRegister), 403);
        $data = $request->validate([
            'party_id' => ['nullable', 'integer'],
            'type' => ['nullable', 'in:simplified,standard'],
            // أرقام القطع اللي اختارها الكاشير للأصناف المتتبَّعة
            'items' => ['nullable', 'array'], 'items.*.product_id' => ['nullable', 'integer'], 'items.*.serials' => ['nullable', 'array'], 'items.*.serials.*' => ['string', 'max:60'],
            ...array_intersect_key(PosController::saleRules(), array_flip(['below_cost_ok', 'payments', 'payments.*.method', 'payments.*.amount', 'payments.*.payment_terminal_id', 'payments.*.terminal_transaction', 'payments.*.financial_account_id', 'payments.*.reference', 'payments.*.due_date', 'payments.*.details', 'payments.*.details.*', 'payments.*.attachments', 'payments.*.attachments.*'])),
        ]);
        $data['payments'] = app(PaymentMethods::class)->checkAll($invoiceRequest->cashRegister, $data['payments'], $user);
        $invoice = $this->service->accept($invoiceRequest, $data['payments'], $user, array_filter(['party_id' => $data['party_id'] ?? null, 'type' => $data['type'] ?? null,
            'serials' => collect($data['items'] ?? [])->filter(fn ($i) => ! empty($i['serials']))->mapWithKeys(fn ($i) => [(int) $i['product_id'] => $i['serials']])->all()]) + array_intersect_key($data, ['below_cost_ok' => 1]));

        return response()->json(PosController::invoicePayload($invoice), 201);
    }

    public function reject(Request $request, InvoiceRequest $invoiceRequest): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('sell') && $user->canAccessBranch($invoiceRequest->branch_id), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->service->reject($invoiceRequest, $data['reason'], $user);

        return back()->with('status', __('تم رفض الطلب.'));
    }

    public function cancel(Request $request, InvoiceRequest $invoiceRequest): RedirectResponse
    {
        $this->service->cancel($invoiceRequest, $request->user());

        return back()->with('status', __('تم إلغاء الطلب.'));
    }

    public static function rules(): array
    {
        return [
            'cash_register_id' => ['required', 'integer'],
            'party_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
