<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\TaxRate;
use App\Services\Tax;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** أنواع الضريبة للمنشأة وإعدادات التسعير الضريبي */
class TaxController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('settings'), 403);
        $est = $request->user()->establishment;
        $rates = TaxRate::where('establishment_id', $est->id)->withCount('products')->orderByDesc('is_default')->orderBy('category')->orderBy('id')->get();

        return view('taxes', [
            'est' => $est,
            'rates' => $rates,
            'unassigned' => Product::where('establishment_id', $est->id)->whereNull('tax_rate_id')->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $estId = $request->user()->establishment_id;
        $rate = TaxRate::create($this->validated($request) + ['establishment_id' => $estId]);
        $this->afterSave($rate);

        return back()->with('status', __('تمت إضافة «:name».', ['name' => $rate->name]));
    }

    public function update(Request $request, TaxRate $taxRate): RedirectResponse
    {
        abort_unless($taxRate->establishment_id === $request->user()->establishment_id, 404);
        $data = $this->validated($request);
        if ($taxRate->is_default && ! $data['is_active']) {
            return back()->withErrors(['is_active' => __('لا يمكن إيقاف النوع الافتراضي؛ اختر نوعًا افتراضيًا آخر أولًا.')]);
        }
        $taxRate->update($data);
        $this->afterSave($taxRate);

        return back()->with('status', __('تم تحديث «:name». الفواتير السابقة تبقى بضريبتها وقت إصدارها.', ['name' => $taxRate->name]));
    }

    public function makeDefault(Request $request, TaxRate $taxRate): RedirectResponse
    {
        abort_unless($taxRate->establishment_id === $request->user()->establishment_id && $request->user()->can('settings'), 404);
        DB::transaction(function () use ($taxRate) {
            TaxRate::where('establishment_id', $taxRate->establishment_id)->update(['is_default' => false]);
            $taxRate->update(['is_default' => true, 'is_active' => true]);
            $this->afterSave($taxRate);
        });

        return back()->with('status', __('«:name» أصبح النوع الافتراضي للأصناف.', ['name' => $taxRate->name]));
    }

    /** طريقة التسعير: الأسعار شاملة الضريبة أو تضاف عليها */
    public function pricing(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        $request->user()->establishment->update(['prices_include_vat' => $request->boolean('prices_include_vat')]);

        return back()->with('status', __('تم حفظ طريقة التسعير.'));
    }

    /** العربون: سند قبض فقط والفاتورة الضريبية عند البيع (الأصل)، أو فاتورة دفعة مقدمة ضريبية عند القبض (TAS-3032) */
    public function prepayments(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        $request->validate(['prepayment_invoice' => ['nullable', 'boolean']]);
        $request->user()->establishment->update(['prepayment_invoice' => $request->boolean('prepayment_invoice')]);

        return back()->with('status', __('تم حفظ طريقة توثيق الدفعات المقدمة.'));
    }

    private function afterSave(TaxRate $rate): void
    {
        Tax::flush();
        // نسبة المنشأة = نسبة النوع الافتراضي (لو أساسي)
        $default = TaxRate::where('establishment_id', $rate->establishment_id)->where('is_default', true)->first();
        if ($default) {
            $default->establishment()->update(['vat_rate' => $default->category === 'S' ? $default->rate : 0]);
        }
    }

    private function validated(Request $request): array
    {
        abort_unless($request->user()->can('settings'), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'category' => ['required', Rule::in(array_keys(TaxRate::CATEGORIES))],
            'rate' => ['nullable', 'numeric', 'min:0', 'max:100', 'required_if:category,S'],
            'exemption_code' => ['nullable', 'string', 'max:20'],
            'is_active' => ['nullable', 'boolean'],
        ], ['rate.required_if' => __('اكتب النسبة.')]);
        $cat = $data['category'];
        if ($cat === 'S') {
            if ((float) $data['rate'] <= 0) {
                throw ValidationException::withMessages(['rate' => __('يجب أن تكون النسبة الأساسية أكبر من صفر.')]);
            }
            $data['exemption_code'] = null;
        } else {
            $data['rate'] = 0;
            $codes = TaxRate::EXEMPTIONS[$cat];
            if (! isset($codes[$data['exemption_code'] ?? ''])) {
                throw ValidationException::withMessages(['exemption_code' => __($cat === 'O' ? 'اختر سبب عدم الخضوع المعتمد من الهيئة.' : 'اختر سبب الإعفاء المعتمد من الهيئة.')]);
            }
        }
        $data['exemption_reason'] = $data['exemption_code'] ? TaxRate::EXEMPTIONS[$cat][$data['exemption_code']] : null;
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
