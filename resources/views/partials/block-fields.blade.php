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
            // المشهد بالتمرير (TAS-4253): المراحل عناصره، والزر يظهر في آخره
            scene: [['hint', 'hint', L.sceneHint], ['frames', 'scene'], ['frames_mobile', 'scene'], ['title', 'text'], ['text', 'textarea'], ['length', 'select', O.scene.lengths], ['dir', 'select', O.scene.dirs], ['fit', 'select', O.scene.fits],
                ['spot', 'select', O.scene.spots], ['dim', 'check'], ['bar', 'check'], ['ticker', 'text'], ['button', 'text'], ['link', 'link'], ['items', 'items', [['title', 'text'], ['text', 'textarea'], ['product', 'product'], ['more', 'multi', null, it => !! it.product]]]],
            // الصورة التفاعلية (TAS-4256): النقاط تُوضع بالنقر على الصورة، وكل نقطة منتج أو عنوان ونص ورابط
            hotspots: [['title', 'text'], ['text', 'textarea'], ['image', 'image'], ['spots', 'spots'], ['list', 'select', O.spotLists],
                ['items', 'items', [['x', 'spotpos'], ['product', 'product'], ['title', 'text'], ['text', 'textarea'], ['link', 'link']]]],
            // اصنع طلبك (TAS-4258): رف منتجات ووعاء بخانات وعرض للمجموع، وزر يضيف الوعاء كله إلى السلة
            builder: [['hint', 'hint', L.builderHint], ['title', 'text'], ['text', 'textarea'], ['stage', 'select', O.builder.stages], ['shape', 'select', O.builder.shapes], ['slots', 'select', O.builder.slots], ['till', 'select', O.builder.tills],
                ['fill', 'select', O.builder.fills], ['source', 'select', O.sources], ['category', 'cat'], ['products', 'picked'], ['button', 'text']],
            // الرف الدوّار (TAS-4276): منتجات على رف منحنٍ يدور، والزر أسفل القسم
            shelf: [['hint', 'hint', L.shelfHint], ['title', 'text'], ['text', 'textarea'], ['source', 'select', O.sources], ['category', 'cat'], ['products', 'picked'],
                ['deco', 'select', O.shelf.decos], ['auto', 'select', O.shelf.autos], ['button', 'text'], ['link', 'link']],
        };
        let armed = null; // رقم النقطة التي ينتظر موضعها الجديد نقرة على الصورة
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
            if (type === 'hotspots') Object.assign(b, { items: [], list: 'side' });
            if (type === 'builder') Object.assign(b, { source: 'best', products: [], stage: 'counter', shape: 'gift', slots: 6, till: 'register', fill: 'full', style: { ...b.style, align: 'center' } });
            if (type === 'shelf') Object.assign(b, { source: 'best', products: [], deco: 'none', auto: 5, style: { ...b.style, bg: 'dark', align: 'center' } });
            if (type === 'scene') Object.assign(b, { frames: [], frames_mobile: [], length: 'md', dir: 'v', fit: 'cover', spot: 'bottom', dim: true, bar: true, style: { ...b.style, align: 'center' } });
            return b;
        };
        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
        const key = (k, kind) => T.includes(kind) && curLang() === 'en' ? k + '_en' : k;
        const tx = (o, k) => (curLang() === 'en' && o?.[k + '_en']) || o?.[k];
        const summary = (b) => tx(b, 'title') || (b.type === 'hotspots' && b.items?.length ? (O.products.find(p => p.id === b.items[0].product)?.name || '') : '') || tx(b.items?.[0], 'title') || tx(b.items?.[0], 'q') || tx(b, 'text')?.slice(0, 40) || L.untitled;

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
                case 'scene': {
                    const n = (v || []).length, u = n ? imgUrl(v[Math.floor(n / 2)]) : null;
                    return `<div class="sm:col-span-2" data-scene-field>${label}<div class="flex items-center gap-3"><span class="relative flex h-16 w-28 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-slate-100 text-xs text-slate-400 dark:bg-slate-800">${u ? `<img src="${u}" alt="" class="h-full w-full object-cover"><span class="absolute bottom-1 end-1 rounded bg-black/70 px-1.5 py-0.5 text-[10px] font-semibold text-white tabular-nums">${esc(L.frameCount.replace(':n', n))}</span>` : esc(L.noImage)}</span><span class="flex min-w-0 flex-col items-start gap-1"><label class="btn btn-ghost h-9 cursor-pointer px-3 text-xs">${esc(n ? L.replaceVideo : L.pickVideo)}<input type="file" accept="video/mp4,video/webm,video/quicktime,image/jpeg,image/png,image/webp" multiple class="sr-only" ${data} data-upload data-scene></label><span class="text-xs text-slate-500 tabular-nums" data-scene-status></span></span>${n ? `<button type="button" class="text-xs text-rose-600 underline" data-clear="${path}" data-clear-key="${name}">${esc(L.clearScene)}</button>` : ''}</div></div>`;
                }
                case 'spots': {
                    const u = imgUrl(obj.image);
                    if (! u) return `<p class="rounded-lg bg-slate-100 px-3 py-2 text-xs text-slate-600 sm:col-span-2 dark:bg-slate-800 dark:text-slate-300">${esc(L.spotsNeedImage)}</p>`;
                    const dots = (obj.items || []).map((it, j) => `<span class="pointer-events-none absolute grid h-7 w-7 -translate-x-1/2 -translate-y-1/2 place-items-center rounded-full text-xs font-bold shadow-lg ring-2 ${armed === j ? 'bg-amber-400 text-slate-900 ring-white' : 'bg-white text-slate-900 ring-slate-900/70'}" style="left:${+it.x || 50}%;top:${+it.y || 50}%">${j + 1}</span>`).join('');
                    return `<div class="sm:col-span-2">${label}<button type="button" class="relative block w-full cursor-crosshair overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700" data-spots-pad aria-label="${esc(L.spotsHint)}"><img src="${u}" alt="" class="pointer-events-none block h-auto w-full select-none" draggable="false">${dots}</button>`
                        + `<p class="mt-1 text-xs ${armed !== null ? 'font-semibold text-amber-700 dark:text-amber-300' : 'text-slate-500'}">${esc(armed !== null ? L.spotsMove.replace(':n', armed + 1) : L.spotsHint)}</p></div>`;
                }
                case 'multi': {
                    // اختيار عدة منتجات بلا شرط المصدر (منتجات المرحلة الأخرى في المشهد)
                    const sel = obj[k] || [];
                    return `<div class="sm:col-span-2">${label}<input type="search" class="input mb-1 h-9 text-sm" placeholder="${esc(L.search)}" data-filter-for="${id}"><select id="${id}" multiple size="5" class="input h-auto" ${data} data-multi>${O.products.filter(p => p.id !== obj.product).map(p => `<option value="${p.id}" ${sel.includes(p.id) ? 'selected' : ''}>${esc(p.name)}</option>`).join('')}</select><p class="mt-1 text-xs text-slate-500">${esc(L.chosen.replace(':n', sel.length))} · Ctrl/⌘</p></div>`;
                }
                case 'spotpos': {
                    const j = +path.split('.').pop();
                    return `<div class="flex items-center gap-2 text-xs sm:col-span-2"><span class="grid h-6 w-6 place-items-center rounded-full bg-slate-900 font-bold text-white dark:bg-white dark:text-slate-900">${j + 1}</span><span class="flex-1 font-semibold">${esc(L.spotAt.replace(':n', j + 1))}</span>`
                        + `<button type="button" class="btn btn-ghost !h-7 !px-2.5 text-xs ${armed === j ? 'ring-2 ring-amber-400' : ''}" data-spot-arm="${j}">${esc(armed === j ? L.spotMoving : L.spotMove)}</button></div>`;
                }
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
                ${b.type !== 'scene' && F[b.type].some(f => f[0] === 'title') ? field(p, ['anim', 'select', O.anims], s) : ''}
                ${s.anim === 'rotate' ? `<div class="sm:col-span-2">${field(String(i), ['words', 'text'], b)}<p class="mt-1 text-xs text-slate-500">${esc(L.wordsHint)}</p></div>` : ''}
            </div>`;
        }

        /**
         * النقر في محرر الصورة التفاعلية: على الصورة يضع نقطة جديدة (أو ينقل النقطة المنتظرة)، وزر «تحريك» ينتظر نقرة الموضع.
         * يُرجع true إن عالج النقرة، فيعيد المحرر الرسم ويحفظ.
         */
        function spot(blk, ev, btn) {
            const d = btn.dataset;
            if (d.spotArm !== undefined) { armed = armed === +d.spotArm ? null : +d.spotArm; return true; }
            if (d.spotsPad === undefined) return false;
            const r = btn.getBoundingClientRect(), pct = (v) => Math.round(Math.min(98, Math.max(2, v * 100)) * 10) / 10;
            const at = { x: pct((ev.clientX - r.left) / r.width), y: pct((ev.clientY - r.top) / r.height) };
            blk.items ||= [];
            if (armed !== null && blk.items[armed]) Object.assign(blk.items[armed], at);
            else if (blk.items.length < 12) blk.items.push(at);
            armed = null;
            return true;
        }

        return {F, T, opt, rid, fresh, esc, key, tx, summary, field, styleFields, spot};
    };

    /**
     * إطارات المشهد بالتمرير (TAS-4253): من الفيديو تُستخرج في المتصفح بالتقديم إطارًا إطارًا على canvas (بلا ffmpeg على الخادم)،
     * ومن الصور تُرتب بأسمائها (حتى 12 صورة تصير مراحل بحركة، وأكثر منها إطارات كما هي)، ثم تُرفع دفعات بترتيبها. يُرجع مسارات الإطارات، أو يرمي خطأ.
     */
    window.sceneFrames ??= async (files, {url, csrf, max = 150, batch = 12, aspect = 16 / 9, progress = () => {}}) => {
        files = [...files];
        const video = files.find(f => f.type.startsWith('video/'));
        const images = files.filter(f => f.type.startsWith('image/')).sort((a, b) => a.name.localeCompare(b.name, undefined, { numeric: true }));
        // صور قليلة (حتى 12) = صورة لكل مرحلة تُصنع منها حركة، وأكثر منها = إطارات متتابعة كما هي
        const frames = video ? await extractFrames(video, Math.min(max, 120), p => progress('extract', p))
            : images.length >= 2 && images.length <= 12 ? await photoFrames(images, Math.min(max, 120), p => progress('extract', p))
            : images.slice(0, max);
        if (frames.length < 2) throw new Error('frames');
        const paths = [];
        for (let i = 0; i < frames.length; i += batch) {
            const fd = new FormData();
            frames.slice(i, i + batch).forEach((f, j) => fd.append('frames[]', f, f.name || `f${i + j}.${f.type.split('/')[1]}`));
            const r = await fetch(url, { method: 'POST', body: fd, headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' } });
            if (! r.ok) throw new Error('upload');
            paths.push(...(await r.json()).paths);
            progress('upload', paths.length / frames.length);
        }
        return paths;

        // 12 إطارًا لكل ثانية (بين 24 و120)، وأطول ضلع 1280 بكسل، وWebP إن دعمه المتصفح وإلا JPEG
        async function extractFrames(file, cap, onp) {
            const v = document.createElement('video'), src = URL.createObjectURL(file);
            Object.assign(v, { muted: true, playsInline: true, preload: 'auto', src });
            try {
                await new Promise((ok, no) => { v.onloadeddata = ok; v.onerror = no; });
                const d = v.duration;
                if (! isFinite(d) || d <= 0 || ! v.videoWidth) throw new Error('video');
                const n = Math.max(24, Math.min(cap, Math.round(d * 12))), k = Math.min(1, 1280 / Math.max(v.videoWidth, v.videoHeight));
                const c = document.createElement('canvas');
                c.width = Math.round(v.videoWidth * k); c.height = Math.round(v.videoHeight * k);
                const ctx = c.getContext('2d'), type = c.toDataURL('image/webp').startsWith('data:image/webp') ? 'image/webp' : 'image/jpeg';
                const out = [];
                for (let i = 0; i < n; i++) {
                    const t = Math.min(d - 0.05, 0.02 + i * (d - 0.07) / (n - 1));
                    await new Promise((ok, no) => { const to = setTimeout(no, 8000); v.onseeked = () => { clearTimeout(to); ok(); }; v.currentTime = t; });
                    ctx.drawImage(v, 0, 0, c.width, c.height);
                    out.push(await new Promise(ok => c.toBlob(ok, type, 0.8)));
                    onp((i + 1) / n);
                }
                return out;
            } finally { URL.revokeObjectURL(src); }
        }

        // صور المراحل (طلب حسن #14): الأولى للعنوان ثم صورة لكل مرحلة، تُرفع بدقتها (أطول ضلع حتى 2560 بكسل) بلا قص ولا تقريب،
        // والمتجر يرسم منها حيًّا التقريب الهادئ والذوبان بينها مع التمرير، فتبقى واضحة على أي شاشة وأخف من مئات الإطارات.
        async function photoFrames(list, cap, onp) {
            const out = [];
            for (const [i, f] of list.entries()) {
                const src = URL.createObjectURL(f);
                let img;
                try { img = await new Promise((ok, no) => { const im = new Image(); im.onload = () => ok(im); im.onerror = no; im.src = src; }); } catch (e) { throw new Error('image'); }
                const k = Math.min(1, 2560 / Math.max(img.naturalWidth, img.naturalHeight)), c = document.createElement('canvas');
                c.width = Math.round(img.naturalWidth * k); c.height = Math.round(img.naturalHeight * k);
                c.getContext('2d').drawImage(img, 0, 0, c.width, c.height); URL.revokeObjectURL(src);
                const type = c.toDataURL('image/webp').startsWith('data:image/webp') ? 'image/webp' : 'image/jpeg';
                out.push(await new Promise(ok => c.toBlob(ok, type, 0.88)));
                onp((i + 1) / list.length);
            }
            return out;
        }
    };

    /** حقل المشهد في المحرر: يعرض التقدم في الحقل نفسه، ويضع الإطارات في القسم ثم يستدعي done */
    window.sceneUpload ??= async (input, obj, {url, csrf, L, max, done}) => {
        const status = input.closest('[data-scene-field]')?.querySelector('[data-scene-status]'), btn = input.closest('label');
        const say = (s) => { if (status) status.textContent = s; };
        btn.classList.add('pointer-events-none', 'opacity-60');
        try {
            obj[input.dataset.key] = await window.sceneFrames(input.files, { url, csrf, max, aspect: input.dataset.key === 'frames_mobile' ? 9 / 16 : 16 / 9, progress: (stage, p) => say((stage === 'extract' ? L.extracting : L.uploadingFrames).replace(':p', Math.round(p * 100))) });
            done();
        } catch (e) {
            btn.classList.remove('pointer-events-none', 'opacity-60'); say('');
            window.toast ? window.toast(L.sceneFail, 'error') : alert(L.sceneFail);
        }
    };
</script>
