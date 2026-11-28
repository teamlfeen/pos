@php
    use App\Models\TransferRequest as TRQ;
    use App\Http\Controllers\TransferRequestController as C;
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $tz = config('app.display_timezone');
@endphp
<x-layouts.app :title="__('طلبات تحويل المخزون')">
    <x-slot:actions>
        @can('stock')<a href="{{ route('transfers.index') }}" class="btn btn-ghost">{{ __('التحويلات') }}</a>@endcan
        <a href="{{ route('transfer-requests.create') }}" class="btn btn-primary">+ {{ __('طلب تحويل') }}</a>
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat :label="__('بانتظار الصرف')" :value="$counts['pending'] ?? 0" :tone="$toDispatch ? 'warn' : null" :hint="$toDispatch ? __(':n مطلوبة من فروعك', ['n' => $toDispatch]) : ($urgent ? __(':n عاجل', ['n' => $urgent]) : __('لا يوجد ما تصرفه'))" />
        <x-stat :label="__('في الطريق')" :value="$counts['sent'] ?? 0" :hint="__('تنتظر الاستلام')" />
        <x-stat :label="__('مستلمة')" :value="$counts['received'] ?? 0" />
        <x-stat :label="__('مرفوضة')" :value="$counts['rejected'] ?? 0" />
    </div>

    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800">
            @foreach (C::TABS as $k => $l)
                <a href="{{ route('transfer-requests.index', array_filter(['tab' => $k, 'q' => request('q')])) }}" @class(['whitespace-nowrap rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $tab === $k, 'text-slate-500' => $tab !== $k])>{{ __($l) }} <span class="text-xs tabular-nums text-slate-400">{{ $k === 'all' ? $counts->sum() : ($counts[$k] ?? 0) }}</span></a>
            @endforeach
        </div>
        <form class="flex gap-2"><input type="hidden" name="tab" value="{{ $tab }}"><input name="q" value="{{ request('q') }}" class="input !w-44 !py-1.5 text-sm" placeholder="{{ __('رقم الطلب') }}"></form>
    </div>

    <div class="card overflow-x-auto !p-0">
        <table class="table">
            <thead><tr><th>{{ __('الطلب') }}</th><th>{{ __('من') }}</th><th>{{ __('إلى') }}</th><th>{{ __('الطالب') }}</th><th>{{ __('الأصناف') }}</th><th>{{ __('مطلوب قبل') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
            <tbody>
                @forelse ($requests as $r)
                    @php $outgoing = $myBranches->contains($r->from_branch_id) && auth()->user()->can('stock'); @endphp
                    <tr>
                        <td class="whitespace-nowrap"><a href="{{ route('transfer-requests.show', $r) }}" class="font-medium hover:underline" dir="ltr">{{ $r->number }}</a>
                            @if ($r->priority === 'urgent')<span class="badge badge-bad ms-1">{{ __('عاجل') }}</span>@endif
                            <div class="text-xs tabular-nums text-slate-400">{{ $r->created_at->timezone($tz)->format('Y-m-d H:i') }}{{ $r->source === 'app' ? ' · '.__('من التطبيق') : '' }}</div></td>
                        <td class="text-sm">{{ $r->fromLocation->name }}<div class="text-xs text-slate-400">{{ $r->fromLocation->branch->name }}</div></td>
                        <td class="text-sm">{{ $r->toLocation->name }}<div class="text-xs text-slate-400">{{ $r->toLocation->branch->name }}</div></td>
                        <td class="text-sm">{{ $r->requester->name }}</td>
                        <td class="max-w-72 text-sm">{{ $r->items->take(3)->map(fn ($i) => ($i->product->name ?? '').' × '.$qty($i->sent_quantity ?? $i->quantity))->implode('، ') }}@if ($r->items->count() > 3)<span class="text-slate-400"> +{{ $r->items->count() - 3 }}</span>@endif</td>
                        <td @class(['whitespace-nowrap tabular-nums text-sm', 'font-semibold text-rose-600' => $r->needed_by && $r->needed_by->isPast() && in_array($r->status, ['pending', 'sent'], true)])>{{ $r->needed_by?->toDateString() ?? '—' }}</td>
                        <td class="whitespace-nowrap"><span class="badge {{ TRQ::TONES[$r->status] }}">{{ __(TRQ::STATUSES[$r->status]) }}</span>
                            @if ($r->status === 'pending' && $outgoing)<div class="text-xs font-semibold text-amber-600">{{ __('مطلوب منك صرفه') }}</div>@endif
                            @if ($r->transfer)<div class="text-xs text-slate-500" dir="ltr">{{ $r->transfer->number }}</div>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-10 text-center text-slate-500">{{ $tab !== 'all' ? __('لا توجد طلبات هنا.') : __('لا توجد طلبات.') }} {{ __('اطلب أصنافًا لفرعك من مستودع أو فرع آخر (من هنا أو من التطبيق)، ليصرفها أمين المخزون هناك بتحويل.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $requests->links() }}</div>
</x-layouts.app>
