{{-- مجموعات روابط التذييل (TAS-2785): في صفحة التصميم، وفي لوحة «قوائم التذييل» بالمحرر المرئي (TAS-3757).
     المدخلات: $groups، و$linkData (أنواع الروابط ووجهاتها)، و$form معرّف النموذج الذي تُسمّى حقوله عند إرساله (null = القيمة من box.ftValue()) --}}
<div class="mt-3 space-y-3" id="ftGroups"></div>
<button type="button" class="btn btn-ghost mt-3 !py-1.5 text-sm" id="ftAddGroup">+ {{ __('مجموعة') }}</button>
<template id="ftGroupTpl">
    <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-ft-group>
        <div class="flex flex-wrap items-center gap-2">
            <input data-g="title" class="input !w-auto min-w-0 flex-1 !py-1.5 text-sm" maxlength="60" placeholder="{{ __('عنوان المجموعة') }}" aria-label="{{ __('عنوان المجموعة') }}">
            <input data-g="title_en" class="input !w-auto min-w-0 flex-1 !py-1.5 text-sm" dir="ltr" maxlength="60" placeholder="Title (English)" aria-label="{{ __('العنوان بالإنجليزية') }}">
            <button type="button" class="text-xs text-rose-600 underline" data-ft-del-group>{{ __('حذف المجموعة') }}</button>
        </div>
        <ol class="@container mt-2 space-y-2" data-ft-links></ol>
        <button type="button" class="btn btn-ghost mt-2 !py-1 text-xs" data-ft-add-link>+ {{ __('رابط') }}</button>
    </div>
</template>
<template id="ftLinkTpl">
    <li class="grid gap-2 rounded-lg bg-slate-50 p-2 @md:grid-cols-[9rem_1fr_auto] dark:bg-slate-800/60" data-ft-link>
        <select data-l="kind" class="input !py-1.5 text-sm" aria-label="{{ __('نوع الرابط') }}"></select>
        <div class="min-w-0">
            <select data-l="target-select" class="input !py-1.5 text-sm" aria-label="{{ __('الصفحة') }}"></select>
            <input data-l="target-url" class="input !py-1.5 text-sm" dir="ltr" maxlength="300" placeholder="https://…" aria-label="{{ __('الرابط') }}">
        </div>
        <span class="flex items-center gap-1">
            <button type="button" class="btn btn-ghost !px-2 !py-1" data-ft-move="-1" aria-label="{{ __('أعلى') }}">↑</button>
            <button type="button" class="btn btn-ghost !px-2 !py-1" data-ft-move="1" aria-label="{{ __('أسفل') }}">↓</button>
            <button type="button" class="btn btn-ghost !px-2 !py-1 text-rose-600" data-ft-del-link aria-label="{{ __('حذف') }}">✕</button>
        </span>
        <input data-l="label" class="input !py-1.5 text-sm @md:col-start-2" maxlength="60" placeholder="{{ __('الاسم الظاهر (اختياري)') }}" aria-label="{{ __('الاسم الظاهر') }}">
        <input data-l="label_en" class="input !py-1.5 text-sm @md:col-start-2" dir="ltr" maxlength="60" placeholder="Label (English)" aria-label="{{ __('الاسم بالإنجليزية') }}">
    </li>
