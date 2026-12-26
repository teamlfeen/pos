{{-- تبويبات بطاقات الخصم (TAS-2984) --}}
@php $u = auth()->user(); @endphp
<nav class="mb-4 flex flex-wrap gap-1.5">
    <a href="{{ route('discount-cards.index') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('discount-cards.index', 'discount-cards.show')])>{{ __('البطاقات') }}</a>
    @if ($u->can('settings'))
        <a href="{{ route('discount-cards.network.index') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('discount-cards.network.index', 'discount-cards.network.show')])>{{ __('الشركاء') }}</a>
        <a href="{{ route('discount-cards.network.categories') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('discount-cards.network.categories')])>{{ __('الفئات') }}</a>
        <a href="{{ route('discount-cards.network.plans') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('discount-cards.network.plans')])>{{ __('الخطط والإعدادات') }}</a>
    @endif
    @if ($u->can('reports'))<a href="{{ route('discount-cards.report') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('discount-cards.report')])>{{ __('التقرير') }}</a>@endif
</nav>
