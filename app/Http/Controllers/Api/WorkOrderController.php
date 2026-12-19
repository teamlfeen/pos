<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CashRegister;
use App\Models\Location;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderPhoto;
use App\Services\WorkOrderService;
use App\Support\Addons;
use App\Support\BranchBrand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * موظف المعاينة في تطبيق الموظف (TAS-3285): يستقبل السيارة ويفتح أمر الشغل من الجوال،
 * ويعبّئ الفحص (العداد والوقود وقائمة الفحص والأضرار على الرسمة)، ويصوّر كل جهة، ويأخذ توقيع العميل، ويرسل له تقرير الفحص.
 * المنطق كله في WorkOrderService كصفحة أوامر الشغل في الموقع.
 */
class WorkOrderController extends Controller
{
    /** المستخدم الحالي استقبال فقط (صلاحية intake بلا بيع ولا طلب فاتورة): لا يرى الأسعار ولا يطلب الفاتورة ولا يغيّر الحالة */
    private bool $intakeOnly = false;

    /** ما لا يعدّله موظف الاستقبال */
    private const PRICED = ['items', 'estimate', 'report', 'technician_id', 'promised_on'];

    public function __construct(private readonly WorkOrderService $service) {}

    private function guard(Request $request): User
    {
        $u = $request->user();
        abort_unless(Addons::on($u->establishment, 'workshop'), 403, __('إضافة الورشة وأوامر الشغل غير مفعّلة.'));
        $full = $u->can('sell') || $u->can('request-invoice');
        abort_unless($full || $u->can('intake'), 403, __('ليست لديك صلاحية أوامر الشغل.'));
        $this->intakeOnly = ! $full;

        return $u;
    }

    /** إجراء لا يملكه موظف الاستقبال */
    private function full(): void
    {
        abort_if($this->intakeOnly, 403, __('هذا الإجراء ليس من صلاحية موظف الاستقبال.'));
    }

    private function own(Request $request, WorkOrder $order): User
    {
        $u = $this->guard($request);
        abort_unless($order->establishment_id === $u->establishment_id && $u->branchIds()->contains($order->branch_id), 404);

        return $u;
    }

    /** ما يحتاجه نموذج الاستلام: الفروع ومراكز الصيانة، والأنواع، والوقود، وقائمة الفحص وحالاتها، والمناظر، والملحقات، والفنيون، والصناديق */
    public function meta(Request $request): JsonResponse
    {
        $u = $this->guard($request);
        $pairs = fn (array $a) => collect($a)->map(fn ($label, $key) => ['key' => $key, 'label' => __($label)])->values();
        $views = fn (string $kind) => collect(WorkOrder::svgFor($kind))->map(fn ($s, $v) => ['key' => $v, 'label' => WorkOrder::viewLabel($v), 'view_box' => $s[0], 'svg' => $s[1]])->values();
        // نموذج الاستلام لكل نوع (TAS-3286): قائمة الفحص والرسمة والملحقات وتسمية المعرّف. checks وviews في الجذر للسيارة (توافق التطبيق 1.2)
        $byKind = collect(['vehicle', 'device'])->mapWithKeys(fn ($k) => [$k => [
            'item_label' => __($k === 'vehicle' ? 'المركبة' : 'الجهاز المستلم'),
            'identifier_label' => __($k === 'vehicle' ? 'رقم اللوحة' : 'الرقم التسلسلي / IMEI'),
            'checks' => $pairs(WorkOrder::checksFor($k)),
            'views' => $views($k),
            'accessories' => array_map(fn ($a) => __($a), WorkOrder::ACCESSORIES[$k]),
            'odometer' => $k === 'vehicle', 'fuel' => $k === 'vehicle', 'passcode' => $k === 'device',
        ]]);

        return response()->json(['data' => [
            'by_kind' => $byKind,
            'default_kind' => WorkOrder::defaultKind($u->establishment),
            'kinds' => $pairs(WorkOrder::KINDS),
            'statuses' => $pairs(WorkOrder::STATUSES),
            'fuel' => array_map(fn ($l) => __($l), WorkOrder::FUEL),
            'checks' => $pairs(WorkOrder::CHECKS),
            'check_states' => $pairs(WorkOrder::CHECK_STATES),
            'views' => $views('vehicle'),
            'photo_stages' => $pairs(WorkOrder::PHOTO_STAGES),
            'accessories' => collect(WorkOrder::ACCESSORIES)->map(fn ($l) => array_map(fn ($a) => __($a), $l)),
            'task_types' => $pairs(WorkOrder::TASK_TYPES),
            'branches' => $u->establishment->branches()->whereIn('id', $u->branchIds())->orderBy('id')->get(['id', 'code', 'name']),
            'centers' => Location::whereIn('branch_id', $u->branchIds())->where('type', 'service_center')->where('is_active', true)->orderBy('id')->get(['id', 'branch_id', 'name', 'service_kind']),
            'technicians' => User::where('establishment_id', $u->establishment_id)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'max_photos' => WorkOrderService::MAX_PHOTOS,
        ]]);
    }

