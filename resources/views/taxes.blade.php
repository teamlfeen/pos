@php
    use App\Models\TaxRate;
    $registered = (bool) $est->vat_number;
    $tone = ['S' => '', 'Z' => 'badge-good', 'E' => 'badge-warn', 'O' => ''];
@endphp
<x-layouts.app title="الضرائب">
    <x-slot:actions><button type="button" class="btn btn-primary" onclick='openForm("dlg-tax", {category: "S", rate: 15, is_active: 1})'>+ نوع ضريبة</button></x-slot:actions>
    @unless ($registered)
        <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
            لا يوجد رقم ضريبي للمنشأة، لذا تصدر كل المبيعات <b>بدون ضريبة</b> (خارج النطاق) مهما كان نوع الصنف. أضف الرقم الضريبي من
            <a href="{{ route('structure') }}" class="underline">المنشأة والفروع</a> لتبدأ تحصيل الضريبة.
        </div>
    @endunless

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="الرقم الضريبي" :value="$est->vat_number ?: 'غير مسجل'" :tone="$registered ? null : 'warn'" />
        <x-stat label="النوع الافتراضي" :value="$rates->firstWhere('is_default', true)?->label() ?? '—'" :hint="$unassigned.' صنف يستخدم الافتراضي'" />
        <x-stat label="أنواع الضريبة المفعّلة" :value="$rates->where('is_active', true)->count()" :hint="$rates->where('category', '!=', 'S')->count().' منها صفرية/معفاة/خارج النطاق'" />
        <form method="POST" action="{{ route('taxes.pricing') }}" class="card flex flex-col justify-center gap-2 !p-4">
            @csrf @method('PUT')
            <div class="text-xs font-medium text-slate-500">طريقة التسعير</div>
            <label class="flex items-center gap-2 text-sm"><input type="radio" name="prices_include_vat" value="1" @checked($est->prices_include_vat) onchange="this.form.submit()"> أسعار البيع شاملة الضريبة</label>
            <label class="flex items-center gap-2 text-sm"><input type="radio" name="prices_include_vat" value="0" @checked(! $est->prices_include_vat) onchange="this.form.submit()"> الضريبة تضاف على السعر</label>
        </form>
    </div>

    <div class="mb-3 flex items-center justify-between">
        <p class="text-sm text-slate-500">كل صنف يأخذ نوع ضريبته (أو الافتراضي). وتُحفظ الفئة وسبب الإعفاء على سطر الفاتورة وتُرسل إلى الهيئة كما هي، وتظهر في الإقرار الضريبي.</p>
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>الاسم</th><th>الفئة</th><th class="text-end">النسبة</th><th>سبب الإعفاء (رمز الهيئة)</th><th class="text-end">الأصناف</th><th>الحالة</th><th></th></tr></thead>
            <tbody>
            @foreach ($rates as $r)
                <tr>
                    <td class="font-medium">{{ $r->name }} @if ($r->is_default)<span class="badge ms-1">الافتراضي</span>@endif</td>
                    <td><span class="badge {{ $tone[$r->category] }}">{{ TaxRate::CATEGORIES[$r->category] }}</span></td>
                    <td class="text-end tabular-nums">{{ (float) $r->rate }}%</td>
                    <td class="text-sm">@if ($r->exemption_code){{ $r->exemption_reason }} <span dir="ltr" class="text-xs text-slate-500">{{ $r->exemption_code }}</span>@else<span class="text-slate-400">—</span>@endif</td>
                    <td class="text-end tabular-nums">{{ $r->products_count + ($r->is_default ? $unassigned : 0) }}</td>
                    <td><span @class(['badge', 'badge-good' => $r->is_active])>{{ $r->is_active ? 'مفعّل' : 'موقوف' }}</span></td>
                    <td class="whitespace-nowrap text-end">
                        @unless ($r->is_default)
                            <form method="POST" action="{{ route('taxes.default', $r) }}" class="inline">@csrf<button class="text-sm text-slate-500 hover:text-brand-600">اجعله الافتراضي</button></form>
                        @endunless
                        <button type="button" class="ms-2 text-sm text-slate-500 hover:text-brand-600" onclick='openForm("dlg-tax", {{ json_encode(["name" => $r->name, "category" => $r->category, "rate" => (float) $r->rate, "exemption_code" => $r->exemption_code, "is_active" => $r->is_active]) }}, "{{ route('taxes.update', $r) }}")'>تعديل</button>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <x-form-dialog id="dlg-tax" label="نوع ضريبة" :action="route('taxes.store')">
        <div class="sm:col-span-2"><label class="label">الاسم</label><input name="name" class="input" required placeholder="مثلًا: نسبة صفرية — أدوية"></div>
        <div><label class="label">الفئة</label>
            <select name="category" class="input" data-on-open onchange="taxCategory(this)">@foreach (TaxRate::CATEGORIES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
        </div>
        <div data-rate><label class="label">النسبة %</label><input name="rate" type="number" step="0.01" min="0" max="100" class="input" dir="ltr"></div>
        <div data-reason class="sm:col-span-2"><label class="label">سبب الإعفاء المعتمد من الهيئة</label>
            <select name="exemption_code" class="input">
                @foreach (TaxRate::EXEMPTIONS as $cat => $codes)
                    @foreach ($codes as $code => $text)<option value="{{ $code }}" data-cat="{{ $cat }}">{{ $text }} — {{ $code }}</option>@endforeach
                @endforeach
            </select>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> مفعّل</label>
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
