{{-- ميزة شريك: الشارة (النسبة أو المبلغ أو «عرض») والعنوان والنطاق والسعر قبل الخصم والحدود والشروط. $b و$cur و$plans (اختياري) --}}
@php $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); @endphp
<div class="flex gap-3">
    <span class="grid h-12 min-w-14 shrink-0 place-items-center rounded-xl bg-slate-900 px-2 text-sm font-bold tabular-nums text-white dark:bg-white dark:text-slate-900">{{ $b->badge($cur) }}</span>
    <div class="min-w-0 flex-1">
        <div class="font-semibold">{{ $b->displayTitle() }}</div>
        <div class="mt-0.5 flex flex-wrap gap-x-3 gap-y-0.5 text-xs text-slate-500">
            <span>{{ $b->scope === 'all' ? __('على كل المشتريات') : $b->scope_text }}</span>
            @if ($b->original_price !== null && $b->type !== 'offer')<span>{{ __('السعر') }} <s class="tabular-nums">{{ $money($b->original_price) }}</s> ← <b class="tabular-nums">{{ $money(max(0, (float) $b->original_price - $b->discountOn((float) $b->original_price))) }}</b> {{ $cur }}</span>@endif
            @if ($b->min_spend !== null)<span>{{ __('الحد الأدنى :n :c', ['n' => $money($b->min_spend), 'c' => $cur]) }}</span>@endif
            @if ($b->max_discount !== null)<span>{{ __('بحد أقصى :n :c', ['n' => $money($b->max_discount), 'c' => $cur]) }}</span>@endif
            @if ($b->limit_count)<span>{{ $b->limit_count === 1 ? __('مرة واحدة') : __(':n مرات', ['n' => $b->limit_count]) }} {{ __(\App\Models\DiscountBenefit::PERIODS[$b->limit_period] ?? '') }}</span>@endif
            @if ($b->ends_on)<span>{{ __('حتى :d', ['d' => $b->ends_on->format('Y-m-d')]) }}</span>@endif
            @if (! empty($plans) && $b->plan_ids)<span>{{ __('لخطة: :p', ['p' => collect($b->plan_ids)->map(fn ($id) => $plans[$id]?->displayName())->filter()->implode('، ')]) }}</span>@endif
        </div>
        @if ($b->terms)<p class="mt-1 text-xs text-slate-500">{{ $b->terms }}</p>@endif
    </div>
</div>
