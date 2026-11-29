@php use App\Models\EmployeeExitVisa; @endphp
{{-- نافذة تأشيرة الخروج والعودة: openForm('dlg-visa') للإضافة، أو بالقيم ورابط التعديل --}}
<x-form-dialog id="dlg-visa" :label="__('تأشيرة خروج وعودة')" :action="route('hr.exit-visas.store', $e)">
    <div><label class="label">{{ __('النوع') }}</label><select name="type" class="input" required>@foreach (EmployeeExitVisa::TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    <div><label class="label">{{ __('رقم التأشيرة') }}</label><input name="number" class="input" dir="ltr" maxlength="30"></div>
    <div><label class="label">{{ __('تاريخ الإصدار') }}</label><input name="issued_on" type="date" class="input"></div>
    <div><label class="label">{{ __('تاريخ الخروج') }}</label><input name="departs_on" type="date" class="input" data-on-open></div>
    <div><label class="label">{{ __('المدة (يوم)') }}</label><input name="duration_days" type="number" min="1" max="730" class="input" required data-on-open></div>
    <div><label class="label">{{ __('العودة المتوقعة') }}</label><div class="input flex items-center bg-slate-50 text-slate-500 dark:bg-slate-800/50" data-visa-return dir="ltr">—</div></div>
    <p class="sm:col-span-2 -mt-1 text-xs text-slate-500">{{ __('تُحسب العودة المتوقعة من تاريخ الخروج والمدة. اترك تاريخ الخروج فارغًا إن لم يغادر بعد، وحين يغادر يصير دوامه «خارج المملكة» ويظهر تنبيه قبل انتهاء المدة بـ:count يومًا.', ['count' => EmployeeExitVisa::ALERT_DAYS]) }}</p>
    <div class="sm:col-span-2"><label class="label">{{ __('ملاحظات') }}</label><input name="notes" class="input" maxlength="500"></div>
</x-form-dialog>
<script>
    (() => {
        const form = document.querySelector('#dlg-visa form'), out = form.querySelector('[data-visa-return]');
        const calc = () => {
            const d = form.elements.departs_on.value, n = parseInt(form.elements.duration_days.value, 10);
            if (!d || !n) { out.textContent = '—'; return; }
            const t = new Date(d + 'T00:00:00Z'); t.setUTCDate(t.getUTCDate() + n);
            out.textContent = t.toISOString().slice(0, 10);
        };
        ['departs_on', 'duration_days'].forEach(n => { form.elements[n].addEventListener('input', calc); form.elements[n].addEventListener('change', calc); });
    })();
</script>
