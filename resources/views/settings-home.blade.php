<x-layouts.app :title="__('الإعدادات')" :subtitle="__('كل إعدادات المنشأة في مكان واحد — اختر القسم.')">
    <div class="space-y-8">
        @foreach ($sections as $title => $items)
            <section>
                <h2 class="mb-3 text-sm font-semibold text-slate-500">{{ __($title) }}</h2>
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($items as [$route, $label, $desc, $icon, $visible, $stats])
                        <a href="{{ route($route) }}" class="card group flex h-full flex-col gap-3 transition hover:border-slate-400 dark:hover:border-slate-500">
                            <div class="flex items-start gap-3">
                                <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                    <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div class="font-bold">{{ __($label) }}</div>
                                    <p class="mt-1 text-sm leading-6 text-slate-500">{{ __($desc) }}</p>
                                </div>
                                <svg class="size-5 shrink-0 text-slate-400 transition group-hover:text-slate-900 rtl:rotate-180 dark:group-hover:text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 5l7 7-7 7"/></svg>
                            </div>
                            <div class="mt-auto flex flex-wrap gap-2 border-t border-slate-100 pt-3 dark:border-slate-800">
                                @foreach ($stats as [$n, $what])
                                    <span class="badge"><b class="tabular-nums">{{ number_format($n) }}</b>&nbsp;{{ __($what) }}</span>
                                @endforeach
                            </div>
                        </a>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
</x-layouts.app>
