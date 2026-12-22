{{-- تذييل الصفحات العامة: روابط السياسات وبيانات الجهة المشغّلة --}}
@php
    $en ??= app()->getLocale() === 'en';
    $co = config('platform.company');
    $sfx = $en ? '.en' : '';
@endphp
<footer class="border-t border-slate-200 py-8 text-sm text-slate-500 dark:border-slate-800 dark:text-slate-400">
    <div class="mx-auto max-w-5xl space-y-3 px-4 text-center">
        <nav class="flex flex-wrap justify-center gap-x-4 gap-y-1" aria-label="{{ __('السياسات') }}">
            <a class="font-semibold hover:text-slate-900 hover:underline dark:hover:text-white" href="{{ route($en ? 'help.en.home' : 'help.home') }}">{{ __('مركز المساعدة') }}</a>
            <a class="font-semibold hover:text-slate-900 hover:underline dark:hover:text-white" href="{{ route($en ? 'community.en.home' : 'community.home') }}" data-footer-community>{{ __('مجتمع التجار') }}</a>
            <a class="hover:text-slate-900 hover:underline dark:hover:text-white" href="{{ route('terms'.$sfx) }}" data-peek="{{ route('terms'.$sfx) }}">{{ __('الشروط والأحكام') }}</a>
            <a class="hover:text-slate-900 hover:underline dark:hover:text-white" href="{{ route('terms'.$sfx) }}#refund" data-peek="{{ route('terms'.$sfx) }}#refund">{{ __('سياسة الاسترداد') }}</a>
            <a class="hover:text-slate-900 hover:underline dark:hover:text-white" href="{{ route('privacy'.$sfx) }}" data-peek="{{ route('privacy'.$sfx) }}">{{ __('سياسة الخصوصية') }}</a>
            <a class="hover:text-slate-900 hover:underline dark:hover:text-white" href="{{ route('cookies'.$sfx) }}" data-peek="{{ route('cookies'.$sfx) }}">{{ __('سياسة الكوكيز') }}</a>
            <a class="hover:text-slate-900 hover:underline dark:hover:text-white" href="{{ route('data-request'.$sfx) }}">{{ __('طلب حذف البيانات') }}</a>
            <a class="hover:text-slate-900 hover:underline dark:hover:text-white" href="{{ route($en ? 'complaints.en.create' : 'complaints.create') }}" data-footer-complaints>{{ __('تقديم شكوى') }}</a>
        </nav>
        <div class="flex flex-wrap justify-center gap-x-3 gap-y-1">
            <span>© {{ now()->year }} {{ $co['name'] ?: \App\Support\Brand::name() }}</span>
            @if ($co['cr'])<span>{{ __('السجل التجاري') }} <bdi dir="ltr">{{ $co['cr'] }}</bdi></span>@endif
            @if ($co['vat'])<span>{{ __('الرقم الضريبي') }} <bdi dir="ltr">{{ $co['vat'] }}</bdi></span>@endif
            @if ($co['address'])<span>{{ $co['address'] }}</span>@endif
            @if (config('platform.support_email'))<a class="hover:underline" href="mailto:{{ config('platform.support_email') }}"><bdi dir="ltr">{{ config('platform.support_email') }}</bdi></a>@endif
            @if (config('platform.support_phone'))<a class="hover:underline" href="tel:{{ config('platform.support_phone') }}"><bdi dir="ltr">{{ config('platform.support_phone') }}</bdi></a>@endif
        </div>
    </div>
</footer>
