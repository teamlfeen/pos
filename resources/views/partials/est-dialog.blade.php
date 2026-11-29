@php($estLogo = \App\Support\InvoiceTerms::logoUri(auth()->user()->establishment->settings['invoice']['logo'] ?? null))
{{-- نافذة بيانات المنشأة: openForm('dlg-est', $est->formValues(), route('manage.establishment')) — في الهيكل وصفحة الربط الضريبي --}}
<x-form-dialog id="dlg-est" :label="__('المنشأة')" :action="route('manage.establishment')" wide :tabs="true" multipart>
    <div class="fd-sec">{{ __('البيانات') }}</div>
    <div><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required></div>
    <div><label class="label">{{ __('الاسم بالإنجليزي') }}</label><input name="name_en" class="input" dir="ltr"></div>
    <div><label class="label">{{ __('اسم العلامة التجارية (اختياري)') }}</label><input name="brand_name" class="input" maxlength="120"></div>
    <div><label class="label">{{ __('الرقم الضريبي (15 رقمًا)') }}</label><input name="vat_number" class="input" dir="ltr" inputmode="numeric"></div>
    <div><label class="label">{{ __('السجل التجاري') }}</label><input name="cr_number" class="input" dir="ltr"></div>
    <div><label class="label">{{ __('النشاط بالإنجليزي (للهيئة)') }}</label><input name="address[business_category_en]" class="input" dir="ltr" placeholder="Retail"></div>
    {{-- اختيار الصورة يفتح نافذة القص والمعاينة (resources/js/logo-editor.js)، والناتج في input[name=logo] --}}
    <div class="sm:col-span-2" data-logo-field><span class="label">{{ __('شعار المنشأة') }}</span>
        <div class="flex flex-wrap items-center gap-3">
            <div class="flex h-28 w-56 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-dashed border-slate-300 p-2 dark:border-slate-600">
                <img data-logo-preview @if ($estLogo) src="{{ $estLogo }}" @else hidden @endif alt="{{ __('الشعار') }}" class="logo-img max-h-full max-w-full object-contain">
                <span data-logo-empty @if ($estLogo) hidden @endif class="text-xs text-slate-400">{{ __('لا يوجد شعار') }}</span>
            </div>
            <div class="space-y-2">
                <button type="button" class="btn btn-ghost" data-logo-pick>{{ $estLogo ? __('تغيير الشعار') : __('رفع الشعار') }}</button>
                @if ($estLogo)<label class="flex items-center gap-2 text-sm"><input type="hidden" name="remove_logo" value="0"><input type="checkbox" name="remove_logo" value="1"> {{ __('حذف الشعار') }}</label>@endif
            </div>
        </div>
        <input type="file" name="logo" accept="image/png,image/jpeg" class="hidden">
        <p class="mt-1 text-xs text-slate-500">{{ __('بعد اختيار الصورة تُقص في نافذة المعاينة ثم تُحفظ مع بيانات المنشأة. يظهر الشعار في وسط الفاتورة وفي بطاقة المحفظة وأيقونة النظام.') }}</p>
    </div>
    <div class="fd-sec">{{ __('العنوان الوطني') }}</div>
    <div><label class="label">{{ __('المدينة') }}</label><input name="address[city]" class="input"></div>
    <div><label class="label">{{ __('الحي') }}</label><input name="address[district]" class="input"></div>
    <div><label class="label">{{ __('الشارع') }}</label><input name="address[street]" class="input"></div>
    <div><label class="label">{{ __('رقم المبنى') }}</label><input name="address[building_number]" class="input" dir="ltr" inputmode="numeric" maxlength="4" placeholder="2322"></div>
    <div><label class="label">{{ __('الرقم الإضافي') }}</label><input name="address[additional_number]" class="input" dir="ltr" inputmode="numeric" maxlength="4" placeholder="8228"></div>
    <div><label class="label">{{ __('الرمز البريدي') }}</label><input name="address[postal_code]" class="input" dir="ltr" inputmode="numeric" maxlength="5" placeholder="12214"></div>
    <div><label class="label">{{ __('العنوان المختصر') }}</label><input name="address[short_address]" class="input uppercase" dir="ltr" maxlength="8" placeholder="RRRD2929"></div>
    <div class="sm:col-span-2"><label class="label">{{ __('وصف العنوان (اختياري)') }}</label><input name="address[note]" class="input" maxlength="200" placeholder="{{ __('مثل: مجمع الياسمين، بجوار البنك الأهلي، الدور الأرضي') }}"><p class="mt-1 text-xs text-slate-500">{{ __('يظهر تحت العنوان في الفاتورة.') }}</p></div>
</x-form-dialog>
