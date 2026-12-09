{{-- ربط نسخة سطح المكتب بالمتجر (TAS-3110): تفتحه النسخة المثبتة بعد الدخول، والرمز يُسلَّم لها عبر window.sabeelDesktop فقط --}}
<x-layouts.app :title="__('ربط تطبيق سطح المكتب')">
    <section class="card mx-auto max-w-lg text-center" data-desktop-link="{{ isset($activated) ? 'done' : 'confirm' }}">
        <span class="mx-auto grid size-14 place-items-center rounded-2xl bg-slate-100 dark:bg-slate-800" aria-hidden="true">
            <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="12" rx="1.5"/><path d="M8 20h8M12 16v4"/></svg>
        </span>
        @isset($activated)
            <h2 class="mt-4 text-lg font-bold">{{ __('رُبط الجهاز بـ«:store»', ['store' => $store]) }}</h2>
            <p class="mt-2 text-sm text-slate-500" data-desktop-wait>{{ __('جارٍ فتح نقطة البيع…') }}</p>
            <p class="mt-2 hidden text-sm text-rose-600" data-desktop-browser>{{ __('هذه الصفحة تعمل داخل تطبيق سطح المكتب فقط.') }}</p>
            <script>
                (() => {
                    const app = window.sabeelDesktop;
                    if (!app?.activated) { document.querySelector('[data-desktop-wait]').hidden = true; document.querySelector('[data-desktop-browser]').classList.remove('hidden'); return; }
                    app.activated(@js($token), @js(route('pos')));
                })();
            </script>
        @else
            <h2 class="mt-4 text-lg font-bold">{{ __('ربط هذا الجهاز بـ«:store»', ['store' => $store]) }}</h2>
            <dl class="mt-4 grid grid-cols-2 gap-2 text-start text-sm">
                <dt class="text-slate-500">{{ __('النظام') }}</dt><dd>{{ __(\App\Models\DesktopDevice::PLATFORMS[$device['platform']]) }}@if (! empty($device['version'])) · <bdi dir="ltr">{{ $device['version'] }}</bdi>@endif</dd>
            </dl>
            <p class="mt-4 text-sm text-slate-500">{{ __('يعمل الجهاز ما دام اشتراك المتجر فعّالًا، ويظهر في «الإعدادات ← تطبيق سطح المكتب» ويمكن إبطاله منها.') }}</p>
            <p class="mt-2 hidden text-sm text-slate-500" data-desktop-auto>{{ __('جارٍ ربط الجهاز…') }}</p>
            <form method="POST" action="{{ route('desktop-link.activate') }}" class="mt-5" id="desktopLinkForm">
                @csrf
                @foreach (['device', 'platform', 'version'] as $f)<input type="hidden" name="{{ $f }}" value="{{ $device[$f] ?? '' }}">@endforeach
                <div class="mb-4 text-start"><label class="label" for="dl-name">{{ __('اسم هذا الجهاز') }}</label><input id="dl-name" name="name" class="input" maxlength="80" required value="{{ $device['name'] }}" placeholder="{{ __('مثل: صندوق 1') }}"></div>
                <button class="btn btn-primary w-full justify-center" data-desktop-activate>{{ __('ربط الجهاز') }}</button>
            </form>
            {{-- داخل التطبيق يُربط الجهاز تلقائيًا بعد الدخول (TAS-3273)، والنموذج يبقى ظاهرًا إن لم يُرسل --}}
            <script>
                (() => {
                    if (!window.sabeelDesktop?.activated) return;
                    document.querySelector('[data-desktop-auto]').classList.remove('hidden');
                    const form = document.getElementById('desktopLinkForm');
                    form.classList.add('hidden');
                    form.submit();
                    setTimeout(() => form.classList.remove('hidden'), 8000);
                })();
            </script>
        @endisset
    </section>
</x-layouts.app>
