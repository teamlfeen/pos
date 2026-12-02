{{-- نافذة المكتبة: openLibrary(values, url) — الأنشطة خانات اختيار تُضبط بعد openForm --}}
<x-form-dialog id="dlg-library" :label="__('مكتبة')" :action="route('admin.libraries.store')" wide>
    <div><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required maxlength="120" placeholder="{{ __('بقالة وسوبر ماركت') }}"></div>
    <div><label class="label">{{ __('الاسم بالإنجليزية') }}</label><input name="name_en" class="input" dir="ltr" maxlength="120" placeholder="Grocery & supermarket"></div>
    <div class="sm:col-span-2"><label class="label">{{ __('الوصف المختصر') }}</label><input name="description" class="input" maxlength="255"></div>
    <div class="sm:col-span-2">
        <span class="label">{{ __('تُقترح لأنشطة') }}</span>
        <div class="grid max-h-56 grid-cols-2 gap-x-3 gap-y-1 overflow-y-auto rounded-xl border border-slate-200 p-3 text-sm sm:grid-cols-3 dark:border-slate-700" data-kinds>
            @foreach ($kinds as $k => $label)<label class="flex items-center gap-2"><input type="checkbox" name="kinds[]" value="{{ $k }}"> {{ __($label) }}</label>@endforeach
        </div>
        <p class="mt-1 text-xs text-slate-500">{{ __('تظهر المكتبة مقترحة في معالج الترحيب وصفحة الأصناف لهذه الأنشطة، ويستطيع أي تاجر تفعيلها.') }}</p>
    </div>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1"> {{ __('مفعلة (متاحة للمتاجر)') }}</label>
</x-form-dialog>
<script>
    function openLibrary(v, url) {
        openForm('dlg-library', v, url);
        document.querySelectorAll('#dlg-library [data-kinds] input').forEach(c => { c.checked = (v.kinds || []).includes(c.value); });
    }
</script>
