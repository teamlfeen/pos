<x-layouts.app :title="__('ملصقات الباركود')">
    <form method="POST" action="{{ route('labels.print') }}" target="_blank" id="lblForm" class="grid gap-6 xl:grid-cols-3">
        @csrf
        <div class="card space-y-4 xl:col-span-2">
            <div class="flex flex-wrap items-center gap-2">
                <div class="relative min-w-0 flex-1">
                    <input id="lblSearch" class="input" placeholder="{{ __('ابحث بالاسم أو الرمز أو الباركود ثم Enter') }}" autocomplete="off">
                    <div id="lblHits" class="absolute inset-x-0 top-full z-20 mt-1 hidden max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-lg dark:border-slate-700 dark:bg-slate-900"></div>
                </div>
                <button type="button" class="btn btn-ghost" onclick="LBL.clear()">{{ __('مسح القائمة') }}</button>
            </div>
            <div class="overflow-x-auto">
                <table class="table min-w-[40rem]">
                    <thead><tr><th>{{ __('الصنف') }}</th><th>{{ __('الوحدة / الوزن') }}</th><th>{{ __('الدفعة') }}</th><th class="w-24">{{ __('النسخ') }}</th><th class="text-end">{{ __('السعر') }}</th><th></th></tr></thead>
                    <tbody id="lblRows"></tbody>
                </table>
                <div id="lblEmpty" class="py-10 text-center text-sm text-slate-500">{{ __('ابحث عن صنف وأضفه، أو افتح الشاشة من فاتورة مشتريات أو صنف أو دفعة لتعبئتها تلقائيًا.') }}</div>
            </div>
        </div>

        <div class="card h-fit space-y-4">
            @if ($registers->isNotEmpty())
            <div>
                <label class="label" for="lblRegister">{{ __('الجهاز') }}</label>
                <select name="register_id" id="lblRegister" class="input">
                    <option value="">{{ __('بلا جهاز (افتراضي المنشأة)') }}</option>
                    @foreach ($registers as $r)<option value="{{ $r['id'] }}">{{ $r['name'] }}{{ $r['branch'] ? ' · '.$r['branch'] : '' }}</option>@endforeach
                </select>
            </div>
            @endif
            <div>
                <div class="flex items-center justify-between gap-2"><label class="label" for="lblTemplate">{{ __('قالب الملصق') }}</label>@can('settings')<a href="{{ route('label-templates.index') }}" class="mb-1 text-xs text-slate-500 underline">{{ __('إدارة القوالب') }}</a>@endcan</div>
                <select name="label_template" id="lblTemplate" class="input">
                    @foreach ($templates as $t)<option value="{{ $t['key'] }}" data-a4="{{ $t['a4'] ? 1 : 0 }}" data-size="{{ $t['size'] }}" @selected($t['key'] === $defaultKey)>{{ $t['name'] }}</option>@endforeach
                </select>
                <p class="mt-1 text-xs text-slate-500"><b id="lblSize" class="font-medium text-slate-700 dark:text-slate-200"></b> · {{ __('القالب يحدد المقاس وما يظهر على الملصق وترتيبه، ومنه الشعار واسم العلامة التجارية.') }}</p>
            </div>
            <div id="lblSkipBox" class="hidden">
                <label class="label">{{ __('تخطي ملصقات مستخدمة في أول الورقة') }}</label>
                <input name="skip" type="number" min="0" max="39" value="0" class="input tabular-nums">
            </div>
            <div>
                <label class="label">{{ __('السعر حسب فرع') }}</label>
                <select name="branch_id" class="input" onchange="location.search = new URLSearchParams({...Object.fromEntries(new URLSearchParams(location.search)), branch_id: this.value})">
                    @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($b->id === $branchId)>{{ $b->code }} · {{ $b->name }}</option>@endforeach
                </select>
            </div>
            <div class="rounded-xl bg-slate-50 p-3 text-sm text-slate-600 dark:bg-slate-800/60 dark:text-slate-300">
                {{ __('المجموع') }} <b id="lblCount" class="tabular-nums">0</b> {{ __('ملصق. السعر شامل الضريبة، والباركود Code 128 يقرأه أي قارئ.') }}
                <div class="mt-1 text-xs">{{ \App\Platform\PosControls::words(__('الصنف الموزون: اكتب وزن العبوة ليُطبع ملصق بباركود الميزان (تقرؤه نقطة البيع بالوزن والسعر)'), __('الصنف الموزون: اكتب وزن العبوة ليُطبع ملصق بباركود الميزان (يُقرأ منه الوزن والسعر)')) }}@unless ($scale['enabled']) — {{ __('فعّل «باركود الميزان» من') }} <a href="{{ route('sales-policies.index') }}#scale" class="underline">{{ __('البيع والسياسات ← الميزان') }}</a> {{ __('أولًا') }}@endunless{{ __('، أو اتركه فارغًا لملصق رف بسعر الكيلو.') }}</div>
            </div>
            <button class="btn btn-primary w-full" id="lblPrint" disabled>{{ __('معاينة وطباعة') }}</button>
        </div>
    </form>

    <script>
    const LBL = (() => {
        const __ = s => (window.I18N && window.I18N[s]) || s; // الرسم الأول يسبق تحميل app.js
        const catalog = @json($catalog), byId = Object.fromEntries(catalog.map(p => [p.id, p]));
        let rows = @json($preset).filter(r => byId[r.product_id]);
        const scale = @json($scale);
        const $ = id => document.getElementById(id);
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
        const money = v => (+v).toFixed(2);

        let rendering = false;
        function render() {
            // حذف الحقل المركّز يطلق change ثاني أثناء الرسم — نتجاهله (القيمة انحفظت في rows)
            if (rendering) return;
            rendering = true;
            try { draw(); } finally { rendering = false; }
        }
        function draw() {
            $('lblRows').innerHTML = rows.map((r, i) => {
                const p = byId[r.product_id];
                return `<tr>
                    <td><div class="font-medium">${esc(p.name)}</div><div class="text-xs text-slate-500" dir="ltr" style="text-align:start">${esc(p.barcode || p.sku)}</div></td>
                    <td>${p.weighed ? `<div class="flex items-center gap-1"><input type="number" step="0.001" min="0" max="99.999" value="${r.weight || ''}" placeholder="${__('للرف: فارغ')}" class="input !py-1 w-28 tabular-nums" data-i="${i}" data-f="weight" dir="ltr"><span class="text-xs text-slate-500">${__('كجم')}</span></div>${r.weight && !(scale.enabled && p.scale_code) ? '<div class="mt-1 text-xs text-amber-600">' + __('باركود الميزان غير مفعّل أو الصنف بلا رقم ميزان — سيُطبع الباركود العادي') + '</div>' : ''}` : p.units.length ? `<select class="input !py-1" data-i="${i}" data-f="unit_id"><option value="">${__('الأساسية')}</option>${p.units.map(u => `<option value="${u.id}" ${+r.unit_id === u.id ? 'selected' : ''}>${esc(u.name)}</option>`).join('')}</select>` : '<span class="text-slate-400">—</span>'}</td>
                    <td>${p.batches.length ? `<select class="input !py-1" data-i="${i}" data-f="batch_id"><option value="">${__('بدون')}</option>${p.batches.map(b => `<option value="${b.id}" ${+r.batch_id === b.id ? 'selected' : ''}>${esc(b.no)}${b.expires ? ' · ' + b.expires : ''}</option>`).join('')}</select>` : '<span class="text-slate-400">—</span>'}</td>
                    <td><input type="number" min="1" max="500" value="${r.copies}" class="input !py-1 tabular-nums" data-i="${i}" data-f="copies"></td>
                    <td class="text-end tabular-nums">${p.weighed ? (r.weight ? money(p.price * r.weight) + `<div class="text-xs text-slate-500">${money(p.price)} / ${__('كجم')}</div>` : money(p.price) + '<div class="text-xs text-slate-500">/ ' + __('كجم') + '</div>') : money(p.price)}</td>
                    <td><button type="button" class="text-rose-600" data-del="${i}" aria-label="${__('حذف')}">✕</button>
                        <input type="hidden" name="items[${i}][product_id]" value="${r.product_id}">
                        <input type="hidden" name="items[${i}][unit_id]" value="${r.unit_id || ''}">
                        <input type="hidden" name="items[${i}][batch_id]" value="${r.batch_id || ''}">
                        <input type="hidden" name="items[${i}][copies]" value="${r.copies}">
                        <input type="hidden" name="items[${i}][weight]" value="${r.weight || ''}"></td>
                </tr>`;
            }).join('');
            $('lblEmpty').classList.toggle('hidden', rows.length > 0);
            $('lblCount').textContent = rows.reduce((s, r) => s + (+r.copies || 0), 0);
            $('lblPrint').disabled = !rows.length;
        }

        function add(p) {
            const same = rows.find(r => r.product_id === p.id && !r.unit_id && !r.batch_id);
            same ? same.copies++ : rows.push({product_id: p.id, unit_id: null, batch_id: p.batches[0]?.id ?? null, copies: 1});
            $('lblSearch').value = ''; $('lblHits').classList.add('hidden'); render();
        }

        function search(q) {
            q = q.trim().toLowerCase();
            if (!q) return [];
            const exact = catalog.filter(p => p.barcode === q || p.sku.toLowerCase() === q || p.units.some(u => u.barcode === q));
            return exact.length ? exact : catalog.filter(p => p.name.toLowerCase().includes(q) || (p.category || '').toLowerCase().includes(q)).slice(0, 30);
        }

        $('lblSearch').addEventListener('input', e => {
            const hits = search(e.target.value);
            $('lblHits').innerHTML = hits.map(p => `<button type="button" data-add="${p.id}" class="flex w-full items-center justify-between gap-3 px-3 py-2 text-start hover:bg-slate-50 dark:hover:bg-slate-800"><span>${esc(p.name)}<span class="block text-xs text-slate-500">${esc(p.category || '')}</span></span><span class="tabular-nums">${money(p.price)}</span></button>`).join('');
            $('lblHits').classList.toggle('hidden', !hits.length);
        });
        $('lblSearch').addEventListener('keydown', e => {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            const hits = search(e.target.value);
            if (hits.length) add(hits[0]);
        });
        $('lblHits').addEventListener('click', e => { const b = e.target.closest('[data-add]'); if (b) add(byId[b.dataset.add]); });
        $('lblRows').addEventListener('change', e => {
            const el = e.target.closest('[data-i]'); if (!el) return;
            const f = el.dataset.f;
            rows[el.dataset.i][f] = f === 'copies' ? Math.max(1, Math.min(500, +el.value || 1)) : f === 'weight' ? (+el.value > 0 ? Math.min(99.999, +(+el.value).toFixed(3)) : null) : (el.value ? +el.value : null);
            render();
        });
        $('lblRows').addEventListener('click', e => { const b = e.target.closest('[data-del]'); if (b) { rows.splice(+b.dataset.del, 1); render(); } });
        // الجهاز: قالبه الافتراضي (أو افتراضي المنشأة)، ويُحفظ اختياره في هذا المتصفح. الصندوق الذي فتح المستخدم ورديته يُختار أولًا
        const regs = @json($registers), defKey = @json($defaultKey), tplSel = $('lblTemplate'), regSel = $('lblRegister');
        const skipSync = () => { $('lblSkipBox').classList.toggle('hidden', tplSel.selectedOptions[0]?.dataset.a4 !== '1'); $('lblSize').textContent = tplSel.selectedOptions[0]?.dataset.size || ''; };
        const pickTpl = () => { const r = regs.find(x => String(x.id) === regSel?.value); tplSel.value = (r && r.template) || defKey; if (!tplSel.value) tplSel.selectedIndex = 0; skipSync(); };
        if (regSel) {
            const saved = localStorage.getItem('lbl.register'), mine = regs.find(r => r.mine);
            regSel.value = mine ? mine.id : (regs.some(r => String(r.id) === saved) ? saved : '');
            regSel.addEventListener('change', () => { localStorage.setItem('lbl.register', regSel.value); pickTpl(); });
            pickTpl();
        }
        tplSel.addEventListener('change', skipSync);
        skipSync();
        document.addEventListener('click', e => { if (!e.target.closest('#lblHits, #lblSearch')) $('lblHits').classList.add('hidden'); });
        render();

        return {clear() { rows = []; render(); }};
    })();
    </script>
</x-layouts.app>
