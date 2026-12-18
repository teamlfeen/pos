// نموذج الدفع الواحد (TAS-3015، store/pay-options): «بطاقة بنكية» تُعرف علامتها من أول أرقامها (BIN) ويُفحص رقمها بـ Luhn في المتصفح،
// ولا يُطلب الـ checkout إلا بعد «تأكيد ودفع الآن» بـ Entity العلامة (مدى أو البطاقات)، ثم تُرسل البطاقة من المتصفح إلى البوابة مباشرة
// على الـ checkout نفسه بإرسال نموذج (لا تمر بخادمنا)، والبوابة تحوّله إلى 3DS ثم إلى صفحة النتيجة.

const digits = (s) => String(s || '').replace(/\D/g, '');

export function luhn(num) {
    let sum = 0;
    for (let i = 0; i < num.length; i++) {
        let d = +num[num.length - 1 - i];
        if (i % 2) {
            d *= 2;
            if (d > 9) d -= 9;
        }
        sum += d;
    }
    return num.length > 0 && sum % 10 === 0;
}

// الشبكة من الأرقام الأولى: مدى بقائمة بادئاتها (تسبق فيزا وماستركارد لأن بطاقاتها المشتركة تبدأ بـ 4 أو 5)
export function network(num, bins) {
    if (num.length >= 6 && bins.includes(num.slice(0, 6))) return 'mada';
    if (/^4/.test(num)) return 'visa';
    if (/^(5[1-5]|2(2[2-9]|[3-6]\d|7[01]|720))/.test(num)) return 'mastercard';
    if (/^(3[47]|3(0[0-5]|[68])|6011|65|62|35)/.test(num)) return 'other';
    return null;
}

