{{-- ما يرغّب في المنتج (TAS-2842) لصفحة المنتج والعرض السريع: عدد المبيعات وآخر شراء، ونقاط الولاء، وصناديق التقسيط.
     $proof من App\Services\ProductProof، و$price سعر الوحدة المختارة. النقاط والقسط يحدّثهما Proof.update مع الخيار والكمية والإضافات --}}
@php
    $sold = $proof['sold'];
    $last = $proof['last'];
    $money = fn ($v) => number_format((float) $v, 2);
    $points = $proof['loyalty'] ? (int) floor(round($price * $proof['loyalty']['rate'], 4)) : 0;
@endphp
@if ($sold || $last || $proof['loyalty'] || $proof['bnpl'])
<div class="space-y-2.5" data-proof @if ($proof['loyalty']) data-rate="{{ $proof['loyalty']['rate'] }}" @endif data-parts="{{ $proof['parts'] }}">
    @if ($sold || $last)
        <div class="flex flex-wrap gap-x-4 gap-y-1.5 text-sm text-slate-600 dark:text-slate-300">
            @if ($sold)
                <span class="inline-flex items-center gap-1.5" data-proof-sold>
                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 7h12l-1 13H7z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>
                    {{ match (true) { $sold === 1 => __('تم شراؤه مرة واحدة'), $sold === 2 => __('تم شراؤه مرتين'), $sold <= 10 => __('تم شراؤه :n مرات', ['n' => $sold]), default => __('تم شراؤه :n مرة', ['n' => number_format($sold)]) } }}
                </span>
            @endif
            @if ($last)
                <span class="inline-flex items-center gap-1.5" data-proof-last>
                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                    <span>{!! $last['name'] ? __('اشترى :name هذا المنتج :ago', ['name' => '<bdi>'.e($last['name']).'</bdi>', 'ago' => e($last['ago'])]) : e(__('اشترى أحد العملاء هذا المنتج :ago', ['ago' => $last['ago']])) !!}</span>
                </span>
            @endif
        </div>
    @endif
    @if ($proof['loyalty'])
        <div class="flex items-center gap-2.5 rounded-xl bg-slate-50 px-3 py-2.5 text-sm ring-1 ring-slate-200 dark:bg-slate-800/60 dark:ring-slate-700 {{ $points > 0 ? '' : 'hidden' }}" data-proof-loyalty>
            <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/></svg>
            <span>{!! __('اكسب :points نقطة ولاء مع هذا الشراء', ['points' => '<b class="tabular-nums" data-proof-points>+'.number_format($points).'</b>']) !!}</span>
        </div>
    @endif
    @php $tmw = in_array('tamara', $proof['bnpl'], true) && isset($store) ? \App\Services\StorePayments::tamaraWidget($store) : null; @endphp
    @php $tbw = in_array('tabby', $proof['bnpl'], true) && isset($store) ? \App\Services\StorePayments::tabbyWidget($store) : null; @endphp
    @foreach ($proof['bnpl'] as $p)
        @if ($p === 'tamara' && $tmw)
            {{-- ودجت تمارا الرسمي بسعر الخيار المختار (TAS-3070) --}}
            <div class="min-h-10" data-proof-bnpl="tamara"><tamara-widget type="tamara-summary" inline-type="2" amount="{{ number_format((float) $price, 2, '.', '') }}"></tamara-widget></div>
            @continue
        @endif
        @if ($p === 'tabby' && $tbw)
            {{-- ودجت تابي الرسمي TabbyPromo بسعر الخيار المختار (TAS-3071) --}}
            <div class="min-h-10" data-proof-bnpl="tabby" data-tabby="promo" data-price="{{ number_format((float) $price, 2, '.', '') }}"></div>
            @continue
        @endif
        <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700" data-proof-bnpl="{{ $p }}">
            {{-- عدد دفعات كل مزوّد كما في الإتمام: تابي 4، وتمارا 3 (BUG-4387) --}}
            @php $parts = \App\Payments\Bnpl::INSTALMENTS[$p] ?? $proof['parts']; @endphp
            <span class="min-w-0">{!! __('قسّمها على :n دفعات بـ :amount بلا فوائد', ['n' => $parts, 'amount' => '<b class="whitespace-nowrap tabular-nums"><span data-proof-part data-parts="'.$parts.'">'.$money($price / $parts).'</span> '.e($cur).'</b>']) !!}</span>
            @include('store.pay-icons', ['only' => [$p]])
        </div>
    @endforeach
</div>
@endif
