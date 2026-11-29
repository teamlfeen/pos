<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CashRegister;
use App\Models\Quotation;
use App\Services\QuotationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** عرض سعر من التطبيق: الموظف يجهّز السلة ويرسل للعميل رابط العرض (واتساب/QR)، والعميل يقبل من جواله */
class QuotationController extends Controller
{
    public function __construct(private readonly QuotationService $service) {}

    public function index(Request $request): JsonResponse
    {
        $u = $this->authorizeQuotes($request);
        $page = Quotation::with('party:id,public_id,name,phone', 'branch:id,public_id,code,name')
            ->where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds())
            ->when(! $request->boolean('all'), fn ($q) => $q->where('user_id', $u->id))
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->latest('id')->paginate(20);

        return response()->json([
            'data' => $page->getCollection()->map(fn ($q) => $this->payload($q, false))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $u = $this->authorizeQuotes($request);
        $data = $request->validate([
            'cash_register_id' => ['required', 'integer', Rule::exists('cash_registers', 'id')->whereIn('branch_id', $u->branchIds()->all())],
            'party_id' => ['nullable', 'integer', Rule::exists('parties', 'id')->where('establishment_id', $u->establishment_id)],
            'buyer_name' => ['nullable', 'required_without:party_id', 'string', 'max:150'],
            'buyer_phone' => ['nullable', 'string', 'max:30'],
            'valid_days' => ['nullable', 'integer', 'min:1', 'max:180'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'send' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
        ], ['buyer_name.required_without' => __('اختر العميل أو اكتب اسمه.')]);
        if (! $u->can('discount')) {
            $data['items'] = array_map(fn ($i) => array_merge($i, ['discount' => 0]), $data['items']);
        }
        $register = CashRegister::findOrFail($data['cash_register_id']);
        $est = $u->establishment;
        $q = $this->service->save(null, $data + [
            'branch_id' => $register->branch_id,
            'location_id' => $register->location_id,
            'valid_until' => now(config('app.display_timezone'))->addDays((int) ($data['valid_days'] ?? ($est->settings['quote_valid_days'] ?? 15)))->toDateString(),
            'terms' => $est->settings['quote_terms'] ?? null,
        ], $u);
        if ($data['send'] ?? true) {
            $this->service->markSent($q);
        }

        return response()->json(['data' => $this->payload($q->fresh())], 201);
    }

    public function show(Request $request, Quotation $quotation): JsonResponse
    {
        $this->own($request, $quotation);

        return response()->json(['data' => $this->payload($quotation)]);
    }

    public function send(Request $request, Quotation $quotation): JsonResponse
    {
        $this->own($request, $quotation);
        $this->service->markSent($quotation);

        return response()->json(['data' => $this->payload($quotation->fresh())]);
    }

    private function payload(Quotation $q, bool $items = true): array
    {
        $q->loadMissing('party:id,public_id,name,phone', 'branch:id,public_id,code,name', 'items');
        $st = $q->displayStatus();
        $public = $q->status !== 'draft';

        return [
            'id' => $q->id, 'key' => $q->public_id, 'number' => $q->number, 'order_number' => $q->order_number,
            'status' => $st, 'status_label' => Quotation::STATUSES[$st] ?? $st,
            'customer' => ['id' => $q->party_id, 'name' => $q->customerName(), 'phone' => $q->customerPhone()],
            'branch' => $q->branch->only(['id', 'code', 'name']),
            'issued_on' => $q->issued_on?->toDateString(), 'valid_until' => $q->valid_until?->toDateString(),
            'subtotal' => (float) $q->subtotal, 'discount' => (float) $q->discount, 'vat' => (float) $q->vat, 'total' => (float) $q->total,
            'notes' => $q->notes,
            'accepted_at' => $q->accepted_at?->toIso8601String(), 'accepted_via' => $q->accepted_via,
            'public_url' => $public ? \App\Support\StoreDomain::route('quotations.public', $q->public_token) : null,
            'pdf_url' => $public ? \App\Support\StoreDomain::route('quotations.public.pdf', $q->public_token) : null,
            'whatsapp_url' => $public ? $q->whatsappUrl() : null,
            'items' => $items ? $q->items->map(fn ($i) => [
                'product_id' => $i->product_id, 'name' => $i->name, 'unit' => $i->unit_name, 'quantity' => (float) $i->quantity,
                'price' => (float) $i->list_price, 'discount' => (float) $i->discount, 'promotion' => $i->promotion_name,
                'promotion_discount' => (float) $i->promotion_discount, 'line_total' => (float) $i->line_total,
            ])->values() : null,
            'created_at' => $q->created_at?->toIso8601String(),
        ];
    }

    private function authorizeQuotes(Request $request)
    {
        abort_unless($request->user()->can('quote'), 403, __('ليست لديك صلاحية عروض الأسعار.'));

        return $request->user();
    }

    private function own(Request $request, Quotation $q): void
    {
        $u = $this->authorizeQuotes($request);
        abort_unless($q->establishment_id === $u->establishment_id && $u->canAccessBranch($q->branch_id), 404);
    }
}
