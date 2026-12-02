{{-- السيارة (TAS-2931): المجموعات قابلة للطي، والمزايا بعلامة (وغير المتوفر في الفئة مشطوب)، وحاسبة التمويل، والعربون وتجربة القيادة --}}
@php
    $fin = $vehicle['finance'];
    $dep = $vehicle['deposit'];
    $wa = $store->phone ? 'https://wa.me/'.preg_replace('/\D/', '', $store->phone).'?text=' : null;
@endphp
@foreach ($vehicle['sheets'] as $s)
    <div class="space-y-3" data-veh-for="{{ implode(',', $s['ids']) }}" @if (! in_array($sel['id'], $s['ids'], true)) hidden @endif>
        @foreach ($s['sheet']['groups'] as $g)
            <details class="card group" @if ($loop->first) open @endif data-veh-group="{{ $g['key'] }}">
                <summary class="flex cursor-pointer list-none items-center justify-between text-lg font-bold">{{ $g['label'] }} <span class="text-slate-400 transition group-open:rotate-180" aria-hidden="true">⌄</span></summary>
                <dl class="mt-3 grid gap-x-6 sm:grid-cols-2">
                    @foreach ($g['rows'] as $r)
                        <div class="flex items-center justify-between gap-3 border-b border-slate-100 py-2.5 text-sm dark:border-slate-800">
                            <dt class="flex items-center gap-2 text-slate-500">@include('vehicles._icon', ['i' => $r['icon']]) {{ $r['label'] }}</dt>
                            <dd class="text-end font-semibold">{{ $r['value'] }}</dd>
                        </div>
                    @endforeach
                </dl>
            </details>
        @endforeach
        @foreach ($s['sheet']['features'] as $g)
            <details class="card group" data-veh-features="{{ $g['key'] }}">
                <summary class="flex cursor-pointer list-none items-center justify-between text-lg font-bold"><span class="flex items-center gap-2">@include('vehicles._icon', ['i' => $g['icon'], 'class' => 'h-5 w-5']) {{ $g['label'] }} <span class="text-sm font-normal text-slate-500 tabular-nums">{{ collect($g['items'])->where('on', true)->count() }}</span></span> <span class="text-slate-400 transition group-open:rotate-180" aria-hidden="true">⌄</span></summary>
                <ul class="mt-3 grid gap-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($g['items'] as $it)
                        <li class="flex items-center gap-2 {{ $it['on'] ? '' : 'text-slate-400 line-through' }}">
                            @if ($it['on'])<span class="grid h-5 w-5 shrink-0 place-items-center rounded-full bg-slate-900 text-white dark:bg-white dark:text-slate-900">@include('vehicles._icon', ['i' => 'check', 'class' => 'h-3 w-3'])</span>
                            @else<span class="grid h-5 w-5 shrink-0 place-items-center rounded-full border border-slate-300 text-[10px] dark:border-slate-600" aria-hidden="true">✕</span><span class="sr-only">{{ __('غير متوفرة في هذه الفئة') }}</span>@endif
                            {{ $it['label'] }}
                        </li>
                    @endforeach
                </ul>
            </details>
        @endforeach
    </div>
@endforeach

