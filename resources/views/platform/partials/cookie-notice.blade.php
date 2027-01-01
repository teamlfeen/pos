{{-- تنبيه الكوكيز: المنصة لا تستخدم إلا كوكيز ضرورية (الجلسة والحماية وتذكر الدخول)، فلا خيار رفض لها؛ التنبيه يوضح ذلك مرة واحدة --}}
@php $en ??= app()->getLocale() === 'en'; @endphp
{{-- شريط بعرض الشاشة كاملًا في الأسفل (طلب حسن 03/12 #95): النص والزر في سطر واحد على الشاشات الكبيرة --}}
<div id="cookieNotice" hidden role="region" aria-label="{{ __('الكوكيز') }}" class="fixed inset-x-0 bottom-0 z-50 border-t border-slate-200 bg-white/95 text-sm shadow-[0_-8px_24px_rgba(0,0,0,0.08)] backdrop-blur dark:border-slate-700 dark:bg-slate-900/95 print:hidden">
    <div class="mx-auto flex max-w-6xl flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-6">
        <p class="leading-relaxed text-slate-700 dark:text-slate-300">{{ __('نستخدم كوكيز ضرورية فقط لتسجيل الدخول وحماية النماذج، ولا نستخدم كوكيز إعلانية أو تتبع.') }} <a class="font-medium underline" href="{{ route($en ? 'cookies.en' : 'cookies') }}" data-peek="{{ route($en ? 'cookies.en' : 'cookies') }}">{{ __('سياسة الكوكيز') }}</a></p>
        <button type="button" class="btn btn-primary shrink-0 !px-6 !py-1.5 max-sm:w-full" onclick="localStorage.cookieNotice = '1'; this.closest('#cookieNotice').hidden = true">{{ __('حسنًا') }}</button>
    </div>
</div>
<script>if (!localStorage.cookieNotice) document.getElementById('cookieNotice').hidden = false;</script>
