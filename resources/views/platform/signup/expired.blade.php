@php $en = app()->getLocale() === 'en'; @endphp
<x-auth-shell :title="__('تسجيل متجر جديد')" :heading="__('الرابط غير صالح')" :subheading="__('انتهت صلاحية رابط التوثيق أو استُخدم من قبل، والتوثيق الآن برمز يصل إلى بريدك.')">
    <div class="grid gap-3">
        <a href="{{ route($en ? 'signup.en' : 'signup') }}" class="btn btn-primary w-full py-3">{{ __('أكمل التسجيل واطلب رمزًا جديدًا') }}</a>
        <a href="{{ $en ? route('login.en') : route('login') }}" class="btn btn-ghost w-full">{{ __('لديك حساب؟ سجّل الدخول') }}</a>
    </div>
</x-auth-shell>
