{{-- محفظة مدفوعات المتجر الإلكتروني (TAS-2771): ما دفعه العملاء عبر حساب المنصة، والمعلّق والمتاح، والتسويات إلى بنك المنشأة --}}
@php
    use App\Models\StoreWalletEntry;
    use App\Services\StorePayments;
    $f = fn ($v) => number_format((float) $v, 2);
    $tz = config('app.display_timezone');
    $days = [__('الأحد'), __('الاثنين'), __('الثلاثاء'), __('الأربعاء'), __('الخميس'), __('الجمعة'), __('السبت')];
    $states = ['pending' => [__('معلّق'), 'badge-warn'], 'available' => [__('متاح'), 'badge-good'], 'settled' => [__('في تسوية'), 'badge']];
@endphp
<x-layouts.app :title="__('محفظة المدفوعات')" :subtitle="__('مدفوعات عملاء المتجر الإلكتروني عبر حساب المنصة. المبلغ يبقى معلّقًا حتى يكتمل الطلب ثم تمضي مدة الحجز، ثم يُحوَّل المتاح إلى بنكك في دورة التسوية.')">
    <x-slot:actions>
        <a href="{{ route('online-stores.index') }}" class="btn btn-ghost">{{ __('المتجر الإلكتروني') }}</a>
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-3" data-wallet-stats>
        <x-stat :label="__('الرصيد المعلّق')" :value="$f($balances['pending'])" money :hint="__('طلبات لم تكتمل، أو في مدة الحجز (:n أيام)', ['n' => $platform['hold_days']])" />
        <x-stat :label="__('المتاح للتسوية')" :value="$f($balances['available'])" money :hint="__('يُحوَّل كل :day', ['day' => $days[(int) $platform['payout_weekday']] ?? ''])" />
        <x-stat :label="__('حُوّل إلى بنكك')" :value="$f($balances['paid'])" money :hint="__('مجموع التسويات المنفّذة')" />
    </div>

    @include('partials.payout-account')
    <p class="-mt-3 mb-4 text-xs text-slate-500" data-wallet-fees>{{ __('الرسوم: البطاقات :p% + :x ر.س للعملية، والتقسيط :b%', ['p' => rtrim(rtrim(number_format((float) $platform['card_fee_percent'], 2), '0'), '.'), 'x' => $f($platform['card_fee_fixed']), 'b' => rtrim(rtrim(number_format((float) $platform['bnpl_fee_percent'], 2), '0'), '.')]) }}</p>

    <div class="mb-3 flex gap-2" role="tablist">
        <a href="?tab=entries" role="tab" aria-selected="{{ $tab === 'entries' ? 'true' : 'false' }}" @class(['btn !py-1.5 text-sm', 'btn-primary' => $tab === 'entries', 'btn-ghost' => $tab !== 'entries'])>{{ __('الحركات') }}</a>
        <a href="?tab=payouts" role="tab" aria-selected="{{ $tab === 'payouts' ? 'true' : 'false' }}" @class(['btn !py-1.5 text-sm', 'btn-primary' => $tab === 'payouts', 'btn-ghost' => $tab !== 'payouts'])>{{ __('التسويات') }}</a>
    </div>

    @if ($tab === 'entries')
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('الحركة') }}</th><th>{{ __('الطلب') }}</th><th class="text-end">{{ __('المبلغ') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                <tbody>
                    @forelse ($entries as $e)
                        @php [$sl, $st] = $states[$e->state()]; @endphp
                        <tr>
                            <td class="whitespace-nowrap text-sm"><bdi dir="ltr">{{ $e->created_at->tz($tz)->format('Y-m-d H:i') }}</bdi></td>
                            <td class="whitespace-nowrap text-sm"><div class="font-semibold">{{ __(StoreWalletEntry::KINDS[$e->kind] ?? $e->kind) }}</div><div class="text-xs text-slate-500">{{ $e->description }}</div></td>
                            <td class="whitespace-nowrap text-sm">@if ($e->order)<a class="underline" href="{{ route('online-orders.show', $e->order) }}"><bdi dir="ltr">{{ $e->order->number }}</bdi></a>@else — @endif</td>
                            <td class="whitespace-nowrap text-end tabular-nums" dir="ltr"><span @class(['font-semibold', 'text-rose-600 dark:text-rose-400' => $e->amount < 0])>{{ $f($e->amount) }}</span></td>
                            <td class="whitespace-nowrap"><span class="badge {{ $st }}">{{ $sl }}</span>@if ($e->payout) <a class="text-xs underline" href="{{ route('online-stores.wallet.payout', $e->payout) }}">{{ $e->payout->number }}</a>@elseif ($e->state() === 'pending' && $e->available_at)<div class="text-xs text-slate-500">{{ __('متاح في :d', ['d' => $e->available_at->tz($tz)->format('Y-m-d')]) }}</div>@elseif ($e->state() === 'pending')<div class="text-xs text-slate-500">{{ __('حتى يكتمل الطلب') }}</div>@endif</td>
                        </tr>
                    @empty
                        <x-empty-row cols="5" compact>{{ __('لا توجد حركات بعد. تظهر هنا مدفوعات العملاء بالبطاقات البنكية أو بالتقسيط عبر حساب المنصة.') }}</x-empty-row>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $entries->links() }}</div>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('التسوية') }}</th><th>{{ __('الفترة') }}</th><th class="text-end">{{ __('المدفوعات') }}</th><th class="text-end">{{ __('الرسوم') }}</th><th class="text-end">{{ __('الصافي') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($payouts as $p)
                        <tr>
                            <td class="whitespace-nowrap font-semibold"><bdi dir="ltr">{{ $p->number }}</bdi></td>
                            <td class="whitespace-nowrap text-sm"><bdi dir="ltr">{{ $p->period_from?->format('Y-m-d') }} → {{ $p->period_to?->format('Y-m-d') }}</bdi></td>
                            <td class="whitespace-nowrap text-end tabular-nums">{{ $f($p->gross) }}</td>
                            <td class="whitespace-nowrap text-end tabular-nums">{{ $f($p->fees) }}@if ((float) $p->shipping)<div class="text-xs text-slate-500">{{ __('شحن') }} {{ $f($p->shipping) }}</div>@endif</td>
                            <td class="whitespace-nowrap text-end font-bold tabular-nums">{{ $f($p->net) }}</td>
                            <td class="whitespace-nowrap"><span class="badge {{ $p->statusBadge() }}">{{ $p->statusLabel() }}</span>@if ($p->paid_at)<div class="text-xs text-slate-500"><bdi dir="ltr">{{ $p->paid_at->tz($tz)->format('Y-m-d') }}</bdi></div>@endif</td>
                            <td class="whitespace-nowrap text-end text-sm"><a class="underline" href="{{ route('online-stores.wallet.payout', $p) }}">{{ __('الكشف') }}</a></td>
                        </tr>
                    @empty
                        <x-empty-row cols="7" compact>{{ __('لا توجد تسويات بعد.') }}</x-empty-row>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $payouts->links() }}</div>
    @endif

</x-layouts.app>
