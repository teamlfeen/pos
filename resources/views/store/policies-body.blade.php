{{-- أقسام سياسات المتجر: في صفحتها وفي نافذة الشروط عند إتمام الطلب (X-Peek) --}}
    <section class="card" id="returns" data-store-policy="returns">
        <h2 class="mb-2 text-lg font-bold">{{ __('المرتجع والاستبدال') }}</h2>
        <p class="whitespace-pre-line leading-7 text-slate-600 dark:text-slate-300">{{ \App\Support\SalesPolicy::returnsText($est) }}</p>
    </section>
    @foreach (\App\Support\SalesPolicy::STORE_TEXTS as $k => [$label])
        @if ($policy['store'][$k])
            <section class="card" id="{{ $k }}" data-store-policy="{{ $k }}">
                <h2 class="mb-2 text-lg font-bold">{{ __($label) }}</h2>
                <p class="whitespace-pre-line leading-7 text-slate-600 dark:text-slate-300">{{ $policy['store'][$k] }}</p>
            </section>
        @endif
    @endforeach
    {{-- بيانات العميل ومزوّد الخدمة (طلب حسن 03/12) --}}
    <section class="card" id="data" data-store-policy="data">
        <h2 class="mb-2 text-lg font-bold">{{ __('بياناتك ومزوّد الخدمة') }}</h2>
        <p class="leading-7 text-slate-600 dark:text-slate-300">{{ __('يحق للمتجر تزويد طرف ثالث هو مزوّد الخدمة، منصة :brand التي تشغّلها :company، باسمك وجوالك وعنوانك وتفاصيل طلباتك بالقدر اللازم لتنفيذ طلباتك والدفع والتوصيل، وتعالجها المنصة نيابة عن المتجر وفق سياسة الخصوصية.', ['brand' => \App\Support\Brand::name(), 'company' => app()->getLocale() === 'en' ? config('platform.company.legal_en') : config('platform.company.legal')]) }}</p>
    </section>
    <p class="text-sm text-slate-500">{{ __('وتنطبق على استخدام المنصة') }} <a class="underline" href="{{ route('terms', [], false) }}" data-legal-peek>{{ __('الشروط والأحكام') }}</a> {{ __('و') }}<a class="underline" href="{{ route('privacy', [], false) }}" data-legal-peek>{{ __('سياسة الخصوصية') }}</a>.</p>
