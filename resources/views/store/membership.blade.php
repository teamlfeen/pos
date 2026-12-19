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
            {{-- غلاف البوابة للزائر (TAS-3619): صورة النادي وعبارته بكلمتها الملونة، والاشتراك ودخول المشتركين وأقرب فرع، وأرقام سريعة.
                 full = بعرض الشاشة، وcard = بطاقة بزوايا --}}
            @php $cover = $look['cover'] ? $r('page-image', [basename($look['cover'])]) : null; $from = collect($showcase)->min('from'); $full = $look['theme']['hero'] === 'full'; @endphp
            <section @class(['relative mb-6 flex items-center overflow-hidden bg-slate-950 text-white',
                '-mt-6 mx-[calc(50%-50vw)] min-h-[34rem] sm:min-h-[40rem]' => $full,
                'gp-card -mx-4 -mt-6 min-h-[26rem] sm:mx-0 sm:mt-0 sm:min-h-[30rem] sm:rounded-3xl' => ! $full]) data-gym-hero>
                @if ($cover)<img src="{{ $cover }}" alt="" class="absolute inset-0 h-full w-full object-cover">@endif
                <span class="absolute inset-0 bg-gradient-to-t from-black/95 via-black/60 to-black/20 sm:bg-gradient-to-l rtl:sm:bg-gradient-to-r sm:from-black/10 sm:via-black/60 sm:to-black/95"></span>
                <span class="gp-glow absolute inset-0 opacity-70"></span>
                {{-- بعرض الصفحة كالشريط العلوي (طلب حسن 19/12)، فيبدأ النص من حافته لا من عمود في الوسط --}}
                <div @class(['relative w-full', 'p-6 sm:p-10' => ! $full, 'px-4 py-10 lg:px-8 2xl:px-12' => $full])>
                    <span class="inline-flex items-center gap-2 rounded-full border border-white/25 bg-white/10 px-3 py-1 text-xs font-semibold backdrop-blur">
                        <span class="size-1.5 rounded-full bg-[var(--gp-a)] dark:bg-white"></span>{{ $store->title() }}
                    </span>
                    <h1 class="mt-4 max-w-2xl text-4xl font-black leading-[1.15] sm:text-6xl [&_.gp-text]:text-[var(--gp-a)]" data-gym-headline>{!! \App\Services\GymMemberships::headlineHtml($look, __('ابدأ رحلتك اليوم')) !!}</h1>
                    <p class="mt-4 max-w-xl text-base leading-7 text-white/80 sm:text-lg">{{ \App\Services\GymMemberships::localized($look, 'subline') ?? __('اشترك في النادي، واحجز مدربك وحصصك، وادخل برمز من جوالك.') }}</p>
                    <div class="mt-7 flex flex-wrap gap-3">
                        @if ($showcase)<a href="#plans" class="gp-bg gp-btn btn !px-7 !py-3 text-base font-bold shadow-lg">{{ __('اشترك الآن') }} <svg class="size-4 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>@endif
                        <a href="{{ $r('login', ['next' => 'membership']) }}" class="gp-btn btn border border-white/40 !px-7 !py-3 text-base font-bold text-white hover:bg-white/10">{{ __('دخول المشتركين') }}</a>
                    </div>
                    @if ($branches->isNotEmpty() && ! in_array('branches', $look['hidden'], true))
                        <a href="#branches" class="mt-6 inline-flex items-center gap-2 text-sm text-white/75 hover:text-white"><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 21s-7-6.1-7-11a7 7 0 0 1 14 0c0 4.9-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>{{ __('ابحث عن أقرب فرع') }}</a>
                    @endif
                </div>
            </section>
            <dl class="gp-card mb-12 grid grid-cols-3 rounded-3xl border border-slate-200 bg-white py-5 text-center shadow-sm [&>*+*]:border-s [&>*+*]:border-slate-200 dark:[&>*+*]:border-slate-700 dark:border-slate-700 dark:bg-slate-900" data-gym-stats>
                @if ($from !== null)<div class="px-2"><dt class="text-xs text-slate-500">{{ __('تبدأ من') }}</dt><dd class="gp-text mt-1 text-2xl font-black tabular-nums">{{ $money($from) }} <x-sar class="text-sm" /></dd></div>@endif
                @if ($branches->count() > 1)<div class="px-2"><dt class="text-xs text-slate-500">{{ __('الفروع') }}</dt><dd class="mt-1 text-2xl font-black tabular-nums">{{ $branches->count() }}</dd></div>
                @else<div class="px-2"><dt class="text-xs text-slate-500">{{ __('الباقات') }}</dt><dd class="mt-1 text-2xl font-black tabular-nums">{{ $plans->count() }}</dd></div>@endif
                @if ($trainers->isNotEmpty())<div class="px-2"><dt class="text-xs text-slate-500">{{ __('المدربون') }}</dt><dd class="mt-1 text-2xl font-black tabular-nums">{{ $trainers->count() }}</dd></div>
                @else<div class="px-2"><dt class="text-xs text-slate-500">{{ __('الفئات') }}</dt><dd class="mt-1 text-2xl font-black tabular-nums">{{ count($showcase) }}</dd></div>@endif
            </dl>
            @include('store.gym-visitor')
        @endif
        @if ($customer)
        @include('store.membership-body')
        @endif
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
