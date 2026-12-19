{{--
    VariantPicker (TAS-2872): يربط صفوف الخيارات (store.variant-options) بقائمة المتغيرات [{id, vals: {خيار: قيمة}, stock}].
    النقر على قيمة يختار التركيبة نفسها مع القيم الأخرى المختارة، وإلا الأقرب المتوفر بهذه القيمة. ويطلي الحالة:
    المختار، والنافد مشطوب (data-out)، وغير الموجود باهت (data-none)، و«آخر قطعة» عند stock = 1.
--}}
<script>
    window.VariantPicker = {
        bind(root, variants, onPick) {
            const avail = v => v.stock === null || v.stock > 0;
            const same = (a, b) => Object.keys(a).every(k => a[k] === b[k]);
            let cur = null;
            const paint = v => {
                cur = v;
                root.querySelectorAll('[data-opt-val]').forEach(b => {
                    const name = b.dataset.optName, val = b.dataset.optVal, want = {...v.vals, [name]: val};
                    const m = variants.find(x => same(want, x.vals));
                    b.setAttribute('aria-checked', v.vals[name] === val ? 'true' : 'false');
                    b.toggleAttribute('data-none', !m);
                    b.toggleAttribute('data-out', !!m && !avail(m));
                });
                root.querySelectorAll('[data-opt-row]').forEach(r => { const s = r.querySelector('[data-opt-sel]'); if (s) s.textContent = v.vals[r.dataset.optRow] || ''; });
                root.querySelector('[data-last-piece]')?.classList.toggle('hidden', v.stock !== 1);
            };
            root.addEventListener('click', e => {
                const b = e.target.closest('[data-opt-val]');
                if (!b) return;
                const name = b.dataset.optName, val = b.dataset.optVal, want = {...cur.vals, [name]: val};
                const score = x => Object.keys(want).filter(k => x.vals[k] === want[k]).length + (avail(x) ? .5 : 0);
                const v = variants.find(x => same(want, x.vals)) || variants.filter(x => x.vals[name] === val).sort((a, c) => score(c) - score(a))[0];
                if (v) { paint(v); onPick(v); }
            });
            return {paint};
        },
    };
    // دليل المقاسات: يفتح النافذة، ومبدّل سم/إنش يحوّل كل رقم في أعمدة القياس
    document.addEventListener('click', e => {
        if (e.target.closest('[data-open-guide]')) document.getElementById('sizeGuide')?.showModal();
        const u = e.target.closest('[data-guide-unit]');
        if (!u) return;
        const box = u.closest('dialog, [data-guide]'), inch = u.dataset.guideUnit === 'in';
        box.querySelectorAll('[data-guide-unit]').forEach(x => x.setAttribute('aria-pressed', x === u ? 'true' : 'false'));
        box.querySelectorAll('[data-cm]').forEach(td => { td.textContent = inch ? td.dataset.cm.replace(/\d+(?:\.\d+)?/g, n => String(Math.round(n / 2.54 * 10) / 10)) : td.dataset.cm; });
        box.querySelectorAll('[data-unit]').forEach(s => { s.textContent = '(' + (inch ? @js(__('إنش')) : @js(__('سم'))) + ')'; });
    });
</script>