    public function index(Request $request): JsonResponse
    {
        $u = $this->guard($request);
        $status = (string) $request->query('status', 'open');
        $q = trim((string) $request->query('q'));
        $page = WorkOrder::with('party:id,public_id,name,phone', 'branch:id,public_id,code,name', 'invoiceRequest:id,public_id,status,invoice_id')
            ->where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds())
            ->when($status === 'open', fn ($x) => $x->whereNotIn('status', ['delivered', 'cancelled']))
            ->when(isset(WorkOrder::STATUSES[$status]), fn ($x) => $x->where('status', $status))
            ->when($request->boolean('mine'), fn ($x) => $x->where('user_id', $u->id))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('number', 'like', "%{$q}%")->orWhere('item', 'like', "%{$q}%")->orWhere('identifier', 'like', "%{$q}%")
                ->orWhere('customer_name', 'like', "%{$q}%")->orWhere('customer_phone', 'like', "%{$q}%")
                ->orWhereHas('party', fn ($p) => $p->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%"))))
            ->latest('id')->paginate(20);

        return response()->json([
            'data' => $page->getCollection()->map(fn ($o) => $this->payload($o, false))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $u = $this->guard($request);
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'location_id' => ['nullable', 'integer'],
            'kind' => ['nullable', Rule::in(array_keys(WorkOrder::KINDS))],
            'party_id' => ['nullable', 'integer'],
            'customer_name' => ['nullable', 'required_without:party_id', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'regex:/^(\+?966|0)?5\d{8}$/'],
            'item' => ['required', 'string', 'max:150'],
            'identifier' => ['nullable', 'string', 'max:60'],
            'problem' => ['required', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'estimate' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'promised_on' => ['nullable', 'date'],
            'technician_id' => ['nullable', 'integer'],
            ...self::intakeRules(),
        ], ['customer_phone.regex' => __('يجب أن يكون الجوال رقمًا سعوديًا (05xxxxxxxx).'), 'customer_name.required_without' => __('اختر العميل أو اكتب اسمه.')]);
        if ($this->intakeOnly) {
            $data = array_diff_key($data, array_flip(self::PRICED));
        }
        $order = $this->service->create($data, $u);

        return response()->json(['data' => $this->payload($order->fresh())], 201);
    }

    public function show(Request $request, WorkOrder $order): JsonResponse
    {
        $this->own($request, $order);

        return response()->json(['data' => $this->payload($order)]);
    }

    /** تعديل بيانات الاستلام والفحص، وتقرير الفني، والقطع والأجور (قبل طلب الفاتورة) */
    public function update(Request $request, WorkOrder $order): JsonResponse
    {
        $u = $this->own($request, $order);
        $data = $request->validate([
            'item' => ['sometimes', 'required', 'string', 'max:150'],
            'identifier' => ['sometimes', 'nullable', 'string', 'max:60'],
            'problem' => ['sometimes', 'required', 'string', 'max:2000'],
            'report' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'estimate' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999'],
            'promised_on' => ['sometimes', 'nullable', 'date'],
            'technician_id' => ['sometimes', 'nullable', 'integer'],
            ...self::intakeRules(),
            'items' => ['sometimes', 'nullable', 'array', 'max:50'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'items.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
        ]);
        abort_if(! $order->isOpen(), 422, __('الأمر مغلق.'));
        if ($this->intakeOnly && array_intersect_key($data, array_flip(self::PRICED))) {
            $this->full();
        }
        $this->service->update($order, $data, $u);

        return response()->json(['data' => $this->payload($order->fresh())]);
    }

    public function status(Request $request, WorkOrder $order): JsonResponse
    {
        $u = $this->own($request, $order);
        $this->full();
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(WorkOrder::STATUSES))]]);
        $this->service->setStatus($order, $data['status'], $u);

        return response()->json(['data' => $this->payload($order->fresh())]);
    }

    /** صورة من الكاميرا لجهة من السيارة (stage=intake عند الاستلام) مع ملاحظة */
    public function photo(Request $request, WorkOrder $order): JsonResponse
    {
        $u = $this->own($request, $order);
        $data = $request->validate([
            'photo' => ['required', 'image', 'max:8192'],
            'caption' => ['nullable', 'string', 'max:120'],
            'stage' => ['nullable', Rule::in(array_keys(WorkOrder::PHOTO_STAGES))],
        ], ['photo.image' => __('الملف ليس صورة صالحة (JPG أو PNG أو WebP).'), 'photo.max' => __('حجم الصورة أكبر من 8 ميجابايت.')]);
        $photo = $this->service->addPhoto($order, $request->file('photo'), $data['caption'] ?? null, $u, $data['stage'] ?? 'intake');

        return response()->json(['data' => $this->photoPayload($order, $photo)], 201);
    }

    public function photoFile(Request $request, WorkOrder $order, WorkOrderPhoto $photo): Response
    {
        $this->own($request, $order);
        abort_unless($photo->work_order_id === $order->id && Storage::disk('local')->exists($photo->path), 404);

        return response(Storage::disk('local')->get($photo->path), 200, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, max-age=86400']);
    }

    public function photoDelete(Request $request, WorkOrder $order, WorkOrderPhoto $photo): JsonResponse
    {
        $this->own($request, $order);
        abort_unless($photo->work_order_id === $order->id, 404);
        $this->service->deletePhoto($photo);

        return response()->json(['data' => $this->payload($order->fresh())]);
    }

    /** توقيع العميل على حالة الاستلام: الاسم وصورة التوقيع (PNG)، أو undo للتراجع */
    public function sign(Request $request, WorkOrder $order): JsonResponse
    {
        $u = $this->own($request, $order);
        if ($request->boolean('undo')) {
            $this->service->approve($order, null, $u);

            return response()->json(['data' => $this->payload($order->fresh())]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'signature' => ['required', 'string', 'max:700000'],
        ], ['name.required' => __('اكتب اسم من وقّع.'), 'signature.required' => __('اطلب من العميل التوقيع.')]);
        $this->service->approve($order, $data['name'], $u, $data['signature']);

        return response()->json(['data' => $this->payload($order->fresh())]);
    }

    /** رابط تقرير الفحص للعميل (صفحة وPDF) ورسالة واتساب جاهزة لجواله */
    public function share(Request $request, WorkOrder $order): JsonResponse
    {
        $this->own($request, $order);
        $url = $this->service->reportLink($order);
        $order->loadMissing('branch.establishment', 'party');
        $brand = BranchBrand::name($order->branch, $order->branch->establishment);
        $text = __($order->kind === 'vehicle' ? 'مرحبًا، هذا تقرير فحص :item عند استلامها في :brand (أمر الشغل :number): :url' : 'مرحبًا، هذا تقرير فحص :item عند استلامه في :brand (أمر الشغل :number): :url',['item' => $order->item, 'brand' => $brand, 'number' => $order->number, 'url' => $url]);
        $phone = $order->phone() ? preg_replace('/^0/', '966', preg_replace('/\D/', '', $order->phone())) : null;

        return response()->json(['data' => [
            'url' => $url, 'pdf_url' => $order->reportUrl(true), 'text' => $text,
            'whatsapp_url' => 'https://wa.me/'.($phone ?? '').'?text='.rawurlencode($text),
        ]]);
    }

    /** طلب الفاتورة إلى صندوق في فرع الأمر (يُحصَّل من نقطة البيع أو من جهاز الكاشير) */
    public function invoice(Request $request, WorkOrder $order): JsonResponse
    {
        $u = $this->own($request, $order);
        $this->full();
        $data = $request->validate(['cash_register_id' => ['required', 'integer']]);
        $req = $this->service->requestInvoice($order, (int) $data['cash_register_id'], $u);

        return response()->json(['data' => $this->payload($order->fresh()) + ['invoice_request' => ['id' => $req->id, 'number' => $req->number, 'status' => $req->status]]], 201);
    }

    /** حقول الاستلام والفحص (تُنظَّف في WorkOrderService::intake) */
    private static function intakeRules(): array
    {
        return [
            'intake' => ['sometimes', 'nullable', 'array'],
            'intake.odometer' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'intake.fuel' => ['nullable', 'integer', 'min:0', 'max:8'],
            'intake.passcode' => ['nullable', 'string', 'max:40'],
            'intake.condition' => ['nullable', 'string', 'max:1000'],
            'intake.accessories' => ['nullable', 'array', 'max:30'],
            'intake.accessories.*' => ['nullable', 'string', 'max:60'],
            'intake.damage' => ['nullable', 'array', 'max:40'],
            'intake.damage.*.v' => ['required', Rule::in(array_keys(WorkOrder::VIEWS + WorkOrder::DEVICE_VIEWS))],
            'intake.damage.*.x' => ['required', 'numeric', 'min:0', 'max:100'],
            'intake.damage.*.y' => ['required', 'numeric', 'min:0', 'max:100'],
            'intake.damage.*.note' => ['nullable', 'string', 'max:120'],
            'intake.checks' => ['nullable', 'array', 'max:'.max(count(WorkOrder::CHECKS), count(WorkOrder::DEVICE_CHECKS))],
            'intake.checks.*.s' => ['required', Rule::in(array_keys(WorkOrder::CHECK_STATES))],
            'intake.checks.*.note' => ['nullable', 'string', 'max:120'],
        ];
    }

    private function photoPayload(WorkOrder $order, WorkOrderPhoto $p): array
    {
        return ['id' => $p->id, 'key' => $p->public_id, 'stage' => $p->stage, 'caption' => $p->caption, 'url' => url('/api/v1/work-orders/'.$order->public_id.'/photos/'.$p->public_id), 'created_at' => $p->created_at?->toIso8601String()];
    }

    private function payload(WorkOrder $o, bool $full = true): array
    {
        $o->loadMissing('party:id,public_id,name,phone', 'branch:id,public_id,code,name', 'invoiceRequest:id,public_id,number,status,invoice_id');
        $base = [
            'id' => $o->id, 'key' => $o->public_id, 'number' => $o->number, 'queue_no' => $o->queue_no, 'kind' => $o->kind,
            'status' => $o->status, 'status_label' => __(WorkOrder::STATUSES[$o->status] ?? $o->status), 'next' => $this->intakeOnly ? [] : (WorkOrder::NEXT[$o->status] ?? []),
            'customer' => ['id' => $o->party_id, 'name' => $o->customerLabel(), 'phone' => $o->phone()],
            'branch' => $o->branch->only(['id', 'code', 'name']),
            'item' => $o->item, 'identifier' => $o->identifier, 'problem' => $o->problem,
            'approved' => (bool) $o->approved_at,
            'invoice_request' => $o->invoiceRequest ? ['id' => $o->invoiceRequest->id, 'number' => $o->invoiceRequest->number, 'status' => $o->invoiceRequest->status, 'invoice_id' => $o->invoiceRequest->invoice_id] : null,
            'created_at' => $o->created_at?->toIso8601String(),
        ];
        if (! $full) {
            return $base;
        }
        $o->loadMissing('photos', 'technician:id,public_id,name', 'establishment');
        $intake = [
            'intake' => (object) ($o->intake ?? []),
            'approved_name' => $o->approved_name, 'approved_at' => $o->approved_at?->toIso8601String(), 'signed' => (bool) $o->approved_signature,
            'photos' => $o->photos->map(fn ($p) => $this->photoPayload($o, $p))->values(),
            'report_url' => $o->reportUrl(), 'report_pdf_url' => $o->reportUrl(true),
        ];
        if ($this->intakeOnly) {
            return $base + $intake + ['notes' => $o->notes, 'can' => ['prices' => false, 'status' => false, 'invoice' => false]];
        }
        $cost = $o->costing();

        return $base + $intake + ['can' => ['prices' => true, 'status' => true, 'invoice' => true]] + [
            'report' => $o->report, 'notes' => $o->notes, 'estimate' => $o->estimate !== null ? (float) $o->estimate : null,
            'promised_on' => $o->promised_on?->toDateString(),
            'technician' => $o->technician ? ['id' => $o->technician->id, 'name' => $o->technician->name] : null,
            'lines' => array_map(fn ($l) => array_intersect_key($l, array_flip(['product_id', 'name', 'part', 'quantity', 'unit', 'price', 'discount', 'total'])), $cost['lines']),
            'total' => $cost['total'],
            'registers' => CashRegister::where('branch_id', $o->branch_id)->where('is_active', true)->orderBy('id')->get(['id', 'name']),
        ];
    }
}
