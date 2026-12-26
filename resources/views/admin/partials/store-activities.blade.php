{{-- الأنشطة وفروعها (TAS-3168): نوع كل فرع (سحابي، محل…) ورابط منيوه إن كان مفعّلًا --}}
@php $menus = $record['channels']['menus']->keyBy(fn ($r) => $r['branch']->id); @endphp
<section class="card mt-4 p-0" id="activities" data-record-activities="{{ count($record['activities']) }}">
    <div class="px-5 pt-4">
        <h2 class="font-bold">{{ __('الأنشطة والفروع') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ $record['channels']['show']['menus'] ? __('كل نشاط بنوعه وفروعه، ورابط منيو الفرع إن كان مفعّلًا.') : __('كل نشاط بنوعه وفروعه.') }}</p>
    </div>
    <div class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
        @forelse ($record['activities'] as $g)
            @php $a = $g['activity']; @endphp
            <div class="px-5 py-4" data-record-activity="{{ $a?->id ?? 'none' }}">
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="font-semibold">{{ $a ? $a->name : __('فروع بلا نشاط محدد') }}</h3>
                    @if ($a)
                        <span class="badge">{{ __(\App\Models\Activity::MODES[$a->mode] ?? $a->mode) }}</span>
                        @if ($a->kindName())<span class="badge">{{ $a->kindName() }}</span>@endif
                        @if ($a->is_primary)<span class="badge bg-slate-900 text-white dark:bg-white dark:text-slate-900">{{ __('الرئيسي') }}</span>@endif
                        @unless ($a->is_active)<span class="badge badge-bad">{{ __('موقوف') }}</span>@endunless
                    @endif
                </div>
                <ul class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @forelse ($g['branches'] as $b)
                        @php $m = $menus[$b->id] ?? null; @endphp
                        <li class="min-w-0 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-800">
                            <div class="flex items-center justify-between gap-2"><span class="truncate font-medium">{{ $b->name }}</span><span class="shrink-0 text-xs text-slate-500">{{ $b->siteTypeLabel() }}@unless ($b->is_active) · {{ __('موقوف') }}@endunless</span></div>
                            @if ($m && $m['url'])
                                <a href="{{ $m['url'] }}" target="_blank" rel="noopener" class="mt-1 block truncate text-xs underline" dir="ltr" data-record-link>{{ preg_replace('#^https?://#', '', $m['url']) }}</a>
                            @elseif ($record['channels']['show']['menus'])
                                <span class="mt-1 block text-xs text-slate-500">{{ __('بلا منيو') }}</span>
                            @endif
                        </li>
                    @empty
                        <li class="text-sm text-slate-500">{{ __('لا توجد فروع لهذا النشاط.') }}</li>
                    @endforelse
                </ul>
            </div>
        @empty
            <p class="px-5 pb-4 text-sm text-slate-500">{{ __('لا توجد أنشطة.') }}</p>
        @endforelse
    </div>
</section>
