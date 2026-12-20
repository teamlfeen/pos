{{-- الاشتراك المباشر من بوابة النادي (TAS-3618): الباقة وطريقة الدفع في صفحة واحدة، بلا سلة ولا إتمام طلب. بعد الدفع تعود إلى «عضويتي» --}}
@extends('store.layout')
@section('title', __('الاشتراك').' — '.$plan->displayName().' — '.$store->title())

@php
    $r = fn ($name, $params = []) => \App\Support\StoreDomain::route('store.'.$name, [$store->slug, ...$params]);
    $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
@endphp

@section('content')
    <div class="mx-auto max-w-xl space-y-5">
        <a href="{{ $r('membership') }}#plans" class="inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-900 dark:hover:text-white">
            <svg class="size-4 ltr:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>{{ __('الباقات') }}
        </a>
        <section class="card" data-join-plan>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-bold">{{ $plan->displayName() }}</h1>
                @if ($plan->category)<span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold dark:bg-slate-800">{{ $plan->displayCategory() }}</span>@endif
            </div>
            @if ($desc = $plan->displayDescription())<p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ $desc }}</p>@endif
            <dl class="mt-4 grid grid-cols-2 gap-4 text-sm sm:grid-cols-3">
                <div><dt class="text-xs text-slate-500">{{ __('المدة') }}</dt><dd class="font-semibold">{{ $plan->periodLabel() }}</dd></div>
                <div><dt class="text-xs text-slate-500">{{ __('الزيارات') }}</dt><dd class="font-semibold">{{ $plan->visitsLabel() }}</dd></div>
                @if ($plan->freeze_days)<div><dt class="text-xs text-slate-500">{{ __('رصيد التجميد') }}</dt><dd class="font-semibold">{{ \App\Models\GymPlan::countLabel($plan->freeze_days, 'day') }}</dd></div>@endif
                @if ($plan->pt_sessions)<div><dt class="text-xs text-slate-500">{{ __('جلسات المدرب') }}</dt><dd class="font-semibold">{{ \App\Models\GymPlan::countLabel($plan->pt_sessions, 'pt') }}</dd></div>@endif
                @if ($age = $plan->ageLabel())<div><dt class="text-xs text-slate-500">{{ __('العمر') }}</dt><dd class="font-semibold">{{ $age }}</dd></div>@endif
            </dl>
            {{-- المرافق المشمولة والخدمات المجانية (TAS-3621) --}}
            @php $fac = $plan->facilityNames($catalog['facilities']); $free = $plan->perkLines($catalog['perks']); @endphp
            <div class="mt-4 grid gap-4 border-t border-slate-200 pt-4 text-sm sm:grid-cols-2 dark:border-slate-700" data-join-details>
                <div><div class="text-xs text-slate-500">{{ __('المرافق المشمولة') }}</div>
                    <div class="mt-1.5 flex flex-wrap gap-1.5">@if ($fac)@foreach ($fac as $f)<span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium dark:bg-slate-800">{{ $f }}</span>@endforeach @else<span class="font-semibold">{{ __('كل مرافق النادي') }}</span>@endif</div></div>
                @if ($free)<div><div class="text-xs text-slate-500">{{ __('مجانًا مع الاشتراك') }}</div>
                    <ul class="mt-1.5 space-y-1">@foreach ($free as $f)<li class="font-medium">{{ $f }}</li>@endforeach</ul></div>@endif
            </div>
            <p class="mt-4 rounded-xl bg-slate-100 px-4 py-3 text-sm dark:bg-slate-800" data-join-start>
                @if ($current)
                    {{ __('لديك عضوية سارية في هذه الفئة، فتُضاف مدة الباقة بعد نهايتها في :date، ولا تخسر أي يوم.', ['date' => $current->ends_on->format('Y-m-d')]) }}
                @else
                    {{ __('تبدأ عضويتك فور الدفع، ويظهر رمز الدخول في «عضويتي».') }}
                @endif
            </p>
        </section>

        <section class="card">
            @if ($methods)
                <form method="POST" action="{{ $r('membership.subscribe', [$plan->public_id]) }}" class="space-y-4" data-join-form>
                    @csrf
                    <fieldset>
                        <legend class="font-bold">{{ __('طريقة الدفع') }}</legend>
                        <div class="mt-3 grid gap-2">
                            @foreach ($methods as $i => $m)
                                <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 px-4 py-3 has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white">
                                    <input type="radio" name="payment" value="{{ $m }}" @checked(old('payment', $methods[0]) === $m)>
                                    <span class="font-medium">{{ __(\App\Services\StorePayments::METHODS[$m][0]) }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('payment')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    </fieldset>
                    @if ($askBirth)
                        <div><label class="label" for="mj-birth">{{ __('تاريخ الميلاد') }}</label><input id="mj-birth" name="birth_date" type="date" class="input" required value="{{ old('birth_date') }}" max="{{ now()->toDateString() }}" dir="ltr">
                            <p class="mt-1 text-xs text-slate-500">{{ __('الباقة لأعمار :range، ويُحفظ التاريخ في ملفك.', ['range' => $plan->ageLabel()]) }}</p></div>
                    @endif
                    @if ($ageProblem)<p class="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-700 dark:bg-rose-950/40 dark:text-rose-300" data-age-problem>{{ $ageProblem }}</p>@endif
                    @unless ($ageProblem) @error('birth_date')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror @endunless
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="consent" value="1" class="mt-1" required @checked(old('consent'))>
                        <span>{{ __('أوافق على شروط النادي، وعلى مشاركة اسمي ورقم جوالي معه.') }}</span>
                    </label>
                    @error('consent')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                    @if ($waiver)
                        {{-- إقرار التنازل وإخلاء المسؤولية (TAS-3620): نص النادي، ويُحفظ مع وقت الموافقة --}}
                        @php $wText = app()->getLocale() === 'en' && $waiver['body_en'] !== '' ? $waiver['body_en'] : $waiver['body']; @endphp
                        <div class="rounded-xl border border-slate-200 dark:border-slate-700" data-waiver>
                            <div class="border-b border-slate-200 px-4 py-2 text-sm font-semibold dark:border-slate-700">{{ __('إقرار التنازل وإخلاء المسؤولية') }}</div>
                            <div class="max-h-48 overflow-y-auto whitespace-pre-line px-4 py-3 text-sm leading-relaxed text-slate-600 dark:text-slate-300" tabindex="0">{{ $wText }}</div>
                        </div>
                        <label class="flex items-start gap-2 text-sm">
                            <input type="checkbox" name="waiver" value="1" class="mt-1" required @checked(old('waiver'))>
                            <span>{{ __('قرأت الإقرار وأوافق عليه.') }}</span>
                        </label>
                        @error('waiver')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                    @endif
                    <button class="btn btn-primary w-full !py-3 text-base disabled:cursor-not-allowed disabled:opacity-50" @disabled($ageProblem)>{{ __('ادفع :amount واشترك', ['amount' => $money($plan->price)]) }} <x-sar /></button>
                </form>
            @else
                <p class="text-sm text-slate-600 dark:text-slate-300" data-join-offline>{{ __('الدفع الإلكتروني غير متاح الآن. اشترك من استقبال النادي، وتظهر عضويتك هنا فور تسجيلها.') }}</p>
            @endif
        </section>
    </div>
@endsection
