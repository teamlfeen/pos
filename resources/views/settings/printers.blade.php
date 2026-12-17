{{-- الطابعات (TAS-2886): طابعات المنشأة واختبارها، وإعداد الطباعة لكل صندوق ولكل مستند، وسجل آخر عمليات الطباعة --}}
@php
    use App\Models\Printer;
    use App\Models\PrintJob;
    use App\Services\Printing;
    $tz = config('app.display_timezone');
    $connHint = fn (Printer $p) => match ($p->connection) { 'network' => $p->host.':'.($p->port ?: 9100), 'local' => $p->device_name, 'device' => __('غير مربوطة بهذا الجهاز'), default => __('الطابعة الافتراضية في الجهاز') };
    $pOpts = $printers->where('is_active', true);
    // قيم نافذة الصندوق: docs[مستند][حقل] كما في النموذج
    $regValues = fn ($r) => collect(Printing::settings($r))->flatMap(fn ($s, $d) => collect($s)->mapWithKeys(fn ($v, $k) => ["docs[$d][$k]" => $v]))->all() + ['auto_print' => $r->auto_print ? 1 : 0];
@endphp
<x-layouts.app :title="__('الطابعات')" :subtitle="__('طابعة لكل نوع مستند في كل صندوق، فيُطبع المستند مباشرة بلا معاينة ولا نافذة المتصفح. وإن تعذرت الطباعة المباشرة تُفتح نافذة الطباعة فورًا مع تنبيه للكاشير.')">
    <x-slot:actions>
        <a href="{{ route('print-templates.index') }}" class="btn btn-ghost">{{ __('الطباعة والقوالب') }}</a>
        <button type="button" class="btn btn-primary" onclick="openPrinter()">+ {{ __('طابعة') }}</button>
    </x-slot:actions>

    {{-- الطباعة الفورية من المتصفح بلا برامج (TAS-3377): طابعة موصولة بالجهاز تُربط مرة واحدة --}}
    <section class="card mb-4 flex flex-wrap items-start gap-4 !p-4" data-device-box>
        <div class="grid size-10 shrink-0 place-items-center rounded-xl bg-slate-900 text-white dark:bg-white dark:text-slate-900"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="M13 3 4 14h7l-1 7 9-11h-7l1-7z"/></svg></div>
        <div class="min-w-0 flex-1 basis-72">
            <div class="flex flex-wrap items-center gap-2"><h2 class="font-bold">{{ __('طباعة فورية بلا برامج') }}</h2><span class="badge" data-device-support>{{ __('جارٍ الفحص…') }}</span></div>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ __('أضف طابعة الإيصالات الحرارية بنوع «موصولة بهذا الجهاز»، ثم اضغط «ربط بهذا الجهاز» واخترها مرة واحدة. بعدها يطبع المتصفح الإيصال عليها فورًا دون نافذة الطباعة ودون تثبيت أي برنامج. تعمل في متصفح Chrome أو Edge مع الطابعات الموصولة بكيبل USB أو بالبلوتوث.') }}</p>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ __('في ويندوز اختر عند الربط «منفذ تسلسلي أو بلوتوث» إذا ظهرت الطابعة منفذ COM (أغلب الطابعات الحرارية تأتي بتعريف منفذ USB تسلسلي). وفي ماك وأندرويد ولينكس اختر «USB».') }}</p>
        </div>
    </section>

    {{-- حالة وسيط الطباعة على هذا الجهاز --}}
    <section class="card mb-6 flex flex-wrap items-start gap-4 !p-4" data-qz-box>
        <div class="grid size-10 shrink-0 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4a1 1 0 01-1-1v-6a2 2 0 012-2h14a2 2 0 012 2v6a1 1 0 01-1 1h-2M6 14h12v7H6z"/></svg></div>
        <div class="min-w-0 flex-1 basis-72">
            <div class="flex flex-wrap items-center gap-2"><h2 class="font-bold">{{ __('وسيط الطباعة على هذا الجهاز') }}</h2><span class="badge" data-qz-state>{{ __('جارٍ الفحص…') }}</span></div>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{!! __('برنامج صغير مجاني (QZ Tray) يُثبَّت على جهاز الكاشير أو المطبخ، فيطبع على الطابعة باسمها وعلى طابعات الشبكة دون نافذة المتصفح. أما طابعة الجهاز من المتصفح فلا تحتاجه، وتطبع بلا نافذة إذا شُغّل Chrome بخيار :flag على الجهاز.', ['flag' => '<bdi dir="ltr" class="font-mono text-xs">--kiosk-printing</bdi>']) !!}</p>
            {{-- Chrome يرسم ترويسته (التاريخ وعنوان الصفحة) فوق الإيصال لأن هامشه صفر، ولا يمنعها CSS الصفحة (TAS-3226، إيصال VIP) --}}
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ __('عند الطباعة من نافذة المتصفح ألغِ «الرؤوس والتذييلات» من «إعدادات إضافية» مرة واحدة على كل جهاز، وإلا طبع المتصفح التاريخ ورقم الفاتورة فوق أعلى الإيصال.') }}</p>
            <a href="https://qz.io/download/" target="_blank" rel="noopener" data-newtab class="mt-2 inline-block text-sm font-semibold underline underline-offset-4">{{ __('تنزيل وسيط الطباعة') }}</a>
        </div>
    </section>

    <div class="card min-w-0 !pt-2" data-tabs="printers">
        <div class="tabs mb-4" role="tablist" aria-label="{{ __('الطابعات') }}">
            <button type="button" role="tab" class="tab" data-tab="list">{{ __('الطابعات') }} <span class="tab-count">{{ $printers->count() }}</span></button>
            <button type="button" role="tab" class="tab" data-tab="registers">{{ __('الصناديق') }} <span class="tab-count">{{ $registers->count() }}</span></button>
            <button type="button" role="tab" class="tab" data-tab="log">{{ __('سجل الطباعة') }} <span class="tab-count">{{ $jobs->count() }}</span></button>
        </div>

        <section data-panel="list" role="tabpanel" hidden>
            @if ($printers->isEmpty())
                <div class="py-10 text-center">
                    <p class="font-semibold">{{ __('لا طابعات بعد') }}</p>
                    <p class="mx-auto mt-1 max-w-md text-sm text-slate-500">{{ __('أضف طابعة الإيصالات وطابعة A4 وطابعات المطبخ، ثم اختر لكل صندوق الطابعة التي يُطبع عليها كل مستند.') }}</p>
                    <button type="button" class="btn btn-primary mt-4" onclick="openPrinter()">+ {{ __('طابعة') }}</button>
                </div>
            @else
                <div class="grid gap-3 md:grid-cols-2 2xl:grid-cols-3">
                    @foreach ($printers as $p)
                        @php $st = ! $p->is_active ? ['', __('موقوفة')] : ($p->failing() ? ['badge-bad', __('متعطلة')] : ($p->last_ok_at ? ['badge-good', __('جاهزة')] : ['', __('لم تُختبر')])); @endphp
                        <article @class(['flex flex-col rounded-xl border border-slate-200 p-4 dark:border-slate-800', 'opacity-60' => ! $p->is_active]) data-printer="{{ $p->public_id }}">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0"><div class="truncate font-bold">{{ $p->name }}</div><div class="mt-0.5 text-xs text-slate-500">{{ __(Printer::CONNECTIONS[$p->connection]) }} · {{ __(Printer::PAPERS[$p->paper]) }}</div></div>
                                <span class="badge shrink-0 {{ $st[0] }}">{{ $st[1] }}</span>
                            </div>
                            <dl class="mt-3 flex-1 space-y-1 text-sm">
                                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('الاتصال') }}</dt><dd class="min-w-0 truncate" dir="auto" @if ($p->connection === 'device') data-pair-state="{{ $p->id }}" @endif>{{ $connHint($p) }}</dd></div>
                                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('الفرع') }}</dt><dd>{{ $p->branch?->name ?? __('كل الفروع') }}</dd></div>
                                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('آخر طباعة ناجحة') }}</dt><dd class="tabular-nums"><bdi dir="ltr">{{ $p->last_ok_at?->tz($tz)->format('Y-m-d H:i') ?? '—' }}</bdi></dd></div>
                                @if ($p->failing())<div data-print-error class="rounded-lg bg-rose-50 px-2 py-1.5 text-xs text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $p->last_error }} · <bdi dir="ltr">{{ $p->last_error_at->tz($tz)->format('H:i') }}</bdi></div>@endif
                            </dl>
                            <div class="mt-3 flex flex-wrap items-center gap-1 border-t border-slate-100 pt-3 dark:border-slate-800">
                                @if ($p->connection === 'device')<button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" data-pair='{{ json_encode(['id' => $p->id, 'name' => $p->name]) }}'>{{ __('ربط بهذا الجهاز') }}</button>@endif
                                <button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" data-test-print='{{ json_encode(['printer' => $p->client(), 'url' => route('printers.test', $p)]) }}'>{{ __('طباعة تجريبية') }}</button>
                                <button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" onclick='openPrinter({{ json_encode($p->only(['name', 'branch_id', 'connection', 'device_name', 'host', 'port', 'paper']) + ['is_active' => $p->is_active ? '1' : '0']) }}, {{ json_encode(route('printers.update', $p)) }})'>{{ __('تعديل') }}</button>
                                <form method="POST" action="{{ route('printers.destroy', $p) }}" class="ms-auto" onsubmit="return confirm(@js(__('حذف «:name»؟ المستندات المرتبطة بها تُطبع على طابعة الجهاز.', ['name' => $p->name])))">@csrf @method('DELETE')<button class="act act-danger" title="{{ __('حذف') }}" aria-label="{{ __('حذف') }}"><x-icon name="trash" class="size-4" /></button></form>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- لكل صندوق: طابعة كل مستند ومقاسه ونسخه وطريقته --}}
        <section data-panel="registers" role="tabpanel" hidden>
            <p class="mb-3 text-sm text-slate-500">{{ __('لكل صندوق ولكل مستند: الطابعة، والمقاس، وعدد النسخ، والطريقة. «مباشرة» تطبع فورًا بلا نافذة، و«معاينة» تعرض المستند قبل الطباعة. الأجهزة الأخرى (السندات وتقرير الوردية) تتبع صندوق آخر نقطة بيع فُتحت عليها.') }}</p>
            @forelse ($registers as $r)
                @php $rs = Printing::settings($r); $pById = $printers->keyBy('id'); @endphp
                <article class="mb-3 rounded-xl border border-slate-200 p-4 dark:border-slate-800" data-register="{{ $r->public_id }}">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0"><div class="font-bold">{{ $r->name }}</div><div class="text-xs text-slate-500">{{ $r->branch?->name }} · {{ $r->auto_print ? __('طباعة الفاتورة فور البيع') : __('الفاتورة تُطبع عند الطلب') }}</div></div>
                        <button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick='openReg({{ json_encode($regValues($r)) }}, {{ json_encode(route('printers.register', $r)) }}, {{ json_encode($r->name) }})'>{{ __('إعداد الطباعة') }}</button>
                    </div>
                    <ul class="mt-3 grid gap-x-6 gap-y-1.5 text-sm sm:grid-cols-2 xl:grid-cols-4">
                        @foreach (Printing::DOCS as $d => [$dn, $hasFormat])
                            @php $s = $rs[$d]; $pn = $s['printer_id'] ? $pById[$s['printer_id']]?->name : null; @endphp
                            <li class="min-w-0"><span class="font-semibold">{{ __($dn) }}</span>
                                <span class="block truncate text-xs text-slate-500">{{ $pn ?? __('طابعة الجهاز') }} · {{ __(Printing::MODES[$s['mode']]) }}@if ($s['copies'] > 1) · {{ __(':n نسخ', ['n' => $s['copies']]) }}@endif @if ($hasFormat && $s['format'] !== 'auto') · {{ __(Printing::FORMATS[$s['format']]) }}@endif</span></li>
                        @endforeach
                    </ul>
                </article>
            @empty
                <p class="py-8 text-center text-sm text-slate-500">{{ __('لا توجد صناديق.') }}</p>
            @endforelse
        </section>

        <section data-panel="log" role="tabpanel" hidden>
            <p class="mb-3 text-sm text-slate-500">{{ __('آخر 50 عملية طباعة ونتيجتها. تذاكر الأقسام تنتظر في الطابور حتى يطبعها جهاز في الفرع فيه وسيط الطباعة (طابعات الشبكة) أو مربوطة به الطابعة، وتُعاد المحاولة تلقائيًا 3 مرات.') }}</p>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ __('الوقت') }}</th><th>{{ __('المستند') }}</th><th class="max-sm:hidden">{{ __('الطابعة') }}</th><th class="max-md:hidden">{{ __('الصندوق') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($jobs as $j)
                        <tr data-job="{{ $j->id }}">
                            <td class="whitespace-nowrap text-sm tabular-nums text-slate-500"><bdi dir="ltr">{{ $j->created_at->tz($tz)->format('m-d H:i') }}</bdi></td>
                            <td class="min-w-0"><div class="font-medium">{{ $j->title ?: __(Printing::DOCS[$j->document][0] ?? 'صفحة الاختبار') }}</div>
                                <div class="text-xs text-slate-500 sm:hidden">{{ $j->printer?->name ?? ($j->via === 'desktop' ? __('تطبيق سطح المكتب') : __('طابعة الجهاز')) }}</div>
                                @if ($j->error)<div class="max-w-72 text-xs text-rose-600 dark:text-rose-400">{{ $j->error }}</div>@endif</td>
                            <td class="max-sm:hidden">{{ $j->printer?->name ?? ($j->via === 'desktop' ? __('تطبيق سطح المكتب') : __('طابعة الجهاز')) }}</td>
                            <td class="text-sm max-md:hidden">{{ $j->register?->name ?? '—' }}@if ($j->user)<div class="text-xs text-slate-500">{{ $j->user->name }}</div>@endif</td>
                            <td><span class="{{ PrintJob::BADGES[$j->status] ?? 'badge' }}">{{ __(PrintJob::STATUSES[$j->status] ?? $j->status) }}</span>@if ($j->attempts > 1)<div class="text-xs text-slate-500">{{ __(':n محاولات', ['n' => $j->attempts]) }}</div>@endif</td>
                            <td class="text-end">
                                @if ($j->document !== 'test' && in_array($j->status, ['failed', 'fallback', 'printed', 'sent'], true))
                                    @if ($j->printer?->queues())
                                        <form method="POST" action="{{ route('printers.retry', $j->id) }}">@csrf<button class="whitespace-nowrap text-sm underline">{{ __('إعادة الطباعة') }}</button></form>
                                    @else
                                        <button type="button" class="whitespace-nowrap text-sm underline" onclick='lfeenPrint({{ json_encode($j->document) }}, {{ json_encode(url($j->url)) }}, {title: {{ json_encode($j->title) }}})'>{{ __('إعادة الطباعة') }}</button>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">{{ __('لم تُسجَّل عمليات طباعة بعد.') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <x-form-dialog id="dlg-printer" :label="__('طابعة')" :action="route('printers.store')">
        <div class="sm:col-span-2"><label class="label" for="p-name">{{ __('الاسم') }}</label><input id="p-name" name="name" class="input" required maxlength="60" placeholder="{{ __('طابعة الإيصالات، طابعة المشويات…') }}"></div>
        <fieldset class="sm:col-span-2">
            <legend class="label">{{ __('الاتصال') }}</legend>
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach (Printer::CONNECTIONS as $k => $l)
                    <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-slate-100 dark:has-[:checked]:ring-slate-100">
                        <input type="radio" name="connection" value="{{ $k }}" data-on-open onchange="syncConn(this.form)" @checked($k === 'browser')> {{ __($l) }}
                    </label>
                @endforeach
            </div>
        </fieldset>
        <p class="text-xs text-slate-500 sm:col-span-2" data-conn="device" hidden>{{ __('طابعة حرارية بكيبل USB أو بلوتوث في جهاز الكاشير. يطبع عليها المتصفح مباشرة بلا نافذة ولا برامج، بعد ربطها مرة واحدة في كل جهاز من زر «ربط بهذا الجهاز».') }}</p>
        <div class="sm:col-span-2" data-conn="local" hidden>
            <label class="label" for="p-device">{{ __('اسم الطابعة في الجهاز') }}</label>
            <div class="flex gap-2"><input id="p-device" name="device_name" class="input" maxlength="120" list="qz-printers" dir="auto" placeholder="EPSON TM-T20III"><button type="button" class="btn btn-ghost shrink-0" data-qz-find>{{ __('اكتشاف') }}</button></div>
            <datalist id="qz-printers"></datalist>
            <p class="mt-1 text-xs text-slate-500">{{ __('كما يظهر في إعدادات الطابعات بالجهاز. «اكتشاف» يعرض طابعات هذا الجهاز إن كان فيه وسيط الطباعة.') }}</p>
        </div>
        <div class="grid gap-4 sm:col-span-2 sm:grid-cols-[1fr_8rem]" data-conn="network" hidden>
            <div><label class="label" for="p-host">{{ __('عنوان IP') }}</label><input id="p-host" name="host" class="input" dir="ltr" inputmode="decimal" maxlength="64" placeholder="192.168.1.50"></div>
            <div><label class="label" for="p-port">{{ __('المنفذ') }}</label><input id="p-port" name="port" type="number" min="1" max="65535" class="input" dir="ltr" placeholder="9100"></div>
            <p class="text-xs text-slate-500 sm:col-span-2">{{ __('طابعة حرارية على شبكة المحل تقبل أوامر ESC/POS (أغلب طابعات المطابخ). يطبع عليها أي جهاز في الفرع فيه وسيط الطباعة.') }}</p>
        </div>
        <div><label class="label" for="p-paper">{{ __('الورق') }}</label><select id="p-paper" name="paper" class="input" required>@foreach (Printer::PAPERS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label" for="p-branch">{{ __('الفرع') }}</label><select id="p-branch" name="branch_id" class="input"><option value="">{{ __('كل الفروع') }}</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        <div data-edit-only hidden class="sm:col-span-2"><label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('الطابعة تعمل') }}</label></div>
    </x-form-dialog>

    {{-- ربط الطابعة الموصولة بهذا الجهاز: يُحفظ في المتصفح لا في الخادم --}}
    <x-form-dialog id="dlg-pair" :label="__('ربط الطابعة')" :title="__('ربط الطابعة بهذا الجهاز')" :action="route('printers.index')" :submit="__('اختيار الطابعة')">
        <p class="text-sm font-semibold sm:col-span-2" data-pair-name></p>
        <fieldset class="sm:col-span-2">
            <legend class="label">{{ __('نوع الاتصال') }}</legend>
            <div class="grid gap-2">
                <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-slate-100 dark:has-[:checked]:ring-slate-100"><input type="radio" name="kind" value="serial" class="mt-1" checked onchange="syncPair(this.form)"><span><b>{{ __('منفذ تسلسلي أو بلوتوث') }}</b><span class="block text-xs text-slate-500">{{ __('الطابعة تظهر منفذ COM في ويندوز، أو موصولة بالبلوتوث.') }}</span></span></label>
                <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-slate-100 dark:has-[:checked]:ring-slate-100"><input type="radio" name="kind" value="usb" class="mt-1" onchange="syncPair(this.form)"><span><b>USB</b><span class="block text-xs text-slate-500">{{ __('ماك وأندرويد ولينكس وكروم بوك. في ويندوز تحتاج تعريف WinUSB.') }}</span></span></label>
            </div>
        </fieldset>
        <div data-pair-baud><label class="label" for="pair-baud">{{ __('سرعة المنفذ') }}</label><select id="pair-baud" name="baud" class="input" dir="ltr">@foreach ([9600, 19200, 38400, 57600, 115200] as $b)<option value="{{ $b }}">{{ $b }}</option>@endforeach</select></div>
        <p class="text-xs text-slate-500 sm:col-span-2" data-pair-baud>{{ __('اترك 9600 إن لم تعرفها؛ منافذ USB والبلوتوث لا تتأثر بها.') }}</p>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('سيعرض المتصفح قائمة الأجهزة الموصولة: اختر الطابعة ثم «اتصال». تُطبع بعدها صفحة تجريبية.') }}</p>
    </x-form-dialog>

    <x-form-dialog id="dlg-reg" :label="__('إعداد الطباعة')" :action="route('printers.index')" size="max-w-4xl">
        <div class="sm:col-span-2 -mx-1 overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-slate-500"><th class="px-1 py-2 text-start">{{ __('المستند') }}</th><th class="px-1 text-start">{{ __('الطابعة') }}</th><th class="px-1 text-start">{{ __('المقاس') }}</th><th class="px-1 text-start">{{ __('النسخ') }}</th><th class="px-1 text-start">{{ __('الطريقة') }}</th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach (Printing::DOCS as $d => [$dn, $hasFormat])
                        <tr>
                            <td class="px-1 py-2 font-semibold">{{ __($dn) }}</td>
                            <td class="px-1 py-1"><select name="docs[{{ $d }}][printer_id]" class="input min-w-40" aria-label="{{ __('الطابعة') }} — {{ __($dn) }}"><option value="">{{ __('طابعة الجهاز') }}</option>@foreach ($pOpts as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></td>
                            <td class="px-1 py-1">@if ($hasFormat)<select name="docs[{{ $d }}][format]" class="input min-w-32" aria-label="{{ __('المقاس') }} — {{ __($dn) }}">@foreach (Printing::FORMATS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select>@else<span class="text-xs text-slate-500">{{ __('حسب الطابعة') }}</span><input type="hidden" name="docs[{{ $d }}][format]" value="auto">@endif</td>
                            <td class="px-1 py-1"><input type="number" name="docs[{{ $d }}][copies]" min="1" max="5" class="input w-20" dir="ltr" aria-label="{{ __('النسخ') }} — {{ __($dn) }}"></td>
                            <td class="px-1 py-1"><select name="docs[{{ $d }}][mode]" class="input min-w-40" aria-label="{{ __('الطريقة') }} — {{ __($dn) }}">@foreach (Printing::MODES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="sm:col-span-2"><label class="flex items-center gap-2 text-sm"><input type="hidden" name="auto_print" value="0"><input type="checkbox" name="auto_print" value="1"> {{ __('طباعة الفاتورة فور إتمام البيع (والمرتجع فور إصداره)') }}</label>
            <p class="mt-1 text-xs text-slate-500">{{ __('إذا تعذرت الطباعة المباشرة تُفتح نافذة الطباعة في المتصفح فورًا مع تنبيه للكاشير، فلا يتأخر البيع.') }}</p></div>
    </x-form-dialog>

    <script>
        function openPrinter(v = null, url = null) {
            openForm('dlg-printer', v || {connection: 'browser', paper: 'thermal80'}, url);
            document.querySelectorAll('#dlg-printer [data-edit-only]').forEach(el => el.hidden = !url);
        }
        function openReg(v, url, name) {
            openForm('dlg-reg', v, url);
            document.querySelector('#dlg-reg [data-title]').textContent = @js(__('إعداد الطباعة')) + ' — ' + name;
        }
        // الحقول حسب الاتصال: اسم الطابعة للمحلية، والعنوان والمنفذ للشبكة
        function syncConn(f) {
            const c = f.querySelector('[name=connection]:checked')?.value || 'browser';
            f.querySelectorAll('[data-conn]').forEach(el => { el.hidden = el.dataset.conn !== c; });
            f.elements.device_name.required = c === 'local'; f.elements.host.required = c === 'network';
            // الطابعة الموصولة بالجهاز حرارية فقط
            [...f.elements.paper.options].forEach(o => { o.disabled = c === 'device' && !o.value.startsWith('thermal'); });
            if (f.elements.paper.selectedOptions[0]?.disabled) f.elements.paper.value = 'thermal80';
        }
        // الطابعات الموصولة: حالة الربط في هذا الجهاز، ودعم المتصفح
        const PAIR_LABEL = {serial: __('مربوطة بهذا الجهاز · منفذ تسلسلي'), usb: __('مربوطة بهذا الجهاز · USB')};
        function showPairs() {
            document.querySelectorAll('[data-pair-state]').forEach(el => { const p = lfeenPrint.pairing(el.dataset.pairState); el.textContent = p ? PAIR_LABEL[p.kind] : @js(__('غير مربوطة بهذا الجهاز')); });
            const s = lfeenPrint.deviceSupport(), b = document.querySelector('[data-device-support]');
            b.textContent = s.serial || s.usb ? __('يدعمها هذا المتصفح') : __('غير مدعومة في هذا المتصفح');
            b.classList.toggle('badge-good', s.serial || s.usb);
        }
        // app.js (ومعه lfeenPrint) يُحمَّل بعد هذا السكربت
        addEventListener('DOMContentLoaded', showPairs);
        function syncPair(f) { const usb = f.querySelector('[name=kind]:checked')?.value === 'usb'; f.querySelectorAll('[data-pair-baud]').forEach(el => el.hidden = usb); }
        let pairing = null, pairBtn = null;
        document.addEventListener('click', e => {
            const b = e.target.closest('[data-pair]'); if (!b) return;
            pairing = JSON.parse(b.dataset.pair); pairBtn = b;
            const d = document.getElementById('dlg-pair');
            d.querySelector('[data-pair-name]').textContent = pairing.name;
            syncPair(d.querySelector('form')); d.showModal();
        });
        document.querySelector('#dlg-pair form').addEventListener('submit', async e => {
            e.preventDefault(); e.stopImmediatePropagation();
            const f = e.target, kind = f.querySelector('[name=kind]:checked').value;
            try {
                await lfeenPrint.pair(pairing.id, kind, f.elements.baud.value);
            } catch (err) {
                if (err?.name !== 'NotFoundError') window.toast(String(err?.message || err), 'error'); // NotFoundError = أُغلقت القائمة بلا اختيار
                return;
            }
            f.closest('dialog').close(); showPairs();
            window.toast(__('رُبطت «:p» بهذا الجهاز. تُطبع صفحة تجريبية الآن.').replace(':p', pairing.name), 'success');
            pairBtn.closest('article')?.querySelector('[data-test-print]')?.click();
        }, true);
        const CFG = @js($client);
        // وسيط الطباعة على هذا الجهاز: الحالة، واكتشاف طابعاته
        addEventListener('DOMContentLoaded', async () => {
            const badge = document.querySelector('[data-qz-state]');
            try {
                const list = await lfeenPrint.probe(CFG);
                badge.textContent = __('متصل') + (list.length ? ' · ' + __(':n طابعة').replace(':n', list.length) : ''); badge.classList.add('badge-good');
                document.getElementById('qz-printers').innerHTML = list.map(n => `<option value="${n.replace(/"/g, '&quot;')}"></option>`).join('');
            } catch { badge.textContent = __('غير مثبت أو لا يعمل'); }
        });
        document.querySelector('[data-qz-find]')?.addEventListener('click', () => { const i = document.getElementById('p-device'); i.focus(); i.showPicker?.(); });
        document.addEventListener('click', async e => {
            const b = e.target.closest('[data-test-print]'); if (!b) return;
            const d = JSON.parse(b.dataset.testPrint); b.disabled = true;
            const r = await lfeenPrint.test(d.printer, d.url, CFG);
            b.disabled = false; window.toast(r.message, r.ok ? 'success' : 'error');
            if (r.ok && d.printer.connection !== 'browser') setTimeout(() => location.reload(), 1200);
            // الفشل يظهر في البطاقة فورًا كما سجّله الخادم: «متعطلة» وسببه
            if (!r.ok) {
                const card = b.closest('article'), badge = card?.querySelector('.badge');
                if (badge) { badge.className = 'badge shrink-0 badge-bad'; badge.textContent = __('متعطلة'); }
                let err = card?.querySelector('[data-print-error]');
                if (card && !err) { err = document.createElement('div'); err.dataset.printError = ''; err.className = 'rounded-lg bg-rose-50 px-2 py-1.5 text-xs text-rose-700 dark:bg-rose-950 dark:text-rose-300'; card.querySelector('dl')?.append(err); }
                if (err) err.textContent = r.message;
            }
        });
    </script>
</x-layouts.app>
