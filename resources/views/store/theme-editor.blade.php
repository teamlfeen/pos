{{-- سكربت المحرر المرئي داخل معاينة المتجر (TAS-3757): يُحمَّل فقط مع رمز محرر صالح.
     يعلّم القسم تحت المؤشر، ويعرض فوق القسم المختار شريط أدوات (تعديل، إخفاء، تحريك، تكرار، إضافة، حذف) يرسل أوامره إلى المحرر،
     ويطبّق الأنماط الجديدة فورًا دون إعادة تحميل، ويبقي رمز المحرر في روابط المتجر --}}
@php
    $edParent = preg_replace('#^(https?://[^/]+).*$#', '$1', (string) config('app.url'));
    $edL = ['edit' => __('تعديل'), 'hide' => __('إخفاء'), 'up' => __('نقل لأعلى'), 'down' => __('نقل لأسفل'), 'dup' => __('تكرار'), 'add' => __('إضافة عنصر بعده'), 'del' => __('حذف'),
        'header' => __('رأس الصفحة'), 'footer' => __('تذييل الصفحة'), 'main' => __('محتوى الصفحة')];
@endphp
<style>
    #lfe-hov, #lfe-sel { position: fixed; z-index: 2147483000; pointer-events: none; border-radius: 6px; display: none }
    #lfe-hov { outline: 2px dashed rgb(100 116 139 / .9); outline-offset: -2px }
    #lfe-sel { outline: 2px solid #0f172a; outline-offset: -2px; box-shadow: 0 0 0 4px rgb(255 255 255 / .6) }
    .dark #lfe-sel { outline-color: #f8fafc; box-shadow: 0 0 0 4px rgb(15 23 42 / .6) }
    #lfe-sel .lfe-tag { position: absolute; inset-inline-start: 0; top: -34px; max-width: 60%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; background: #0f172a; color: #fff; font: 600 12px/1 system-ui, sans-serif; padding: 6px 10px; border-radius: 999px }
    #lfe-sel .lfe-bar { position: absolute; top: -44px; inset-inline-end: 0; display: flex; gap: 2px; background: #fff; color: #0f172a; border: 1px solid #e2e8f0; border-radius: 10px; padding: 3px; pointer-events: auto; box-shadow: 0 6px 20px rgb(15 23 42 / .15) }
    #lfe-sel.lfe-in .lfe-tag { top: 8px; inset-inline-start: 8px } #lfe-sel.lfe-in .lfe-bar { top: 8px; inset-inline-end: 8px }
    #lfe-sel .lfe-bar button { width: 32px; height: 32px; display: grid; place-items: center; border-radius: 7px; background: none; border: 0; color: inherit; cursor: pointer }
    #lfe-sel .lfe-bar button:hover, #lfe-sel .lfe-bar button:focus-visible { background: #f1f5f9; outline: none }
    #lfe-sel .lfe-bar button[data-act=del] { color: #be123c }
    #lfe-sel .lfe-bar svg { width: 17px; height: 17px }
