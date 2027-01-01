{{-- بطاقة حية في لوحة المتجر الإلكتروني (TAS-3769، ولوحة المتجر منذ TAS-4285): الزيارات في آخر ساعة، وأحدث الطلبات، والسلات المتروكة لمتجر ‎?store=‎. زر التحديث يستبدل البطاقة كلها بنسخة جديدة من الخادم --}}
@php
    $liveStore = (string) request('store');
    [$title, $icon, $more] = match ($card) {
        'visits' => [__('الزيارات في آخر ساعة'), 'eye', null],
        'orders' => [__('أحدث الطلبات'), 'bag', route('online-orders.index')],
        'carts' => [__('السلات المتروكة'), 'cart', auth()->user()->can('settings') ? route('online-stores.carts', ['store' => $liveStore]) : null],
    };
    $moreLabel = ['visits' => null, 'orders' => __('كل الطلبات'), 'carts' => __('كل السلات المتروكة')][$card];
@endphp
<section @class(['card !p-0 overflow-hidden', 'xl:col-span-2 xl:row-span-2' => $card === 'orders']) data-live-card="{{ $card }}" aria-labelledby="live-{{ $card }}">
    <div class="flex items-center gap-3 px-5 pt-4 pb-3">
        <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200"><x-icon :name="$icon" /></span>
        <h2 id="live-{{ $card }}" class="min-w-0 flex-1 truncate font-bold">{{ $title }}</h2>
        <button type="button" class="grid size-9 shrink-0 place-items-center rounded-xl text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 disabled:opacity-50 dark:hover:bg-slate-800 dark:hover:text-white" data-live-refresh="{{ route('dashboard.live', ['card' => $card, 'store' => $liveStore]) }}" title="{{ __('تحديث') }}" aria-label="{{ __('تحديث') }}: {{ $title }}">
            <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h5M20 20v-5h-5M5.5 15a7 7 0 0 0 12.4 2.5M18.5 9A7 7 0 0 0 6.1 6.5"/></svg>
        </button>
        @if ($more)
            <a href="{{ $more }}" class="grid size-9 shrink-0 place-items-center rounded-xl border border-slate-200 text-slate-500 transition hover:border-slate-400 hover:text-slate-900 dark:border-slate-700 dark:hover:border-slate-500 dark:hover:text-white" title="{{ $moreLabel }}" aria-label="{{ $moreLabel }}">
                <svg class="size-4 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </a>
        @endif
    </div>

    @if ($card === 'visits')
        <div class="px-5 pb-5" data-live-visits>
            <div class="text-4xl font-bold tabular-nums tracking-tight">{{ number_format($total) }}</div>
            <p class="mt-1 text-xs text-slate-500">{{ $total ? __('تُحسب زيارات الزوار فقط، لا زياراتك أنت ولا روابط المعاينة.') : __('لا زيارات في آخر 60 دقيقة. تُحسب زيارات الزوار فقط، لا زياراتك أنت ولا روابط المعاينة.') }}</p>
        </div>
    @elseif ($card === 'orders')
        @if ($orders->isEmpty())
            <p class="px-5 pb-6 pt-2 text-center text-sm text-slate-500">{{ __('لا طلبات بعد.') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="table w-full text-sm">
                    <thead><tr><th>{{ __('رقم الطلب') }}</th><th>{{ __('السعر') }}</th><th class="hidden sm:table-cell">{{ __('تاريخ الطلب') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                    <tbody>
                        @foreach ($orders as $o)
                            <tr data-live-order>
                                <td>
                                    <a href="{{ route('online-orders.show', $o) }}" class="flex items-center gap-3 hover:underline">
                                        <span class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-100 text-sm font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300" aria-hidden="true">{{ mb_substr(trim((string) $o->customer_name) ?: '؟', 0, 1) }}</span>
                                        <span class="min-w-0"><span class="block truncate font-medium">{{ $o->customer_name ?: __('عميل') }}</span><span class="block whitespace-nowrap text-xs text-slate-500" dir="ltr">#{{ $o->number }}</span><span class="block text-xs text-slate-500 sm:hidden">{{ $o->created_at?->diffForHumans() }}</span></span>
                                    </a>
                                </td>
                                <td class="whitespace-nowrap tabular-nums"><bdi dir="ltr">{{ number_format((float) $o->total, 2) }}</bdi> <x-sar class="text-[0.8em] opacity-60" /></td>
                                <td class="hidden whitespace-nowrap text-slate-500 sm:table-cell" title="{{ $o->created_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}">{{ $o->created_at?->diffForHumans() }}</td>
                                <td class="whitespace-nowrap"><span class="{{ \App\Models\OnlineOrder::TONES[$o->status] ?? 'badge' }}">{{ $o->statusLabel() }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @else
        @if (! $on)
            <p class="px-5 pb-6 pt-2 text-sm text-slate-500">{{ __('استرجاع السلات المتروكة غير مفعّل في متاجرك. فعّل الإضافة لترى السلات وترسل التذكير.') }}</p>
        @elseif ($carts->isEmpty())
            <p class="px-5 pb-6 pt-2 text-center text-sm text-slate-500">{{ __('لا سلات متروكة الآن.') }}</p>
        @else
            <p class="px-5 pb-3 text-xs text-slate-500" data-live-carts-summary>{{ __('قيمة السلات المفتوحة') }}: <bdi dir="ltr" class="font-semibold text-slate-900 tabular-nums dark:text-white">{{ number_format($open, 2) }}</bdi> <x-sar class="opacity-60" /> · {{ __('عدد السلات: :n', ['n' => number_format($count)]) }}</p>
            <ul class="divide-y divide-slate-100 border-t border-slate-100 dark:divide-slate-800 dark:border-slate-800">
                @foreach ($carts as $c)
                    <li class="flex items-center gap-3 px-5 py-3" data-live-cart>
                        <span class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-100 text-sm font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300" aria-hidden="true">{{ mb_substr(trim((string) $c->party?->name) ?: '؟', 0, 1) }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium">{{ $c->party?->name ?: __('عميل') }}</span>
                            <span class="block text-xs text-slate-500">{{ __('الأصناف: :n', ['n' => rtrim(rtrim(number_format((float) $c->item_count, 3), '0'), '.')]) }} · {{ $c->last_activity_at?->diffForHumans() }}</span>
                        </span>
                        <span class="whitespace-nowrap text-sm font-semibold tabular-nums"><bdi dir="ltr">{{ number_format((float) $c->total, 2) }}</bdi> <x-sar class="text-[0.8em] opacity-60" /></span>
                    </li>
                @endforeach
            </ul>
            @if ($count > $carts->count())<p class="border-t border-slate-100 px-5 py-2 text-xs text-slate-500 dark:border-slate-800">{{ __('سلات أخرى: :n', ['n' => $count - $carts->count()]) }}</p>@endif
        @endif
    @endif
</section>
