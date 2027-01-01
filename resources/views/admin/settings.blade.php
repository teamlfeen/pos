<x-layouts.admin title="الإعدادات" subtitle="التكاملات مع الخدمات الخارجية، وفريق المنصة، والإعدادات العامة للمتاجر.">
    {{-- الصفحة الرئيسية لمساحة الإعدادات (TAS-3421): ملخص، ثم بطاقة لكل إعداد بحالته وتفتح صفحته --}}
    @php
        $card = 'card group flex h-full flex-col gap-3 !p-4 transition hover:border-slate-400 hover:shadow-sm sm:!p-5 dark:hover:border-slate-600';
        $iconBox = 'grid size-10 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200';
        $arrow = '<svg class="size-4 shrink-0 text-slate-400 transition group-hover:text-slate-900 rtl:rotate-180 dark:group-hover:text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>';
        $newRequests = (int) ($platform->firstWhere('route', 'admin.data-requests.index')['count'] ?? 0);
    @endphp

    <div class="grid gap-3 sm:grid-cols-3" data-settings-summary>
        @if ($integrations->isNotEmpty())
            <x-stat :label="__('التكاملات المفعّلة')" :value="$onCount" :hint="__('من :m تكاملات مضبوطة وعاملة الآن', ['m' => $integrations->count()])" icon="check" />
        @endif
        @foreach ($platform as $p)
            @if ($p['route'] === 'admin.data-requests.index')
                <x-stat :label="__('طلبات بيانات جديدة')" :value="$newRequests" :hint="__('تنتظر المراجعة')" icon="shield" :href="route($p['route'])" />
            @elseif ($p['route'] === 'admin.team.index')
                <x-stat :label="__('مشرفون نشطون')" :value="$p['admins']" :hint="__(':n دور في فريق المنصة', ['n' => $p['roles']])" icon="users" :href="route($p['route'])" />
            @endif
        @endforeach
    </div>

    @if ($integrations->isNotEmpty())
        <section class="mt-8" data-settings-section="integrations">
            <h2 class="mb-3 text-lg font-bold">{{ __('التكاملات') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($integrations as $i)
                    <a href="{{ route($i['route']) }}" class="{{ $card }}" data-settings-card="{{ $i['route'] }}">
                        <div class="flex items-start gap-3">
                            <span class="{{ $iconBox }}"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $i['icon'] }}"/></svg></span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-bold">{{ __($i['label']) }}</span>
                                <span class="mt-0.5 block text-sm text-slate-500">{{ $i['desc'] }}</span>
                            </span>
                            {!! $arrow !!}
                        </div>
                        <div class="mt-auto">
                            @if ($i['on'])
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-900 px-2.5 py-0.5 text-xs font-semibold text-white dark:bg-white dark:text-slate-900" data-settings-state="on"><span class="size-1.5 rounded-full bg-current"></span>{{ __('مفعّل') }}</span>
                            @else
                                <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-300 px-2.5 py-0.5 text-xs font-semibold text-slate-500 dark:border-slate-700 dark:text-slate-400" data-settings-state="off"><span class="size-1.5 rounded-full border border-current"></span>{{ __('غير مفعّل') }}</span>
                            @endif
                        </div>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if ($platform->isNotEmpty())
        <section class="mt-8" data-settings-section="platform">
            <h2 class="mb-3 text-lg font-bold">{{ __('المنصة') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($platform as $p)
                    <a href="{{ route($p['route']) }}" class="{{ $card }}" data-settings-card="{{ $p['route'] }}">
                        <div class="flex items-start gap-3">
                            <span class="{{ $iconBox }}"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $p['icon'] }}"/></svg></span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-bold">{{ __($p['label']) }}</span>
                                <span class="mt-0.5 block text-sm text-slate-500">{{ $p['desc'] }}</span>
                            </span>
                            {!! $arrow !!}
                        </div>
                        <div class="mt-auto">
                            <span @class(['inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold',
                                'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $p['count'],
                                'border border-slate-300 text-slate-600 dark:border-slate-700 dark:text-slate-300' => ! $p['count']])>{{ $p['status'] }}</span>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
</x-layouts.admin>
