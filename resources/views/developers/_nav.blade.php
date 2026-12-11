{{-- تبويبات الواجهة البرمجية (TAS-3371) --}}
<nav class="mb-4 flex flex-wrap gap-1.5">
    <a href="{{ route('developers.index') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('developers.index')])>{{ __('المفاتيح') }}</a>
    <a href="{{ route('developers.requests') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('developers.requests')])>{{ __('سجل الطلبات') }}</a>
</nav>
