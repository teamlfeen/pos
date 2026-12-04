@php
    use App\Models\DeliveryOrder;
    $tz = config('app.display_timezone');
    $cols = ['new' => __('جديد'), 'accepted' => __('قيد التحضير'), 'ready' => __('جاهز للاستلام')];
    $done = $orders->whereNotIn('status', DeliveryOrder::LIVE)->sortByDesc('updated_at');
    $qty = fn ($q) => rtrim(rtrim(number_format((float) $q, 2, '.', ''), '0'), '.');
@endphp
<div class="grid items-start gap-3 lg:grid-cols-3">
    @foreach ($cols as $status => $title)
        @php($list = $orders->where('status', $status))
        <section class="min-w-0 rounded-2xl border border-slate-200 bg-slate-50/60 p-3 dark:border-slate-800 dark:bg-slate-900/40" aria-label="{{ $title }}">
            <h2 class="mb-2 flex items-center justify-between font-bold">{{ $title }} <span class="badge tabular-nums">{{ $list->count() }}</span></h2>
            @forelse ($list as $o)
                <article class="mb-2 rounded-xl border border-slate-200 bg-white p-3 last:mb-0 dark:border-slate-700 dark:bg-slate-900" data-order="{{ $o->public_id }}">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-bold">{{ $o->channel->label() }} <bdi dir="ltr" class="text-slate-500">#{{ $o->display_id }}</bdi></div>
                            <div class="text-xs text-slate-500">{{ $o->created_at->timezone($tz)->format('H:i') }}@if ($o->customer_name) · {{ $o->customer_name }}@endif
                                @if ($o->pickup_at && $status !== 'new') · {{ __('الاستلام :t', ['t' => $o->pickup_at->timezone($tz)->format('H:i')]) }}@endif</div>
                        </div>
                        <div class="shrink-0 text-end font-bold tabular-nums">{{ number_format((float) $o->total, 2) }}
                            @unless ($o->paid)<div class="text-xs font-normal text-amber-700 dark:text-amber-400">{{ __('دفع عند الاستلام') }}</div>@endunless</div>
                    </div>
                    <ul class="mt-2 space-y-0.5 text-sm">
                        @foreach ($o->items as $i)
                            <li @class(['text-rose-700 dark:text-rose-400' => empty($i['product_id'])])>
                                <span class="tabular-nums">{{ $qty($i['quantity']) }}×</span> {{ $i['name'] }}
                                @if (! empty($i['remark']))<span class="block ps-5 text-xs text-slate-500">{{ $i['remark'] }}</span>@endif
                                @if (empty($i['product_id']))
                                    <form method="POST" action="{{ route('restaurant.delivery.link', $o) }}" class="mt-1 flex gap-1.5 ps-5">
                                        @csrf <input type="hidden" name="ref" value="{{ $i['external_id'] }}">
                                        <select name="product_id" class="input !py-1 text-xs" required aria-label="{{ __('صنف المنيو المقابل لـ :name', ['name' => $i['name']]) }}"><option value="">{{ __('اربطه بصنف…') }}</option>@foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
                                        <button class="btn btn-ghost !px-2 !py-1 text-xs">{{ __('ربط') }}</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($o->notes)<p class="mt-2 rounded-lg bg-slate-100 px-2 py-1 text-xs dark:bg-slate-800">{{ $o->notes }}</p>@endif
                    @if ($o->sync_error)<p class="mt-2 text-xs text-amber-700 dark:text-amber-400">{{ __('لم تصل الحالة إلى المنصة') }}: <bdi>{{ $o->sync_error }}</bdi></p>@endif

                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        @if ($status === 'new')
                            <form method="POST" action="{{ route('restaurant.delivery.accept', $o) }}" class="flex items-center gap-1.5">
                                @csrf
                                <select name="minutes" class="input !w-auto !py-1.5 text-sm" aria-label="{{ __('مدة التحضير') }}">
                                    @foreach (array_unique([10, 15, 20, 25, 30, 45, 60, $o->prep_minutes ?: $o->channel->prep_minutes]) as $m)<option value="{{ $m }}" @selected($m === ($o->prep_minutes ?: $o->channel->prep_minutes))>{{ __(':m دقيقة', ['m' => $m]) }}</option>@endforeach
                                </select>
                                <button class="btn btn-primary !py-1.5" @disabled($o->unmapped())>{{ __('قبول') }}</button>
                            </form>
                            <button type="button" class="btn btn-ghost !py-1.5 text-rose-600" onclick='openForm("dlg-reject", {reason: ""}, "{{ route('restaurant.delivery.reject', $o) }}", "POST")'>{{ __('رفض') }}</button>
                        @elseif ($status === 'accepted')
                            <form method="POST" action="{{ route('restaurant.delivery.ready', $o) }}">@csrf<button class="btn btn-primary !py-1.5">{{ __('جاهز') }}</button></form>
                        @endif
                        @if ($status === 'accepted' || $status === 'ready')
                            <form method="POST" action="{{ route('restaurant.delivery.complete', $o) }}" class="flex items-center gap-1.5">
                                @csrf
                                @if ($registers->count() > 1)
                                    <select name="cash_register_id" class="input !w-auto !py-1.5 text-sm" aria-label="{{ __('الصندوق') }}">@foreach ($registers as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select>
                                @else
                                    <input type="hidden" name="cash_register_id" value="{{ $registers->first()?->id }}">
                                @endif
                                <button @class(['btn !py-1.5', 'btn-primary' => $status === 'ready', 'btn-ghost' => $status !== 'ready'])>{{ __('استلمه المندوب') }}</button>
                            </form>
                            @can('approve')<button type="button" class="text-sm text-rose-600 underline-offset-4 hover:underline" onclick='openForm("dlg-cancel", {reason: ""}, "{{ route('restaurant.delivery.cancel', $o) }}", "POST")'>{{ __('إلغاء') }}</button>@endcan
                        @endif
                    </div>
                </article>
            @empty
                <p class="py-6 text-center text-sm text-slate-400">{{ __('لا طلبات') }}</p>
            @endforelse
        </section>
    @endforeach
</div>

@if ($done->isNotEmpty())
    <div class="mt-4">
        <h2 class="mb-2 text-sm font-semibold text-slate-500">{{ __('آخر 30 دقيقة') }}</h2>
        <ul class="flex flex-wrap gap-2 text-sm">
            @foreach ($done as $o)
                <li class="rounded-lg border border-slate-200 px-2.5 py-1 dark:border-slate-700">{{ $o->channel->label() }} <bdi dir="ltr">#{{ $o->display_id }}</bdi> · <span class="{{ DeliveryOrder::TONES[$o->status] }}">{{ __(DeliveryOrder::STATUSES[$o->status]) }}</span>@if ($o->reason) · <span class="text-slate-500">{{ $o->reason }}</span>@endif</li>
            @endforeach
        </ul>
    </div>
@endif
