{{-- أيقونات التواصل في المنيو (TAS-3046): $links من MenuDesign::contactLinks، و$class للهامش --}}
<ul class="flex flex-wrap items-center justify-center gap-2 sm:gap-2.5 {{ $class ?? '' }}" aria-label="{{ __('تواصل معنا') }}" data-menu-contact>
    @foreach ($links as $l)
        <li><a href="{{ $l['url'] }}" @unless (str_starts_with($l['url'], 'tel:')) target="_blank" rel="noopener" @endunless class="md-social grid size-10 place-items-center sm:size-11 rounded-full transition" aria-label="{{ $l['label'] }}" title="{{ $l['label'] }}" data-contact="{{ $l['key'] }}">@include('store.social-icon', ['icon' => $l['key'], 'class' => 'size-5'])</a></li>
    @endforeach
</ul>
