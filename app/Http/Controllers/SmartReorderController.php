<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Services\SmartReorder;
use App\Services\StockPlanning;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SmartReorderController extends Controller
{
    public function __construct(private readonly SmartReorder $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $est = $user->establishment;
        $settings = SmartReorder::settings($est);
        $locations = Location::with('branch')->whereIn('branch_id', $user->branchIds())->where('is_active', true)->orderBy('branch_id')->orderBy('id')->get();
        $loc = $locations->firstWhere('id', (int) $request->query('location'));
        $target = isset(StockPlanning::TARGETS[(int) $request->query('target')]) ? (int) $request->query('target') : $settings['target'];
        $result = $this->service->proposals($est->id, $loc ? collect([$loc->id]) : $locations->pluck('id'), $target);

        return view('smart-reorder', [
            'groups' => $result['groups'], 'drafted' => $result['drafted'], 'locations' => $locations, 'location' => $loc, 'target' => $target,
            'settings' => $settings, 'canSettings' => $user->can('settings'),
            'suppliers' => Party::where('establishment_id', $est->id)->where('is_supplier', true)->orderBy('name')->get(['id', 'public_id', 'name', 'code', 'phone']),
            'drafts' => PurchaseOrder::with('supplier', 'location')->where('establishment_id', $est->id)->whereIn('branch_id', $user->branchIds())
                ->whereIn('source', ['smart', 'auto'])->where('status', 'draft')->latest('id')->get(),
        ]);
    }

    /** أمر شراء لمورد واحد (بالكميات المعدلة)، ومع then=send يرسله ويفتح واتساب */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer'], 'location_id' => ['required', 'integer'],
            'qty' => ['required', 'array'], 'qty.*' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'pick' => ['nullable', 'array'],
        ]);
        $picked = array_map('intval', (array) ($data['pick'] ?? []));
        $qty = collect($data['qty'])->filter(fn ($v, $pid) => in_array((int) $pid, $picked, true))->all();
        $po = $this->service->create($request->user(), (int) $data['supplier_id'], (int) $data['location_id'], $qty);

        return $this->after($request, collect([$po]));
    }

    /**
     * «إنشاء المسودات» من المراجعة: lines[<location>:<product>][pick|qty|supplier_id]، وonly=<supplier>:<location> لمورد واحد.
     * الكميات المعدلة والمستبعد والمورد المختار للأصناف بلا مورد تُطبّق كلها في خطوة واحدة.
     */
    public function drafts(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lines' => ['required', 'array', 'max:2000'], 'lines.*.pick' => ['nullable', 'boolean'],
            'lines.*.qty' => ['nullable', 'numeric', 'min:0', 'max:9999999'], 'lines.*.supplier_id' => ['nullable', 'integer'],
            'only' => ['nullable', 'regex:/^\d+:\d+$/'], 'send' => ['nullable', 'regex:/^\d+:\d+$/'], 'save_preferred' => ['nullable', 'boolean'],
        ]);
        $only = $data['send'] ?? $data['only'] ?? null;
        if (isset($data['send'])) {
            $request->merge(['then' => 'send']);
        }
        $lines = collect($data['lines'])
            ->filter(fn ($l, $k) => preg_match('/^\d+:\d+$/', (string) $k) && ! empty($l['pick']))
            ->filter(fn ($l, $k) => ! $only || ((int) ($l['supplier_id'] ?? 0)).':'.explode(':', (string) $k)[0] === $only)
            ->all();
        $result = $this->service->createDrafts($request->user(), $lines, (bool) ($data['save_preferred'] ?? false));

        $back = $this->after($request, $result['orders']);

        return $result['skipped'] ? $back->with('warning', __('تُرك :n صنف بلا مورد أو طُلب قبل قليل.', ['n' => $result['skipped']])) : $back;
    }

    public function storeAll(Request $request): RedirectResponse
    {
        $locations = Location::whereIn('branch_id', $request->user()->branchIds())->where('is_active', true)->pluck('id');
        $loc = (int) $request->input('location');
        $pos = $this->service->createAll($request->user(), $loc && $locations->contains($loc) ? collect([$loc]) : $locations);
        if ($pos->isEmpty()) {
            return back()->withErrors(['smart' => __('لا توجد أصناف لها مورد وتحتاج إلى طلب.')]);
        }

        return $this->after($request, $pos);
    }

    public function send(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        abort_unless($purchaseOrder->establishment_id === $request->user()->establishment_id && $request->user()->branchIds()->contains($purchaseOrder->branch_id), 404);
        $wa = $this->service->send($purchaseOrder);

        return $wa ? back()->with('wa', ['number' => $purchaseOrder->number, 'url' => $wa])
            : back()->with('status', __('أمر الشراء :number أصبح «مرسل» للمورد. لا يوجد جوال للمورد — شارك الرابط من صفحة الأمر.', ['number' => $purchaseOrder->number]));
    }

    /** تحديد المورد المفضل لصنف من مجموعة «بدون مورد» */
    public function assign(Request $request): RedirectResponse
    {
        $estId = $request->user()->establishment_id;
        $data = $request->validate([
            'product_id' => ['required', Rule::exists('products', 'id')->where('establishment_id', $estId)],
            'supplier_id' => ['required', Rule::exists('parties', 'id')->where('establishment_id', $estId)->where('is_supplier', true)],
        ], ['supplier_id.required' => __('اختر المورد.')]);
        $p = Product::findOrFail($data['product_id']);
        if ($p->madeInHouse()) {
            throw ValidationException::withMessages(['supplier_id' => __('الصنف الذي تحضّره بنفسك لا مورّد له: احذف المورّد، أو اختر «يُشترى من مورّد».')]);
        }
        $p->update(['preferred_supplier_id' => $data['supplier_id']]);

        return back()->with('status', __('أصبح «:product» يُطلب من :supplier.', ['product' => $p->name, 'supplier' => Party::find($data['supplier_id'])->name]));
    }

    public function settings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        $data = $request->validate(['mode' => ['required', Rule::in(array_keys(SmartReorder::MODES))], 'target' => ['required', Rule::in(array_keys(StockPlanning::TARGETS))]]);
        $est = $request->user()->establishment;
        $est->update(['settings' => array_merge($est->settings ?? [], ['smart_reorder' => ['mode' => $data['mode'], 'target' => (int) $data['target']]])]);

        return back()->with('status', __('تم حفظ إعداد الطلبيات الذكية.'));
    }

    private function after(Request $request, $pos): RedirectResponse
    {
        if ($request->input('then') === 'send' && $pos->count() === 1) {
            return $this->send($request, $pos->first());
        }

        return redirect()->route('smart-reorder.index', array_filter($request->only('location', 'target')))
            ->with('status', $pos->count() === 1 ? __('تم إنشاء أمر الشراء :number (مسودة) — راجعه وأرسله للمورد.', ['number' => $pos->first()->number]) : __('تم إنشاء :count مسودة أوامر شراء — أرسلها للموردين من «بانتظار الإرسال».', ['count' => $pos->count()]));
    }
}
