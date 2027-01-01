{{-- نافذة إضافة أصل ثابت --}}
@php use App\Models\FixedAsset; $tzNow = now(config('app.display_timezone')); @endphp
<x-form-dialog id="dlg-asset" :label="__('أصل ثابت')" :action="route('accounting.assets.store')" wide :tabs="true">
    <div class="fd-sec">{{ __('البيانات') }}</div>
    <div class="sm:col-span-2"><label class="label" for="fa-name">{{ __('اسم الأصل') }}</label><input id="fa-name" name="name" maxlength="150" class="input" required placeholder="{{ __('مثال: ثلاجة عرض المعرض') }}"></div>
    <div><label class="label" for="fa-cat">{{ __('الفئة') }}</label><select id="fa-cat" name="category" class="input" required data-on-open onchange="faCategory(this)">@foreach (FixedAsset::CATEGORIES as $k => [$l, , $life])<option value="{{ $k }}" data-life="{{ $life }}">{{ __($l) }}</option>@endforeach</select></div>
    <div><label class="label" for="fa-serial">{{ __('الرقم التسلسلي') }}</label><input id="fa-serial" name="serial" maxlength="100" class="input" dir="ltr" placeholder="{{ __('اختياري') }}"></div>
    <div><label class="label" for="fa-dept">{{ __('القسم (مركز التكلفة)') }}</label><select id="fa-dept" name="department_id" class="input"><option value="">—</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->label }}</option>@endforeach</select></div>
    <div><label class="label" for="fa-branch">{{ __('الفرع') }}</label><select id="fa-branch" name="branch_id" class="input"><option value="">{{ __('المنشأة') }}</option>@foreach ($allBranches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
    <div class="sm:col-span-2"><label class="label" for="fa-notes">{{ __('ملاحظات') }}</label><input id="fa-notes" name="notes" maxlength="500" class="input" placeholder="{{ __('الموقع، الضمان…') }}"></div>
    <div class="fd-sec">{{ __('التكلفة والإهلاك') }}</div>
    <div><label class="label" for="fa-date">{{ __('تاريخ الشراء') }}</label><input id="fa-date" name="acquired_on" type="date" value="{{ $tzNow->toDateString() }}" max="{{ $tzNow->toDateString() }}" class="input" required onchange="document.getElementById('fa-start').value = this.value.slice(0, 7)"></div>
    <div><label class="label" for="fa-start">{{ __('بداية الإهلاك') }}</label><input id="fa-start" name="depreciation_start" type="month" value="{{ $tzNow->format('Y-m') }}" class="input"></div>
    <div><label class="label" for="fa-cost">{{ __('التكلفة (بدون ضريبة)') }}</label><input id="fa-cost" name="cost" type="number" step="0.01" min="1" class="input" dir="ltr" required oninput="faPlan()"></div>
    <div><label class="label" for="fa-salvage">{{ __('قيمة الخردة') }}</label><input id="fa-salvage" name="salvage_value" type="number" step="0.01" min="0" value="0" class="input" dir="ltr" oninput="faPlan()"></div>
    <div><label class="label" for="fa-life">{{ __('العمر الإنتاجي (شهر)') }}</label><input id="fa-life" name="useful_life_months" type="number" min="1" max="600" value="120" class="input" dir="ltr" required oninput="faPlan()"></div>
    <p id="fa-plan" class="text-sm text-slate-500 sm:col-span-2"></p>
    <div class="fd-sec">{{ __('التمويل') }}</div>
    <div><label class="label" for="fa-funding">{{ __('التمويل') }}</label><select required id="fa-funding" name="funding" class="input" data-on-open onchange="faFunding(this)">@foreach (FixedAsset::FUNDING as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    <div data-fund="account"><label class="label" for="fa-acc">{{ __('صُرف من حساب') }}</label><select id="fa-acc" name="financial_account_id" class="input">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }} ({{ number_format((float) $a->balance, 2) }})</option>@endforeach</select></div>
    <div data-fund="account"><label class="label" for="fa-vat">{{ __('ضريبة المدخلات') }}</label><input id="fa-vat" name="vat" type="number" step="0.01" min="0" value="0" class="input" dir="ltr"><button type="button" class="mt-1 text-xs text-slate-500 hover:underline" onclick="document.getElementById('fa-vat').value = ((+document.getElementById('fa-cost').value || 0) * {{ (float) (auth()->user()->establishment->vat_rate ?? 15) / 100 }}).toFixed(2)">{{ __('احسب') }} {{ rtrim(rtrim(number_format((float) (auth()->user()->establishment->vat_rate ?? 15), 2), '0'), '.') }}%</button></div>
    <div data-fund="account"><label class="label" for="fa-sup">{{ __('المورد') }}</label><input id="fa-sup" name="supplier_name" maxlength="150" class="input" placeholder="{{ __('اختياري') }}"></div>
    <div data-fund="account"><label class="label" for="fa-inv">{{ __('رقم فاتورة المورد') }}</label><input id="fa-inv" name="supplier_invoice" maxlength="60" class="input" dir="ltr" placeholder="{{ __('اختياري') }}"></div>
    <div data-fund="opening" class="sm:col-span-2"><label class="label" for="fa-open">{{ __('الإهلاك المتراكم قبل النظام') }}</label><input id="fa-open" name="opening_accumulated" type="number" step="0.01" min="0" value="0" class="input" dir="ltr" oninput="faPlan()"><p class="mt-1 text-xs text-slate-500">{{ __('القيمة الدفترية (التكلفة − الإهلاك السابق) تُسجَّل في الأرصدة الافتتاحية، وبداية الإهلاك = أول شهر يحتسب فيه النظام الإهلاك.') }}</p></div>
</x-form-dialog>
<script>
    function faCategory(sel) { document.getElementById('fa-life').value = sel.selectedOptions[0].dataset.life; faPlan(); }
    function faFunding(sel) {
        document.querySelectorAll('#dlg-asset [data-fund]').forEach(el => { el.hidden = el.dataset.fund !== sel.value; el.querySelectorAll('input,select').forEach(i => i.disabled = el.hidden); });
        faPlan();
    }
    function faPlan() {
        const cost = +document.getElementById('fa-cost').value || 0, salvage = +document.getElementById('fa-salvage').value || 0, life = Math.max(1, +document.getElementById('fa-life').value || 1);
        const open = document.getElementById('fa-funding').value === 'opening' ? (+document.getElementById('fa-open').value || 0) : 0;
        const m = (cost - salvage) / life, left = cost - salvage - open;
        document.getElementById('fa-plan').textContent = cost > salvage ? __('إهلاك شهري :m (سنوي :y) — يكتمل بعد :n شهر.').replace(':m', m.toFixed(2)).replace(':y', (m * 12).toFixed(2)).replace(':n', Math.ceil(Math.max(0, left) / m)) : '';
    }
</script>
