{{-- السيارة (TAS-2931): المجموعات قابلة للطي، والمزايا بعلامة (وغير المتوفر في الفئة مشطوب)، وحاسبة التمويل، والعربون وتجربة القيادة --}}
@php
    $fin = $vehicle['finance'];
    $dep = $vehicle['deposit'];
    $wa = $store->phone ? 'https://wa.me/'.preg_replace('/\D/', '', $store->phone).'?text=' : null;
    $stk = $vehicle['stock'];
@endphp
{{-- التوفر حسب الفرع (#89): فرع العميل يُحفظ في جهازه، وحال اللون والفئة المختارين فيه وفي باقي الفروع --}}
@if ($stk['branches'])
    <div class="card" data-veh-stock>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-lg font-bold">{{ __('التوفر في الفروع') }}</h2>
            <label class="flex items-center gap-2 text-sm"><span class="text-slate-500">{{ __('فرعك') }}</span>
                <select id="vsB" class="input !w-auto !py-1.5">@foreach ($stk['branches'] as $b)<option value="{{ $b['id'] }}">{{ $b['name'] }}</option>@endforeach</select>
            </label>
        </div>
        <div class="mt-3 flex items-start gap-3 rounded-xl bg-slate-50 p-4 dark:bg-slate-800/60">
            <span id="vsDot" class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full" aria-hidden="true"></span>
            <div class="min-w-0 flex-1">
                <div class="font-bold" id="vsHead"></div>
                <div class="text-sm text-slate-600 dark:text-slate-300" id="vsSub"></div>
                @if ($stk['transfer_on'])<button type="button" class="btn btn-ghost mt-2 hidden" id="vsMove" data-veh-lead="transfer"></button>@endif
            </div>
        </div>
        <div class="mt-3 hidden text-sm" id="vsAlt"></div>
        <ul class="mt-3 divide-y divide-slate-100 text-sm dark:divide-slate-800" id="vsList"></ul>
    </div>
@endif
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

{{-- تقرير الفحص للمستعملة: النسبة، ورسم الهيكل بالعيوب المرقّمة وصورها، والبنود في أقسام --}}
@if ($ins = $vehicle['inspection'])
    <div class="card" data-veh-inspection>
        <div class="flex flex-wrap items-center gap-4">
            <div class="relative grid h-20 w-20 shrink-0 place-items-center">
                <svg viewBox="0 0 36 36" class="absolute inset-0 -rotate-90" aria-hidden="true"><circle cx="18" cy="18" r="15.9" fill="none" stroke-width="3" class="stroke-slate-200 dark:stroke-slate-700"/><circle cx="18" cy="18" r="15.9" fill="none" stroke-width="3" stroke-linecap="round" stroke-dasharray="{{ $ins['score'] }} 100" class="stroke-slate-900 dark:stroke-white"/></svg>
                <b class="text-xl tabular-nums">{{ $ins['score'] }}<span class="text-xs">%</span></b>
            </div>
            <div class="min-w-0 flex-1">
                <h2 class="text-lg font-bold">{{ __('تقرير الفحص') }} · {{ $ins['label'] }}</h2>
                <p class="text-sm text-slate-500">{{ __(':n نقطة فحص', ['n' => $ins['points']]) }}@if ($ins['by']) · {{ $ins['by'] }}@endif @if ($ins['date']) · <bdi dir="ltr">{{ $ins['date'] }}</bdi>@endif</p>
                <a href="{{ $ins['url'] }}" target="_blank" rel="noopener" class="mt-1 inline-block text-sm underline">{{ __('التقرير الكامل للطباعة') }}</a>
            </div>
        </div>
        @if ($ins['note'])<p dir="auto" class="mt-3 whitespace-pre-line text-sm text-slate-600 dark:text-slate-300">{{ $ins['note'] }}</p>@endif
        <div class="mt-4 grid gap-4 sm:grid-cols-5">
            <div class="sm:col-span-2">@include('vehicles._body', ['grades' => array_map(fn ($b) => $b['grade'], $ins['body']), 'nums' => array_map(fn ($b) => $b['n'], $ins['body']), 'class' => 'mx-auto h-64'])</div>
            <div class="min-w-0 sm:col-span-3">
                <h3 class="mb-1 font-bold">{{ __('العيوب والملاحظات') }}</h3>
                @forelse ($ins['defects'] as $i => $d)
                    <div class="flex items-start gap-2 border-b border-slate-100 py-2 text-sm dark:border-slate-800">
                        <span class="grid h-6 w-6 shrink-0 place-items-center rounded-full border border-slate-900 text-xs font-bold dark:border-white">{{ $i + 1 }}</span>
                        <div class="min-w-0 flex-1"><b>{{ $d['label'] }}</b> <span class="text-slate-500">— {{ $d['state'] }}</span>@if ($d['note'])<div dir="auto" class="text-xs text-slate-500">{{ $d['note'] }}</div>@endif</div>
                        @if ($d['photo'])<a href="{{ $d['photo'] }}" target="_blank" rel="noopener" class="shrink-0"><img src="{{ $d['photo'] }}" alt="{{ $d['label'] }}" class="h-12 w-16 rounded-lg object-cover" loading="lazy"></a>@endif
                    </div>
                @empty
                    <p class="text-sm text-slate-500">{{ __('لا عيوب مسجلة.') }}</p>
                @endforelse
            </div>
        </div>
        <div class="mt-3 space-y-2">
            @foreach ($ins['sections'] as $s)
                <details class="group rounded-xl border border-slate-200 px-3 dark:border-slate-700">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-2 py-2.5 text-sm font-bold">{{ $s['label'] }} <span class="flex items-center gap-2 font-normal text-slate-500"><span class="tabular-nums">{{ $s['ok'] }}/{{ count($s['rows']) }} {{ __('سليم') }}</span><span class="transition group-open:rotate-180" aria-hidden="true">⌄</span></span></summary>
                    <ul class="pb-2 text-sm">
                        @foreach ($s['rows'] as $r)
                            <li class="flex items-start justify-between gap-3 border-t border-slate-100 py-1.5 dark:border-slate-800"><span>{{ $r['label'] }}@if ($r['note'])<span dir="auto" class="block text-xs text-slate-500">{{ $r['note'] }}</span>@endif</span><span class="{{ $r['s'] === 'ok' ? 'text-slate-500' : 'font-semibold' }} {{ $r['s'] === 'fault' ? 'underline' : '' }}">{{ $r['state'] }}</span></li>
                        @endforeach
                    </ul>
                </details>
            @endforeach
        </div>
    </div>
@endif

@if ($fin || ($dep['on'] && (float) $dep['value'] > 0) || $vehicle['test_drive'])
    <div class="card" data-veh-finance>
        <h2 class="text-lg font-bold">{{ $fin ? __('احسب التمويل') : __('الحجز') }}</h2>
        @if ($fin)
            <div class="mt-3 grid gap-3 sm:grid-cols-3">
                <div>
                    <label class="label" for="vfP">{{ __('جهة التمويل') }}</label>
                    <select id="vfP" class="input">@foreach ($fin['providers'] as $i => $p)<option value="{{ $i }}">&#x2068;{{ \App\Support\Vehicles::providerName($p) }}&#x2069; — {{ rtrim(rtrim(number_format($p['rate'], 2), '0'), '.') }}%</option>@endforeach</select>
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
            <div class="mt-2 flex flex-wrap items-center gap-3">
                <button type="button" class="btn btn-ghost w-full sm:w-auto" data-veh-lead="finance">{{ __('قدّم طلب التمويل') }}</button>
                @if ($fl = $vehicle['links']['finance'] ?? null)<a href="{{ $fl['url'] }}?car={{ $head->public_id }}" class="text-sm font-semibold underline underline-offset-4" data-veh-fullcalc>{{ __('احسب بالراتب والالتزامات') }}</a>@endif
            </div>
        @endif
        @if ($dep['on'] && (float) $dep['value'] > 0)
            <div class="mt-4 rounded-xl border border-slate-200 p-4 text-sm dark:border-slate-700" data-veh-deposit>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-bold">{{ __('احجزها بعربون') }} <span class="tabular-nums" id="vdA"></span></span>
                    <span class="text-xs text-slate-500">{{ __('تُحجز لك :n أيام', ['n' => $dep['hold_days']]) }} · {{ __(\App\Support\Vehicles::REFUND[$dep['refund']]) }}</span>
                </div>
                @if ($dep['policy'])<p class="mt-1 text-slate-600 dark:text-slate-300">{{ __($dep['policy']) }}</p>@endif
                <button type="button" class="btn btn-primary mt-3 w-full sm:w-auto" data-veh-book onclick="window.VEH_BOOK?.()">{{ __('احجزها الآن بالعربون') }}</button>
                <p class="mt-2 hidden text-xs text-slate-500" id="vdNone">{{ __('هذا اللون وهذه الفئة غير متوفرين الآن للحجز — اختر غيرهما أو اطلبها من المعرض.') }}</p>
            </div>
        @endif
        @if ($vehicle['test_drive'])
            <button type="button" class="btn btn-ghost mt-3 w-full sm:w-auto" data-veh-drive data-veh-lead="test_drive">@include('vehicles._icon', ['i' => 'drive']) {{ __('احجز تجربة قيادة') }}</button>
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

{{-- نافذة طلب العميل: تجربة قيادة، أو تمويل، أو نقل إلى فرعه --}}
<dialog id="vlDlg" class="m-auto max-h-[calc(100dvh-2rem)] w-[min(28rem,calc(100vw-2rem))] overflow-y-auto rounded-2xl bg-white p-0 text-slate-900 backdrop:bg-black/50 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="vlTitle">
    <form id="vlForm" class="space-y-3 p-5" novalidate>
        <div class="flex items-center justify-between gap-2"><h2 class="text-lg font-bold" id="vlTitle"></h2><button type="button" class="btn btn-ghost !px-2" data-vl-close aria-label="{{ __('إغلاق') }}">✕</button></div>
        <p class="text-sm text-slate-600 dark:text-slate-300" id="vlSub"></p>
        <div class="grid gap-3 sm:grid-cols-2">
            <div><label class="label" for="vl-name">{{ __('الاسم') }}</label><input id="vl-name" class="input" maxlength="80" autocomplete="name" required></div>
            <div><label class="label" for="vl-phone">{{ __('الجوال') }}</label><input id="vl-phone" class="input" dir="ltr" inputmode="tel" maxlength="14" placeholder="05xxxxxxxx" autocomplete="tel" required></div>
        </div>
        <div class="grid gap-3 sm:grid-cols-2" data-vl-for="test_drive">
            <div><label class="label" for="vl-day">{{ __('اليوم المفضل') }}</label><input id="vl-day" type="date" class="input" min="{{ now(config('app.display_timezone'))->toDateString() }}" max="{{ now(config('app.display_timezone'))->addMonths(2)->toDateString() }}"></div>
            <div><label class="label" for="vl-time">{{ __('الوقت') }}</label><select id="vl-time" class="input"><option value="">{{ __('أي وقت') }}</option>@foreach (\App\Models\VehicleLead::TIMES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        </div>
        {{-- طلب الشراء (TAS-3952): نقدًا أو تمويل، لفرد أو شركة بعددها، والمدينة وكيف عرف المعرض --}}
        <div class="space-y-3" data-vl-for="purchase">
            <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="{{ __('طريقة الدفع') }}">@foreach (\App\Models\VehicleLead::PAYS as $k => $l)<label class="flex cursor-pointer items-center justify-center rounded-xl border border-slate-200 p-2.5 text-sm font-semibold has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900"><input type="radio" name="vl-pay" value="{{ $k }}" class="sr-only" @checked($loop->first)>{{ __($l) }}</label>@endforeach</div>
            <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="{{ __('الشراء باسم') }}">@foreach (\App\Models\VehicleLead::BUYERS as $k => $l)<label class="flex cursor-pointer items-center justify-center rounded-xl border border-slate-200 p-2.5 text-sm font-semibold has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="vl-buyer" value="{{ $k }}" class="sr-only" @checked($loop->first)>{{ __($l) }}</label>@endforeach</div>
            <div class="grid hidden gap-3 sm:grid-cols-[1fr_6rem]" data-vl-company>
                <div><label class="label" for="vl-company">{{ __('اسم الشركة') }}</label><input id="vl-company" class="input" maxlength="100" autocomplete="organization"></div>
                <div><label class="label" for="vl-qty">{{ __('العدد') }}</label><input id="vl-qty" type="number" min="1" max="{{ \App\Models\VehicleLead::MAX_QTY }}" value="1" class="input text-center tabular-nums"></div>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div><label class="label" for="vl-city">{{ __('المدينة') }}</label><input id="vl-city" class="input" maxlength="60" autocomplete="address-level2"></div>
                <div><label class="label" for="vl-source">{{ __('كيف عرفتنا؟') }}</label><select id="vl-source" class="input"><option value="">{{ __('اختر') }}</option>@foreach (\App\Models\VehicleLead::SOURCES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
            </div>
        </div>
        <div class="grid gap-3 sm:grid-cols-2" data-vl-for="finance purchase-finance">
            <div><label class="label" for="vl-salary">{{ __('الراتب الشهري') }}</label><input id="vl-salary" type="number" min="0" step="100" class="input" inputmode="numeric"></div>
            <div><label class="label" for="vl-employer">{{ __('جهة العمل') }}</label><input id="vl-employer" class="input" maxlength="80"></div>
        </div>
        <div><label class="label" for="vl-note">{{ __('ملاحظة') }}</label><textarea id="vl-note" class="input" rows="2" maxlength="500"></textarea></div>
        <p class="hidden text-sm text-rose-600" id="vl-err" role="alert"></p>
        <button class="btn btn-primary w-full" id="vl-send">{{ __('أرسل الطلب') }}</button>
    </form>
</dialog>
<script>
(() => {
    const S = {{ Illuminate\Support\Js::from($stk) }}, URL_ = @json($vehicle['lead_url']), DEP = @json($dep['on'] && (float) $dep['value'] > 0), $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
    const KEY = 'veh.branch.' + @json($store->slug), names = Object.fromEntries(S.branches.map(b => [b.id, b.name]));
    const cnt = n => S.counts ? ' (' + n + ')' : '';
    const at = (vid, bid) => (S.avail[vid] || {})[bid] || {};
    const total = vid => Object.values(S.avail[vid] || {}).reduce((s, x) => s + (x.a || 0), 0);
    let branch = +localStorage.getItem(KEY) || 0;
    if (!names[branch]) branch = names[S.store_branch] ? S.store_branch : (S.branches[0]?.id || 0);
    if ($('vsB')) { $('vsB').value = branch; $('vsB').addEventListener('change', () => { branch = +$('vsB').value; localStorage.setItem(KEY, branch); paint(); }); }
    function paint() {
        const cur = window.VEH_CUR?.(); if (!cur) return;
        // زر الحجز: لا يُحجز ما ليس له رقم هيكل متاح في أي فرع
        const free = total(cur.id) > 0;
        document.querySelectorAll('[data-veh-book]').forEach(b => { b.disabled = !free; b.classList.toggle('opacity-50', !free); });
        $('vdNone')?.classList.toggle('hidden', free || !DEP);
        if (!$('vsB')) return;
        const here = at(cur.id, branch), others = S.branches.filter(b => b.id !== branch && (at(cur.id, b.id).a || 0) > 0);
        let head, sub = '', tone;
        if (here.a) { head = __('متوفرة في فرعك') + cnt(here.a); tone = 'bg-emerald-500'; sub = names[branch]; }
        else if (here.t) { head = __('في الطريق إلى فرعك') + cnt(here.t); tone = 'bg-amber-500'; sub = __('تصل خلال :d').replace(':d', S.transfer); }
        else if (others.length) { head = __('متوفرة في :branch').replace(':branch', others.map(b => b.name).join('، ')); tone = 'bg-amber-500'; sub = ''; }
        else { head = __('بالطلب من الوكيل'); tone = 'bg-slate-400'; sub = __('مدة التوريد :d تقريبًا').replace(':d', S.order); }
        $('vsHead').textContent = head; $('vsSub').textContent = sub; $('vsDot').className = 'mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full ' + tone;
        const mv = $('vsMove');
        if (mv) { const show = !here.a && !here.t && others.length > 0; mv.classList.toggle('hidden', !show); mv.textContent = __('انقلها إلى :branch (:d)').replace(':branch', names[branch] || '').replace(':d', S.transfer); }
        // بديل متوفر في فرعك من الفئة نفسها (لون آخر)، أو من أي فئة
        const alt = !here.a ? (window.VEH_V || []).filter(v => v.id !== cur.id && (at(v.id, branch).a || 0) > 0) : [];
        $('vsAlt').classList.toggle('hidden', !alt.length);
        $('vsAlt').innerHTML = alt.length ? esc(__('متوفر في فرعك:')) + ' ' + alt.slice(0, 4).map(v => `<button type="button" class="ms-1 rounded-lg border border-slate-200 px-2 py-0.5 dark:border-slate-700" data-veh-alt="${v.id}">${esc(v.label)}${esc(cnt(at(v.id, branch).a))}</button>`).join('') : '';
        $('vsList').innerHTML = S.branches.map(b => { const x = at(cur.id, b.id); const t = x.a ? __('متوفرة') + cnt(x.a) : x.t ? __('في الطريق') + cnt(x.t) : __('غير متوفرة');
            return `<li class="flex items-center justify-between gap-2 py-2"><span>${esc(b.name)}${b.id === branch ? ' <span class="text-xs text-slate-500">· ' + esc(__('فرعك')) + '</span>' : ''}</span><span class="${x.a ? 'font-semibold' : 'text-slate-500'}">${esc(t)}</span></li>`; }).join('');
    }
    // اختيار البديل يفتح صفحة متغيره
    document.addEventListener('click', e => {
        const b = e.target.closest('[data-veh-alt]'); if (!b) return;
        const v = (window.VEH_V || []).find(x => x.id === +b.dataset.vehAlt); if (v) location.search = '?v=' + v.pid;
    });
    window.VEH_STOCK = paint;
    // نافذة الطلب
    const dlg = $('vlDlg'); let kind = '';
    const TITLES = {test_drive: __('احجز تجربة قيادة'), finance: __('قدّم طلب التمويل'), transfer: __('انقلها إلى فرعك'), quote: __('اطلب عرض سعر'), purchase: __('طلب شراء')};
    // طلب الشراء: الشركة تكتب اسمها وعدد السيارات، والتمويل يطلب الراتب وجهة العمل
    const vlUi = () => {
        const fin = dlg.querySelector('[name=vl-pay]:checked')?.value === 'finance', co = dlg.querySelector('[name=vl-buyer]:checked')?.value === 'company';
        dlg.querySelectorAll('[data-vl-for]').forEach(el => el.classList.toggle('hidden', !el.dataset.vlFor.split(' ').some(k => k === kind || (kind === 'purchase' && fin && k === 'purchase-finance'))));
        dlg.querySelector('[data-vl-company]').classList.toggle('hidden', kind !== 'purchase' || !co);
    };
    dlg.addEventListener('change', e => { if (e.target.name === 'vl-pay' || e.target.name === 'vl-buyer') vlUi(); });
    document.addEventListener('click', e => {
        const b = e.target.closest('[data-veh-lead]'); if (!b) return;
        kind = b.dataset.vehLead; const cur = window.VEH_CUR?.();
        $('vlTitle').textContent = TITLES[kind];
        $('vlSub').textContent = [cur?.label, kind === 'transfer' ? names[branch] : '', kind === 'finance' && $('vfM') ? __('القسط التقديري :m شهريًا').replace(':m', $('vfM').textContent) : ''].filter(Boolean).join(' · ');
        vlUi();
        $('vl-err').classList.add('hidden'); dlg.showModal();
    });
    dlg.querySelector('[data-vl-close]').addEventListener('click', () => dlg.close());
    $('vlForm').addEventListener('submit', async e => {
        e.preventDefault();
        const cur = window.VEH_CUR?.(), err = $('vl-err'), btn = $('vl-send');
        const body = {kind, product_id: cur?.id, branch_id: branch || null, name: $('vl-name').value.trim(), phone: $('vl-phone').value.replace(/\s+/g, ''), note: $('vl-note').value.trim() || null};
        if (kind === 'test_drive') Object.assign(body, {preferred_on: $('vl-day').value || null, preferred_time: $('vl-time').value || null});
        if (kind === 'finance') Object.assign(body, {provider: +($('vfP')?.value || 0), down: +($('vfD')?.value || 0), term: +(document.querySelector('#vfT .bg-slate-900')?.dataset.term || 0) || null, salary: $('vl-salary').value || null, employer: $('vl-employer').value.trim() || null});
        if (kind === 'purchase') {
            const co = dlg.querySelector('[name=vl-buyer]:checked').value === 'company', pay = dlg.querySelector('[name=vl-pay]:checked').value;
            if (co && !$('vl-company').value.trim()) { err.textContent = __('اكتب اسم الشركة.'); err.classList.remove('hidden'); return; }
            Object.assign(body, {pay, buyer: co ? 'company' : 'person', company: co ? $('vl-company').value.trim() : null, qty: co ? +$('vl-qty').value || 1 : 1,
                city: $('vl-city').value.trim() || null, source: $('vl-source').value || null});
            if (pay === 'finance') Object.assign(body, {salary: $('vl-salary').value || null, employer: $('vl-employer').value.trim() || null});
        }
        if (!body.name || !/^(05\d{8}|\+?9665\d{8})$/.test(body.phone)) { err.textContent = !body.name ? __('اكتب اسمك.') : __('اكتب رقم جوال سعوديًا (05xxxxxxxx).'); err.classList.remove('hidden'); return; }
        btn.disabled = true;
        try {
            const r = await fetch(URL_, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}, body: JSON.stringify(body)});
            const j = await r.json().catch(() => ({}));
            if (!r.ok) { err.textContent = j.errors ? Object.values(j.errors).flat()[0] : (j.message || __('تعذّر الإرسال، حاول مرة أخرى.')); err.classList.remove('hidden'); return; }
            dlg.close(); window.Cart?.toast(j.message);
        } finally { btn.disabled = false; }
    });
    document.addEventListener('DOMContentLoaded', paint); paint();
})();
</script>
