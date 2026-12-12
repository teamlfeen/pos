{{-- جدول التوصيل لمحل الهدايا والورد (TAS-2934): أيام الأسبوعين القادمين بعدد الطلبات، وطلبات اليوم المختار حسب النافذة --}}
@php use App\Support\Gifting; @endphp
<x-layouts.app :title="__('جدول التوصيل')">
    <x-slot:subtitle>{{ __('طلبات الهدايا والتوصيل حسب يوم التسليم ونافذته، مع طباعة بطاقات الإهداء.') }}</x-slot:subtitle>
    <x-slot:actions>
        @can('settings')<a href="{{ route('gifting.settings') }}" class="btn btn-ghost">{{ __('الإعدادات') }}</a>@endcan
    </x-slot:actions>

    <nav class="mb-4 flex gap-2 overflow-x-auto pb-1" aria-label="{{ __('أيام التسليم') }}" data-gift-days>
        @foreach ($days as $d)
            @php $on = $d['date']->isSameDay($date); @endphp
            <a href="{{ route('gifting.index', ['date' => $d['date']->toDateString()]) }}" @if ($on) aria-current="date" @endif
               @class(['min-w-[5.5rem] shrink-0 rounded-xl border px-3 py-2 text-center text-sm transition', 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' => $on, 'border-slate-200 bg-white hover:border-slate-400 dark:border-slate-700 dark:bg-slate-900' => ! $on])>
                <b class="block">{{ Gifting::dayName($d['date']) }}</b>
                <span class="block text-xs opacity-75">{{ $d['date']->locale(app()->getLocale())->translatedFormat('j M') }}</span>
                <span @class(['mt-1 inline-block min-w-6 rounded-full px-1.5 text-xs font-semibold tabular-nums', 'bg-white/20' => $on, 'bg-slate-100 dark:bg-slate-800' => ! $on && $d['n'], 'opacity-40' => ! $d['n']])>{{ $d['n'] }}</span>
            </a>
        @endforeach
    </nav>

    @if ($groups->isEmpty())
        <div class="card py-12 text-center text-slate-500" data-gift-empty>
            <p class="text-3xl" aria-hidden="true">💐</p>
            <p class="mt-2">{{ __('لا توصيلات في :day.', ['day' => Gifting::dayLabel($date)]) }}</p>
        </div>
    @else
        <div class="space-y-4">
            @foreach ($groups as $window => $orders)
                <section class="card !p-0" data-gift-window="{{ $window }}">
                    <header class="flex items-center justify-between gap-2 border-b border-slate-200 px-4 py-3 dark:border-slate-700">
                        <h2 class="font-bold"><bdi>{{ $window === '—' ? __('بلا نافذة') : Gifting::windowLabel($window) }}</bdi></h2>
                        <span class="badge tabular-nums">{{ __(':n طلب', ['n' => $orders->count()]) }}@if ($settings['capacity']) / {{ $settings['capacity'] }}@endif</span>
                    </header>
                    <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($orders as $o)
                            <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 text-sm" data-gift-order="{{ $o->number }}">
                                <a href="{{ route('online-orders.show', $o) }}" class="font-semibold tabular-nums underline-offset-4 hover:underline">{{ $o->number }}</a>
                                <span class="{{ \App\Models\OnlineOrder::TONES[$o->status] ?? 'badge' }}">{{ __(\App\Models\OnlineOrder::STATUSES[$o->status] ?? $o->status) }}</span>
                                <span class="min-w-0 flex-1">
                                    @if ($o->gift)
                                        🎁 {{ __('إلى') }} <b>{{ $o->gift['name'] }}</b>@if (! empty($o->gift['phone'])) · <bdi dir="ltr">{{ $o->gift['phone'] }}</bdi>@endif
                                        <span class="text-slate-500">— {{ __('من') }} {{ ! empty($o->gift['anonymous']) ? __('مجهول') : ($o->gift['from'] ?? $o->customer_name) }}</span>
                                    @else
                                        {{ $o->customer_name }} · <bdi dir="ltr">{{ $o->customer_phone }}</bdi>
                                    @endif
                                    <span class="block truncate text-xs text-slate-500">{{ $o->fulfilment === 'pickup' ? __('استلام من الفرع') : $o->address }} · {{ __(':n صنف', ['n' => $o->items_count]) }}</span>
                                </span>
                                @if ($o->gift)
                                    <span class="flex items-center gap-2">
                                        @if (! empty($o->gift['photo']))<span class="text-xs text-slate-500" title="{{ __('صورة التسليم') }}">📷 ✓</span>@endif
                                        <a href="{{ route('gifting.card', $o) }}" target="_blank" class="btn btn-ghost btn-sm">🖨 {{ __('البطاقة') }}</a>
                                    </span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
    @endif

    @if ($unscheduled->isNotEmpty())
        <section class="card mt-6" data-gift-unscheduled>
            <h2 class="mb-2 font-bold">{{ __('هدايا بلا موعد') }} <span class="badge tabular-nums">{{ $unscheduled->count() }}</span></h2>
            <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                @foreach ($unscheduled as $o)
                    <li class="flex flex-wrap items-center gap-3 py-2"><a href="{{ route('online-orders.show', $o) }}" class="font-semibold tabular-nums underline-offset-4 hover:underline">{{ $o->number }}</a>
                        <span class="flex-1">🎁 {{ $o->gift['name'] ?? '' }}</span>
                        <a href="{{ route('gifting.card', $o) }}" target="_blank" class="btn btn-ghost btn-sm">🖨 {{ __('البطاقة') }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.app>
