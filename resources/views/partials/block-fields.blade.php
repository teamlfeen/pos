{{-- حقول محرر الأقسام (TAS-2837، ومشتركة مع المحرر المرئي للمتجر TAS-3757): تعريف حقول كل نوع، وقسم جديد، ورسم الحقل الواحد.
     الاستعمال: const BF = blockFields({O, L, lang: () => lang, imgUrl}) ثم BF.field(…) وBF.fresh(type)… --}}
<script>
    window.blockFields ??= ({O, L, lang: curLang, imgUrl}) => {
        const rid = () => Math.random().toString(36).slice(2, 10).padEnd(8, '0');
        const T = ['text', 'textarea', 'rich']; // حقول مترجمة
        const opt = (o) => Object.entries(o);
        const F = {
            hero: [['title', 'text'], ['text', 'textarea'], ['button', 'text'], ['link', 'link'], ['image', 'image'], ['height', 'select', O.pads]],
            rich: [['title', 'text'], ['text', 'rich']],
            image_text: [['title', 'text'], ['text', 'rich'], ['button', 'text'], ['link', 'link'], ['image', 'image'], ['side', 'select', { start: L.sideStart, end: L.sideEnd }]],
            features: [['title', 'text'], ['text', 'textarea'], ['cols', 'select', { 2: '2', 3: '3', 4: '4' }], ['items', 'items', [['icon', 'icon'], ['title', 'text'], ['text', 'textarea']]]],
            steps: [['title', 'text'], ['text', 'textarea'], ['layout', 'select', O.tl.layout], ['marker', 'select', O.tl.marker], ['shape', 'select', O.tl.shape], ['size', 'select', O.tl.size],
                ['line', 'select', O.tl.line], ['tone', 'select', O.tl.tone], ['tone_hex', 'hex', null, b => b.tone === 'custom'],
                ['items', 'items', [['icon', 'icon'], ['tag', 'text'], ['title', 'text'], ['text', 'textarea'], ['link', 'link']]]],
            faq: [['title', 'text'], ['items', 'items', [['q', 'text'], ['a', 'textarea']]]],
            products: [['title', 'text'], ['source', 'select', O.sources], ['category', 'cat'], ['products', 'picked'], ['limit', 'select', { 4: '4', 8: '8', 12: '12' }], ['button', 'text'], ['link', 'link']],
            cta: [['title', 'text'], ['text', 'textarea'], ['button', 'text'], ['link', 'link']],
            stats: [['title', 'text'], ['items', 'items', [['value', 'plain'], ['label', 'text']]]],
            loyalty: [['title', 'text'], ['text', 'textarea'], ['tiers', 'check']],
            countdown: [['title', 'text'], ['text', 'textarea'], ['ends_at', 'datetime'], ['after', 'select', O.afterEnd], ['ended', 'text', null, b => b.after !== 'hide'], ['button', 'text'], ['link', 'link']],
            testimonials: [['title', 'text'], ['source', 'select', O.reviewSources], ['limit', 'select', { 3: '3', 6: '6', 9: '9' }, b => b.source === 'reviews'], ['hint', 'hint', L.reviewsHint, b => b.source === 'reviews'],
                ['items', 'items', [['text', 'textarea'], ['name', 'text'], ['rating', 'select', { 5: '★★★★★', 4: '★★★★', 3: '★★★' }]], b => b.source !== 'reviews']],
            sticky_buy: [['product', 'product'], ['text', 'text'], ['button', 'text'], ['hint', 'hint', L.stickyHint]],
            subscribe: [['title', 'text'], ['text', 'textarea'], ['button', 'text'], ['done', 'text'], ['hint', 'hint', L.subscribeHint]],
            // قسما «صور» و«فاصل» (TAS-3757)
            gallery: [['title', 'text'], ['cols', 'select', { 1: '1', 2: '2', 3: '3', 4: '4' }], ['shape', 'select', O.shapes], ['items', 'items', [['image', 'image'], ['caption', 'text'], ['link', 'link']]]],
            divider: [['rule', 'select', O.lines], ['height', 'select', O.pads]],
        };
        const fresh = (type) => {
            const b = { type, id: rid(), style: { bg: '', align: ['hero', 'cta'].includes(type) ? 'center' : 'start', pad: 'md' } };
            if (F[type].some(f => f[1] === 'items')) b.items = [{}];
            if (type === 'products') Object.assign(b, { source: 'best', limit: 4, products: [] });
            if (type === 'features') b.cols = 3;
            if (type === 'steps') Object.assign(b, { layout: 'auto', marker: 'icon_number', shape: 'circle', size: 'md', line: 'dashed', tone: 'brand' });
            if (type === 'hero') Object.assign(b, { height: 'md', style: { ...b.style, bg: 'soft' } });
            if (type === 'loyalty') b.tiers = true;
            if (['countdown', 'subscribe', 'testimonials'].includes(type)) b.style.align = 'center';
            if (type === 'countdown') { const d = new Date(Date.now() + 3 * 864e5); Object.assign(b, { ends_at: d.toISOString().slice(0, 10) + 'T23:59', after: 'message', style: { ...b.style, bg: 'dark' } }); }
            if (type === 'testimonials') Object.assign(b, { source: 'manual', limit: 3, items: [{ rating: 5 }] });
            if (type === 'gallery') Object.assign(b, { cols: 3, shape: 'square' });
            if (type === 'divider') Object.assign(b, { rule: 'line', height: 'sm' });
            return b;
        };
        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
        const key = (k, kind) => T.includes(kind) && curLang() === 'en' ? k + '_en' : k;
        const tx = (o, k) => (curLang() === 'en' && o?.[k + '_en']) || o?.[k];
        const summary = (b) => tx(b, 'title') || tx(b.items?.[0], 'title') || tx(b.items?.[0], 'q') || tx(b, 'text')?.slice(0, 40) || L.untitled;

        // حقل واحد: path = مسار القيمة داخل القسم (title، items.0.q…)
        function field(path, [k, kind, extra, when], obj) {
            if (when && ! when(obj)) return '';
            const name = key(k, kind), v = obj[name] ?? '', id = 'f' + path.replace(/\W/g, '_') + name;
            const label = `<label class="label" for="${id}">${esc(L[k] || k)}${T.includes(kind) && curLang() === 'en' ? ' (EN)' : ''}</label>`;
            const dir = curLang() === 'en' && T.includes(kind) ? 'dir="ltr"' : '';
            const data = `data-path="${path}" data-key="${name}"`;
            switch (kind) {
                case 'text': case 'plain': return `<div>${label}<input id="${id}" class="input" ${dir} ${data} value="${esc(v)}" maxlength="${k === 'button' ? 40 : 200}"></div>`;
                case 'textarea': return `<div class="sm:col-span-2">${label}<textarea id="${id}" class="input" rows="3" ${dir} ${data}>${esc(v)}</textarea></div>`;
                case 'rich': return `<div class="sm:col-span-2">${label}<textarea id="${id}" class="input font-mono text-sm" rows="7" ${dir} ${data}>${esc(v)}</textarea><p class="mt-1 text-xs text-slate-500">${esc(L.richHint)}</p></div>`;
                case 'link': return `<div>${label}<input id="${id}" class="input" dir="ltr" list="pgLinks" ${data} value="${esc(v)}" placeholder="/products"><p class="mt-1 text-xs text-slate-500">${esc(L.linkHint)}</p></div>`;
                case 'select': return `<div>${label}<select id="${id}" class="input" ${data}>${opt(extra).map(([o, t]) => `<option value="${o}" ${String(v) === String(o) ? 'selected' : ''}>${esc(t)}</option>`).join('')}</select></div>`;
                case 'hex': return `<div>${label}<input id="${id}" type="color" class="h-10 w-full cursor-pointer rounded-lg border border-slate-200 dark:border-slate-700" ${data} value="${esc(v || '#0f766e')}"></div>`;
                case 'datetime': return `<div>${label}<input id="${id}" type="datetime-local" class="input" dir="ltr" ${data} value="${esc(v)}"></div>`;
                case 'hint': return `<p class="rounded-lg bg-slate-100 px-3 py-2 text-xs text-slate-600 sm:col-span-2 dark:bg-slate-800 dark:text-slate-300">${esc(extra)}</p>`;
                case 'product': return `<div class="sm:col-span-2">${label}<select id="${id}" class="input" ${data}><option value="">—</option>${O.products.map(p => `<option value="${p.id}" ${v === p.id ? 'selected' : ''}>${esc(p.name)}</option>`).join('')}</select></div>`;
                case 'check': return `<label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" ${data} ${v ? 'checked' : ''}>${esc(L[k])}</label>`;
                case 'icon': {
                    const svg = O.icons.find(i => i.key === v)?.svg;
                    return `<div>${label}<div class="flex items-center gap-2"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-slate-100 dark:bg-slate-800">${svg ? `<svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">${svg}</svg>` : ''}</span><select id="${id}" class="input" ${data}><option value="">${esc(L.none)}</option>${O.icons.map(i => `<option value="${i.key}" ${v === i.key ? 'selected' : ''}>${esc(i.label)}</option>`).join('')}</select></div></div>`;
                }
                case 'cat': return obj.source !== 'category' ? '' : `<div>${label}<select id="${id}" class="input" ${data}><option value="">—</option>${O.cats.map(c => `<option value="${c.id}" ${v === c.id ? 'selected' : ''}>${esc(c.name)}</option>`).join('')}</select></div>`;
                case 'picked': {
                    if (obj.source !== 'picked') return '';
                    const sel = obj.products || [];
                    return `<div class="sm:col-span-2">${label}<input type="search" class="input mb-1 h-9 text-sm" placeholder="${esc(L.search)}" data-filter-for="${id}"><select id="${id}" multiple size="6" class="input h-auto" ${data} data-multi>${O.products.map(p => `<option value="${p.id}" ${sel.includes(p.id) ? 'selected' : ''}>${esc(p.name)}</option>`).join('')}</select><p class="mt-1 text-xs text-slate-500">${esc(L.chosen.replace(':n', sel.length))} · Ctrl/⌘</p></div>`;
                }
                case 'image': {
                    const u = imgUrl(v);
                    return `<div class="sm:col-span-2">${label}<div class="flex items-center gap-3"><span class="flex h-16 w-24 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-slate-100 text-xs text-slate-400 dark:bg-slate-800">${u ? `<img src="${u}" alt="" class="h-full w-full object-cover">` : esc(L.noImage)}</span><label class="btn btn-ghost h-9 cursor-pointer px-3 text-xs">${esc(L.upload)}<input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" ${data} data-upload data-crop="1600x900,1200x1200,1600x600,900x1200" data-crop-clear data-crop-title="${esc(L.cropTitle)}"></label>${u ? `<button type="button" class="text-xs text-rose-600 underline" data-clear="${path}" data-clear-key="${name}">${esc(L.remove)}</button>` : ''}</div></div>`;
                }
            }
            return '';
        }

        function styleFields(b, i) {
            const s = b.style, p = i + '.style';
            return `<div class="grid gap-3 rounded-xl bg-slate-50 p-3 sm:col-span-2 sm:grid-cols-2 dark:bg-slate-800/50">
                ${field(p, ['bg', 'select', O.bgs], s)}
                ${s.bg === 'custom' ? `<div><label class="label">${esc(L.bg_color)}</label><input type="color" class="h-10 w-full cursor-pointer rounded-lg border border-slate-200 dark:border-slate-700" data-path="${p}" data-key="bg_color" value="${s.bg_color || '#f1f5f9'}"></div>` : ''}
                <div><label class="label">${esc(L.color)}</label><div class="flex items-center gap-2"><label class="flex items-center gap-1.5 text-xs"><input type="checkbox" data-color-toggle="${i}" ${s.color ? 'checked' : ''}>${esc(L.customColor)}</label>${s.color ? `<input type="color" class="h-9 w-16 cursor-pointer rounded-lg border border-slate-200 dark:border-slate-700" data-path="${p}" data-key="color" value="${s.color}">` : ''}</div></div>
                ${field(p, ['align', 'select', O.aligns], s)}
                ${field(p, ['pad', 'select', O.pads], s)}
            </div>`;
        }

        return {F, T, opt, rid, fresh, esc, key, tx, summary, field, styleFields};
    };
</script>
