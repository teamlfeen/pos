<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\PrintTemplate;
use App\Support\InvoiceTerms;
use App\Support\InvoiceView;
use App\Support\Letterhead;
use App\Support\SampleInvoice;
use App\Support\Samples\SampleDocuments;
use App\Support\PrintSamples;
use App\Support\PrintTemplates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * الطباعة والقوالب (/settings/print?doc=): لكل مستند مطبوع (PrintTemplates::DOCUMENTS) قوالب العميل لكل نوع مع القياسي،
 * والقالب الافتراضي للمنشأة لكل نوع، وقالب كل جهاز (صندوق). المعاينة الحية من invoices.print (?tpl و?preview).
 */
class PrintTemplateController extends Controller
{
    public function index(Request $request): View
    {
        $u = $request->user();
        $est = $u->establishment;
        $doc = isset(PrintTemplates::DOCUMENTS[$request->query('doc')]) ? $request->query('doc') : PrintTemplates::INVOICE;

        return view('settings.print', [
            'est' => $est,
            'doc' => $doc,
            'isOwner' => $u->isOwner(),
            'terms' => InvoiceTerms::for($est),
            'catalog' => PrintTemplates::catalog($est, $doc),
            'invoiceCatalog' => $doc === PrintTemplates::INVOICE ? null : PrintTemplates::catalog($est),
            'counts' => PrintTemplate::where('establishment_id', $est->id)->selectRaw('document, count(*) as n')->groupBy('document')->pluck('n', 'document'),
            'defaults' => collect(PrintTemplates::formatsOf($doc))->map(fn ($l, $f) => PrintTemplates::defaultKey($est, (string) $f, $doc))->all(),
            'invoiceDefaults' => collect(PrintTemplates::FORMATS)->map(fn ($l, $f) => PrintTemplates::defaultKey($est, (string) $f))->all(),
            'registers' => CashRegister::with('branch:id,public_id,name', 'printTemplate')->whereIn('branch_id', $u->branchIds())->orderBy('branch_id')->orderBy('name')->get(),
            'sample' => PrintSamples::for($est, $doc),
        ]);
    }

    /**
     * معاينة القالب على مستند عيّنة لا يُحفظ (?tpl و?preview للمالك): الفاتورة من SampleInvoice، والباقي من Samples\SampleDocuments.
     */
    public function sample(Request $request, string $doc, string $format): View
    {
        abort_unless(isset(PrintTemplates::formatsOf($doc)[$format]) && isset(PrintTemplates::DOCUMENTS[$doc]), 404);
        $u = $request->user();
        $est = $u->establishment;
        if ($doc !== PrintTemplates::INVOICE) {
            return SampleDocuments::view($est, $u, $doc, $format) ?? abort(404);
        }
        $tplKey = $request->filled('tpl') ? (string) $request->query('tpl') : null;
        $preview = $u->isOwner() ? (array) $request->query('preview', []) : [];
        $data = InvoiceView::printable(SampleInvoice::make($est, $u, $format), $format, false, $tplKey, $preview);
        $data['loyalty'] = SampleInvoice::LOYALTY;

        return $format === 'a4' ? view('invoices.a4', $data) : view('invoices.thermal', $data + ['width' => (int) $format]);
    }

    public function store(Request $request): RedirectResponse
    {
        $est = $this->owner($request)->establishment;
        $doc = $this->document($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'format' => ['required', Rule::in(array_keys(PrintTemplates::formatsOf($doc)))]] + $this->optionRules(),
            [], ['name' => __('اسم القالب')]);
        abort_if(PrintTemplate::where('establishment_id', $est->id)->count() >= 100, 422, __('الحد 100 قالب.'));
        PrintTemplate::create(['establishment_id' => $est->id, 'document' => $doc, 'name' => trim($data['name']), 'format' => $data['format'],
            'options' => PrintTemplates::normalize(PrintTemplates::fromForm($data, $data['format']), $data['format'])]);

