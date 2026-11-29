<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductRecall;
use App\Models\ProductRecallContact;
use App\Models\WarrantyAgent;
use App\Services\RecallService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** استدعاء المنتجات: إنشاء الاستدعاء، متابعة التواصل مع العملاء المتأثرين، والمخزون المحجوز */
class RecallController extends Controller
{
    public function __construct(private RecallService $recalls) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('stock') || $user->can('sell'), 403);
        $estId = $user->establishment_id;
        $status = in_array($request->query('status'), ['open', 'closed'], true) ? $request->query('status') : null;
        $base = ProductRecall::where('establishment_id', $estId);

        return view('recalls.index', [
            'recalls' => (clone $base)->with('product:id,public_id,name,sku', 'agent:id,public_id,name')
                ->withCount(['contacts', 'contacts as pending_count' => fn ($q) => $q->where('status', 'pending'), 'contacts as done_count' => fn ($q) => $q->whereIn('status', ['returned', 'resolved'])])
                ->when($status, fn ($q) => $q->where('status', $status))->latest('id')->paginate(20)->withQueryString(),
            'counts' => ['all' => (clone $base)->count(), 'open' => (clone $base)->where('status', 'open')->count(), 'closed' => (clone $base)->where('status', 'closed')->count()],
            'pending' => ProductRecallContact::whereHas('recall', fn ($q) => $q->where('establishment_id', $estId)->where('status', 'open'))->where('status', 'pending')->count(),
            'status' => $status,
            'products' => Product::where('establishment_id', $estId)->whereNull('parent_id')->where('type', 'stock')->orderBy('name')->get(['id', 'public_id', 'name', 'sku', 'track_batches', 'track_serials', 'warranty_agent_id']),
            'agents' => WarrantyAgent::where('establishment_id', $estId)->where('is_active', true)->orderBy('name')->get(['id', 'public_id', 'name']),
            'defaultMessage' => RecallService::defaultMessage(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('stock'), 403);
        $estId = $request->user()->establishment_id;
        $data = $request->validate([
            'product_id' => ['required', Rule::exists('products', 'id')->where('establishment_id', $estId)->whereNull('parent_id')],
            'reason' => ['required', Rule::in(array_keys(ProductRecall::REASONS))],
            'action' => ['required', Rule::in(array_keys(ProductRecall::ACTIONS))],
            'description' => ['nullable', 'string', 'max:2000'],
            'batches' => ['nullable', 'string', 'max:2000'],
            'serials' => ['nullable', 'string', 'max:20000'],
            'sold_from' => ['nullable', 'date'],
            'sold_to' => ['nullable', 'date', 'after_or_equal:sold_from'],
            'warranty_agent_id' => ['nullable', Rule::exists('warranty_agents', 'id')->where('establishment_id', $estId)],
            'message' => ['nullable', 'string', 'max:1000'],
        ], ['product_id.required' => __('اختر الصنف المستدعى.'), 'sold_to.after_or_equal' => __('تاريخ النهاية قبل البداية.')]);
        $list = fn (?string $v) => collect(preg_split('/[\s,،;]+/u', (string) $v))->map(fn ($x) => trim($x))->filter()->unique()->values()->all() ?: null;
        $data['batches'] = $list($data['batches'] ?? null);
        $data['serials'] = $list($data['serials'] ?? null);
        $data['block_sales'] = $request->boolean('block_sales');
        $recall = $this->recalls->create($data, $estId, $request->user()->id);

        return redirect()->route('recalls.show', $recall)->with('status', __('تم إنشاء الاستدعاء :number — :count عميل متأثر.', ['number' => $recall->number, 'count' => $recall->contacts()->count()]));
    }

    /** دفعات الصنف وقطعه المرقمة المباعة — لاختيار نطاق الاستدعاء من التتبع المسجل */
    public function tracking(Request $request, Product $product): JsonResponse
    {
        abort_unless($request->user()->can('stock'), 403);
        abort_unless($product->establishment_id === $request->user()->establishment_id && $product->parent_id === null, 404);

        return response()->json($this->recalls->tracking($product));
    }

    public function show(Request $request, ProductRecall $recall): View
    {
        $this->own($request, $recall);
        $recall->load('product.establishment', 'agent', 'creator');
        $contacts = $recall->contacts()->with('party:id,public_id,name,phone', 'invoice:id,public_id,number,issued_at,buyer_name,public_token', 'item:id,name', 'creditNote:id,public_id,number')
            ->when(array_key_exists($request->query('c'), ProductRecall::CONTACT_STATUSES), fn ($q) => $q->where('status', $request->query('c')))
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'contacted' THEN 1 WHEN 'returned' THEN 2 WHEN 'unreachable' THEN 3 ELSE 4 END")->orderBy('id')->get();

        return view('recalls.show', [
            'recall' => $recall, 'contacts' => $contacts,
            'byStatus' => $recall->contacts()->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status'),
            'stock' => $this->recalls->stock($recall, collect($request->user()->branchIds())->all()),
            'wa' => fn ($c) => $this->recalls->whatsappUrl($recall, $c),
        ]);
    }

    public function contact(Request $request, ProductRecall $recall, ProductRecallContact $contact): RedirectResponse
    {
        $this->own($request, $recall);
        abort_unless($contact->product_recall_id === $recall->id, 404);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(ProductRecall::CONTACT_STATUSES))], 'note' => ['nullable', 'string', 'max:255']]);
        $contact->update($data + ['updated_by' => $request->user()->id, 'contacted_at' => $data['status'] === 'pending' ? null : ($contact->contacted_at ?? now())]);

        return back()->with('status', __('تم تحديث حالة العميل.'));
    }

    public function refresh(Request $request, ProductRecall $recall): RedirectResponse
    {
        $this->own($request, $recall, true);
        $n = $this->recalls->sync($recall);

        return back()->with('status', $n ? __('أُضيف :count عميل متأثر جديد.', ['count' => $n]) : __('لا يوجد عملاء جدد متأثرين.'));
    }

    public function toggle(Request $request, ProductRecall $recall): RedirectResponse
    {
        $this->own($request, $recall, true);
        $open = ! $recall->isOpen();
        $recall->update(['status' => $open ? 'open' : 'closed', 'closed_at' => $open ? null : now()]);

        return back()->with('status', $open ? __('تمت إعادة فتح الاستدعاء.') : ($recall->block_sales ? __('تم إغلاق الاستدعاء — عاد البيع متاحًا.') : __('تم إغلاق الاستدعاء.')));
    }

    private function own(Request $request, ProductRecall $recall, bool $manage = false): void
    {
        $u = $request->user();
        abort_unless($recall->establishment_id === $u->establishment_id && ($manage ? $u->can('stock') : ($u->can('stock') || $u->can('sell'))), 403);
    }
}
