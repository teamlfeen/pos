<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderPhoto;
use App\Services\WorkOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** أوامر الشغل للورش (إضافة workshop) */
class WorkOrderController extends Controller
{
    public function __construct(private readonly WorkOrderService $service) {}

    private function guard(Request $request): User
    {
        $u = $request->user();
        abort_unless($u->can('sell') || $u->can('request-invoice'), 403);

        return $u;
    }

    private function own(Request $request, WorkOrder $order): User
    {
        $u = $this->guard($request);
        abort_unless($order->establishment_id === $u->establishment_id && $u->branchIds()->contains($order->branch_id), 404);

        return $u;
    }

    public function index(Request $request): View
    {
        $u = $this->guard($request);
        $scoped = WorkOrder::where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds());
        $q = trim((string) $request->query('q'));
        $status = (string) $request->query('status', 'open');

        return view('work-orders.index', [
            'counts' => (clone $scoped)->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status'),
            'status' => $status,
            'orders' => (clone $scoped)->with('party:id,name,phone', 'technician:id,name', 'invoiceRequest:id,status,invoice_id')
                ->when($status === 'open', fn ($x) => $x->whereNotIn('status', ['delivered', 'cancelled']))
                ->when(isset(WorkOrder::STATUSES[$status]), fn ($x) => $x->where('status', $status))
                ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('number', 'like', "%{$q}%")->orWhere('item', 'like', "%{$q}%")->orWhere('identifier', 'like', "%{$q}%")
                    ->orWhere('customer_name', 'like', "%{$q}%")->orWhere('customer_phone', 'like', "%{$q}%")
                    ->orWhereHas('party', fn ($p) => $p->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%"))))
                ->latest('id')->paginate(25)->withQueryString(),
            'branches' => $u->establishment->branches()->whereIn('id', $u->branchIds())->orderBy('id')->get(['id', 'name']),
            'parties' => Party::where('establishment_id', $u->establishment_id)->where('is_customer', true)->orderBy('name')->get(['id', 'name', 'phone']),
            'technicians' => User::where('establishment_id', $u->establishment_id)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $u = $this->guard($request);
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'party_id' => ['nullable', 'integer'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'regex:/^(\+?966|0)?5\d{8}$/'],
            'item' => ['required', 'string', 'max:150'],
            'identifier' => ['nullable', 'string', 'max:60'],
            'problem' => ['required', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'estimate' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'promised_on' => ['nullable', 'date'],
            'technician_id' => ['nullable', 'integer'],
        ], ['customer_phone.regex' => __('يجب أن يكون الجوال رقمًا سعوديًا (05xxxxxxxx).')]);
        $order = $this->service->create($data, $u);

        return redirect()->route('work-orders.show', $order)->with('status', __('أُنشئ أمر الشغل :number.', ['number' => $order->number]));
    }

    public function show(Request $request, WorkOrder $order): View
    {
        $u = $this->own($request, $order);
        $order->load('party', 'technician:id,name', 'user:id,name', 'branch:id,name,code', 'photos.user:id,name', 'invoiceRequest.invoice');
        $products = Product::with('units')->where('establishment_id', $u->establishment_id)->where('is_active', true)->orderBy('name')->get();

        return view('work-orders.show', [
            'order' => $order,
            'products' => $products->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'price' => (float) $p->price, 'unit' => Product::unitLabel($p->unit),
                'units' => $p->units->map(fn ($x) => ['id' => $x->id, 'name' => $x->name, 'price' => $p->salePrice($x)])->values()])->values(),
            'technicians' => User::where('establishment_id', $u->establishment_id)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'registers' => CashRegister::with('openSession')->where('branch_id', $order->branch_id)->where('is_active', true)->orderBy('id')->get(),
        ]);
    }

    public function update(Request $request, WorkOrder $order): RedirectResponse
    {
        $u = $this->own($request, $order);
        $data = $request->validate([
            'report' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'estimate' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'promised_on' => ['nullable', 'date'],
            'technician_id' => ['nullable', 'integer'],
            'items' => ['sometimes', 'nullable', 'array', 'max:50'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
        ]);
        if ($request->has('lines')) {
            $data['items'] ??= [];
        }
        $this->service->update($order, $data, $u);

        return back()->with('status', __('حُفظ أمر الشغل.'));
    }

    public function status(Request $request, WorkOrder $order): RedirectResponse
    {
        $u = $this->own($request, $order);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(WorkOrder::STATUSES))]]);
        $this->service->setStatus($order, $data['status'], $u);

        return back()->with('status', __('صار الأمر «:status».', ['status' => __(WorkOrder::STATUSES[$data['status']])]));
    }

    public function invoice(Request $request, WorkOrder $order): RedirectResponse
    {
        $u = $this->own($request, $order);
        abort_unless($u->can('request-invoice') || $u->can('sell'), 403);
        $data = $request->validate(['cash_register_id' => ['required', 'integer']]);
        $req = $this->service->requestInvoice($order, (int) $data['cash_register_id'], $u);

        return back()->with('status', __('أُرسل طلب الفاتورة :number إلى الصندوق — يحصّله الكاشير من «طلبات الموظفين» في نقطة البيع.', ['number' => $req->number]));
    }

    public function photo(Request $request, WorkOrder $order): RedirectResponse
    {
        $u = $this->own($request, $order);
        $request->validate(['photos' => ['required', 'array', 'max:'.WorkOrderService::MAX_PHOTOS], 'photos.*' => ['image', 'max:8192'], 'caption' => ['nullable', 'string', 'max:120']],
            ['photos.*.image' => __('الملف ليس صورة صالحة (JPG أو PNG أو WebP).'), 'photos.*.max' => __('حجم الصورة أكبر من 8 ميجابايت.')]);
        foreach ($request->file('photos') as $f) {
            $this->service->addPhoto($order, $f, $request->input('caption'), $u);
        }

        return back()->with('status', __('أُضيفت الصور.'));
    }

    public function photoFile(Request $request, WorkOrder $order, WorkOrderPhoto $photo): Response
    {
        $this->own($request, $order);
        abort_unless($photo->work_order_id === $order->id && Storage::disk('local')->exists($photo->path), 404);

        return response(Storage::disk('local')->get($photo->path), 200, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, max-age=86400']);
    }

    public function photoDelete(Request $request, WorkOrder $order, WorkOrderPhoto $photo): RedirectResponse
    {
        $this->own($request, $order);
        abort_unless($photo->work_order_id === $order->id, 404);
        $this->service->deletePhoto($photo);

        return back()->with('status', __('حُذفت الصورة.'));
    }

    /** إيصال استلام للعميل (A5/حراري) */
    public function print(Request $request, WorkOrder $order): View
    {
        $this->own($request, $order);
        $order->load('party', 'branch', 'technician:id,name');

        return view('work-orders.print', ['order' => $order, 'est' => $request->user()->establishment]);
    }
}
