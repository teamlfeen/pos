{{-- نافذة إضافة أصل ثابت --}}
@php use App\Models\FixedAsset; $tzNow = now(config('app.display_timezone')); @endphp
<x-form-dialog id="dlg-asset" label="أصل ثابت" :action="route('accounting.assets.store')" wide>
    <div class="sm:col-span-2"><label class="label" for="fa-name">اسم الأصل</label><input id="fa-name" name="name" maxlength="150" class="input" required placeholder="مثال: ثلاجة عرض المعرض"></div>
    <div><label class="label" for="fa-cat">الفئة</label><select id="fa-cat" name="category" class="input" required data-on-open onchange="faCategory(this)">@foreach (FixedAsset::CATEGORIES as $k => [$l, , $life])<option value="{{ $k }}" data-life="{{ $life }}">{{ $l }}</option>@endforeach</select></div>
    <div><label class="label" for="fa-serial">الرقم التسلسلي</label><input id="fa-serial" name="serial" maxlength="100" class="input" dir="ltr" placeholder="اختياري"></div>
    <div><label class="label" for="fa-dept">القسم (مركز التكلفة)</label><select id="fa-dept" name="department_id" class="input"><option value="">—</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->label }}</option>@endforeach</select></div>
    <div><label class="label" for="fa-branch">الفرع</label><select id="fa-branch" name="branch_id" class="input"><option value="">المنشأة</option>@foreach ($allBranches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
    <div><label class="label" for="fa-date">تاريخ الشراء</label><input id="fa-date" name="acquired_on" type="date" value="{{ $tzNow->toDateString() }}" max="{{ $tzNow->toDateString() }}" class="input" required onchange="document.getElementById('fa-start').value = this.value.slice(0, 7)"></div>
    <div><label class="label" for="fa-start">بداية الإهلاك</label><input id="fa-start" name="depreciation_start" type="month" value="{{ $tzNow->format('Y-m') }}" class="input"></div>
    <div><label class="label" for="fa-cost">التكلفة (بدون ضريبة)</label><input id="fa-cost" name="cost" type="number" step="0.01" min="1" class="input" dir="ltr" required oninput="faPlan()"></div>
    <div><label class="label" for="fa-salvage">قيمة الخردة</label><input id="fa-salvage" name="salvage_value" type="number" step="0.01" min="0" value="0" class="input" dir="ltr" oninput="faPlan()"></div>
    <div><label class="label" for="fa-life">العمر الإنتاجي (شهر)</label><input id="fa-life" name="useful_life_months" type="number" min="1" max="600" value="120" class="input" dir="ltr" required oninput="faPlan()"></div>
    <div><label class="label" for="fa-funding">التمويل</label><select id="fa-funding" name="funding" class="input" data-on-open onchange="faFunding(this)">@foreach (FixedAsset::FUNDING as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
    <div data-fund="account"><label class="label" for="fa-acc">صُرف من حساب</label><select id="fa-acc" name="financial_account_id" class="input">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }} ({{ number_format((float) $a->balance, 2) }})</option>@endforeach</select></div>
    <div data-fund="account"><label class="label" for="fa-vat">ضريبة المدخلات</label><input id="fa-vat" name="vat" type="number" step="0.01" min="0" value="0" class="input" dir="ltr"><button type="button" class="mt-1 text-xs text-slate-500 hover:underline" onclick="document.getElementById('fa-vat').value = ((+document.getElementById('fa-cost').value || 0) * {{ (float) (auth()->user()->establishment->vat_rate ?? 15) / 100 }}).toFixed(2)">احسب {{ rtrim(rtrim(number_format((float) (auth()->user()->establishment->vat_rate ?? 15), 2), '0'), '.') }}%</button></div>
    <div data-fund="account"><label class="label" for="fa-sup">المورد</label><input id="fa-sup" name="supplier_name" maxlength="150" class="input" placeholder="اختياري"></div>
    <div data-fund="account"><label class="label" for="fa-inv">رقم فاتورة المورد</label><input id="fa-inv" name="supplier_invoice" maxlength="60" class="input" dir="ltr" placeholder="اختياري"></div>
    <div data-fund="opening" class="sm:col-span-2"><label class="label" for="fa-open">الإهلاك المتراكم قبل النظام</label><input id="fa-open" name="opening_accumulated" type="number" step="0.01" min="0" value="0" class="input" dir="ltr" oninput="faPlan()"><p class="mt-1 text-xs text-slate-500">القيمة الدفترية (التكلفة − الإهلاك السابق) تُسجَّل في الأرصدة الافتتاحية، وبداية الإهلاك = أول شهر يحتسب فيه النظام الإهلاك.</p></div>
    <div class="sm:col-span-2"><label class="label" for="fa-notes">ملاحظات</label><input id="fa-notes" name="notes" maxlength="500" class="input" placeholder="الموقع، الضمان…"></div>
    <p id="fa-plan" class="text-sm text-slate-500 sm:col-span-2"></p>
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
        document.getElementById('fa-plan').textContent = cost > salvage ? 'إهلاك شهري ' + m.toFixed(2) + ' (سنوي ' + (m * 12).toFixed(2) + ') — يكتمل بعد ' + Math.ceil(Math.max(0, left) / m) + ' شهر.' : '';
    }
</script>
