{{-- تبويبات النادي الرياضي (TAS-3615) --}}
@php $u = auth()->user(); @endphp
<nav class="mb-4 flex flex-wrap gap-1.5">
    <a href="{{ route('gym.reception') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('gym.reception')])>{{ __('الاستقبال والدخول') }}</a>
    <a href="{{ route('gym.index') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('gym.index', 'gym.show')])>{{ __('مشتركو النادي') }}</a>
    <a href="{{ route('gym.checkins') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('gym.checkins')])>{{ __('سجل دخول النادي') }}</a>
    @if ($u->can('reports'))<a href="{{ route('gym.reports') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('gym.reports')])>{{ __('تقارير النادي') }}</a>@endif
    @if ($u->can('settings'))<a href="{{ route('gym.plans') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('gym.plans')])>{{ __('الباقات والإعدادات') }}</a>
    <a href="{{ route('gym.portal.design') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('gym.portal.design')])>{{ __('تصميم البوابة') }}</a>@endif
</nav>
