@php $groups_meta = App\Http\Controllers\ReportController::GROUPS; @endphp
<x-layouts.app :title="__('التقارير')">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-500">{{ __(':n تقرير، ولكل تقرير خيارات تصفية وتصدير Excel وPDF وطباعة.', ['n' => collect(App\Http\Controllers\ReportController::REPORTS)->count()]) }}</p>
        <input type="search" placeholder="{{ __('ابحث عن تقرير…') }}" class="input max-w-xs" oninput="const q = this.value.trim().toLowerCase(); document.querySelectorAll('[data-report]').forEach(el => el.hidden = q && !el.dataset.report.toLowerCase().includes(q)); document.querySelectorAll('[data-group]').forEach(g => g.hidden = ![...g.querySelectorAll('[data-report]')].some(e => !e.hidden))">
    </div>
    <div class="space-y-8">
        @foreach ($groups_meta as $g => [$label, $icon])
            @continue(! isset($groups[$g]))
            <section data-group>
                <h2 class="mb-3 flex items-center gap-2 font-bold"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>{{ __($label) }}</h2>
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($groups[$g] as $class)
                        <a href="{{ route('reports.show', $class::key()) }}" data-report="{{ $class::title() }} {{ $class::description() }}" class="card group !p-4 transition hover:border-slate-900 dark:hover:border-white">
                            <div class="flex items-start justify-between gap-2">
                                <div class="font-semibold">{{ $class::title() }}</div>
                                <span class="text-slate-400 transition group-hover:-translate-x-1">←</span>
                            </div>
                            <p class="mt-1 text-sm text-slate-500">{{ $class::description() }}</p>
                        </a>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
</x-layouts.app>
