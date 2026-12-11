<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\KitchenStation;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Services\Printing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * الطابعات (/settings/printers، TAS-2886): طابعات المنشأة واختبارها، وإعداد الطباعة لكل صندوق ولكل مستند،
 * وسجل آخر عمليات الطباعة مع إعادة الطباعة.
 */
class PrinterController extends Controller
{
    public function index(Request $request): View
    {
        $u = $request->user();
        $est = $u->establishment;
        $printers = Printer::with('branch:id,name')->forUser($u)->orderBy('branch_id')->orderBy('name')->get();

        return view('settings.printers', [
            'printers' => $printers,
            'branches' => Branch::where('establishment_id', $est->id)->whereIn('id', $u->branchIds())->orderBy('id')->get(['id', 'name']),
            'registers' => CashRegister::with('branch:id,name')->whereIn('branch_id', $u->branchIds())->where('is_active', true)->orderBy('branch_id')->orderBy('name')->get(),
            'jobs' => PrintJob::with('printer:id,name', 'register:id,name', 'user:id,name')->where('establishment_id', $est->id)
                ->where(fn ($q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $u->branchIds()))->latest('id')->limit(50)->get(),
            'stations' => KitchenStation::query()->where('establishment_id', $est->id)->whereNotNull('printer_id')->get(['id', 'name', 'printer_id', 'receive']),
            'client' => Printing::urls(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $printer = Printer::create($data + ['establishment_id' => $request->user()->establishment_id]);

        return redirect()->route('printers.index')->with('status', __('أُضيفت الطابعة «:name».', ['name' => $printer->name]));
    }

    public function update(Request $request, Printer $printer): RedirectResponse
    {
        $this->own($request, $printer);
        $printer->update($this->validated($request) + ['is_active' => $request->boolean('is_active', true)]);

        return redirect()->route('printers.index')->with('status', __('حُفظت الطابعة «:name».', ['name' => $printer->name]));
    }

    public function destroy(Request $request, Printer $printer): RedirectResponse
    {
        $this->own($request, $printer);
        $printer->delete(); // المستندات المرتبطة بها تُطبع على طابعة الجهاز، والأقسام تستلم على الشاشة

        return back()->with('status', __('حُذفت الطابعة «:name». المستندات المرتبطة بها تُطبع الآن على طابعة الجهاز.', ['name' => $printer->name]));
    }

    /** صفحة اختبار الطابعة: اسمها واتصالها ومقاسها ووقت الطباعة، بعرض ورقها */
    public function test(Request $request, Printer $printer): View
    {
        $this->own($request, $printer);

        return view('settings.printer-test', ['printer' => $printer, 'est' => $request->user()->establishment]);
    }

    /** إعداد الطباعة لصندوق: docs[مستند] = {printer_id، format، copies، mode} */
    public function register(Request $request, CashRegister $register): RedirectResponse
    {
        abort_unless($request->user()->canAccessBranch($register->branch_id), 404);
        $keys = implode(',', array_keys(Printing::DOCS));
        $data = $request->validate([
            'docs' => ['required', 'array'], 'docs.*' => ['array'],
            'docs.*.printer_id' => ['nullable', 'integer'],
            'docs.*.format' => ['nullable', Rule::in(array_keys(Printing::FORMATS))],
            'docs.*.copies' => ['nullable', 'integer', 'between:1,5'],
            'docs.*.mode' => ['nullable', Rule::in(array_keys(Printing::MODES))],
            'auto_print' => ['sometimes', 'boolean'],
        ]);
        $docs = array_intersect_key($data['docs'], array_flip(explode(',', $keys)));
        Printing::save($register->loadMissing('branch'), $docs);
        if ($request->has('auto_print')) {
            $register->update(['auto_print' => $request->boolean('auto_print')]);
        }

        return redirect()->to(route('printers.index').'#tab-registers')->with('status', __('حُفظت إعدادات الطباعة للصندوق «:name».', ['name' => $register->name]));
    }

    /** إعادة طباعة عملية من السجل: طابعة تحتاج الوسيط تعود للطابور، وغيرها يطبعها هذا الجهاز من الصفحة */
    public function retry(Request $request, PrintJob $job): RedirectResponse
    {
        abort_unless($job->establishment_id === $request->user()->establishment_id && (! $job->branch_id || $request->user()->canAccessBranch($job->branch_id)), 404);
        abort_unless($job->printer?->queues(), 422);
        Printing::requeue($job, $request->user());

        return back()->with('status', __('أُعيدت «:title» إلى طابور الطباعة.', ['title' => $job->title ?: __(Printing::DOCS[$job->document][0] ?? 'المستند')]));
    }

    private function validated(Request $request): array
    {
        $u = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'branch_id' => ['nullable', 'integer', Rule::in($u->branchIds()->all())],
            'connection' => ['required', Rule::in(array_keys(Printer::CONNECTIONS))],
            'device_name' => ['nullable', 'required_if:connection,local', 'string', 'max:120'],
            'host' => ['nullable', 'required_if:connection,network', 'ip'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'paper' => ['required', Rule::in($request->input('connection') === 'device' ? Printer::DEVICE_PAPERS : array_keys(Printer::PAPERS))],
        ], [], ['device_name' => __('اسم الطابعة في الجهاز'), 'host' => __('عنوان IP'), 'port' => __('المنفذ')]);
        $data['name'] = trim($data['name']);
        $data['device_name'] = $data['connection'] === 'local' ? trim((string) $data['device_name']) : null;
        [$data['host'], $data['port']] = $data['connection'] === 'network' ? [$data['host'], $data['port'] ?? 9100] : [null, null];

        return $data;
    }

    private function own(Request $request, Printer $printer): void
    {
        $u = $request->user();
        abort_unless($printer->establishment_id === $u->establishment_id && (! $printer->branch_id || $u->canAccessBranch($printer->branch_id)), 404);
    }
}
