{{-- صفحات المعرض العامة (TAS-3952): حاسبة التمويل، وطلب الشراء، وتجربة القيادة، وموعد الصيانة. كلها تصل إلى «طلبات السيارات» --}}
@extends('store.layout')
@php
    $title = $links[$page]['title'];
    $today = now(config('app.display_timezone'));
    $opt = fn ($c) => '<option value="'.$c['id'].'" data-price="'.$c['price'].'" '.($c['id'] === $chosen ? 'selected' : '').'>'.e($c['label']).' — '.number_format($c['price']).' '.e($cur).'</option>';
    $intro = [
        'finance' => __('احسب قسطك الشهري في ثوانٍ، واعرف أقصى سعر يناسب راتبك قبل أن تختار.'),
        'order' => __('سجّل طلبك نقدًا أو بالتمويل، لك أو لشركتك، وسيتواصل معك فريق المبيعات.'),
        'test-drive' => __('اختر السيارة والفرع والموعد المناسب لك، ونؤكده معك.'),
        'service' => __('احجز موعد صيانة لسيارتك في الفرع الأقرب لك.'),
    ][$page];
@endphp
@section('title', $title.' — '.$store->title())

@section('content')
    <nav class="mb-3 text-xs text-slate-500" aria-label="{{ __('مسار التنقل') }}"><a href="{{ $store->url() }}" class="hover:underline">{{ __('الرئيسية') }}</a> / <span>{{ $title }}</span></nav>
    <header class="mb-5">
        <h1 class="text-2xl font-bold sm:text-3xl">{{ $title }}</h1>
        <p class="mt-1 text-slate-600 dark:text-slate-300">{{ $intro }}</p>
        @if (count($links) > 1)
            <div class="mt-4 flex gap-2 overflow-x-auto pb-1" data-veh-pages>
                @foreach ($links as $k => $l)
                    <a href="{{ $l['url'] }}" @class(['shrink-0 rounded-full border px-4 py-1.5 text-sm font-medium transition', 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' => $k === $page, 'border-slate-300 hover:border-slate-500 dark:border-slate-700' => $k !== $page]) @if ($k === $page) aria-current="page" @endif>{{ $l['title'] }}</a>
                @endforeach
            </div>
        @endif
    </header>

    @if ($page === 'finance' && (count($fin['providers']) > 1 || collect($fin['providers'])->contains(fn ($p) => ! empty($p['perks']))))
        {{-- عروض التمويل (TAS-3952): بطاقة لكل جهة بنسبتها وشروطها ومزاياها، و«احسب بهذا العرض» يختارها في الحاسبة --}}
        <section class="mb-6" aria-labelledby="vp-offers-h" data-vp-offers>
            <h2 id="vp-offers-h" class="mb-3 text-lg font-bold">{{ __('عروض التمويل') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($fin['providers'] as $i => $p)
                    <article class="flex flex-col rounded-2xl border border-slate-200 p-4 transition has-[[aria-pressed=true]]:border-slate-900 dark:border-slate-800 dark:has-[[aria-pressed=true]]:border-white" data-vp-offer>
                        <h3 class="font-bold" dir="auto">{{ \App\Support\Vehicles::providerName($p) }}</h3>
                        <p class="mt-1"><span class="text-2xl font-extrabold tabular-nums">{{ rtrim(rtrim(number_format($p['rate'], 2), '0'), '.') }}%</span> <span class="text-sm text-slate-500">{{ __('نسبة سنوية ثابتة') }}</span></p>
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ (float) $p['min_down'] > 0 ? __('دفعة أولى من :n%', ['n' => +$p['min_down']]) : __('بلا دفعة أولى') }} · {{ __('حتى :n شهرًا', ['n' => (int) $p['max_term']]) }}</p>
                        @if ($perks = \App\Support\Vehicles::perks($p))
                            <ul class="mt-3 space-y-1.5 text-sm">@foreach ($perks as $perk)<li class="flex gap-2"><svg class="mt-1 size-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg><span dir="auto">{{ $perk }}</span></li>@endforeach</ul>
                        @endif
                        <div class="mt-auto pt-4"><button type="button" class="btn btn-ghost w-full border border-slate-300 aria-[pressed=true]:border-slate-900 aria-[pressed=true]:bg-slate-900 aria-[pressed=true]:!text-white dark:border-slate-700 dark:aria-[pressed=true]:border-white dark:aria-[pressed=true]:bg-white dark:aria-[pressed=true]:!text-slate-900" data-offer="{{ $i }}" aria-pressed="{{ $i === 0 ? 'true' : 'false' }}">{{ __('احسب بهذا العرض') }}</button></div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    <form id="vpForm" class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]" novalidate data-page="{{ $page }}">
        <div class="space-y-5">
            @if ($page === 'finance')
                <section class="card space-y-4" data-vp-calc>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label class="label" for="vp-salary">{{ __('الراتب الشهري') }}</label><input id="vp-salary" type="number" min="0" step="100" inputmode="numeric" class="input" placeholder="{{ __('مثال: 12000') }}" required></div>
                        <div><label class="label" for="vp-obl">{{ __('الالتزامات الشهرية') }}</label><input id="vp-obl" type="number" min="0" step="100" inputmode="numeric" class="input" value="0" required><p class="mt-1 text-xs text-slate-500">{{ __('أقساط القروض والبطاقات الحالية.') }}</p></div>
                        <div class="sm:col-span-2"><label class="label" for="vp-car">{{ __('السيارة') }}</label>
                            <select id="vp-car" class="input"><option value="" data-price="">{{ __('سعر آخر (اكتبه)') }}</option>@foreach ($cars as $c){!! $opt($c) !!}@endforeach</select></div>
                        <div><label class="label" for="vp-price">{{ __('سعر السيارة') }}</label><input id="vp-price" type="number" min="0" step="500" inputmode="numeric" class="input" placeholder="{{ __('شامل الضريبة') }}"></div>
                        <div><label class="label" for="vp-prov">{{ __('جهة التمويل') }}</label>
                            <select id="vp-prov" class="input">@foreach ($fin['providers'] as $i => $p)<option value="{{ $i }}">&#x2068;{{ \App\Support\Vehicles::providerName($p) }}&#x2069; — {{ rtrim(rtrim(number_format($p['rate'], 2), '0'), '.') }}%</option>@endforeach</select></div>
                        <div><label class="label" for="vp-down">{{ __('الدفعة الأولى') }} <span class="tabular-nums" id="vp-downP"></span></label><input id="vp-down" type="range" min="0" max="50" step="5" value="{{ (int) $fin['down'] }}" class="w-full accent-current"></div>
                        @if ($fin['balloon'] > 0)
                            <div><label class="label" for="vp-bal">{{ __('الدفعة الأخيرة') }} <span class="tabular-nums" id="vp-balP"></span></label><input id="vp-bal" type="range" min="0" max="{{ (int) $fin['balloon'] }}" step="5" value="0" class="w-full accent-current"></div>
                        @endif
                        <div class="sm:col-span-2"><span class="label">{{ __('مدة التمويل (بالأشهر)') }}</span>
                            <div class="flex flex-wrap gap-1.5" id="vp-terms">@foreach ($fin['terms'] as $t)<button type="button" data-term="{{ $t }}" class="rounded-lg border border-slate-200 px-3 py-1.5 text-sm tabular-nums dark:border-slate-700">{{ $t }}</button>@endforeach</div></div>
                    </div>
                </section>
                <section class="card hidden" id="vp-maxBox" data-vp-max>
                    <h2 class="font-bold">{{ __('أقصى سعر يناسب راتبك') }}: <span class="tabular-nums" id="vp-max"></span> {{ $cur }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ __('بالدفعة الأولى والمدة المختارتين، وبلا تجاوز نسبة الاستقطاع.') }}</p>
                    <ul class="mt-3 grid gap-2 sm:grid-cols-2" id="vp-fits"></ul>
                </section>
            @endif

            @if ($page === 'order')
                <section class="card space-y-4">
                    <fieldset><legend class="label">{{ __('طريقة الدفع') }}</legend>
                        <div class="grid grid-cols-2 gap-2">@foreach (\App\Models\VehicleLead::PAYS as $k => $l)<label class="flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-slate-200 p-3 font-semibold has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900"><input type="radio" name="pay" value="{{ $k }}" class="sr-only" @checked($loop->first)>{{ __($l) }}</label>@endforeach</div>
                    </fieldset>
                    <fieldset><legend class="label">{{ __('الشراء باسم') }}</legend>
                        <div class="grid grid-cols-2 gap-2">@foreach (\App\Models\VehicleLead::BUYERS as $k => $l)<label class="flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-slate-200 p-3 font-semibold has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="buyer" value="{{ $k }}" class="sr-only" @checked($loop->first)>{{ __($l) }}</label>@endforeach</div>
                    </fieldset>
                    <div class="hidden" data-vp-for="company"><label class="label" for="vp-company">{{ __('اسم الشركة') }}</label><input id="vp-company" class="input" maxlength="100" autocomplete="organization"></div>
                    <div>
                        <span class="label">{{ __('السيارات') }}</span>
                        <div class="space-y-2" id="vp-items">
                            <div class="flex gap-2" data-vp-item>
                                <select class="input min-w-0 flex-1" aria-label="{{ __('السيارة') }}" data-item-car><option value="">{{ __('اختر السيارة') }}</option>@foreach ($cars as $c){!! $opt($c) !!}@endforeach</select>
                                <input type="number" min="1" max="{{ \App\Models\VehicleLead::MAX_QTY }}" value="1" class="input !w-20 text-center tabular-nums" aria-label="{{ __('العدد') }}" data-item-qty>
                            </div>
                        </div>
                        <button type="button" class="btn btn-ghost mt-2 hidden" id="vp-addItem" data-vp-for="company">+ {{ __('سيارة أخرى') }}</button>
                        <p class="mt-1 text-xs text-slate-500">{{ __('لا تجد سيارتك؟ اكتبها في الملاحظة ونوفرها لك من الوكيل.') }}</p>
                    </div>
                    <div class="grid hidden gap-3 sm:grid-cols-2" data-vp-for="finance">
                        <div><label class="label" for="vp-salary">{{ __('الراتب الشهري') }}</label><input id="vp-salary" type="number" min="0" step="100" inputmode="numeric" class="input"></div>
                        <div><label class="label" for="vp-employer">{{ __('جهة العمل') }}</label><input id="vp-employer" class="input" maxlength="80"></div>
                    </div>
                </section>
            @endif

            @if ($page === 'test-drive')
                <section class="card grid gap-3 sm:grid-cols-2">
                    <div class="sm:col-span-2"><label class="label" for="vp-car">{{ __('السيارة') }}</label><select id="vp-car" class="input" required><option value="">{{ __('اختر السيارة') }}</option>@foreach ($cars as $c){!! $opt($c) !!}@endforeach</select></div>
                </section>
            @endif

            @if ($page === 'service')
                <section class="card grid gap-3 sm:grid-cols-2">
                    <div><label class="label" for="vp-make">{{ __('الماركة') }}</label><input id="vp-make" class="input" maxlength="40" required placeholder="{{ __('مثال: تويوتا') }}"></div>
                    <div><label class="label" for="vp-model">{{ __('الموديل') }}</label><input id="vp-model" class="input" maxlength="60" required placeholder="{{ __('مثال: كامري') }}"></div>
                    <div><label class="label" for="vp-year">{{ __('سنة الصنع') }}</label><select id="vp-year" class="input" required><option value="">{{ __('اختر') }}</option>@for ($y = $today->year + 1; $y >= 1990; $y--)<option>{{ $y }}</option>@endfor</select></div>
                    <div><label class="label" for="vp-mileage">{{ __('قراءة العداد (كم)') }}</label><input id="vp-mileage" type="number" min="0" step="1000" inputmode="numeric" class="input"></div>
                    <div class="sm:col-span-2"><label class="label" for="vp-plate">{{ __('رقم اللوحة') }}</label><input id="vp-plate" class="input" maxlength="20" placeholder="{{ __('مثال: أ ب ج 1234') }}"></div>
                </section>
            @endif

            @if (in_array($page, ['test-drive', 'service'], true))
                <section class="card grid gap-3 sm:grid-cols-3">
                    @if ($branches)
                        <div><label class="label" for="vp-branch">{{ __('الفرع') }}</label><select id="vp-branch" class="input" @if (count($branches) > 1) required @endif>@if (count($branches) > 1)<option value="">{{ __('اختر الفرع') }}</option>@endif @foreach ($branches as $b)<option value="{{ $b['id'] }}">{{ $b['name'] }}</option>@endforeach</select></div>
                    @endif
                    <div><label class="label" for="vp-day">{{ __('اليوم المفضل') }}</label><input id="vp-day" type="date" class="input" min="{{ $today->toDateString() }}" max="{{ $today->copy()->addMonths(2)->toDateString() }}" required></div>
                    <div><label class="label" for="vp-time">{{ __('الوقت') }}</label><select id="vp-time" class="input"><option value="">{{ __('أي وقت') }}</option>@foreach (\App\Models\VehicleLead::TIMES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
                </section>
            @endif

            <section class="card space-y-3" data-vp-contact>
                <h2 class="font-bold">{{ __('بيانات التواصل') }}</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="label" for="vp-name">{{ __('الاسم') }}</label><input id="vp-name" class="input" maxlength="80" autocomplete="name" required></div>
                    <div><label class="label" for="vp-phone">{{ __('الجوال') }}</label><input id="vp-phone" class="input" dir="ltr" inputmode="tel" maxlength="14" placeholder="05xxxxxxxx" autocomplete="tel" required></div>
                    @if ($page !== 'finance')
                        <div><label class="label" for="vp-city">{{ __('المدينة') }}</label><input id="vp-city" class="input" maxlength="60" autocomplete="address-level2"></div>
                        <div><label class="label" for="vp-source">{{ __('كيف عرفتنا؟') }}</label><select id="vp-source" class="input"><option value="">{{ __('اختر') }}</option>@foreach (\App\Models\VehicleLead::SOURCES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
                    @else
                        <div class="sm:col-span-2"><label class="label" for="vp-employer">{{ __('جهة العمل') }}</label><input id="vp-employer" class="input" maxlength="80"></div>
                    @endif
                </div>
                <div><label class="label" for="vp-note">{{ $page === 'service' ? __('ما الذي تريد فحصه أو إصلاحه؟') : __('ملاحظة') }}</label><textarea id="vp-note" class="input" rows="2" maxlength="500"></textarea></div>
            </section>
        </div>

        <aside class="lg:sticky lg:top-24 lg:self-start">
            <div class="card space-y-3" data-vp-summary>
                @if ($page === 'finance')
                    <div class="text-sm text-slate-500">{{ __('القسط الشهري التقديري') }}</div>
                    <div class="text-4xl font-bold tabular-nums"><span id="vp-monthly">—</span> <span class="text-base font-medium">{{ $cur }}</span></div>
                    <div class="space-y-1" data-vp-dbr>
                        <div class="flex justify-between text-xs"><span class="text-slate-500">{{ __('نسبة الاستقطاع من راتبك') }}</span><span class="font-semibold tabular-nums" dir="ltr" id="vp-dbrTxt">—</span></div>
                        <div class="h-2 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700"><div class="h-full rounded-full bg-slate-900 transition-all dark:bg-white" id="vp-dbrBar" style="width:0"></div></div>
                        <p class="hidden text-sm font-semibold text-rose-600" id="vp-over" role="status">{{ __('القسط يتجاوز نسبة الاستقطاع المسموحة (:n%).', ['n' => rtrim(rtrim(number_format($fin['dbr'], 1), '0'), '.')]) }}</p>
                    </div>
                    <dl class="grid grid-cols-2 gap-y-1.5 border-t border-slate-200 pt-3 text-sm dark:border-slate-700">
                        <dt class="text-slate-500">{{ __('الدفعة الأولى') }}</dt><dd class="text-end font-semibold tabular-nums" id="vp-downA">—</dd>
                        <dt class="text-slate-500">{{ __('المبلغ الممول') }}</dt><dd class="text-end font-semibold tabular-nums" id="vp-fin">—</dd>
                        @if ($fin['balloon'] > 0)<dt class="text-slate-500">{{ __('الدفعة الأخيرة') }}</dt><dd class="text-end font-semibold tabular-nums" id="vp-balA">—</dd>@endif
                        <dt class="text-slate-500">{{ __('إجمالي الربح') }}</dt><dd class="text-end font-semibold tabular-nums" id="vp-profit">—</dd>
                        <dt class="text-slate-500">{{ __('إجمالي ما تدفعه') }}</dt><dd class="text-end font-semibold tabular-nums" id="vp-total">—</dd>
                    </dl>
                    <button type="button" class="btn btn-ghost w-full" id="vp-showMax">{{ __('اعرض أقصى سعر يناسبني') }}</button>
                    <p class="text-xs text-slate-500">{{ __('تقدير مبدئي غير ملزم بالنسبة الثابتة السنوية، والقسط النهائي حسب موافقة جهة التمويل وسجلك الائتماني.') }}</p>
                @elseif ($page === 'order')
                    <div class="text-sm text-slate-500">{{ __('إجمالي الطلب التقديري') }}</div>
                    <div class="text-3xl font-bold tabular-nums"><span id="vp-sum">0</span> <span class="text-base font-medium">{{ $cur }}</span></div>
                    <p class="text-xs text-slate-500" id="vp-sumNote">{{ __('شامل الضريبة، والسعر النهائي يؤكده فريق المبيعات.') }}</p>
                @else
                    <p class="text-sm text-slate-600 dark:text-slate-300">{{ $page === 'service' ? __('نتواصل معك لتأكيد الموعد حسب الإتاحة في الفرع.') : __('نتواصل معك لتأكيد الموعد، وأحضر رخصة قيادة سارية.') }}</p>
                @endif
                @if ($n = \App\Support\Vehicles::priceNote($est))@if (in_array($page, ['finance', 'order'], true))<p class="rounded-lg bg-slate-50 p-2.5 text-xs leading-6 text-slate-600 dark:bg-slate-800 dark:text-slate-300" dir="auto" data-price-note>{{ $n }}</p>@endif @endif
                <p class="hidden text-sm text-rose-600" id="vp-err" role="alert"></p>
                <button class="btn btn-primary w-full" id="vp-send">{{ ['finance' => __('قدّم طلب التمويل'), 'order' => __('أرسل طلب الشراء'), 'test-drive' => __('احجز تجربة القيادة'), 'service' => __('احجز الموعد')][$page] }}</button>
            </div>
            <div class="card hidden text-center" id="vp-done" role="status">
                <div class="mx-auto grid h-12 w-12 place-items-center rounded-full bg-slate-900 text-2xl text-white dark:bg-white dark:text-slate-900" aria-hidden="true">✓</div>
                <p class="mt-3 font-bold" id="vp-doneMsg"></p>
                <a href="{{ $store->url() }}" class="btn btn-ghost mt-3">{{ __('العودة إلى المعرض') }}</a>
            </div>
        </aside>
    </form>

    <script>
    (() => {
        const PAGE = @json($page), URL_ = @json($leadUrl), FIN = @json($fin), CUR = @json($cur), MAXI = {{ \App\Models\VehicleLead::MAX_ITEMS }};
        const CARS = {{ Illuminate\Support\Js::from($cars->map(fn ($c) => ['id' => $c['id'], 'label' => $c['label'], 'price' => $c['price'], 'url' => \App\Support\StoreDomain::route('store.product', [$store->slug, $c['pid']])])) }};
        const $ = id => document.getElementById(id), fmt = v => Math.round(v).toLocaleString('en');
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
        const val = id => ($(id)?.value || '').trim();
        // الحاسبة: القسط = (المبلغ الممول × (1 + النسبة × السنوات) − الدفعة الأخيرة) ÷ الأشهر، كما في Vehicles::monthly
        let term = FIN ? (FIN.terms.includes(60) ? 60 : FIN.terms[FIN.terms.length - 1]) : 0, est = null;
        function calc() {
            const pv = FIN.providers[+$('vp-prov').value] || FIN.providers[0], minDown = +pv.min_down || 0;
            $('vp-down').min = minDown; if (+$('vp-down').value < minDown) $('vp-down').value = minDown;
            const t = Math.min(term, +pv.max_term || term), price = +$('vp-price').value || 0, dP = +$('vp-down').value, bP = +($('vp-bal')?.value || 0);
            const down = price * dP / 100, financed = price - down, total = financed * (1 + (+pv.rate) / 100 * t / 12), bal = price * bP / 100;
            const monthly = t ? Math.max(0, total - bal) / t : 0, salary = +$('vp-salary').value || 0, obl = +$('vp-obl').value || 0;
            const ratio = salary ? (monthly + obl) / salary * 100 : 0, over = salary > 0 && ratio > FIN.dbr;
            $('vp-downP').textContent = `(${dP}%)`; if ($('vp-balP')) $('vp-balP').textContent = `(${bP}%)`;
            $('vp-monthly').textContent = price ? fmt(monthly) : '—';
            $('vp-downA').textContent = price ? fmt(down) + ' ' + CUR : '—'; $('vp-fin').textContent = price ? fmt(financed) + ' ' + CUR : '—';
            if ($('vp-balA')) $('vp-balA').textContent = price ? fmt(bal) + ' ' + CUR : '—';
            $('vp-profit').textContent = price ? fmt(total - financed) + ' ' + CUR : '—'; $('vp-total').textContent = price ? fmt(down + total) + ' ' + CUR : '—';
            $('vp-dbrTxt').textContent = salary && price ? ratio.toFixed(1) + '% / ' + FIN.dbr + '%' : '—';
            $('vp-dbrBar').style.width = Math.min(100, salary ? ratio / FIN.dbr * 100 : 0) + '%';
            $('vp-dbrBar').classList.toggle('!bg-rose-600', over); $('vp-over').classList.toggle('hidden', !over || !price);
            $('vp-terms').querySelectorAll('[data-term]').forEach(b => { const on = +b.dataset.term === t, off = +b.dataset.term > (+pv.max_term || 999); b.disabled = off; b.classList.toggle('opacity-40', off); ['bg-slate-900', 'text-white', 'dark:bg-white', 'dark:text-slate-900'].forEach(c => b.classList.toggle(c, on)); });
            est = {provider: +$('vp-prov').value, down: dP, balloon: bP, term: t, rate: +pv.rate};
            if (!$('vp-maxBox').classList.contains('hidden')) showMax();
        }
        // أقصى سعر: نفس معادلة Vehicles::maxPrice
        function showMax() {
            const salary = +$('vp-salary').value || 0, room = salary * FIN.dbr / 100 - (+$('vp-obl').value || 0);
            if (!salary) { $('vp-salary').focus(); return; }
            const f = (1 - est.down / 100) * (1 + est.rate / 100 * est.term / 12) - est.balloon / 100, max = room > 0 && f > 0 ? Math.floor(room * est.term / f) : 0;
            $('vp-max').textContent = fmt(max); $('vp-maxBox').classList.remove('hidden');
            const fits = CARS.filter(c => c.price <= max).sort((a, b) => b.price - a.price).slice(0, 6);
            $('vp-fits').innerHTML = fits.length ? fits.map(c => `<li><a href="${esc(c.url)}" class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm hover:border-slate-500 dark:border-slate-700"><span class="truncate">${esc(c.label)}</span><span class="shrink-0 font-semibold tabular-nums">${fmt(c.price)}</span></a></li>`).join('') : `<li class="text-sm text-slate-500">${esc(@json(__('لا توجد سيارة في المعرض بهذا السعر الآن، جرّب دفعة أولى أكبر أو مدة أطول.')))}</li>`;
        }
        if (PAGE === 'finance') {
            $('vp-car').addEventListener('change', () => { const o = $('vp-car').selectedOptions[0]; if (o.dataset.price) $('vp-price').value = Math.round(+o.dataset.price); calc(); });
            $('vp-price').addEventListener('input', () => { $('vp-car').value = ''; calc(); });
            ['vp-salary', 'vp-obl', 'vp-down', 'vp-bal'].forEach(id => $(id)?.addEventListener('input', calc)); $('vp-prov').addEventListener('change', calc);
            $('vp-terms').addEventListener('click', e => { const b = e.target.closest('[data-term]'); if (b && !b.disabled) { term = +b.dataset.term; calc(); } });
            $('vp-showMax').addEventListener('click', showMax);
            // بطاقات العروض: تختار الجهة في الحاسبة وتنقل إليها، والبطاقة المختارة تتبع القائمة
            const offers = document.querySelectorAll('[data-offer]'), mark = () => offers.forEach(b => b.setAttribute('aria-pressed', String(b.dataset.offer === $('vp-prov').value)));
            offers.forEach(b => b.addEventListener('click', () => { $('vp-prov').value = b.dataset.offer; mark(); calc(); document.querySelector('[data-vp-calc]').scrollIntoView({behavior: 'smooth', block: 'start'}); }));
            $('vp-prov').addEventListener('change', mark);
            if ($('vp-car').value) $('vp-price').value = Math.round(+$('vp-car').selectedOptions[0].dataset.price);
            calc();
        }
        // طلب الشراء: الشركة تضيف حتى خمس سيارات بعددها، والتمويل يطلب الراتب
        function orderUi() {
            const company = document.querySelector('[name=buyer]:checked').value === 'company', fin = document.querySelector('[name=pay]:checked').value === 'finance';
            document.querySelectorAll('[data-vp-for=company]').forEach(el => el.classList.toggle('hidden', !company));
            document.querySelectorAll('[data-vp-for=finance]').forEach(el => el.classList.toggle('hidden', !fin));
            const rows = [...document.querySelectorAll('[data-vp-item]')];
            if (!company) rows.slice(1).forEach(r => r.remove());
            $('vp-addItem').disabled = rows.length >= MAXI;
            let sum = 0; document.querySelectorAll('[data-vp-item]').forEach(r => { const o = r.querySelector('[data-item-car]').selectedOptions[0]; sum += (+o?.dataset.price || 0) * (+r.querySelector('[data-item-qty]').value || 0); });
            $('vp-sum').textContent = fmt(sum);
        }
        if (PAGE === 'order') {
            $('vpForm').addEventListener('change', orderUi); $('vpForm').addEventListener('input', e => { if (e.target.matches('[data-item-qty]')) orderUi(); });
            $('vp-addItem').addEventListener('click', () => { const rows = document.querySelectorAll('[data-vp-item]'); if (rows.length >= MAXI) return; const r = rows[0].cloneNode(true); r.querySelector('[data-item-car]').value = ''; r.querySelector('[data-item-qty]').value = 1; $('vp-items').append(r); orderUi(); });
            orderUi();
        }
        $('vpForm').addEventListener('submit', async e => {
            e.preventDefault();
            const err = $('vp-err'), btn = $('vp-send'), fail = m => { err.textContent = m; err.classList.remove('hidden'); };
            err.classList.add('hidden');
            const body = {name: val('vp-name'), phone: val('vp-phone').replace(/\s+/g, ''), note: val('vp-note') || null, city: val('vp-city') || null, source: val('vp-source') || null};
            if (PAGE === 'finance') {
                if (!$('vp-car').value) return fail(@json(__('اختر سيارة من المعرض لتقديم طلب التمويل.')));
                Object.assign(body, {kind: 'finance', product_id: +$('vp-car').value, ...est, salary: val('vp-salary') || null, obligations: val('vp-obl') || null, employer: val('vp-employer') || null});
            } else if (PAGE === 'order') {
                const company = document.querySelector('[name=buyer]:checked').value === 'company';
                const items = [...document.querySelectorAll('[data-vp-item]')].map(r => ({product_id: +r.querySelector('[data-item-car]').value, qty: +r.querySelector('[data-item-qty]').value || 1})).filter(i => i.product_id);
                if (!items.length) return fail(@json(__('اختر سيارة من المعرض.')));
                if (company && !val('vp-company')) return fail(@json(__('اكتب اسم الشركة.')));
                Object.assign(body, {kind: 'purchase', pay: document.querySelector('[name=pay]:checked').value, buyer: company ? 'company' : 'person', company: val('vp-company') || null, items, salary: val('vp-salary') || null, employer: val('vp-employer') || null});
            } else {
                if (PAGE === 'test-drive' && !$('vp-car').value) return fail(@json(__('اختر السيارة.')));
                if ($('vp-branch')?.required && !$('vp-branch').value) return fail(@json(__('اختر الفرع.')));
                if (!val('vp-day')) return fail(@json(__('اختر اليوم المفضل.')));
                Object.assign(body, {kind: PAGE === 'service' ? 'service' : 'test_drive', branch_id: +val('vp-branch') || null, preferred_on: val('vp-day'), preferred_time: val('vp-time') || null});
                if (PAGE === 'test-drive') body.product_id = +$('vp-car').value;
                else Object.assign(body, {make: val('vp-make'), model: val('vp-model'), year: +val('vp-year') || null, plate: val('vp-plate') || null, mileage: +val('vp-mileage') || null});
                if (PAGE === 'service' && (!body.make || !body.model || !body.year)) return fail(@json(__('اكتب الماركة والموديل وسنة الصنع.')));
            }
            if (!body.name) return fail(@json(__('اكتب اسمك.')));
            if (!/^(05\d{8}|\+?9665\d{8})$/.test(body.phone)) return fail(@json(__('اكتب رقم جوال سعوديًا (05xxxxxxxx).')));
            btn.disabled = true;
            try {
                const r = await fetch(URL_, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}, body: JSON.stringify(body)});
                const j = await r.json().catch(() => ({}));
                if (!r.ok) return fail(j.errors ? Object.values(j.errors).flat()[0] : (j.message || @json(__('تعذّر الإرسال، حاول مرة أخرى.'))));
                document.querySelector('[data-vp-summary]').classList.add('hidden'); $('vp-doneMsg').textContent = j.message; $('vp-done').classList.remove('hidden');
                $('vp-done').scrollIntoView({behavior: 'smooth', block: 'center'});
            } finally { btn.disabled = false; }
        });
    })();
    </script>
@endsection
