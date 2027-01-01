{{-- بطاقة الدخول برقم الجوال (الجوال ← الرمز ← الاسم للعميل الجديد، أو «متابعة باسم…»): في صفحة /login وفي نافذة الدخول المنبثقة (TAS-2782) --}}
{{-- الحساب موحّد على المنصة (TAS-2926): $store = null في صفحة «حسابي»، و$acct صاحب حساب داخل لم يشارك بياناته مع هذا المتجر بعد --}}
@php
    $dialog ??= false;
    $store ??= null;
    $acct = $store && ! \App\Services\StoreCustomers::sandbox($store) ? \App\Services\CustomerAccounts::current() : null;
    $loginBase ??= $store ? route('store.login', $store->slug, false) : route('customer.account', [], false).'/login';
    $brand = \App\Services\CustomerAccounts::brand();
@endphp
<h1 @class(['font-bold', 'text-2xl' => ! $dialog, 'text-xl' => $dialog]) @if ($dialog) id="loginTitle" @endif>{{ __('تسجيل الدخول') }}</h1>
@if ($acct)
<div id="stepContinue" class="mt-6 space-y-3">
    <div class="flex items-center gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-slate-900 text-lg font-bold text-white dark:bg-white dark:text-slate-900" aria-hidden="true">{{ mb_substr($acct->name, 0, 1) }}</span>
        <span class="min-w-0"><b class="block truncate">{{ $acct->name }}</b><span class="block text-xs text-slate-500" dir="ltr">{{ $acct->maskedPhone() }}</span></span>
    </div>
    <p class="text-sm leading-6 text-slate-600 dark:text-slate-300">{{ __('سيرى :store اسمك ورقم جوالك فقط، وما يحتاجه كل طلب لتنفيذه: العنوان للتوصيل، والبريد للفاتورة.', ['store' => $store->title()]) }}</p>
    <button type="button" class="btn btn-primary w-full !py-3 text-base" id="continueBtn" onclick="StoreLogin.proceed()">{{ __('متابعة باسم :name', ['name' => \Illuminate\Support\Str::words($acct->name, 1, '')]) }}</button>
    <button type="button" class="w-full text-center text-sm text-slate-500 underline" onclick="StoreLogin.other()">{{ __('لست :name؟ ادخل برقم آخر', ['name' => \Illuminate\Support\Str::words($acct->name, 1, '')]) }}</button>
</div>
@endif
@php $loginNote = ($membership ?? false) ? __('ادخل برقم جوالك المسجّل في النادي لعرض عضويتك ورمز الدخول.') : __('ادخل برقم جوالك لمتابعة طلباتك.'); @endphp {{-- مشترك النادي من «عضويتي» (TAS-3618) --}}
<p @class(['mt-2 text-sm text-slate-500', 'hidden' => $acct]) id="l-note" data-default="{{ $loginNote }}" data-checkout="{{ __('سجّل الدخول برقم جوالك لإتمام طلبك ومتابعته من «طلباتي».') }}" data-confirm="{{ __('خطوة أخيرة: أكّد رقم جوالك ليُرسل طلبك، وتتابعه من «طلباتي».') }}">{{ ($checkout ?? false) ? __('سجّل الدخول برقم جوالك لإتمام طلبك ومتابعته من «طلباتي».') : $loginNote }}</p>
<form id="stepPhone" @class(['mt-6 space-y-3', 'hidden' => $acct]) onsubmit="StoreLogin.send(event)">
    <div><label class="label" for="l-phone">{{ __('رقم الجوال') }}</label>@include('store.phone-input', ['id' => 'l-phone', 'class' => 'text-lg tracking-wide', 'required' => true])</div>
    <button class="btn btn-primary w-full !py-3 text-base" id="sendBtn">{{ __('إرسال رمز التحقق') }}</button>
    @if ($store && ! \App\Services\StoreCustomers::sandbox($store))
        {{-- مفتاح مرور سجّله العميل في هذا المتجر (TAS-3783): يظهر فقط إن دعم المتصفح مفاتيح المرور --}}
        <div class="hidden space-y-3" data-passkey-only>
            <div class="flex items-center gap-3 text-xs text-slate-400" aria-hidden="true"><span class="h-px flex-1 bg-slate-200 dark:bg-slate-700"></span>{{ __('أو') }}<span class="h-px flex-1 bg-slate-200 dark:bg-slate-700"></span></div>
            <button type="button" class="btn btn-ghost w-full gap-2 border border-slate-300 !py-3 text-base dark:border-slate-700" id="passkeyBtn" onclick="StoreLogin.passkey()">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 12a4 4 0 100-8 4 4 0 000 8zM3 20a6 6 0 019.5-4.9M17 11a3 3 0 110 6 3 3 0 010-6zM17 17v4M17 19h2"/></svg>
                {{ __('الدخول بمفتاح المرور') }}
            </button>
        </div>
    @endif