        return back()->with('status', __('تم إنشاء القالب «:name».', ['name' => trim($data['name'])]));
    }

    public function update(Request $request, PrintTemplate $template): RedirectResponse
    {
        $this->own($request, $template);
        $data = $request->validate(['name' => ['required', 'string', 'max:80']] + $this->optionRules(), [], ['name' => __('اسم القالب')]);
        $template->update(['name' => trim($data['name']), 'options' => PrintTemplates::normalize(PrintTemplates::fromForm($data, $template->format), $template->format)]);

        return back()->with('status', __('تم حفظ القالب «:name».', ['name' => $template->name]));
    }

    /** القالب القياسي: خياراته في إعدادات المنشأة (والشعار والتذييل فيها كما كانت) */
    public function updateStandard(Request $request, string $format): RedirectResponse
    {
        $est = $this->owner($request)->establishment;
        $doc = $this->document($request);
        abort_unless(isset(PrintTemplates::formatsOf($doc)[$format]), 404);
        $o = PrintTemplates::normalize(PrintTemplates::fromForm($request->validate($this->optionRules()), $format), $format);
        $inv = $est->settings['invoice'] ?? [];
        if ($doc !== PrintTemplates::INVOICE) {
            $keys = ['logo_place', 'logo_size', 'footer_place', 'note', ...(Letterhead::supports($doc) ? array_keys(Letterhead::options([])) : [])];
            $inv['docs'][$doc][$format] = array_intersect_key($o, array_flip($keys));
            $est->update(['settings' => array_merge($est->settings ?? [], ['invoice' => $inv])]);

            return back()->with('status', __('تم حفظ القالب القياسي (:format).', ['format' => __(PrintTemplates::FORMATS[$format])]));
        }
        $inv['logo_size'][$format] = $o['logo_size'];
        $inv['logo_place'][$format] = $o['logo_place'];
        $inv['footer_place'][$format] = $o['footer_place'];
        $inv['standard'][$format] = array_intersect_key($o, array_flip(['show_terms', 'show_sku', 'show_barcode', 'font', 'qr_size', 'closing', 'order', 'hide', 'header', 'swap', ...array_keys(PrintTemplates::banner([], (string) $format))]));
        $est->update(['settings' => array_merge($est->settings ?? [], ['invoice' => $inv])]);

        return back()->with('status', __('تم حفظ القالب القياسي (:format).', ['format' => __(PrintTemplates::FORMATS[$format])]));
    }

    /** القالب الافتراضي للمنشأة لنوع */
    public function makeDefault(Request $request): RedirectResponse
    {
        $est = $this->owner($request)->establishment;
        $doc = $this->document($request);
        $data = $request->validate(['format' => ['required', Rule::in(array_keys(PrintTemplates::formatsOf($doc)))], 'key' => ['required', 'string', 'max:24']]);
        if ($data['key'] !== PrintTemplates::STANDARD) {
            PrintTemplate::where(['establishment_id' => $est->id, 'document' => $doc, 'format' => $data['format'], 'public_id' => $data['key']])->firstOrFail();
        }
        $inv = $est->settings['invoice'] ?? [];
        $key = $data['key'] === PrintTemplates::STANDARD ? null : $data['key'];
        if ($doc === PrintTemplates::INVOICE) {
            $inv['defaults'][$data['format']] = $key;
        } else {
            $inv['doc_defaults'][$doc][$data['format']] = $key;
        }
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
            $tpl = $key ? PrintTemplate::where(['establishment_id' => $u->establishment_id, 'document' => PrintTemplates::INVOICE, 'format' => $r->printFormat(), 'public_id' => $key])->first() : null;
            $r->update(['print_template_id' => $tpl?->id]);
        }

        return back()->with('status', __('تم حفظ قوالب الأجهزة.'));
    }

    public function destroy(Request $request, PrintTemplate $template): RedirectResponse
    {
        $this->own($request, $template);
        $est = $template->establishment;
        $inv = $est->settings['invoice'] ?? [];
        $path = $template->document === PrintTemplates::INVOICE ? 'defaults.'.$template->format : 'doc_defaults.'.$template->document.'.'.$template->format;
        if (data_get($inv, $path) === $template->public_id) {
            data_set($inv, $path, null);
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
            'qr_size' => ['nullable', Rule::in(array_keys(PrintTemplates::QR_SIZES))],
            'closing' => ['nullable', 'string', 'max:300'],
            'note' => ['nullable', 'string', 'max:500'],
            // تخطيط الفاتورة: الظاهر من الأقسام والحقول، وترتيب الأقسام، وأعمدة رأس A4 (PrintTemplates::fromForm)
            'layout' => ['nullable', 'boolean'],
            'show' => ['nullable', 'array', 'max:40'], 'show.*' => ['string', 'max:24'],
            'order' => ['nullable', 'array', 'max:20'], 'order.*' => ['string', 'max:24'],
            'header' => ['nullable', Rule::in(array_keys(PrintTemplates::HEADERS))],
            'swap' => ['nullable', 'array'], 'swap.*' => [Rule::in(PrintTemplates::SWAPPABLE)],
            // لافتة الإيصال الحراري (TAS-3226)
            'banner_size' => ['nullable', Rule::in(array_keys(PrintTemplates::BANNER_SIZES))],
            'banner_frame' => ['nullable', Rule::in(array_keys(PrintTemplates::BANNER_FRAMES))],
            'banner_place' => ['nullable', Rule::in(array_keys(PrintTemplates::BANNER_PLACES))],
            // الرمز الترويجي (TAS-3701)
            'promo_target' => ['nullable', Rule::in(array_keys(PrintTemplates::PROMO_TARGETS))],
            'promo_url' => ['nullable', 'required_if:promo_target,url', 'url:http,https', 'max:300'],
            'promo_text' => ['nullable', 'string', 'max:120'],
            // ترويسة المستندات الرسمية (TAS-3230)
            'lh_form' => ['nullable', 'boolean'],
            'lh_layout' => ['nullable', Rule::in(array_keys(Letterhead::LAYOUTS))],
            'lh_contacts' => ['nullable', Rule::in(array_keys(Letterhead::CONTACTS))],
            'lh_rule' => ['nullable', Rule::in(array_keys(Letterhead::RULES))],
            'lh_show' => ['nullable', 'array'], 'lh_show.*' => [Rule::in(array_keys(Letterhead::FIELDS))],
        ] + collect(PrintTemplates::BANNER_TEXTS + Letterhead::TEXTS)->map(fn ($max) => ['nullable', 'string', 'max:'.$max])->all();
    }

    /** المستند من الطلب (document)، والافتراضي الفاتورة */
    private function document(Request $request): string
    {
        return $request->validate(['document' => ['nullable', Rule::in(array_keys(PrintTemplates::DOCUMENTS))]])['document'] ?? PrintTemplates::INVOICE;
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
