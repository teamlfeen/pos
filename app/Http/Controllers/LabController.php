<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\LabOrder;
use App\Models\LabOrderItem;
use App\Models\LabTest;
use App\Models\Party;
use App\Models\User;
use App\Services\Lab;
use App\Support\Barcode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * المختبر ومركز الأشعة للموظف (TAS-2982): الطلبات بحالاتها ومسح باركود العينة، وصفحة الطلب (العينات والنتائج والتقارير
 * والمرفقات والاعتماد والتسليم والفاتورة)، ودليل الفحوص بمعاييرها وقيمها المرجعية والباقات.
 */
class LabController extends Controller
{
    public function __construct(private readonly Lab $lab) {}

    private function own(User $u, LabOrder $order): void
    {
        abort_unless($order->establishment_id === $u->establishment_id && $u->branchIds()->contains($order->branch_id), 404);
    }

    private function item(User $u, LabOrder $order, LabOrderItem $item): void
    {
        $this->own($u, $order);
        abort_unless($item->lab_order_id === $order->id, 404);
    }

    private function testOf(User $u, LabTest $test): void
    {
        abort_unless($test->establishment_id === $u->establishment_id, 404);
    }

    // ───────────────────────── الطلبات ─────────────────────────

    public function index(Request $request): View
    {
        $u = $request->user();
        $status = $request->query('status');
        $q = trim((string) $request->query('q'));
        $base = LabOrder::where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds());
        $orders = (clone $base)->with('branch:id,name')->withCount('items')
            ->when(array_key_exists((string) $status, LabOrder::STATUSES), fn ($x) => $x->where('status', $status), fn ($x) => $x->when(! $q, fn ($y) => $y->whereNotIn('status', ['delivered', 'cancelled'])))
            ->when($q, fn ($x) => $x->where(fn ($y) => $y->where('number', 'like', "%$q%")->orWhere('patient_name', 'like', "%$q%")->orWhere('patient_phone', 'like', "%$q%")
                ->orWhereHas('items', fn ($z) => $z->where('barcode', strtoupper($q)))))
            ->latest('id')->paginate(30)->withQueryString();
        $counts = (clone $base)->reorder()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $est = $u->establishment;

        return view('lab.index', [
            'orders' => $orders, 'counts' => $counts, 'status' => $status, 'q' => $q,
            'tests' => LabTest::where('establishment_id', $est->id)->where('is_active', true)->orderByRaw("CASE kind WHEN 'panel' THEN 0 WHEN 'lab' THEN 1 ELSE 2 END")->orderBy('sort')->orderBy('name')->get(),
            'branches' => Branch::whereIn('id', $u->branchIds())->orderBy('id')->get(['id', 'name']),
            'parties' => Party::where('establishment_id', $est->id)->where('is_customer', true)->orderBy('name')->limit(2000)->get(['id', 'name', 'phone', 'gender', 'birth_date']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $u = $request->user();
        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::in($u->branchIds()->all())],
            'party_id' => ['nullable', 'integer'],
            'patient_name' => ['required_without:party_id', 'nullable', 'string', 'max:120'],
            'patient_phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'patient_sex' => ['nullable', Rule::in(array_keys(Party::GENDERS))],
            'patient_birth_date' => ['nullable', 'date', 'before_or_equal:today', 'after:1900-01-01'],
            'source' => ['required', Rule::in(array_keys(LabOrder::SOURCES))],
            'doctor_name' => ['nullable', 'required_if:source,doctor', 'string', 'max:120'],
            'referrer' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'tests' => ['required', 'array', 'min:1'], 'tests.*' => ['integer'],
        ], ['tests.required' => __('اختر فحصًا واحدًا على الأقل.'), 'doctor_name.required_if' => __('اكتب اسم الطبيب الطالب.')]);
        $data['patient_phone'] = isset($data['patient_phone']) ? str_replace(' ', '', $data['patient_phone']) : null;
        $order = $this->lab->createOrder($u, $data);