</form>
@if ($store && ! \App\Services\StoreCustomers::sandbox($store))@include('partials.passkey-js')@endif
<form id="stepCode" class="mt-6 hidden space-y-3" onsubmit="StoreLogin.verify(event)">
    <p class="text-sm"><span id="sentLine">{{ __('أرسلنا رمزًا من 4 أرقام إلى') }}</span> <b dir="ltr" id="sentTo"></b> <button type="button" class="text-xs underline" onclick="StoreLogin.back()">{{ __('تغيير الرقم') }}</button></p>
    <div><label class="label" for="l-code">{{ __('رمز التحقق') }}</label><input id="l-code" class="input text-center text-2xl tracking-[0.6em]" required inputmode="numeric" pattern="[0-9]{4}" maxlength="4" dir="ltr" autocomplete="one-time-code"></div>
    @if ($store)<p class="text-xs leading-5 text-slate-500">{{ __('بالضغط على «تأكيد» توافق على مشاركة اسمك ورقم جوالك مع :store.', ['store' => $store->title()]) }}</p>@endif
    <p id="devCode" class="hidden rounded-lg bg-amber-50 p-2 text-xs text-amber-800 dark:bg-amber-950 dark:text-amber-300"></p>
    <button class="btn btn-primary w-full !py-3 text-base" id="verifyBtn">{{ __('تأكيد') }}</button>
    <button type="button" class="w-full text-center text-sm text-slate-500 disabled:opacity-50" id="resendBtn" onclick="StoreLogin.resend()" disabled></button>
</form>
<form id="stepName" class="mt-6 hidden space-y-3" onsubmit="StoreLogin.name(event)">
    <p class="text-sm" id="nameLine">{{ $store && \App\Services\StoreCustomers::sandbox($store) ? __('أهلًا بك! اكتب اسمك وبريدك لتجرّب الطلب من هذا المتجر التجريبي.') : __('أهلًا بك! اكتب اسمك وبريدك الإلكتروني لإنشاء حسابك، وتدخل به أي متجر بعد ذلك دون تسجيل جديد.') }}</p>
    <div><label class="label" for="l-name">{{ __('الاسم') }}</label><input id="l-name" class="input" required minlength="2" maxlength="120" autocomplete="name"></div>
    <div><label class="label" for="l-email">{{ __('البريد الإلكتروني') }}</label><input id="l-email" type="email" class="input" dir="ltr" required maxlength="190" autocomplete="email" inputmode="email" placeholder="name@example.com"><p class="mt-1 text-xs text-slate-500">{{ __('نرسل إليه الفواتير وحالة الطلب.') }}</p></div>
    <button class="btn btn-primary w-full !py-3 text-base">{{ __('إنشاء الحساب والمتابعة') }}</button>
</form>
<div id="err" class="mt-3 hidden rounded-lg bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300" role="alert"></div>
{{-- سطر الموافقة في الوسط، والشروط وسياسة الخصوصية تُفتحان في نافذة منبثقة فوق نافذة الدخول (طلب حسن 03/12) بالرابط النسبي فتعمل على نطاق المتجر الخاص،
     وعند تعذّر التحميل تُفتح الصفحة في تبويب جديد فلا تضيع خطوة الدخول --}}
