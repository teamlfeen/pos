{{-- سكربت أمر الشغل المشترك (النافذة وصفحة الأمر): إظهار الحقول حسب النوع، ورسمة السيارة، ومحرر البنود --}}
<script>
    // النوع: يظهر [data-k~=kind] ويتعطل غيره (لا يُرسل)، وتتغير أمثلة الحقول
    function woKind(root, kind) {
        root.querySelectorAll('[data-k]').forEach((el) => (el.hidden = !el.dataset.k.split(' ').includes(kind)));
        root.querySelectorAll('[data-k] input, [data-k] select, [data-k] textarea, input[data-k]').forEach((f) => {
            let off = false;
            for (let a = f; a && a !== root; a = a.parentElement) if (a.dataset?.k && a.hidden) { off = true; break; }
            f.disabled = off;
        });
        root.querySelectorAll('[data-ph-' + kind + ']').forEach((el) => (el.placeholder = el.dataset['ph' + kind[0].toUpperCase() + kind.slice(1)]));
    }

    // رسمة السيارة: النقر يضيف نقطة (نسبة مئوية من المنظر)، ولكل نقطة وصف وحذف، وتُرسل intake[damage][i][v|x|y|note]
    function woCar(el) {
        if (!el || el.dataset.ready) return; el.dataset.ready = 1;
        const NS = 'http://www.w3.org/2000/svg', VIEWS = @json(collect(\App\Models\WorkOrder::VIEWS + \App\Models\WorkOrder::DEVICE_VIEWS)->map(fn ($l) => __($l)));
        let pts = JSON.parse(el.querySelector('[data-car-init]').textContent || '[]');
        const list = el.querySelector('[data-car-list]'), esc = (t) => String(t ?? '').replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
        const draw = () => {
            el.querySelectorAll('svg[data-view]').forEach((svg) => {
                const g = svg.querySelector('[data-pts]'), [x0, y0, w, h] = svg.getAttribute('viewBox').split(' ').map(Number);
                g.innerHTML = '';
                pts.forEach((p, i) => { if (p.v !== svg.dataset.view) return;
                    const x = x0 + p.x * w / 100, y = y0 + p.y * h / 100, c = document.createElementNS(NS, 'g');
                    c.setAttribute('class', 'text-rose-600');
                    c.innerHTML = `<circle cx="${x}" cy="${y}" r="7" fill="currentColor" stroke="none"/><text x="${x}" y="${y + 3.2}" text-anchor="middle" font-size="9" font-weight="700" fill="#fff" stroke="none">${i + 1}</text>`;
                    g.append(c); });
            });
            list.innerHTML = pts.map((p, i) => `<li class="flex items-center gap-2"><span class="grid size-6 shrink-0 place-items-center rounded-full bg-rose-600 text-xs font-bold text-white">${i + 1}</span><span class="w-20 shrink-0 text-xs text-slate-500">${esc(VIEWS[p.v])}</span>
                <input class="input !py-1 min-w-0 flex-1 text-sm" maxlength="120" name="intake[damage][${i}][note]" value="${esc(p.note)}" placeholder="${__('خدش، صدمة، كسر…')}" data-i="${i}">
                <input type="hidden" name="intake[damage][${i}][v]" value="${p.v}"><input type="hidden" name="intake[damage][${i}][x]" value="${p.x}"><input type="hidden" name="intake[damage][${i}][y]" value="${p.y}">
                <button type="button" class="text-slate-400 hover:text-rose-600" data-del="${i}" aria-label="${__('حذف')}">✕</button></li>`).join('');
        };
        el.addEventListener('click', (e) => {
            const del = e.target.closest('[data-del]');
            if (del) { pts.splice(+del.dataset.del, 1); return draw(); }
            const svg = e.target.closest('svg[data-view]'); if (!svg || pts.length >= 40) return;
            // إحداثيات الرسمة نفسها (الرسمة متوسطة داخل إطارها)
            const [x0, y0, w, h] = svg.getAttribute('viewBox').split(' ').map(Number), m = svg.getScreenCTM().inverse();
            const pt = new DOMPoint(e.clientX, e.clientY).matrixTransform(m), clamp = (v) => Math.round(Math.min(100, Math.max(0, v)) * 10) / 10;
            pts.push({v: svg.dataset.view, x: clamp((pt.x - x0) / w * 100), y: clamp((pt.y - y0) / h * 100), note: ''});
            draw(); list.querySelector(`[data-i="${pts.length - 1}"]`)?.focus();
        });
        list.addEventListener('input', (e) => { if (e.target.dataset.i) pts[+e.target.dataset.i].note = e.target.value; });
        el.reset = (p = []) => { pts = p; draw(); };
        draw();
    }

    // البنود: صنف أو خدمة، ووحدة، وكمية، وسعر (يُكتب لمن له صلاحية تعديل السعر، أو للصنف بلا سعر)، والإجمالي
    function woLines(box, lines, {products, canPrice, locked = false, total}) {
        let n = 0;
        const esc = (t) => String(t ?? '').replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c])), fmt = (v) => (+v || 0).toFixed(2);
        const sum = () => {
            let t = 0;
            box.querySelectorAll('[data-line]').forEach((row) => {
                const p = products.find((x) => x.id === +row.querySelector('[data-p]').value), q = +row.querySelector('[data-q]').value || 0;
                const price = row.querySelector('[data-pr]').value !== '' ? +row.querySelector('[data-pr]').value : +row.dataset.base || 0;
                const line = Math.max(0, price * q - (+row.querySelector('[data-d]').value || 0));
                row.querySelector('[data-t]').textContent = p ? fmt(line) : '—'; if (p) t += line;
            });
            if (total) total.textContent = fmt(t);
        };
        const add = (line = null) => {
            const i = n++, row = document.createElement('div');
            row.dataset.line = 1; row.className = 'grid grid-cols-[minmax(0,1fr)_5.5rem_4.5rem_5.5rem_5rem_1.5rem] items-center gap-2 max-sm:grid-cols-[minmax(0,1fr)_4.5rem_5rem_1.5rem]';
            const dis = locked ? 'disabled' : '';
            row.innerHTML = `<select name="items[${i}][product_id]" class="input" data-p data-picker="product" data-picker-add="0" ${dis}><option value="">${__('اختر صنفًا أو خدمة')}</option>${products.map((p) => `<option value="${p.id}">${esc(p.name)}${p.sku ? ' #' + esc(p.sku) : ''}${p.service ? ' · ' + __('خدمة') : ''}</option>`).join('')}</select>
                <select name="items[${i}][unit_id]" class="input max-sm:hidden" data-u aria-label="${__('الوحدة')}" ${dis}></select>
                <input name="items[${i}][quantity]" type="number" min="0.001" step="0.001" value="${line?.quantity ?? 1}" class="input tabular-nums" data-q aria-label="${__('الكمية')}" ${dis}>
                <input name="items[${i}][price]" type="number" min="0" step="0.01" value="${line?.price ?? ''}" class="input tabular-nums" data-pr aria-label="${__('السعر')}" ${dis}>
                <span class="text-end text-sm font-semibold tabular-nums max-sm:hidden" data-t>—</span>
                <input type="hidden" name="items[${i}][discount]" value="${line?.discount ?? 0}" data-d>
                ${locked ? '<span></span>' : `<button type="button" class="text-slate-400 hover:text-rose-600" aria-label="${__('حذف')}" data-x>✕</button>`}`;
            const ps = row.querySelector('[data-p]'), us = row.querySelector('[data-u]'), pr = row.querySelector('[data-pr]');
            if (line) ps.value = line.product_id;
            const fill = (keep) => {
                const p = products.find((x) => x.id === +ps.value);
                us.innerHTML = p ? `<option value="">${esc(p.unit)}</option>` + p.units.map((u) => `<option value="${u.id}">${esc(u.name)}</option>`).join('') : '';
                if (keep && line?.unit_id) us.value = line.unit_id;
                const u = p?.units.find((x) => x.id === +us.value), base = u ? +u.price : +(p?.price ?? 0);
                row.dataset.base = base; pr.placeholder = fmt(base);
                // بلا صلاحية: السعر للصنف الذي بلا سعر فقط
                pr.readOnly = locked || !(canPrice || base <= 0); pr.classList.toggle('opacity-60', pr.readOnly);
                if (pr.readOnly && !locked) pr.value = '';
                sum();
            };
            ps.addEventListener('change', () => fill(false));
            us.addEventListener('change', () => fill(false));
            row.addEventListener('input', sum);
            row.querySelector('[data-x]')?.addEventListener('click', () => { row.remove(); sum(); });
            box.append(row); fill(true);
            window.picker?.enhance(ps);
            return row;
        };
        (lines || []).forEach((l) => add(l));
        return {add, sum, clear: () => { box.innerHTML = ''; sum(); }};
    }

    // أمر التفصيل: حقول المقاس حسب القطعة (intake[measure][values][اسم المقاس])، والتفصيلات من خيارات القالب (اختيار أو كتابة)،
    // ومقاسات العميل المحفوظة تُجلب عند اختياره وتملأ النموذج. setParty(publicId) من نافذة الأمر الجديد
    function woTailor(root) {
        if (!root || root.__tl) return root?.__tl;
        const T = JSON.parse(root.querySelector('[data-tl-tpl]').textContent || '{}'), init = JSON.parse(root.querySelector('[data-tl-init]').textContent || '{}');
        const $ = (s) => root.querySelector(s), tpl = $('[data-tl-template]'), fields = $('[data-tl-fields]'), styles = root.parentElement.querySelector('[data-tl-styles]');
        const saved = $('[data-tl-saved]'), esc = (x) => String(x ?? '').replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
        let list = [], values = {...(init.measure?.values || {})}, chosen = {...(init.style || {})};
        const read = () => fields.querySelectorAll('input[data-f]').forEach((i) => { if (i.value.trim() === '') delete values[i.dataset.f]; else values[i.dataset.f] = i.value.trim(); });
        const readStyles = () => styles?.querySelectorAll('input[data-s]').forEach((i) => { chosen[i.dataset.s] = i.value.trim(); });
        const draw = () => {
            const t = T[tpl.value] || {fields: [], styles: []}, known = t.fields.map((f) => f.k);
            // مقاسات محفوظة بأسماء ليست في القالب الحالي (بعد تعديله) تبقى ظاهرة حتى لا تضيع
            const extra = Object.keys(values).filter((k) => !known.includes(k)).map((k) => ({k, l: k}));
            fields.innerHTML = [...t.fields, ...extra].map((f, n) => `<label class="block min-w-0"><span class="label truncate" title="${esc(f.l)}">${esc(f.l)}</span>
                <input class="input tabular-nums" dir="ltr" inputmode="decimal" maxlength="10" data-f="${esc(f.k)}" name="intake[measure][values][${esc(f.k)}]" value="${esc(values[f.k] ?? '')}" placeholder="${__('سم')}"></label>`).join('');
            if (styles) styles.innerHTML = t.styles.length ? t.styles.map((s, n) => `<div class="min-w-0"><label class="label" for="${root.id || 'tl'}-s${n}">${esc(s.l)}</label>
                <input id="${root.id || 'tl'}-s${n}" class="input" maxlength="60" list="${root.id || 'tl'}-sl${n}" data-s="${esc(s.k)}" name="intake[style][${esc(s.k)}]" value="${esc(chosen[s.k] ?? '')}" placeholder="${__('اختر أو اكتب')}">
                <datalist id="${root.id || 'tl'}-sl${n}">${s.o.map((o) => `<option value="${esc(o.k)}">${o.l !== o.k ? esc(o.l) : ''}</option>`).join('')}</datalist></div>`).join('')
                : `<p class="text-sm text-slate-500 sm:col-span-2">${__('لا خيارات تفصيل لهذه القطعة. اكتبها في «تفصيلات أخرى».')}</p>`;
        };
        root.id ||= 'tl' + Math.random().toString(36).slice(2, 7);
        tpl.addEventListener('change', () => { read(); readStyles(); draw(); });
        fields.addEventListener('input', read);
        const fill = (m) => {
            $('[data-tl-id]').value = m?.id ?? ''; $('[data-tl-person]').value = m?.person ?? ''; $('[data-tl-notes]').value = m?.notes ?? '';
            values = {...(m?.measures || {})};
            if (m && T[m.template]) tpl.value = m.template;
            draw();
        };
        saved.addEventListener('change', () => fill(list.find((x) => String(x.id) === saved.value) || null));
        const setParty = async (pid) => {
            list = []; saved.innerHTML = `<option value="">${__('— مقاس جديد —')}</option>`;
            $('[data-tl-saved-box]').hidden = $('[data-tl-save-box]').hidden = !pid;
            $('[data-tl-save]').disabled = !pid;
            if (!pid) return;
            try {
                const r = await fetch(root.dataset.url.replace('__P__', encodeURIComponent(pid)), {headers: {Accept: 'application/json'}});
                list = r.ok ? await r.json() : [];
            } catch { list = []; }
            saved.insertAdjacentHTML('beforeend', list.map((x) => `<option value="${x.id}">${esc(x.title)} · ${esc(x.updated)}</option>`).join(''));
            $('[data-tl-saved-box]').hidden = !list.length;
            const cur = $('[data-tl-id]').value;
            if (cur && list.some((x) => String(x.id) === cur)) saved.value = cur;
        };
        const reset = () => { values = {}; chosen = {}; tpl.selectedIndex = 0; $('[data-tl-id]').value = ''; saved.value = ''; draw(); };
        draw();
        setParty(root.dataset.party || '');
        return (root.__tl = {setParty, reset});
    }
</script>
