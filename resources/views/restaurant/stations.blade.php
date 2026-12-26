@php
    $byStation = $categories->whereNotNull('kitchen_station_id'); $general = $categories->whereNull('kitchen_station_id')->where('skip_kitchen', false);
    $receive = \App\Services\Printing::RECEIVE; $pById = $printers->keyBy('id');
    // سطر الاستلام في بطاقة القسم وزر الطباعة التجريبية على طابعته
    $recvLine = function (string $r, ?int $pid) use ($receive, $pById) {
        $p = $pid ? $pById[$pid] ?? null : null;
        return [$r === 'screen' || ! $p ? __('الشاشة') : ($r === 'both' ? __('الشاشة والطابعة «:p»', ['p' => $p->name]) : __('الطابعة «:p»', ['p' => $p->name])), $r !== 'screen' ? $p : null];
    };
@endphp
<x-layouts.app :title="__('أقسام المطبخ')">
    <x-slot:subtitle>{{ __('قسّم المطبخ (المشويات، المشروبات، الحلويات…) واربط كل قسم بتصنيفات القائمة: عند الإرسال تُقسم الطلبية تذكرة لكل قسم، فتظهر في شاشته وتُطبع على طابعته.') }}</x-slot:subtitle>
    <x-slot:actions>
        <a href="{{ route('kitchen.index') }}" class="btn btn-ghost">{{ __('شاشة المطبخ') }}</a>
        <button type="button" class="btn btn-primary" onclick="openStation()">+ {{ __('قسم') }}</button>
    </x-slot:actions>

    {{-- طريقة وصول الطلب إلى المطبخ لكل فرع (TAS-2969) --}}
    @php
        $flows = [
            'single' => [__('طباعة واحدة عند الكاشير'), __('يطبع الكاشير ورقة طلب واحدة بكل الأصناف ويسلّمها للمطبخ، بلا تذاكر لأقسام المطبخ. طلبات النادل والطاولات تنتظر الكاشير.')],
            'manual' => [__('يدوي من الكاشير'), __('يضغط الكاشير «إرسال للمطبخ» بنفسه، وتُطبع عنده تذكرة لكل قسم. طلبات النادل والطاولات تنتظر الكاشير.')],
            'printer' => [__('إرسال مباشر لطابعة كل قسم'), __('يصل الطلب مباشرة من الكاشير والنادل والطاولات، ويطبعه جهاز كل قسم على طابعته (الطباعة التلقائية تعمل افتراضيًا).')],
            'screen' => [__('شاشة المطبخ'), __('يصل الطلب مباشرة إلى شاشة المطبخ وأقسامها، ويتابع المطبخ حالته من الشاشة. ويطبع الكاشير نسخة إن فعّل الطباعة على جهازه.')],
        ];
        $tickets = [
            'split' => [__('تذكرة لكل قسم'), __('تُقسم الطلبية تذكرة لكل قسم مطبخ، فتصل شاشة القسم وطابعته وحده.')],
            'combined' => [__('تذكرة واحدة مجمّعة'), __('تذكرة واحدة بكل الأصناف مرتبة تحت عناوين أقسامها، وتصل وجهة المطبخ العام (شاشته أو طابعته).')],
        ];
    @endphp
    @if ($branches->isNotEmpty())
    <form method="POST" action="{{ route('restaurant.stations.flow') }}" class="card mb-6 !p-4" id="kitchenFlow">
        @csrf @method('PUT')
        <h2 class="font-bold">{{ __('طريقة وصول الطلب إلى المطبخ') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ __('لكل فرع طريقته، وتُطبَّق على الكاشير والمنيو الإلكتروني وتطبيق الموظف.') }}</p>
        @foreach ($branches as $b)
            @php $cur = \App\Services\RestaurantOrders::flow($b); @endphp
            <fieldset class="mt-4">
                @if ($branches->count() > 1)<legend class="mb-2 text-sm font-semibold">{{ $b->name }}</legend>@else<legend class="sr-only">{{ $b->name }}</legend>@endif
                <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                    @foreach ($flows as $key => [$label, $hint])
                        <label class="flex cursor-pointer gap-2.5 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-slate-100 dark:has-[:checked]:ring-slate-100">
                            <input type="radio" name="flow[{{ $b->id }}]" value="{{ $key }}" class="mt-0.5 shrink-0" @checked($cur === $key)>
                            <span class="min-w-0"><span class="block text-sm font-semibold">{{ $label }}</span><span class="mt-0.5 block text-xs leading-5 text-slate-500">{{ $hint }}</span></span>
                        </label>
                    @endforeach
                </div>
                {{-- شكل تذكرة التحضير (TAS-3704) --}}
                @php $mode = \App\Services\RestaurantOrders::ticketMode($b); @endphp
                <div class="mt-3 text-sm font-semibold">{{ __('تذكرة التحضير') }}</div>
                <div class="mt-2 grid gap-2 sm:grid-cols-2" data-ticket="{{ $b->id }}">
                    @foreach ($tickets as $key => [$label, $hint])
                        <label class="flex cursor-pointer gap-2.5 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-50 dark:border-slate-700 dark:has-[:checked]:border-slate-100 dark:has-[:checked]:ring-slate-100">
                            <input type="radio" name="ticket[{{ $b->id }}]" value="{{ $key }}" class="mt-0.5 shrink-0" @checked($mode === $key)>
                            <span class="min-w-0"><span class="block text-sm font-semibold">{{ $label }}</span><span class="mt-0.5 block text-xs leading-5 text-slate-500">{{ $hint }}</span></span>
                        </label>
                    @endforeach
                </div>
                <p class="mt-1.5 hidden text-xs text-slate-500" data-ticket-single="{{ $b->id }}">{{ __('مع «طباعة واحدة عند الكاشير» تُطبع دائمًا تذكرة واحدة مجمّعة بعناوين الأقسام.') }}</p>
            </fieldset>
        @endforeach
        <div class="mt-3 flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
        <script>
            // الطباعة الواحدة تعني تذكرة واحدة: خيار التذكرة لا يُختار معها
            (() => {
                const f = document.getElementById('kitchenFlow');
                const sync = () => f.querySelectorAll('[data-ticket]').forEach(box => {
                    const id = box.dataset.ticket, single = f.querySelector(`input[name="flow[${id}]"]:checked`)?.value === 'single';
                    box.querySelectorAll('input').forEach(i => i.disabled = single);
                    f.querySelector(`[data-ticket-single="${id}"]`).classList.toggle('hidden', ! single);
                });
                f.addEventListener('change', sync); sync();
            })();
        </script>
    </form>
    @endif

    <div class="mb-4 rounded-xl border border-slate-200 p-3 text-sm text-slate-600 dark:border-slate-800 dark:text-slate-300">
        {{ __('لكل قسم طريقة استلام: الشاشة، أو طابعة، أو الاثنان. طابعة الشبكة تطبع التذاكر بلا شاشة مفتوحة عن طريق أي جهاز في الفرع فيه وسيط الطباعة، وتُضاف من') }}
        <a href="{{ route('printers.index') }}" class="font-semibold underline underline-offset-4">{{ __('الطابعات') }}</a>.
        {{ __('ولطابعة متصلة بجهاز القسم: افتح «شاشة المطبخ» عليه واختر القسم، وفعّل «الطباعة التلقائية».') }}
    </div>

    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($stations as $s)
            <div @class(['card !p-4', 'opacity-60' => ! $s->is_active])>
                <div class="flex items-start justify-between gap-2">
                    <div class="truncate font-bold">{{ $s->name }}</div>
                    @if (! $s->is_active)<span class="badge shrink-0">{{ __('موقوف') }}</span>@else<span class="badge shrink-0 tabular-nums">{{ __(':n تصنيف', ['n' => $s->categories->count()]) }}</span>@endif
                </div>
                @php [$rl, $rp] = $recvLine($s->receive ?: 'screen', $s->printer_id); @endphp
                <p class="mt-1 text-xs text-slate-500" data-receive>{{ __('التذاكر') }}: {{ $rl }}@if ($rp?->failing()) · <span class="font-semibold text-rose-600 dark:text-rose-400">{{ __('الطابعة متعطلة') }}</span>@endif</p>
                @if ($s->categories->isNotEmpty())
                    <ul class="mt-3 flex flex-wrap gap-1.5 text-sm">@foreach ($s->categories as $c)<li class="rounded-lg border border-slate-200 px-2 py-0.5 dark:border-slate-700">{{ $c->name }}</li>@endforeach</ul>
                @else
                    <p class="mt-3 text-xs text-amber-700 dark:text-amber-400">{{ __('لم تُربط به تصنيفات، فلا تصله طلبات.') }}</p>
                @endif
                <div class="mt-3 flex items-center gap-3 text-sm">
                    <a href="{{ route('kitchen.index', ['station' => $s->id]) }}" class="font-semibold underline-offset-4 hover:underline">{{ __('شاشة القسم') }}</a>
                    <button type="button" class="text-slate-600 underline-offset-4 hover:underline dark:text-slate-300" onclick='openStation({{ json_encode(['name' => $s->name, 'is_active' => $s->is_active ? '1' : '0', 'receive' => $s->receive ?: 'screen', 'printer_id' => $s->printer_id, 'categories' => $s->categories->pluck('id')->values()]) }}, "{{ route('restaurant.stations.update', $s) }}")'>{{ __('تعديل') }}</button>
                    @if ($rp)<button type="button" class="text-slate-600 underline-offset-4 hover:underline dark:text-slate-300" data-test-print='{{ json_encode(['printer' => $rp->client(), 'url' => route('printers.test', $rp)]) }}'>{{ __('طباعة تجريبية') }}</button>@endif
                    <form method="POST" action="{{ route('restaurant.stations.destroy', $s) }}" onsubmit="return confirm(@js(__('حذف «:name»؟ تُرسل تصنيفاته إلى المطبخ العام.', ['name' => $s->name])))">@csrf @method('DELETE')<button class="text-rose-600 underline-offset-4 hover:underline">{{ __('حذف') }}</button></form>
                </div>
            </div>
        @endforeach
        <div class="card !p-4">
            <div class="flex items-start justify-between gap-2">
                <div class="font-bold">{{ __('المطبخ العام') }}</div>
                <span class="badge shrink-0 tabular-nums">{{ __(':n تصنيف', ['n' => $general->count()]) }}</span>
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ __('التصنيفات غير المربوطة بقسم، والأصناف بلا تصنيف.') }}</p>
            @php [$ml, $mp] = $recvLine($main['receive'], $main['printer_id']); @endphp
            <p class="mt-1 text-xs text-slate-500" data-receive>{{ __('التذاكر') }}: {{ $ml }}@if ($mp?->failing()) · <span class="font-semibold text-rose-600 dark:text-rose-400">{{ __('الطابعة متعطلة') }}</span>@endif</p>
            @if ($general->isNotEmpty())
                <ul class="mt-3 flex flex-wrap gap-1.5 text-sm">@foreach ($general as $c)<li class="rounded-lg border border-slate-200 px-2 py-0.5 dark:border-slate-700">{{ $c->name }}</li>@endforeach</ul>
            @endif
            <div class="mt-3 flex items-center gap-3 text-sm">
                @if ($stations->isNotEmpty())<a href="{{ route('kitchen.index', ['station' => 'main']) }}" class="font-semibold underline-offset-4 hover:underline">{{ __('شاشة المطبخ العام') }}</a>@endif
                <button type="button" class="text-slate-600 underline-offset-4 hover:underline dark:text-slate-300" onclick='openForm("dlg-main", {{ json_encode($main) }}, "{{ route('restaurant.stations.main') }}")'>{{ __('وجهة التذاكر') }}</button>
                @if ($mp)<button type="button" class="text-slate-600 underline-offset-4 hover:underline dark:text-slate-300" data-test-print='{{ json_encode(['printer' => $mp->client(), 'url' => route('printers.test', $mp)]) }}'>{{ __('طباعة تجريبية') }}</button>@endif
            </div>
        </div>
    </div>

    {{-- ملصقات الطلب (TAS-3948): ملصق لكل كوب وعلبة وبوكس وكيس باسم العميل وترقيم «1 من 4» وباركود الطلب --}}
    <form method="POST" action="{{ route('restaurant.stations.labels') }}" class="card mt-6 !p-4" data-order-labels-form>
        @csrf @method('PUT')
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 class="font-bold">{{ __('ملصقات الطلب') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ __('ملصق لكل كوب وعلبة في الطلب: اسم العميل بخط كبير، والصنف وإضافاته، وترقيم «1 من 4»، وباركود الطلب. يُطبع من نقطة البيع والمطبخ وصفحة الطلب، ومسح الباركود في شاشة المطبخ يعلّم الطلب جاهزًا ثم مسلَّمًا.') }}</p>
            </div>
            <a href="{{ route('restaurant.stations.labels.preview') }}" target="_blank" class="btn btn-ghost shrink-0">{{ __('معاينة') }}</a>
        </div>
        <div class="mt-3 grid gap-x-6 gap-y-2 sm:grid-cols-2 lg:grid-cols-3">
            <label class="flex items-center gap-2 text-sm font-semibold"><input type="hidden" name="on" value="0"><input type="checkbox" name="on" value="1" class="rounded" @checked($labels['on'])> {{ __('تفعيل ملصقات الطلب') }}</label>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="pos_auto" value="0"><input type="checkbox" name="pos_auto" value="1" class="rounded" @checked($labels['pos_auto'])> {{ __('تُطبع تلقائيًا من نقطة البيع مع الإرسال للمطبخ أو الدفع') }}</label>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="kitchen_auto" value="0"><input type="checkbox" name="kitchen_auto" value="1" class="rounded" @checked($labels['kitchen_auto'])> {{ __('تُطبع تلقائيًا في شاشات المطبخ (ولكل جهاز خياره)') }}</label>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="seal" value="0"><input type="checkbox" name="seal" value="1" class="rounded" @checked($labels['seal'])> {{ __('ملصق إغلاق الكيس للسفري والتوصيل بعدد ما فيه') }}</label>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="logo" value="0"><input type="checkbox" name="logo" value="1" class="rounded" @checked($labels['logo'])> {{ __('شعار المتجر على الملصق') }}</label>
            <div class="flex items-center gap-2 text-sm"><label for="lb-size" class="shrink-0">{{ __('المقاس') }}</label><select id="lb-size" name="size" class="input !py-1.5" required>@foreach (\App\Support\OrderLabels::SIZES as $k => $l)<option value="{{ $k }}" @selected($labels['size'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
        </div>
        @if ($categories->isNotEmpty())
            <h3 class="mt-4 text-sm font-bold">{{ __('نوع التغليف لكل تصنيف') }}</h3>
            <p class="mt-0.5 text-xs text-slate-500">{{ __('الكوب ملصق باسم كبير في وسطه يُقرأ على جانب الكوب، والعلبة والبوكس والكيس بشريط أسود فيه الاسم والترقيم. «بلا ملصق» للأصناف التي تُسلَّم كما هي.') }}</p>
            <div class="mt-2 grid gap-1.5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($categories as $c)
                    <label class="flex items-center gap-2 rounded-lg border border-slate-200 px-2.5 py-1.5 text-sm dark:border-slate-700">
                        <span class="min-w-0 flex-1 truncate">{{ $c->name }}</span>
                        <select name="packaging[{{ $c->id }}]" class="input !w-auto shrink-0 !py-1 text-sm" aria-label="{{ __('نوع تغليف :c', ['c' => $c->name]) }}">
                            <option value="">{{ __('تلقائي: :p', ['p' => __(\App\Support\OrderLabels::PACKS[\App\Support\OrderLabels::autoPack($c)])]) }}</option>
                            @foreach (\App\Support\OrderLabels::PACKS as $k => $l)<option value="{{ $k }}" @selected($c->packaging === $k)>{{ __($l) }}</option>@endforeach
                        </select>
                    </label>
                @endforeach
            </div>
        @endif
        <div class="mt-3 flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
    </form>

    <form method="POST" action="{{ route('restaurant.stations.skip') }}" class="card mt-6 !p-4">
        @csrf @method('PUT')
        <h2 class="font-bold">{{ __('لا تُرسل إلى المطبخ') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ __('أصناف جاهزة تُسلَّم من الكاشير مباشرة (المياه، المشروبات المعلبة…): تُباع وتظهر في الفاتورة، ولا تصل إلى شاشة المطبخ أو تذكرته.') }}</p>
        @if ($categories->isEmpty())
            <p class="mt-3 text-sm text-slate-500">{{ __('لا توجد تصنيفات بعد.') }}</p>
        @else
            @php
                // تصنيفات تبدو أصنافها جاهزة (TAS-3934): «مفرزن»، و«جاهز»، و«معلّب»… فتُقترح لـ«لا تُرسل إلى المطبخ» حتى لا تُنشئ تذكرة تحضير
                $ready = $categories->where('skip_kitchen', false)->filter(fn ($c) => preg_match('/مفرز|مجمد|مجمّد|جاهز|معلب|معلّب|frozen|ready|canned|packaged/iu', $c->name))->pluck('id')->all();
            @endphp
            @if ($ready)
                <p class="mt-2 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-600" data-ready-hint>{{ __('تصنيفات تبدو أصنافها جاهزة (:list): اختر «لا تُرسل إلى المطبخ» لها إن كانت تُسلَّم كما هي، حتى لا تُنشئ تذكرة تحضير.', ['list' => $categories->whereIn('id', $ready)->pluck('name')->join('، ')]) }}</p>
            @endif
            <div class="mt-3 grid gap-1.5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($categories as $c)
                    <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-2.5 py-1.5 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-slate-100"><input type="checkbox" name="categories[]" value="{{ $c->id }}" class="rounded" @checked($c->skip_kitchen)><span class="min-w-0 truncate">{{ $c->name }}</span>@if (in_array($c->id, $ready, true))<span class="badge ms-auto shrink-0">{{ __('مقترح') }}</span>@endif</label>
                @endforeach
            </div>
            <div class="mt-3 flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
        @endif
    </form>

    <x-form-dialog id="dlg-station" :label="__('قسم مطبخ')" :action="route('restaurant.stations.store')">
        <div class="sm:col-span-2"><label class="label" for="s-name">{{ __('اسم القسم') }}</label><input id="s-name" name="name" class="input" required maxlength="60" placeholder="{{ __('المشويات، المشروبات، الحلويات…') }}"></div>
        @include('restaurant.station-receive', ['prefix' => 's'])
        <div data-edit-only class="hidden sm:col-span-2"><label class="label" for="s-active">{{ __('الحالة') }}</label><select id="s-active" name="is_active" class="input"><option value="1">{{ __('يعمل') }}</option><option value="0">{{ __('موقوف (تذهب تصنيفاته إلى المطبخ العام)') }}</option></select></div>
        <div class="sm:col-span-2">
            <span class="label">{{ __('التصنيفات التي تصل هذا القسم') }}</span>
            @if ($categories->isEmpty())
                <p class="text-sm text-slate-500">{{ __('لا توجد تصنيفات بعد.') }}</p>
            @else
                <div class="grid max-h-72 gap-1.5 overflow-y-auto sm:grid-cols-2">
                    @foreach ($categories as $c)
                        <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-2.5 py-1.5 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-slate-100">
                            <input type="checkbox" name="categories[]" value="{{ $c->id }}" class="rounded" data-station="{{ $c->kitchen_station_id }}">
                            <span class="min-w-0 flex-1 truncate">{{ $c->name }}</span>
                            @if ($c->kitchen_station_id)<span class="shrink-0 text-xs text-slate-500" data-in>{{ $stations->firstWhere('id', $c->kitchen_station_id)?->name }}</span>@endif
                        </label>
                    @endforeach
                </div>
                <p class="mt-1 text-xs text-slate-500">{{ __('التصنيف في قسم واحد: اختياره هنا ينقله من قسمه الحالي.') }}</p>
            @endif
        </div>
    </x-form-dialog>
    <x-form-dialog id="dlg-main" :label="__('المطبخ العام')" :action="route('restaurant.stations.main')" :title="__('وجهة تذاكر المطبخ العام')">
        @include('restaurant.station-receive', ['prefix' => 'm'])
    </x-form-dialog>
    <script>
        function openStation(v = null, url = null) {
            openForm('dlg-station', v ? v : {receive: 'screen', categories: []}, url);
            document.querySelectorAll('#dlg-station [data-edit-only]').forEach(el => el.classList.toggle('hidden', !url));
        }
        // الطابعة تظهر مع «الطابعة» و«الاثنان» فقط، وتصير إجبارية معهما
        function syncReceive(f) {
            const r = f.querySelector('[data-receive-pick]:checked')?.value || 'screen', box = f.querySelector('[data-receive-printer]');
            box.hidden = r === 'screen'; box.querySelector('select').required = r !== 'screen';
        }
        // طباعة تجريبية على طابعة القسم من هذا الجهاز
        document.addEventListener('click', async e => {
            const b = e.target.closest('[data-test-print]'); if (!b) return;
            const d = JSON.parse(b.dataset.testPrint); b.disabled = true;
            const r = await lfeenPrint.test(d.printer, d.url, @js(\App\Services\Printing::urls()));
            b.disabled = false; window.toast(r.message, r.ok ? 'success' : 'error');
        });
    </script>
</x-layouts.app>
