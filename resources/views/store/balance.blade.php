{{-- رصيدي ومكافآتي في المتجر (TAS-3369، المرحلة 2): من دفاتر هذا المتجر فقط، ولا يظهر ما لم يفعّله ولا الأصفار --}}
@extends('store.layout')
@section('title', __('رصيدي ومكافآتي').' — '.$store->title())

@php
    $money = fn ($v) => number_format((float) $v, 2);
    $r = fn ($name, $params = []) => \App\Support\StoreDomain::route('store.'.$name, [$store->slug, ...$params]);
    $empty = ! $prepaid && ! $mine['points'] && ! $mine['prepaid'] && ! $mine['cashback'] && ! $mine['balance'] && ! $mine['credit'] && ! $mine['tier'] && ! $mine['stamps'] && ! $mine['rewards'] && ! $goals;
@endphp

@section('content')
    <x-store.account :store="$store" :customer="$customer" active="balance" :title="__('رصيدي ومكافآتي')" :subtitle="__('نقاطك ورصيدك ومكافآتك في هذا المتجر.')" :has-digital="$hasDigital">
    <div class="space-y-5" id="balance">
        @if ($empty)
            <div class="card py-10 text-center" data-empty>
                <div class="text-lg font-bold">{{ __('لا رصيد ولا مكافآت بعد') }}</div>
                <a href="{{ $store->url() }}" class="btn btn-primary mt-5">{{ __('تسوّق الآن') }}</a>
            </div>
        @else
            <section class="card">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <h2 class="font-bold">{{ __('رصيدي') }}</h2>
                    @if ($mine['tier']['name'] ?? null)<span class="rounded-full bg-slate-950 px-3 py-1 text-xs font-semibold text-white dark:bg-white dark:text-slate-950" data-tier>{{ __('مستوى :tier', ['tier' => $mine['tier']['name']]) }}</span>@endif
                </div>
                <dl class="mt-4 grid gap-4 sm:grid-cols-3">
                    @if ($mine['points'])<div data-points><dt class="text-xs text-slate-500">{{ __('النقاط') }}</dt><dd class="text-2xl font-bold tabular-nums">{{ number_format($mine['points']) }}</dd><dd class="text-xs text-slate-500">{{ __('تساوي') }} {{ $money($mine['points_value']) }} <x-sar /></dd></div>@endif
                    @if ($mine['cashback'])<div data-cashback><dt class="text-xs text-slate-500">{{ __('الكاش باك') }}</dt><dd class="text-2xl font-bold tabular-nums">{{ $money($mine['cashback']) }} <x-sar /></dd><dd class="text-xs text-slate-500">{{ __('يُستعمل في مشترياتك القادمة') }}</dd></div>@endif
                    @if ($mine['prepaid'])<div data-prepaid><dt class="text-xs text-slate-500">{{ __('الرصيد المدفوع مسبقًا') }}</dt><dd class="text-2xl font-bold tabular-nums">{{ $money($mine['prepaid']) }} <x-sar /></dd></div>@endif
                    @if ($mine['balance'])<div><dt class="text-xs text-slate-500">{{ __('بطاقات الرصيد') }}</dt><dd class="text-2xl font-bold tabular-nums">{{ $money($mine['balance']) }} <x-sar /></dd></div>@endif
                    @if ($mine['credit'])<div><dt class="text-xs text-slate-500">{{ __('رصيدك لدى المتجر') }}</dt><dd class="text-2xl font-bold tabular-nums">{{ $money($mine['credit']) }} <x-sar /></dd></div>@endif
                </dl>
                @if ($mine['tier']['next'] ?? null)
                    <p class="mt-4 text-sm text-slate-500" data-next-tier>{{ __('باقي :amount لمستوى :tier', ['amount' => $money($mine['tier']['remaining']).' '.__('ر.س'), 'tier' => $mine['tier']['next']]) }}</p>
                @endif
                <a href="{{ $mine['card_url'] }}" class="btn btn-primary mt-4">{{ __('بطاقتي') }}</a>
            </section>

            @if ($prepaid)
                {{-- شحن الرصيد المدفوع مسبقًا (TAS-3372): بالدفع الإلكتروني المفعّل في المتجر، ويُستعمل هنا وفي الفروع --}}
                @php
                    $chips = array_values(array_filter([50, 100, 200, 500], fn ($v) => $v >= $prepaid['min'] && $v <= $prepaid['max']));
                @endphp
                <section class="card" id="top-up" data-top-up>
                    <h2 class="font-bold">{{ __('شحن الرصيد') }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ __('اشحن رصيدك وادفع به مشترياتك من المتجر الإلكتروني ومن الفروع. الرصيد خاص بهذا المتجر.') }}</p>
                    <form method="POST" action="{{ $r('balance.top-up') }}" class="mt-4 space-y-3">@csrf
                        @if ($chips)
                            <div class="flex flex-wrap gap-2">
                                @foreach ($chips as $v)<button type="button" class="rounded-lg border border-slate-200 px-3 py-1.5 text-sm font-semibold tabular-nums hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" onclick="this.form.amount.value = {{ $v }}">{{ $v }} <x-sar /></button>@endforeach
                            </div>
                        @endif
                        <div class="flex flex-wrap items-end gap-2">
                            <div class="min-w-40 flex-1"><label class="label" for="top-up-amount">{{ __('المبلغ') }}</label><input id="top-up-amount" name="amount" type="number" inputmode="decimal" step="0.01" min="{{ $prepaid['min'] }}" max="{{ $prepaid['max'] }}" value="{{ old('amount') }}" required class="input" dir="ltr"></div>
                            <button class="btn btn-primary">{{ __('متابعة الدفع') }}</button>
                        </div>
                        <p class="text-xs text-slate-500">{{ __('من :min إلى :max', ['min' => $money($prepaid['min']), 'max' => $money($prepaid['max'])]) }} <x-sar /></p>
                        @error('amount')<p class="text-sm font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</p>@enderror
                    </form>
                </section>
            @endif

            @if ($mine['rewards'] || $mine['stamps'] || $goals)
                <section class="card" data-rewards>
                    <h2 class="font-bold">{{ __('مكافآتي') }}</h2>
                    <ul class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($mine['rewards'] as $rw)
                            <li class="flex items-center justify-between gap-3 py-3 text-sm">
                                <span class="min-w-0"><b class="block">{{ $rw['label'] }}</b>@if ($rw['expires'])<span class="block text-xs text-slate-500">{{ __('حتى :date', ['date' => $rw['expires']->translatedFormat('j M Y')]) }}</span>@endif</span>
                                @if ($rw['amount'] === null)<span class="shrink-0 text-xs text-slate-500">{{ __('عند الكاشير') }}</span>@elseif ($rw['url'])<a href="{{ $rw['url'] }}" class="shrink-0 font-bold tabular-nums hover:underline">{{ $money($rw['amount']) }} <x-sar /></a>@else<b class="shrink-0 tabular-nums">{{ $money($rw['amount']) }} <x-sar /></b>@endif
                            </li>
                        @endforeach
                        @foreach ($mine['stamps'] as $s)
                            <li class="py-3 text-sm" data-stamps>
                                <b class="block">{{ $s['label'] }}</b><span class="block text-xs text-slate-500">{{ $s['reward'] }}</span>
                                <span class="mt-2 flex flex-wrap gap-1" aria-label="{{ __(':have من :of', ['have' => $s['have'], 'of' => $s['of']]) }}">
                                    @for ($i = 0; $i < $s['of']; $i++)<span class="size-5 rounded-full border border-slate-400 {{ $i < $s['have'] ? 'bg-slate-950 dark:bg-white' : '' }}"></span>@endfor
                                </span>
                            </li>
                        @endforeach
                        @foreach ($goals as $g)
                            <li class="py-3 text-sm" data-goal>
                                <div class="flex items-center justify-between gap-3"><b class="min-w-0">{{ $g['label'] }}</b><span class="shrink-0 text-xs text-slate-500">{{ $g['reward'] }}</span></div>
                                <div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-full bg-slate-950 dark:bg-white" style="width: {{ min(100, $g['pct']) }}%"></div></div>
                                <span class="mt-1 block text-xs text-slate-500">{{ __('باقي :amount', ['amount' => $money($g['remaining']).' '.__('ر.س')]) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @endif

        @if ($moves->isNotEmpty())
            <section class="card" data-moves>
                <h2 class="font-bold">{{ __('آخر حركات النقاط') }}</h2>
                <ul class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($moves as $m)
                        <li class="flex items-center justify-between gap-3 py-2.5 text-sm">
                            <span class="min-w-0"><span class="block truncate">{{ __(\App\Models\LoyaltyTransaction::TYPES[$m->type] ?? $m->type) }}</span><span class="block text-xs text-slate-500">{{ $m->created_at->translatedFormat('j M Y') }}</span></span>
                            <b class="shrink-0 tabular-nums" dir="ltr">{{ $m->points > 0 ? '+' : '' }}{{ number_format($m->points) }}</b>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($invoices->isNotEmpty())
            <section class="card" data-invoices>
                <h2 class="font-bold">{{ __('فواتيري') }}</h2>
                <ul class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($invoices as $inv)
                        <li><a href="{{ \App\Support\StoreDomain::route('invoices.public', $inv->public_token, est: $store->establishment) }}" class="flex items-center justify-between gap-3 py-2.5 text-sm hover:underline">
                            <span class="min-w-0"><span class="block truncate" dir="ltr">{{ $inv->number }}</span><span class="block text-xs text-slate-500">{{ $inv->created_at->translatedFormat('j M Y') }}</span></span>
                            <b class="shrink-0 tabular-nums">{{ $money($inv->total) }} <x-sar /></b>
                        </a></li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="card" data-store-info>
            <h2 class="font-bold">{{ __('المتجر') }}</h2>
            <div class="mt-3 flex flex-wrap gap-2 text-sm">
                <a href="{{ $r('orders') }}" class="rounded-lg border border-slate-200 px-3 py-1.5 font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">{{ __('طلباتي') }}</a>
                @if ($info['branches_url'])<a href="{{ $info['branches_url'] }}" class="rounded-lg border border-slate-200 px-3 py-1.5 font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">{{ __('الفروع') }}</a>@endif
                @foreach ($info['contacts'] as $c)
                    @if ($c['url'])<a href="{{ $c['url'] }}" class="rounded-lg border border-slate-200 px-3 py-1.5 font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" target="_blank" rel="noopener">{{ $c['label'] }}</a>@endif
                @endforeach
                <a href="{{ $r('policies') }}" class="rounded-lg border border-slate-200 px-3 py-1.5 font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">{{ __('الشروط والسياسات') }}</a>
            </div>
        </section>
    </div>
    </x-store.account>
@endsection
