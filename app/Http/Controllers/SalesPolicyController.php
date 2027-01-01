<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Role;
use App\Platform\PosControls;
use App\Support\Addons;
use App\Support\BusinessDay;
use App\Support\DocumentNumber;
use App\Support\InvoiceTerms;
use App\Support\SalesPolicy;
use App\Support\ScaleBarcode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * صفحة «البيع والسياسات» (TAS-2769): قواعد البيع والميزان (تُحفظ في manage.sales-settings)، والحد الأعلى للخصم،
 * والمرتجع والاستبدال، والتقريب، والضمان، وشروط الفاتورة (تُحرَّر في «الطباعة والقوالب»)، وسياسات المتجر الإلكتروني.
 * كل قسم يُحفظ من نافذته وحده، والتعديل لمالك المنشأة.
 */
class SalesPolicyController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment;

        return view('settings.sales-policies', [
            'est' => $est,
            'isOwner' => $request->user()->isOwner(),
            'policy' => SalesPolicy::for($est),
            'scale' => ScaleBarcode::settings($est),
            'scaleOn' => Addons::on($est, 'scale'),
            'roles' => Role::query()->where('establishment_id', $est->id)->orderBy('id')->get(['id', 'name', 'max_discount_percent', 'permissions']),
            'terms' => InvoiceTerms::for($est),
            'warrantyOn' => Addons::on($est, 'warranty'),
            'warrantyProducts' => Product::query()->where('establishment_id', $est->id)->where('warranty_months', '>', 0)->count(),
            'storeOn' => Addons::on($est, 'online_store'),
            'locks' => PosControls::locks($est),
            'numbering' => DocumentNumber::overview($est),
        ]);
    }

    public function update(Request $request, string $section): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $est = $request->user()->establishment;
        $policies = $est->settings['policies'] ?? [];

        if ($section === 'numbering') {
            return $this->numbering($request, $est);
        }

        switch ($section) {
            case 'discount':
                $data = $request->validate(['discount_cap' => ['nullable', 'numeric', 'min:0', 'max:100'], 'line' => ['boolean'], 'invoice' => ['boolean'], 'codes' => ['boolean']]);
                // أزرار الخصم في نقطة البيع (TAS-3702)
                $saved = SalesPolicy::for($est, raw: true)['discounts'];
                $policies['discounts'] = array_map(fn ($k) => array_key_exists($k, $data) ? (bool) $data[$k] : $saved[$k], ['line' => 'line', 'invoice' => 'invoice', 'codes' => 'codes']);
                // المثبّت من المنصة (TAS-3020) لا يتغير من هنا، ويبقى المحفوظ ليعود عند فتح القفل
                PosControls::lock($est, 'discount_cap') || $policies['discount_cap'] = $data['discount_cap'] === null ? null : round((float) $data['discount_cap'], 2);
                $msg = __('تم حفظ إعدادات الخصم.');
                break;
            case 'returns':
                $data = $request->validate([
                    'enabled' => ['boolean'],
                    'days' => ['nullable', 'integer', 'min:0', 'max:365'],
                    'exchange_days' => ['nullable', 'integer', 'min:0', 'max:365'],
                    'conditions' => ['nullable', 'string', 'max:600'],
                    'print' => ['boolean'],
                    'bnpl_refund' => ['nullable', Rule::in(array_keys(SalesPolicy::BNPL_REFUNDS))],
                    'fee' => ['nullable', 'numeric', 'min:0', 'max:100000', Rule::when($request->input('fee_type') === 'percent', ['max:100'])],
                    'fee_type' => ['nullable', Rule::in(['fixed', 'percent'])],
                    'shipping' => ['nullable', Rule::in(array_keys(SalesPolicy::RETURN_SHIPPING))],
                    'refund_days' => ['nullable', 'integer', 'min:1', 'max:90'],
                ]);
                $policies['returns'] = [
                    'enabled' => (bool) ($data['enabled'] ?? false),
                    'days' => $data['days'] ?? null,
                    'exchange_days' => $data['exchange_days'] ?? null,
                    'conditions' => trim((string) ($data['conditions'] ?? '')) ?: null,
                    'print' => (bool) ($data['print'] ?? false),
                    'bnpl_refund' => $data['bnpl_refund'] ?? 'same_or_exchange',
                    'fee' => isset($data['fee']) && (float) $data['fee'] > 0 ? round((float) $data['fee'], 2) : null,
                    'fee_type' => $data['fee_type'] ?? 'fixed',
                    'shipping' => $data['shipping'] ?? null,
                    'refund_days' => $data['refund_days'] ?? null,
                ];
                $msg = __('تم حفظ سياسة المرتجع والاستبدال.');
                break;
            case 'rounding':
                $data = $request->validate(['fraction' => ['boolean'], 'step' => ['nullable', Rule::in(array_keys(SalesPolicy::ROUNDING_STEPS))]]);
                $policies['rounding'] = ['fraction' => (bool) ($data['fraction'] ?? false), 'step' => (string) ($data['step'] ?? '1')];
                $msg = __('تم حفظ إعدادات التقريب.');
                break;
            case 'day':
                $data = $request->validate(['start' => ['required', 'integer', Rule::in(BusinessDay::HOURS)]]);
                $policies['day'] = ['start' => (int) $data['start']];
                $msg = __('تم حفظ بداية اليوم التجاري.');
                break;
            case 'preorder':
                $data = $request->validate(['route' => ['required', Rule::in(array_keys(SalesPolicy::PREORDER_ROUTES))]]);
                $policies['preorder'] = ['route' => $data['route']];
                $msg = __('تم حفظ إعدادات الطلب المسبق.');
                break;
            case 'warranty':
                $data = $request->validate(['claim_term' => ['required', Rule::in(array_keys(SalesPolicy::WARRANTY_CLAIM_TERMS))]]);
                $policies['warranty'] = ['claim_term' => $data['claim_term']];
                $msg = __('تم حفظ إعدادات الضمان.');
                break;
            case 'pos':
                $data = $request->validate([
                    'credit' => ['boolean'],
                    'bnpl' => ['boolean'],
                    'customer_prompt' => ['required', Rule::in(array_keys(SalesPolicy::CUSTOMER_PROMPTS))],
                    'customer_prompt_min' => ['nullable', 'required_if:customer_prompt,above', 'numeric', 'min:0', 'max:9999999'],
                    'credit_days' => ['nullable', 'integer', 'min:0', 'max:365'],
                    'shift_denominations' => ['boolean'],
                    'lock_minutes' => ['nullable', 'integer', Rule::in(SalesPolicy::LOCK_MINUTES)],
                ], ['customer_prompt_min.required_if' => __('اكتب المبلغ الذي يبدأ عنده التنبيه.')], ['credit_days' => __('مدة السداد الافتراضية')]);
                $saved = SalesPolicy::for($est, raw: true)['pos'];
                $policies['pos'] = [
                    'credit' => PosControls::lock($est, 'credit') ? $saved['credit'] : (bool) ($data['credit'] ?? false),
                    'bnpl' => PosControls::lock($est, 'bnpl') ? $saved['bnpl'] : (bool) ($data['bnpl'] ?? false),
                    'customer_prompt' => $data['customer_prompt'],
                    'customer_prompt_min' => $data['customer_prompt'] === 'above' ? round((float) $data['customer_prompt_min'], 2) : null,
                    'credit_days' => isset($data['credit_days']) ? (int) $data['credit_days'] : null,
                    'shift_denominations' => (bool) ($data['shift_denominations'] ?? false),
                    'lock_minutes' => (int) ($data['lock_minutes'] ?? 0),
                ];
                $msg = __('تم حفظ إعدادات الدفع في نقطة البيع.');
                break;
            default: // store
                $rules = ['show' => ['boolean']] + collect(SalesPolicy::STORE_TEXTS)->map(fn () => ['nullable', 'string', 'max:2000'])->all();
                $data = $request->validate($rules);
                $policies['store'] = ['show' => (bool) ($data['show'] ?? false)]
                    + collect(SalesPolicy::STORE_TEXTS)->map(fn ($l, $k) => trim((string) ($data[$k] ?? '')) ?: null)->all();
                $msg = __('تم حفظ سياسات المتجر.');
        }

        $est->update(['settings' => array_merge($est->settings ?? [], ['policies' => $policies])]);

        return redirect(route('sales-policies.index').'#'.$section)->with('status', $msg);
    }

    /** ترقيم المستندات (TAS-3280): بادئة كل نوع وعدد خانات الرقم ورقم البداية، ويُطبَّق على كل الفروع */
    private function numbering(Request $request, $est): RedirectResponse
    {
        $types = array_keys(DocumentNumber::CONFIGURABLE);
        $input = collect((array) $request->input('numbering'))->only($types)
            ->map(fn ($c) => ['prefix' => strtoupper(trim((string) ($c['prefix'] ?? '')))] + (array) $c)->all();
        $request->merge(['numbering' => $input]);
        $rules = [];
        foreach ($types as $t) {
            $rules["numbering.$t.prefix"] = in_array($t, DocumentNumber::REGISTER_SERIES, true) ? ['prohibited']
                : ['required', 'regex:/^[A-Z0-9]{1,6}$/', Rule::notIn(DocumentNumber::reserved($est, $t))];
            $rules["numbering.$t.digits"] = ['required', 'integer', Rule::in(DocumentNumber::DIGITS)];
            $rules["numbering.$t.start"] = ['nullable', 'integer', 'min:1', 'max:999999999'];
        }
        $names = collect(DocumentNumber::CONFIGURABLE)->flatMap(fn ($l, $t) => [
            "numbering.$t.prefix" => __('بادئة :doc', ['doc' => __($l)]), "numbering.$t.digits" => __('خانات :doc', ['doc' => __($l)]), "numbering.$t.start" => __('بداية :doc', ['doc' => __($l)]),
        ])->all();
        $data = $request->validate($rules, [
            'numbering.*.prefix.regex' => __('البادئة من 1 إلى 6 أحرف إنجليزية أو أرقام، بلا مسافات ولا شرطات.'),
            'numbering.*.prefix.not_in' => __('هذه البادئة لمستند آخر الآن أو سابقًا، فاختر غيرها حتى لا يتكرر رقم.'),
        ], $names)['numbering'];

        $prefixes = array_filter(array_column($data, 'prefix'));
        if (count($prefixes) !== count(array_unique($prefixes))) {
            return back()->withErrors(['numbering' => __('لكل مستند بادئة مختلفة.')])->withInput();
        }

        DocumentNumber::configure($est, collect($data)->map(fn ($c) => [
            'prefix' => $c['prefix'] ?? '', 'digits' => (int) $c['digits'], 'start' => isset($c['start']) ? (int) $c['start'] : null,
        ])->all());

        return redirect(route('sales-policies.index').'#numbering')->with('status', __('تم حفظ ترقيم المستندات.'));
    }
}
