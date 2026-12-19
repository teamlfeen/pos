{{-- أيقونة من مكتبة المتجر (App\Support\StoreIcons، TAS-2790). icon = المفتاح، وclass للمقاس --}}
<svg class="{{ $class ?? 'h-5 w-5' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="{{ $stroke ?? '1.8' }}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" data-store-icon="{{ $icon }}">{!! \App\Support\StoreIcons::paths($icon) !!}</svg>
