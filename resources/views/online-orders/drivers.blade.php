@php
    $f = fn ($v) => number_format((float) $v, 2);
    $totalCustody = $drivers->sum(fn ($d) => $d['custody']->sum('collected_amount') + $d['payments']->sum('amount'));
@endphp
<x-layouts.app :title="__('عهدة المندوبين')" :subtitle="\App\Platform\PosControls::words(__('نقد طلبات التوصيل وتحصيلات العملاء من التطبيق التي لم تُسلَّم إلى الصندوق بعد، وطلبات المندوبين في الطريق. الاستلام يصدر سند تحويل من حساب العهدة إلى نقدية الصندوق ويُسجَّل في الوردية.'), __('نقد طلبات التوصيل وتحصيلات العملاء من التطبيق الذي لم يُسلَّم بعد، وطلبات المندوبين في الطريق. الاستلام يصدر سند تحويل من حساب العهدة إلى نقدية الفرع.'))">
    <x-slot:actions>
        @can('reports')<a href="{{ route('reports.show', 'driver-deliveries') }}" class="btn btn-ghost">{{ __('أداء المندوبين') }}</a><a href="{{ route('reports.show', 'collector-collections') }}" class="btn btn-ghost">{{ __('تحصيلات المحصّلين') }}</a>@endcan
        <a href="{{ route('online-orders.index', ['tab' => 'out_for_delivery']) }}" class="btn btn-ghost">{{ __('طلبات مع المندوب') }}</a>
    </x-slot:actions>

    @if ($errors->any())<div class="mb-4 rounded-xl bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $errors->first() }}</div>@endif

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <x-stat :label="__('نقد في العهد')" :value="$totalCustody" money :tone="$totalCustody > 0 ? 'warn' : null" />
        <x-stat :label="__('طلبات في الطريق')" :value="$drivers->sum(fn ($d) => $d['out']->count())" />
        <x-stat :label="__('سلّموا اليوم')" :value="$drivers->sum('today')" :hint="__('طلب')" />
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        @forelse ($drivers as $d)
            @php $u = $d['user']; $sum = $d['custody']->sum('collected_amount') + $d['payments']->sum('amount'); @endphp
            <div class="card">
                <div class="flex flex-wrap items-start gap-x-3 gap-y-1">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-slate-100 font-bold dark:bg-slate-800">{{ mb_substr($u->name, 0, 1) }}</div>
                    <div class="min-w-0 flex-1">
                        <div class="font-bold">{{ $u->name }}</div>
                        <div class="text-xs text-slate-500">@if ($u->phone)<a href="tel:{{ $u->phone }}" class="tabular-nums underline" dir="ltr">{{ $u->phone }}</a> · @endif{{ __(':count توصيل اليوم', ['count' => $d['today']]) }}</div>
                    </div>
                    <div class="text-end">
                        <div class="text-xs text-slate-500">{{ __('في عهدته') }}</div>
                        <div @class(['text-xl font-bold tabular-nums', 'text-amber-700 dark:text-amber-300' => $sum > 0])>{{ $f($sum) }}</div>
                        @if ($u->custody_limit !== null)<div @class(['text-xs', 'font-bold text-rose-700 dark:text-rose-300' => $d['balance'] > (float) $u->custody_limit, 'text-slate-500' => $d['balance'] <= (float) $u->custody_limit])>{{ __('الحد') }} {{ $f((float) $u->custody_limit) }}@if ($d['balance'] > (float) $u->custody_limit) — {{ __('متجاوز') }}@endif</div>@endif
                        @if ($d['account'] && abs($d['balance'] - $sum) >= 0.01)<div class="text-xs text-slate-500" title="{{ __('رصيد حساب العهدة في الدفاتر') }}">{{ __('رصيد الحساب') }} {{ $f($d['balance']) }}</div>@endif
                    </div>
                </div>
                @if ($d['cheques']->isNotEmpty())
                    <a href="{{ route('cheques.index', ['dir' => 'in', 'status' => 'pending', 'holder_id' => $u->id]) }}" class="mt-2 flex items-center justify-between gap-2 rounded-lg border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800">
                        <span>{{ $d['cheques']->count() === 1 ? __('معه :count ورقة شيك', ['count' => 1]) : __('معه :count أوراق شيكات', ['count' => $d['cheques']->count()]) }} · <bdi dir="ltr" class="tabular-nums">{{ $f($d['cheques']->sum('amount')) }}</bdi></span>
                        <span class="font-semibold">{{ __('استلام الأوراق') }} ←</span>
                    </a>
                @endif

                @if ($d['out']->isNotEmpty())
                    <div class="mt-3 border-t border-slate-200 pt-2 dark:border-slate-800">
                        <div class="mb-1 text-xs font-semibold text-slate-500">{{ __('في الطريق') }} ({{ $d['out']->count() }})</div>
                        <ul class="space-y-1 text-sm">
                            @foreach ($d['out'] as $o)
                                <li class="flex flex-wrap items-center gap-x-2"><a href="{{ route('online-orders.show', $o) }}" class="font-mono text-xs underline">{{ $o->number }}</a><span class="min-w-0 flex-1 truncate">{{ $o->customer_name }}@if ($o->zone_name) · {{ $o->zone_name }}@endif</span><span class="text-xs text-slate-500">{{ __('خرج') }} {{ $o->out_at?->format('H:i') }}</span><b class="tabular-nums">{{ $f($o->total) }}</b></li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($d['custody']->isNotEmpty() || $d['payments']->isNotEmpty())
                    <form method="POST" action="{{ route('online-orders.drivers.settle', $u) }}" class="mt-3 border-t border-slate-200 pt-2 dark:border-slate-800" data-settle>@csrf
                        <div class="mb-1 text-xs font-semibold text-slate-500">{{ __('نقد حصّله') }} ({{ $d['custody']->count() + $d['payments']->count() }})</div>
                        <ul class="space-y-1 text-sm">
                            @foreach ($d['custody'] as $o)
                                <li><label class="flex flex-wrap items-center gap-x-2"><input type="checkbox" name="orders[]" value="{{ $o->id }}" data-amount="{{ (float) $o->collected_amount }}" checked>
                                    <span class="font-mono text-xs">{{ $o->number }}</span><span class="min-w-0 flex-1 truncate">{{ $o->customer_name }}</span><span class="text-xs text-slate-500">{{ $o->delivered_at?->format('H:i') }}</span><b class="tabular-nums">{{ $f($o->collected_amount) }}</b></label></li>
                            @endforeach
                            @foreach ($d['payments'] as $m)
                                <li><label class="flex flex-wrap items-center gap-x-2"><input type="checkbox" name="payments[]" value="{{ $m->id }}" data-amount="{{ (float) $m->amount }}" checked>
                                    <span class="badge">{{ __('تحصيل') }}</span>@if ($m->party)<a href="{{ route('parties.show', $m->party) }}" class="min-w-0 flex-1 truncate underline">{{ $m->party->name }}</a>@else<span class="flex-1"></span>@endif<span class="text-xs text-slate-500">{{ $m->created_at->timezone(config('app.display_timezone'))->format('m-d H:i') }}</span><b class="tabular-nums">{{ $f($m->amount) }}</b></label></li>
                            @endforeach
                        </ul>
                        @can('manage-cash')
                            <div class="mt-3 flex flex-wrap items-center gap-2">
                                @if ($registers->isEmpty())
                                    <div class="text-sm text-amber-700 dark:text-amber-300">{{ __('افتح وردية على صندوق لاستلام العهدة.') }}</div>
                                @else
                                    <select name="cash_register_id" class="input !w-auto min-w-0 flex-1" required aria-label="{{ \App\Platform\PosControls::words(__('الصندوق'), __('الحساب')) }}">@foreach ($registers as $r)<option value="{{ $r->id }}">{{ $r->is_channel ? ($r->cashAccount?->name ?? __('النقدية')) : $r->name.' · '.$r->branch->name }}</option>@endforeach</select>
                                    <button class="btn btn-primary whitespace-nowrap">{{ __('استلام') }} <span class="tabular-nums" data-total>{{ $f($sum) }}</span></button>
                                @endif
                            </div>
                        @endcan
                    </form>
                @endif

                @if ($d['out']->isEmpty() && $d['custody']->isEmpty() && $d['payments']->isEmpty())
                    <div class="mt-3 border-t border-slate-200 pt-2 text-sm text-slate-500 dark:border-slate-800">{{ __('لا توجد عليه طلبات ولا عهدة.') }}</div>
                @endif
            </div>
        @empty
            <div class="card text-center text-slate-500 lg:col-span-2">{{ __('لا يوجد مندوبون. من «المستخدمين» أعطِ الموظف دور «مندوب توصيل» واربطه بالفرع — بعدها يظهر للتعيين في الطلبات ويستلم توصيلاته في تطبيق الموظفين.') }}</div>
        @endforelse
    </div>

    @if ($settlements->isNotEmpty())
        <div class="card mt-4 overflow-x-auto">
            <h3 class="mb-2 font-bold">{{ __('آخر عمليات الاستلام') }}</h3>
            <table class="table">
                <thead><tr><th>{{ __('السند') }}</th><th>{{ __('المندوب') }}</th><th>{{ __('إلى') }}</th><th class="text-end">{{ __('المبلغ') }}</th><th>{{ __('بواسطة') }}</th><th>{{ __('التاريخ') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($settlements as $t)
                        <tr @class(['opacity-50' => $t->status === 'cancelled'])>
                            <td class="font-mono text-xs">{{ $t->number }}</td>
                            <td>{{ $t->from?->custodian?->name ?? $t->from?->name }}</td>
                            <td>{{ $t->to?->name }}</td>
                            <td class="text-end tabular-nums">{{ $f($t->amount) }}</td>
                            <td>{{ $t->user?->name }}</td>
                            <td class="whitespace-nowrap text-xs tabular-nums">{{ $t->created_at->format('Y-m-d H:i') }}</td>
                            <td><a href="{{ route('account-transfers.voucher', $t) }}" class="underline">{{ __('السند') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <script>
        document.querySelectorAll('[data-settle]').forEach(f => f.addEventListener('change', () => {
            const sum = [...f.querySelectorAll('input[type=checkbox]:checked')].reduce((s, c) => s + +c.dataset.amount, 0);
            const t = f.querySelector('[data-total]'); if (t) t.textContent = sum.toLocaleString('en', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            const b = f.querySelector('button'); if (b) b.disabled = !sum;
        }));
    </script>
</x-layouts.app>
