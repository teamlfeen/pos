// تفضيلات العرض (TAS-2768): تنسيق التاريخ والأرقام في النصوص المعروضة، ونغمة موحدة للأصوات.
// التنسيق طبقة عرض فقط: لا يمس الحقول ولا السكربتات ولا ما عليه data-raw، فالقيم المرسلة للخادم تبقى كما هي.
const P = window.PREFS ?? {};

// kind: ok (نجاح) | err (خطأ) | new (تنبيه جديد)
window.prefBeep = (kind = 'new') => {
    try {
        const a = new (window.AudioContext || window.webkitAudioContext)();
        const tones = { ok: [[660, 0], [990, 0.12]], err: [[220, 0], [180, 0.15]], new: [[880, 0]] }[kind] ?? [[880, 0]];
        tones.forEach(([f, t]) => {
            const o = a.createOscillator(), g = a.createGain();
            o.frequency.value = f; g.gain.setValueAtTime(0.15, a.currentTime + t); g.gain.exponentialRampToValueAtTime(0.001, a.currentTime + t + 0.3);
            o.connect(g).connect(a.destination); o.start(a.currentTime + t); o.stop(a.currentTime + t + 0.3);
        });
    } catch {}
};

const ar = document.documentElement.lang === 'ar';
const fmt = P.date_format ?? 'ymd';
const arabDigits = P.digits === 'arab' && ar;
if (fmt !== 'ymd' || arabDigits) {
    const months = Array.from({ length: 12 }, (_, i) => new Intl.DateTimeFormat(ar ? 'ar-SA-u-ca-gregory-nu-latn' : 'en-GB', { month: ar ? 'long' : 'short' }).format(new Date(2000, i, 15)));
    const DATE = /\b(\d{4})-(\d{2})-(\d{2})\b/g;
    const date = (s) => fmt === 'ymd' ? s : s.replace(DATE, (m, y, mo, d) => {
        if (+mo < 1 || +mo > 12 || +d < 1 || +d > 31) return m;
        return fmt === 'dmy' ? `${d}/${mo}/${y}` : `${+d} ${months[+mo - 1]} ${y}`;
    });
    // الفاصلة العشرية وفاصل الآلاف يبقيان (. و,): الفاصلان العربيان ٫ و٬ متشابهان في خط Cairo فيلتبس المبلغ
    const digits = (s) => s.replace(/[0-9]/g, (c) => '٠١٢٣٤٥٦٧٨٩'[c]);
    // لا تنسيق داخل: الحقول والسكربتات، وما عليه data-raw. وتبقى أرقام الرموز لاتينية: نص فيه حروف لاتينية (INV-MAIN-000042، SKU، البريد)
    // أو 8 أرقام متتالية فأكثر (الباركود، والجوال)
    const SKIP = 'script,style,textarea,input,select,option,code,kbd,pre,[contenteditable],[data-raw],svg';
    const SKIP_DIGITS = SKIP + ',.font-mono,[data-code]';
    const isCode = (s) => /[A-Za-z@]/.test(s) || /\d{8,}/.test(s.replace(/[\s-]/g, ''));
    const run = (node) => {
        const p = node.parentElement;
        if (!p || p.closest(SKIP)) return;
        let v = date(node.nodeValue);
        if (arabDigits && !isCode(v) && !p.closest(SKIP_DIGITS)) v = digits(v);
        if (v !== node.nodeValue) node.nodeValue = v;
    };
    const walk = (root) => {
        if (root.nodeType === 3) return run(root);
        if (root.nodeType !== 1) return;
        const w = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
        for (let n = w.nextNode(); n; n = w.nextNode()) run(n);
    };
    const start = () => {
        walk(document.body);
        // المحتوى الذي تضيفه السكربتات لاحقًا (القوائم، والنوافذ، ونقطة البيع)
        new MutationObserver((list) => list.forEach((m) => m.type === 'characterData' ? run(m.target) : m.addedNodes.forEach(walk)))
            .observe(document.body, { childList: true, subtree: true, characterData: true });
    };
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
}
