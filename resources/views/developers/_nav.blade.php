{{-- تبويبات الواجهة البرمجية (TAS-3371) --}}
<nav class="mb-4 flex flex-wrap gap-1.5">
    <a href="{{ route('developers.index') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('developers.index')])>{{ __('المفاتيح') }}</a>
    <a href="{{ route('developers.requests') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('developers.requests')])>{{ __('سجل الطلبات') }}</a>
    <a href="{{ route('developers.apps.index') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('developers.apps.index')])>{{ __('التطبيقات') }}</a>
    <a href="{{ route('developers.webhooks.index') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('developers.webhooks.index')])>{{ __('Webhooks') }}</a>
    <a href="{{ route('developers.deliveries') }}" data-ws="same" @class(['chip', 'chip-on' => request()->routeIs('developers.deliveries')])>{{ __('سجل الإرسال') }}</a>
</nav>
