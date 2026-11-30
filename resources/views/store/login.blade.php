@extends('store.layout')
@section('title', __('تسجيل الدخول').' — '.$store->title())

@section('content')
    <div class="mx-auto max-w-md">
        <div class="card !p-6 sm:!p-8" id="loginCard">
            <h1 class="text-2xl font-bold">{{ __('تسجيل الدخول') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $checkout ? __('سجّل الدخول برقم جوالك لإتمام طلبك ومتابعته من «طلباتي».') : __('ادخل برقم جوالك لمتابعة طلباتك.') }}</p>
            @if (! $enabled)
                <div class="mt-5 rounded-xl bg-slate-100 p-4 text-sm dark:bg-slate-800">{{ __('الدخول برقم الجوال غير متاح الآن. يمكنك إتمام الطلب باسمك ورقم جوالك.') }}</div>
                <a href="{{ \App\Support\StoreDomain::route('store.checkout', $store->slug) }}" class="btn btn-primary mt-4 w-full">{{ __('متابعة') }}</a>
            @else
                <form id="stepPhone" class="mt-6 space-y-3" onsubmit="L.send(event)">
                    <div><label class="label" for="l-phone">{{ __('رقم الجوال') }}</label><input id="l-phone" class="input text-lg tracking-wide" required inputmode="tel" dir="ltr" placeholder="05xxxxxxxx" autocomplete="tel" maxlength="20"></div>
                    <button class="btn btn-primary w-full !py-3 text-base" id="sendBtn">{{ __('إرسال رمز التحقق') }}</button>
                </form>
                <form id="stepCode" class="mt-6 hidden space-y-3" onsubmit="L.verify(event)">
                    <p class="text-sm">{{ __('أرسلنا رمزًا من 4 أرقام إلى') }} <b dir="ltr" id="sentTo"></b> <button type="button" class="text-xs underline" onclick="L.back()">{{ __('تغيير الرقم') }}</button></p>
                    <div><label class="label" for="l-code">{{ __('رمز التحقق') }}</label><input id="l-code" class="input text-center text-2xl tracking-[0.6em]" required inputmode="numeric" pattern="[0-9]{4}" maxlength="4" dir="ltr" autocomplete="one-time-code"></div>
                    <p id="devCode" class="hidden rounded-lg bg-amber-50 p-2 text-xs text-amber-800 dark:bg-amber-950 dark:text-amber-300"></p>
                    <button class="btn btn-primary w-full !py-3 text-base" id="verifyBtn">{{ __('تأكيد') }}</button>
                    <button type="button" class="w-full text-center text-sm text-slate-500 disabled:opacity-50" id="resendBtn" onclick="L.resend()" disabled></button>
                </form>
                <form id="stepName" class="mt-6 hidden space-y-3" onsubmit="L.name(event)">
                    <p class="text-sm">{{ __('أهلًا بك! اكتب اسمك وبريدك الإلكتروني لإكمال إنشاء حسابك.') }}</p>
                    <div><label class="label" for="l-name">{{ __('الاسم') }}</label><input id="l-name" class="input" required minlength="2" maxlength="120" autocomplete="name"></div>
                    <div><label class="label" for="l-email">{{ __('البريد الإلكتروني') }}</label><input id="l-email" type="email" class="input" dir="ltr" required maxlength="190" autocomplete="email" inputmode="email" placeholder="name@example.com"><p class="mt-1 text-xs text-slate-500">{{ __('نرسل إليه الفواتير وحالة الطلب.') }}</p></div>
                    <button class="btn btn-primary w-full !py-3 text-base">{{ __('إنشاء الحساب والمتابعة') }}</button>
                </form>
                <div id="err" class="mt-3 hidden rounded-lg bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300" role="alert"></div>
                <p class="mt-5 text-xs leading-5 text-slate-500">{!! __('بتسجيل الدخول توافق على :terms و:privacy.', ['terms' => '<a class="underline" href="'.e(route('terms')).'">'.e(__('الشروط')).'</a>', 'privacy' => '<a class="underline" href="'.e(route('privacy')).'">'.e(__('سياسة الخصوصية')).'</a>']) !!} {{ __('يُستخدم جوالك لتنفيذ طلباتك والتواصل بشأنها فقط.') }}</p>
            @endif
        </div>
    </div>
@endsection

@if ($enabled)
@push('scripts')
<script>
const L = (() => {
    const NEXT = @json($next), base = {{ Illuminate\Support\Js::from(route('store.login', $store->slug, false)) }};
    const $ = id => document.getElementById(id), csrf = () => document.querySelector('meta[name=csrf-token]').content;
    let phone = '', wait = null;
    async function post(path, body) {
        $('err').classList.add('hidden');
        const res = await fetch(base + path, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf()}, body: JSON.stringify(body)}).catch(() => null);
        const data = res ? await res.json().catch(() => ({})) : {};
        if (!res || !res.ok) {
            $('err').textContent = !res ? __('تعذر الاتصال — تحقق من الإنترنت.') : res.status === 429 ? __('محاولات كثيرة — انتظر دقيقة.') : res.status === 419 ? __('انتهت الجلسة — حدّث الصفحة.') : Object.values(data.errors || {}).flat().join(' ') || data.message || __('حدث خطأ.');
            $('err').classList.remove('hidden');
            return null;
        }
        return data;
    }
    function countdown(s) {
        clearInterval(wait); const b = $('resendBtn'); b.disabled = true;
        const tick = () => { b.textContent = s > 0 ? __('إعادة الإرسال بعد :s ث').replace(':s', s) : __('إعادة إرسال الرمز'); b.disabled = s > 0; s--; if (s < -1) clearInterval(wait); };
        tick(); wait = setInterval(tick, 1000);
    }
    function shown(data) {
        phone = data.phone; $('sentTo').textContent = phone;
        $('stepPhone').classList.add('hidden'); $('stepCode').classList.remove('hidden'); $('l-code').value = ''; $('l-code').focus();
        $('devCode').classList.toggle('hidden', !data.debug_code); $('devCode').textContent = data.debug_code ? __('بيئة تجريبية بلا مزوّد رسائل — الرمز: :code').replace(':code', data.debug_code) : '';
        countdown(data.resend || 60);
    }
    async function send(e) {
        e.preventDefault(); $('sendBtn').disabled = true;
        const data = await post('/code', {phone: $('l-phone').value});
        $('sendBtn').disabled = false;
        if (data) shown(data);
    }
    async function resend() { const data = await post('/code', {phone}); if (data) shown(data); }
    async function verify(e) {
        e.preventDefault(); $('verifyBtn').disabled = true;
        const data = await post('/verify', {phone, code: $('l-code').value.trim()});
        $('verifyBtn').disabled = false;
        if (!data) return;
        if (data.need_name) { $('stepCode').classList.add('hidden'); $('stepName').classList.remove('hidden'); $('l-name').focus(); return; }
        location.href = NEXT;
    }
    async function name(e) { e.preventDefault(); if (await post('/name', {name: $('l-name').value, email: $('l-email').value})) location.href = NEXT; }
    function back() { $('stepCode').classList.add('hidden'); $('stepPhone').classList.remove('hidden'); $('l-phone').focus(); }
    return {send, resend, verify, name, back};
})();
</script>
@endpush
@endif
