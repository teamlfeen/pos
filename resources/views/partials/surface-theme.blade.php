{{-- مظهر المنشأة في واجهات العميل (TAS-2731): المتجر الإلكتروني والمنيو، بعد @vite ليغلب أنماط النظام. ?nocss=1 يعطله للجلسة --}}
@php $surfaceCss = \App\Support\CustomTheme::off(request()) ? null : \App\Support\CustomTheme::surfaceCss($est ?? null, $surface); @endphp
@if ($surfaceCss)<style id="est-custom-css">{!! $surfaceCss !!}</style>@endif
