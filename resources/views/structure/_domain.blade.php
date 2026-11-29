{{-- تبويب «النطاق»: ربط نطاق خاص بالمتجر (pos.mystore.com) مع تعليمات DNS والتحقق --}}
@php
    $domain = $est->custom_domain;
    $verified = (bool) $est->domain_verified_at;
    $ips = \App\Support\StoreDomain::targetIps();
    $cname = \App\Support\StoreDomain::targetCname();
    // اسم السجل في DNS: الجزء قبل النطاق الأساسي (pos من pos.mystore.com)، و@ للنطاق الأساسي نفسه
    $parts = $domain ? explode('.', $domain) : ['pos', 'mystore', 'com'];
    $recordName = count($parts) > 2 ? implode('.', array_slice($parts, 0, -2)) : '@';
@endphp
<section data-panel="domain" role="tabpanel" hidden>
    <div class="grid gap-4 lg:grid-cols-2">
        <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
            <div class="mb-1 font-bold">{{ __('نطاق متجرك') }}</div>
            <p class="mb-4 text-sm text-slate-500">{{ __('اربط نطاقًا تملكه، مثل pos.mystore.com، فيعمل عليه الدخول ونقطة البيع، وتُرسل به روابط الفواتير والمتجر الإلكتروني والقائمة وبطاقات المحفظة بدل :host.', ['host' => parse_url(config('app.url'), PHP_URL_HOST)]) }}</p>
            @if ($domain)
                <div class="mb-4 flex flex-wrap items-center gap-2 rounded-lg bg-slate-50 px-3 py-2 dark:bg-slate-800/60">
                    <span class="font-semibold" dir="ltr">{{ $domain }}</span>
                    @if ($verified)
                        <span class="badge badge-ok">{{ __('مفعّل') }}</span>
                    @else
                        <span class="badge badge-warn">{{ __('بانتظار إعداد DNS') }}</span>
                    @endif
                    @if ($est->domain_checked_at)<span class="text-xs text-slate-500">{{ __('آخر تحقق: :time', ['time' => $est->domain_checked_at->gt(now()->subMinute()) ? __('الآن') : $est->domain_checked_at->diffForHumans()]) }}</span>@endif
                </div>
                @if ($est->domain_error)<p class="mb-4 text-sm text-amber-700 dark:text-amber-400">{{ $est->domain_error }}</p>@endif
            @endif
            @if ($isOwner)
                <form method="POST" action="{{ route('manage.domain') }}#tab-domain" class="flex flex-wrap items-end gap-2">
                    @csrf @method('PUT')
                    <div class="min-w-56 flex-1">
                        <label class="label" for="custom_domain">{{ __('النطاق') }}</label>
                        <input id="custom_domain" name="custom_domain" class="input" dir="ltr" required maxlength="190" value="{{ old('custom_domain', $domain) }}" placeholder="pos.mystore.com" autocomplete="off" spellcheck="false">
                        @error('custom_domain')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <button class="btn btn-primary">{{ $domain ? __('حفظ وتحقق') : __('ربط النطاق') }}</button>
                </form>
                @if ($domain)
                    <div class="mt-3 flex flex-wrap items-center gap-3 text-sm">
                        <form method="POST" action="{{ route('manage.domain.verify') }}">@csrf<button class="btn btn-ghost">{{ __('تحقق الآن') }}</button></form>
                        @if ($verified)<a href="https://{{ $domain }}/login" target="_blank" rel="noopener" class="text-slate-600 hover:underline dark:text-slate-300">{{ __('افتح المتجر على نطاقك') }} ↗</a>@endif
                        <form method="POST" action="{{ route('manage.domain.destroy') }}" class="ms-auto" onsubmit="return confirm(@js(__('إزالة النطاق :domain؟ تعود الروابط إلى نطاق المنصة.', ['domain' => $domain])))">@csrf @method('DELETE')<button class="text-red-600 hover:underline">{{ __('إزالة النطاق') }}</button></form>
                    </div>
                @endif
            @else
                <p class="text-sm text-slate-500">{{ __('يربط مالك المنشأة النطاق من هنا.') }}</p>
            @endif
        </div>

        <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
            <div class="mb-1 font-bold">{{ __('إعداد DNS') }}</div>
            <p class="mb-3 text-sm text-slate-500">{{ __('أضف هذا السجل في لوحة النطاق لدى مزوّدك (GoDaddy أو Namecheap أو Cloudflare…)، ثم اضغط «تحقق الآن».') }}</p>
            @if ($ips || $cname)
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="text-start text-xs text-slate-500"><th class="py-1 text-start font-medium">{{ __('النوع') }}</th><th class="py-1 text-start font-medium">{{ __('الاسم') }}</th><th class="py-1 text-start font-medium">{{ __('القيمة') }}</th></tr></thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @if ($cname)<tr><td class="py-2 font-semibold" dir="ltr">CNAME</td><td class="py-2" dir="ltr"><code>{{ $recordName }}</code></td><td class="py-2" dir="ltr"><code class="select-all">{{ $cname }}</code></td></tr>@endif
                            @foreach ($cname ? [] : $ips as $ip)<tr><td class="py-2 font-semibold" dir="ltr">A</td><td class="py-2" dir="ltr"><code>{{ $recordName }}</code></td><td class="py-2" dir="ltr"><code class="select-all">{{ $ip }}</code></td></tr>@endforeach
                        </tbody>
                    </table>
                </div>
                @if ($cname && $recordName === '@')<p class="mt-2 text-xs text-amber-700 dark:text-amber-400">{{ __('أغلب المزوّدين لا يقبلون CNAME على النطاق الأساسي: استخدم نطاقًا فرعيًا مثل :example، أو مزوّدًا يدعمه مثل Cloudflare.', ['example' => 'pos.'.$domain]) }}</p>@endif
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
