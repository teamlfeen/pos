{{-- رمز العنوان الوطني (الدبوس فقط، بلا النص) بجوار عنوان العميل: بتدرّج الشعار الرسمي، ولونه الأوسط يفتح في الوضع الداكن (.na-mid في app.css).
     print = أسود أحادي للورق (الإيصال الحراري وA4 والبوليصة)، صورةً بمصدر SVG مضمّن لأن mPDF لا يقبل SVG داخل الصفحة. ونسخة السكربت في partials/na-pin-js. --}}
@props(['print' => false])
@php
    $naPaths = '<path d="M12 20.2 7.1 12.6a5.6 5.6 0 1 1 9.8 0Z" stroke-width="1.9" stroke-linejoin="round"/><path d="M9.2 2.3a8.6 8.6 0 0 1 6.1.4" stroke-width="1.4" stroke-dasharray="2.2 1.1"/><path d="M5.6 4.9A8.4 8.4 0 0 0 4.1 12.4M18.4 4.9a8.4 8.4 0 0 1 1.5 7.5" stroke-width="1.5" stroke-dasharray="2.6 1.2"/><path d="M5.4 15.2 9.6 21.4M18.6 15.2 14.4 21.4" stroke-width="1.4" stroke-dasharray="2.4 1.1"/>';
    $naId = 'na'.\Illuminate\Support\Str::random(8);
@endphp
@if ($print)
<img src="data:image/svg+xml;base64,{{ base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke-linecap="round"><g stroke="#000">'.$naPaths.'</g></svg>') }}" width="12" height="12" style="width:12px;height:12px;vertical-align:middle" alt="{{ __('العنوان الوطني') }}" data-na-pin>
@else
<svg {{ $attributes->merge(['class' => 'na-pin inline-block size-[1.15em] shrink-0 align-[-0.22em]']) }} viewBox="0 0 24 24" fill="none" stroke-linecap="round" role="img" aria-label="{{ __('العنوان الوطني') }}" data-na-pin><defs><linearGradient id="{{ $naId }}" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#16a6c9"/><stop offset=".55" stop-color="#5a4fa8" class="na-mid"/><stop offset="1" stop-color="#e3263b"/></linearGradient></defs><g stroke="url(#{{ $naId }})">{!! $naPaths !!}</g></svg>
@endif