@php $legalEn = app()->isLocale('en'); @endphp
<p class="mt-5 text-center text-xs leading-5 text-slate-500">{!! __('بتسجيل الدخول توافق على :terms و:privacy.', ['terms' => '<a class="underline underline-offset-2 hover:text-slate-900 dark:hover:text-white" href="'.e(route($legalEn ? 'terms.en' : 'terms', [], false)).'" data-legal-peek>'.e(__('الشروط')).'</a>', 'privacy' => '<a class="underline underline-offset-2 hover:text-slate-900 dark:hover:text-white" href="'.e(route($legalEn ? 'privacy.en' : 'privacy', [], false)).'" data-legal-peek>'.e(__('سياسة الخصوصية')).'</a>']) !!}</p>
@include('store.legal-peek')

@push('scripts')
<script>
// الصفحة تنتقل إلى وجهتها بعد الدخول، والنافذة تُفتح من أي رابط عليه data-login (قيمته الوجهة، والفارغ = البقاء في الصفحة نفسها)
window.StoreLogin = (() => {
    const base = {{ Illuminate\Support\Js::from($loginBase) }}, dlg = document.getElementById('loginDlg');
    const $ = id => document.getElementById(id), meta = () => document.querySelector('meta[name=csrf-token]');
    let next = {{ Illuminate\Support\Js::from($next ?? '') }}, phone = '', wait = null;
    async function post(path, body) {
        $('err').classList.add('hidden');
        const res = await fetch(base + path, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': meta().content}, body: JSON.stringify(body)}).catch(() => null);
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
    function step(id) { ['stepContinue', 'stepPhone', 'stepCode', 'stepName'].forEach(s => $(s)?.classList.toggle('hidden', s !== id)); $('l-note').classList.toggle('hidden', id === 'stepContinue'); }
    function shown(data) {
        phone = data.phone; $('sentTo').textContent = phone;
        // حساب التجربة (TAS-3182): لا رسالة، والرمز 6 أرقام ظاهر في النافذة
        const n = data.length || 4, code = $('l-code');
        code.maxLength = n; code.pattern = '[0-9]{' + n + '}';
        $('sentLine').textContent = data.sandbox ? __('متجر تجريبي، فلا تُرسل رسالة إلى') : __('أرسلنا رمزًا من :n أرقام إلى').replace(':n', n);
        step('stepCode'); code.value = ''; code.focus();
        $('devCode').classList.toggle('hidden', !data.debug_code);
        $('devCode').textContent = !data.debug_code ? '' : data.sandbox ? __('حساب تجربة — رمز التحقق دائمًا :code').replace(':code', data.debug_code) : __('بيئة تجريبية بلا مزوّد رسائل — الرمز: :code').replace(':code', data.debug_code);
        countdown(data.resend ?? 60);
    }
    // الجلسة تتجدد بعد الدخول، فالصفحة تُحمَّل من جديد برأس العميل ورمز الحماية الجديد
    // وعلى النطاق الخاص تمر الجلسة بنطاق المنصة (sync) ثم تعود إلى الوجهة، فيعمل الحساب في المتاجر الأخرى أيضًا
    let after = null;
    function done(data) {
        if (after) { const f = after; after = null; dlg?.close(); f(); return; } // التحقق عند تأكيد الطلب: يكمل الإرسال في الصفحة نفسها
        const to = next && next !== location.href ? new URL(next, location.href).href : location.href;
        if (data && data.sync) { location.href = data.sync + '&back=' + encodeURIComponent(to); return; }
        if (to !== location.href) location.href = to; else location.reload();
    }
    let acct = !!$('stepContinue');
    async function proceed() { $('continueBtn').disabled = true; const data = await post('/continue', {}); $('continueBtn').disabled = false; if (data) done(data); }
    async function other() { if (await post('/switch', {})) { acct = false; step('stepPhone'); $('l-phone').focus(); } }
    async function send(e) {
        e.preventDefault(); $('sendBtn').disabled = true;
        const data = await post('/code', {phone: phoneVal($('l-phone'))});
        $('sendBtn').disabled = false;
        if (data) shown(data);
    }
    async function resend() { const data = await post('/code', {phone}); if (data) shown(data); }
    async function verify(e) {
        e.preventDefault(); $('verifyBtn').disabled = true;
        const data = await post('/verify', {phone, code: $('l-code').value.trim()});
        $('verifyBtn').disabled = false;
        if (!data) return;
        if (data.need_name) { step('stepName'); $('l-name').focus(); return; }
        done(data);
    }
    async function name(e) { e.preventDefault(); const data = await post('/name', {name: $('l-name').value, email: $('l-email').value}); if (data) done(data); }
    function back() { step('stepPhone'); $('l-phone').focus(); }
    // مفتاح المرور (TAS-3783): بلا رمز تحقق، والإلغاء بصمت
    async function passkey() {
        $('err').classList.add('hidden'); $('passkeyBtn').disabled = true;
        try {
            const data = await Passkey.login(base + '/passkey/options', base + '/passkey');
            if (data) { done(data); return; }
        } catch (x) { $('err').textContent = x.message; $('err').classList.remove('hidden'); }
        $('passkeyBtn').disabled = false;
    }
    function open(to = '', checkout = false) {
        if (!dlg) { location.href = base + (checkout ? '?next=checkout' : ''); return; }
        next = to || ''; step(acct ? 'stepContinue' : phone ? 'stepCode' : 'stepPhone'); $('err').classList.add('hidden');
        $('l-note').textContent = checkout ? $('l-note').dataset.checkout : $('l-note').dataset.default;
        document.querySelectorAll('dialog[open]').forEach(d => d !== dlg && d.close());
        dlg.showModal(); (acct ? $('continueBtn') : phone ? $('l-code') : $('l-phone')).focus();
    }
    // «عند تأكيد الطلب» (TAS-3778): الرمز يُرسل مباشرة إلى الجوال الذي كتبه العميل في صفحة الدفع، والاسم جاهز لخطوة الحساب الجديد
    async function confirm(to, nm, then) {
        if (!dlg) { location.href = base + '?next=checkout'; return; }
        next = ''; after = then; phone = '';
        if ($('l-name') && nm) $('l-name').value = nm;
        $('l-note').textContent = $('l-note').dataset.confirm || $('l-note').dataset.checkout;
        document.querySelectorAll('dialog[open]').forEach(d => d !== dlg && d.close());
        dlg.addEventListener('close', () => { after = null; }, {once: true});
        if (acct) { step('stepContinue'); dlg.showModal(); $('continueBtn').focus(); return; } // صاحب حساب موحّد داخل: «متابعة باسم…» تكفي
        step('stepPhone'); dlg.showModal();
        const data = await post('/code', {phone: to});
        if (data) { shown(data); return; }
        $('l-phone').value = String(to || '').replace(/^\+966/, '0'); $('l-phone').focus(); // تعذّر الإرسال: الرقم جاهز لإعادة المحاولة

    }
    @if ($store)
    if (dlg) {
        // وأي رابط آخر إلى صفحة الدخول أو إلى صفحة تحتاج الدخول (روابط الشريط العلوي والقوائم التي يضيفها التاجر)
        const path = u => { try { const x = new URL(u, location.href); return x.origin === location.origin ? x.pathname.replace(/\/$/, '') : null; } catch { return null; } };
        const loginPath = path({{ Illuminate\Support\Js::from(\App\Support\StoreDomain::route('store.login', $store->slug)) }});
        const guarded = {{ Illuminate\Support\Js::from(collect(['store.orders', 'store.digital'])->map(fn ($r) => \App\Support\StoreDomain::route($r, $store->slug))->values()) }}.map(path);
        document.addEventListener('click', e => {
            if (e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            const a = e.target.closest('[data-login]');
            if (a) { e.preventDefault(); open(a.dataset.login, 'loginCheckout' in a.dataset); return; }
            const l = e.target.closest('a[href]'), p = l && !l.target && path(l.href);
            if (!p || l.hasAttribute('download')) return;
            if (p === loginPath) {
                e.preventDefault();
                const n = new URL(l.href).searchParams.get('next');
                const to = guarded.find(g => g && n && g.endsWith('/' + n));
                open(to ? new URL(to, location.href).href : '');
            } else if (guarded.includes(p)) { e.preventDefault(); open(l.href); }
        });
        dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close(); });
    }
    @endif
    return {send, resend, verify, name, back, open, proceed, other, confirm, passkey};
})();
</script>
@endpush
