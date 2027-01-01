{{-- تصميم المتجر ← النوافذ المنبثقة (TAS-2833): عرض أو اشتراك واتساب أو ترحيب — صورة وعنوان ونص وزر وملاحظة، ومتى تظهر وأين،
     مع معاينة فورية للنافذة المفتوحة (جوال/سطح مكتب، عربي/إنجليزي، فاتح/داكن) --}}
@php
    $P = \App\Services\StorePopups::class;
    $popups = $design['popups'];
    $tpl = [
        'offer' => ['name' => __('عرض'), 'title' => __('خصم 15% على طلبك الأول'), 'body' => __('استخدم الكود عند إتمام الطلب، والعرض لفترة محدودة.'), 'action' => 'coupon', 'coupon' => 'WELCOME15', 'button' => __('انسخ الكود'), 'trigger' => 'delay', 'delay' => 5, 'repeat' => 'days', 'days' => 7, 'reopen' => __('خصم 15%')],
        'subscribe' => ['name' => __('اشتراك واتساب'), 'title' => __('اشترك في عروضنا'), 'body' => __('اكتب رقم جوالك لتصلك العروض والمنتجات الجديدة على واتساب قبل غيرك.'), 'action' => 'subscribe', 'button' => __('اشترك'), 'note' => __('لن نرسل لك أكثر من رسالتين في الأسبوع.'), 'trigger' => 'exit', 'repeat' => 'days', 'days' => 14, 'reopen' => __('اشترك في العروض')],
        'welcome' => ['name' => __('ترحيب'), 'title' => __('أهلًا بك في متجرنا'), 'body' => __('تصفح أحدث المنتجات، والتوصيل لكل مدن المملكة.'), 'action' => 'link', 'link' => '/', 'button' => __('تسوّق الآن'), 'trigger' => 'enter', 'repeat' => 'once'],
    ];
    $field = 'input !py-1.5 text-sm';
@endphp
<div class="grid gap-5 lg:grid-cols-5" id="panel-popups" data-panel="popups">
    <input type="hidden" name="pp_form" value="1">
    <section class="space-y-3 lg:col-span-3">
        <div class="card">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="text-base font-bold">{{ __('النوافذ المنبثقة') }}</h2>
                    <p class="mt-1 text-xs text-slate-500">{{ __('تظهر لزوار المتجر نافذة واحدة على الأكثر في كل صفحة: أول نافذة مفعّلة تنطبق على الصفحة والجهاز. لا تظهر أبدًا في إتمام الطلب أو الدفع.') }}</p>
                </div>
                <a href="{{ route('online-stores.subscribers', ['store' => $store->id]) }}" class="btn btn-ghost !py-1.5 text-sm">{{ __('مشتركو العروض') }}</a>
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-2" data-pp-add>
                <span class="text-sm text-slate-500">{{ __('أضف من قالب:') }}</span>
                @foreach ($P::TEMPLATES as $k => $l)
                    <button type="button" class="btn btn-ghost !py-1.5 text-sm" data-pp-template="{{ $k }}">+ {{ __($l) }}</button>
                @endforeach
                <span class="ms-auto text-xs text-slate-500"><span class="tabular-nums" data-pp-count>{{ count($popups) }}</span> / {{ $P::MAX }}</span>
            </div>
        </div>
        <div id="ppList" class="space-y-3">
            @php $ppStats = \App\Services\StorePopups::stats($store); @endphp
            @foreach ($popups as $p)
                @include('online-store-design-popup-row', ['p' => $p, 'stat' => $ppStats[$p['id']] ?? null])
            @endforeach
        </div>
        <p class="card py-8 text-center text-sm text-slate-500 @if ($popups) hidden @endif" data-pp-empty>{{ __('لا توجد نوافذ بعد. اختر قالبًا لتبدأ، ثم عدّل الصورة والنص والزر.') }}</p>
        <template id="ppTemplate">@include('online-store-design-popup-row', ['p' => null])</template>
    </section>

    <section class="lg:col-span-2">
        <div class="card sticky top-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base font-bold">{{ __('المعاينة') }}</h2>
                <div class="flex flex-wrap gap-1" data-pp-view>
                    <button type="button" class="chip" aria-pressed="true" data-pv="mobile">{{ __('جوال') }}</button>
                    <button type="button" class="chip" aria-pressed="false" data-pv="desktop">{{ __('سطح المكتب') }}</button>
                    <button type="button" class="chip" aria-pressed="false" data-pv="en" lang="en">EN</button>
                    <button type="button" class="chip" aria-pressed="false" data-pv="dark">{{ __('داكن') }}</button>
                </div>
            </div>
            <div class="grid place-items-center overflow-hidden rounded-2xl border border-slate-200 bg-slate-100 p-4 dark:border-slate-700 dark:bg-slate-950" data-pp-stage>
                <div class="relative grid w-[20rem] max-w-full place-items-center overflow-hidden rounded-xl bg-white transition-[width]" style="min-height: 30rem" data-pp-frame>
                    <div class="absolute inset-0 space-y-2 p-3 opacity-60" aria-hidden="true"><div class="h-8 rounded bg-slate-200"></div><div class="h-24 rounded bg-slate-200"></div><div class="grid grid-cols-2 gap-2"><div class="h-28 rounded bg-slate-200"></div><div class="h-28 rounded bg-slate-200"></div></div></div>
                    <div class="absolute inset-0 bg-black/50"></div>
                    <div class="relative m-3 w-full max-w-[22rem] overflow-hidden rounded-2xl bg-white text-center text-slate-900 shadow-2xl" data-pp-card></div>
                </div>
            </div>
            <p class="text-xs text-slate-500" data-pp-when></p>
        </div>
    </section>
