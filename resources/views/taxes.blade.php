@php
    use App\Models\TaxRate;
    $registered = (bool) $est->vat_number;
    $tone = ['S' => '', 'Z' => 'badge-good', 'E' => 'badge-warn', 'O' => ''];
@endphp
<x-layouts.app :title="__('الضرائب')">
    <x-slot:actions><button type="button" class="btn btn-primary" onclick='openForm("dlg-tax", {category: "S", rate: 15, is_active: 1})'>+ {{ __('نوع ضريبة') }}</button></x-slot:actions>
    @unless ($registered)
        <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
            {{ __('لا يوجد رقم ضريبي للمنشأة، لذا تصدر كل المبيعات') }} <b>{{ __('بدون ضريبة') }}</b> {{ __('(خارج النطاق) مهما كان نوع الصنف. أضف الرقم الضريبي من') }}
            <a href="{{ route('structure') }}" class="underline">{{ __('المنشأة') }}</a> {{ __('لتبدأ تحصيل الضريبة.') }}
        </div>
    @endunless

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('الرقم الضريبي')" :value="$est->vat_number ?: __('غير مسجل')" :tone="$registered ? null : 'warn'" />
        <x-stat :label="__('النوع الافتراضي')" :value="$rates->firstWhere('is_default', true)?->label() ?? '—'" :hint="__(':count صنف يستخدم الافتراضي', ['count' => $unassigned])" />
        <x-stat :label="__('أنواع الضريبة المفعّلة')" :value="$rates->where('is_active', true)->count()" :hint="__(':count منها صفرية/معفاة/خارج النطاق', ['count' => $rates->where('category', '!=', 'S')->count()])" />
        <form method="POST" action="{{ route('taxes.pricing') }}" class="card flex flex-col justify-center gap-2 !p-4">
            @csrf @method('PUT')
            <div class="text-xs font-medium text-slate-500">{{ __('طريقة التسعير') }}</div>
            <label class="flex items-center gap-2 text-sm"><input type="radio" name="prices_include_vat" value="1" @checked($est->prices_include_vat) onchange="this.form.submit()"> {{ __('أسعار البيع شاملة الضريبة') }}</label>
            <label class="flex items-center gap-2 text-sm"><input type="radio" name="prices_include_vat" value="0" @checked(! $est->prices_include_vat) onchange="this.form.submit()"> {{ __('الضريبة تضاف على السعر') }}</label>
        </form>
    </div>

    @if ($registered)
        {{-- العربون: سند قبض فقط والفاتورة الضريبية عند البيع، أو فاتورة دفعة مقدمة عند القبض (TAS-3032) --}}
        <form method="POST" action="{{ route('taxes.prepayments') }}" class="card mb-4 !p-4" id="prepayments" data-prepayment-invoice="{{ $est->prepayment_invoice ? 1 : 0 }}">
            @csrf @method('PUT')
            <div class="text-xs font-medium text-slate-500">{{ __('الدفعات المقدمة (العربون)') }}</div>
            <div class="mt-2 grid gap-2 lg:grid-cols-2">
                <label class="flex items-start gap-2 text-sm"><input type="radio" name="prepayment_invoice" value="0" class="mt-1" @checked(! $est->prepayment_invoice) onchange="this.form.submit()">
                    <span><b>{{ __('سند قبض فقط، والفاتورة الضريبية عند البيع') }}</b><span class="block text-xs text-slate-500">{{ __('يُصدر للعربون سند قبض بلا ضريبة ولا رمز QR. وعند البيع تصدر فاتورة ضريبية بكامل المبلغ وضريبته، ويُخصم العربون منها كطريقة دفع.') }}</span></span></label>
                <label class="flex items-start gap-2 text-sm"><input type="radio" name="prepayment_invoice" value="1" class="mt-1" @checked($est->prepayment_invoice) onchange="this.form.submit()">
                    <span><b>{{ __('فاتورة ضريبية للدفعة المقدمة عند القبض') }}</b><span class="block text-xs text-slate-500">{{ __('تصدر فاتورة دفعة مقدمة تُبلَّغ للهيئة، وتُستحق ضريبتها وقت القبض، ثم تخصمها الفاتورة النهائية. اخترها إن طلبها محاسبك.') }}</span></span></label>
            </div>
        </form>
    @endif

    <div class="mb-3 flex items-center justify-between">
        <p class="text-sm text-slate-500">{{ __('كل صنف يأخذ نوع ضريبته (أو الافتراضي). وتُحفظ الفئة وسبب الإعفاء على سطر الفاتورة وتُرسل إلى الهيئة كما هي، وتظهر في الإقرار الضريبي.') }}</p>
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>{{ __('الاسم') }}</th><th>{{ __('الفئة') }}</th><th class="text-end">{{ __('النسبة') }}</th><th>{{ __('سبب الإعفاء (رمز الهيئة)') }}</th><th class="text-end">{{ __('الأصناف') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
            <tbody>
            @foreach ($rates as $r)
                <tr>
                    <td class="font-medium">{{ $r->name }} @if ($r->is_default)<span class="badge ms-1">{{ __('الافتراضي') }}</span>@endif</td>
                    <td><span class="badge {{ $tone[$r->category] }}">{{ __(TaxRate::CATEGORIES[$r->category]) }}</span></td>
                    <td class="text-end tabular-nums">{{ (float) $r->rate }}%</td>
                    <td class="text-sm">@if ($r->exemption_code){{ $r->exemption_reason }} <span dir="ltr" class="text-xs text-slate-500">{{ $r->exemption_code }}</span>@else<span class="text-slate-400">—</span>@endif</td>
                    <td class="text-end tabular-nums">{{ $r->products_count + ($r->is_default ? $unassigned : 0) }}</td>
                    <td><span @class(['badge', 'badge-good' => $r->is_active])>{{ $r->is_active ? __('مفعّل') : __('موقوف') }}</span></td>
                    <td class="whitespace-nowrap text-end">
                        @unless ($r->is_default)
                            <form method="POST" action="{{ route('taxes.default', $r) }}" class="inline">@csrf<button class="text-sm text-slate-500 hover:text-brand-600">{{ __('اجعله الافتراضي') }}</button></form>
                        @endunless
                        <button type="button" class="ms-2 text-sm text-slate-500 hover:text-brand-600" onclick='openForm("dlg-tax", {{ json_encode(["name" => $r->name, "category" => $r->category, "rate" => (float) $r->rate, "exemption_code" => $r->exemption_code, "is_active" => $r->is_active]) }}, "{{ route('taxes.update', $r) }}")'>{{ __('تعديل') }}</button>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <x-form-dialog id="dlg-tax" :label="__('نوع ضريبة')" :action="route('taxes.store')">
        <div class="sm:col-span-2"><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required placeholder="{{ __('مثلًا: نسبة صفرية — أدوية') }}"></div>
        <div><label class="label">{{ __('الفئة') }}</label>
            <select required name="category" class="input" data-on-open onchange="taxCategory(this)">@foreach (TaxRate::CATEGORIES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select>
        </div>
        <div data-rate><label class="label">{{ __('النسبة %') }}</label><input name="rate" type="number" step="0.01" min="0" max="100" class="input" dir="ltr"></div>
        <div data-reason class="sm:col-span-2"><label class="label">{{ __('سبب الإعفاء المعتمد من الهيئة') }}</label>
            <select name="exemption_code" class="input">
                @foreach (TaxRate::EXEMPTIONS as $cat => $codes)
                    @foreach ($codes as $code => $text)<option value="{{ $code }}" data-cat="{{ $cat }}">{{ __($text) }} — {{ $code }}</option>@endforeach
                @endforeach
            </select>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('مفعّل') }}</label>
    </x-form-dialog>
    <script>
        // الأساسية لها نسبة بدون سبب، والباقي نسبة صفر مع سبب من أكواد الهيئة الخاصة بالفئة
        function taxCategory(sel) {
            const form = sel.form, cat = sel.value, reason = form.elements.exemption_code;
            form.querySelector('[data-rate]').hidden = cat !== 'S';
            form.querySelector('[data-reason]').hidden = cat === 'S';
            [...reason.options].forEach(o => o.hidden = o.dataset.cat !== cat);
            if (reason.selectedOptions[0]?.dataset.cat !== cat) reason.value = [...reason.options].find(o => o.dataset.cat === cat)?.value ?? '';
        }
    </script>
</x-layouts.app>
