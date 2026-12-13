{{-- دعوة «ثبّت التطبيق» (TAS-3446): على الآيباد والجوال فقط، مرة واحدة حتى تُغلق أو يُثبَّت، ولا تظهر في التطبيق المثبّت ولا داخل تطبيق الموظف.
     أندرويد: زر «تثبيت» من beforeinstallprompt. الآيباد والآيفون: خطوتا «مشاركة ← إضافة إلى الشاشة الرئيسية» (لا يوجد زر تثبيت في Safari).
     لا تظهر وحدها في نقطة البيع (تغطي زر الدفع)، ويفتحها في أي وقت عنصر [data-install-open] في قائمة المستخدم --}}
@php $appName = \App\Support\StoreDomain::current()?->brandLabel() ?? __('نظام :brand', ['brand' => \App\Support\Brand::name()]); @endphp
<div id="installApp" class="fixed inset-x-3 bottom-3 z-[60] mx-auto hidden max-w-md rounded-2xl border border-slate-200 bg-white p-4 shadow-2xl print:hidden sm:bottom-5 dark:border-slate-700 dark:bg-slate-900" style="margin-bottom: env(safe-area-inset-bottom)" role="dialog" aria-labelledby="installAppTitle" data-install-app>
    <div class="flex items-start gap-3">
        <img src="{{ asset('brand/icon-192.png') }}" alt="" class="size-12 shrink-0 rounded-xl">
        <div class="min-w-0 flex-1">
            <h2 id="installAppTitle" class="font-bold text-slate-900 dark:text-white">{{ __('ثبّت :name على جهازك', ['name' => $appName]) }}</h2>
            <p class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ __('يفتح من أيقونته على الشاشة الرئيسية بملء الشاشة مثل أي تطبيق، وتبقى مسجّل الدخول فيه.') }}</p>
        </div>
        <button type="button" class="-m-1 rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200" aria-label="{{ __('إغلاق') }}" data-install-close>
            <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
    </div>
    {{-- الآيباد والآيفون --}}
    <ol class="mt-3 hidden space-y-2 rounded-xl bg-slate-50 p-3 text-sm dark:bg-slate-800/60" data-install-ios>
        <li class="flex items-center gap-2"><span class="grid size-6 shrink-0 place-items-center rounded-full bg-brand-600 text-xs font-bold text-on-brand">1</span>
            <span>{{ __('اضغط زر المشاركة') }}</span>
            <svg class="size-5 shrink-0 text-slate-700 dark:text-slate-200" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-label="{{ __('مشاركة') }}"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12M8 7l4-4 4 4"/><path stroke-linecap="round" stroke-linejoin="round" d="M8 11H6a1 1 0 00-1 1v8a1 1 0 001 1h12a1 1 0 001-1v-8a1 1 0 00-1-1h-2"/></svg>
            <span class="text-slate-500">{{ __('في شريط المتصفح') }}</span></li>
        <li class="flex items-center gap-2"><span class="grid size-6 shrink-0 place-items-center rounded-full bg-brand-600 text-xs font-bold text-on-brand">2</span>
            <span>{{ __('اختر «إضافة إلى الشاشة الرئيسية» ثم «إضافة»') }}</span></li>
    </ol>
    <div class="mt-3 flex justify-end gap-2">
        <button type="button" class="btn btn-ghost !py-2 text-sm" data-install-close data-install-later>{{ __('ليس الآن') }}</button>
        <button type="button" class="btn btn-primary hidden !py-2 text-sm" data-install-go>{{ __('تثبيت') }}</button>
        <button type="button" class="btn btn-primary hidden !py-2 text-sm" data-install-close data-install-ok>{{ __('فهمت') }}</button>
    </div>
</div>
<script>
    (() => {
        const card = document.getElementById('installApp'), h = document.documentElement, ua = navigator.userAgent;
        const ios = /iPhone|iPad|iPod/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1);
        const android = /Android/.test(ua);
        const installed = () => h.classList.contains('pwa') || matchMedia('(display-mode: standalone)').matches || navigator.standalone;
        if (!card || installed() || h.classList.contains('in-frame') || h.classList.contains('in-app') || !(ios || android)) return;

        const KEY = 'installAppDone', auto = !['pos', 'rentals.pos'].includes(document.body.dataset.route);
        let deferred = null;
        const $ = (s) => card.querySelectorAll(s);
        const show = () => {
            $('[data-install-ios]').forEach(el => el.classList.toggle('hidden', !ios));
            $('[data-install-ok]').forEach(el => el.classList.toggle('hidden', !ios));
            $('[data-install-later]').forEach(el => el.classList.toggle('hidden', ios));
            $('[data-install-go]').forEach(el => el.classList.toggle('hidden', !deferred));
            card.classList.remove('hidden');
        };
        const done = () => { card.classList.add('hidden'); try { localStorage[KEY] = '1'; } catch (e) {} };
        const seen = () => { try { return localStorage[KEY] === '1'; } catch (e) { return true; } };

        $('[data-install-close]').forEach(b => b.addEventListener('click', done));
        $('[data-install-go]').forEach(b => b.addEventListener('click', async () => {
            if (!deferred) return;
            deferred.prompt();
            const r = await deferred.userChoice.catch(() => null);
            deferred = null;
            if (r?.outcome === 'accepted') done(); else card.classList.add('hidden');
        }));
        // عنصر القائمة يظهر حيث يمكن التثبيت فعلًا (أندرويد بعد الحدث، والآيباد والآيفون دائمًا)
        const openers = () => document.querySelectorAll('[data-install-open]');
        const enableOpeners = () => openers().forEach(el => { el.classList.remove('hidden'); el.onclick = () => { el.closest('details')?.removeAttribute('open'); show(); }; });

        if (ios) {
            enableOpeners();
            if (auto && !seen()) setTimeout(show, 1500);
        }
        addEventListener('beforeinstallprompt', (e) => {
            e.preventDefault();
            deferred = e;
            enableOpeners();
            if (auto && !seen()) show();
        });
        addEventListener('appinstalled', () => { done(); openers().forEach(el => el.classList.add('hidden')); });
    })();
</script>
