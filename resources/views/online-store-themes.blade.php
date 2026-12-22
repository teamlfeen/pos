{{-- إدارة الثيمات (TAS-3757): بطاقة لكل ثيم بصورة مصغّرة من ألوانه وخطه، وحالته، و«تخصيص»، وقائمة: تغيير الاسم والتكرار والنشر وحذف المسودة --}}
<x-layouts.app :title="__('الثيمات').' — '.$store->name" :subtitle="__('نسخ مسمّاة من تصميم متجرك: حرّر مسودة وعاينها، ثم انشرها حين تكتمل. والمنشور واحد يراه عملاؤك.')">
    <x-slot:actions>
        <a href="{{ route('online-stores.design', $store) }}" class="btn btn-ghost">{{ __('تصميم المتجر') }}</a>
        <a href="{{ $store->url() }}" target="_blank" class="btn btn-ghost">{{ __('فتح المتجر') }} ↗</a>
        @if ($themes->count() < $max)<button type="button" class="btn btn-primary" onclick="openForm('dlg-theme')" data-new-theme>+ {{ __('ثيم جديد') }}</button>@endif
    </x-slot:actions>

    <section class="mb-5 flex flex-wrap items-center gap-4 rounded-2xl border border-slate-200 bg-white p-4 sm:p-5 dark:border-slate-800 dark:bg-slate-900">
        <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-slate-900 text-white dark:bg-white dark:text-slate-900"><svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 5h18v11H3zM8 20h8M12 16v4"/></svg></span>
        <div class="min-w-0 flex-1">
            <h2 class="font-bold">{{ __('المحرر المرئي') }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ __('رتّب أقسام كل صفحة وأضف أقسامًا جديدة، وغيّر الألوان والخط وخيارات التصميم، وشاهد كل تعديل في متجرك الحقيقي قبل أن تحفظه.') }}</p>
        </div>
        <a href="{{ route('online-stores.editor', $store) }}" class="btn btn-primary">{{ __('تخصيص الثيم المنشور') }}</a>
    </section>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" data-themes>
        @foreach ($themes as $t)
            @php
                $s = (array) $t->settings;
                $st = \App\Services\StoreLook::style((array) ($s['style'] ?? []));
                $hd = \App\Services\StoreLook::header((array) ($s['header'] ?? []));
                $br = \App\Services\StoreThemes::brand($s);
                $bg = $st['bg'] ?? '#f8fafc';
                $primary = $br['primary'] ?? '#0f172a';
                $headBg = $hd['bg'] ?? '#ffffff';
                $headFg = $hd['fg'] ?? \App\Services\StoreLook::onColor($headBg);
                $font = $st['font'] && isset(\App\Support\CustomTheme::FONTS[$st['font']]) ? \App\Support\CustomTheme::FONTS[$st['font']][1] : 'inherit';
                $blocks = collect((array) ($s['sections'] ?? []))->filter(fn ($x) => isset($x['block']))->count() + collect((array) ($s['layouts'] ?? []))->flatten(1)->filter(fn ($x) => isset($x['block']))->count();
            @endphp
            <article @class(['flex flex-col overflow-hidden rounded-2xl border bg-white dark:bg-slate-900', 'border-slate-900 ring-1 ring-slate-900 dark:border-white dark:ring-white' => $t->isPublished(), 'border-slate-200 dark:border-slate-800' => ! $t->isPublished()]) data-theme="{{ $t->public_id }}">
                {{-- صورة مصغّرة من ألوان الثيم وخطه --}}
                <a href="{{ route('online-stores.editor', [$store, $t]) }}" class="block border-b border-slate-200 p-3 dark:border-slate-800" style="background: {{ $bg }}; font-family: {!! $font !!}" aria-label="{{ __('تخصيص :name', ['name' => $t->name]) }}" data-swatch>
                    <div class="overflow-hidden rounded-lg shadow-sm" aria-hidden="true">
                        <div class="flex items-center gap-2 px-3 py-2 text-xs font-bold" style="background: {{ $headBg }}; color: {{ $headFg }}"><span class="size-3 rounded-full" style="background: {{ $primary }}"></span>{{ $store->title() }}<span class="ms-auto opacity-60">☰</span></div>
                        <div class="grid grid-cols-3 gap-1.5 bg-white/60 p-2">
                            <div class="col-span-3 h-12 rounded-md" style="background: linear-gradient(120deg, {{ $primary }}, {{ $primary }}99)"></div>
                            @for ($i = 0; $i < 3; $i++)<div class="rounded-md bg-white p-1"><div class="h-8 rounded bg-slate-100"></div><div class="mt-1 h-1.5 w-2/3 rounded bg-slate-200"></div><div class="mt-1 h-2.5 rounded" style="background: {{ $primary }}"></div></div>@endfor
                        </div>
                    </div>
                </a>
                <div class="flex flex-1 flex-col gap-3 p-4">
                    <div class="flex items-start gap-2">
                        <h3 class="min-w-0 flex-1 truncate font-bold" data-theme-name>{{ $t->name }}</h3>
                        <span class="badge {{ $t->isPublished() ? 'badge-good' : '' }} shrink-0" data-theme-status="{{ $t->status }}">{{ __(\App\Models\StoreTheme::STATUSES[$t->status]) }}</span>
                    </div>
                    <p class="text-xs leading-5 text-slate-500">
                        {{ $t->isPublished() && $t->published_at ? __('نُشر :date', ['date' => $t->published_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i')]) : __('آخر تعديل :date', ['date' => $t->updated_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i')]) }}
                        · {{ __('النسخ المنشورة: :n', ['n' => $t->versions_count]) }}@if ($blocks) · {{ __('الأقسام المضافة: :n', ['n' => $blocks]) }}@endif
                    </p>
                    @if ($t->isPublished() && $unpublished)<p class="badge badge-warn self-start" data-theme-unpublished>{{ __('تعديلات غير منشورة') }}</p>@endif
                    <div class="mt-auto flex items-center gap-2">
                        <a href="{{ route('online-stores.editor', [$store, $t]) }}" class="btn btn-ghost flex-1" data-customize>
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a9 9 0 000 18c1 0 1.5-.7 1.5-1.5 0-.4-.2-.8-.4-1.1-.3-.3-.4-.6-.4-1 0-.8.7-1.4 1.5-1.4H16a5 5 0 005-5c0-4.4-4-8-9-8z"/></svg>{{ __('تخصيص') }}
                        </a>
                        <details class="relative" data-theme-menu>
                            <summary class="btn btn-ghost list-none !px-3 [&::-webkit-details-marker]:hidden" aria-label="{{ __('المزيد') }}">⋯</summary>
                            <div class="absolute bottom-full end-0 z-20 mb-1 w-48 rounded-xl border border-slate-200 bg-white p-1 text-sm shadow-lg dark:border-slate-700 dark:bg-slate-900">
                                <button type="button" class="block w-full rounded-lg px-3 py-2 text-start hover:bg-slate-100 dark:hover:bg-slate-800" onclick="openForm('dlg-theme', {name: @js($t->name)}, @js(route('online-stores.themes.update', [$store, $t])))">{{ __('تغيير الاسم') }}</button>
                                @if ($themes->count() < $max)
                                    <form method="POST" action="{{ route('online-stores.themes.duplicate', [$store, $t]) }}">@csrf<button class="block w-full rounded-lg px-3 py-2 text-start hover:bg-slate-100 dark:hover:bg-slate-800">{{ __('تكرار') }}</button></form>
                                @endif
                                @unless ($t->isPublished())
                                    <form method="POST" action="{{ route('online-stores.themes.publish', [$store, $t]) }}" onsubmit="return confirm(@js(__('نشر «:name» ليراه عملاؤك الآن؟', ['name' => $t->name])))">@csrf<button class="block w-full rounded-lg px-3 py-2 text-start hover:bg-slate-100 dark:hover:bg-slate-800">{{ __('نشر') }}</button></form>
                                    <form method="POST" action="{{ route('online-stores.themes.destroy', [$store, $t]) }}" onsubmit="return confirm(@js(__('حذف المسودة «:name»؟ لا يمكن التراجع.', ['name' => $t->name])))">@csrf @method('DELETE')<button class="block w-full rounded-lg px-3 py-2 text-start text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950">{{ __('حذف المسودة') }}</button></form>
                                @endunless
                                <a href="{{ $store->url() }}?editor={{ \App\Services\StoreThemes::token($t, auth()->user()) }}" target="_blank" rel="noopener" class="block rounded-lg px-3 py-2 hover:bg-slate-100 dark:hover:bg-slate-800">{{ __('معاينة') }} ↗</a>
                            </div>
                        </details>
                    </div>
                </div>
            </article>
        @endforeach
    </div>
    <p class="mt-4 text-xs text-slate-500">{{ __('الثيمات: :n من :max', ['n' => $themes->count(), 'max' => $max]) }}</p>

    <x-form-dialog id="dlg-theme" :label="__('ثيم')" :action="route('online-stores.themes.store', $store)" :hint="__('الثيم الجديد نسخة من التصميم المنشور الآن، ولا يظهر لعملائك حتى تنشره.')">
        <div class="sm:col-span-2"><label class="label" for="thName">{{ __('اسم الثيم') }}</label><input id="thName" name="name" class="input" maxlength="80" required placeholder="{{ __('مثل: عروض رمضان') }}"></div>
    </x-form-dialog>
</x-layouts.app>