</div>

<script>
    // النوافذ المنبثقة: قوالب، وترتيب، وأسماء الحقول بالترتيب الظاهر عند الحفظ، ومعاينة النافذة التي يحررها التاجر
    (() => {
        const list = document.getElementById('ppList'), MAX = {{ $P::MAX }}, TPL = @json($tpl);
        const T = {trigger: @json(collect($P::TRIGGERS)->map(fn ($l) => __($l))), repeat: @json(collect($P::REPEATS)->map(fn ($l) => __($l))), devices: @json(collect($P::DEVICES)->map(fn ($l) => __($l)))};
        const BTN = {subscribe: [@js(__('اشترك')), 'Subscribe'], coupon: [@js(__('انسخ الكود')), 'Copy code'], link: [@js(__('تسوّق الآن')), 'Shop now'], none: [@js(__('حسنًا')), 'OK']};
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
        let current = list.querySelector('[data-pp-row]'), view = {mobile: true, en: false, dark: false};
        const count = () => { const n = list.children.length; document.querySelector('[data-pp-count]').textContent = n; document.querySelector('[data-pp-empty]').classList.toggle('hidden', n > 0); document.querySelectorAll('[data-pp-template]').forEach(b => b.disabled = n >= MAX); };
        const val = (row, k) => { const el = row.querySelector(`[data-pp="${k}"]:not([type=hidden])`) || row.querySelector(`[data-pp="${k}"]`); return el?.type === 'checkbox' ? el.checked : (el?.value ?? '').trim(); };
        function sync(row) {
            const a = val(row, 'action');
            row.querySelectorAll('[data-pp-for]').forEach(el => el.hidden = !el.dataset.ppFor.split(' ').includes(a));
            row.querySelector('[data-pp-delay]').hidden = val(row, 'trigger') !== 'delay';
            row.querySelector('[data-pp-days]').hidden = val(row, 'repeat') !== 'days';
            row.querySelector('[data-pp-summary]').textContent = val(row, 'name') || val(row, 'title') || @js(__('نافذة بلا عنوان'));
            row.querySelector('[data-pp-off]').hidden = val(row, 'on');
        }
        function preview() {
            const card = document.querySelector('[data-pp-card]'), frame = document.querySelector('[data-pp-frame]'), when = document.querySelector('[data-pp-when]');
            frame.style.width = view.mobile ? '20rem' : '100%';
            frame.classList.toggle('dark', view.dark); card.classList.toggle('bg-white', !view.dark); card.classList.toggle('bg-slate-900', view.dark); card.classList.toggle('text-slate-100', view.dark); card.classList.toggle('text-slate-900', !view.dark);
            frame.classList.toggle('bg-slate-800', view.dark); frame.classList.toggle('bg-white', !view.dark);
            card.dir = view.en ? 'ltr' : 'rtl';
            if (!current) { card.innerHTML = `<p class="p-8 text-sm text-slate-500">${esc(@js(__('أضف نافذة لتظهر معاينتها هنا.')))}</p>`; when.textContent = ''; return; }
            const t = k => (view.en && val(current, k + '_en')) || val(current, k), a = val(current, 'action');
            const img = current.querySelector('[data-pp-img]')?.dataset.src, muted = view.dark ? 'text-slate-300' : 'text-slate-600';
            // كما في المتجر: بالإنجليزية الزر بلا ترجمة يأخذ النص الافتراضي، والملاحظة بلا ترجمة تُخفى
            const button = (view.en ? val(current, 'button_en') : val(current, 'button')) || BTN[a][view.en ? 1 : 0], note = view.en ? val(current, 'note_en') : val(current, 'note');
            let act = '';
            if (a === 'subscribe') act = `<div class="flex text-start" dir="ltr"><span class="rounded-s-xl border border-e-0 border-slate-300 px-3 py-2 text-sm">🇸🇦 +966</span><span class="flex-1 rounded-e-xl border border-slate-300 px-3 py-2 text-sm text-slate-400">05xxxxxxxx</span></div><span class="btn btn-primary w-full !py-3">${esc(button)}</span><p class="text-xs text-slate-500">${esc(view.en ? 'By subscribing you agree to receive offers on WhatsApp, and you can cancel anytime.' : @js(__('بالاشتراك توافق على تلقي العروض على واتساب، ويمكنك إلغاؤه متى شئت.')))}</p>`;
            else if (a === 'coupon') act = `<div class="flex items-center justify-between gap-3 rounded-xl border-2 border-dashed border-slate-300 px-4 py-3"><span class="font-mono text-lg font-bold tracking-widest" dir="ltr">${esc(val(current, 'coupon').toUpperCase() || 'CODE')}</span><span class="btn btn-primary !py-2">${esc(button)}</span></div>`;
            else act = `<span class="btn btn-primary w-full !py-3">${esc(button)}</span>`;
            card.innerHTML = `<span class="absolute end-3 top-3 grid size-9 place-items-center rounded-full bg-white/90 text-slate-700 shadow">✕</span>${img ? `<img src="${esc(img)}" alt="" class="aspect-[16/10] w-full object-cover">` : ''}
                <div class="space-y-3 p-6 ${img ? '' : 'pt-12'}">${t('title') ? `<h3 class="text-xl font-bold leading-snug">${esc(t('title'))}</h3>` : ''}${t('body') ? `<p class="whitespace-pre-line text-sm leading-relaxed ${muted}">${esc(t('body'))}</p>` : ''}${act}${note ? `<p class="text-xs text-slate-500">${esc(note)}</p>` : ''}</div>`;
            const tr = val(current, 'trigger'), rp = val(current, 'repeat');
            when.textContent = [tr === 'delay' ? @js(__('بعد :n ثوانٍ')).replace(':n', val(current, 'delay') || 5) : T.trigger[tr], rp === 'days' ? @js(__('كل :n يوم')).replace(':n', val(current, 'days') || 7) : T.repeat[rp], T.devices[val(current, 'devices')]].join(' · ');
        }
        function add(k) {
            if (list.children.length >= MAX) return;
            const row = document.getElementById('ppTemplate').content.firstElementChild.cloneNode(true);
            Object.entries(TPL[k]).forEach(([f, v]) => { const el = row.querySelector(`[data-pp="${f}"]:not([type=hidden])`); if (el) el.value = v; });
            list.append(row); row.open = true; current = row; sync(row); count(); preview();
            row.querySelector('[data-pp="title"]').focus();
        }
        document.querySelector('[data-pp-add]').addEventListener('click', e => { const b = e.target.closest('[data-pp-template]'); if (b) add(b.dataset.ppTemplate); });
        list.addEventListener('click', e => {
            const row = e.target.closest('[data-pp-row]'); if (!row) return;
            const m = e.target.closest('[data-pp-move]');
            if (m) { e.preventDefault(); const to = +m.dataset.ppMove < 0 ? row.previousElementSibling : row.nextElementSibling?.nextElementSibling; if (+m.dataset.ppMove < 0 && !to) return; list.insertBefore(row, to || null); return; }
            if (e.target.closest('[data-pp-remove]')) { e.preventDefault(); row.remove(); if (current === row) current = list.querySelector('[data-pp-row]'); count(); preview(); return; }
            if (e.target.closest('[data-pp-noimg]')) { const i = row.querySelector('[data-pp-img]'); i.dataset.src = ''; i.innerHTML = ''; row.querySelector('[data-pp="remove_image"]').value = 1; row.querySelector('[data-pp="file"]').value = ''; preview(); }
        });
        list.addEventListener('focusin', e => { const row = e.target.closest('[data-pp-row]'); if (row && row !== current) { current = row; preview(); } });
        list.addEventListener('toggle', e => { if (e.target.matches('[data-pp-row]') && e.target.open) { current = e.target; preview(); } }, true);
        const changed = e => {
            const row = e.target.closest('[data-pp-row]'); if (!row) return;
            if (e.target.matches('[data-pp="file"]') && e.target.files[0]) { const i = row.querySelector('[data-pp-img]'), u = URL.createObjectURL(e.target.files[0]); i.dataset.src = u; i.innerHTML = `<img src="${u}" alt="" class="h-16 w-24 rounded-lg object-cover">`; row.querySelector('[data-pp="remove_image"]').value = 0; }
            current = row; sync(row); preview();
        };
        list.addEventListener('input', changed); list.addEventListener('change', changed);
        document.querySelector('[data-pp-view]').addEventListener('click', e => {
            const b = e.target.closest('[data-pv]'); if (!b) return;
            const k = b.dataset.pv;
            if (k === 'mobile' || k === 'desktop') { view.mobile = k === 'mobile'; document.querySelector('[data-pv=mobile]').setAttribute('aria-pressed', view.mobile); document.querySelector('[data-pv=desktop]').setAttribute('aria-pressed', !view.mobile); }
            else { view[k] = !view[k]; b.setAttribute('aria-pressed', view[k]); }
            preview();
        });
        // أسماء الحقول بالترتيب الظاهر
        document.getElementById('designForm').addEventListener('submit', () => {
            [...list.children].forEach((row, i) => row.querySelectorAll('[data-pp]').forEach(el => el.name = el.dataset.pp === 'pages' ? `popups[${i}][pages][]` : `popups[${i}][${el.dataset.pp}]`));
        });
        list.querySelectorAll('[data-pp-row]').forEach(sync); count(); preview();
    })();
</script>
