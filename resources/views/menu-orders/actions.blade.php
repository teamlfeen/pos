{{-- أزرار إجراء الطلب في صفه وفي نافذته (TAS-3943): طلب المنيو بانتظار القبول ($r)، أو الطلب المقبول ($o) --}}
@php
    $f ??= fn ($v) => number_format((float) $v, 2);
    $pos ??= \App\Platform\PosControls::sellsPos(auth()->user()->establishment);
@endphp
@isset($r)
<form method="POST" action="{{ route('menu-orders.requests', [$r, 'accept']) }}" class="inline">@csrf<button class="btn btn-primary !py-1 text-sm">{{ __('قبول') }}</button></form>
<button type="button" class="btn btn-ghost !py-1 text-sm text-rose-600" onclick="openForm('menu-reject', {}, @js(route('menu-orders.requests', [$r, 'reject'])), 'POST')" data-menu-reject>{{ __('رفض') }}</button>
@else
@if ($o->status === 'open')
    @if ($o->awaitsDelivery())
        <form method="POST" action="{{ route('menu-orders.action', [$o, 'deliver']) }}" class="inline">@csrf<button class="btn btn-primary !py-1 text-sm">{{ __('تسليم') }}</button></form>
    @elseif ($b && ! $b->hasChannel('shop'))
        <button type="button" class="btn btn-primary !py-1 text-sm" onclick="openForm('menu-collect', {}, @js(route('menu-orders.action', [$o, 'complete'])), 'POST')" data-menu-collect>{{ __('تحصيل') }} · {{ $f($o->total) }}</button>
    @elseif ($pos)
        <a href="{{ route('pos') }}" class="btn btn-ghost !py-1 text-sm">{{ __('التحصيل في نقطة البيع') }}</a>
    @endif
    <button type="button" class="btn btn-ghost !py-1 text-sm text-rose-600" onclick="openForm('menu-cancel', {}, @js(route('menu-orders.action', [$o, 'cancel'])), 'POST')" data-menu-cancel>{{ __('إلغاء') }}</button>
@elseif ($st === 'rejected' && $o->invoice && auth()->user()->can('return'))
    {{-- رفضه المطبخ وهو مدفوع: يُرد المبلغ بمرتجع كامل من فاتورته (TAS-3929) --}}
    <a href="{{ route('invoices.show', [$o->invoice, 'return' => 1, 'all' => 1]) }}" class="btn btn-primary !py-1 text-sm" data-menu-return>{{ __('إصدار المرتجع') }}</a>
@elseif (in_array($st, ['paid', 'partial'], true) && $o->invoice && auth()->user()->can('return'))
    {{-- استرجاع صنف أو بعض الأصناف أو كلها بإشعار دائن، كمرتجع نقطة البيع (TAS-3928) --}}
    <a href="{{ route('invoices.show', [$o->invoice, 'return' => 1]) }}" class="btn btn-ghost !py-1 text-sm" data-menu-return>{{ __('مرتجع') }}</a>
@endif
<button type="button" class="btn btn-ghost !py-1 text-sm" data-history="{{ route('menu-orders.timeline', $o) }}">{{ __('السجل') }}</button>
{{-- ملصقات الطلب (TAS-3948): ملصق لكل كوب وعلبة على طابعة الملصقات --}}
@if ($o->status !== 'cancelled' && \App\Support\OrderLabels::on($o->establishment_id))
    <a href="{{ route('order-labels.order', $o) }}" target="_blank" class="btn btn-ghost !py-1 text-sm" onclick="if (window.lfeenPrint) { event.preventDefault(); lfeenPrint('label', this.href, {fallback: 'frame'}); }" data-order-labels>{{ __('الملصقات') }}</a>
@endif
@endisset
