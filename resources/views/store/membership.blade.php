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
        <div class="mb-5">
            <h1 class="text-2xl font-bold">{{ $customer ? __('عضويتي') : $store->title() }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $customer ? __('رمز الدخول، والمتبقي من اشتراكك، والتجميد والتمديد.') : __('اشترك في النادي، واحجز مدربك وحصصك، وادخل برمز من جوالك.') }}</p>
        </div>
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
