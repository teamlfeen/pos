{{-- خيارات التصميم في المتجر (TAS-3757): الأرقام العربية في الأسعار والكميات، وحماية المحتوى من النسخ والحفظ.
     تُقرأ من خصائص html، فيبدّلها المحرر المرئي فورًا في المعاينة --}}
<script>
    (() => {
        const h = document.documentElement, AR = '٠١٢٣٤٥٦٧٨٩';
        // الأرقام في الأسعار والكميات فقط (أرقام الجوال والرموز تبقى كما هي)
        const SEL = '.tabular-nums, [data-card-price], [data-price]';
        const conv = (root) => {
            if (!h.hasAttribute('data-opt-digits')) return;
            (root.matches?.(SEL) ? [root] : []).concat([...(root.querySelectorAll?.(SEL) || [])]).forEach(el => {
                if (el.closest('input, textarea, [dir=ltr][inputmode], [data-latin]')) return;
                const w = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
                for (let n; (n = w.nextNode());) { if (/[0-9]/.test(n.nodeValue)) n.nodeValue = n.nodeValue.replace(/[0-9]/g, d => AR[d]); }
            });
        };
        let queued = false;
        const run = () => { queued = false; conv(document.body); };
        new MutationObserver(() => { if (!queued && h.hasAttribute('data-opt-digits')) { queued = true; requestAnimationFrame(run); } })
            .observe(document.documentElement, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['data-opt-digits'] });
        document.addEventListener('DOMContentLoaded', run); run();
        // حماية المحتوى: لا قائمة الزر الأيمن ولا سحب الصور ولا النسخ، إلا في الحقول. لا تعمل داخل المحرر المرئي ليبقى التحرير مريحًا
        const free = (e) => !h.hasAttribute('data-opt-protect') || {{ \Illuminate\Support\Js::from((bool) \App\Services\StoreThemes::editing()) }} || e.target.closest?.('input, textarea, select, [contenteditable]');
        ['contextmenu', 'copy', 'cut', 'dragstart'].forEach(t => document.addEventListener(t, e => { if (!free(e)) e.preventDefault(); }));
    })();
</script>