</style>
<div id="lfe-hov" aria-hidden="true"></div>
<div id="lfe-sel"><span class="lfe-tag"></span><div class="lfe-bar" role="toolbar"></div></div>
<script>
    (() => {
        const P = {{ \Illuminate\Support\Js::from($edParent) }}, L = {{ \Illuminate\Support\Js::from($edL) }}, ED = {{ \Illuminate\Support\Js::from($themeEdit['token']) }}, DEV = new URLSearchParams(location.search).get('device') || '';
        const send = (m) => { try { parent.postMessage({ src: 'lfeen-editor', ...m }, P); } catch (e) {} try { if (P !== location.origin) parent.postMessage({ src: 'lfeen-editor', ...m }, location.origin); } catch (e) {} };
        const icon = { edit: 'M4 20h4L19 9l-4-4L4 16v4zM14 6l4 4', hide: 'M3 3l18 18M10.6 10.6a2 2 0 002.8 2.8M9.9 5.1A9.9 9.9 0 0112 5c5 0 9 5 9 7a11 11 0 01-2.6 3.4M6.6 6.6C4.4 8 3 10.3 3 12c0 2 4 7 9 7a9.6 9.6 0 004.4-1.1', up: 'M6 15l6-6 6 6', down: 'M6 9l6 6 6-6', dup: 'M8 8h11v11H8zM5 16V5h11', add: 'M12 5v14M5 12h14', del: 'M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3' };
        const hov = document.getElementById('lfe-hov'), sel = document.getElementById('lfe-sel'), bar = sel.querySelector('.lfe-bar'), tag = sel.querySelector('.lfe-tag');
        let names = {}, current = null;

        // العناصر القابلة للتحرير: الأقسام (data-ts)، ورأس المتجر وتذييله
        const keyOf = (el) => el?.closest?.('[data-ts]')?.dataset.ts || (el?.closest?.('[data-store-header]') ? '@header' : el?.closest?.('[data-store-footer]') ? '@footer' : null);
        const nodeOf = (key) => key === '@header' ? [...document.querySelectorAll('[data-store-header]')].find(h => h.offsetParent !== null || getComputedStyle(h).position === 'sticky') : key === '@footer' ? document.querySelector('[data-store-footer]') : document.querySelector(`[data-ts="${CSS.escape(key)}"]`);
        // عنصر display:contents بلا صندوق: الصندوق = ما يجمع أبناءه
        const rectOf = (el) => {
            if (!el) return null;
            if (getComputedStyle(el).display !== 'contents') return el.getBoundingClientRect();
            const rs = [...el.children].map(c => c.getBoundingClientRect()).filter(r => r.width || r.height);
            if (!rs.length) return null;
            const t = Math.min(...rs.map(r => r.top)), l = Math.min(...rs.map(r => r.left)), b = Math.max(...rs.map(r => r.bottom)), r = Math.max(...rs.map(r => r.right));
            return { top: t, left: l, width: r - l, height: b - t, bottom: b };
        };
        const place = (box, el) => {
            const r = rectOf(el);
            if (!r) { box.style.display = 'none'; return; }
            if (box === sel) sel.classList.toggle('lfe-in', r.top < 48);
            Object.assign(box.style, { display: 'block', top: Math.max(r.top, 0) + 'px', left: r.left + 'px', width: r.width + 'px', height: Math.max(0, Math.min(r.bottom, innerHeight) - Math.max(r.top, 0)) + 'px' });
        };
        const fixed = (k) => k === '@header' || k === '@footer' || k === 'main';
        const select = (key, scroll) => {
            current = key; const el = nodeOf(key);
            if (!el) { sel.style.display = 'none'; return; }
            tag.textContent = names[key] || L[key.replace('@', '')] || '';
            const acts = fixed(key) ? ['edit'] : ['edit', 'hide', 'up', 'down', 'dup', 'add', 'del'];
            bar.innerHTML = acts.map(a => `<button type="button" data-act="${a}" title="${L[a]}" aria-label="${L[a]}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${icon[a]}"/></svg></button>`).join('');
            if (scroll) { const r = rectOf(el); if (r) scrollBy({ top: r.top - 80, behavior: 'smooth' }); }
            place(sel, el);
        };
        bar.addEventListener('click', (e) => { const b = e.target.closest('[data-act]'); if (!b) return; e.preventDefault(); e.stopPropagation(); send({ type: 'action', key: current, act: b.dataset.act }); });
        document.addEventListener('mouseover', (e) => { const k = keyOf(e.target); k && k !== current ? place(hov, nodeOf(k)) : (hov.style.display = 'none'); });
        document.addEventListener('mouseleave', () => hov.style.display = 'none');
        // النقرة الأولى على قسم تختاره وتفتح إعداداته، والنقر داخل القسم المختار يعمل كالمعتاد
        document.addEventListener('click', (e) => {
            if (e.target.closest('#lfe-sel')) return;
            const k = keyOf(e.target);
            if (k && k !== current) { e.preventDefault(); e.stopPropagation(); select(k); send({ type: 'select', key: k }); return; }
            const a = e.target.closest('a[href]');
            if (!a || e.defaultPrevented || a.target === '_blank' || a.origin !== location.origin || /^(javascript|tel|mailto):/i.test(a.getAttribute('href'))) return;
            // روابط المتجر تبقى داخل المعاينة بالمسودة نفسها
            e.preventDefault();
            const u = new URL(a.href); u.searchParams.set('editor', ED); if (DEV) u.searchParams.set('device', DEV);
            location.href = u.toString();
        }, true);
        document.addEventListener('submit', (e) => {
            const f = e.target; if ((f.method || 'get').toLowerCase() !== 'get') return;
            [['editor', ED], ['device', DEV]].forEach(([n, v]) => { if (v && !f.querySelector(`input[name="${n}"]`)) { const i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.append(i); } });
        }, true);
        let raf = 0;
        const follow = () => { cancelAnimationFrame(raf); raf = requestAnimationFrame(() => { if (current) place(sel, nodeOf(current)); hov.style.display = 'none'; }); };
        let st = 0;
        addEventListener('scroll', () => { follow(); clearTimeout(st); st = setTimeout(() => send({ type: 'scroll', y: scrollY }), 120); }, { passive: true });
        addEventListener('resize', follow);
        addEventListener('message', (e) => {
            if (e.origin !== P && e.origin !== location.origin) return;
            const m = e.data || {};
            if (m.src !== 'lfeen-editor-host') return;
            if (m.type === 'css') {
                Object.entries(m.parts || {}).forEach(([id, css]) => { let s = document.getElementById(id); if (!s) { s = document.createElement('style'); s.id = id; document.head.append(s); } s.textContent = css; });
                Object.entries(m.attrs || {}).forEach(([a, on]) => document.documentElement.toggleAttribute(a, !!on && (a !== 'data-opt-digits' || document.documentElement.lang === 'ar')));
                follow();
            } else if (m.type === 'select') { m.key ? select(m.key, true) : (current = null, sel.style.display = 'none'); }
            else if (m.type === 'scrollTo') { scrollTo(0, m.y || 0); }
            else if (m.type === 'names') { names = m.names || {}; if (current) select(current); }
        });
        const ready = () => send({ type: 'ready', keys: [...document.querySelectorAll('[data-ts]')].map(x => x.dataset.ts), path: location.pathname + location.search });
        document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', ready) : ready();
    })();
</script>
