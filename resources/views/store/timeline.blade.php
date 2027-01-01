{{-- خط زمني بخطوات مرقّمة (TAS-3301): قسم الرئيسية، وقسم «خطوات مرقمة» في صفحات المتجر، ومراحل تتبّع الطلب.
     items: [['icon', 'title', 'text', 'tag', 'link', 'state' => done|current|todo|null]]
     look: StoreLook::timelineLook — layout (auto عمودي في الجوال وأفقي من sm، vertical، zigzag متناوب على جانبي الخط من sm)،
     وmarker (icon_number، icon، number)، وshape، وsize، وline، وtone (brand، accent، custom مع tone_hex).
     الحالة null = خطوة تعريفية باللون المختار، وdone مكتملة، وcurrent الحالية، وtodo لم تصل بعد --}}
@php
    $look = ($look ?? []) + \App\Services\StoreLook::timelineLook([]);
    $marker = $look['marker'];
    $vars = match ($look['tone']) {
        'accent' => '--tl:var(--color-accent-600);--tl-on:var(--color-on-accent)',
        'custom' => '--tl:'.$look['tone_hex'].';--tl-on:'.\App\Services\StoreLook::onColor($look['tone_hex']),
        default => '--tl:var(--color-brand-600);--tl-on:var(--color-on-brand)',
    };
    $ico = ['sm' => 'size-5', 'md' => 'size-6', 'lg' => 'size-7'][$look['size']];
    $titleSize = ['sm' => 'text-sm', 'md' => 'text-base sm:text-lg', 'lg' => 'text-lg sm:text-xl'][$look['size']];
@endphp
@once
<style>
    .tl { --tl-s: 3.5rem; display: grid }
    .tl[data-size=sm] { --tl-s: 2.5rem } .tl[data-size=lg] { --tl-s: 4.25rem }
    .tl > li { position: relative; display: flex; gap: 1rem }
    .tl > li:not(:last-child) { padding-bottom: 2rem }
    .tl-dot { position: relative; z-index: 1; display: grid; place-items: center; flex-shrink: 0; width: var(--tl-s); height: var(--tl-s); border-radius: 9999px; border-width: 2px }
    .tl[data-shape=rounded] .tl-dot { border-radius: 30% }
    .tl-dot[data-on] { border-color: var(--tl); color: var(--tl); box-shadow: 0 0 0 4px color-mix(in srgb, var(--tl) 15%, transparent) }
    .tl-dot[data-done] { border-color: var(--tl); background: var(--tl); color: var(--tl-on) }
    .tl-line { position: absolute; inset-inline-start: calc(var(--tl-s) / 2 - 1px); top: calc(var(--tl-s) + .25rem); bottom: .25rem; border-inline-start-width: 2px }
    .tl-line[data-on] { border-color: var(--tl) }
    .tl[data-line=dashed] .tl-line:not([data-on]) { border-style: dashed } .tl[data-line=dotted] .tl-line:not([data-on]) { border-style: dotted }
    .tl[data-line=none] .tl-line { display: none }
    .tl-body { min-width: 0; flex: 1; padding-top: calc(var(--tl-s) / 2 - .9rem) }
    .tl-tag { display: inline-block; margin-bottom: .25rem; border-radius: 9999px; padding: .05rem .6rem; font-size: .75rem; font-weight: 700; color: var(--tl); background: color-mix(in srgb, var(--tl) 12%, transparent) }
    @media (min-width: 640px) {
        .tl[data-layout=auto] { grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr) }
        .tl[data-layout=auto] > li { flex-direction: column; align-items: center; gap: .75rem; padding-bottom: 0; text-align: center }
        .tl[data-layout=auto] .tl-line { inset-inline-start: calc(50% + var(--tl-s) / 2 + .5rem); top: calc(var(--tl-s) / 2 - 1px); bottom: auto; width: calc(100% - var(--tl-s) - 1rem); border-inline-start-width: 0; border-top-width: 2px }
        .tl[data-layout=auto] .tl-body { padding-top: 0 }
        .tl[data-layout=zigzag] > li { display: grid; grid-template-columns: minmax(0, 1fr) var(--tl-s) minmax(0, 1fr); gap: 1.5rem }
        .tl[data-layout=zigzag] .tl-dot { grid-column: 2; grid-row: 1 }
        .tl[data-layout=zigzag] .tl-body { grid-column: 3; grid-row: 1 }
        .tl[data-layout=zigzag] > li:nth-child(even) .tl-body { grid-column: 1; text-align: end }
        .tl[data-layout=zigzag] .tl-line { inset-inline-start: calc(50% - 1px) }
    }
