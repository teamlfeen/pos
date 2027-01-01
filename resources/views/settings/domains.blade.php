@php
    use App\Models\EstablishmentDomain;
    use App\Support\StoreDomain;
    // صفحة «النطاقات» (TAS-2769): نطاق خاص لكل غرض مع حالته وخطواته وسجل DNS الخاص به، والرابط الفعلي لكل غرض
    $domains = $est->domains->keyBy('purpose');
    // المتاح بإضافته، والمربوط سابقًا يبقى ظاهرًا لإزالته ولو أُوقفت إضافته
    $purposes = array_filter(EstablishmentDomain::PURPOSES, fn ($p, $k) => isset(EstablishmentDomain::purposesFor($est)[$k]) || $domains->has($k), ARRAY_FILTER_USE_BOTH);
    $platformHost = parse_url(config('app.url'), PHP_URL_HOST);
    $ips = StoreDomain::targetIps();
    $cname = StoreDomain::targetCname();
    // اسم السجل في DNS: الجزء قبل النطاق الأساسي (pos من pos.mystore.com)، و@ للنطاق الأساسي نفسه
    $recordName = function (string $domain) {
        $parts = explode('.', $domain);

        return count($parts) > 2 ? implode('.', array_slice($parts, 0, -2)) : '@';
    };
    $records = fn (string $dn) => $cname ? [['CNAME', $recordName($dn), $cname]] : array_map(fn ($ip) => ['A', $recordName($dn), $ip], $ips);
    $examples = ['main' => 'pos.mystore.com', 'store' => 'shop.mystore.com', 'menu' => 'menu.mystore.com'];
    $openPaths = ['main' => '/login', 'store' => '/', 'menu' => '/'];
    // الرابط الذي تُبنى به روابط كل غرض الآن: نطاقه، ثم الأساسي، ثم نطاق المنصة
    $effective = fn (string $purpose) => parse_url(StoreDomain::rootFor($est, $purpose) ?? '', PHP_URL_HOST) ?: $platformHost;
    $source = function (string $purpose) use ($est) {
        if ($est->verifiedDomain($purpose)) {
            return __('نطاقه الخاص');
        }

        return $purpose !== 'main' && $est->verifiedDomain('main') ? __('النطاق الأساسي') : __('نطاق المنصة');
    };
