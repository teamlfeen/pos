{{-- خط زمني بدوائر مرقّمة وأيقونات (TAS-3301): قسم «كيف نعمل؟» ومراحل تتبّع الطلب.
     items: [['icon', 'title', 'text', 'state' => done|current|todo|null]]، وlayout: auto (عمودي في الجوال وأفقي من sm) أو vertical، وnumbers لإظهار رقم الخطوة.
     الحالة null = خطوة تعريفية بلون الهوية، وdone مكتملة، وcurrent الحالية، وtodo لم تصل بعد --}}
@php
    $wide = ($layout ?? 'auto') === 'auto';
    $numbers ??= true;
@endphp
<ol @class(['store-timeline grid', 'sm:grid-flow-col sm:auto-cols-fr' => $wide]) data-timeline="{{ $wide ? 'auto' : 'vertical' }}">
    @foreach ($items as $n => $it)
        @php
            $state = $it['state'] ?? null;
            $next = $items[$n + 1]['state'] ?? null;
            $muted = $state === 'todo';
        @endphp
        <li @class(['relative flex gap-4', 'pb-8' => ! $loop->last, 'sm:flex-col sm:items-center sm:gap-3 sm:pb-0 sm:text-center' => $wide]) data-step="{{ $n + 1 }}" @if ($state) data-state="{{ $state }}" @endif @if ($state === 'current') aria-current="step" @endif>
            @unless ($loop->last)
                {{-- الوصلة إلى الخطوة التالية: متصلة بعد المراحل المكتملة، ومتقطعة قبلها --}}
                <span @class(['absolute start-[calc(1.75rem-1px)] top-[3.75rem] bottom-1 border-s-2', 'sm:start-[calc(50%+2.25rem)] sm:top-[calc(1.75rem-1px)] sm:bottom-auto sm:w-[calc(100%-4.5rem)] sm:border-s-0 sm:border-t-2' => $wide,
                    'border-brand-600' => in_array($next, ['done', 'current'], true), 'border-dashed border-slate-300 dark:border-slate-600' => ! in_array($next, ['done', 'current'], true)]) aria-hidden="true"></span>
            @endunless
            <span @class(['relative z-10 grid size-14 shrink-0 place-items-center rounded-full border-2',
                'border-brand-600 bg-brand-600 text-on-brand' => $state === 'done',
                'border-brand-600 bg-white text-brand-600 ring-4 ring-brand-600/15 dark:bg-slate-900' => $state === 'current' || $state === null,
                'border-slate-300 bg-white text-slate-400 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-500' => $muted])>
                @include('store.icon', ['icon' => $state === 'done' ? 'check' : $it['icon'], 'class' => 'size-6'])
                @if ($numbers)
                    <span @class(['absolute -top-1 -start-1 grid size-6 place-items-center rounded-full text-[11px] font-bold tabular-nums ring-2 ring-white dark:ring-slate-900',
                        'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => ! $muted, 'bg-slate-200 text-slate-500 dark:bg-slate-700 dark:text-slate-300' => $muted]) data-step-no>{{ $n + 1 }}</span>
                @endif
            </span>
            <div @class(['min-w-0 flex-1 pt-1.5', 'sm:pt-0' => $wide])>
                <p @class(['font-bold leading-6', 'text-base sm:text-lg' => $state === null, 'text-sm' => $state !== null, 'text-slate-400 dark:text-slate-500' => $muted]) data-step-title>{{ $it['title'] }}</p>
                @if (filled($it['text'] ?? null))
                    <p @class(['mt-0.5 text-sm leading-6 text-slate-500 dark:text-slate-400', 'tabular-nums' => $state !== null]) data-step-text>{{ $it['text'] }}</p>
                @endif
            </div>
        </li>
    @endforeach
</ol>
