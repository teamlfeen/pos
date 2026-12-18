{{-- بوابة مشترك النادي (TAS-3615): لكل عضوية رمز دخول QR يتجدد كل 30 ثانية (لا تصلح لقطة الشاشة)، والحالة والمتبقي والزيارات،
     والتجميد في حدود الرصيد، والتجديد أو التمديد بباقات الفئة (تُضاف المدة بعد النهاية) --}}
@extends('store.layout')
@section('title', __('عضويتي').' — '.$store->title())

@php
    $r = fn ($name, $params = []) => \App\Support\StoreDomain::route('store.'.$name, [$store->slug, ...$params]);
    $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $today = \App\Services\GymMemberships::today()->toDateString();
    $mine = $memberships->where('status', 'active')->map(fn ($m) => $m->plan->category)->unique();
@endphp

@section('content')
    @if ($store->gym_portal)
        @if ($customer)
            <div class="mb-5">
                <h1 class="text-2xl font-bold">{{ __('عضويتي') }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ __('رمز الدخول، والمتبقي من اشتراكك، والتجميد والتمديد.') }}</p>
            </div>
        @else
            {{-- غلاف البوابة للزائر (TAS-3619): صورة النادي وعبارته، والاشتراك ودخول المشتركين، وأرقام سريعة --}}
            @php $cover = $look['cover'] ? $r('page-image', [basename($look['cover'])]) : null; $from = collect($showcase)->min('from'); @endphp
            <section class="relative -mx-4 -mt-6 mb-4 flex min-h-[26rem] items-end overflow-hidden bg-slate-950 text-white sm:mx-0 sm:mt-0 sm:min-h-[28rem] sm:rounded-3xl" data-gym-hero>
                @if ($cover)<img src="{{ $cover }}" alt="" class="absolute inset-0 h-full w-full object-cover">@endif
                <span class="absolute inset-0 bg-gradient-to-t from-black/90 via-black/50 to-black/10"></span>
                <div class="relative w-full p-6 sm:p-10">
                    <span class="text-xs font-semibold uppercase tracking-[0.2em] text-white/70">{{ $store->title() }}</span>
                    <h1 class="mt-2 max-w-2xl text-4xl font-black leading-tight sm:text-5xl">{{ \App\Services\GymMemberships::localized($look, 'headline') ?? __('ابدأ رحلتك اليوم') }}</h1>
                    <p class="mt-3 max-w-xl text-base leading-7 text-white/80">{{ \App\Services\GymMemberships::localized($look, 'subline') ?? __('اشترك في النادي، واحجز مدربك وحصصك، وادخل برمز من جوالك.') }}</p>
                    <div class="mt-6 flex flex-wrap gap-3">
                        @if ($showcase)<a href="#plans" class="btn !rounded-full bg-white !px-6 !py-3 text-base font-bold text-slate-900 hover:bg-white/90">{{ __('اشترك الآن') }}</a>@endif
                        <a href="{{ $r('login', ['next' => 'membership']) }}" class="btn !rounded-full border border-white/50 !px-6 !py-3 text-base font-bold text-white hover:bg-white/10">{{ __('دخول المشتركين') }}</a>
                    </div>
                </div>
            </section>
            <dl class="mb-8 grid grid-cols-3 rounded-3xl border border-slate-200 bg-white py-4 text-center [&>*+*]:border-s [&>*+*]:border-slate-200 dark:[&>*+*]:border-slate-700 dark:border-slate-700 dark:bg-slate-900" data-gym-stats>
                @if ($from !== null)<div class="px-2"><dt class="text-xs text-slate-500">{{ __('تبدأ من') }}</dt><dd class="mt-1 text-xl font-extrabold tabular-nums">{{ $money($from) }} <x-sar class="text-sm" /></dd></div>@endif
                <div class="px-2"><dt class="text-xs text-slate-500">{{ __('الباقات') }}</dt><dd class="mt-1 text-xl font-extrabold tabular-nums">{{ $plans->count() }}</dd></div>
                @if ($trainers->isNotEmpty())<div class="px-2"><dt class="text-xs text-slate-500">{{ __('المدربون') }}</dt><dd class="mt-1 text-xl font-extrabold tabular-nums">{{ $trainers->count() }}</dd></div>
                @else<div class="px-2"><dt class="text-xs text-slate-500">{{ __('الفئات') }}</dt><dd class="mt-1 text-xl font-extrabold tabular-nums">{{ count($showcase) }}</dd></div>@endif
            </dl>
        @endif
        @include('store.membership-body')
    @else
        <x-store.account :store="$store" :customer="$customer" active="membership" :title="__('عضويتي')" :subtitle="__('رمز الدخول، والمتبقي من اشتراكك، والتجميد والتمديد.')" :has-digital="false">
        @include('store.membership-body')
        </x-store.account>
    @endif

    <script>
        (() => {
            const boxes = [...document.querySelectorAll('[data-qr]')];
            const load = async (box) => {
                try {
                    const r = await fetch(box.dataset.url, {headers: {Accept: 'application/json'}, cache: 'no-store'});
                    if (!r.ok) return;
                    const d = await r.json();
                    box.innerHTML = d.svg;
                    const bar = box.parentElement.querySelector('[data-qr-bar]');
                    bar.style.transition = 'none'; bar.style.width = (d.expires_in / 30 * 100) + '%';
                    requestAnimationFrame(() => { bar.style.transition = `width ${d.expires_in}s linear`; bar.style.width = '0%'; });
                    clearTimeout(box._t);
                    box._t = setTimeout(() => load(box), d.expires_in * 1000 + 300);
                } catch { setTimeout(() => load(box), 5000); }
            };
            boxes.forEach(load);
            // العودة إلى الصفحة بعد إخفائها (قفل الجوال): رمز جديد فورًا
            document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') boxes.forEach(load); });
        })();
    </script>
@endsection
