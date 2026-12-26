{{-- ورقة دفع لفين داخل صفحتنا (TAS-3193): lfeen-pay.js من أصل صفحة الدفع نفسها، والمظهر واللغة من صفحتنا.
     رسالة الإغلاق ليست إثبات دفع: كل نتيجة تذهب إلى $returnUrl فيسأل الخادم لفين، إلا «أغلقها بلا دفع» فتبقى الدفعة مفتوحة
     ويختار الدافع المتابعة أو الإلغاء. إن لم يُحمَّل السكربت تُفتح صفحة الدفع نفسها كما كانت. --}}
<div class="card space-y-3 text-center" data-lfp-sheet data-script="{{ $script }}" data-checkout="{{ $p->redirect_url }}" data-page="{{ \App\Payments\LfeenPayments\Payments::checkoutUrl($p) }}" data-method="{{ $method }}"
     data-return="{{ $returnUrl }}" data-lang="{{ app()->getLocale() === 'en' ? 'en' : 'ar' }}">
    <div data-lfp-state="open" class="space-y-3">
        <svg class="mx-auto size-10 animate-spin text-slate-400 motion-reduce:animate-none" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"/><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
        <h1 class="text-lg font-bold" aria-live="polite" data-lfp-title>{{ __('جارٍ فتح نافذة الدفع') }}</h1>
    </div>
    <div data-lfp-state="closed" class="space-y-3" hidden>
        <h1 class="text-lg font-bold">{{ __('أغلقت نافذة الدفع') }}</h1>
        <p class="text-sm text-slate-600 dark:text-slate-300">{{ __('لم يكتمل الدفع ولم يُخصم أي مبلغ. يمكنك المتابعة الآن.') }}</p>
    </div>
    <p class="text-2xl font-extrabold tabular-nums"><bdi>{{ number_format((float) $p->amount, 2) }}</bdi> {{ __('ر.س') }}</p>
    @if ($payee)<p class="text-sm text-slate-600 dark:text-slate-300">{{ __('الدفع إلى :name عبر لفين', ['name' => $payee]) }}</p>@endif
    {{-- LfeenPay.mount: نموذج الدفع في الصفحة نفسها بلا إطار لفين، فخانات HyperPay تحت صفحتنا مباشرة (Safari على iPhone يرفض الإطار داخل إطار) --}}
    <div id="lfeen-payment" class="text-start" data-lfp-mount hidden></div>
    <div class="grid gap-2" data-lfp-state="closed" hidden>
        <button type="button" class="btn btn-primary w-full" data-lfp-reopen>{{ __('متابعة الدفع') }}</button>
        <a href="{{ $cancelUrl }}" class="btn btn-ghost w-full border border-slate-300 dark:border-slate-700">{{ __('إلغاء الدفع والعودة') }}</a>
    </div>
    <noscript><a href="{{ \App\Payments\LfeenPayments\Payments::checkoutUrl($p) }}" class="btn btn-primary w-full">{{ __('متابعة الدفع') }}</a></noscript>
</div>
<script>
    (() => {
        const box = document.querySelector('[data-lfp-sheet]');
        const d = box.dataset;
        const show = state => box.querySelectorAll('[data-lfp-state]').forEach(el => { el.hidden = el.dataset.lfpState !== state; });
        // تعذّر تحميل الورقة: صفحة الدفع نفسها، ونتيجتها تعود إلى رابط الرجوع كالمعتاد
        const page = () => location.replace(d.page);
        let opened = false;
        const theme = () => document.documentElement.classList.contains('dark') ? 'dark' : 'light';
        // داخل الصفحة: البطاقة و3-D Secure هنا، وApple Pay يفتح صفحة لفين في التبويب نفسه، وكلاهما يعود إلى رابط الرجوع
        function mount() {
            const el = box.querySelector('[data-lfp-mount]');
            el.hidden = false;
            box.querySelector('[data-lfp-title]').textContent = @js(__('جارٍ تحميل نموذج الدفع'));
            window.LfeenPay.mount(el, {
                checkoutUrl: d.checkout, method: d.method, lang: d.lang, theme: theme(),
                onStatus: e => {
                    if (e.type === 'ready') show('');
                    if (e.type === 'requires_action' || e.type === 'processing') {
                        show('open');
                        box.querySelector('[data-lfp-title]').textContent = @js(__('جارٍ تأكيد الدفع'));
                    }
                    // النتيجة: النموذج نفسه يعود إلى return_url بـ ?payment_intent=…، فلا تحويل من هنا (ميادة 07/12)
                    if (e.type === 'succeeded' || e.type === 'failed') {
                        show('open');
                        box.querySelector('[data-lfp-title]').textContent = @js(__('جارٍ تأكيد الدفع'));
                    }
                },
            });
            opened = true;
        }
        function open() {
            show('open');
            box.querySelector('[data-lfp-title]').textContent = @js(__('جارٍ فتح نافذة الدفع'));
            try {
                window.LfeenPay.open({
                    checkoutUrl: d.checkout, method: d.method, lang: d.lang,
                    theme: theme(),
                    onStatus: e => {
                        if (e.type === 'ready') box.querySelector('[data-lfp-title]').textContent = @js(__('أكمل الدفع في النافذة'));
                        if (e.type === 'requires_action' || e.type === 'processing') box.querySelector('[data-lfp-title]').textContent = @js(__('جارٍ تأكيد الدفع'));
                    },
                    onClose: r => {
                        if (r.status === 'redirected') return; // الورقة نفسها فتحت صفحة الدفع
                        if (r.status === 'canceled') return show('closed');
                        show('open');
                        box.querySelector('[data-lfp-title]').textContent = @js(__('جارٍ تأكيد الدفع'));
                        location.replace(d.return);
                    },
                });
                opened = true;
            } catch { page(); }
        }
        box.querySelector('[data-lfp-reopen]').addEventListener('click', open);
        const s = document.createElement('script');
        s.src = d.script;
        // mount أولًا إن كانت نسخة السكربت تدعمه، والنافذة احتياط
        s.onload = () => {
            if (!window.LfeenPay) return page();
            if (typeof window.LfeenPay.mount === 'function') {
                try { return mount(); } catch { box.querySelector('[data-lfp-mount]').hidden = true; }
            }
            open();
        };
        s.onerror = page;
        document.head.appendChild(s);
        setTimeout(() => { if (!opened) page(); }, 12000);
    })();
</script>
