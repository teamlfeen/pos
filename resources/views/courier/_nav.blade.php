{{-- تبويبات شركة الشحن والتوصيل (TAS-3370) --}}
<nav class="mb-4 flex flex-wrap gap-1.5">
    @can('deliver')<a href="{{ route('courier.shipments.index') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('courier.shipments.*')])>{{ __('الشحنات') }}</a>@endcan
    @if (auth()->user()->can('stock') || auth()->user()->can('deliver'))
    <a href="{{ route('courier.scan') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('courier.scan')])>{{ __('المسح في المحطات') }}</a>
    <a href="{{ route('courier.manifests.index') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('courier.manifests.*')])>{{ __('كشوف التحميل') }}</a>
    @endif
    @can('deliver')<a href="{{ route('courier.runs.index') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('courier.runs.*')])>{{ __('جولات المندوبين') }}</a>@endcan
    @can('settings')
    <a href="{{ route('courier.network.index') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('courier.network.*')])>{{ __('الشبكة والخزائن') }}</a>
    <a href="{{ route('courier.types.index') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('courier.types.*')])>{{ __('أنواع الشحن') }}</a>
    <a href="{{ route('courier.merchants.index') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('courier.merchants.*')])>{{ __('التجار') }}</a>
    <a href="{{ route('courier.remittances.index') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('courier.remittances.*')])>{{ __('تسوية التجار') }}</a>
    <a href="{{ route('courier.rates.index') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('courier.rates.*')])>{{ __('قوائم الأسعار') }}</a>
    @endcan
</nav>
