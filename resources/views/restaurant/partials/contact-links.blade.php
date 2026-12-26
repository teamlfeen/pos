{{-- أيقونات التواصل في المنيو (TAS-3046): $links من MenuDesign::contactLinks، و$class للهامش، و$brand لألوان المنصات (TAS-3059) --}}
<ul class="flex flex-wrap items-center justify-center gap-2 sm:gap-2.5 {{ $class ?? '' }}" aria-label="{{ __('تواصل معنا') }}" data-menu-contact>
    @foreach ($links as $l)
        <li><a href="{{ $l['url'] }}" @unless (str_starts_with($l['url'], 'tel:')) target="_blank" rel="noopener" @endunless @if ($brand ?? false) class="block rounded-full transition hover:-translate-y-0.5 hover:opacity-90" @else class="md-social grid size-10 place-items-center sm:size-11 rounded-full transition" @endif aria-label="{{ $l['label'] }}" title="{{ $l['label'] }}" data-contact="{{ $l['key'] }}">@if ($brand ?? false)@include('store.social-badge', ['icon' => $l['key'], 'size' => 'size-10 sm:size-11'])@else @include('store.social-icon', ['icon' => $l['key'], 'class' => 'size-5'])@endif</a></li>
    @endforeach
</ul>
