{{-- تبويب «النطاق»: نطاق خاص لكل غرض (الأساسي، والمتجر الإلكتروني، والمنيو الإلكتروني — TAS-2730) مع تعليمات DNS والتحقق --}}
@php
    $domains = $est->domains->keyBy('purpose');
    // المتاح بإضافته، والمربوط سابقًا يبقى ظاهرًا لإزالته ولو أُوقفت إضافته
    $purposes = array_filter(\App\Models\EstablishmentDomain::PURPOSES, fn ($p, $k) => isset(\App\Models\EstablishmentDomain::purposesFor($est)[$k]) || $domains->has($k), ARRAY_FILTER_USE_BOTH);
    $ips = \App\Support\StoreDomain::targetIps();
    $cname = \App\Support\StoreDomain::targetCname();
    // اسم السجل في DNS لكل نطاق: الجزء قبل النطاق الأساسي (pos من pos.mystore.com)، و@ للنطاق الأساسي نفسه
    $recordName = function (string $domain) {
        $parts = explode('.', $domain);

        return count($parts) > 2 ? implode('.', array_slice($parts, 0, -2)) : '@';
    };
    $dnsDomains = $domains->isNotEmpty() ? $domains->pluck('domain')->all() : ['pos.mystore.com'];
    $examples = ['main' => 'pos.mystore.com', 'store' => 'shop.mystore.com', 'menu' => 'menu.mystore.com'];
    $openPaths = ['main' => '/login', 'store' => '/', 'menu' => '/'];
