{{-- التسويات (TAS-3012): المتاح والمعلّق، ودورة التسوية التي يختارها التاجر، ورسوم التحويل حسب المبلغ، وحساب الاستلام، وكشف كل تسوية --}}
@php
    use App\Services\StorePayments;
    $f = fn ($v) => number_format((float) $v, 2);
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $tz = config('app.display_timezone');
    $days = [__('الأحد'), __('الاثنين'), __('الثلاثاء'), __('الأربعاء'), __('الخميس'), __('الجمعة'), __('السبت')];
    $hints = [
        'daily' => __('كل يوم'),
        'weekly' => __('كل :day', ['day' => $days[(int) $platform['payout_weekday']] ?? '']),
        'monthly' => __('أول كل شهر'),
        'manual' => __('حين تطلبها أنت'),
    ];
    $vat = filled($platform['vat_number']);
@endphp
<x-layouts.app :title="__('التسويات')" :subtitle="__('تحويل المتاح من مدفوعات متجرك الإلكتروني إلى حسابك البنكي في الدورة التي تختارها، بعد خصم رسوم التحويل.')">
    <x-slot:actions>
        <a href="{{ route('online-stores.wallet') }}" class="btn btn-ghost">{{ __('محفظة المدفوعات الإلكترونية') }}</a>
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-3" data-payout-stats>
        <x-stat :label="__('المتاح للتسوية')" :value="$balances['available']" money :hint="$estimate ? __('رسوم التحويل عليه :fee ر.س', ['fee' => $f($estimate['total'])]) : __('لا يوجد رصيد متاح الآن')" />
        <x-stat :label="__('الرصيد المعلّق')" :value="$balances['pending']" money :hint="__('طلبات لم تكتمل، أو في مدة الحجز (:n أيام)', ['n' => $platform['hold_days']])" />
        <x-stat :label="__('حُوّل إلى بنكك')" :value="$balances['paid']" money :hint="__('مجموع التسويات المنفّذة')" />
    </div>

    <div class="mb-6 grid gap-4 lg:grid-cols-5">
        <form method="POST" action="{{ route('online-stores.payouts.cycle') }}" class="card space-y-3 lg:col-span-3" data-payout-cycle>
            @csrf @method('PUT')
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="font-bold">{{ __('دورة التسوية') }}</h2>
                <p class="text-xs text-slate-500" data-next-run>
                    @if ($pendingPayout){{ __('التسوية :number بانتظار التحويل', ['number' => $pendingPayout->number]) }}
                    @elseif ($next){{ __('التسوية القادمة: :date', ['date' => $next->translatedFormat('l j F')]) }}
                    @else{{ __('لا تُنشأ تسوية إلا بطلبك') }}@endif
                </p>
            </div>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4" role="radiogroup" aria-label="{{ __('دورة التسوية') }}">
                @foreach (StorePayments::CYCLES as $key => $label)
                    <label class="flex cursor-pointer flex-col gap-0.5 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:bg-slate-50 dark:border-slate-800 dark:has-[:checked]:border-slate-100 dark:has-[:checked]:bg-slate-900" data-cycle="{{ $key }}">
                        <span class="flex items-center gap-2 text-sm font-semibold"><input type="radio" name="cycle" value="{{ $key }}" required @checked($cycle === $key) onchange="this.form.requestSubmit()">{{ __($label) }}</span>
                        <span class="text-xs text-slate-500">{{ $hints[$key] }}</span>
                    </label>
                @endforeach
            </div>
            <noscript><button class="btn btn-primary">{{ __('حفظ') }}</button></noscript>
            @if ($cycle === 'manual' || $balances['available'] > 0)
                <div class="flex flex-wrap items-center gap-3 border-t border-slate-200 pt-3 dark:border-slate-800">
                    <button type="submit" form="payout-request" class="btn btn-primary" data-payout-request @disabled($pendingPayout || ! $estimate || $balances['available'] <= $estimate['total'])>{{ __('اطلب التسوية الآن') }}</button>
                    @if ($estimate)
                        <span class="text-sm text-slate-500" data-payout-estimate>{{ __('يُحوَّل إليك :net ر.س بعد رسوم :fee ر.س', ['net' => $f(max(0, $balances['available'] - $estimate['total'])), 'fee' => $f($estimate['total'])]) }}</span>
                    @endif
                </div>
            @endif
        </form>
        <form id="payout-request" method="POST" action="{{ route('online-stores.payouts.request') }}" class="hidden">@csrf</form>

        <section class="card space-y-3 lg:col-span-2" data-transfer-fees>
            <h2 class="font-bold">{{ __('رسوم التحويل') }}</h2>
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('تسوية أقل من :amount ر.س', ['amount' => $n($platform['transfer_fee_threshold'])]) }}</dt><dd class="font-semibold tabular-nums">{{ $f($platform['transfer_fee_small']) }} <x-sar /></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __(':amount ر.س فأكثر', ['amount' => $n($platform['transfer_fee_threshold'])]) }}</dt><dd class="font-semibold tabular-nums">{{ $f($platform['transfer_fee_large']) }} <x-sar /></dd></div>
            </dl>
            <p class="text-xs leading-5 text-slate-500">
                {{ $vat ? __('يُضاف إليها ضريبة القيمة المضافة :rate%.', ['rate' => $n($platform['vat_rate'])]) : __('بلا ضريبة قيمة مضافة.') }}
                {{ __('تُخصم مرة واحدة من كل تسوية، فالدورة الأطول تجمع مبلغًا أكبر برسوم أقل.') }}
            </p>
        </section>
    </div>

    @include('partials.payout-account')

    <h2 class="mb-2 font-bold">{{ __('سجل التسويات') }}</h2>
    <div class="card overflow-x-auto p-0">
        <table class="table" data-payouts>
            <thead><tr><th>{{ __('التسوية') }}</th><th>{{ __('الفترة') }}</th><th class="text-end">{{ __('المدفوعات') }}</th><th class="text-end">{{ __('رسوم الدفع') }}</th><th class="text-end">{{ __('رسوم التحويل') }}</th><th class="text-end">{{ __('الصافي') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($payouts as $p)
                    <tr>
                        <td class="whitespace-nowrap font-semibold"><bdi dir="ltr">{{ $p->number }}</bdi>@if ($p->cycle)<div class="text-xs font-normal text-slate-500">{{ __(StorePayments::CYCLES[$p->cycle] ?? $p->cycle) }}</div>@endif</td>
                        <td class="whitespace-nowrap text-sm"><bdi dir="ltr">{{ $p->period_from?->format('Y-m-d') }} → {{ $p->period_to?->format('Y-m-d') }}</bdi></td>
                        <td class="whitespace-nowrap text-end tabular-nums">{{ $f($p->gross) }}@if ((float) $p->refunds)<div class="text-xs text-slate-500">{{ __('مسترد') }} {{ $f($p->refunds) }}</div>@endif</td>
                        <td class="whitespace-nowrap text-end tabular-nums">{{ $f($p->fees) }}@if ((float) $p->shipping)<div class="text-xs text-slate-500">{{ __('شحن') }} {{ $f($p->shipping) }}</div>@endif</td>
                        <td class="whitespace-nowrap text-end tabular-nums">{{ $f($p->transfer_fee) }}@if ((float) $p->transfer_vat)<div class="text-xs text-slate-500">{{ __('ضريبة') }} {{ $f($p->transfer_vat) }}</div>@endif</td>
                        <td class="whitespace-nowrap text-end font-bold tabular-nums">{{ $f($p->net) }}</td>
                        <td class="whitespace-nowrap"><span class="badge {{ $p->statusBadge() }}">{{ $p->statusLabel() }}</span>@if ($p->paid_at)<div class="text-xs text-slate-500"><bdi dir="ltr">{{ $p->paid_at->tz($tz)->format('Y-m-d') }}</bdi></div>@endif</td>
                        <td class="whitespace-nowrap text-end text-sm"><a class="underline" href="{{ route('online-stores.wallet.payout', $p) }}">{{ __('الكشف') }}</a></td>
                    </tr>
                @empty
                    <x-empty-row cols="8" compact>{{ __('لا توجد تسويات بعد. تُنشأ في موعد دورتك متى كان لديك رصيد متاح وحساب تسوية معتمد.') }}</x-empty-row>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $payouts->links() }}</div>
</x-layouts.app>
