{{-- نظرة عامة على المتجر الإلكتروني (TAS-2954): الحالة، وقائمة الجاهزية للإطلاق، وأقسام الإعدادات بالترتيب --}}
<x-layouts.app :title="__('المتجر الإلكتروني')" :subtitle="$store ? __('كل إعدادات :store في مكان واحد: الحالة، وما ينقص لإطلاقه، وأقسامه بالترتيب.', ['store' => $store->name]) : __('أنشئ متجرك الإلكتروني وانشر أصنافك عليه.')">
    <x-slot:actions>
        @if ($stores->count() > 1)
            <form method="GET" action="{{ route('online-stores.overview') }}" data-store-switch>
                <label class="sr-only" for="ov-store">{{ __('المتجر') }}</label>
                <select id="ov-store" name="store" class="input !py-2" onchange="this.form.submit()">
                    @foreach ($stores as $st)<option value="{{ $st->public_id }}" @selected($store?->id === $st->id)>{{ $st->name }}</option>@endforeach
                </select>
            </form>
        @endif
        @if ($store)<a href="{{ $store->url() }}" target="_blank" class="btn btn-ghost">{{ __('فتح المتجر') }} ↗</a>@endif
    </x-slot:actions>

    @if (! $store)
        <div class="card flex flex-col items-center gap-3 py-10 text-center" data-no-store>
            <span class="grid size-14 place-items-center rounded-2xl bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300"><svg class="size-7" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 9l1.5-5h15L21 9M3 9h18M3 9a3 3 0 006 0 3 3 0 006 0 3 3 0 006 0M5 12v8h14v-8M10 20v-5h4v5"/></svg></span>
            <p class="max-w-md text-sm text-slate-600 dark:text-slate-300">{{ __('لا يوجد متجر بعد. أنشئ متجرًا لفرع واطبع رمز QR في المحل أو شاركه في واتساب وإنستقرام.') }}</p>
            <a href="{{ route('online-stores.index') }}" class="btn btn-primary">+ {{ __('متجر') }}</a>
        </div>
    @else
        @php
            $state = $store->state();
            $stateLabel = ['open' => __('يستقبل طلبات'), 'closed' => __('مغلق مؤقتًا'), 'maintenance' => __('صيانة')][$state];
        @endphp
        <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="min-w-0 space-y-4">
                {{-- الحالة والرابط --}}
                <section class="card flex flex-wrap items-center gap-4" data-store-status="{{ $state }}">
                    <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-slate-900 text-white dark:bg-white dark:text-slate-900"><svg class="size-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 9l1.5-5h15L21 9M3 9h18M3 9a3 3 0 006 0 3 3 0 006 0 3 3 0 006 0M5 12v8h14v-8M10 20v-5h4v5"/></svg></span>
                    <div class="min-w-0 flex-1 basis-52">
                        <div class="flex flex-wrap items-center gap-2"><h2 class="text-lg font-bold">{{ $store->name }}</h2><span @class(['badge whitespace-nowrap', 'badge-good' => $state === 'open', 'badge-warn' => $state === 'maintenance'])>{{ $stateLabel }}</span></div>
                        <a href="{{ $store->url() }}" target="_blank" class="block truncate text-sm text-slate-500 underline" dir="ltr" style="text-align:start">{{ $store->url() }}</a>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if ($state !== 'open')<a href="{{ \App\Http\Middleware\StoreGate::previewUrl($store) }}" target="_blank" class="btn btn-ghost">{{ __('معاينة المتجر') }}</a>@endif
                        <a href="{{ route('online-stores.maintenance', $store) }}" class="btn btn-ghost">{{ __('الحالة وصفحة الصيانة') }}</a>
                    </div>
                </section>

                <div class="grid gap-3 sm:grid-cols-3">
                    <x-stat :label="__('طلبات آخر 30 يومًا')" :value="$stats['orders']" :href="route('online-orders.index')" />
                    <x-stat :label="__('طلبات مفتوحة')" :value="$stats['open']" :hint="__('جديدة أو قيد التجهيز')" :href="route('online-orders.index')" />
                    <x-stat :label="__('جاهزية المتجر')" :value="$score.'%'" :hint="$missing ? trans_choice('{1} ينقصه شرط أساسي واحد|{2} ينقصه شرطان أساسيان|[3,10] تنقصه :count شروط أساسية|[11,*] ينقصه :count شرطًا أساسيًا', $missing) : __('الشروط الأساسية مكتملة')" />
                </div>

                {{-- أقسام الإعدادات بالترتيب --}}
                <div class="grid gap-3 md:grid-cols-2" data-store-sections>
                    @foreach ($sections as [$key, $title, $desc, $icon, $links])
                        <section class="card !p-4" id="sec-{{ $key }}" data-section="{{ $key }}">
                            <div class="mb-2 flex items-start gap-3">
                                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icon }}"/></svg></span>
                                <div class="min-w-0"><h3 class="font-bold">{{ __($title) }}</h3><p class="text-xs text-slate-500">{{ __($desc) }}</p></div>
                            </div>
                            <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                                @foreach ($links as [$label, $url, $hint])
                                    <li><a href="{{ $url }}" class="group flex items-center gap-3 rounded-lg px-2 py-2 hover:bg-slate-50 dark:hover:bg-slate-800/60">
                                        <span class="min-w-0 flex-1"><span class="block text-sm font-medium">{{ __($label) }}</span><span class="block text-xs text-slate-500">{{ __($hint) }}</span></span>
                                        <svg class="size-4 shrink-0 text-slate-400 group-hover:text-slate-900 rtl:rotate-180 dark:group-hover:text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                                    </a></li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                </div>
            </div>

            {{-- قائمة الجاهزية للإطلاق --}}
            <aside class="card h-fit lg:sticky lg:top-[calc(var(--stick2,0px)+1rem)]" data-readiness>
                <div class="flex items-center justify-between gap-2"><h2 class="font-bold">{{ __('جاهزية الإطلاق') }}</h2><span class="tabular-nums text-sm font-semibold">{{ $score }}%</span></div>
                <div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800" role="progressbar" aria-valuenow="{{ $score }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('جاهزية الإطلاق') }}"><div class="h-full rounded-full bg-slate-900 dark:bg-white" style="width: {{ $score }}%"></div></div>
                <ol class="mt-3 space-y-1">
                    @foreach ($ready as $r)
                        <li data-ready="{{ $r['key'] }}" data-done="{{ $r['done'] ? 1 : 0 }}">
                            <a href="{{ $r['url'] }}" class="flex items-start gap-3 rounded-lg px-2 py-2 hover:bg-slate-50 dark:hover:bg-slate-800/60">
                                <span @class(['mt-0.5 grid size-5 shrink-0 place-items-center rounded-full border', 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' => $r['done'], 'border-slate-300 dark:border-slate-600' => ! $r['done']])>@if ($r['done'])<svg class="size-3" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>@endif</span>
                                <span class="min-w-0 flex-1">
                                    <span @class(['block text-sm font-medium', 'text-slate-500 line-through decoration-slate-300 dark:decoration-slate-600' => $r['done']])>{{ __($r['label']) }}</span>
                                    @unless ($r['done'])<span class="block text-xs text-slate-500">{{ __($r['hint']) }}</span>@endunless
                                </span>
                                @unless ($r['done'])<span class="shrink-0 text-[11px] text-slate-500">{{ $r['required'] ? __('أساسي') : __('مستحسن') }}</span>@endunless
                            </a>
                        </li>
                    @endforeach
                </ol>
            </aside>
        </div>
    @endif
</x-layouts.app>
