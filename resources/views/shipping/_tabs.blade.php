{{-- تبويبات قسم «الشحن والتوصيل» (TAS-3723، وجاهزية الشحن الدولي TAS-3759) --}}
<nav class="-mx-1 mb-4 flex gap-1 overflow-x-auto border-b border-slate-200 px-1 dark:border-slate-800" data-shipping-tabs>
    @foreach (['carriers' => [__('شركات الشحن'), 'shipping.index'], 'zones' => [__('مناطق التوصيل'), 'shipping.zones'], 'international' => [__('جاهزية الشحن الدولي'), 'shipping.international']] as $k => [$label, $to])
        <a href="{{ route($to, $k !== 'international' && $store ? ['store' => $store->public_id] : []) }}" @class(['-mb-px shrink-0 whitespace-nowrap border-b-2 px-4 py-2 text-sm font-semibold', 'border-slate-900 dark:border-white' => $tab === $k, 'border-transparent text-slate-500 hover:text-slate-900 dark:hover:text-white' => $tab !== $k])>{{ $label }}</a>
    @endforeach
</nav>
