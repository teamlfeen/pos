<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Location;
use App\Models\Party;
use App\Models\PaymentTerminal;
use App\Models\Product;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderPhoto;
use App\Services\HomeServices;
use App\Services\WorkOrderService;
use App\Support\Addons;
use App\Support\InvoicePdf;
use App\Support\Tailoring;
use App\Support\WorkOrderPrint;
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
            'orders' => (clone $scoped)->with('party:id,public_id,name,phone', 'technician:id,public_id,name', 'invoiceRequest:id,public_id,status,invoice_id')
                ->when($status === 'open', fn ($x) => $x->whereNotIn('status', ['delivered', 'cancelled']))
                ->when(isset(WorkOrder::STATUSES[$status]), fn ($x) => $x->where('status', $status))
                ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('number', 'like', "%{$q}%")->orWhere('item', 'like', "%{$q}%")->orWhere('identifier', 'like', "%{$q}%")
                    ->orWhere('customer_name', 'like', "%{$q}%")->orWhere('customer_phone', 'like', "%{$q}%")
                    ->orWhereHas('party', fn ($p) => $p->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%"))))
                ->latest('id')->paginate(25)->withQueryString(),
            'branches' => $u->establishment->branches()->whereIn('id', $u->branchIds())->orderBy('id')->get(['id', 'public_id', 'name']),
            'centers' => Location::whereIn('branch_id', $u->branchIds())->where('type', 'service_center')->where('is_active', true)->orderBy('id')->get(['id', 'public_id', 'branch_id', 'name', 'service_kind']),
            'kind' => WorkOrder::defaultKind($u->establishment),
            'tailoring' => Tailoring::on($u->establishment),
            'templates' => Tailoring::templates($u->establishment),
            'products' => $this->productList($u),
            'canPrice' => $u->can('price-override'),
            'parties' => Party::where('establishment_id', $u->establishment_id)->where('is_customer', true)->orderBy('name')->get(['id', 'public_id', 'name', 'phone']),
            'technicians' => User::where('establishment_id', $u->establishment_id)->where('is_active', true)->orderBy('name')->get(['id', 'public_id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $u = $this->guard($request);
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'location_id' => ['nullable', 'integer'],
            'kind' => ['nullable', Rule::in(array_keys(WorkOrder::KINDS))],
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
            'tasks' => ['nullable', 'array', 'max:30'],
            'tasks.*.type' => ['nullable', Rule::in(array_keys(WorkOrder::TASK_TYPES))],
            'tasks.*.text' => ['nullable', 'string', 'max:500'],
            'intake' => ['nullable', 'array'],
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
            ...self::tailoringRules(),
            'items' => ['sometimes', 'nullable', 'array', 'max:50'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'items.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
        ], ['customer_phone.regex' => __('يجب أن يكون الجوال رقمًا سعوديًا (05xxxxxxxx).')]);
        $order = $this->service->create($data, $u);

        return redirect()->route('work-orders.show', $order)->with('status', __('أُنشئ أمر الشغل :number.', ['number' => $order->number]));
    }

    public function show(Request $request, WorkOrder $order): View
    {
        $u = $this->own($request, $order);
        $order->load('establishment', 'party', 'technician:id,public_id,name', 'user:id,public_id,name', 'branch:id,public_id,name,code', 'location:id,public_id,name', 'photos.user:id,public_id,name', 'invoiceRequest.invoice');

        return view('work-orders.show', [
            'order' => $order,
            'cost' => $order->costing(),
            'products' => $this->productList($u),
            'canPrice' => $u->can('price-override'),
            'technicians' => User::where('establishment_id', $u->establishment_id)->where('is_active', true)->orderBy('name')->get(['id', 'public_id', 'name']),
            'registers' => CashRegister::with('openSession')->where('branch_id', $order->branch_id)->where('is_active', true)->orderBy('id')->get(),
            // أمر التفصيل: القوالب، والعربون المقبوض عليه وحقول قبضه
            'templates' => $order->isTailoring() ? Tailoring::templates($order->establishment) : [],
            'deposits' => $order->isTailoring() ? $order->deposits()->latest('id')->get() : collect(),
            'depositOn' => $order->isTailoring() && $order->party_id && Addons::on($order->establishment, 'deposits') && ($u->can('sell') || $u->can('manage-cash')),
            'payRegisters' => CashRegister::with('branch', 'openSession')->forUser($u)->where('is_active', true)->get(),
            'terminals' => PaymentTerminal::whereIn('branch_id', $u->branchIds())->where('is_active', true)->orderBy('name')->get(),
            'accounts' => FinancialAccount::where('establishment_id', $u->establishment_id)->where('is_active', true)->whereIn('type', FinancialAccount::TRANSFER_TYPES)->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, WorkOrder $order): RedirectResponse
    {
        $u = $this->own($request, $order);
        $data = $request->validate([
            'report' => ['nullable', 'string', 'max:5000'],
            'item' => ['sometimes', 'required', 'string', 'max:150'],
            'identifier' => ['sometimes', 'nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'estimate' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'promised_on' => ['nullable', 'date'],
            'technician_id' => ['nullable', 'integer'],
            'tasks' => ['sometimes', 'nullable', 'array', 'max:30'],
            'tasks.*.type' => ['nullable', Rule::in(array_keys(WorkOrder::TASK_TYPES))],
            'tasks.*.text' => ['nullable', 'string', 'max:500'],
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
            ...self::tailoringRules(),
            'items' => ['sometimes', 'nullable', 'array', 'max:50'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'items.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
        ]);
        if ($request->has('intake_form')) {
            $data['intake'] ??= [];
        }
        if ($request->has('lines')) {
            $data['items'] ??= [];
        }
        if ($request->has('task_rows')) {
            $data['tasks'] ??= [];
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
        $request->validate(['photos' => ['required', 'array', 'max:'.WorkOrderService::MAX_PHOTOS], 'photos.*' => ['image', 'max:8192'], 'caption' => ['nullable', 'string', 'max:120'], 'stage' => ['nullable', Rule::in(array_keys(WorkOrder::PHOTO_STAGES))]],
            ['photos.*.image' => __('الملف ليس صورة صالحة (JPG أو PNG أو WebP).'), 'photos.*.max' => __('حجم الصورة أكبر من 8 ميجابايت.')]);
        foreach ($request->file('photos') as $f) {
            $this->service->addPhoto($order, $f, $request->input('caption'), $u, (string) $request->input('stage', 'work'));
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

    /** رابط رفع الصور من الهاتف (QR في صفحة الأمر، صالح ساعتين) */
    public function uploadLink(Request $request, WorkOrder $order): RedirectResponse
    {
        $this->own($request, $order);
        $this->service->uploadLink($order);

        return redirect()->to(route('work-orders.show', $order).'#photos')->with('status', __('امسح الرمز بكاميرا الهاتف لرفع الصور مباشرة إلى هذا الأمر.'));
    }

    private function byToken(string $token): WorkOrder
    {
        $order = WorkOrder::with('establishment:id,public_id,name', 'photos')->where('upload_token', $token)->first();
        abort_unless($order && $order->uploadOpen() && $order->isOpen(), 404);

        return $order;
    }

    /** صفحة الهاتف: تصوير ورفع بلا دخول، بالرمز المؤقت */
    public function uploadPage(string $token): View
    {
        return view('work-orders.upload', ['order' => $this->byToken($token), 'token' => $token]);
    }

    public function uploadStore(Request $request, string $token): RedirectResponse
    {
        $order = $this->byToken($token);
        $request->validate(['photos' => ['required', 'array', 'max:'.WorkOrderService::MAX_PHOTOS], 'photos.*' => ['image', 'max:8192'], 'caption' => ['nullable', 'string', 'max:120'], 'stage' => ['nullable', Rule::in(array_keys(WorkOrder::PHOTO_STAGES))]],
            ['photos.*.image' => __('الملف ليس صورة صالحة (JPG أو PNG أو WebP).'), 'photos.*.max' => __('حجم الصورة أكبر من 8 ميجابايت.')]);
        // الهاتف يرفع بلا دخول: تُنسب الصورة لمستلم الأمر
        $user = User::findOrFail($order->user_id);
        foreach ($request->file('photos') as $f) {
            $this->service->addPhoto($order, $f, $request->input('caption') ?: __('من الهاتف'), $user, (string) $request->input('stage', 'work'));
        }

        return redirect()->route('work-orders.upload', $token)->with('status', __('رُفعت :n صورة.', ['n' => count($request->file('photos'))]));
    }

    /** ورقة الموافقة: بيانات الأمر وبنوده وشروط المركز وخانة توقيع العميل */
    public function approval(Request $request, WorkOrder $order): View
    {
        return $this->sheet($request, $order, 'approval');
    }

    /** تقرير التسليم: ما تم والقطع والصور وتوقيع الاستلام */
    public function report(Request $request, WorkOrder $order): View
    {
        return $this->sheet($request, $order, 'report');
    }

    /**
     * يعرض ورقة من أوراق الأمر بإعدادات التاجر (WorkOrderPrint) وهوية المنشأة أو الفرع، وبلغة الورقة المختارة.
     */
    private function sheet(Request $request, WorkOrder $order, string $view): View
    {
        $this->own($request, $order);
        $order->load('party', 'branch', 'location', 'technician:id,public_id,name', 'user:id,public_id,name', 'deposits', 'photos');
        $est = $request->user()->establishment;
        $s = WorkOrderPrint::settings($est);
        app()->setLocale($s['lang']);

        return view('work-orders.'.$view, ['order' => $order, 'est' => $est, 's' => $s, 'h' => WorkOrderPrint::head($order, $est, $s), 'terms' => WorkOrder::terms($est)]);
    }

    /** صفحة إعدادات أوراق أمر الشغل مع معاينة حية على آخر أمر */
    public function printSettings(Request $request): View
    {
        $u = $this->guard($request);
        abort_unless($u->can('settings'), 403);
        $est = $u->establishment;
        $sample = WorkOrder::where('establishment_id', $est->id)->whereIn('branch_id', $u->branchIds())->latest('id')->first();

        return view('work-orders.print-settings', ['s' => WorkOrderPrint::settings($est, false), 'sample' => $sample, 'defaultColor' => WorkOrderPrint::color(['color' => null], $sample?->branch, $est)]);
    }

    /** حفظ إعدادات أوراق أمر الشغل */
    public function printSettingsSave(Request $request): RedirectResponse
    {
        $u = $this->guard($request);
        abort_unless($u->can('settings'), 403);
        $max = WorkOrderPrint::TEXT_MAX;
        $data = $request->validate([
            'sections' => ['nullable', 'array'], 'sections.*' => ['nullable', 'boolean'],
            'header' => ['nullable', 'string', 'max:'.$max], 'header_en' => ['nullable', 'string', 'max:'.$max],
            'footer' => ['nullable', 'string', 'max:'.$max], 'footer_en' => ['nullable', 'string', 'max:'.$max],
            'terms' => ['nullable', 'string', 'max:5000'], 'terms_en' => ['nullable', 'string', 'max:5000'],
            'paper' => ['required', Rule::in(array_keys(WorkOrderPrint::PAPERS))],
            'lang' => ['required', Rule::in(array_keys(WorkOrderPrint::LANGS))],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);
        WorkOrderPrint::save($u->establishment, $data);

        return back()->with('status', __('حُفظت إعدادات أوراق أمر الشغل.'));
    }

    /** صفحة تتبع الأمر للعميل (رابط موقّع في رمز QR بالإيصال): الحالة والموعد فقط، بلا أسعار ولا بيانات شخصية */
    public function track(WorkOrder $order): View
    {
        $order->load('branch.establishment');
        $est = $order->branch->establishment;
        $s = WorkOrderPrint::settings($est, false);

        return view('work-orders.track', ['order' => $order, 'est' => $est, 'h' => WorkOrderPrint::head($order, $est, $s)]);
    }

    /** طلب ضمان من صفحة التتبع (TAS-3953): أمر ضمان جديد بلا تكلفة على الأمر المنجز، ثم يعود العميل إلى تتبع أمر الضمان */
    public function trackWarranty(Request $request, WorkOrder $order, HomeServices $home): RedirectResponse
    {
        $data = $request->validate(['problem' => ['required', 'string', 'min:3', 'max:2000']]);
        $claim = $home->warrantyClaim($order, $data['problem']);

        return redirect()->to(WorkOrderPrint::trackUrl($claim))->with('warranty', __('وصل طلب الضمان برقم :number، وسنتواصل معك لتحديد موعد الزيارة.', ['number' => $claim->number]));
    }

    private function byReport(string $token): WorkOrder
    {
        $order = WorkOrder::with('branch.establishment', 'photos')->where('report_token', $token)->first();
        abort_unless($order, 404);

        return $order;
    }

    /** بيانات تقرير الفحص: الهوية التجارية (بلا الاسم القانوني) وصور الاستلام */
    private function inspectionData(WorkOrder $order): array
    {
        $est = $order->branch->establishment;
        $s = WorkOrderPrint::settings($est, false);
        // بلغة أوراق أمر الشغل التي اختارها التاجر (كورقة الموافقة)
        app()->setLocale($s['lang']);

        return ['order' => $order, 'est' => $est, 'h' => WorkOrderPrint::head($order, $est, $s), 'photos' => $order->photos->where('stage', 'intake')->values(), 'terms' => WorkOrder::terms($est)];
    }

    /** تقرير الفحص عند الاستلام للعميل: بيانات السيارة والعداد والوقود وقائمة الفحص والأضرار والصور والتوقيع */
    public function inspection(string $token): View
    {
        return view('work-orders.inspection', $this->inspectionData($this->byReport($token)));
    }

    public function inspectionPdf(string $token): Response
    {
        $order = $this->byReport($token);
        $data = $this->inspectionData($order) + ['pdf' => true];
        $title = __('تقرير الفحص :number', ['number' => $order->number]);

        return response(InvoicePdf::fromHtml(view('work-orders.inspection-pdf', $data)->render(), $title), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$order->number.'.pdf"',
        ]);
    }

    public function inspectionPhoto(string $token, WorkOrderPhoto $photo): Response
    {
        $order = $this->byReport($token);
        abort_unless($photo->work_order_id === $order->id && $photo->stage === 'intake' && Storage::disk('local')->exists($photo->path), 404);

        return response(Storage::disk('local')->get($photo->path), 200, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, max-age=86400']);
    }

    public function inspectionSignature(string $token): Response
    {
        $order = $this->byReport($token);
        abort_unless($order->approved_signature && Storage::disk('local')->exists($order->approved_signature), 404);

        return response(Storage::disk('local')->get($order->approved_signature), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=86400']);
    }

    /** تسجيل توقيع العميل على الموافقة (name) أو إلغاؤه (undo) */
    public function approve(Request $request, WorkOrder $order): RedirectResponse
    {
        $u = $this->own($request, $order);
        $data = $request->validate(['name' => ['nullable', 'required_unless:undo,1', 'string', 'max:120'], 'undo' => ['nullable', 'boolean']],
            ['name.required_unless' => __('اكتب اسم من وقّع.')]);
        $this->service->approve($order, $request->boolean('undo') ? null : $data['name'], $u);

        return back()->with('status', $request->boolean('undo') ? __('أُلغي تسجيل الموافقة.') : __('سُجّلت موافقة العميل.'));
    }

    /** حقول أمر التفصيل (تُنظَّف في WorkOrderService::tailoringIntake) */
    private static function tailoringRules(): array
    {
        return [
            'intake.pieces' => ['nullable', 'integer', 'min:1', 'max:999'],
            'intake.measure' => ['nullable', 'array'],
            'intake.measure.template' => ['nullable', 'string', 'max:40'],
            'intake.measure.id' => ['nullable', 'integer'],
            'intake.save_measure' => ['nullable', 'boolean'],
            'intake.measure.values' => ['nullable', 'array', 'max:40'],
            'intake.measure.values.*' => ['nullable', 'string', 'max:10'],
            'intake.measure.person' => ['nullable', 'string', 'max:80'],
            'intake.measure.notes' => ['nullable', 'string', 'max:1000'],
            'intake.style' => ['nullable', 'array', 'max:20'],
            'intake.style.*' => ['nullable', 'string', 'max:60'],
            'intake.style_notes' => ['nullable', 'string', 'max:1000'],
            'intake.fabric.source' => ['nullable', Rule::in(array_keys(WorkOrder::FABRIC_SOURCES))],
            'intake.fabric.text' => ['nullable', 'string', 'max:150'],
            'intake.fabric.meters' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'intake.fitting_on' => ['nullable', 'date'],
        ];
    }

    /** بطاقة الخياط: المقاسات والتفصيلات والقماش بخط كبير، بلا أسعار */
    public function tailorCard(Request $request, WorkOrder $order): View
    {
        $this->own($request, $order);
        abort_unless($order->isTailoring(), 404);
        $order->load('party', 'branch', 'technician:id,public_id,name');

        return view('work-orders.tailor', ['order' => $order, 'est' => $request->user()->establishment]);
    }

    /** شروط المركز في ورقة الموافقة */
    public function terms(Request $request): RedirectResponse
    {
        $u = $this->guard($request);
        abort_unless($u->can('settings'), 403);
        $data = $request->validate(['terms' => ['nullable', 'string', 'max:5000']]);
        $terms = collect(preg_split('/\R/u', (string) ($data['terms'] ?? '')))->map(fn ($l) => trim(ltrim(trim($l), '-•·0123456789.) ')))->filter()->values()->all();
        $est = $u->establishment;
        $est->update(['settings' => array_merge($est->settings ?? [], ['work_orders' => array_merge($est->settings['work_orders'] ?? [], ['terms' => $terms ?: null])])]);

        return back()->with('status', __('حُفظت شروط المركز.'));
    }

    /** أصناف البيع للبنود: الاسم والرمز والسعر والوحدات (والخدمة بلا مخزون) */
    private function productList(User $u)
    {
        return Product::with('units')->where('establishment_id', $u->establishment_id)->where('is_active', true)->where('is_sellable', true)->orderBy('name')->get()
            ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'price' => (float) $p->price, 'unit' => Product::unitLabel($p->unit), 'service' => $p->type === 'service',
                'units' => $p->units->map(fn ($x) => ['id' => $x->id, 'name' => $x->name, 'price' => $p->salePrice($x)])->values()])->values();
    }

    /** ملصق الجهاز: باركود رقم الأمر والعميل والجهاز (يُلصق على الجهاز أو مفتاح السيارة) */
    public function label(Request $request, WorkOrder $order): View
    {
        return $this->sheet($request, $order, 'label');
    }

    /** إيصال استلام للعميل (A5/حراري) */
    public function print(Request $request, WorkOrder $order): View
    {
        return $this->sheet($request, $order, 'print');
    }
}