@endphp
<section data-panel="domain" role="tabpanel" hidden>
    <div class="grid gap-4 lg:grid-cols-2">
        <div class="space-y-4">
            <p class="text-sm text-slate-500">{{ __('اربط نطاقًا تملكه لكل غرض بدل :host. والمتجر والمنيو بلا نطاق خاص يعملان على النطاق الأساسي.', ['host' => parse_url(config('app.url'), PHP_URL_HOST)]) }}</p>
            @foreach ($purposes as $purpose => [$label, $desc])
                @php
                    $d = $domains->get($purpose);
                    $verified = (bool) $d?->verified_at;
                    $mine = old('purpose') === $purpose;
                @endphp
                <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800" data-domain-purpose="{{ $purpose }}">
                    <div class="mb-1 flex flex-wrap items-center gap-2">
                        <span class="font-bold">{{ __($label) }}</span>
                        @if ($d)
                            <span class="font-semibold" dir="ltr">{{ $d->domain }}</span>
                            <span @class(['badge', 'badge-good' => $verified, 'badge-warn' => ! $verified])>{{ $verified ? __('مفعّل') : __('بانتظار إعداد DNS') }}</span>
                        @endif
                    </div>
                    <p class="mb-3 text-sm text-slate-500">{{ __($desc) }}</p>
                    @if ($d?->checked_at)<p class="mb-2 text-xs text-slate-500">{{ __('آخر تحقق: :time', ['time' => $d->checked_at->gt(now()->subMinute()) ? __('الآن') : $d->checked_at->diffForHumans()]) }}</p>@endif
                    @if ($d?->error)<p class="mb-3 text-sm text-amber-700 dark:text-amber-400">{{ $d->error }}</p>@endif
                    @if ($isOwner)
                        <form method="POST" action="{{ route('manage.domain') }}#tab-domain" class="flex flex-wrap items-end gap-2">
                            @csrf @method('PUT')
                            <input type="hidden" name="purpose" value="{{ $purpose }}">
                            <div class="min-w-56 flex-1">
                                <label class="label" for="domain-{{ $purpose }}">{{ __('النطاق') }}</label>
                                <input id="domain-{{ $purpose }}" name="custom_domain" class="input" dir="ltr" required maxlength="190" value="{{ $mine ? old('custom_domain') : $d?->domain }}" placeholder="{{ $examples[$purpose] }}" autocomplete="off" spellcheck="false">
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
                                @if ($verified)<a href="https://{{ $d->domain }}{{ $openPaths[$purpose] }}" target="_blank" rel="noopener" class="text-slate-600 hover:underline dark:text-slate-300">{{ __('افتح على نطاقك') }} ↗</a>@endif
                                <form method="POST" action="{{ route('manage.domain.destroy', $d) }}" class="ms-auto" onsubmit="return confirm(@js(__('إزالة النطاق :domain؟ تعود روابطه إلى النطاق الأساسي أو نطاق المنصة.', ['domain' => $d->domain])))">@csrf @method('DELETE')<button class="text-red-600 hover:underline">{{ __('إزالة النطاق') }}</button></form>
                            </div>
                        @endif
                    @elseif (! $d)
                        <p class="text-sm text-slate-500">{{ __('يربط مالك المنشأة النطاق من هنا.') }}</p>
                    @endif
                </div>
            @endforeach
            @if (count($purposes) < count(\App\Models\EstablishmentDomain::PURPOSES))
                <p class="text-xs text-slate-500">{{ __('نطاق المتجر الإلكتروني ونطاق المنيو الإلكتروني يظهران حين تُفعَّل إضافتهما.') }}</p>
            @endif
        </div>

        <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
            <div class="mb-1 font-bold">{{ __('إعداد DNS') }}</div>
            <p class="mb-3 text-sm text-slate-500">{{ __('أضف هذا السجل في لوحة النطاق لدى مزوّدك (GoDaddy أو Namecheap أو Cloudflare…) لكل نطاق تربطه، ثم اضغط «تحقق الآن».') }}</p>
            @if ($ips || $cname)
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="text-start text-xs text-slate-500"><th class="py-1 text-start font-medium">{{ __('النوع') }}</th><th class="py-1 text-start font-medium">{{ __('الاسم') }}</th><th class="py-1 text-start font-medium">{{ __('القيمة') }}</th></tr></thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($dnsDomains as $dn)
                                @if ($cname)<tr><td class="py-2 font-semibold" dir="ltr">CNAME</td><td class="py-2" dir="ltr"><code>{{ $recordName($dn) }}</code></td><td class="py-2" dir="ltr"><code class="select-all">{{ $cname }}</code></td></tr>@endif
                                @foreach ($cname ? [] : $ips as $ip)<tr><td class="py-2 font-semibold" dir="ltr">A</td><td class="py-2" dir="ltr"><code>{{ $recordName($dn) }}</code></td><td class="py-2" dir="ltr"><code class="select-all">{{ $ip }}</code></td></tr>@endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @php $apex = collect($dnsDomains)->first(fn ($dn) => $recordName($dn) === '@'); @endphp
                @if ($cname && $apex)<p class="mt-2 text-xs text-amber-700 dark:text-amber-400">{{ __('أغلب المزوّدين لا يقبلون CNAME على النطاق الأساسي: استخدم نطاقًا فرعيًا مثل :example، أو مزوّدًا يدعمه مثل Cloudflare.', ['example' => 'pos.'.$apex]) }}</p>@endif
                <ul class="mt-3 list-disc space-y-1 ps-5 text-xs text-slate-500">
                    <li>{{ __('إن كان نطاقك على Cloudflare فاجعل السجل «DNS only» (السحابة رمادية)، لأن الشهادة تصدر من خادمنا.') }}</li>
                    <li>{{ __('قد يستغرق انتشار السجل من دقائق إلى ساعة. وتصدر شهادة الأمان (HTTPS) تلقائيًا عند أول زيارة بعد التفعيل.') }}</li>
                    <li>{{ __('يبقى :host يعمل كما هو، والجلسات على نطاقك لمستخدمي متجرك فقط.', ['host' => parse_url(config('app.url'), PHP_URL_HOST)]) }}</li>
                </ul>
            @else
                <p class="text-sm text-amber-700 dark:text-amber-400">{{ __('عنوان الخادم غير مضبوط في المنصة بعد (POS_DOMAIN_IP)، فتواصل مع الدعم.') }}</p>
            @endif
        </div>
    </div>
</section>
