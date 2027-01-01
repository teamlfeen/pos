{{-- سجل إضافات المنشأة (TAS-2882): ما فعّلته ونوعه ومبلغه وبدايته وتجديده أو انتهاؤه وحالته وفواتيره، ثم الحركات.
     $addonSubs و$addonEvents و$addonInvoices (addon_key => آخر دفعة مدفوعة) و$invoiceRoute (اسم مسار الفاتورة) --}}
@php
    $tz = config('app.display_timezone');
    $d = fn ($v) => $v?->timezone($tz)->format('Y-m-d');
@endphp
<div class="card overflow-x-auto p-0" data-addon-ledger>
    <table class="table">
        <thead><tr><th>{{ __('الإضافة') }}</th><th>{{ __('النوع') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('البدء') }}</th><th>{{ __('التجديد أو الانتهاء') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('الفاتورة') }}</th></tr></thead>
        <tbody>
        @forelse ($addonSubs as $a)
            <tr class="whitespace-nowrap" data-addon-row="{{ $a->addon_key }}">
                <td class="font-semibold">{{ __(\App\Support\Addons::name($a->addon_key)) }}</td>
                <td>{{ $a->cycleLabel() }}</td>
                <td>@if ((float) $a->price > 0)<bdi>{{ number_format($a->price, 2) }}</bdi> <x-sar />@else{{ __('مجانًا') }}@endif</td>
                <td><bdi>{{ $d($a->started_at ?? $a->created_at) }}</bdi></td>
                <td>
                    @if ($a->cycle === 'once') {{ __('لا تتجدد — دائمة') }}
                    @elseif ($a->cycle === 'free') —
                    @elseif ($a->cycle === 'trial') {{ __('تنتهي') }} <bdi>{{ $d($a->ends_at) }}</bdi>
                    @else {{ $a->auto_renew ? __('تتجدد') : __('تنتهي') }} <bdi>{{ $d($a->ends_at) }}</bdi>@if ($a->renew_error) <span class="block text-xs text-rose-600 dark:text-rose-400">{{ $a->renew_error }}</span>@endif
                    @endif
                </td>
                <td><span class="badge {{ $a->stateBadge() }}">{{ $a->stateLabel() }}</span></td>
                <td>@if ($inv = $addonInvoices[$a->addon_key] ?? null)<a class="underline" href="{{ route($invoiceRoute, $inv) }}" target="_blank" rel="noopener">{{ __('عرض') }}</a>@else — @endif</td>
            </tr>
        @empty
            <x-empty-row cols="7">{{ __('لم تُفعَّل أي إضافة بعد.') }}</x-empty-row>
        @endforelse
        </tbody>
    </table>
</div>
@if ($addonEvents->isNotEmpty())
    <details class="mt-3" data-addon-events>
        <summary class="cursor-pointer text-sm font-semibold">{{ __('حركات الإضافات') }} <span class="tabular-nums text-slate-500">{{ $addonEvents->count() }}</span></summary>
        <div class="card mt-2 overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('الإضافة') }}</th><th>{{ __('الحركة') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('حتى') }}</th><th>{{ __('ملاحظة') }}</th></tr></thead>
                <tbody>
                @foreach ($addonEvents as $e)
                    <tr class="whitespace-nowrap">
                        <td><bdi>{{ $e->created_at->timezone($tz)->format('Y-m-d H:i') }}</bdi></td>
                        <td>{{ __(\App\Support\Addons::name($e->addon_key)) }}</td>
                        <td><span class="badge {{ $e->badge() }}">{{ $e->label() }}</span>@if ($e->cycle && ! in_array($e->event, ['activated', 'deactivated'], true)) <span class="text-xs text-slate-500">{{ __(\App\Models\AddonSubscription::CYCLES[$e->cycle] ?? $e->cycle) }}</span>@endif</td>
                        <td><bdi>{{ (float) $e->amount > 0 ? number_format($e->amount, 2) : '—' }}</bdi></td>
                        <td><bdi>{{ $d($e->ends_at) ?? '—' }}</bdi></td>
                        <td class="max-w-xs truncate text-xs text-slate-500">{{ $e->user?->name ?? '' }}@if ($e->note) {{ $e->user ? '·' : '' }} {{ $e->note }}@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </details>
@endif
