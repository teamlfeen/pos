@php
    $config = [
        'file' => route('fill-documents.file', $doc).'?v='.$doc->created_at?->timestamp,
        'kind' => $doc->kind,
        'pages' => $doc->pages,
        'raster' => $doc->raster,
        'rasterReady' => $rasterReady,
        'fields' => $doc->fields ?? [],
        'binds' => $binds,
        'update' => route('fill-documents.update', $doc),
        'upload' => route('fill-documents.pages', $doc),
        'pdf' => route('fill-documents.pdf', $doc),
        'canEdit' => auth()->user()->can('fill-documents.edit'),
    ];
    $tools = [
        'text' => [__('نص'), 'M4 6h16M12 6v13M9 19h6'],
        'date' => [__('تاريخ'), 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4'],
        'check' => [__('علامة'), 'M5 12l5 5L20 7'],
        'sign' => [__('توقيع'), 'M3 17c3-1 4-9 7-9s0 9 3 9 3-4 5-4 2 2 3 2M3 21h18'],
    ];
@endphp
<x-layouts.app :title="$doc->title" :subtitle="$doc->is_template ? __('قالب: ما تحفظه هنا يُعبّأ تلقائيًا في كل مستند جديد منه') : __('اضغط في أي موضع من المستند لتكتب فيه، واسحب الحقل لتحريكه')">
    <x-slot:actions>
        @can('fill-documents.print')
            <a href="{{ route('fill-documents.pdf', [$doc, 'download' => 1]) }}" class="btn btn-primary" data-fill-download>{{ __('تنزيل PDF') }}</a>
            <a href="{{ route('fill-documents.pdf', $doc) }}" target="_blank" class="btn btn-ghost border border-slate-300 dark:border-slate-700" data-fill-preview>{{ __('معاينة') }}</a>
        @endcan
        <x-menu :label="__('المزيد')">
            @if (! $doc->is_template)
                @can('fill-documents.edit')
                    @if ($doc->template_id && $doc->template)
                        <form method="POST" action="{{ route('fill-documents.save-template', $doc) }}" data-fill-template-form>@csrf<input type="hidden" name="update" value="1">
                            <button class="menu-item w-full">{{ __('تحديث القالب «:name»', ['name' => $doc->template->title]) }}</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('fill-documents.save-template', $doc) }}" data-fill-template-form>@csrf
                        <button class="menu-item w-full" data-fill-save-template>{{ __('حفظ قالبًا جديدًا') }}</button>
                    </form>
                @endcan
            @else
                <form method="POST" action="{{ route('fill-documents.use', $doc) }}">@csrf
                    <button class="menu-item w-full">{{ __('تعبئة مستند جديد من القالب') }}</button>
                </form>
            @endif
            <a href="{{ route('fill-documents.index', $doc->is_template ? ['tab' => 'templates'] : []) }}" class="menu-item">{{ $doc->is_template ? __('كل القوالب') : __('كل المستندات') }}</a>
            @can('fill-documents.delete')
                <form method="POST" action="{{ route('fill-documents.destroy', $doc) }}" onsubmit="return confirm(@js(__('حذف «:name»؟', ['name' => $doc->title])))">@csrf @method('DELETE')
                    <button class="menu-item w-full text-rose-600">{{ __('حذف') }}</button>
                </form>
            @endcan
        </x-menu>
    </x-slot:actions>

    <div data-fill-editor data-config="{{ json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}">
        {{-- شريط الأدوات: يبقى ظاهرًا مع التمرير --}}
        <div class="fill-bar sticky top-[var(--stick2,0px)] z-[24] -mx-1 mb-4 flex flex-wrap items-center gap-2 rounded-2xl border border-slate-200 bg-white/95 p-2 shadow-sm backdrop-blur dark:border-slate-800 dark:bg-slate-900/95">
            @if ($config['canEdit'])
                <div class="flex flex-wrap gap-1" role="radiogroup" aria-label="{{ __('ما يُضاف عند الضغط') }}">
                    @foreach ($tools as $key => [$label, $path])
                        <button type="button" class="fill-tool" data-tool="{{ $key }}" aria-label="{{ $label }}" role="radio" aria-checked="{{ $key === 'text' ? 'true' : 'false' }}">
                            <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}"/></svg><span class="fill-tool-label">{{ $label }}</span>
                        </button>
                    @endforeach
                </div>
                <details class="relative" data-menu data-fill-binds>
                    <summary class="fill-tool list-none [&::-webkit-details-marker]:hidden" aria-label="{{ __('من بيانات المنشأة') }}">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 21V5a2 2 0 012-2h8l6 6v12M9 21v-6h6v6"/></svg><span class="fill-tool-label">{{ __('من بيانات المنشأة') }}</span>
                    </summary>
                    <div class="absolute start-0 top-full z-40 mt-1.5 max-h-[60vh] w-72 overflow-y-auto rounded-xl border border-slate-200 bg-white p-1.5 shadow-xl dark:border-slate-700 dark:bg-slate-900" role="menu">
                        <p class="px-2 py-1 text-xs text-slate-500">{{ __('اختر البيان ثم اضغط في المستند حيث تريد كتابته') }}</p>
                        @foreach ($binds as $b)
                            <button type="button" class="menu-item w-full !items-start disabled:opacity-50" data-bind="{{ $b['key'] }}" @disabled($b['value'] === '')>
                                <span class="grid min-w-0 text-start"><span>{{ $b['label'] }}</span><span class="truncate text-xs text-slate-500" dir="auto">{{ $b['value'] !== '' ? $b['value'] : __('غير مسجّل في بيانات المنشأة') }}</span></span>
                            </button>
                        @endforeach
                    </div>
                </details>
                <span class="mx-1 hidden h-6 w-px bg-slate-200 sm:block dark:bg-slate-700"></span>
                {{-- الخط: Arial افتراضيًا، وكل خيار مكتوب بخطه --}}
                <details class="relative" data-menu data-fill-fonts>
                    <summary class="fill-tool list-none [&::-webkit-details-marker]:hidden" aria-label="{{ __('الخط') }}" title="{{ __('الخط') }}">
                        <span class="text-sm font-semibold" aria-hidden="true">Aa</span><span class="fill-tool-label" data-font-value>Arial</span>
                        <svg class="size-3.5 opacity-60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                    </summary>
                    <div class="absolute start-0 top-full z-40 mt-1.5 w-56 rounded-xl border border-slate-200 bg-white p-1.5 shadow-xl dark:border-slate-700 dark:bg-slate-900" role="menu">
                        @foreach (\App\Services\DocumentFiller::FONTS as $key => [$name])
                            <button type="button" role="menuitemradio" aria-checked="{{ $key === 'arial' ? 'true' : 'false' }}" class="menu-item w-full justify-between aria-checked:font-semibold" data-font="{{ $key }}" data-label="{{ $name }}">
                                <span style="font-family: {{ ['arial' => "'LfArial'", 'times' => "'LfTimes'", 'cairo' => 'Cairo'][$key] }}">{{ $name }} — {{ __('نص عربي') }}</span>
                            </button>
                        @endforeach
                    </div>
                </details>
                <div class="flex items-center gap-1" aria-label="{{ __('حجم الخط') }}">
                    <button type="button" class="fill-icon" data-size="-1" aria-label="{{ __('تصغير الخط') }}">A−</button>
                    <span class="min-w-8 text-center text-sm tabular-nums" data-size-value>11</span>
                    <button type="button" class="fill-icon" data-size="1" aria-label="{{ __('تكبير الخط') }}">A+</button>
                </div>
                <button type="button" class="fill-icon" data-undo disabled aria-label="{{ __('تراجع') }}" title="{{ __('تراجع') }} (Ctrl+Z)">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 14L4 9l5-5M4 9h11a5 5 0 010 10h-3"/></svg>
                </button>
            @else
                <span class="text-sm text-slate-500">{{ __('للعرض فقط: ليست لديك صلاحية تعديل المستندات') }}</span>
            @endif
            <div class="ms-auto flex items-center gap-1">
                <span class="me-2 text-xs text-slate-500 max-sm:hidden" data-save-state aria-live="polite"></span>
                <button type="button" class="fill-icon" data-zoom="-1" aria-label="{{ __('تصغير') }}">−</button>
                <span class="min-w-12 text-center text-sm tabular-nums" data-zoom-value>100%</span>
                <button type="button" class="fill-icon" data-zoom="1" aria-label="{{ __('تكبير') }}">+</button>
            </div>
        </div>

        <p class="mb-3 hidden text-sm text-slate-500" data-fill-hint></p>
        <div class="fill-pages" data-fill-pages dir="ltr">
            <div class="py-16 text-center text-sm text-slate-500" data-fill-loading>{{ __('جارٍ تحميل المستند…') }}</div>
        </div>
    </div>

    {{-- لوحة التوقيع --}}
    <dialog id="dlg-fill-sign" class="pv-dlg">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3 dark:border-slate-800">
            <h3 class="font-bold">{{ __('التوقيع') }}</h3>
            <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
        </div>
        <div class="p-5">
            <p class="mb-2 text-sm text-slate-500">{{ __('وقّع بالفأرة أو بإصبعك داخل الإطار') }}</p>
            <canvas class="h-48 w-full touch-none rounded-xl border border-dashed border-slate-300 bg-white dark:border-slate-600" data-sign-pad></canvas>
        </div>
        <div class="flex justify-between gap-2 border-t border-slate-200 bg-slate-50 px-5 py-3 dark:border-slate-800 dark:bg-slate-900/60">
            <button type="button" class="btn btn-ghost" data-sign-clear>{{ __('مسح') }}</button>
            <div class="flex gap-2">
                <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button>
                <button type="button" class="btn btn-primary" data-sign-save>{{ __('اعتماد التوقيع') }}</button>
            </div>
        </div>
    </dialog>

    @vite('resources/js/fill-document.js')
</x-layouts.app>
