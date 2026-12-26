{{-- وسوم إثبات ملكية النطاق للمنصات الخارجية (TAS-3281): الاسم والمحتوى فقط ومُهرَّبان --}}
@foreach (\App\Support\DomainOwnership::metaTags($est ?? null) as $dvMeta)
    <meta name="{{ $dvMeta->name }}" content="{{ $dvMeta->content }}">
@endforeach
