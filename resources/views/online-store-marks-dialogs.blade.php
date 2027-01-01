{{-- نافذتا شارة التاجر والعلامة التجارية (TAS-2962)، خارج نموذج التصميم --}}
<x-form-dialog id="dlg-store-badge" :label="__('شارة في ذيل المتجر')" :action="route('online-stores.badges.store', $store)" multipart :hint="__('تظهر بجانب شارات التوثيق المعتمدة من المنصة، ولا تغيّرها.')">
    <div><label class="label" for="sb-title">{{ __('نص الشارة') }}</label><input id="sb-title" name="title" class="input" required maxlength="60" placeholder="{{ __('مثل: موثّق في معروف') }}"></div>
    <div><label class="label" for="sb-title-en">{{ __('النص بالإنجليزية') }}</label><input id="sb-title-en" name="title_en" class="input" dir="ltr" maxlength="60" placeholder="Verified on Maroof"></div>
    <div><label class="label" for="sb-sub">{{ __('سطر ثانٍ (اختياري)') }}</label><input id="sb-sub" name="subtitle" class="input" maxlength="80" placeholder="{{ __('مثل: رقم 123456') }}"></div>
    <div><label class="label" for="sb-sub-en">{{ __('السطر الثاني بالإنجليزية') }}</label><input id="sb-sub-en" name="subtitle_en" class="input" dir="ltr" maxlength="80"></div>
    <div class="sm:col-span-2"><label class="label" for="sb-link">{{ __('الرابط (اختياري)') }}</label><input id="sb-link" name="link" class="input" dir="ltr" maxlength="300" inputmode="url" placeholder="https://…"></div>
    {{-- أيقونة الشارة (TAS-3776): تلقائية من النص (شعار شركة الشحن أو نقطة الاستلام أو أيقونة مناسبة)، أو يختارها التاجر --}}
    @php $sbIcons = ['t-truck-delivery', 't-building-store', 't-package', 't-moped', 't-truck-return', 't-map-pin', 't-shield-check', 't-rosette-discount-check', 't-certificate', 't-award', 't-lock', 't-credit-card', 't-discount', 't-gift', 't-clock', 't-headset', 't-heart', 't-star', 't-thumb-up', 't-leaf', 't-recycle', 't-building-warehouse']; @endphp
    <div class="sm:col-span-2"><label class="label" for="sb-icon-mode">{{ __('الأيقونة') }}</label>
        <select id="sb-icon-mode" name="icon_mode" class="input" data-sb-mode>@foreach (\App\Support\StoreMarks::BADGE_ICONS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select>
        <p class="mt-1 text-xs text-slate-500" data-when="icon_mode=auto">{{ __('شارة فيها اسم شركة شحن تأخذ شعارها، وشارة «استلام» تأخذ شعار نقطة الاستلام، وغيرهما أقرب أيقونة لنصها.') }}</p></div>
    <div class="sm:col-span-2" data-when="icon_mode=icon" data-sb-lib>
        <input type="text" hidden name="icon_saved" disabled data-sb-saved>
        <input type="search" class="input" placeholder="{{ __('ابحث عن أيقونة: شحن، ضمان، هدية…') }}" aria-label="{{ __('ابحث عن أيقونة') }}" data-sb-search>
        <div class="mt-2 grid max-h-48 grid-cols-6 gap-1.5 overflow-y-auto sm:grid-cols-11" data-sb-grid>
            @foreach ($sbIcons as $k)
                <label class="grid aspect-square cursor-pointer place-items-center rounded-lg border border-slate-200 text-slate-700 transition hover:border-slate-400 has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:text-slate-200 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900" title="{{ \App\Support\IconLibrary::name($k) }}" data-sb-own><input type="radio" name="icon_key" value="{{ $k }}" class="sr-only" aria-label="{{ \App\Support\IconLibrary::name($k) }}">{{ \App\Support\IconLibrary::svg($k, 'size-5') }}</label>
            @endforeach
        </div>
    </div>
    <div class="sm:col-span-2" data-when="icon_mode=carrier"><label class="label" for="sb-carrier">{{ __('شركة الشحن') }}</label>
        <select id="sb-carrier" name="carrier" class="input">@foreach (\App\Support\StoreMarks::carrierChoices() as $code => $name)<option value="{{ $code }}">{{ $name }}</option>@endforeach</select></div>
    <p class="text-xs text-slate-500 sm:col-span-2" data-when="icon_mode=pickup">{{ __('من حقل «شعار نقطة الاستلام» في نافذة الفرع أو في إعدادات المنيو. بدونه تظهر أيقونة متجر.') }}</p>
    <div class="sm:col-span-2" data-when="icon_mode=image"><label class="label" for="sb-image">{{ __('الصورة أو الشعار') }}</label><input id="sb-image" type="file" name="image" class="input" accept=".png,.jpg,.jpeg,.webp">
        <p class="mt-1 text-xs text-slate-500">{{ __('PNG شفاف أو JPG أو WebP حتى 2 ميجابايت. اتركه فارغًا لإبقاء الصورة الحالية.') }}</p></div>
    <label class="fd-check sm:col-span-2"><input type="hidden" name="is_visible" value="0"><input type="checkbox" name="is_visible" value="1"><span class="font-medium">{{ __('تظهر في المتجر') }}</span></label>
</x-form-dialog>

<x-form-dialog id="dlg-store-brand" :label="__('علامة تجارية')" :action="route('online-stores.brands.store', $store)" multipart :hint="__('الاسم نفسه في حقل «العلامة التجارية» بالأصناف، فتفتح العلامة منتجاتها في المتجر.')">
    <div><label class="label" for="br-name">{{ __('اسم العلامة') }}</label><input id="br-name" name="name" class="input" required maxlength="100" placeholder="{{ __('مثل: سامسونج') }}"></div>
    <div><label class="label" for="br-name-en">{{ __('الاسم بالإنجليزية') }}</label><input id="br-name-en" name="name_en" class="input" dir="ltr" maxlength="100" placeholder="Samsung"></div>
    <div class="sm:col-span-2"><label class="label" for="br-desc">{{ __('نبذة عن العلامة') }}</label><textarea id="br-desc" name="description" class="input" rows="3" maxlength="600" placeholder="{{ __('تظهر مع الشعار أعلى منتجات العلامة في المتجر.') }}"></textarea></div>
    <div class="sm:col-span-2"><label class="label" for="br-desc-en">{{ __('النبذة بالإنجليزية') }}</label><textarea id="br-desc-en" name="description_en" class="input" rows="3" dir="ltr" maxlength="600"></textarea></div>
    <div class="sm:col-span-2"><label class="label" for="br-logo">{{ __('الشعار') }}</label><input id="br-logo" type="file" name="logo" class="input" accept=".png,.jpg,.jpeg,.webp">
        <p class="mt-1 text-xs text-slate-500">{{ __('PNG شفاف أو JPG أو WebP حتى 2 ميجابايت. بلا شعار يظهر اسم العلامة.') }}</p>
        <label class="mt-2 inline-flex items-center gap-2 text-xs"><input type="hidden" name="remove_logo" value="0"><input type="checkbox" name="remove_logo" value="1"> {{ __('إزالة الشعار الحالي') }}</label></div>
    <label class="fd-check sm:col-span-2"><input type="hidden" name="in_store" value="0"><input type="checkbox" name="in_store" value="1"><span class="font-medium">{{ __('تظهر في قسم العلامات بالمتجر') }}</span></label>
</x-form-dialog>

<script>
    // مكتبة الأيقونات في نافذة الشارة (TAS-3776): البحث بالعربية أو الإنجليزية، والأيقونة المحفوظة تُعرض مختارة ولو لم تكن في المجموعة الأولى
    (() => {
        const dlg = document.getElementById('dlg-store-badge'), grid = dlg.querySelector('[data-sb-grid]'), tpl = grid.querySelector('[data-sb-own]');
        let seq = 0, t = null;
        async function find(q, keep = null) {
            const n = ++seq;
            grid.querySelectorAll('[data-sb-found]').forEach(l => l.remove());
            grid.querySelectorAll('[data-sb-own]').forEach(l => l.hidden = q.length >= 2 && !keep);
            if (q.length < 2) return;
            const icons = await fetch(`{{ route('icons.search', [], false) }}?q=${encodeURIComponent(q)}`, {headers: {Accept: 'application/json'}}).then(r => r.ok ? r.json() : {icons: []}).then(j => j.icons || []).catch(() => []);
            if (n !== seq) return;
            const own = new Set([...grid.querySelectorAll('[data-sb-own] input')].map(i => i.value));
            grid.prepend(...icons.filter(i => !own.has(i.key)).map(i => {
                const l = document.createElement('label'); l.className = tpl.className; l.title = i.name; l.dataset.sbFound = '';
                const r = document.createElement('input'); r.type = 'radio'; r.name = 'icon_key'; r.value = i.key; r.className = 'sr-only'; r.setAttribute('aria-label', i.name); r.checked = i.key === keep;
                l.append(r); l.insertAdjacentHTML('beforeend', i.svg.replace('size-6', 'size-5')); return l;
            }));
            if (keep) grid.querySelector(`input[value="${keep}"]`)?.click();
        }
        dlg.querySelector('[data-sb-search]').addEventListener('input', e => { clearTimeout(t); t = setTimeout(() => find(e.target.value.trim()), 250); });
        dlg.querySelector('[data-sb-search]').addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
        new MutationObserver(() => {
            if (!dlg.open) return;
            dlg.querySelector('[data-sb-search]').value = '';
            const car = dlg.querySelector('[name=carrier]'); if (car.selectedIndex < 0) car.selectedIndex = 0; // بلا شركة محفوظة: الأولى
            const saved = dlg.querySelector('[data-sb-saved]').value;
            if (saved && !grid.querySelector(`[data-sb-own] input[value="${saved}"]`)) find(saved, saved);
            else { find(''); const r = saved && grid.querySelector(`input[value="${saved}"]`); if (r) r.checked = true; }
        }).observe(dlg, {attributes: true, attributeFilter: ['open']});
    })();
    // أزرار الترتيب والإخفاء والحذف داخل نموذج التصميم: طلب مستقل بنموذج مؤقت
    document.addEventListener('click', (e) => {
        const b = e.target.closest('[data-mark-post]');
        if (!b || b.disabled || (b.dataset.confirm && !confirm(b.dataset.confirm))) return;
        const f = Object.assign(document.createElement('form'), { method: 'post', action: b.dataset.markPost });
        f.innerHTML = `<input type="hidden" name="_token" value="${document.querySelector('meta[name=csrf-token]').content}"><input type="hidden" name="action" value="${b.dataset.action}">`;
        document.body.append(f); f.submit();
    });
</script>
