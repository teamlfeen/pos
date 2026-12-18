{{-- تبويبات النادي الرياضي (TAS-3615) --}}
@php $u = auth()->user(); @endphp
<nav class="mb-4 flex flex-wrap gap-1.5">
    <a href="{{ route('gym.reception') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('gym.reception')])>{{ __('الاستقبال') }}</a>
    <a href="{{ route('gym.index') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('gym.index', 'gym.show')])>{{ __('المشتركون') }}</a>
    <a href="{{ route('gym.checkins') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('gym.checkins')])>{{ __('سجل الدخول') }}</a>
    @if ($u->can('settings'))<a href="{{ route('gym.plans') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('gym.plans')])>{{ __('الباقات والإعدادات') }}</a>@endif
</nav>
