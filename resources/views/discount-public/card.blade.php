{{-- بطاقة العضو (TAS-2984): الحالة والخطة والحامل والرقم والصلاحية، ورمز QR يمسحه الشريك، والإضافة إلى المحفظة، والتوفير وآخر الاستخدامات --}}
@extends('discount-public.layout', ['est' => $est, 'title' => __('بطاقة الخصم'), 'noindex' => true])
@php $state = $card->state(); $money = fn ($v) => number_format((float) $v, 2); @endphp
@section('content')
    {{-- ألوان بطاقات المحفظة التي اختارها المتجر (BUG-3859)، كما تظهر في Apple Wallet وGoogle Wallet --}}
    @php($col = \App\Wallet\CardDesign::colors($est))
    <section class="overflow-hidden rounded-3xl p-6 shadow-xl ring-1 ring-black/10 dark:ring-white/15" style="background: {{ $col['bg'] }}; color: {{ $col['fg'] }}" data-card-face>
        <div class="flex items-start justify-between gap-3">
            <div><div class="text-xs opacity-70">{{ \App\Services\DiscountCards::title($est) }}</div><div class="text-lg font-bold">{{ $card->plan->displayName() }}</div></div>
            <span @class(['rounded-full px-3 py-1 text-xs font-bold', 'border border-current opacity-80' => $state !== 'active']) @if ($state === 'active') style="background: {{ $col['fg'] }}; color: {{ $col['bg'] }}" @endif>{{ __(\App\Models\DiscountCard::STATUSES[$state]) }}</span>
        </div>
        <div class="mt-8 text-xl font-bold tracking-widest tabular-nums" dir="ltr">{{ $card->displayNumber() }}</div>
        <div class="mt-4 flex items-end justify-between gap-3 text-sm">
            <div class="min-w-0"><div class="text-xs opacity-70">{{ __('حامل البطاقة') }}</div><div class="truncate font-semibold">{{ $card->holder() }}</div></div>
            <div class="shrink-0 text-end"><div class="text-xs opacity-70">{{ __('صالحة حتى') }}</div><div class="font-semibold tabular-nums" dir="ltr">{{ $card->ends_on->format('Y-m-d') }}</div></div>
        </div>
    </section>

    @if ($state === 'active')
        <section class="rounded-2xl border border-slate-200 bg-white p-5 text-center dark:border-slate-800 dark:bg-slate-900">
            <img src="{{ $qr }}" alt="{{ __('رمز البطاقة') }}" class="mx-auto size-56 rounded-xl bg-white p-2">
            <p class="mt-2 text-sm text-slate-500">{{ __('اعرض الرمز عند الشريك قبل الدفع ليمسحه ويطبق خصمك.') }}</p>
        </section>
        @include('wallet.buttons', ['pass' => $pass])
    @elseif ($state === 'upcoming')
        <p class="rounded-2xl border border-slate-200 bg-white p-5 text-center text-sm dark:border-slate-800 dark:bg-slate-900">{{ __('تبدأ البطاقة في :d.', ['d' => $card->starts_on->format('Y-m-d')]) }}</p>
    @else
        <p class="rounded-2xl border border-slate-200 bg-white p-5 text-center text-sm dark:border-slate-800 dark:bg-slate-900">{{ $state === 'expired' ? __('انتهت البطاقة. جدّدها لتعود مزاياك.') : __('البطاقة ملغاة.') }}</p>
    @endif

    @if ($card->plan->renewable && $card->status === 'active')
        <section class="rounded-2xl border border-slate-200 bg-white p-5 text-sm dark:border-slate-800 dark:bg-slate-900" id="auto-renew">
            <div class="flex items-center justify-between gap-3">
                <div class="min-w-0"><div class="font-bold">{{ __('التجديد التلقائي') }}</div>
                    <div class="mt-0.5 text-slate-500">{{ $card->auto_renew ? __('يتجدد اشتراكك قبل انتهائه بثلاثة أيام من رصيدك المدفوع مسبقًا، وإن لم يكفِ يصلك رابط الدفع.') : __('التجديد التلقائي موقوف، وتبقى البطاقة سارية حتى نهايتها.') }}</div></div>
                <form method="POST" action="{{ route('discount.card.auto-renew', $card->token) }}">@csrf<input type="hidden" name="on" value="{{ $card->auto_renew ? 0 : 1 }}"><button class="btn btn-ghost whitespace-nowrap">{{ $card->auto_renew ? __('إيقاف') : __('تشغيل') }}</button></form>
            </div>
            @if (session('status'))<p class="mt-3 rounded-lg bg-slate-100 p-2 dark:bg-slate-800" role="status">{{ session('status') }}</p>@endif
        </section>
    @endif

    <section class="grid grid-cols-2 gap-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900"><div class="text-xs text-slate-500">{{ __('وفّرت') }}</div><div class="text-lg font-bold tabular-nums">{{ $money($card->saved_total) }} {{ $cur }}</div></div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900"><div class="text-xs text-slate-500">{{ __('مرات الاستخدام') }}</div><div class="text-lg font-bold tabular-nums">{{ $card->uses_count }}</div></div>
    </section>

    @if ($directory)<a href="{{ $directory }}" class="btn btn-primary w-full">{{ __('تصفح الشركاء ومزاياهم') }}</a>@endif

    @if ($uses->isNotEmpty())
        <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="mb-2 font-bold">{{ __('آخر الاستخدامات') }}</h2>
            <div class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                @foreach ($uses as $u)
                    <div class="flex items-center justify-between gap-3 py-2"><div class="min-w-0"><div class="truncate font-medium">{{ $u->partner?->displayName() }}</div><div class="text-xs text-slate-500" dir="ltr">{{ $u->created_at->timezone(config('app.display_timezone'))->format('Y-m-d') }}</div></div>
                        <div class="shrink-0 font-semibold tabular-nums">−{{ $money($u->discount_amount) }} {{ $cur }}</div></div>
                @endforeach
            </div>
        </section>
    @endif
@endsection
