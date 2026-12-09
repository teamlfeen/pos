<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CashRegister;
use App\Models\InvoiceRequest;
use App\Models\Product;
use App\Services\BelowCost;
use App\Services\InvoiceRequestService;
use App\Services\PriceLists;
use App\Services\Pricing;
use App\Services\Promotions;
use App\Services\Tax;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** طلب إصدار فاتورة من التطبيق: الموظف يجهّز السلة ويرسلها لصندوق، والكاشير يحصّل ويصدر */
class InvoiceRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeRequests($request);
        $page = InvoiceRequest::with('cashRegister.branch', 'party:id,public_id,name', 'invoice')
            ->where('requested_by', $request->user()->id)
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->latest('id')->paginate(20);

        return response()->json([
            'data' => $page->getCollection()->map(fn ($r) => $this->payload($r))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function store(Request $request, InvoiceRequestService $service): JsonResponse
    {
        $this->authorizeRequests($request);
        $user = $request->user();
        $data = $request->validate([
            'cash_register_id' => ['required', 'integer', Rule::exists('cash_registers', 'id')->whereIn('branch_id', $user->branchIds()->all())->where('is_active', true)],
            'party_id' => ['nullable', 'integer', Rule::exists('parties', 'id')->where('establishment_id', $user->establishment_id)],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
        ], ['cash_register_id.exists' => __('الصندوق غير متاح لك.')]);
        if (! $user->can('discount')) {
            $data['items'] = array_map(fn ($i) => array_merge($i, ['discount' => 0]), $data['items']);
        }
        $req = $service->submit(CashRegister::with('branch')->findOrFail($data['cash_register_id']), $data, $user);

        return response()->json(['data' => $this->payload($req->fresh()->load('cashRegister.branch', 'party:id,public_id,name', 'invoice'))], 201);
    }

    public function show(Request $request, InvoiceRequest $invoiceRequest): JsonResponse
    {
        $this->own($request, $invoiceRequest);

        return response()->json(['data' => $this->payload($invoiceRequest->load('cashRegister.branch', 'party:id,public_id,name', 'invoice'))]);
    }

    public function cancel(Request $request, InvoiceRequest $invoiceRequest, InvoiceRequestService $service): JsonResponse
    {
        $this->own($request, $invoiceRequest);
        $service->cancel($invoiceRequest, $request->user());

        return response()->json(['data' => $this->payload($invoiceRequest->fresh()->load('cashRegister.branch', 'party:id,public_id,name', 'invoice'))]);
    }

    /** الطلب + تقدير الإجمالي بأسعار فرع الصندوق، وبعد التحصيل: رقم الفاتورة وروابطها */
    private function payload(InvoiceRequest $r): array
    {
        $register = $r->cashRegister;
        $est = $register->branch->establishment;
        $products = Product::with('units', 'branchPrices', 'taxRate')->whereIn('id', array_column($r->items, 'product_id'))->get()->keyBy('id');
        $total = 0;
        $running = Promotions::running($est->id, (int) $register->branch_id);
        $list = PriceLists::resolve($est->id, $r->party, (int) $register->branch_id);
        $belowMode = BelowCost::mode($est);
        $items = array_map(function ($i) use ($products, $register, $est, $running, $list, $belowMode, &$total) {
            $p = $products[$i['product_id']] ?? null;
            $unit = $p && ! empty($i['unit_id']) ? $p->units->firstWhere('id', (int) $i['unit_id']) : null;
            $price = $p ? $p->salePrice($unit, (int) $register->branch_id) : 0;
            // نفس قائمة الأسعار والعرض اللي بيطبقهم الصندوق عند الإصدار
            $listed = $p && $list ? $list->priceFor($p, $unit, (float) $i['quantity'], $price) : null;
            $price = $listed['price'] ?? $price;
            $promo = $p && ! ($listed && ! $list->with_promotions) ? Promotions::best($running, $p, (float) $i['quantity'], $price, $unit ? (float) $unit->factor : 1.0) : ['promotion' => null, 'discount' => 0.0];
            $promoDiscount = round(min($promo['discount'], max(0, (float) $i['quantity'] * $price - (float) ($i['discount'] ?? 0))), 2);
            $line = $p ? Pricing::line((float) $i['quantity'], $price, (float) ($i['discount'] ?? 0) + $promoDiscount, Tax::forSale($p, $est)['vat_rate'], (bool) $est->prices_include_vat) : ['line_total' => 0];
            $total += $line['line_total'];
            // السعر بعد الخصم أقل من التكلفة (TAS-3219): يعلّمه التطبيق قبل الإرسال، ويتصرف الصندوق حسب الإعداد
            $below = $p && $belowMode !== 'allow' ? (BelowCost::lines([['name' => $p->name, 'quantity' => (float) $i['quantity'], 'net' => $line['net'], 'line_total' => $line['line_total'],
                'discount' => $line['discount'], 'vat' => $line['vat'], 'unit_cost' => (float) $p->cost * ($unit ? (float) $unit->factor : 1.0)]])[0] ?? null) : null;

            return ['below_cost' => $below ? BelowCost::message($below) : null, 'product_id' => $i['product_id'], 'name' => $p?->name, 'unit_id' => $i['unit_id'] ?? null, 'unit' => $unit?->name ?? ($p ? Product::unitLabel($p->unit) : null),
                'quantity' => (float) $i['quantity'], 'price' => $price, 'discount' => (float) ($i['discount'] ?? 0), 'promotion' => $promoDiscount > 0 ? $promo['promotion']->name : null, 'promotion_discount' => $promoDiscount, 'line_total' => round($line['line_total'], 2)];
        }, $r->items);

        $inv = $r->invoice;
        // بعد الإصدار تُعرض أسطر الفاتورة كما صدرت: الكاشير قد يغيّر الأسعار أو يحوّل الطلب إلى أمر شغل، فلا تبقى أسطر الطلب مع إجمالي الفاتورة
        if ($inv) {
            $items = $inv->items()->with('product:id,unit')->orderBy('id')->get()->map(fn ($l) => [
                'below_cost' => null, 'product_id' => $l->product_id, 'name' => $l->name, 'unit_id' => $l->product_unit_id,
                'unit' => $l->unit_name ?: ($l->product ? Product::unitLabel($l->product->unit) : null),
                // السعر كما يراه الموظف في الطلب: شامل الضريبة حين أسعار المنشأة شاملة
                'quantity' => (float) $l->quantity, 'price' => round((float) $l->unit_price * ($est->prices_include_vat ? 1 + (float) $l->vat_rate / 100 : 1), 2), 'discount' => (float) $l->discount,
                'promotion' => null, 'promotion_discount' => 0.0, 'line_total' => round((float) $l->line_total, 2),
            ])->all();
        }

        return [
            'id' => $r->id, 'key' => $r->public_id, 'number' => $r->number, 'status' => $r->status, 'status_label' => InvoiceRequest::STATUSES[$r->status] ?? $r->status,
            'cash_register' => ['id' => $register->id, 'name' => $register->name, 'branch' => $register->branch->only(['id', 'code', 'name'])],
            'party' => $r->party?->only(['id', 'name']),
            'notes' => $r->notes, 'reject_reason' => $r->reject_reason,
            'items' => $items, 'estimated_total' => round($total, 2), 'below_cost_mode' => $belowMode,
            'created_at' => $r->created_at?->toIso8601String(), 'processed_at' => $r->processed_at?->toIso8601String(),
            'invoice' => $inv ? [
                'id' => $inv->id, 'key' => $inv->public_id, 'number' => $inv->number, 'total' => (float) $inv->total, 'vat' => (float) $inv->vat,
                'public_url' => \App\Support\StoreDomain::route('invoices.public', $inv->public_token),
                'pdf_url' => \App\Support\StoreDomain::route('invoices.public.pdf', $inv->public_token),
            ] : null,
        ];
    }

    private function authorizeRequests(Request $request): void
    {
        abort_unless($request->user()->can('request-invoice'), 403, __('ليست لديك صلاحية طلب الفواتير.'));
    }

    private function own(Request $request, InvoiceRequest $r): void
    {
        abort_unless($r->requested_by === $request->user()->id || ($request->user()->can('sell') && $r->establishment_id === $request->user()->establishment_id), 403);
    }
}
