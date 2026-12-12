{{-- دوام يوم: فترات الحضور والانصراف (دوام مقسوم أو استراحة)، تُفتح بـ Attendance::dayForm --}}
<x-form-dialog id="dlg-day" :label="__('دوام يوم')" :action="$action">
    <div class="sm:col-span-2"><label class="label">{{ __('التاريخ') }}</label><input name="date" type="date" class="input" readonly required></div>
    <div class="sm:col-span-2 grid gap-2" data-periods>
        @for ($i = 0; $i < \App\Services\HrService::MAX_PERIODS; $i++)
            <div class="grid grid-cols-[auto_1fr_1fr] items-end gap-2" data-period @if ($i) hidden @endif>
                <span class="pb-2.5 text-xs font-semibold text-slate-500">{{ __('الفترة :n', ['n' => $i + 1]) }}</span>
                <div><label class="label">{{ __('الحضور') }}</label><input name="periods[{{ $i }}][in]" type="time" class="input"></div>
                <div><label class="label">{{ __('الانصراف') }}</label><input name="periods[{{ $i }}][out]" type="time" class="input"></div>
            </div>
        @endfor
        <button type="button" class="justify-self-start text-sm font-semibold hover:underline" data-on-open data-add-period>+ {{ __('إضافة فترة') }}</button>
    </div>
    <div class="sm:col-span-2"><label class="label">{{ __('ملاحظة') }}</label><input name="note" class="input" placeholder="{{ __('سبب التعديل') }}"></div>
    <p class="sm:col-span-2 text-xs text-slate-500">{{ __('اترك انصراف الفترة الأخيرة فارغًا إن كان الموظف حاضرًا الآن، وامسح كل الأوقات واحفظ لحذف تسجيل اليوم.') }}</p>
</x-form-dialog>
@once
    <script>
        // تُظهر الفترات المعبأة والأولى، و«إضافة فترة» تُظهر التالية
        (() => {
            const btn = document.querySelector('#dlg-day [data-add-period]'), rows = () => [...document.querySelectorAll('#dlg-day [data-period]')];
            const sync = () => {
                rows().forEach((r, i) => r.hidden = i > 0 && ![...r.querySelectorAll('input')].some(x => x.value) && !r.dataset.added);
                btn.hidden = rows().every(r => !r.hidden);
            };
            btn.addEventListener('change', () => { rows().forEach(r => delete r.dataset.added); sync(); });
            btn.addEventListener('click', () => { const r = rows().find(r => r.hidden); if (r) { r.dataset.added = 1; sync(); r.querySelector('input').focus(); } });
            addEventListener('DOMContentLoaded', sync);
        })();
    </script>
@endonce
