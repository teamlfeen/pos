<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\PrintTemplate;
use App\Support\InvoiceTerms;
use App\Support\PrintTemplates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * الطباعة والقوالب (/settings/print): محتوى الفاتورة المطبوعة، وقوالب العميل لكل نوع مع القياسي،
 * والقالب الافتراضي للمنشأة لكل نوع، وقالب كل جهاز (صندوق). المعاينة الحية من invoices.print (?tpl و?preview).
 */
class PrintTemplateController extends Controller
{
    public function index(Request $request): View
    {
        $u = $request->user();
        $est = $u->establishment;

        return view('settings.print', [
            'est' => $est,
            'isOwner' => $u->isOwner(),
            'terms' => InvoiceTerms::for($est),
            'catalog' => PrintTemplates::catalog($est),
            'defaults' => collect(PrintTemplates::FORMATS)->map(fn ($l, $f) => PrintTemplates::defaultKey($est, (string) $f))->all(),
            'registers' => CashRegister::with('branch:id,public_id,name', 'printTemplate')->whereIn('branch_id', $u->branchIds())->orderBy('branch_id')->orderBy('name')->get(),
            'lastInvoice' => Invoice::where('establishment_id', $est->id)->where('status', 'issued')->where('kind', 'sale')->latest('id')->first(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $est = $this->owner($request)->establishment;
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'format' => ['required', Rule::in(array_keys(PrintTemplates::FORMATS))]] + $this->optionRules(),
            [], ['name' => __('اسم القالب')]);
        abort_if(PrintTemplate::where('establishment_id', $est->id)->count() >= 30, 422, __('الحد 30 قالبًا.'));
        PrintTemplate::create(['establishment_id' => $est->id, 'name' => trim($data['name']), 'format' => $data['format'],
            'options' => PrintTemplates::normalize($data, $data['format'])]);

        return back()->with('status', __('تم إنشاء القالب «:name».', ['name' => trim($data['name'])]));
    }

    public function update(Request $request, PrintTemplate $template): RedirectResponse
    {
        $this->own($request, $template);
        $data = $request->validate(['name' => ['required', 'string', 'max:80']] + $this->optionRules(), [], ['name' => __('اسم القالب')]);
        $template->update(['name' => trim($data['name']), 'options' => PrintTemplates::normalize($data, $template->format)]);

        return back()->with('status', __('تم حفظ القالب «:name».', ['name' => $template->name]));
    }

    /** القالب القياسي: خياراته في إعدادات المنشأة (والشعار والتذييل فيها كما كانت) */
    public function updateStandard(Request $request, string $format): RedirectResponse
    {
        $est = $this->owner($request)->establishment;
        $o = PrintTemplates::normalize($request->validate($this->optionRules()), $format);
        $inv = $est->settings['invoice'] ?? [];
        $inv['logo_size'][$format] = $o['logo_size'];
        $inv['logo_place'][$format] = $o['logo_place'];
        $inv['footer_place'][$format] = $o['footer_place'];
        $inv['standard'][$format] = array_intersect_key($o, array_flip(['show_terms', 'show_sku', 'show_barcode', 'font', 'closing']));
        $est->update(['settings' => array_merge($est->settings ?? [], ['invoice' => $inv])]);

        return back()->with('status', __('تم حفظ القالب القياسي (:format).', ['format' => __(PrintTemplates::FORMATS[$format])]));
    }

    /** القالب الافتراضي للمنشأة لنوع */
    public function makeDefault(Request $request): RedirectResponse
    {
        $est = $this->owner($request)->establishment;
        $data = $request->validate(['format' => ['required', Rule::in(array_keys(PrintTemplates::FORMATS))], 'key' => ['required', 'string', 'max:24']]);
        if ($data['key'] !== PrintTemplates::STANDARD) {
            PrintTemplate::where(['establishment_id' => $est->id, 'format' => $data['format'], 'public_id' => $data['key']])->firstOrFail();
        }
        $inv = $est->settings['invoice'] ?? [];
        $inv['defaults'][$data['format']] = $data['key'] === PrintTemplates::STANDARD ? null : $data['key'];
        $est->update(['settings' => array_merge($est->settings ?? [], ['invoice' => $inv])]);

        return back()->with('status', __('صار القالب افتراضيًا لطباعة :format.', ['format' => __(PrintTemplates::FORMATS[$data['format']])]));
    }

    /** قالب كل جهاز: registers[id] = مفتاح القالب أو فارغ (افتراضي المنشأة) */
    public function registers(Request $request): RedirectResponse
    {
        $u = $this->owner($request);
        $data = $request->validate(['registers' => ['array'], 'registers.*' => ['nullable', 'string', 'max:24']]);
        $registers = CashRegister::whereIn('branch_id', $u->branchIds())->whereIn('id', array_keys($data['registers'] ?? []))->get();
        foreach ($registers as $r) {
            $key = $data['registers'][$r->id] ?? null;
            $tpl = $key ? PrintTemplate::where(['establishment_id' => $u->establishment_id, 'format' => $r->printFormat(), 'public_id' => $key])->first() : null;
            $r->update(['print_template_id' => $tpl?->id]);
        }

        return back()->with('status', __('تم حفظ قوالب الأجهزة.'));
    }

    public function destroy(Request $request, PrintTemplate $template): RedirectResponse
    {
        $this->own($request, $template);
        $est = $template->establishment;
        $inv = $est->settings['invoice'] ?? [];
        if (($inv['defaults'][$template->format] ?? null) === $template->public_id) {
            $inv['defaults'][$template->format] = null;
            $est->update(['settings' => array_merge($est->settings ?? [], ['invoice' => $inv])]);
        }
        $template->delete(); // الأجهزة المرتبطة به ترجع للافتراضي (nullOnDelete)

        return back()->with('status', __('تم حذف القالب «:name».', ['name' => $template->name]));
    }

    private function optionRules(): array
    {
        $places = array_keys(InvoiceTerms::LOGO_PLACES['a4'] + InvoiceTerms::LOGO_PLACES['thermal']);

        return [
            'logo_place' => ['nullable', Rule::in($places)],
            'logo_size' => ['nullable', 'integer', 'between:6,70'],
            'footer_place' => ['nullable', Rule::in(array_keys(InvoiceTerms::FOOTER_PLACES))],
            'show_terms' => ['boolean'], 'show_sku' => ['boolean'], 'show_barcode' => ['boolean'],
            'font' => ['nullable', Rule::in(array_keys(PrintTemplates::FONTS))],
            'closing' => ['nullable', 'string', 'max:300'],
        ];
    }

    private function owner(Request $request)
    {
        abort_unless($request->user()->isOwner(), 403);

        return $request->user();
    }

    private function own(Request $request, PrintTemplate $template): void
    {
        abort_unless($this->owner($request)->establishment_id === $template->establishment_id, 404);
    }
}
