{{-- تصميم المتجر ← الصفحات (TAS-2785): صفحات يكتبها التاجر («من نحن»، «الأسئلة الشائعة»…) ويربطها من التذييل --}}
<section class="card" role="tabpanel" id="panel-pages" aria-labelledby="tab-pages" data-panel="pages" @if ($tab !== 'pages') hidden @endif>
    <div class="flex flex-wrap items-center gap-2">
        <div class="min-w-0 flex-1">
            <h2 class="text-base font-bold">{{ __('صفحات المتجر') }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('اكتب صفحات مثل «من نحن» و«الأسئلة الشائعة»، ثم أضفها إلى مجموعات الروابط في تبويب «التذييل».') }}</p>
        </div>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-page', {is_active: 1, sort: {{ $pages->count() + 1 }}}, '{{ route('online-stores.pages.store', $store) }}', 'POST')">+ {{ __('صفحة') }}</button>
    </div>
    @if ($pages->isEmpty())
        <div class="mt-4 rounded-xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500 dark:border-slate-700" data-pages-empty>{{ __('لا توجد صفحات بعد.') }}</div>
    @else
        <ul class="mt-4 divide-y divide-slate-100 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-700" data-pages>
            @foreach ($pages as $p)
                <li class="flex flex-wrap items-center gap-3 p-3">
                    <div class="min-w-0 flex-1">
                        <div class="font-medium">{{ $p->title }}@if ($p->title_en)<span class="text-slate-500"> · {{ $p->title_en }}</span>@endif @unless ($p->is_active)<span class="ms-1 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ __('مخفية') }}</span>@endunless</div>
                        <a href="{{ $p->url($store) }}" target="_blank" class="block truncate text-xs text-slate-500 hover:underline" dir="ltr">{{ $p->url($store) }}</a>
                    </div>
                    <div class="flex shrink-0 items-center gap-3 text-xs">
                        <button type="button" class="underline" onclick="openForm('dlg-page', {{ json_encode($p->only(['title', 'title_en', 'body', 'body_en', 'sort']) + ['is_active' => $p->is_active]) }}, '{{ route('online-stores.pages.update', [$store, $p]) }}')">{{ __('تعديل') }}</button>
                        <form method="POST" action="{{ route('online-stores.pages.destroy', [$store, $p]) }}" onsubmit="return confirm('{{ __('حذف صفحة :name؟', ['name' => $p->title]) }}')">@csrf @method('DELETE')<button class="text-rose-600 underline">{{ __('حذف') }}</button></form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>

<x-form-dialog id="dlg-page" :label="__('صفحة')" :action="'#'" wide>
    <div><label class="label" for="pg-title">{{ __('العنوان') }}</label><input id="pg-title" name="title" class="input" required maxlength="120" placeholder="{{ __('مثال: من نحن') }}"></div>
    <div><label class="label" for="pg-title-en">{{ __('العنوان بالإنجليزية') }}</label><input id="pg-title-en" name="title_en" class="input" dir="ltr" maxlength="120" placeholder="About us"></div>
    <div class="sm:col-span-2"><label class="label" for="pg-body">{{ __('النص') }}</label><textarea id="pg-body" name="body" rows="9" class="input" required maxlength="20000"></textarea><div class="mt-1 text-xs text-slate-500">{{ __('يظهر كما كتبته، وكل سطر فارغ يبدأ فقرة جديدة.') }}</div></div>
    <div class="sm:col-span-2"><label class="label" for="pg-body-en">{{ __('النص بالإنجليزية (اختياري)') }}</label><textarea id="pg-body-en" name="body_en" rows="5" class="input" dir="ltr" maxlength="20000"></textarea></div>
    <div><label class="label" for="pg-sort">{{ __('الترتيب') }}</label><input id="pg-sort" name="sort" type="number" min="0" max="999" class="input" dir="ltr"></div>
    <label class="flex items-center gap-2 self-end pb-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"> {{ __('منشورة') }}</label>
</x-form-dialog>
