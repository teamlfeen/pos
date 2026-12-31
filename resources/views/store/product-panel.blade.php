{{-- فتح المنتج في لوحة جانبية (يمين أو يسار) أو نافذة منبثقة بدل الانتقال إلى صفحته (TAS-2925)، حسب اختيار التاجر لكل جهاز.
     المحتوى صفحة المنتج نفسها (?embed=1) بكل ما فيها: الصور والخيارات ونموذج الطلب والمرفقات وشريط الشراء.
     العنوان في المتصفح يصير رابط المنتج، فالرجوع يغلق اللوحة، والرابط المنسوخ أو المحدَّث يفتح الصفحة الكاملة --}}
@php $side = $mode === 'right' || $mode === 'left'; @endphp
<dialog id="productPanel" aria-label="{{ __('تفاصيل المنتج') }}" data-mode="{{ $mode }}"
    @class(['pp m-0 flex-col overflow-hidden bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-black/50 open:flex dark:bg-slate-900 dark:text-slate-100',
        'h-dvh max-h-none w-full max-w-none sm:w-[min(38rem,100vw)]' => $side,
        'pp-right' => $mode === 'right', 'pp-left' => $mode === 'left',
        'pp-modal mt-auto h-[92dvh] max-h-none w-full max-w-none rounded-t-3xl sm:m-auto sm:h-[min(54rem,calc(100dvh-3rem))] sm:w-[min(72rem,calc(100vw-3rem))] sm:rounded-3xl' => ! $side])>
    {{-- العنوان في بداية السطر (يمين العربية) والأزرار في نهايته، و× في الطرف كما في النوافذ المعتادة (#79) --}}
    <div class="flex shrink-0 items-center gap-2 border-b border-slate-200 py-2 pe-2 ps-5 dark:border-slate-800">
        <h2 class="min-w-0 flex-1 truncate text-base font-bold outline-none" tabindex="-1" autofocus data-pp-title>{{ __('تفاصيل المنتج') }}</h2>
        <a href="#" class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-semibold text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white" data-pp-full title="{{ __('عرض الصفحة كاملة') }}">
            <svg class="h-4 w-4 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>
            <span class="max-sm:sr-only">{{ __('عرض الصفحة كاملة') }}</span>
        </a>
        <button type="button" class="grid h-10 w-10 shrink-0 place-items-center rounded-full text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white" data-pp-close aria-label="{{ __('إغلاق') }}">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
        </button>
    </div>
    <div class="relative min-h-0 flex-1" data-pp-holder data-title="{{ __('تفاصيل المنتج') }}">
        <div class="absolute inset-0 grid place-items-center text-sm text-slate-500" data-pp-loading>
            <span class="inline-flex items-center gap-2"><span class="h-4 w-4 animate-spin rounded-full border-2 border-slate-300 border-t-slate-900 dark:border-slate-600 dark:border-t-white"></span>{{ __('جارٍ التحميل…') }}</span>
        </div>
    </div>
</dialog>
<style>
    /* اللوحة على الحافة التي اختارها التاجر (يمين أو يسار فعليًا، في العربية والإنجليزية) */
    dialog.pp-right { margin-left: auto; margin-right: 0; }
    dialog.pp-left { margin-right: auto; margin-left: 0; }
    dialog.pp-right[open] { animation: pp-from-right .22s ease-out; }
    dialog.pp-left[open] { animation: pp-from-left .22s ease-out; }
    dialog.pp-modal[open] { animation: pp-pop .18s ease-out; }
    @keyframes pp-from-right { from { transform: translateX(100%); } }
    @keyframes pp-from-left { from { transform: translateX(-100%); } }
    @keyframes pp-pop { from { transform: translateY(1.5rem); opacity: .4; } }
    @media (prefers-reduced-motion: reduce) { dialog.pp[open] { animation: none; } }
    html:has(dialog.pp[open]) { overflow: hidden; }
</style>
<script>
(() => {
    const dlg = document.getElementById('productPanel'), holder = dlg.querySelector('[data-pp-holder]'), loading = dlg.querySelector('[data-pp-loading]'), title = dlg.querySelector('[data-pp-title]');
    // مؤشر التحميل بشعار المتجر (طلب حسن 06/12) بدل الدائرة العامة، كما في الانتقال بين الصفحات
    const brandBox = document.querySelector('#brandLoader .bl-box');
    if (brandBox) { loading.replaceChildren(brandBox.cloneNode(true)); loading.style.setProperty('--bl-c', document.getElementById('brandLoader').style.getPropertyValue('--bl-c')); }
    const embedUrl = href => { const u = new URL(href, location.href); u.searchParams.set('embed', '1'); return u.href; };
    let frame = null;
    // إطار جديد في كل فتح: تغيير src لإطار قائم يضيف خطوات إلى سجل المتصفح فيفسد زر الرجوع
    function load(href) {
        frame?.remove();
        frame = document.createElement('iframe');
        frame.className = 'absolute inset-0 h-full w-full border-0 bg-transparent opacity-0 transition-opacity';
        frame.title = holder.dataset.title;
        frame.src = embedUrl(href);
        frame.addEventListener('load', () => {
            loading.hidden = true; frame?.classList.remove('opacity-0');
            // اسم المنتج من الصفحة نفسها (النطاق نفسه)
            try { const h = frame?.contentDocument?.querySelector('h1')?.textContent.trim(); if (h) title.textContent = h; } catch {}
        });
        holder.append(frame);
    }
    function open(href, name) {
        loading.hidden = false;
        title.textContent = name || holder.dataset.title;
        load(href);
        dlg.querySelector('[data-pp-full]').href = href;
        if (!dlg.open) { dlg.showModal(); history.pushState({productPanel: true}, '', href); }
        else history.replaceState({productPanel: true}, '', href);
    }
    function shut() { if (dlg.open) dlg.close(); }
    // الإغلاق بأي طريقة (الزر، Esc، الخلفية) يرجع العنوان كما كان
    dlg.addEventListener('close', () => { frame?.remove(); frame = null; if (history.state?.productPanel) history.back(); });
    addEventListener('popstate', () => { if (dlg.open && !history.state?.productPanel) dlg.close(); });
    dlg.querySelector('[data-pp-close]').onclick = shut;
    dlg.addEventListener('click', e => { if (e.target === dlg) shut(); });
    // من صفحة المنتج داخل اللوحة: أُضيف إلى السلة، أو Esc
    addEventListener('message', e => {
        if (e.origin !== location.origin || !frame || e.source !== frame.contentWindow) return;
        if (e.data?.type === 'store:added') { shut(); window.Cart?.badge(); window.Cart?.toast(e.data.text); }
        if (e.data?.type === 'store:close') shut();
    });
    // روابط المنتجات في البطاقات (الصورة والاسم)، و«اختر الخيارات» يفتح العرض السريع (data-quick، TAS-4280)؛ النقر مع Ctrl أو Cmd أو بالزر الأوسط يبقى صفحة في تبويب جديد
    document.addEventListener('click', e => {
        const a = e.target.closest('a[data-product-link]');
        if (!a || a.hasAttribute('data-quick') || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        e.preventDefault(); open(a.href, a.querySelector('img')?.alt || a.textContent.trim());
    });
})();
</script>
