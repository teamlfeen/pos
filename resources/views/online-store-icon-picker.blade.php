{{-- لوحة اختيار الأيقونة المشتركة في «تصميم المتجر» (TAS-2790): نسخة واحدة تنتقل إلى المنتقي المفتوح ([data-icon-pick]).
     المنتقي: <details data-icon-pick data-extra="flag|none"> وفيه summary [data-icon-now] وinput مخفي [data-icon-value] --}}
<div id="iconPanel" class="absolute start-0 top-full z-30 mt-1 w-[19rem] rounded-xl border border-slate-200 bg-white p-2 shadow-xl dark:border-slate-700 dark:bg-slate-900" hidden data-icon-panel>
    <input type="search" class="input mb-2 !py-1.5 text-sm" placeholder="{{ __('ابحث عن أيقونة…') }}" aria-label="{{ __('ابحث عن أيقونة') }}" data-icon-q autocomplete="off">
    <div class="max-h-72 space-y-2 overflow-y-auto overscroll-contain pe-1" data-icon-groups>
        <div class="flex gap-1" data-icon-extras>
            <button type="button" data-icon="flag" data-extra-opt="flag" title="{{ __('علم اللغة') }}" data-name="{{ __('علم اللغة') }} flag" class="flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 px-2 text-xs hover:bg-slate-100 aria-pressed:border-slate-900 aria-pressed:bg-slate-900 aria-pressed:text-white dark:border-slate-700 dark:hover:bg-slate-800 dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900">@include('store.lang-flag', ['lang' => 'en']){{ __('علم اللغة') }}</button>
            <button type="button" data-icon="" data-extra-opt="none" title="{{ __('بلا أيقونة') }}" data-name="{{ __('بلا أيقونة') }} none" class="flex h-9 items-center rounded-lg border border-dashed border-slate-300 px-2 text-xs hover:bg-slate-100 aria-pressed:border-slate-900 aria-pressed:bg-slate-900 aria-pressed:text-white dark:border-slate-600 dark:hover:bg-slate-800 dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900">{{ __('بلا أيقونة') }}</button>
        </div>
        @foreach (\App\Support\StoreIcons::grouped() as $g => $icons)
            <section data-icon-group>
                <h3 class="mb-1 text-[11px] font-semibold text-slate-500">{{ __(\App\Support\StoreIcons::GROUPS[$g]) }}</h3>
                <div class="grid grid-cols-7 gap-1">
                    @foreach ($icons as $k => $l)
                        <button type="button" data-icon="{{ $k }}" title="{{ __($l) }}" aria-label="{{ __($l) }}" data-name="{{ $l }} {{ __($l, [], 'en') }} {{ $k }}" class="grid size-9 place-items-center rounded-lg hover:bg-slate-100 aria-pressed:bg-slate-900 aria-pressed:text-white dark:hover:bg-slate-800 dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900">@include('store.icon', ['icon' => $k, 'class' => 'h-5 w-5'])</button>
                    @endforeach
                </div>
            </section>
        @endforeach
        <p class="py-4 text-center text-xs text-slate-500" data-icon-empty hidden>{{ __('لا توجد أيقونة بهذا الاسم.') }}</p>
    </div>
</div>
<script>
    (() => {
        const panel = document.getElementById('iconPanel'), q = panel.querySelector('[data-icon-q]');
        const norm = (s) => s.toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي');
        const filter = () => {
            const t = norm(q.value.trim());
            let any = false;
            panel.querySelectorAll('[data-icon-group]').forEach((g) => {
                let n = 0;
                g.querySelectorAll('[data-icon]').forEach((b) => { const ok = !t || norm(b.dataset.name).includes(t); b.hidden = !ok; n += ok; });
                g.hidden = !n; any ||= n > 0;
            });
            panel.querySelector('[data-icon-empty]').hidden = any;
        };
        q.addEventListener('input', filter);
        document.addEventListener('toggle', (e) => {
            const d = e.target;
            if (!d.matches?.('[data-icon-pick]') || !d.open) return;
            document.querySelectorAll('[data-icon-pick][open]').forEach((o) => o !== d && o.removeAttribute('open'));
            const extra = (d.dataset.extra || '').split('|'), cur = d.querySelector('[data-icon-value]').value;
            panel.querySelectorAll('[data-extra-opt]').forEach((b) => b.hidden = !extra.includes(b.dataset.extraOpt));
            panel.querySelector('[data-icon-extras]').hidden = !extra.some(Boolean);
            panel.querySelectorAll('[data-icon]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.icon === cur ? 'true' : 'false'));
            q.value = ''; filter();
            d.append(panel); panel.hidden = false;
            panel.querySelector('[aria-pressed=true]:not([hidden])')?.scrollIntoView({ block: 'nearest' });
        }, true);
        panel.addEventListener('click', (e) => {
            const b = e.target.closest('[data-icon]'); if (!b) return;
            const d = panel.closest('[data-icon-pick]'), input = d.querySelector('[data-icon-value]');
            input.value = b.dataset.icon;
            const now = d.querySelector('[data-icon-now]');
            now.innerHTML = b.dataset.icon === 'flag' ? b.querySelector('svg').outerHTML : (b.dataset.icon ? b.innerHTML : '<span class="text-[10px] text-slate-400">—</span>');
            input.dispatchEvent(new Event('change', { bubbles: true }));
            d.removeAttribute('open');
        });
        document.addEventListener('click', (e) => document.querySelectorAll('[data-icon-pick][open]').forEach((d) => d.contains(e.target) || d.removeAttribute('open')));
        document.addEventListener('keydown', (e) => e.key === 'Escape' && document.querySelectorAll('[data-icon-pick][open]').forEach((d) => d.removeAttribute('open')));
    })();
</script>
