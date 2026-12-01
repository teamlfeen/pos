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
        @if (auth()->user()->isOwner())<button type="button" class="btn btn-primary" onclick="openForm('dlg-payout-account', {account_id: @js($account?->id)}, '{{ route('online-stores.wallet.account') }}')">{{ __('حساب الاستلام') }}</button>@endif
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-3" data-wallet-stats>
        <x-stat :label="__('الرصيد المعلّق')" :value="$f($balances['pending'])" money :hint="__('طلبات لم تكتمل، أو في مدة الحجز (:n أيام)', ['n' => $platform['hold_days']])" />
        <x-stat :label="__('المتاح للتسوية')" :value="$f($balances['available'])" money :hint="__('يُحوَّل كل :day', ['day' => $days[(int) $platform['payout_weekday']] ?? ''])" />
        <x-stat :label="__('حُوّل إلى بنكك')" :value="$f($balances['paid'])" money :hint="__('مجموع التسويات المنفّذة')" />
    </div>

    <div class="card mb-4 flex flex-wrap items-center gap-3 text-sm" data-payout-account>
        <svg class="size-5 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M3 10h18M5 10v8m4-8v8m6-8v8m4-8v8M3 21h18M12 3l9 5H3z"/></svg>
        @if ($account)
            <span>{{ __('تُحوَّل التسويات إلى') }} <b>{{ $account->name }}</b> <bdi dir="ltr" class="font-mono text-xs text-slate-500">{{ $account->iban }}</bdi></span>
        @else
            <span class="text-amber-700 dark:text-amber-300">{{ __('لم تحدد حساب استلام التسويات بعد، فلا تُنشأ لك تسوية حتى تحدده.') }}</span>
        @endif
        <span class="ms-auto text-xs text-slate-500">{{ __('الرسوم: البطاقات :p% + :x ر.س للعملية، والتقسيط :b%', ['p' => rtrim(rtrim(number_format((float) $platform['card_fee_percent'], 2), '0'), '.'), 'x' => $f($platform['card_fee_fixed']), 'b' => rtrim(rtrim(number_format((float) $platform['bnpl_fee_percent'], 2), '0'), '.')]) }}</span>
    </div>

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

    @if (auth()->user()->isOwner())
        <x-form-dialog id="dlg-payout-account" :label="__('حساب استلام التسويات')" :action="route('online-stores.wallet.account')">
            <div class="sm:col-span-2"><label class="label" for="po-acc">{{ __('الحساب البنكي') }}</label>
                <select id="po-acc" name="account_id" class="input" required><option value="">{{ __('اختر') }}</option>@foreach ($banks as $b)<option value="{{ $b->id }}">{{ $b->name }}{{ $b->iban ? ' — '.$b->iban : '' }}</option>@endforeach</select>
                <p class="mt-1 text-xs text-slate-500">{{ __('الحسابات البنكية من «الحسابات المالية». تُسجَّل كل تسوية في دفاترك سند تحويل من «محفظة مدفوعات المتجر الإلكتروني» إلى هذا الحساب، والرسوم مصروفًا.') }}</p>
            </div>
        </x-form-dialog>
    @endif
</x-layouts.app>