        return redirect()->route('lab.orders.show', $order)->with('status', __('أُنشئ طلب الفحص :number. اطبع ملصقات العينات.', ['number' => $order->number]));
    }

    /** مسح باركود العينة: ينقلها خطوة (سُحبت ← في المختبر) ويفتح طلبها */
    public function scan(Request $request): RedirectResponse
    {
        $data = $request->validate(['barcode' => ['required', 'string', 'max:30']]);
        $order = $this->lab->scan($request->user()->establishment_id, $data['barcode']);
        $this->own($request->user(), $order);

        return redirect()->route('lab.orders.show', $order)->with('status', __('العينة :code: :status.', ['code' => strtoupper($data['barcode']),
            'status' => __(LabOrderItem::STATUSES[$order->items()->where('barcode', strtoupper(trim($data['barcode'])))->value('status')] ?? '')]));
    }

    public function show(Request $request, LabOrder $order): View
    {
        $u = $request->user();
        $this->own($u, $order);
        $order->load('branch:id,name', 'party:id,public_id,name', 'items.results', 'items.test.params', 'items.approver:id,name', 'invoiceRequest:id,number,status,invoice_id');

        return view('lab.show', [
            'order' => $order, 'canApprove' => $u->can('lab.approve'),
            'registers' => CashRegister::where('branch_id', $order->branch_id)->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'resultUrl' => Lab::resultUrl($order),
        ]);
    }

    /** سحب العينات أو استلامها في المختبر (كلها أو بباركود) */
    public function advance(Request $request, LabOrder $order): RedirectResponse
    {
        $this->own($request->user(), $order);
        $data = $request->validate(['to' => ['required', Rule::in(['collected', 'in_lab'])], 'barcode' => ['nullable', 'string', 'max:30']]);
        abort_unless($order->isOpen(), 422);
        $this->lab->advance($order, $data['to'], $data['barcode'] ?? null);

        return back()->with('status', $data['to'] === 'collected' ? __('سُجّل سحب العينة.') : __('استُلمت العينة في المختبر.'));
    }

    public function result(Request $request, LabOrder $order, LabOrderItem $item): RedirectResponse
    {
        $this->item($request->user(), $order, $item);
        $data = $request->validate([
            'values' => ['nullable', 'array'], 'values.*' => ['nullable', 'string', 'max:120'],
            'report' => ['nullable', 'string', 'max:20000'], 'pacs_url' => ['nullable', 'url:https,http', 'max:500'],
            'ready' => ['nullable', 'boolean'],
        ]);
        $this->lab->saveResult($item, $data, $request->boolean('ready'));

        return redirect()->to(route('lab.orders.show', $order).'#i'.$item->id)
            ->with('status', $request->boolean('ready') ? __('النتيجة جاهزة، وتنتظر الاعتماد.') : __('حُفظت المسودة.'));
    }

    public function approve(Request $request, LabOrder $order, LabOrderItem $item): RedirectResponse
    {
        $this->item($request->user(), $order, $item);
        $this->lab->approve($item, $request->user());

        return redirect()->to(route('lab.orders.show', $order).'#i'.$item->id)->with('status', __('اعتُمدت نتيجة :name.', ['name' => $item->name]));
    }

    public function reopen(Request $request, LabOrder $order, LabOrderItem $item): RedirectResponse
    {
        $this->item($request->user(), $order, $item);
        $this->lab->unapprove($item);

        return redirect()->to(route('lab.orders.show', $order).'#i'.$item->id)->with('status', __('أُلغي الاعتماد، وصارت النتيجة قابلة للتعديل.'));
    }

    public function upload(Request $request, LabOrder $order, LabOrderItem $item): RedirectResponse
    {
        $this->item($request->user(), $order, $item);
        $request->validate(['files' => ['required', 'array', 'max:'.Lab::MAX_ATTACHMENTS], 'files.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:20480']],
            ['files.*.mimes' => __('المرفق صورة (JPG أو PNG أو WebP) أو ملف PDF.'), 'files.*.max' => __('حجم المرفق أكبر من 20 ميجابايت.')]);
        foreach ($request->file('files') as $f) {
            $this->lab->attach($item, $f);
        }

        return redirect()->to(route('lab.orders.show', $order).'#i'.$item->id)->with('status', __('أُضيفت المرفقات.'));
    }

    public function remove(Request $request, LabOrder $order, LabOrderItem $item, int $index): RedirectResponse
    {
        $this->item($request->user(), $order, $item);
        abort_if($item->status === 'approved', 422);
        $this->lab->detach($item, $index);

        return redirect()->to(route('lab.orders.show', $order).'#i'.$item->id)->with('status', __('حُذف المرفق.'));
    }

    public function file(Request $request, LabOrder $order, LabOrderItem $item, int $index): Response
    {
        $this->item($request->user(), $order, $item);

        return self::serve($item, $index);
    }

    public static function serve(LabOrderItem $item, int $index): Response
    {
        $f = ($item->attachments ?? [])[$index] ?? null;
        abort_unless($f && Storage::disk('local')->exists($f['path']), 404);

        return response(Storage::disk('local')->get($f['path']), 200, ['Content-Type' => $f['mime'] ?? 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.addslashes(basename($f['path'])).'"', 'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function deliver(Request $request, LabOrder $order): RedirectResponse
    {
        $this->own($request->user(), $order);
        $sent = $this->lab->deliver($order, $request->boolean('sms'));

        return back()->with('status', $sent ? __('سُلّمت النتيجة، وأُرسل الرابط إلى جوال المريض.') : __('سُجّل تسليم النتيجة.'));
    }

    public function cancel(Request $request, LabOrder $order): RedirectResponse
    {
        $this->own($request->user(), $order);
        $this->lab->cancel($order);

        return back()->with('status', __('أُلغي الطلب.'));
    }

    public function invoice(Request $request, LabOrder $order): RedirectResponse
    {
        $u = $request->user();
        $this->own($u, $order);
        abort_unless($u->can('request-invoice') || $u->can('sell'), 403);
        $data = $request->validate(['cash_register_id' => ['required', 'integer']]);
        $req = $this->lab->requestInvoice($order, (int) $data['cash_register_id'], $u);

        return back()->with('status', __('أُرسل طلب الفاتورة :number إلى الصندوق — يحصّله الكاشير من «طلبات الموظفين» في نقطة البيع.', ['number' => $req->number]));
    }

    /** التقرير للطباعة (HTML) */
    public function print(Request $request, LabOrder $order): View
    {
        $this->own($request->user(), $order);
        $order->load('establishment', 'branch', 'items.results', 'items.approver:id,name');

        return view('lab.report', ['order' => $order, 'pdf' => false]);
    }

    public function pdf(Request $request, LabOrder $order): Response
    {
        $this->own($request->user(), $order);

        return response(Lab::pdf($order), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$order->number.'.pdf"']);
    }

    /** ملصقات العينات: ملصق لكل أنبوب (باركود) بالاسم والعمر ونوع العينة */
    public function label(Request $request, LabOrder $order): View
    {
        $this->own($request->user(), $order);
        $order->load('items');

        return view('lab.labels', ['order' => $order, 'tubes' => $order->items->where('status', '!=', 'cancelled')->groupBy('barcode')]);
    }

    // ───────────────────────── الدليل ─────────────────────────

    public function catalog(Request $request): View
    {
        $u = $request->user();
        $kind = array_key_exists((string) $request->query('kind'), LabTest::KINDS) ? $request->query('kind') : null;
        $all = LabTest::where('establishment_id', $u->establishment_id)->withCount('params')->with('tests:id,code,name')->orderBy('sort')->orderBy('name')->get();

        return view('lab.catalog', ['tests' => $kind ? $all->where('kind', $kind) : $all, 'all' => $all, 'kind' => $kind]);
    }

    private function testRules(?LabTest $test = null): array
    {
        return [
            'kind' => [$test ? 'prohibited' : 'required', Rule::in(array_keys(LabTest::KINDS))],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:150'], 'name_en' => ['nullable', 'string', 'max:150'],
            'sample' => ['nullable', Rule::in(array_keys(LabTest::SAMPLES))], 'modality' => ['nullable', Rule::in(array_keys(LabTest::MODALITIES))],
            'tat_hours' => ['required', 'integer', 'min:1', 'max:2000'], 'price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'instructions' => ['nullable', 'string', 'max:300'], 'template' => ['nullable', 'string', 'max:20000'],
            'tests' => ['nullable', 'array'], 'tests.*' => ['integer'],
            'is_active' => ['required', 'boolean'], 'sort' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function storeTest(Request $request): RedirectResponse
    {
        $data = $request->validate($this->testRules(), ['code.regex' => __('الرمز بالحروف الإنجليزية والأرقام فقط.')]);
        $test = $this->lab->saveTest($request->user()->establishment, $data + ['sort' => 0]);

        return $test->kind === 'lab'
            ? redirect()->route('lab.catalog.show', $test)->with('status', __('أُضيف الفحص. أضف معاييره وقيمها المرجعية.'))
            : back()->with('status', __('أُضيف الفحص.'));
    }

    public function updateTest(Request $request, LabTest $test): RedirectResponse
    {
        $this->testOf($request->user(), $test);
        $data = $request->validate($this->testRules($test), ['code.regex' => __('الرمز بالحروف الإنجليزية والأرقام فقط.')]);
        $this->lab->saveTest($request->user()->establishment, $data + ['kind' => $test->kind], $test);

        return back()->with('status', __('حُفظ الفحص.'));
    }

    public function destroyTest(Request $request, LabTest $test): RedirectResponse
    {
        $this->testOf($request->user(), $test);
        // المطلوب سابقًا يبقى في الطلبات بنسخته، فيُوقف بدل الحذف
        LabOrderItem::where('lab_test_id', $test->id)->exists() ? $test->update(['is_active' => false]) : $test->delete();

        return redirect()->route('lab.catalog.index')->with('status', __('حُذف الفحص (أو أُوقف إن كان في طلبات سابقة).'));
    }

    /** صفحة التحليل: معاييره وقيمها المرجعية حسب الجنس والعمر */
    public function showTest(Request $request, LabTest $test): View
    {
        $this->testOf($request->user(), $test);
        abort_unless($test->kind === 'lab', 404);

        return view('lab.test', ['test' => $test->load('params')]);
    }

    public function params(Request $request, LabTest $test): RedirectResponse
    {
        $this->testOf($request->user(), $test);
        abort_unless($test->kind === 'lab', 404);
        $request->validate([
            'params' => ['nullable', 'array', 'max:60'], 'params.*.name' => ['nullable', 'string', 'max:120'], 'params.*.unit' => ['nullable', 'string', 'max:30'],
            'params.*.type' => ['nullable', Rule::in(['number', 'text'])], 'params.*.ranges' => ['nullable', 'array', 'max:12'],
            'params.*.ranges.*.sex' => ['nullable', Rule::in(['male', 'female'])], 'params.*.ranges.*.age_min' => ['nullable', 'numeric', 'min:0', 'max:150'],
            'params.*.ranges.*.age_max' => ['nullable', 'numeric', 'min:0', 'max:200'], 'params.*.ranges.*.low' => ['nullable', 'numeric'], 'params.*.ranges.*.high' => ['nullable', 'numeric'],
            'params.*.ranges.*.text' => ['nullable', 'string', 'max:120'],
        ]);
        $this->lab->saveParams($test, (array) $request->input('params', []));

        return back()->with('status', __('حُفظت المعايير والقيم المرجعية.'));
    }

    public function starter(Request $request): RedirectResponse
    {
        $n = $this->lab->starter($request->user()->establishment);

        return back()->with('status', $n ? __('أُضيف :n فحصًا من الدليل الجاهز. راجع الأسعار والقيم المرجعية لتطابق أجهزتك.', ['n' => $n]) : __('الدليل الجاهز مضاف مسبقًا.'));
    }

    /** باركود SVG لأي رمز (ملصقات وتقارير) */
    public static function barcode(string $code): string
    {
        return Barcode::code128Svg($code, 34, 1.1);
    }
}
