@php
    use App\Models\DomainVerification;
    // إثبات ملكية النطاق (TAS-3281): نطاقات المنشأة، والتحققات بحالتها ونتيجة آخر فحص وسجلها، ونافذة إضافة وتعديل
    $custom = $domains->whereNotNull('verified_at');
    $hasLive = $custom->isNotEmpty() || $storeUrls;
    $copy = fn (string $text) => 'navigator.clipboard.writeText('.json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_APOS | JSON_HEX_QUOT).').then(() => toast('.json_encode(__('نُسخ'), JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT).', \'success\'))';
    $platformNames = collect(DomainVerification::PLATFORMS)->map(fn ($p) => $p[1])->all();
@endphp
<x-layouts.app :title="__('إثبات ملكية النطاق')">
    <x-slot:subtitle>{{ __('حين تطلب منك منصة (فيسبوك أو جوجل أو تيك توك أو توثيق المتاجر الإلكترونية…) إثبات أن نطاق متجرك لك، أضف ما تعطيك إياه هنا، وننشره على نطاقاتك تلقائيًا.') }}</x-slot:subtitle>
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick="openVerification()" data-add-verification>+ {{ __('إضافة تحقق') }}</button>
    </x-slot:actions>

    <div class="grid gap-6 xl:grid-cols-[1fr_24rem]">
        <div class="min-w-0 space-y-4">
            {{-- النطاقات التي يظهر عليها التحقق --}}
            <section class="card" data-ownership-domains>
                <h2 class="mb-1 text-lg font-bold">{{ __('نطاقاتك') }}</h2>
                <p class="mb-3 text-sm text-slate-500">{{ __('يظهر الوسم والملف على كل نطاق هنا، وسجل TXT تضيفه أنت لدى مزوّد نطاقك الخاص.') }}</p>
                <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                    @foreach ($storeUrls as $url)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-domain-row="platform">
                            <span class="min-w-0 break-all font-semibold" dir="ltr">{{ preg_replace('~^https?://~', '', $url) }}</span>
                            <span class="text-xs text-slate-500">{{ __('رابط المتجر على نطاق المنصة') }} · {{ __('وسم HTML وملف') }}</span>
                        </li>
                    @endforeach
                    @foreach ($domains as $d)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-domain-row="custom">
                            <span class="min-w-0 break-all font-semibold" dir="ltr">{{ $d->domain }}</span>
                            <span class="text-xs text-slate-500">{{ $d->label() }} · {{ $d->verified_at ? __('الطرق الثلاث') : __('سجل TXT فقط حتى يُفعَّل النطاق') }}</span>
                        </li>
                    @endforeach
                </ul>
                @if (! $storeUrls && $domains->isEmpty())
                    <p class="text-sm text-amber-700 dark:text-amber-400">{{ __('لا يوجد لمنشأتك متجر إلكتروني مفعّل ولا نطاق خاص بعد، فلا يظهر التحقق على رابط حي.') }}</p>
                @endif
                @if ($domains->isEmpty())
                    <p class="mt-3 text-xs text-slate-500">{{ __('أغلب المنصات تطلب نطاقًا تملكه، لا رابطًا على نطاق المنصة.') }} <a href="{{ route('domains.index') }}" class="underline">{{ __('اربط نطاقك الخاص') }}</a></p>
                @endif
            </section>

            {{-- التحققات --}}
            @forelse ($items as $v)
                @php [$stText, $stTone] = $v->state(); @endphp
                <section id="v-{{ $v->public_id }}" class="card scroll-mt-20" data-verification="{{ $v->method }}">
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <h2 class="text-lg font-bold">{{ $v->platformLabel() }}</h2>
                        <span class="badge bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $v->methodLabel() }}</span>
                        <span @class(['badge', 'badge-'.$stTone => $stTone, 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' => ! $stTone]) data-state>{{ $stText }}</span>
                        @if ($v->checked_at)<span class="text-xs text-slate-500">{{ __('آخر تحقق') }}: {{ $v->checked_at->diffForHumans() }}</span>@endif
                    </div>

                    @if ($v->method === 'meta')
                        @php $tag = '<meta name="'.e($v->name).'" content="'.e($v->content).'">'; @endphp
                        <p class="mb-2 text-sm text-slate-500">{{ __('يظهر هذا الوسم داخل <head> في صفحات متجرك والمنيو وصفحة الدخول وجذر نطاقك الخاص.') }}</p>
                        <div class="flex items-center gap-2"><code class="min-w-0 flex-1 break-all rounded-lg bg-slate-50 px-3 py-2 text-xs dark:bg-slate-800" dir="ltr">{{ $tag }}</code><button type="button" class="btn btn-ghost shrink-0 !py-1.5" onclick="{{ $copy(html_entity_decode($tag)) }}">{{ __('نسخ') }}</button></div>
                    @elseif ($v->method === 'file')
                        <p class="mb-2 text-sm text-slate-500">{{ __('يُخدم الملف :name على الروابط التالية:', ['name' => $v->name]) }}</p>
                        <details class="text-sm"><summary class="cursor-pointer text-slate-600 dark:text-slate-300">{{ __('محتوى الملف') }}</summary><pre class="mt-2 max-h-40 overflow-auto whitespace-pre-wrap break-all rounded-lg bg-slate-50 p-3 text-xs dark:bg-slate-800" dir="ltr">{{ $v->content }}</pre></details>
                    @else
                        <p class="mb-2 text-sm text-slate-500">{{ __('أضف هذا السجل في إعدادات DNS لدى مزوّد نطاقك، ثم اضغط «تحقق من الظهور».') }}</p>
                        <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
                            <table class="w-full text-sm">
                                <thead><tr class="bg-slate-50 text-xs text-slate-500 dark:bg-slate-900"><th class="px-3 py-2 text-start font-medium">{{ __('النوع') }}</th><th class="px-3 py-2 text-start font-medium">{{ __('الاسم') }}</th><th class="px-3 py-2 text-start font-medium">{{ __('القيمة') }}</th></tr></thead>
                                <tbody>
                                    @php $apex = \App\Support\DomainOwnership::apex($v->name); $host = $v->name === $apex ? '@' : substr($v->name, 0, -strlen($apex) - 1); @endphp
                                    <tr>
                                        <td class="px-3 py-2 font-semibold" dir="ltr">TXT</td>
                                        <td class="px-3 py-2" dir="ltr"><code>{{ $host }}</code> <span class="text-xs text-slate-500">({{ $v->name }})</span></td>
                                        <td class="px-3 py-2" dir="ltr"><span class="flex items-center gap-2"><code class="min-w-0 break-all">{{ $v->content }}</code><button type="button" class="btn btn-ghost shrink-0 !px-2 !py-1 text-xs" onclick="{{ $copy($v->content) }}">{{ __('نسخ') }}</button></span></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    @endif

                    {{-- الروابط ونتيجة آخر فحص لكل منها --}}
                    @php $results = collect($v->check_result ?? [])->keyBy('target'); @endphp
                    <ul class="mt-3 space-y-1.5 text-sm" data-targets>
                        @foreach (\App\Support\DomainOwnership::targets($v) as $target)
                            @php $r = $results->get($target); @endphp
                            <li class="flex flex-wrap items-center gap-2">
                                <span @class(['grid size-5 shrink-0 place-items-center rounded-full text-xs font-bold', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $r && $r['ok'], 'bg-slate-100 text-slate-500 dark:bg-slate-800' => ! $r || ! $r['ok']])>{{ $r ? ($r['ok'] ? '✓' : '!') : '·' }}</span>
                                @if ($v->method === 'dns')
                                    <span class="break-all" dir="ltr">{{ $target }}</span>
                                @else
                                    <a href="{{ $target }}" target="_blank" rel="noopener" class="min-w-0 break-all hover:underline" dir="ltr">{{ preg_replace('~^https?://~', '', $target) }} ↗</a>
                                @endif
                                @if ($r && ! $r['ok'] && ! empty($r['note']))<span class="text-xs text-amber-700 dark:text-amber-400">{{ \App\Support\DomainOwnership::noteText($r['note']) }}</span>@endif
                            </li>
                        @endforeach
                    </ul>

                    <div class="mt-4 flex flex-wrap items-center gap-3 text-sm">
                        <form method="POST" action="{{ route('domain-ownership.check', $v) }}">@csrf<button class="btn btn-ghost" @disabled($v->method !== 'dns' && ! $hasLive)>{{ __('تحقق من الظهور') }}</button></form>
                        <button type="button" class="btn btn-ghost" onclick="openVerification({{ json_encode($v->formValues(), JSON_UNESCAPED_UNICODE) }}, {{ json_encode(route('domain-ownership.update', $v)) }})">{{ __('تعديل') }}</button>
                        @if ($v->history)
                            <details class="text-xs text-slate-500" data-history>
                                <summary class="cursor-pointer">{{ __('السجل') }}</summary>
                                <ul class="mt-2 space-y-1">
                                    @foreach (array_slice($v->history, 0, 8) as $h)
                                        <li>{{ \Illuminate\Support\Carbon::parse($h['at'])->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }} — {{ DomainVerification::actionLabel($h['action']) }}@isset($h['note']) ({{ $h['note'] }})@endisset @isset($h['user'])· {{ $h['user'] }}@endisset</li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                        <form method="POST" action="{{ route('domain-ownership.destroy', $v) }}" class="ms-auto" onsubmit="return confirm(@js(__('حذف هذا التحقق؟ يختفي الوسم أو الملف من نطاقاتك، وقد تلغي المنصة التحقق.')))">@csrf @method('DELETE')<button class="text-red-600 hover:underline">{{ __('حذف') }}</button></form>
                    </div>
                </section>
            @empty
                <section class="card text-center" data-ownership-empty>
                    <p class="font-semibold">{{ __('لم تضف أي تحقق بعد.') }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ __('افتح صفحة التحقق من النطاق في المنصة، وانسخ الوسم أو نزّل الملف، ثم أضفه هنا.') }}</p>
                    <button type="button" class="btn btn-primary mt-4" onclick="openVerification()">+ {{ __('إضافة تحقق') }}</button>
                </section>
            @endforelse
        </div>

        {{-- الطرق الثلاث --}}
        <aside class="card h-fit space-y-4 text-sm xl:sticky xl:top-20">
            <div>
                <h2 class="mb-2 font-bold">{{ __('وسم HTML في الصفحة') }}</h2>
                <ol class="list-decimal space-y-1 ps-5 text-slate-600 dark:text-slate-300">
                    <li>{{ __('اختر في المنصة طريقة «Meta tag» أو «HTML tag» وانسخ الوسم.') }}</li>
                    <li>{{ __('الصقه هنا كما هو، فيظهر في رأس صفحاتك فورًا.') }}</li>
                    <li>{{ __('اضغط «تحقق من الظهور»، ثم «تحقق» في المنصة.') }}</li>
                </ol>
            </div>
            <div>
                <h2 class="mb-2 font-bold">{{ __('ملف في جذر الموقع') }}</h2>
                <ol class="list-decimal space-y-1 ps-5 text-slate-600 dark:text-slate-300">
                    <li>{{ __('نزّل ملف التحقق من المنصة (txt أو html أو xml).') }}</li>
                    <li>{{ __('ارفعه هنا كما هو دون تغيير اسمه، أو اكتب اسمه ومحتواه.') }}</li>
                    <li>{{ __('يُخدم على جذر نطاقك الخاص وعلى رابط متجرك، فتحقق ثم أكمل في المنصة.') }}</li>
                </ol>
            </div>
            <div>
                <h2 class="mb-2 font-bold">{{ __('سجل TXT في DNS') }}</h2>
                <ol class="list-decimal space-y-1 ps-5 text-slate-600 dark:text-slate-300">
                    <li>{{ __('انسخ قيمة السجل من المنصة وأضفها هنا مع النطاق.') }}</li>
                    <li>{{ __('في لوحة مزوّد النطاق (GoDaddy أو Namecheap أو Cloudflare…) أضف سجلًا نوعه TXT بالاسم والقيمة الظاهرين.') }}</li>
                    <li>{{ __('انتظر دقائق، ثم «تحقق من الظهور» هنا وفي المنصة.') }}</li>
                </ol>
                @if (! $txtHosts)<p class="mt-2 text-xs text-amber-700 dark:text-amber-400">{{ __('هذه الطريقة لنطاقك الخاص فقط: رابط المتجر على نطاق المنصة لا تُضاف له سجلات DNS، فاستخدم الوسم أو الملف.') }}</p>@endif
            </div>
            <p class="border-t border-slate-200 pt-3 text-xs text-slate-500 dark:border-slate-800">{{ __('لا يُقبل إلا وسم meta بالاسم والمحتوى، وملفات التحقق النصية، فلا يمكن إضافة سكربت أو تغيير صفحاتك من هنا. أبقِ التحقق ما دمت تستخدم المنصة، فبعضها يعيد الفحص دوريًا.') }}</p>
        </aside>
    </div>

    <x-form-dialog id="dlg-verify" :label="__('إثبات ملكية النطاق')" :action="route('domain-ownership.store')" :multipart="true" wide>
        <div>
            <label class="label" for="dv-platform">{{ __('المنصة') }}</label>
            <select id="dv-platform" name="platform" class="input" required>
                @foreach (DomainVerification::PLATFORMS as $key => [$name])<option value="{{ $key }}">{{ __($name) }}</option>@endforeach
            </select>
        </div>
        <div data-when="platform=other">
            <label class="label" for="dv-label">{{ __('اسم المنصة') }}</label>
            <input id="dv-label" name="label" class="input" maxlength="120" required>
        </div>
        <div class="sm:col-span-2">
            <span class="label">{{ __('الطريقة') }}</span>
            <div class="grid gap-2 sm:grid-cols-3">
                @foreach (DomainVerification::METHODS as $key => $name)
                    <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="method" value="{{ $key }}" @checked($key === 'meta') required> {{ __($name) }}</label>
                @endforeach
            </div>
        </div>

        <div class="sm:col-span-2" data-when="method=meta">
            <label class="label" for="dv-meta">{{ __('الوسم أو قيمته') }}</label>
            <textarea id="dv-meta" name="meta_tag" class="input font-mono text-xs" dir="ltr" rows="3" maxlength="600" required placeholder='<meta name="facebook-domain-verification" content="abc123xyz" />' data-meta-tag></textarea>
        </div>
        <div class="sm:col-span-2" data-when="method=meta">
            <label class="label" for="dv-meta-name">{{ __('اسم الوسم') }} <span class="font-normal text-slate-500">({{ __('اختياري') }})</span></label>
            <input id="dv-meta-name" name="meta_name" class="input" dir="ltr" maxlength="80" data-meta-name>
            <p class="mt-1 text-xs text-slate-500">{{ __('يؤخذ من الوسم إن لصقته كاملًا، وإلا من المنصة المختارة.') }}</p>
        </div>

        <div class="sm:col-span-2" data-when="method=file">
            <label class="label" for="dv-file">{{ __('ملف التحقق') }}</label>
            <input id="dv-file" type="file" name="file_upload" class="input" accept=".txt,.html,.htm,.xml,text/plain,text/html,application/xml">
            <p class="mt-1 text-xs text-slate-500">{{ __('أو اكتب اسمه ومحتواه:') }}</p>
        </div>
        <div data-when="method=file">
            <label class="label" for="dv-file-name">{{ __('اسم الملف') }}</label>
            <input id="dv-file-name" name="file_name" class="input" dir="ltr" maxlength="104" placeholder="google1234abcd.html">
        </div>
        <div class="sm:col-span-2" data-when="method=file">
            <label class="label" for="dv-file-content">{{ __('محتوى الملف') }}</label>
            <textarea id="dv-file-content" name="file_content" class="input font-mono text-xs" dir="ltr" rows="3" placeholder="&#x2066;google-site-verification: google1234abcd.html&#x2069;"></textarea>
        </div>

        @if ($txtHosts)
            <div data-when="method=dns">
                <label class="label" for="dv-host">{{ __('النطاق') }}</label>
                <select id="dv-host" name="txt_host" class="input" dir="ltr" required>
                    @foreach ($txtHosts as $h)<option value="{{ $h }}">{{ $h }}</option>@endforeach
                </select>
            </div>
            <div data-when="method=dns">
                <label class="label" for="dv-txt">{{ __('القيمة') }}</label>
                <input id="dv-txt" name="txt_value" class="input" dir="ltr" maxlength="255" required placeholder="facebook-domain-verification=abc123" data-txt-value>
            </div>
        @else
            <p class="text-sm text-amber-700 dark:text-amber-400 sm:col-span-2" data-when="method=dns" data-no-txt>{{ __('سجل TXT لنطاقك الخاص فقط. متجرك على نطاق المنصة، فاستخدم وسم HTML أو ملف الجذر، أو اربط نطاقك أولًا.') }} <a href="{{ route('domains.index') }}" class="underline">{{ __('النطاقات') }}</a></p>
        @endif
    </x-form-dialog>

    <script>
        // أمثلة الوسم واسمه وسجل TXT تتبع المنصة المختارة (اسم وسمها المعتاد)
        const DV_NAMES = @json($platformNames);
        function openVerification(values = null, url = null) {
            openForm('dlg-verify', values || {platform: 'meta', method: 'meta'}, url);
            dvHint();
        }
        function dvHint() {
            const form = document.getElementById('dlg-verify').querySelector('form');
            const name = DV_NAMES[form.elements.platform.value];
            const ltr = t => '\u2066' + t + '\u2069'; // التلميح من اليمين في الواجهة العربية (app.css)، فيُعزل اتجاه المثال كي لا تنقلب رموزه
            form.querySelector('[data-meta-name]').placeholder = name || 'name';
            form.querySelector('[data-meta-tag]').placeholder = ltr(`<meta name="${name || 'site-verification'}" content="abc123xyz" />`);
            const txt = form.querySelector('[data-txt-value]');
            if (txt) txt.placeholder = ltr(`${name && ! name.includes(':') && ! name.includes('.') ? name : 'site-verification'}=abc123`);
        }
        document.getElementById('dv-platform').addEventListener('change', dvHint);
    </script>
</x-layouts.app>
