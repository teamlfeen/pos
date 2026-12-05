{{-- صفحة الشريك العامة (TAS-2984): الشعار والفئة والوصف، والمزايا السارية، والفروع على الخريطة بالاتجاهات والاتصال، والتواصل --}}
@extends('discount-public.layout', ['est' => $est, 'title' => $partner->displayName().' — '.\App\Services\DiscountCards::title($est), 'map' => $points->isNotEmpty()])
@php $wa = $partner->whatsapp ? preg_replace('/^05/', '9665', preg_replace('/\D/', '', $partner->whatsapp)) : null; @endphp
@section('content')
    <a href="{{ route('discount.directory', $est->public_id) }}" class="inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-900 dark:hover:text-white"><span class="rtl:rotate-180">←</span> {{ __('دليل الشركاء') }}</a>
    <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-start gap-4">
            @include('discount-public._logo', ['partner' => $partner, 'size' => 'size-20'])
            <div class="min-w-0 flex-1">
                <h1 class="text-xl font-bold">{{ $partner->displayName() }}</h1>
                <div class="mt-0.5 text-sm text-slate-500">{{ collect([$partner->category?->parent?->displayName(), $partner->category?->displayName()])->filter()->implode(' · ') }}</div>
                @if ($partner->headline)<span class="mt-2 inline-block rounded-full bg-slate-900 px-3 py-1 text-sm font-bold text-white dark:bg-white dark:text-slate-900" dir="auto">{{ $partner->headline }}</span>@endif
            </div>
        </div>
        @if ($d = $partner->displayDescription())<p class="mt-4 whitespace-pre-line text-sm leading-7 text-slate-600 dark:text-slate-300">{{ $d }}</p>@endif
        <div class="mt-4 flex flex-wrap gap-2">
            @if ($partner->phone)<a href="tel:{{ $partner->phone }}" class="btn btn-ghost"><span dir="ltr">{{ $partner->phone }}</span></a>@endif
            @if ($wa)<a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" class="btn btn-ghost">{{ __('واتساب') }}</a>@endif
            @if ($partner->website)<a href="{{ $partner->website }}" target="_blank" rel="noopener nofollow" class="btn btn-ghost">{{ __('الموقع الإلكتروني') }}</a>@endif
            @if ($partner->instagram)<a href="https://instagram.com/{{ $partner->instagram }}" target="_blank" rel="noopener nofollow" class="btn btn-ghost" dir="ltr">@{{ $partner->instagram }}</a>@endif
        </div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="mb-3 font-bold">{{ __('المزايا لحاملي البطاقة') }}</h2>
        <div class="space-y-4">
            @forelse ($partner->benefits as $b)
                @include('discount-public._benefit', ['b' => $b, 'cur' => $cur, 'plans' => $plans])
            @empty
                <p class="text-sm text-slate-500">{{ __('لا مزايا سارية الآن.') }}</p>
            @endforelse
        </div>
        <p class="mt-4 rounded-xl bg-slate-50 p-3 text-xs text-slate-500 dark:bg-slate-800/60">{{ __('اعرض بطاقتك الرقمية (رمز QR) أو رقمها عند الدفع، ليتحقق منها الشريك ويطبق الخصم.') }}</p>
    </section>

    @if ($partner->branches->isNotEmpty())
        <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-3 font-bold">{{ $partner->branches->count() === 1 ? __('الفرع') : __('الفروع') }}</h2>
            @if ($points->isNotEmpty())
                <div class="isolate mb-3 h-56 overflow-hidden rounded-xl border border-slate-200 bg-slate-100 dark:border-slate-700 dark:bg-slate-800" data-dmap='@json($points)'></div>
            @endif
            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                @foreach ($partner->branches as $br)
                    <div class="flex flex-wrap items-center gap-3 py-3">
                        <div class="min-w-0 flex-1">
                            <div class="font-semibold">{{ $br->name }}</div>
                            <div class="text-xs text-slate-500">{{ collect([$br->city, $br->district, $br->address])->filter()->implode('، ') }}</div>
                            @if ($br->hours)<div class="text-xs text-slate-500">{{ $br->hours }}</div>@endif
                        </div>
                        <div class="flex gap-1.5">
                            @if ($br->phone)<a href="tel:{{ $br->phone }}" class="btn btn-ghost !py-1.5">{{ __('اتصال') }}</a>@endif
                            @if ($u = $br->directionsUrl())<a href="{{ $u }}" target="_blank" rel="noopener" class="btn btn-ghost !py-1.5">{{ __('الاتجاهات') }}</a>@endif
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
@endsection