</style>
@endonce
<ol class="tl store-timeline" style="{{ $vars }}" data-timeline="{{ $look['layout'] }}" data-layout="{{ $look['layout'] }}" data-size="{{ $look['size'] }}" data-shape="{{ $look['shape'] }}" data-line="{{ $look['line'] }}" data-marker="{{ $marker }}">
    @foreach ($items as $n => $it)
        @php
            $state = $it['state'] ?? null;
            $nextOn = in_array($items[$n + 1]['state'] ?? null, ['done', 'current'], true);
            $muted = $state === 'todo';
        @endphp
        <li data-step="{{ $n + 1 }}" @if ($state) data-state="{{ $state }}" @endif @if ($state === 'current') aria-current="step" @endif>
            @unless ($loop->last)
                {{-- الوصلة إلى الخطوة التالية: باللون بعد المراحل المكتملة، وبنمط الخط المختار قبلها --}}
                <span @class(['tl-line', 'border-slate-300 dark:border-slate-600' => ! $nextOn]) @if ($nextOn) data-on @endif aria-hidden="true"></span>
            @endunless
            <span @class(['tl-dot', 'bg-white dark:bg-slate-900' => $state !== 'done', 'border-slate-300 text-slate-400 dark:border-slate-700 dark:text-slate-500' => $muted])
                  @if ($state === 'done') data-done @elseif (! $muted) data-on @endif>
                @if ($state === 'done')
                    @include('store.icon', ['icon' => 'check', 'class' => $ico])
                @elseif ($marker === 'number')
                    <span class="text-lg font-extrabold tabular-nums" data-step-no>{{ $n + 1 }}</span>
                @else
                    @include('store.icon', ['icon' => $it['icon'] ?? 'check', 'class' => $ico])
                @endif
                @if ($marker === 'icon_number')
                    <span @class(['absolute -top-1 -start-1 grid size-6 place-items-center rounded-full text-[11px] font-bold tabular-nums ring-2 ring-white dark:ring-slate-900',
                        'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => ! $muted, 'bg-slate-200 text-slate-500 dark:bg-slate-700 dark:text-slate-300' => $muted]) data-step-no>{{ $n + 1 }}</span>
                @endif
            </span>
            <div class="tl-body">
                @if (filled($it['tag'] ?? null))<span class="tl-tag" dir="auto" data-step-tag>{{ $it['tag'] }}</span>@endif
                <p @class(['font-bold leading-6', $titleSize => $state === null, 'text-sm' => $state !== null, 'text-slate-400 dark:text-slate-500' => $muted]) data-step-title>
                    @if (filled($it['link'] ?? null))<a href="{{ $it['link'] }}" class="hover:underline" @if (str_starts_with($it['link'], 'http')) target="_blank" rel="noopener" @endif>{{ $it['title'] }}</a>@else{{ $it['title'] }}@endif
                </p>
                @if (filled($it['text'] ?? null))
                    <p @class(['mt-0.5 text-sm leading-6 text-slate-500 dark:text-slate-400', 'tabular-nums' => $state !== null]) data-step-text>{{ $it['text'] }}</p>
                @endif
            </div>
        </li>
    @endforeach
</ol>
