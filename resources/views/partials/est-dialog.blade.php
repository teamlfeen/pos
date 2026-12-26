@php($estLogo = \App\Support\InvoiceTerms::logoUri(auth()->user()->establishment->settings['invoice']['logo'] ?? null))
@php($estActs = auth()->user()->establishment->activities->where('is_active', true)->sortBy('id'))
{{-- نافذة بيانات المنشأة: openForm('dlg-est', $est->formValues(), route('manage.establishment')) — في الهيكل وصفحة الربط الضريبي --}}
<x-form-dialog id="dlg-est" :label="__('المنشأة')" :action="route('manage.establishment')" wide :tabs="true" multipart>
    <div class="fd-sec">{{ __('البيانات') }}</div>
    <div><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required></div>
    <div><label class="label">{{ __('الاسم بالإنجليزي') }}</label><input name="name_en" class="input" dir="ltr"></div>
    <div><label class="label">{{ __('اسم العلامة التجارية (اختياري)') }}</label><input name="brand_name" class="input" maxlength="120"></div>
    <div><label class="label">{{ __('اسم العلامة التجارية بالإنجليزي (اختياري)') }}</label><input name="brand_name_en" class="input" maxlength="120" dir="ltr"><p class="mt-1 text-xs text-slate-500">{{ __('يُعرض في الواجهة الإنجليزية، وإلا تُعرض العلامة العربية أو الاسم الإنجليزي.') }}</p></div>
    {{-- العمل الحر بلا ضريبة ولا سجل تجاري (BUG-4209) --}}
    @unless (auth()->user()->establishment->legal_type === 'freelance')
    <div><label class="label">{{ __('الرقم الضريبي (15 رقمًا)') }}</label><input name="vat_number" class="input" dir="ltr" inputmode="numeric"></div>
    {{-- بعد إرسال طلب التوثيق (TAS-2958) يتغيّر السجل التجاري من الطلب فقط --}}
    @php($crLocked = auth()->user()->establishment->legal_status !== 'none')
    <div><label class="label" for="est-cr">{{ __('السجل التجاري') }}</label><input id="est-cr" name="cr_number" class="input" dir="ltr" @if ($crLocked) readonly @endif>
        @if ($crLocked)<p class="mt-1 text-xs text-slate-500">{{ __('يتغيّر من «طلب التوثيق» ليُراجع مع ملفه.') }}</p>@endif</div>
    @endunless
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
    {{-- النشاط (TAS-2735): الرئيسي من الأنشطة الفعّالة، والفئات تُفعَّل وتُوقف هنا أو من بطاقة المنشأة. الأنشطة الفرعية تُضاف وتُعدّل من البطاقة --}}
    <div class="fd-sec">{{ __('النشاط') }}</div>
    <div class="sm:col-span-2"><label class="label">{{ __('النشاط الرئيسي') }}</label>
        <select name="primary_activity_id" class="input" @unless (\App\Platform\ActivityAccess::frozen(auth()->user()->establishment)) required @endunless>
            @foreach (\App\Models\Activity::MODES as $mode => $modeLabel)
                @if ($estActs->where('mode', $mode)->isNotEmpty())
                    <optgroup label="{{ __($modeLabel) }}">@foreach ($estActs->where('mode', $mode) as $a)<option value="{{ $a->id }}">{{ $a->kindName() }}@if ($a->name !== \App\Models\Activity::kindLabel($a->kind)) · {{ $a->name }}@endif</option>@endforeach</optgroup>
                @endif
            @endforeach
        </select>
        <p class="mt-1 text-xs text-slate-500">{{ __('للمنشأة نشاط رئيسي واحد، والأنشطة الأخرى فرعية. تُضاف الأنشطة الفرعية من بطاقة المنشأة.') }}</p>
    </div>
    {{-- الفئات لا تُفعَّل ولا تُوقف هنا حين يكون النشاط مقفلًا (TAS-3141)؛ التغيير بطلب من بطاقة المنشأة --}}
    @unless (\App\Platform\ActivityAccess::frozen(auth()->user()->establishment))
    {{-- فئة غير مسموحة للمنشأة ولا نشاط فعّال لها فيها لا تُفعَّل من هنا (TAS-2972) --}}
    @php($mdLocked = fn ($m) => ! \App\Platform\ActivityAccess::allowsMode(auth()->user()->establishment, $m) && ! auth()->user()->establishment->activities()->where(['mode' => $m, 'is_active' => true])->exists())
    <div class="sm:col-span-2"><span class="label">{{ __('الفئات المفعّلة') }}</span><input type="hidden" name="modes_sent" value="1">
        <div class="grid gap-2 sm:grid-cols-2">
            <label class="fd-check" @if ($mdLocked('retail')) title="{{ __('غير مسموحة لمنشأتك حسب سجلها التجاري') }}" data-mode-locked @endif><input type="checkbox" name="modes[]" value="retail" @disabled($mdLocked('retail'))><span><span class="block font-medium">{{ __('التجزئة') }}</span><span class="text-xs text-slate-500">{{ __('بيع الأصناف من المعرض والمستودع: الباركود والميزان والمخزون.') }}</span></span></label>
            <label class="fd-check" @if ($mdLocked('restaurant')) title="{{ __('غير مسموحة لمنشأتك حسب سجلها التجاري') }}" data-mode-locked @endif><input type="checkbox" name="modes[]" value="restaurant" @disabled($mdLocked('restaurant'))><span><span class="block font-medium">{{ __('المطاعم والمقاهي') }}</span><span class="text-xs text-slate-500">{{ __('الطاولات، والمحلي والسفري والتوصيل، وإرسال الطلب إلى المطبخ وشاشته.') }}</span></span></label>
        </div>
    </div>
    @endunless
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
