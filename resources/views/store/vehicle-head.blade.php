{{-- السيارة (TAS-2931): الشارات وأهم المواصفات بأيقوناتها، لكل فئة ورقتها وتظهر ورقة المتغير المختار --}}
@foreach ($vehicle['sheets'] as $s)
    <div class="mt-4" data-veh-for="{{ implode(',', $s['ids']) }}" @if (! in_array($sel['id'], $s['ids'], true)) hidden @endif>
        @if ($s['sheet']['badges'])
            <div class="flex flex-wrap gap-1.5" data-veh-badges>
                @foreach ($s['sheet']['badges'] as $i => $b)
                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $i ? 'border border-slate-300 text-slate-700 dark:border-slate-600 dark:text-slate-200' : 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' }}">{{ $b }}</span>
                @endforeach
            </div>
        @endif
        @if ($s['sheet']['top'])
            <dl class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4" data-veh-top>
                @foreach ($s['sheet']['top'] as $r)
                    <div class="rounded-xl border border-slate-200 p-2.5 dark:border-slate-800">
                        <dt class="flex items-center gap-1.5 text-[11px] text-slate-500">@include('vehicles._icon', ['i' => $r['icon'], 'class' => 'h-3.5 w-3.5']) {{ $r['label'] }}</dt>
                        <dd class="mt-0.5 truncate text-sm font-bold" title="{{ $r['value'] }}">{{ $r['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif
    </div>
@endforeach
