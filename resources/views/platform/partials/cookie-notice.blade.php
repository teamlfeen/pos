{{-- تنبيه الكوكيز: المنصة لا تستخدم إلا كوكيز ضرورية (الجلسة والحماية وتذكر الدخول)، فلا خيار رفض لها؛ التنبيه يوضح ذلك مرة واحدة --}}
@php $en ??= app()->getLocale() === 'en'; @endphp
<div id="cookieNotice" hidden role="region" aria-label="{{ __('الكوكيز') }}" class="fixed inset-x-3 bottom-3 z-50 mx-auto max-w-xl rounded-2xl border border-slate-200 bg-white p-4 text-sm shadow-xl dark:border-slate-700 dark:bg-slate-900 print:hidden">
    <p class="leading-relaxed text-slate-700 dark:text-slate-300">{{ __('نستخدم كوكيز ضرورية فقط لتسجيل الدخول وحماية النماذج، ولا نستخدم كوكيز إعلانية أو تتبع.') }} <a class="font-medium underline" href="{{ route($en ? 'cookies.en' : 'cookies') }}">{{ __('سياسة الكوكيز') }}</a></p>
    <div class="mt-3 flex justify-end"><button type="button" class="btn btn-primary !py-1.5" onclick="localStorage.cookieNotice = '1'; this.closest('#cookieNotice').hidden = true">{{ __('حسنًا') }}</button></div>
</div>
<script>if (!localStorage.cookieNotice) document.getElementById('cookieNotice').hidden = false;</script>
