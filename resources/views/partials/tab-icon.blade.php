{{-- أيقونة التبويب لصفحات المنشأة (TAS-2922): شعارها مقصوصًا بلا خلفية بنسختين لشريط فاتح وداكن، وإلا أول حرف من علامتها --}}
{{-- ومع $branch صاحب هوية خاصة (TAS-2971): أيقونة شعار الفرع --}}
@if (! empty($branch) && \App\Support\BranchBrand::ownLogo($branch))
    <link rel="icon" type="image/png" href="{{ \App\Support\BranchBrand::tabIconUrl($branch, 'light') }}" media="(prefers-color-scheme: light)">
    <link rel="icon" type="image/png" href="{{ \App\Support\BranchBrand::tabIconUrl($branch, 'dark') }}" media="(prefers-color-scheme: dark)">
    <link rel="apple-touch-icon" href="{{ \App\Support\BranchBrand::logoUrl($branch) }}">
@elseif ($est?->logoUrl())
    <link rel="icon" type="image/png" href="{{ $est->tabIconUrl('light') }}" media="(prefers-color-scheme: light)">
    <link rel="icon" type="image/png" href="{{ $est->tabIconUrl('dark') }}" media="(prefers-color-scheme: dark)">
    <link rel="apple-touch-icon" href="{{ $est->logoUrl() }}">
@elseif ($est)
    <link rel="icon" href="{{ $est->letterIconUrl() }}">
@else
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('brand/apple-touch-icon.png') }}">
@endif
