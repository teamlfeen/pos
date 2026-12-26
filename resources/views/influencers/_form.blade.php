@php use App\Models\Influencer; @endphp
{{-- نافذة المؤثر (إضافة وتعديل) — $codes: أكواد الخصم غير المربوطة بمؤثر آخر --}}
<x-form-dialog id="dlg-inf" :label="__('مؤثر')" :action="route('influencers.store')" wide :tabs="true">
    <div class="fd-sec">{{ __('المؤثر') }}</div>
    <div><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required maxlength="120"></div>
    <div><label class="label">{{ __('الجوال (اختياري)') }}</label><input name="phone" class="input" dir="ltr" maxlength="20" inputmode="tel"></div>
    @foreach (Influencer::PLATFORMS as $k => $l)
        <div><label class="label">{{ $l }}</label><input name="accounts[{{ $k }}]" class="input" dir="ltr" maxlength="120" placeholder="@username"></div>
    @endforeach
    <div class="sm:col-span-2"><label class="label">{{ __('ملاحظات (اختياري)') }}</label><input name="notes" class="input" maxlength="500"></div>
    <label class="sm:col-span-2 flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" checked> {{ __('مفعّل') }}</label>

    <div class="fd-sec">{{ __('الكود والرابط') }}</div>
    <div class="sm:col-span-2"><label class="label">{{ __('كود الخصم') }}</label><select name="code_mode" class="input" required data-on-open onchange="infCode(this.value)">
        <option value="new">{{ __('كود جديد بخصم نسبة على كل الأصناف') }}</option>
        <option value="existing">{{ __('كود موجود من «العروض الترويجية»') }}</option>
        <option value="none">{{ __('بلا كود (رابط التتبع فقط)') }}</option>
    </select></div>
    <div data-c="new"><label class="label">{{ __('الكود') }}</label><div class="flex gap-2"><input name="code" class="input font-mono uppercase tracking-wider" dir="ltr" maxlength="40" pattern="[A-Za-z0-9_\-]+" placeholder="NOURA10"><button type="button" class="btn btn-ghost shrink-0" onclick="infCodeGen()">{{ __('توليد') }}</button></div></div>
    <div data-c="new"><label class="label">{{ __('نسبة الخصم %') }}</label><input name="discount" type="number" step="0.01" min="0" max="100" class="input" dir="ltr"></div>
    <div data-c="new"><label class="label">{{ __('حد الاستخدام (اختياري)') }}</label><input name="max_uses" type="number" min="1" class="input" dir="ltr" placeholder="{{ __('بلا حد') }}"></div>
    <div data-c="existing" class="hidden sm:col-span-2"><label class="label">{{ __('العرض') }}</label><select name="promotion_id" class="input"><option value="">—</option>@foreach ($codes as $p)<option value="{{ $p->id }}">{{ $p->code }} — {{ $p->name }}</option>@endforeach</select>
        @if ($codes->isEmpty())<p class="mt-1 text-xs text-slate-500">{{ __('لا توجد أكواد متاحة. أنشئ عرضًا بكود من «العروض الترويجية».') }}</p>@endif</div>
    <div><label class="label">{{ __('رمز رابط التتبع (اختياري)') }}</label><input name="ref" class="input font-mono lowercase" dir="ltr" maxlength="40" pattern="[a-z0-9_\-]+" placeholder="{{ __('يُنشأ من الكود') }}"><p class="mt-1 text-xs text-slate-500">{{ __('رابط المتجر يصبح ‎…?ref=الرمز') }}</p></div>
    <p class="sm:col-span-2 text-xs text-slate-500">{{ __('يُنسب البيع للمؤثر إذا استُخدم كوده في نقطة البيع أو المتجر، أو إذا دخل العميل المتجر من رابطه خلال 30 يومًا قبل الطلب. الكود يغلب الرابط.') }}</p>

    <div class="fd-sec">{{ __('عمولة المؤثر') }}</div>
    <div><label class="label">{{ __('نوع العمولة') }}</label><select name="commission_type" class="input" required>@foreach (Influencer::COMMISSION as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    <div><label class="label">{{ __('القيمة') }}</label><input name="commission_value" type="number" step="0.01" min="0" class="input" dir="ltr" required value="0"></div>
    <p class="sm:col-span-2 text-xs text-slate-500">{{ __('تُحسب العمولة على صافي المبيعات قبل الضريبة بعد المرتجعات، والمبلغ الثابت لكل طلب لم يُرجع بالكامل.') }}</p>
</x-form-dialog>
<script>
    function infCode(m) { document.querySelectorAll('#dlg-inf [data-c]').forEach(el => el.classList.toggle('hidden', el.dataset.c !== m)); const f = document.querySelector('#dlg-inf form'); f.code.required = f.discount.required = m === 'new'; f.promotion_id.required = m === 'existing'; }
    function infCodeGen() {
        const abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789', r = crypto.getRandomValues(new Uint8Array(6)), f = document.querySelector('#dlg-inf form');
        const base = (f.name.value.normalize('NFKD').replace(/[^A-Za-z0-9]/g, '').toUpperCase().slice(0, 8));
        f.code.value = (base || Array.from(r, n => abc[n % abc.length]).join('')) + (base ? Math.floor(10 + Math.random() * 90) : '');
    }
</script>