@if ($fin || ($dep['on'] && (float) $dep['value'] > 0) || ($vehicle['test_drive'] && $wa))
    <div class="card" data-veh-finance>
        <h2 class="text-lg font-bold">{{ $fin ? __('احسب التمويل') : __('الحجز') }}</h2>
        @if ($fin)
            <div class="mt-3 grid gap-3 sm:grid-cols-3">
                <div>
                    <label class="label" for="vfP">{{ __('جهة التمويل') }}</label>
                    <select id="vfP" class="input">@foreach ($fin['providers'] as $i => $p)<option value="{{ $i }}">&#x2068;{{ $p['name'] }}&#x2069; — {{ rtrim(rtrim(number_format($p['rate'], 2), '0'), '.') }}%</option>@endforeach</select>
                </div>
                <div>
                    <label class="label" for="vfD">{{ __('الدفعة الأولى') }} <span class="tabular-nums" id="vfDp"></span></label>
                    <input id="vfD" type="range" min="0" max="50" step="5" value="{{ (int) $fin['down'] }}" class="w-full accent-current">
                </div>
                <div>
                    <span class="label">{{ __('المدة (بالأشهر)') }}</span>
                    <div class="flex flex-wrap gap-1" id="vfT">@foreach ($fin['terms'] as $t)<button type="button" data-term="{{ $t }}" class="rounded-lg border border-slate-200 px-2.5 py-1 text-sm tabular-nums dark:border-slate-700">{{ $t }}</button>@endforeach</div>
                </div>
            </div>
            <div class="mt-4 flex flex-wrap items-end justify-between gap-3 rounded-xl bg-slate-50 p-4 dark:bg-slate-800/60">
                <div>
                    <div class="text-xs text-slate-500">{{ __('القسط الشهري التقديري') }}</div>
                    <div class="text-3xl font-bold tabular-nums"><span id="vfM">—</span> <span class="text-base">{{ $cur }}</span></div>
                </div>
                <dl class="grid grid-cols-2 gap-x-6 gap-y-1 text-sm">
                    <dt class="text-slate-500">{{ __('الدفعة الأولى') }}</dt><dd class="font-semibold tabular-nums" id="vfDa">—</dd>
                    <dt class="text-slate-500">{{ __('إجمالي التمويل') }}</dt><dd class="font-semibold tabular-nums" id="vfTot">—</dd>
                </dl>
            </div>
            <p class="mt-2 text-xs text-slate-500" id="vfNote">{{ __('تقدير بالنسبة الثابتة السنوية، والقرار النهائي والقسط الفعلي لجهة التمويل.') }}</p>
        @endif
        @if ($dep['on'] && (float) $dep['value'] > 0)
            <div class="mt-4 rounded-xl border border-slate-200 p-4 text-sm dark:border-slate-700" data-veh-deposit>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-bold">{{ __('احجزها بعربون') }} <span class="tabular-nums" id="vdA"></span></span>
                    <span class="text-xs text-slate-500">{{ __('تُحجز لك :n أيام', ['n' => $dep['hold_days']]) }} · {{ __(\App\Support\Vehicles::REFUND[$dep['refund']]) }}</span>
                </div>
                @if ($dep['policy'])<p class="mt-1 text-slate-600 dark:text-slate-300">{{ __($dep['policy']) }}</p>@endif
                @if ($wa)<a href="{{ $wa.rawurlencode(__('أرغب في حجز :name', ['name' => $name])) }}" target="_blank" rel="noopener" class="btn btn-primary mt-3 w-full sm:w-auto" data-veh-book>{{ __('تواصل للحجز') }}</a>@endif
            </div>
        @endif
        @if ($vehicle['test_drive'] && $wa)
            <a href="{{ $wa.rawurlencode(__('أرغب في تجربة قيادة :name', ['name' => $name])) }}" target="_blank" rel="noopener" class="btn btn-ghost mt-3 w-full sm:w-auto" data-veh-drive>@include('vehicles._icon', ['i' => 'drive']) {{ __('احجز تجربة قيادة') }}</a>
        @endif
    </div>
    <script>
    (() => {
        const FIN = @json($fin), DEP = @json($dep), $ = id => document.getElementById(id);
        const fmt = v => Math.round(v).toLocaleString('en');
        let term = FIN ? (FIN.terms.includes(60) ? 60 : FIN.terms[FIN.terms.length - 1]) : 0;
        const price = () => window.VEH_PRICE ? window.VEH_PRICE() : 0;
        function calc() {
            const p = price();
            if (DEP && DEP.on && $('vdA')) $('vdA').textContent = fmt(DEP.type === 'percent' ? p * Math.min(100, DEP.value) / 100 : Math.min(DEP.value, p)) + ' ' + @json($cur);
            if (!FIN) return;
            const pv = FIN.providers[+$('vfP').value] || FIN.providers[0];
            const minDown = +pv.min_down || 0;
            $('vfD').min = minDown; if (+$('vfD').value < minDown) $('vfD').value = minDown;
            const t = Math.min(term, +pv.max_term || term), downPct = +$('vfD').value, down = p * downPct / 100;
            const total = (p - down) * (1 + (+pv.rate) / 100 * t / 12);
            $('vfDp').textContent = `(${downPct}%)`; $('vfDa').textContent = fmt(down) + ' ' + @json($cur); $('vfTot').textContent = fmt(total) + ' ' + @json($cur); $('vfM').textContent = fmt(t ? total / t : 0);
            $('vfT').querySelectorAll('[data-term]').forEach(b => { const on = +b.dataset.term === t, off = +b.dataset.term > (+pv.max_term || 999); b.disabled = off; b.classList.toggle('opacity-40', off); b.classList.toggle('bg-slate-900', on); b.classList.toggle('text-white', on); b.classList.toggle('dark:bg-white', on); b.classList.toggle('dark:text-slate-900', on); });
        }
        if (FIN) { $('vfP').addEventListener('change', calc); $('vfD').addEventListener('input', calc); $('vfT').addEventListener('click', e => { const b = e.target.closest('[data-term]'); if (b && !b.disabled) { term = +b.dataset.term; calc(); } }); }
        window.VEH_CALC = calc;
        document.addEventListener('DOMContentLoaded', calc); calc();
    })();
    </script>
@endif