@endphp
<x-layouts.app :title="__('النطاقات')">
    <x-slot:subtitle>{{ __('اربط نطاقًا تملكه لكل غرض بدل :host: الأساسي للدخول ونقطة البيع والروابط العامة، ونطاق للمتجر الإلكتروني، ونطاق للمنيو الإلكتروني.', ['host' => $platformHost]) }}</x-slot:subtitle>

    {{-- نظرة عامة: لكل غرض الرابط الفعلي الآن ومصدره وحالة نطاقه --}}
    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3" data-domain-overview>
        @foreach ($purposes as $purpose => [$label])
            @php $d = $domains->get($purpose); [$stText, $stTone] = $d?->state() ?? [__('غير مربوط'), null]; @endphp
            <a href="#domain-{{ $purpose }}" class="card !p-4 transition hover:border-slate-400 dark:hover:border-slate-600" data-overview="{{ $purpose }}">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold">{{ __($label) }}</span>
                    <span @class(['badge whitespace-nowrap', 'badge-'.$stTone => $stTone, 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' => ! $stTone])>{{ $stText }}</span>
                </div>
                <div class="mt-3 truncate text-lg font-semibold" dir="ltr" style="text-align:start">{{ $effective($purpose) }}</div>
                <div class="mt-1 text-xs text-slate-500">{{ __('الروابط الآن على :source', ['source' => $source($purpose)]) }}@if ($d?->redirect && $d->verified_at) · {{ __('روابط المنصة تُحوَّل إليه') }}@endif</div>
            </a>
        @endforeach
    </div>

    <div class="grid gap-6 xl:grid-cols-[1fr_24rem]">
        <div class="min-w-0 space-y-4">
            @foreach ($purposes as $purpose => [$label, $desc])
                @php
                    $d = $domains->get($purpose);
                    $mine = old('purpose') === $purpose;
                @endphp
                <section id="domain-{{ $purpose }}" class="card scroll-mt-20" data-domain-purpose="{{ $purpose }}">
                    <div class="mb-1 flex flex-wrap items-center gap-2">
                        <h2 class="text-lg font-bold">{{ __($label) }}</h2>
                        @if ($d)
                            <span class="font-semibold" dir="ltr">{{ $d->domain }}</span>
                            @php [$stText, $stTone] = $d->state(); @endphp
                            <span class="badge badge-{{ $stTone }}" @if ($d->pending()) data-domain-live="{{ route('manage.domain.status', $d) }}" data-state="{{ $stText }}" @endif>{{ $stText }}</span>
                        @endif
                    </div>
                    <p class="mb-4 text-sm text-slate-500">{{ __($desc) }}</p>
                    @if ($purpose === 'menu')
                        @php $menuBranch = \App\Models\Branch::with('activity:id,mode')->where(['establishment_id' => auth()->user()->establishment_id, 'is_active' => true])->orderBy('id')->get()->first(fn ($b) => $b->activity?->mode === 'restaurant'); @endphp
                        <div class="mb-4 flex flex-wrap items-center gap-2" data-menu-links>
                            @if ($menuBranch)<a href="{{ $menuBranch->menuUrl() }}" target="_blank" rel="noopener" class="btn btn-primary">{{ __('فتح المنيو') }} ↗</a>@endif
                            <a href="{{ route('menu-settings.index') }}" class="btn btn-ghost">{{ __('إعدادات المنيو وطرق الطلب') }}</a>
                        </div>
                    @endif

                    @if ($d)
                        {{-- خطوات الربط بحالتها --}}
                        <ol class="mb-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-4" data-domain-steps>
                            @foreach ($d->steps() as $i => $step)
                                <li @class(['flex items-center gap-2 rounded-xl border px-3 py-2 text-sm', 'border-slate-900 dark:border-white' => $step['done'], 'border-slate-200 text-slate-500 dark:border-slate-800' => ! $step['done']]) data-step="{{ $step['key'] }}" @if ($step['done']) data-done @endif>
                                    <span @class(['grid size-6 shrink-0 place-items-center rounded-full text-xs font-bold', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $step['done'], 'bg-slate-100 dark:bg-slate-800' => ! $step['done']])>{{ $step['done'] ? '✓' : $i + 1 }}</span>
                                    <span class="min-w-0">{{ $step['label'] }}</span>
                                </li>
                            @endforeach
                        </ol>

                        {{-- سجل DNS الخاص بهذا النطاق --}}
                        @if ($ips || $cname)
                            <div class="mb-4 overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
                                <table class="w-full text-sm">
                                    <thead><tr class="bg-slate-50 text-xs text-slate-500 dark:bg-slate-900"><th class="px-3 py-2 text-start font-medium">{{ __('النوع') }}</th><th class="px-3 py-2 text-start font-medium">{{ __('الاسم') }}</th><th class="px-3 py-2 text-start font-medium">{{ __('القيمة') }}</th></tr></thead>
                                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                        @foreach ($records($d->domain) as [$type, $name, $value])
                                            <tr><td class="px-3 py-2 font-semibold" dir="ltr">{{ $type }}</td><td class="px-3 py-2" dir="ltr"><code>{{ $name }}</code></td><td class="px-3 py-2" dir="ltr"><code class="select-all">{{ $value }}</code></td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            @if ($cname && $recordName($d->domain) === '@')<p class="mb-3 text-xs text-amber-700 dark:text-amber-400">{{ __('أغلب المزوّدين لا يقبلون CNAME على النطاق الأساسي: استخدم نطاقًا فرعيًا مثل :example، أو مزوّدًا يدعمه مثل Cloudflare.', ['example' => 'pos.'.$d->domain]) }}</p>@endif
                        @endif

                        <dl class="mb-4 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                            <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('DNS') }}</dt><dd class="font-medium">{{ $d->verified_at ? __('يشير إلى خادمنا') : __('لم يُضبط بعد') }}</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('شهادة الأمان') }}</dt><dd class="font-medium">{{ $d->ssl_ok_at ? __('سارية') : ($d->verified_at ? __('قيد الإصدار') : '—') }}</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('آخر تحقق') }}</dt><dd>{{ $d->checked_at ? ($d->checked_at->gt(now()->subMinute()) ? __('الآن') : $d->checked_at->diffForHumans()) : '—' }}</dd></div>
                            @if ($purpose !== 'main')<div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('روابط المنصة') }}</dt><dd class="font-medium">{{ $d->redirect ? __('تُحوَّل إلى النطاق') : __('تعمل كما هي') }}</dd></div>@endif
                        </dl>
                        @if ($d->error)<p class="mb-3 text-sm text-amber-700 dark:text-amber-400">{{ $d->error }}</p>@endif
                        @if ($d->verified_at && $d->ssl_error)<p class="mb-3 text-sm text-amber-700 dark:text-amber-400">{{ $d->ssl_error }}</p>@endif
                    @endif

                    @if ($isOwner)
                        <form method="POST" action="{{ route('manage.domain') }}" class="flex flex-wrap items-end gap-2">
                            @csrf @method('PUT')
                            <input type="hidden" name="purpose" value="{{ $purpose }}">
                            <div class="min-w-56 flex-1">
                                <label class="label" for="domain-input-{{ $purpose }}">{{ $d ? __('تغيير النطاق') : __('اسم النطاق') }}</label>
                                <input id="domain-input-{{ $purpose }}" name="custom_domain" class="input" dir="ltr" required maxlength="190" value="{{ $mine ? old('custom_domain') : $d?->domain }}" placeholder="{{ $examples[$purpose] }}" autocomplete="off" spellcheck="false">
                                @if ($mine)
                                    @error('custom_domain')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                    @error('purpose')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                @endif
                            </div>
                            <button class="btn btn-primary">{{ $d ? __('حفظ وتحقق') : __('ربط النطاق') }}</button>
                        </form>
                        @if ($d)
                            <div class="mt-3 flex flex-wrap items-center gap-3 text-sm">
                                <form method="POST" action="{{ route('manage.domain.verify', $d) }}">@csrf<button class="btn btn-ghost">{{ __('تحقق الآن') }}</button></form>
                                @if ($purpose !== 'main')
                                    <form method="POST" action="{{ route('manage.domain.redirect', $d) }}" data-redirect-form>
                                        @csrf @method('PUT')
                                        <input type="hidden" name="redirect" value="{{ $d->redirect ? 0 : 1 }}">
                                        <button class="btn btn-ghost" @disabled(! $d->verified_at && ! $d->redirect) title="{{ __('روابط :purpose على :host تُحوَّل إلى نطاقك', ['purpose' => __($label), 'host' => $platformHost]) }}">{{ $d->redirect ? __('إيقاف التحويل') : __('تحويل روابط المنصة إليه') }}</button>
                                    </form>
                                @endif
                                @if ($d->verified_at)<a href="https://{{ $d->domain }}{{ $openPaths[$purpose] }}" target="_blank" rel="noopener" class="text-slate-600 hover:underline dark:text-slate-300">{{ __('افتح على نطاقك') }} ↗</a>@endif
                                <form method="POST" action="{{ route('manage.domain.destroy', $d) }}" class="ms-auto" onsubmit="return confirm(@js(__('إزالة النطاق :domain؟ تعود روابطه إلى النطاق الأساسي أو نطاق المنصة.', ['domain' => $d->domain])))">@csrf @method('DELETE')<button class="text-red-600 hover:underline">{{ __('إزالة النطاق') }}</button></form>
                            </div>
                        @endif
                    @elseif (! $d)
                        <p class="text-sm text-slate-500">{{ __('يربط مالك المنشأة النطاق من هنا.') }}</p>
                    @endif
                </section>
            @endforeach
            @if (count($purposes) < count(EstablishmentDomain::PURPOSES))
                <p class="text-xs text-slate-500">{{ __('نطاق المتجر الإلكتروني ونطاق المنيو الإلكتروني يظهران حين تُفعَّل إضافتهما.') }} <a href="{{ route('addons.index') }}" class="underline">{{ __('الإضافات') }}</a></p>
            @endif
        </div>

        {{-- الطريقة: خطوات عامة وملاحظات DNS --}}
        <aside class="card h-fit space-y-4 xl:sticky xl:top-20">
            <div>
                <h2 class="mb-2 font-bold">{{ __('خطوات الربط') }}</h2>
                <ol class="list-decimal space-y-1.5 ps-5 text-sm text-slate-600 dark:text-slate-300">
                    <li>{{ __('اكتب النطاق في خانة غرضه واضغط «ربط النطاق».') }}</li>
                    <li>{{ __('أضف سجل DNS الظاهر تحته في لوحة النطاق لدى مزوّدك (GoDaddy أو Namecheap أو Cloudflare…).') }}</li>
                    <li>{{ __('اضغط «تحقق الآن» بعد دقائق، فيُفعَّل النطاق حين يشير إلى خادمنا.') }}</li>
                    <li>{{ __('افتح النطاق مرة، فتصدر شهادة الأمان (HTTPS) تلقائيًا، ثم أعد التحقق.') }}</li>
                    <li>{{ __('للمتجر والمنيو: اختر «تحويل روابط المنصة إليه» ليصل العملاء إلى نطاقك دائمًا.') }}</li>
                </ol>
            </div>
            {{-- السجل المطلوب لأي نطاق، والاسم يظهر تحت كل نطاق بعد ربطه --}}
            @if ($ips || $cname)
                <div data-dns-target>
                    <h2 class="mb-2 font-bold">{{ __('سجل DNS المطلوب') }}</h2>
                    <dl class="space-y-1.5 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('النوع') }}</dt><dd class="font-semibold" dir="ltr">{{ $cname ? 'CNAME' : 'A' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('القيمة') }}</dt><dd dir="ltr"><code class="select-all">{{ $cname ?: implode(' · ', $ips) }}</code></dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('الاسم') }}</dt><dd>{{ __('الجزء قبل نطاقك، مثل shop من :example', ['example' => 'shop.mystore.com']) }}</dd></div>
                    </dl>
                </div>
            @else
                <p class="text-sm text-amber-700 dark:text-amber-400">{{ __('عنوان الخادم غير مضبوط في المنصة بعد (POS_DOMAIN_IP)، فتواصل مع الدعم.') }}</p>
            @endif
            <ul class="list-disc space-y-1 border-t border-slate-200 pt-4 ps-5 text-xs text-slate-500 dark:border-slate-800">
                <li>{{ __('بلا نطاق خاص يعمل المتجر والمنيو على النطاق الأساسي، وبلا نطاق أساسي تعمل كلها على :host.', ['host' => $platformHost]) }}</li>
                <li>{{ __('إن كان نطاقك على Cloudflare فاجعل السجل «DNS only» (السحابة رمادية)، لأن الشهادة تصدر من خادمنا.') }}</li>
                <li>{{ __('قد يستغرق انتشار السجل من دقائق إلى ساعة.') }}</li>
                <li>{{ __('يبقى :host يعمل كما هو، والجلسات على نطاقك لمستخدمي متجرك فقط.', ['host' => $platformHost]) }}</li>
            </ul>
            <a href="{{ route('domain-ownership.index') }}" class="block border-t border-slate-200 pt-4 text-sm font-semibold hover:underline dark:border-slate-800" data-ownership-link>{{ __('إثبات ملكية النطاق لفيسبوك وجوجل وغيرها') }}</a>
        </aside>
    </div>
    {{-- النطاق غير المكتمل يُفحص كل 15 ثانية أثناء فتح الصفحة، وتتحدث الصفحة حين تتغير حالته --}}
    <script>
        document.querySelectorAll('[data-domain-live]').forEach((badge) => {
            let left = 40;
            const tick = async () => {
                if (document.hidden) return setTimeout(tick, 15000);
                const res = await fetch(badge.dataset.domainLive, {headers: {Accept: 'application/json'}}).catch(() => null);
                const data = res && res.ok ? await res.json().catch(() => null) : null;
                if (data && (data.state !== badge.dataset.state || !data.pending)) return location.reload();
                if (--left > 0) setTimeout(tick, 15000);
            };
            setTimeout(tick, 3000);
        });
    </script>
</x-layouts.app>
