@props(['id', 'label', 'action', 'wide' => false, 'hint' => null, 'tabs' => false, 'multipart' => false, 'size' => null, 'title' => null, 'submit' => null, 'target' => null, 'steps' => false, 'side' => false, 'close' => null])
{{-- نافذة إضافة/تعديل: openForm('id') للإضافة، openForm('id', {...}, url) للتعديل.
     رأس وتذييل ثابتين والمحتوى يتمرر، وداخلها <div class="fd-sec">عنوان القسم</div> يقسمها أقسامًا، ومع :tabs="true" تصير الأقسام تابات،
     ومع side (مع tabs) تصير التابات شريطًا جانبيًا على الشاشة الواسعة (TAS-3404)، ومع :steps="true" خطوات بالترتيب: «التالي» يتحقق من الخطوة، وزر الحفظ في آخرها فقط --}}
<dialog id="{{ $id }}" data-label="{{ $label }}" @if ($title) data-fixed-title="{{ $title }}" @endif @if ($tabs || $steps) data-sec-tabs @endif @if ($steps) data-sec-steps @endif @if ($side) data-sec-side @endif class="fd m-auto w-full {{ $size ?? ($wide ? ($side ? 'max-w-4xl' : (($tabs || $steps) ? 'max-w-3xl' : 'max-w-2xl')) : 'max-w-lg') }} overflow-clip rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
    <form method="POST" action="{{ $action }}" data-store-action="{{ $action }}" class="flex max-h-[90vh] flex-col overflow-clip" @if ($multipart) enctype="multipart/form-data" @endif @if ($target) target="{{ $target }}" @endif>
        @csrf
        <input type="hidden" name="_method" value="POST">
        {{-- لإعادة فتح النافذة نفسها عند خطأ في الحفظ (partials/open-form) --}}
        <input type="hidden" name="_fd" value="{{ $id }}"><input type="hidden" name="_fd_action" value="">
        <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-6 py-4 dark:border-slate-800">
            <div class="min-w-0">
                <h3 data-title class="text-lg font-bold">{{ $title ?? __('إضافة :label', ['label' => $label]) }}</h3>
                @if ($hint)<p class="mt-0.5 text-xs text-slate-500">{{ $hint }}</p>@endif
            </div>
            <button type="button" class="grid size-8 shrink-0 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
        </div>
        <div class="grid flex-1 content-start gap-3 overflow-y-auto px-6 py-5 sm:grid-cols-2" data-fd-body>{{ $slot }}</div>
        <div class="flex items-center justify-between gap-2 border-t border-slate-200 bg-slate-50 px-6 py-3 dark:border-slate-800 dark:bg-slate-900/60">
            <span class="hidden text-xs text-slate-400 sm:inline"><span class="text-rose-500">*</span> {{ __('حقول مطلوبة ·') }} <span class="kbd">Esc</span> {{ __('إغلاق') }}</span>
            <div class="flex gap-2 ms-auto">
                <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ $close ?? __('إلغاء') }}</button>
                <button class="btn btn-primary min-w-24">{{ $submit ?? __('حفظ') }}</button>
            </div>
        </div>
    </form>
</dialog>
