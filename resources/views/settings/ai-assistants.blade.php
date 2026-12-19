@php
    use App\Mcp\Changes;
    use App\Mcp\Access;
    use App\Mcp\Assistants;
    use App\Models\McpCall;
    use App\Models\McpChange;
    // المساعدات الذكية (TAS-2839): رابط MCP وخطوات Claude وChatGPT، والروابط وصلاحياتها، والتعديلات المعلّقة وسجلها
    $box = 'rounded-xl border border-slate-200 p-4 dark:border-slate-800';
    $tone = ['applied' => 'badge-good', 'pending' => 'badge-warn', 'undone' => '', 'rejected' => 'badge-bad'];
    $outTone = ['ok' => 'badge-good', 'error' => 'badge-warn', 'denied' => 'badge-bad', 'locked' => 'badge-bad', 'paused' => 'badge-bad'];
    $isOwner = auth()->user()->isOwner();
    $tabUrl = fn ($t) => route('ai-assistants.index', ['tab' => $t]);
    $links = collect(Assistants::ALL)->keys()->mapWithKeys(fn ($k) => [$k => Assistants::link($k)]);
@endphp
<x-layouts.app :title="__('المساعدات الذكية')">
    <x-slot:subtitle>{{ __('«:assistant» مساعدك في :brand: اربطه بـ Claude أو ChatGPT ليرتّب يومك ويصمم متجرك ويسجل منتجاتك ويقرأ ملخص مبيعاتك، بالصلاحيات التي تختارها، مع مراجعة كل تعديل قبل نشره.', ['assistant' => \App\Support\Brand::assistant(), 'brand' => \App\Support\Brand::name()]) }}</x-slot:subtitle>

    {{-- الربط بضغطة (TAS-3061): زر لكل مساعد يفتح إضافة المنصة فيه مباشرة، أو يرجع إلى الربط اليدوي برابط MCP، والاتصال القائم وإلغاؤه --}}
    <section class="mb-6 grid gap-4 md:grid-cols-2" aria-label="{{ __('ربط المساعدات') }}" data-ai-connect data-status-url="{{ route('ai-assistants.status') }}">
        @foreach (Assistants::ALL as $key => [$name])
            @php $list = $connections[$key]; $g = $list->first(); $link = $links[$key]; $on = $g ? count(array_filter($g->modes(), fn ($m) => $m !== 'off')) : 0; @endphp
            <div class="{{ $box }} flex flex-col gap-3" data-assistant="{{ $key }}" data-connected="{{ $g ? 1 : 0 }}" data-latest="{{ $g?->public_id }}">
                <div class="flex items-start gap-3">
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-slate-900 text-white dark:bg-white dark:text-slate-900" aria-hidden="true">
                        @if ($key === 'chatgpt')
                            <svg class="size-6" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><path stroke-linejoin="round" d="M12 3.5 19.4 7.75v8.5L12 20.5l-7.4-4.25v-8.5z"/><path stroke-linejoin="round" d="M12 8.2 15.3 10.1v3.8L12 15.8l-3.3-1.9v-3.8z"/></svg>
                        @else
                            <svg class="size-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24"><path d="M12 3v18M3 12h18M5.6 5.6l12.8 12.8M18.4 5.6 5.6 18.4"/></svg>
                        @endif
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2"><b class="text-lg">{{ $name }}</b>
                            @if ($g)<span class="badge badge-good" data-state>{{ __('متصل') }}</span>@else<span class="badge" data-state>{{ __('غير مربوط') }}</span>@endif
                        </div>
                        @if ($g)
                            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                                {{ __('ربطه :name', ['name' => $g->user?->name]) }} · {{ __('منذ') }} <bdi dir="ltr" class="whitespace-nowrap">{{ $g->created_at->timezone(config('app.display_timezone'))->format('Y-m-d') }}</bdi>
                                · {{ $g->template ? __(Access::TEMPLATES[$g->template][0]) : __(':n من :all أقسام', ['n' => $on, 'all' => count(Access::SECTIONS)]) }}
                                @if ($list->count() > 1) · {{ __('عدد الاتصالات: :n', ['n' => $list->count()]) }}@endif
                            </p>
                            <p class="text-xs text-slate-500">{{ $g->last_used_at ? __('آخر استخدام :t', ['t' => $g->last_used_at->diffForHumans()]) : __('لم يُستخدم بعد') }} · {{ __('يبقى الاتصال محفوظًا ويتجدد تلقائيًا حتى تلغيه.') }}</p>
                        @else
                            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $link ? __('يفتح إضافة :brand في :name بحسابك الحالي، فتوافق على الربط هنا ثم ترجع إلى المحادثة.', ['brand' => \App\Support\Brand::name(), 'name' => $name]) : __('يفتح إعدادات الموصلات في :name وينسخ رابط الربط، ثم تتبع الخطوات أدناه.', ['name' => $name]) }}</p>
                        @endif
                    </div>
                </div>
                <p class="hidden items-center gap-2 rounded-lg bg-slate-100 px-3 py-2 text-sm dark:bg-slate-900" data-waiting role="status">
                    <svg class="size-4 shrink-0 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" class="opacity-25"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                    <span>{{ __('بانتظار موافقتك في :name… تتحدث الحالة هنا تلقائيًا.', ['name' => $name]) }}</span>
                </p>
                <div class="mt-auto flex flex-wrap gap-2 [&>*]:flex-1 sm:[&>*]:flex-none">
                    @if ($g)
                        <a href="#grant-{{ $g->public_id }}" class="btn btn-ghost border border-slate-200 dark:border-slate-700">{{ __('الصلاحيات') }}</a>
                        <form method="POST" action="{{ route('ai-assistants.disconnect', $key) }}" class="flex [&>button]:w-full">@csrf @method('DELETE')
                            <button class="btn btn-ghost border border-rose-300 text-rose-700 hover:bg-rose-50 dark:border-rose-800 dark:text-rose-300 dark:hover:bg-rose-950" onclick="return confirm(@js(__('إلغاء ربط :name؟ سيتوقف عن الوصول إلى منشأتك فورًا.', ['name' => $name])))">{{ __('إلغاء الربط') }}</button>
                        </form>
                    @elseif ($link)
                        <a href="{{ $link }}" target="_blank" rel="noopener" class="btn btn-primary" data-connect>{{ __('الربط مع :name', ['name' => $name]) }}</a>
                    @else
                        <a href="{{ Assistants::settingsUrl($key) }}" target="_blank" rel="noopener" class="btn btn-primary" data-connect data-manual>{{ __('الربط مع :name', ['name' => $name]) }}</a>
                    @endif
                </div>
            </div>
        @endforeach
    </section>

    {{-- نص الإعداد لمساعدك (TAS-3049): يشمل موجز وصف التسجيل (#14) --}}
    @include('partials.ai-setup-prompt', ['class' => $box.' mb-6'])

    {{-- الإيقاف الفوري (TAS-2967): يوقف كل المساعدات دون إلغاء روابطها --}}
    <section @class(['mb-6 flex flex-wrap items-center gap-3 rounded-xl border p-4', 'border-rose-300 bg-rose-50 dark:border-rose-900 dark:bg-rose-950/40' => $paused, 'border-slate-200 dark:border-slate-800' => ! $paused]) data-mcp-kill>
        <span @class(['grid size-10 shrink-0 place-items-center rounded-full', 'bg-rose-600 text-white' => $paused, 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200' => ! $paused])>
            <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v9m6.36-5.36a9 9 0 1 1-12.72 0"/></svg>
        </span>
        <div class="min-w-0 flex-1 basis-52">
            <b>{{ $paused ? __('المساعدات الذكية موقوفة') : __('المساعدات الذكية تعمل') }}</b>
            <p class="text-sm text-slate-600 dark:text-slate-300">{{ $paused ? __('لا تنفذ أي أداة لأي مساعد حتى تعيد تشغيلها. الروابط والصلاحيات باقية كما هي.') : __('تستطيع إيقاف كل المساعدات فورًا بضغطة واحدة إن رأيت ما يقلقك، ثم إعادة تشغيلها متى شئت.') }}</p>
        </div>
        <form method="POST" action="{{ route('ai-assistants.pause') }}" class="w-full sm:w-auto [&>button]:w-full sm:[&>button]:w-auto">@csrf
            <input type="hidden" name="paused" value="{{ $paused ? 0 : 1 }}">
            @if ($paused)
                <button class="btn btn-primary">{{ __('إعادة التشغيل') }}</button>
            @else
                <button class="btn btn-ghost border border-rose-300 text-rose-700 hover:bg-rose-50 dark:border-rose-800 dark:text-rose-300 dark:hover:bg-rose-950" onclick="return confirm(@js(__('إيقاف كل المساعدات الذكية الآن؟')))">{{ __('إيقاف كل المساعدات فورًا') }}</button>
            @endif
        </form>
    </section>

    <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat :label="__('استدعاءات اليوم')" :value="$stats['today']" icon="chart" :href="$tabUrl('activity')" />
        <x-stat :label="__('تعديلات اليوم')" :value="$stats['writes']" icon="edit" :href="route('ai-assistants.index', ['tab' => 'activity', 'kind' => 'writes'])" />
        <x-stat :label="__('بانتظار موافقتك')" :value="$pending->count()" :tone="$pending->isNotEmpty() ? 'warn' : null" icon="clock" />
        <x-stat :label="__('محاولات مرفوضة (7 أيام)')" :value="$stats['refused']" :tone="$stats['refused'] ? 'bad' : null" icon="shield" :href="route('ai-assistants.index', ['tab' => 'activity', 'outcome' => 'refused'])" />
    </div>

    <details class="{{ $box }} group" id="mcp-manual" aria-labelledby="mcp-connect" @if ($grants->isEmpty() && $links->filter()->isEmpty()) open @endif>
        <summary class="flex cursor-pointer list-none items-center justify-between gap-2"><h2 id="mcp-connect" class="text-lg font-bold">{{ __('الربط اليدوي برابط MCP') }}</h2><svg class="size-5 text-slate-400 transition group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg></summary>
        <div class="mt-4 space-y-4">
        <div class="flex flex-wrap items-center gap-2">
            <code class="min-w-0 flex-1 break-all rounded-lg bg-slate-100 px-3 py-2 text-sm dark:bg-slate-900" dir="ltr" data-mcp-url>{{ $url }}</code>
            <button type="button" class="btn btn-ghost" onclick="navigator.clipboard.writeText(this.previousElementSibling.textContent.trim()).then(() => toast(@js(__('نُسخ الرابط')), 'success'))">{{ __('نسخ') }}</button>
        </div>
        <div class="grid gap-4 md:grid-cols-2">
            <div id="mcp-steps-claude" class="scroll-mt-24 rounded-lg">
                <h3 class="mb-2 font-semibold">Claude</h3>
                <ol class="list-decimal space-y-1 ps-5 text-sm text-slate-600 dark:text-slate-300">
                    <li>{{ __('افتح Claude (claude.ai أو التطبيق) ثم الإعدادات ← الموصلات (Connectors).') }}</li>
                    <li>{{ __('اضغط «إضافة موصل مخصص» (Add custom connector)، واكتب اسمًا، والصق الرابط أعلاه.') }}</li>
                    <li>{{ __('اضغط «اتصال» (Connect)، فتفتح صفحة الدخول هنا: سجّل الدخول، واختر الصلاحيات، ثم «السماح».') }}</li>
                    <li>{{ __('في المحادثة فعّل الموصل من زر الأدوات، واطلب مثلًا: «صمم رئيسية متجري لموسم الشتاء».') }}</li>
                </ol>
            </div>
            <div id="mcp-steps-chatgpt" class="scroll-mt-24 rounded-lg">
                <h3 class="mb-2 font-semibold">ChatGPT</h3>
                <ol class="list-decimal space-y-1 ps-5 text-sm text-slate-600 dark:text-slate-300">
                    <li>{{ __('افتح ChatGPT ثم الإعدادات ← التطبيقات والموصلات (Apps & Connectors) ← الإعدادات المتقدمة، وفعّل «وضع المطوّر» (Developer mode).') }}</li>
                    <li>{{ __('اضغط «إنشاء» (Create)، واكتب اسمًا، والصق الرابط أعلاه، واختر المصادقة OAuth.') }}</li>
                    <li>{{ __('سجّل الدخول هنا واختر الصلاحيات ثم «السماح».') }}</li>
                    <li>{{ __('في محادثة جديدة اختر الموصل من زر «+» واطلب ما تريد.') }}</li>
                </ol>
            </div>
        </div>
        </div>
    </details>

    @if ($pending->isNotEmpty())
        <section class="{{ $box }} mt-6" aria-labelledby="mcp-pending">
            <h2 id="mcp-pending" class="mb-3 text-lg font-bold">{{ __('بانتظار موافقتك') }} <span class="tab-count">{{ $pending->count() }}</span></h2>
            <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                @foreach ($pending as $c)
                    <li class="flex flex-wrap items-center gap-2 py-3" data-mcp-change="{{ $c->public_id }}">
                        <div class="min-w-0 flex-1"><div class="font-medium"><bdi>{{ $c->summary }}</bdi></div><div class="text-xs text-slate-500">{{ $c->grant?->client?->name }} · {{ __(Changes::TYPES[$c->target_type] ?? $c->target_type) }} · <bdi dir="ltr">{{ $c->created_at->format('Y-m-d H:i') }}</bdi></div></div>
                        @if ($preview = Changes::previewUrl($c))<a href="{{ $preview }}" target="_blank" rel="noopener" class="btn btn-ghost !px-3 !py-1 text-sm">{{ __('معاينة') }}</a>@endif
                        <form method="POST" action="{{ route('ai-assistants.changes', $c) }}" class="flex gap-2">@csrf<button name="action" value="approve" class="btn btn-primary !px-3 !py-1 text-sm">{{ __('اعتماد ونشر') }}</button><button name="action" value="reject" class="btn btn-ghost !px-3 !py-1 text-sm">{{ __('رفض') }}</button></form>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif


    <nav class="tabs mb-4 mt-6" aria-label="{{ __('المساعدات الذكية') }}">
        <a href="{{ $tabUrl('access') }}" @class(['tab', 'tab-on' => $tab === 'access']) @if ($tab === 'access') aria-current="page" @endif>{{ __('الصلاحيات والأقفال') }} <span class="tab-count">{{ $grants->count() }}</span></a>
        <a href="{{ $tabUrl('activity') }}" @class(['tab', 'tab-on' => $tab === 'activity']) @if ($tab === 'activity') aria-current="page" @endif>{{ __('سجل النشاط') }}</a>
        <a href="{{ $tabUrl('history') }}" @class(['tab', 'tab-on' => $tab === 'history']) @if ($tab === 'history') aria-current="page" @endif>{{ __('سجل التعديلات') }}</a>
    </nav>

    @if ($tab === 'access')
        <div class="space-y-6">
            @forelse ($grants as $g)
                @php $modes = $g->modes(); $legacy = $g->access === null; @endphp
                <form method="POST" action="{{ route('ai-assistants.update', $g) }}" class="{{ $box }} scroll-mt-24" id="grant-{{ $g->public_id }}" data-mcp-grant="{{ $g->public_id }}">
                    @csrf @method('PUT')
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-slate-900 text-white dark:bg-white dark:text-slate-900"><b>{{ mb_strtoupper(mb_substr($g->client->name, 0, 1)) }}</b></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2"><b class="text-lg">{{ $g->client->name }}</b>
                                @if ($g->paused_at)<span class="badge badge-bad">{{ __('موقوف مؤقتًا') }}</span>@elseif ($paused)<span class="badge badge-bad">{{ __('موقوف') }}</span>@else<span class="badge badge-good">{{ __('يعمل') }}</span>@endif
                                @if ($g->template)<span class="badge">{{ __(Access::TEMPLATES[$g->template][0]) }}</span>@endif
                            </div>
                            <span class="text-xs text-slate-500">{{ __('ربطه :name', ['name' => $g->user?->name]) }} · {{ $g->last_used_at ? __('آخر استخدام :t', ['t' => $g->last_used_at->diffForHumans()]) : __('لم يُستخدم بعد') }} · {{ __(':n أداة متاحة', ['n' => count((new \App\Mcp\Tools($g))->available())]) }}</span>
                        </div>
                        <button type="submit" form="pause-{{ $g->public_id }}" class="btn btn-ghost !px-3 !py-1 text-sm">{{ $g->paused_at ? __('استئناف') : __('إيقاف مؤقت') }}</button>
                        <button type="submit" form="revoke-{{ $g->public_id }}" class="btn btn-ghost !px-3 !py-1 text-sm text-rose-600" onclick="return confirm(@js(__('إلغاء الربط؟ سيتوقف المساعد عن الوصول إلى منشأتك فورًا.')))">{{ __('إلغاء الربط') }}</button>
                    </div>

                    @if ($legacy)
                        <p class="mb-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950/50 dark:text-amber-200">{{ __('هذا الربط على الصلاحيات القديمة، وتظهر هنا بأقرب أوضاع للأقسام. احفظها مرة لتعمل بالأقسام والأقفال الجديدة.') }}</p>
                    @endif

                    <div class="mb-3 flex flex-wrap items-center gap-2" data-mcp-templates>
                        <span class="text-sm font-medium text-slate-600 dark:text-slate-300">{{ __('قالب جاهز:') }}</span>
                        @foreach (Access::TEMPLATES as $key => [$label, $hint])
                            <button type="button" @class(["chip", "chip-on" => $g->template === $key]) title="{{ __($hint) }}" data-template="{{ $key }}" data-modes='@json(Access::template($key))'>{{ __($label) }}</button>
                        @endforeach
                        <input type="hidden" name="template" value="{{ $g->template }}">
                    </div>

                    <h3 class="mb-2 font-semibold">{{ __('أقسام النظام') }}</h3>
                    <div class="overflow-hidden rounded-lg border border-slate-200 dark:border-slate-800">
                        <div class="hidden grid-cols-[minmax(0,1fr)_auto] gap-4 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-500 md:grid dark:bg-slate-900"><span>{{ __('قسم النظام') }}</span><span class="grid w-[26rem] grid-cols-4 text-center">@foreach (Access::MODES as $m => $label)<span>{{ __($label) }}</span>@endforeach</span></div>
                        @foreach (Access::SECTIONS as $key => [$label, $hint])
                            <div class="grid gap-2 border-t border-slate-200 px-3 py-2.5 first:border-t-0 md:grid-cols-[minmax(0,1fr)_auto] md:items-center md:gap-4 md:first:border-t dark:border-slate-800" data-section="{{ $key }}">
                                <div class="min-w-0"><div class="font-medium">{{ __($label) }}</div><div class="text-xs text-slate-500">{{ __($hint) }}</div></div>
                                <div class="grid grid-cols-4 gap-1 rounded-lg bg-slate-100 p-1 md:w-[26rem] dark:bg-slate-900" role="radiogroup" aria-label="{{ __($label) }}">
                                    @foreach (Access::MODES as $m => $mLabel)
                                        <label class="flex cursor-pointer"><input type="radio" name="access[{{ $key }}]" value="{{ $m }}" class="peer sr-only" @checked($modes[$key] === $m)>
                                            <span @class(['flex w-full items-center justify-center rounded-md px-1 py-1.5 text-center text-xs font-medium leading-tight text-slate-600 transition peer-focus-visible:ring-2 peer-focus-visible:ring-slate-400 dark:text-slate-300',
                                                'peer-checked:bg-white peer-checked:text-slate-900 peer-checked:shadow-sm dark:peer-checked:bg-slate-700 dark:peer-checked:text-white' => $m !== 'off',
                                                'peer-checked:bg-slate-300 peer-checked:text-slate-800 dark:peer-checked:bg-slate-800 dark:peer-checked:text-slate-200' => $m === 'off'])>{{ __($mLabel) }}</span></label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <h3 class="mb-1 mt-5 font-semibold">{{ __('البيانات الحساسة') }}</h3>
                    <p class="mb-2 text-xs text-slate-500">{{ __('المقفل لا يقرؤه المساعد ولا يعدّله، ويُحجب حتى في الردود. افتح قفلًا فقط إن احتجت إليه.') }} @unless ($isOwner){{ __('فتح الأقفال للمالك وحده.') }}@endunless</p>
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach (Access::LOCKS as $lock => [$label, $hint])
                            @php $fixed = in_array($lock, Access::FIXED, true); $open = $g->unlocked($lock); @endphp
                            <label @class(['flex items-start gap-3 rounded-lg border p-3', 'border-slate-200 dark:border-slate-800' => ! $open, 'border-amber-300 bg-amber-50/60 dark:border-amber-800 dark:bg-amber-950/30' => $open, 'opacity-80' => $fixed]) data-lock="{{ $lock }}">
                                <span class="mt-0.5 grid size-8 shrink-0 place-items-center rounded-full {{ $open ? 'bg-amber-100 text-amber-700 dark:bg-amber-900 dark:text-amber-200' : 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' }}">
                                    @if ($open)<svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path stroke-linecap="round" d="M8 11V7a4 4 0 0 1 7.5-2"/></svg>
                                    @else<svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path stroke-linecap="round" d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>@endif
                                </span>
                                <span class="min-w-0 flex-1"><span class="block font-medium">{{ __($label) }}</span><span class="block text-xs text-slate-500">{{ __($hint) }}</span></span>
                                <span class="flex shrink-0 items-center gap-2 text-xs">
                                    <span>{{ $fixed ? __('مقفل دائمًا') : ($open ? __('مفتوح') : __('مقفل')) }}</span>
                                    <input type="checkbox" name="unlocks[]" value="{{ $lock }}" class="size-4 accent-slate-900 dark:accent-white" @checked($open) @disabled($fixed || ! $isOwner) aria-label="{{ __('فتح «:lock»', ['lock' => __($label)]) }}">
                                </span>
                            </label>
                        @endforeach
                    </div>

                    <div class="mt-4 flex flex-wrap items-center gap-3">
                        <button class="btn btn-primary">{{ __('حفظ الصلاحيات') }}</button>
                        <span class="text-xs text-slate-500">{{ __('بعد الحفظ حدّث قائمة الأدوات في المساعد: في ChatGPT من الإعدادات ← التطبيقات والموصلات ← الموصل ← «تحديث»، وفي Claude أعد الاتصال بالموصل.') }}</span>
                    </div>
                </form>
                <form id="revoke-{{ $g->public_id }}" method="POST" action="{{ route('ai-assistants.destroy', $g) }}" hidden>@csrf @method('DELETE')</form>
                <form id="pause-{{ $g->public_id }}" method="POST" action="{{ route('ai-assistants.pause-one', $g) }}" hidden>@csrf<input type="hidden" name="paused" value="{{ $g->paused_at ? 0 : 1 }}"></form>
            @empty
                <p class="rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('لا يوجد مساعد مربوط بعد. اضغط «الربط مع ChatGPT» أو «الربط مع Claude» أعلاه.') }}</p>
            @endforelse
        </div>
        <script>
            // القالب الجاهز يملأ أوضاع الأقسام، وأي تعديل يدوي يلغي اسم القالب
            document.querySelectorAll('[data-mcp-grant]').forEach(form => {
                const tpl = form.querySelector('input[name=template]');
                form.querySelectorAll('[data-template]').forEach(btn => btn.addEventListener('click', () => {
                    const modes = JSON.parse(btn.dataset.modes);
                    Object.entries(modes).forEach(([s, m]) => { const r = form.querySelector(`input[name="access[${s}]"][value="${m}"]`); if (r) r.checked = true; });
                    tpl.value = btn.dataset.template;
                    form.querySelectorAll('[data-template]').forEach(b => b.classList.toggle('chip-on', b === btn));
                }));
                form.querySelectorAll('input[name^="access["]').forEach(r => r.addEventListener('change', () => { tpl.value = ''; form.querySelectorAll('[data-template]').forEach(b => b.classList.remove('chip-on')); }));
            });
        </script>
    @elseif ($tab === 'activity')
        <x-filter-bar :keep="['tab' => 'activity']">
            <div class="w-full sm:w-44"><label class="label !text-xs">{{ __('المساعد') }}</label><select name="grant" class="input"><option value="">{{ __('الكل') }}</option>@foreach ($grants as $g)<option value="{{ $g->public_id }}" @selected(request('grant') === $g->public_id)>{{ $g->client->name }}</option>@endforeach</select></div>
            <div class="w-full sm:w-52"><label class="label !text-xs">{{ __('قسم النظام') }}</label><select name="section" class="input"><option value="">{{ __('الكل') }}</option>@foreach (Access::SECTIONS as $k => [$label])<option value="{{ $k }}" @selected(request('section') === $k)>{{ __($label) }}</option>@endforeach</select></div>
            <div class="w-full sm:w-48"><label class="label !text-xs">{{ __('النتيجة') }}</label><select name="outcome" class="input"><option value="">{{ __('الكل') }}</option><option value="refused" @selected(request('outcome') === 'refused')>{{ __('كل المرفوض') }}</option>@foreach (McpCall::OUTCOMES as $k => $label)<option value="{{ $k }}" @selected(request('outcome') === $k)>{{ __($label) }}</option>@endforeach</select></div>
            <div class="w-full sm:w-36"><label class="label !text-xs">{{ __('النوع') }}</label><select name="kind" class="input"><option value="">{{ __('الكل') }}</option><option value="writes" @selected(request('kind') === 'writes')>{{ __('التعديلات فقط') }}</option></select></div>
        </x-filter-bar>
        @if ($calls->isEmpty())
            <x-empty icon="chart">{{ __('لا نشاط بعد. كل ما يطلبه المساعد من منشأتك يظهر هنا: القراءة والتعديل والمحاولات المرفوضة.') }}</x-empty>
        @else
            <div class="card overflow-x-auto !p-0"><table class="table" data-cols="off">
                <thead><tr><th>{{ __('الوقت') }}</th><th>{{ __('المساعد') }}</th><th>{{ __('الأداة') }}</th><th>{{ __('قسم النظام') }}</th><th>{{ __('النتيجة') }}</th><th>{{ __('التفاصيل') }}</th></tr></thead>
                <tbody>
                    @foreach ($calls as $c)
                        <tr data-mcp-call="{{ $c->outcome }}">
                            <td class="whitespace-nowrap text-sm"><bdi dir="ltr">{{ $c->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i:s') }}</bdi></td>
                            <td class="text-sm">{{ $c->grant?->client?->name ?? '—' }}</td>
                            <td><code class="text-xs" dir="ltr">{{ $c->tool }}</code> <span class="badge">{{ $c->writes ? __('تعديل') : __('قراءة') }}</span></td>
                            <td class="text-sm">{{ $c->section ? __(Access::SECTIONS[$c->section][0] ?? $c->section) : '—' }}</td>
                            <td><span @class(['badge whitespace-nowrap', $outTone[$c->outcome] ?? ''])>{{ __(McpCall::OUTCOMES[$c->outcome] ?? $c->outcome) }}</span></td>
                            <td class="max-w-md text-sm">
                                @if ($c->message)<bdi class="block">{{ $c->message }}</bdi>@endif
                                @if ($c->args)<details class="mt-1"><summary class="cursor-pointer text-xs text-slate-500">{{ __('المدخلات') }} · {{ __(':ms م.ث', ['ms' => $c->ms]) }}</summary><pre class="mt-1 max-h-48 overflow-auto rounded bg-slate-100 p-2 text-xs dark:bg-slate-900" dir="ltr">{{ json_encode($c->args, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></details>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            <div class="mt-4">{{ $calls->links() }}</div>
        @endif
    @else
    <section class="{{ $box }}" aria-labelledby="mcp-history">
        <h2 id="mcp-history" class="mb-3 text-lg font-bold">{{ __('سجل التعديلات') }}</h2>
        @if ($history->isEmpty())
            <p class="text-sm text-slate-500">{{ __('لم يعدّل المساعد شيئًا بعد.') }}</p>
        @else
            <div class="overflow-x-auto"><table class="table" data-cols="off">
                <thead><tr><th>{{ __('التعديل') }}</th><th>{{ __('المساعد') }}</th><th>{{ __('الوقت') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($history as $c)
                        <tr>
                            <td><bdi>{{ $c->summary }}</bdi><div class="text-xs text-slate-500">{{ __(Changes::TYPES[$c->target_type] ?? $c->target_type) }}</div></td>
                            <td class="text-sm">{{ $c->grant?->client?->name ?? '—' }}</td>
                            <td class="text-sm"><bdi dir="ltr">{{ $c->created_at->format('Y-m-d H:i') }}</bdi></td>
                            <td><span @class(['badge', $tone[$c->status] ?? ''])>{{ __(McpChange::STATUSES[$c->status]) }}</span></td>
                            <td>@if ($c->status === 'applied' && ! in_array($c->target_type, Changes::LOG_ONLY, true))<form method="POST" action="{{ route('ai-assistants.changes', $c) }}">@csrf<button name="action" value="undo" class="btn btn-ghost !px-3 !py-1 text-sm">{{ __('تراجع') }}</button></form>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </section>
    @endif
    <script>
        // أزرار الربط (TAS-3061): الطريقة اليدوية تنسخ رابط MCP وتعرض خطواتها، ثم تستطلع الصفحة الحالة حتى يظهر «متصل»
        (() => {
            const box = document.querySelector('[data-ai-connect]');
            if (!box) return;
            const t = { copied: @js(__('نُسخ رابط الربط. الصقه في :name واتبع الخطوات.')), done: @js(__('تم ربط :name بمنشأتك.')) };
            let timer = null, until = 0;
            const check = () => fetch(box.dataset.statusUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then(r => r.ok ? r.json() : null).then(s => {
                if (!s) return;
                for (const card of box.querySelectorAll('[data-assistant]')) {
                    const st = s[card.dataset.assistant];
                    if (st && st.connected && (card.dataset.connected !== '1' || st.latest !== card.dataset.latest)) {
                        clearInterval(timer);
                        toast(t.done.replace(':name', card.querySelector('b').textContent), 'success');
                        setTimeout(() => location.reload(), 900);
                        return;
                    }
                }
                if (Date.now() > until) { clearInterval(timer); box.querySelectorAll('[data-waiting]').forEach(w => w.classList.replace('flex', 'hidden')); }
            }).catch(() => {});
            const watch = () => { until = Date.now() + 15 * 60 * 1000; clearInterval(timer); timer = setInterval(() => document.visibilityState === 'visible' && check(), 4000); };
            document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible' && Date.now() < until) check(); });
            box.querySelectorAll('[data-connect]').forEach(btn => btn.addEventListener('click', () => {
                const card = btn.closest('[data-assistant]'), name = card.querySelector('b').textContent;
                card.querySelector('[data-waiting]').classList.replace('hidden', 'flex');
                if ('manual' in btn.dataset) {
                    const url = document.querySelector('[data-mcp-url]').textContent.trim();
                    navigator.clipboard?.writeText(url).then(() => toast(t.copied.replace(':name', name), 'success')).catch(() => {});
                    const manual = document.getElementById('mcp-manual');
                    manual.open = true;
                    const steps = document.getElementById('mcp-steps-' + card.dataset.assistant);
                    steps.classList.add('ring-2', 'ring-slate-400', 'p-2');
                    steps.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                watch();
            }));
        })();
    </script>
</x-layouts.app>
