{{-- مفاتيح المرور (TAS-3783): مساعد WebAuthn صغير بلا مكتبات، مشترك بين صفحة دخول التاجر و«حسابي» ونافذة دخول المتجر و«بياناتي».
     Passkey.register(خيارات، حفظ، الاسم) وPasskey.login(خيارات، دخول، بيانات إضافية) يرجعان رد الخادم، أو null إن ألغى المستخدم (بصمت)،
     ويرميان Error برسالة جاهزة للعرض. العناصر [data-passkey-only] تظهر فقط إن دعم المتصفح مفاتيح المرور. --}}
@once
<script>
window.Passkey = window.Passkey || (() => {
    const supported = () => !!(window.PublicKeyCredential && navigator.credentials && navigator.credentials.create);
    const enc = (buf) => { let s = ''; new Uint8Array(buf).forEach(b => { s += String.fromCharCode(b); }); return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); };
    const dec = (str) => { const b = atob(String(str).replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((String(str).length + 3) % 4)); const out = new Uint8Array(b.length); for (let i = 0; i < b.length; i++) out[i] = b.charCodeAt(i); return out.buffer; };
    const csrf = () => document.querySelector('meta[name=csrf-token]')?.content || document.querySelector('input[name=_token]')?.value || '';
    const t = (s) => (window.__ ? window.__(s) : s);
    async function post(url, body) {
        let res;
        try {
            res = await fetch(url, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest'}, body: JSON.stringify(body || {})});
        } catch (e) { throw new Error(t('تعذر الاتصال — تحقق من الإنترنت.')); }
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            throw new Error(res.status === 429 ? t('محاولات كثيرة — انتظر دقيقة.') : res.status === 419 ? t('انتهت الجلسة — حدّث الصفحة.') : (data.message || Object.values(data.errors || {}).flat()[0] || t('تعذّر التحقق من مفتاح المرور.')));
        }
        return data;
    }
    // إلغاء المستخدم أو انتهاء مهلة النافذة: لا رسالة. مفتاح مسجّل من قبل على هذا الجهاز: رسالة واضحة
    function failed(e) {
        if (e && (e.name === 'NotAllowedError' || e.name === 'AbortError')) return null;
        if (e && e.name === 'InvalidStateError') throw new Error(t('مفتاح المرور لهذا الجهاز مضاف من قبل.'));
        if (e && e.name === 'SecurityError') throw new Error(t('لا يدعم هذا النطاق مفاتيح المرور.'));
        throw new Error(t('تعذّر استعمال مفتاح المرور على هذا الجهاز.'));
    }
    async function register(optionsUrl, saveUrl, name) {
        const o = await post(optionsUrl);
        o.challenge = dec(o.challenge); o.user.id = dec(o.user.id);
        o.excludeCredentials = (o.excludeCredentials || []).map(c => ({...c, id: dec(c.id)}));
        let cred;
        try { cred = await navigator.credentials.create({publicKey: o}); } catch (e) { return failed(e); }
        if (!cred) return null;
        const r = cred.response;
        return post(saveUrl, {name, credential: {id: cred.id, rawId: enc(cred.rawId), type: cred.type,
            response: {clientDataJSON: enc(r.clientDataJSON), attestationObject: enc(r.attestationObject), transports: r.getTransports ? r.getTransports() : []}}});
    }
    async function login(optionsUrl, loginUrl, extra) {
        const o = await post(optionsUrl);
        o.challenge = dec(o.challenge); o.allowCredentials = [];
        let cred;
        try { cred = await navigator.credentials.get({publicKey: o}); } catch (e) { return failed(e); }
        if (!cred) return null;
        const r = cred.response;
        return post(loginUrl, {...(extra || {}), credential: {id: cred.id, rawId: enc(cred.rawId), type: cred.type,
            response: {clientDataJSON: enc(r.clientDataJSON), authenticatorData: enc(r.authenticatorData), signature: enc(r.signature), userHandle: r.userHandle ? enc(r.userHandle) : null}}});
    }
    const reveal = () => { if (supported()) document.querySelectorAll('[data-passkey-only]').forEach(el => el.classList.remove('hidden')); };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', reveal); else reveal();
    return {supported, register, login, reveal};
})();
</script>
@endonce
