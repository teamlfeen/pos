<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\PrintTemplate;
use App\Support\LabelTemplates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * قوالب ملصقات الباركود في «الطباعة والقوالب» (/settings/print/labels): المقاس وترتيب العناصر وظهورها،
 * واسم العلامة التجارية والشعار، ومعاينة حية على ملصقات عيّنة، والقالب الافتراضي للمنشأة ولكل جهاز.
 */
class LabelTemplateController extends Controller
{
    public function index(Request $request): View
    {
        $u = $request->user();
        $est = $u->establishment;

        return view('settings.labels', [
            'est' => $est,
            'isOwner' => $u->isOwner(),
            'catalog' => LabelTemplates::catalog($est),
            'defaultKey' => LabelTemplates::defaultKey($est),
            'counts' => PrintTemplate::where('establishment_id', $est->id)->selectRaw('document, count(*) as n')->groupBy('document')->pluck('n', 'document'),
            'registers' => CashRegister::with('branch:id,public_id,name', 'labelTemplate:id,public_id')->whereIn('branch_id', $u->branchIds())->orderBy('branch_id')->orderBy('name')->get(),
            'hasLogo' => (bool) $est->logoUrl(),
        ]);
    }

    /** المعاينة الحية: خيارات النموذج (?size&order&show…) على ملصقات عيّنة، بلا حفظ */
    public function preview(Request $request): View
    {
        $est = $request->user()->establishment;
        $o = LabelTemplates::fromForm($request->validate($this->rules()));

        return view('labels-print', LabelController::printData($est, ['key' => null, 'name' => '', 'options' => $o], LabelTemplates::samples(), 0, true));
    }

    public function store(Request $request): RedirectResponse
    {
        $est = $this->owner($request)->establishment;
        $data = $request->validate(['name' => ['required', 'string', 'max:80']] + $this->rules(), [], ['name' => __('اسم القالب')]);
        abort_if(PrintTemplate::where('establishment_id', $est->id)->count() >= 100, 422, __('الحد 100 قالب.'));
        PrintTemplate::create(['establishment_id' => $est->id, 'document' => LabelTemplates::DOCUMENT, 'format' => LabelTemplates::FORMAT,
            'name' => trim($data['name']), 'options' => LabelTemplates::fromForm($data)]);

        return back()->with('status', __('تم إنشاء القالب «:name».', ['name' => trim($data['name'])]));
    }

    public function update(Request $request, PrintTemplate $template): RedirectResponse
    {
        $this->own($request, $template);
        $data = $request->validate(['name' => ['required', 'string', 'max:80']] + $this->rules(), [], ['name' => __('اسم القالب')]);
        $template->update(['name' => trim($data['name']), 'options' => LabelTemplates::fromForm($data)]);

        return back()->with('status', __('تم حفظ القالب «:name».', ['name' => $template->name]));
    }

    /** القالب الافتراضي للمنشأة (settings.labels.default)، والقياسي = null */
    public function makeDefault(Request $request): RedirectResponse
    {
        $est = $this->owner($request)->establishment;
        $key = $request->validate(['key' => ['required', 'string', 'max:24']])['key'];
        $tpl = $key === LabelTemplates::STANDARD ? null : LabelTemplates::find($est, $key) ?? abort(404);
        $est->update(['settings' => array_merge($est->settings ?? [], ['labels' => array_merge($est->settings['labels'] ?? [], ['default' => $tpl?->public_id])])]);

        return back()->with('status', __('صار «:name» القالب الافتراضي للملصقات.', ['name' => $tpl?->name ?? __('القياسي')]));
    }

    /** قالب كل جهاز: registers[id] = مفتاح القالب أو فارغ (افتراضي المنشأة) */
    public function registers(Request $request): RedirectResponse
    {
        $u = $this->owner($request);
        $data = $request->validate(['registers' => ['array'], 'registers.*' => ['nullable', 'string', 'max:24']]);
        $registers = CashRegister::whereIn('branch_id', $u->branchIds())->whereIn('id', array_keys($data['registers'] ?? []))->get();
        foreach ($registers as $r) {
            $r->update(['label_template_id' => LabelTemplates::find($u->establishment, $data['registers'][$r->id] ?? null)?->id]);
        }

        return back()->with('status', __('تم حفظ قوالب الملصقات للأجهزة.'));
    }

    public function destroy(Request $request, PrintTemplate $template): RedirectResponse
    {
        $this->own($request, $template);
        $est = $template->establishment;
        if (($est->settings['labels']['default'] ?? null) === $template->public_id) {
            $est->update(['settings' => array_merge($est->settings ?? [], ['labels' => array_merge($est->settings['labels'] ?? [], ['default' => null])])]);
        }
        $template->delete(); // الأجهزة المرتبطة به ترجع للافتراضي (nullOnDelete)

        return back()->with('status', __('تم حذف القالب «:name».', ['name' => $template->name]));
    }

    private function rules(): array
    {
        $keys = array_keys(LabelTemplates::ELEMENTS);

        return [
            'size' => ['required', Rule::in(array_keys(LabelTemplates::SIZES))],
            'width' => ['nullable', 'required_if:size,custom', 'numeric', 'between:20,120'],
            'height' => ['nullable', 'required_if:size,custom', 'numeric', 'between:15,100'],
            'order' => ['nullable', 'array', 'max:12'], 'order.*' => [Rule::in($keys)],
            'show' => ['nullable', 'array', 'max:12'], 'show.*' => [Rule::in($keys)],
            'brand_text' => ['nullable', 'string', 'max:60'],
            'logo_style' => ['nullable', Rule::in(array_keys(LabelTemplates::LOGO_STYLES))],
            'logo_height' => ['nullable', 'numeric', 'between:3,15'],
            'font' => ['nullable', Rule::in(array_keys(LabelTemplates::FONTS))],
            'align' => ['nullable', Rule::in(array_keys(LabelTemplates::ALIGNS))],
            'aligns' => ['nullable', 'array'], 'aligns.*' => ['nullable', Rule::in(array_keys(LabelTemplates::ELEMENT_ALIGNS))],
        ];
    }

    private function owner(Request $request)
    {
        abort_unless($request->user()->isOwner(), 403);

        return $request->user();
    }

    private function own(Request $request, PrintTemplate $template): void
    {
        abort_unless($this->owner($request)->establishment_id === $template->establishment_id && $template->document === LabelTemplates::DOCUMENT, 404);
    }
}
