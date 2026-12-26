{{-- المواصفات جدولًا (TAS-2887): صف لكل مواصفة بالعربية والإنجليزية، وترتيب بالسحب، وقوالب جاهزة حسب القسم --}}
<div class="min-w-0 sm:col-span-2" data-specs-box>
    <div class="mb-1.5 flex flex-wrap items-center justify-between gap-2">
        <span class="label !mb-0">{{ __('المواصفات') }}</span>
        <div class="flex items-center gap-2">
            <select class="input !w-auto !py-1.5 text-sm" data-spec-tpl aria-label="{{ __('قالب جاهز') }}"><option value="">{{ __('قالب جاهز…') }}</option>@foreach (\App\Models\Product::SPEC_TEMPLATES as $k => [$tplLabel])<option value="{{ $k }}">{{ __($tplLabel) }}</option>@endforeach</select>
            <button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick="addSpecRow({}, true)">+ {{ __('مواصفة') }}</button>
        </div>
    </div>
    <div class="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700">
        <div class="hidden grid-cols-[1.5rem_1fr_1.5rem] gap-2 bg-slate-50 px-2 py-1.5 text-xs font-medium text-slate-500 sm:grid dark:bg-slate-800/60"><span></span><span class="grid grid-cols-4 gap-2"><span>{{ __('الاسم') }}</span><span>{{ __('القيمة') }}</span><span>{{ __('الاسم بالإنجليزي') }}</span><span>{{ __('القيمة بالإنجليزي') }}</span></span><span></span></div>
        <div id="specRows" class="divide-y divide-slate-100 dark:divide-slate-800"></div>
        <p class="px-3 py-4 text-center text-sm text-slate-500" data-spec-empty>{{ __('لا مواصفات بعد — أضف صفًا أو اختر قالبًا جاهزًا.') }}</p>
    </div>
    <p class="mt-1 text-xs text-slate-500">{{ __('تظهر جدولًا في صفحة المنتج بالمتجر مع الماركة والرمز والوحدة، وبالإنجليزية لمن يتصفح بها. الصف بلا قيمة لا يُحفظ.') }}</p>
</div>
<div class="sm:col-span-2" id="galleryBox">
    <div class="label">{{ __('معرض صور الصنف') }}</div>
    <p class="text-xs text-slate-500" data-new-only>{{ __('احفظ الصنف أولًا ثم أضف الصور من «تعديل».') }}</p>
    <div class="flex flex-wrap gap-2" id="galleryList"></div>
    <label class="btn btn-ghost mt-2 !py-1.5 text-sm" id="galleryAdd">+ {{ __('إضافة صورة') }}<input type="file" accept="image/*" multiple class="sr-only" onchange="galleryUpload(this)"></label>
    <p class="mt-1 text-xs text-slate-500">{{ __('حتى :n صور، تظهر بعد الصورة الرئيسية في معرض المنيو وصفحة المنتج بترتيبها هنا. اختر عدة صور معًا، وصورة مربعة أو أفقية بعرض 1600 بكسل تبقى واضحة عند التكبير.', ['n' => \App\Support\ProductImage::MAX_GALLERY]) }}</p>
</div>