</template>
<script>
    (() => {
        const D = @json($linkData), MAXG = {{ \App\Models\OnlineStore::MAX_LINK_GROUPS }}, MAXL = {{ \App\Models\OnlineStore::MAX_GROUP_LINKS }};
        const box = document.getElementById('ftGroups'), addG = document.getElementById('ftAddGroup');
        const lists = {page: D.page, category: D.category, product: D.product};
        const fill = (row, target) => {
            const kind = row.querySelector('[data-l=kind]').value, sel = row.querySelector('[data-l=target-select]'), url = row.querySelector('[data-l=target-url]');
            sel.hidden = !lists[kind]; url.hidden = kind !== 'url';
            if (lists[kind]) {
                sel.replaceChildren(...(lists[kind].length ? lists[kind] : [{v: '', t: __('لا يوجد بعد')}]).map(o => new Option(o.t, o.v)));
                if (target !== undefined) sel.value = target;
            }
            if (kind === 'url' && target !== undefined) url.value = target;
        };
        const addLink = (ol, l = {kind: 'page'}) => {
            if (ol.children.length >= MAXL) return window.toast(__('الحد 10 روابط في المجموعة.'), 'warning');
            const row = document.getElementById('ftLinkTpl').content.firstElementChild.cloneNode(true);
            const kind = row.querySelector('[data-l=kind]');
            Object.entries(D.kinds).forEach(([v, t]) => kind.add(new Option(t, v)));
            kind.value = l.kind; kind.addEventListener('change', () => fill(row));
            row.querySelector('[data-l=label]').value = l.label || ''; row.querySelector('[data-l=label_en]').value = l.label_en || '';
            fill(row, l.target || ''); ol.append(row);
        };
        const addGroup = (g = {title: '', links: []}) => {
            const el = document.getElementById('ftGroupTpl').content.firstElementChild.cloneNode(true);
            el.querySelector('[data-g=title]').value = g.title || ''; el.querySelector('[data-g=title_en]').value = g.title_en || '';
            const ol = el.querySelector('[data-ft-links]');
            (g.links || []).forEach(l => addLink(ol, l));
            box.append(el); sync();
        };
        const sync = () => addG.hidden = box.children.length >= MAXG;
        box.addEventListener('click', e => {
            const t = e.target;
            if (t.closest('[data-ft-del-group]')) { t.closest('[data-ft-group]').remove(); sync(); }
            else if (t.closest('[data-ft-add-link]')) addLink(t.closest('[data-ft-group]').querySelector('[data-ft-links]'));
            else if (t.closest('[data-ft-del-link]')) t.closest('[data-ft-link]').remove();
            else if (t.closest('[data-ft-move]')) {
                const li = t.closest('[data-ft-link]'), up = +t.closest('[data-ft-move]').dataset.ftMove < 0;
                up ? li.previousElementSibling && li.parentNode.insertBefore(li, li.previousElementSibling) : li.nextElementSibling && li.parentNode.insertBefore(li.nextElementSibling, li);
            }
        });
        addG.onclick = () => addGroup({title: '', links: [{kind: 'page'}]});
        @json($groups).forEach(addGroup);
        // القيمة مصفوفة (المحرر المرئي يرسلها JSON)، ونموذج صفحة التصميم يسمّي الحقول عند الإرسال
        box.ftValue = () => [...box.children].filter(g => g.matches('[data-ft-group]')).map(g => ({
            title: g.querySelector('[data-g=title]').value, title_en: g.querySelector('[data-g=title_en]').value,
            links: [...g.querySelectorAll('[data-ft-link]')].map(li => { const kind = li.querySelector('[data-l=kind]').value; return { kind, label: li.querySelector('[data-l=label]').value, label_en: li.querySelector('[data-l=label_en]').value, target: lists[kind] ? li.querySelector('[data-l=target-select]').value : (kind === 'url' ? li.querySelector('[data-l=target-url]').value : '') }; }),
        }));
        @if ($form)
            document.getElementById(@json($form)).addEventListener('submit', () => {
                [...box.children].forEach((g, gi) => {
                    g.querySelectorAll('[data-g]').forEach(el => el.name = `footer[groups][${gi}][${el.dataset.g}]`);
                    [...g.querySelectorAll('[data-ft-link]')].forEach((li, i) => {
                        const p = `footer[groups][${gi}][links][${i}]`, kind = li.querySelector('[data-l=kind]').value;
                        li.querySelectorAll('[data-l]').forEach(el => el.removeAttribute('name'));
                        li.querySelector('[data-l=kind]').name = p + '[kind]';
                        li.querySelector('[data-l=label]').name = p + '[label]'; li.querySelector('[data-l=label_en]').name = p + '[label_en]';
                        if (lists[kind]) li.querySelector('[data-l=target-select]').name = p + '[target]';
                        if (kind === 'url') li.querySelector('[data-l=target-url]').name = p + '[target]';
                    });
                });
                // لا مجموعات = يحفظها فارغة (بلا هذا الحقل يعدّها الخادم «لم تُحفظ بعد»)
                if (!box.children.length) { const h = document.createElement('input'); h.type = 'hidden'; h.name = 'footer[groups]'; h.value = ''; box.append(h); }
            });
        @endif
    })();
</script>
