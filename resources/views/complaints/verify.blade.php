{{-- التحقق من الجوال أو البريد قبل تسجيل الشكوى (TAS-3766) --}}
@php use App\Http\Controllers\ComplaintController as CC; @endphp
<x-layouts.help :title="__('التحقق من الشكوى')" :switch="CC::switchUrl('verify')" :search="false" :crumbs="[[__('الشكاوى'), CC::url('create')], [__('التحقق برمز'), null]]">
    <section class="mx-auto max-w-md px-4 pt-10">
        <div class="rounded-3xl border border-slate-200 p-6 text-center dark:border-slate-800" data-complaint-verify>
            <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-slate-950 text-white dark:bg-white dark:text-slate-950">
                <svg class="size-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z"/><path d="M9 12l2 2 4-4"/></svg>
            </span>
            <h1 class="mt-4 text-2xl font-extrabold">{{ __('أدخل رمز التحقق') }}</h1>
            <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">{{ $c->channel === 'phone' ? __('أرسلنا رمزًا من 6 أرقام إلى جوالك') : __('أرسلنا رمزًا من 6 أرقام إلى بريدك') }} <bdi dir="ltr" class="font-semibold">{{ $c->maskedContact() }}</bdi></p>
            @if (session('complaint_debug_code'))<p class="mt-2 text-xs text-slate-500" data-debug-code>{{ __('بيئة التجربة — الرمز:') }} <bdi dir="ltr">{{ session('complaint_debug_code') }}</bdi></p>@endif
            <form method="POST" action="{{ CC::url('verify.check') }}" class="mt-5 space-y-3">
                @csrf
                <label class="sr-only" for="v-code">{{ __('رمز التحقق') }}</label>
                <input id="v-code" name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="12" dir="ltr" autofocus class="input text-center text-2xl tracking-[0.5em]" placeholder="••••••">
                @error('code')<p class="text-sm font-semibold" role="alert">{{ $message }}</p>@enderror
                <button class="btn btn-primary w-full justify-center !rounded-full !py-3">{{ __('تأكيد وتسجيل الشكوى') }}</button>
            </form>
            <form method="POST" action="{{ CC::url('verify.resend') }}" class="mt-3">@csrf<button class="text-sm underline">{{ __('إعادة إرسال الرمز') }}</button></form>
        </div>
        <p class="mt-4 text-center text-xs text-slate-500">{{ __('لا تُسجَّل الشكوى قبل التحقق، ويُحذف ما لم يُتحقق منه خلال يوم.') }}</p>
    </section>
</x-layouts.help>
