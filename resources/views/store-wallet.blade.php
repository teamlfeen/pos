{{-- محفظة مدفوعات المتجر الإلكتروني (TAS-2771): ما دفعه العملاء عبر حساب المنصة، والمعلّق والمتاح، والتسويات إلى بنك المنشأة --}}
@php
    use App\Models\StoreWalletEntry;
    use App\Services\StorePayments;
    $f = fn ($v) => number_format((float) $v, 2);
    $tz = config('app.display_timezone');
    $states = ['pending' => [__('معلّق'), 'badge-warn'], 'available' => [__('متاح'), 'badge-good'], 'settled' => [__('في تسوية'), 'badge']];
@endphp
<x-layouts.app :title="__('محفظة المدفوعات')" :subtitle="__('مدفوعات عملاء المتجر الإلكتروني عبر حساب المنصة. المبلغ يبقى معلّقًا حتى يكتمل الطلب وتمضي مدة الحجز ويصل من مزود الدفع، ثم يُحوَّل المتاح إلى بنكك في دورة التسوية.')">
    <x-slot:actions>
        <a href="{{ route('online-stores.payouts') }}" class="btn btn-ghost" data-payouts-link>{{ __('التسويات') }}</a>
        <a href="{{ route('online-stores.index') }}" class="btn btn-ghost">{{ __('المتجر الإلكتروني') }}</a>
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-3" data-wallet-stats>
        <x-stat :label="__('الرصيد المعلّق')" :value="$balances['pending']" money :hint="__('طلبات لم تكتمل، أو في مدة الحجز (:n أيام)', ['n' => $platform['hold_days']])" />
        <x-stat :label="__('المتاح للتسوية')" :value="$balances['available']" money :hint="__('يُحوَّل في دورة التسوية التي تختارها')" />
        <x-stat :label="__('حُوّل إلى بنكك')" :value="$balances['paid']" money :hint="__('مجموع التسويات المنفّذة')" />
    </div>

    <p class="mb-4 text-xs text-slate-500" data-wallet-fees>{{ __('الرسوم: البطاقات :p% + :x ر.س للعملية، والتقسيط :b%', ['p' => rtrim(rtrim(number_format((float) $platform['card_fee_percent'], 2), '0'), '.'), 'x' => $f($platform['card_fee_fixed']), 'b' => rtrim(rtrim(number_format((float) $platform['bnpl_fee_percent'], 2), '0'), '.')]) }}</p>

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
                            <td class="whitespace-nowrap"><span class="badge {{ $st }}">{{ $sl }}</span>@if ($e->payout) <a class="text-xs underline" href="{{ route('online-stores.wallet.payout', $e->payout) }}">{{ $e->payout->number }}</a>@elseif ($e->state() === 'pending' && $e->available_at)<div class="text-xs text-slate-500">{{ __('متاح في :d', ['d' => $e->available_at->tz($tz)->format('Y-m-d')]) }}</div>@elseif ($e->state() === 'pending')<div class="text-xs text-slate-500" data-waiting="{{ $e->waitingFor() }}">{{ in_array($e->waitingFor(), ['tabby', 'tamara'], true) ? __('حتى يصل المبلغ من :name', ['name' => __(\App\Payments\Bnpl::NAMES[$e->waitingFor()])]) : __('حتى يكتمل الطلب') }}</div>@endif</td>
                        </tr>
                    @empty
                        <x-empty-row cols="5" compact>{{ __('لا توجد حركات بعد. تظهر هنا مدفوعات العملاء بالبطاقات البنكية أو بالتقسيط عبر حساب المنصة.') }}</x-empty-row>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $entries->links() }}</div>

</x-layouts.app>