function init(root) {
    const form = root.closest('form');
    const cfg = JSON.parse(root.dataset.cfg);
    const t = cfg.t;
    const $ = (s) => root.querySelector(s);
    const fields = $('[data-card-fields]');
    const cc = (k) => form.querySelector(`[data-cc="${k}"]`);
    const btn = form.querySelector('[data-pay-now]') || form.querySelector('button:not([type=button])');
    const formErr = $('[data-form-error]');
    const picked = () => form.querySelector('input[name=pick]:checked');
    let busy = false;

    const showErr = (k, msg) => {
        const el = form.querySelector(`[data-err="${k}"]`);
        if (!el) return;
        el.textContent = msg || '';
        el.hidden = !msg;
        cc(k)?.setAttribute('aria-invalid', msg ? 'true' : 'false');
    };
    const formError = (msg) => {
        formErr.textContent = msg || '';
        formErr.classList.toggle('hidden', !msg);
    };

    // حفظ البطاقة للتجديد (الاشتراك): للبطاقة البنكية فقط
    const saveCard = form.querySelector('[data-save-card]');
    // Apple Pay في الصفحة نفسها (BUG-3266): أداة البوابة بعلامة APPLEPAY تُحمَّل تحت الخيار عند اختياره، والعميل يضغط زرها مباشرة
    // جهاز أو متصفح لا يدعم Apple Pay (كروم وأندرويد): يُخفى خياره ولا يُنشأ له دفع (BUG-3266؛ المحاكي يُبقيه للتجربة)
    if (!(window.ApplePaySession && ApplePaySession.canMakePayments?.())) form.querySelectorAll('[data-needs-applepay]').forEach(el => { el.querySelector('input[type=radio]').checked = false; el.remove(); });
    const ap = $('[data-applepay]');
    let apState = null; // null | 'loading' | 'ready' | 'failed'
    async function mountApplePay() {
        if (apState === 'loading' || apState === 'ready') return;
        apState = 'loading';
        const status = ap.querySelector('[data-applepay-status]');
        status.textContent = t.apLoading;
        try {
            const res = await fetch(cfg.card, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': form.querySelector('input[name=_token]').value },
                body: JSON.stringify({ ...Object.fromEntries(new FormData(form)), method: 'applepay', brand: 'applepay' }),
            });
            const s = await res.json().catch(() => ({}));
            if (!res.ok || !s.widget) throw new Error(s.message || t.failed);
            window.wpwlOptions = {
                locale: cfg.locale, style: 'plain', paymentTarget: '_top',
                applePay: { displayName: cfg.label, total: { label: cfg.label }, supportedNetworks: ['mada', 'masterCard', 'visa'], merchantCapabilities: ['supports3DS'], countryCode: 'SA' },
                onReady: () => { status.textContent = t.apTap; },
            };
            const w = document.createElement('form');
            w.className = 'paymentWidgets';
            w.action = s.result;
            w.dataset.brands = s.brands;
            ap.querySelector('[data-applepay-mount]').replaceChildren(w);
            const script = document.createElement('script');
            script.src = s.widget;
            if (s.integrity) { script.integrity = s.integrity; script.crossOrigin = 'anonymous'; }
            script.onerror = () => { apState = 'failed'; status.textContent = t.failed; };
            document.body.appendChild(script);
            apState = 'ready';
        } catch (e) {
            apState = 'failed';
            status.textContent = e.message || t.failed;
        }
    }

    const sync = () => {
        if (fields) fields.hidden = picked()?.value !== 'bank';
        const isAp = !!ap && picked()?.value === 'applepay';
        if (ap) ap.hidden = !isAp;
        if (btn && ap) btn.hidden = isAp; // زر Apple Pay نفسه يكمل الدفع
        if (isAp) mountApplePay();
        // تغيير الطريقة يمسح أخطاء حقول البطاقة
        if (picked()?.value !== 'bank') ['number', 'expiry', 'cvv', 'holder'].forEach((k) => showErr(k, ''));
        const note = root.querySelector('[data-hosted-note]');
        if (note) note.hidden = picked()?.value !== 'bank';
        // عبارة أمان البطاقة لا تخص تابي وتمارا (يكمل العميل في صفحتهما)
        const cardNote = root.querySelector('[data-card-note]');
        if (cardNote) cardNote.hidden = ['tabby', 'tamara', 'mispay', 'neo'].includes(picked()?.value);
        if (saveCard) {
            const can = picked()?.dataset.canSave === '1';
            saveCard.classList.toggle('opacity-50', !can);
            saveCard.querySelector('input').disabled = !can;
        }
        formError('');
    };
    form.querySelectorAll('input[name=pick]').forEach((r) => r.addEventListener('change', sync));
    sync();

    // الرقم بمجموعات من 4، وشعار الشبكة داخل الحقل من أول رقم (فارغ قبل الإدخال)
    const nets = form.querySelectorAll('[data-net]');
    cc('number')?.addEventListener('input', (e) => {
        const n = digits(e.target.value).slice(0, 19);
        e.target.value = n.replace(/(\d{4})(?=\d)/g, '$1 ');
        const net = network(n, cfg.bins) || (/^[25]/.test(n) ? 'mastercard' : null);
        nets.forEach((el) => { el.hidden = el.dataset.net !== net; });
        showErr('number', '');
    });
    cc('expiry')?.addEventListener('input', (e) => {
        let v = digits(e.target.value).slice(0, 4);
        if (v.length === 1 && +v > 1) v = '0' + v;
        e.target.value = v.length > 2 ? v.slice(0, 2) + '/' + v.slice(2) : v;
        showErr('expiry', '');
    });
    cc('cvv')?.addEventListener('input', (e) => {
        e.target.value = digits(e.target.value).slice(0, 4);
        showErr('cvv', '');
    });
    cc('holder')?.addEventListener('input', () => showErr('holder', ''));

    // يتحقق من البطاقة ويعيد البيانات، أو null مع الأخطاء تحت الحقول
    function readCard(brands) {
        const num = digits(cc('number').value);
        const net = network(num, cfg.bins);
        const [mm, yy] = cc('expiry').value.split('/');
        const cvv = digits(cc('cvv').value);
        const holder = cc('holder').value.trim().replace(/\s+/g, ' ');
        const errs = {};
        if (num.length < 13 || num.length > 19 || !luhn(num)) errs.number = t.number;
        else if (!net || net === 'other') errs.number = t.unsupported;
        // مدى المشتركة مع فيزا أو ماستركارد تُدفع بالبطاقات إن لم تكن مدى متاحة، ومدى الخالصة (بلا شبكة دولية) لا
        let brand = null;
        if (!errs.number) {
            if (net === 'mada' && brands.includes('mada')) brand = 'mada';
            else if (brands.includes('card') && (net === 'visa' || net === 'mastercard' || (net === 'mada' && /^[45]/.test(num)))) brand = 'card';
            else errs.number = net === 'mada' ? t.noMada : t.noCard;
        }
        const month = +mm;
        const year = 2000 + +yy;
        const now = new Date();
        if (!/^\d{2}$/.test(mm || '') || !/^\d{2}$/.test(yy || '') || month < 1 || month > 12) errs.expiry = t.expiry;
        else if (year < now.getFullYear() || (year === now.getFullYear() && month < now.getMonth() + 1)) errs.expiry = t.expired;
        if (cvv.length !== 3) errs.cvv = t.cvv;
        if (!/^[A-Za-z][A-Za-z .'-]{1,58}$/.test(holder)) errs.holder = t.holder;
        ['number', 'expiry', 'cvv', 'holder'].forEach((k) => showErr(k, errs[k]));
        const first = ['number', 'expiry', 'cvv', 'holder'].find((k) => errs[k]);
        if (first) {
            cc(first).focus();
            return null;
        }
        const paymentBrand = brand === 'mada' ? 'MADA' : net === 'mastercard' || (net === 'mada' && /^5/.test(num)) ? 'MASTER' : 'VISA';
        return { brand, paymentBrand, num, holder: holder.toUpperCase(), month: mm, year: String(year), cvv };
    }

    const setBusy = (on) => {
        busy = on;
        btn.disabled = on;
        btn.dataset.label ??= btn.innerHTML;
        btn.innerHTML = on ? t.busy : btn.dataset.label;
    };

    // يحوّل المتصفح إلى صفحة 3DS كما طلبتها البوابة
    function follow(redirect) {
        const f = document.createElement('form');
        f.method = (redirect.method || 'POST').toUpperCase() === 'GET' ? 'GET' : 'POST';
        f.action = redirect.url;
        (redirect.parameters || []).forEach((p) => {
            const i = document.createElement('input');
            i.type = 'hidden';
            i.name = p.name;
            i.value = p.value;
            f.appendChild(i);
        });
        document.body.appendChild(f);
        f.submit();
    }

    async function payCard(radio) {
        const card = readCard((radio.dataset.brands || '').split(' ').filter(Boolean));
        if (!card) return;
        setBusy(true);
        formError('');
        let session;
        try {
            // الآن فقط يُنشأ الـ checkout، بالعلامة وحدها (لا يصل رقم البطاقة إلى خادمنا)
            const res = await fetch(cfg.card, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': form.querySelector('input[name=_token]').value },
                // حقول النموذج الأخرى (المدة والباقة وحفظ البطاقة في الاشتراك)؛ حقول البطاقة بلا name فلا تدخل فيها
                body: JSON.stringify({ ...Object.fromEntries(new FormData(form)), method: card.brand, brand: card.brand }),
            });
            session = await res.json().catch(() => ({}));
            if (!res.ok || !session.pay) throw new Error(session.message || t.failed);
        } catch (e) {
            setBusy(false);
            formError(e.message || t.failed);
            return;
        }
        // إرسال نموذج إلى البوابة (TAS-3091): ترد HyperPay بصفحة HTML تحوّل المتصفح إلى 3DS ثم إلى shopperResultUrl،
        // لا بـ JSON، فكان fetch يفشل دائمًا ويُطلب من العميل إدخال البطاقة مرة ثانية في نموذج البوابة
        const parameters = Object.entries({
            paymentBrand: card.paymentBrand, 'card.number': card.num, 'card.holder': card.holder,
            'card.expiryMonth': card.month, 'card.expiryYear': card.year, 'card.cvv': card.cvv, shopperResultUrl: session.result,
        }).map(([name, value]) => ({ name, value }));
        follow({ url: session.pay, method: 'POST', parameters });
    }

    form.addEventListener('submit', (e) => {
        // داخل نموذج قائم: زر الدفع فقط (مثل «سأحوّل بنكيًا» في الاشتراك يُرسل كما هو)
        if (e.submitter && btn && e.submitter !== btn && !e.submitter.matches('[data-pay-now]')) return;
        if (busy) return e.preventDefault();
        const radio = picked();
        if (!radio) {
            e.preventDefault();
            return formError(t.pick);
        }
        // البطاقة عبر بوابة دفع لفين (hosted): إرسال عادي، والبطاقة تُدخل في صفحة لفين
        if (radio.value === 'bank' && radio.dataset.hosted !== '1') {
            e.preventDefault();
            return payCard(radio);
        }
        // تابي وتمارا وApple Pay: إرسال عادي إلى عنوان الزر أو النموذج
        root.querySelector('input[name=method]').value = radio.dataset.method;
        root.querySelector('input[name=brand]').value = radio.dataset.brand;
        setTimeout(() => setBusy(true));
    });
    // الرجوع بزر المتصفح من صفحة البوابة يعيد الزر
    window.addEventListener('pageshow', (e) => e.persisted && setBusy(false));
}

document.querySelectorAll('[data-pay-options]').forEach(init);
