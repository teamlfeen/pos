{{-- هوية الفرع (TAS-2971): تظهر فقط لمنشأة منحتها المنصة الميزة. تُفتح من معاينة الفرع: openBranchBrand(قيم، رابط) --}}
<x-form-dialog id="dlg-branch-brand" :label="__('هوية الفرع')" :title="__('هوية الفرع')" :action="route('branches.index')" wide multipart
    :hint="__('تظهر لعملاء الفرع في المنيو الإلكتروني وصفحة الطلب وأيقونة التبويب والفاتورة وشاشة العميل. الاسم القانوني والرقم الضريبي في الفاتورة للمنشأة دائمًا.')">
    <label class="fd-check sm:col-span-2"><input type="hidden" name="brand_on" value="0"><input type="checkbox" name="brand_on" value="1" data-on-open onchange="this.form.querySelectorAll('[data-bb]').forEach((d) => d.classList.toggle('opacity-50', ! this.checked))">
        <span><span class="block font-medium">{{ __('هوية خاصة لهذا الفرع') }}</span><span class="text-xs text-slate-500">{{ __('عند الإيقاف يتبع الفرع اسم المنشأة وشعارها وألوانها، وتبقى بيانات هويته محفوظة.') }}</span></span></label>
    <div data-bb><label class="label">{{ __('اسم العلامة') }}</label><input name="brand_name" class="input" maxlength="{{ \App\Support\BranchBrand::NAME_MAX }}"></div>
    <div data-bb><label class="label">{{ __('اسم العلامة بالإنجليزية') }}</label><input name="brand_name_en" class="input" maxlength="{{ \App\Support\BranchBrand::NAME_MAX }}" dir="ltr"></div>
    <div data-bb class="sm:col-span-2"><label class="label" for="bb-color">{{ __('لون الفرع') }}</label>
        <div class="flex items-center gap-2">
            <input type="color" class="h-10 w-12 shrink-0 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-700 dark:bg-slate-800" aria-label="{{ __('اختيار اللون') }}" oninput="this.nextElementSibling.value = this.value">
            <input id="bb-color" name="brand_color" class="input max-w-40" dir="ltr" placeholder="#0f766e" pattern="#[0-9a-fA-F]{6}" data-on-open onchange="if (/^#[0-9a-f]{6}$/i.test(this.value)) this.previousElementSibling.value = this.value">
            <span class="text-xs text-slate-500">{{ __('فارغ = ألوان المنشأة') }}</span>
        </div>
    </div>
    @foreach (['logo' => [__('شعار الفرع'), __('يظهر على الخلفيات الفاتحة وفي الفاتورة.')], 'logo_dark' => [__('شعار الوضع الداكن (اختياري)'), __('نسخة فاتحة من الشعار تظهر على الخلفيات الداكنة، وإلا يُستخدم الشعار نفسه.')]] as $name => [$label, $hint])
        <div data-bb class="sm:col-span-2" data-logo-field="{{ $name }}"><span class="label">{{ $label }}</span>
            <div class="flex flex-wrap items-center gap-3">
                <div @class(['flex h-24 w-48 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-dashed p-2', 'border-slate-300 dark:border-slate-600' => $name === 'logo', 'border-slate-600 bg-slate-900' => $name === 'logo_dark'])>
                    <img data-logo-preview hidden alt="{{ $label }}" class="max-h-full max-w-full object-contain">
                    <span data-logo-empty class="text-xs text-slate-400">{{ __('لا يوجد شعار') }}</span>
                </div>
                <div class="space-y-2">
                    <button type="button" class="btn btn-ghost" data-logo-pick>{{ __('رفع الشعار') }}</button>
                    <label class="flex items-center gap-2 text-sm" data-remove><input type="hidden" name="remove_{{ $name }}" value="0"><input type="checkbox" name="remove_{{ $name }}" value="1"> {{ __('حذف الشعار') }}</label>
                </div>
            </div>
            <input type="file" name="{{ $name }}" accept="image/png,image/jpeg,image/webp" class="hidden">
            <p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>
        </div>
    @endforeach
</x-form-dialog>
<script>
    // يضع شعاري الفرع في المعاينة قبل فتح النافذة (محرر الشعار يعيد المعاينة إلى data-src عند reset)
    function openBranchBrand(values, action) {
        const dlg = document.getElementById('dlg-branch-brand');
        for (const name of ['logo', 'logo_dark']) {
            const field = dlg.querySelector(`[data-logo-field="${name}"]`);
            field.querySelector('[data-logo-preview]').dataset.src = values[name + '_src'] || '';
            field.querySelector('[data-remove]').hidden = ! values[name + '_src'];
        }
        openForm('dlg-branch-brand', values, action);
        dlg.querySelector('input[type=color]').value = values.brand_color || '#000000';
    }
</script>
