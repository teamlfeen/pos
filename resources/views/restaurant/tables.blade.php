@php
    $kinds = \App\Services\DiningLayout::KINDS;
    $shapes = \App\Services\DiningLayout::SHAPES;
    // طريقة الجلوس (TAS-3703): وحدات الطرق المنظمة تُعرّف هنا، ولأكثر من طريقة يُختار نوع كل وحدة
    $seating = \App\Services\Seating::config($branch);
    $unitTypes = collect(\App\Services\Seating::listTypes($branch))->mapWithKeys(fn ($t) => [$t => \App\Services\Seating::unit($branch, $t)])->all();
    $unitLabel = count($unitTypes) === 1 ? reset($unitTypes) : __('وحدة جلوس');
    // كل الأقسام للقوائم المنسدلة (القسم مجمّع تحت طابقه)
    $allSections = $floors->flatMap(fn ($f) => $f->sections->map(fn ($s) => ['id' => $s->id, 'floor' => $f->name, 'name' => $s->name, 'kind' => $s->kind]));
    $sectionOptions = fn () => $floors->map(fn ($f) => $f->sections->isEmpty() ? '' : '<optgroup label="'.e($f->label()).'">'.$f->sections->map(fn ($s) => '<option value="'.$s->id.'">'.e($s->label()).' — '.e(__($kinds[$s->kind] ?? '')).'</option>')->join('').'</optgroup>')->join('');
@endphp
<x-layouts.app :title="__('الطاولات')">
    <x-slot:subtitle>{{ __('طوابق الصالة وأقسامها وطاولاتها بسعتها ونوعها. تظهر في نقطة البيع ليُفتح عليها الطلب، والطاولة المشغولة عليها رقم طلبها.') }}</x-slot:subtitle>
    <x-slot:actions>
        @if ($branches->count() > 1)
            <form method="GET" class="flex items-center gap-2">
                <label class="sr-only" for="tBranch">{{ __('الفرع') }}</label>
                <select id="tBranch" name="branch" class="input !py-1.5" onchange="this.form.submit()">
                    @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($b->id === $branch?->id)>{{ $b->name }}</option>@endforeach
                </select>
            </form>
        @endif
        @if ($branch && $branch->diningTables->where('is_active', true)->isNotEmpty())<a href="{{ route('restaurant.tables.qr', ['branch' => $branch->id]) }}" target="_blank" class="btn btn-ghost">{{ __('طباعة رموز QR') }}</a>@endif
        @if ($branch && $allSections->isNotEmpty())
            <button type="button" class="btn btn-ghost" onclick="openForm('dlg-bulk', {dining_section_id: @js($floor?->sections->first()?->id ?? $allSections->first()['id']), prefix: 'T', from: {{ $branch->diningTables->count() + 1 }}, to: {{ $branch->diningTables->count() + 10 }}, seats: 4, min_seats: 1})">{{ __('إنشاء جماعي') }}</button>
            <button type="button" class="btn btn-primary" onclick="openForm('dlg-table', {dining_section_id: @js($floor?->sections->first()?->id ?? $allSections->first()['id']), seats: 4, min_seats: 1, unit_type: @js(array_key_first($unitTypes) ?: 'table')})">+ {{ $unitLabel }}</button>
        @endif
    </x-slot:actions>

    @if (! $branch)
        {{-- المطبخ السحابي بلا صالة: لا طاولات (TAS-3616) --}}
        <div class="card py-12 text-center text-slate-500">
            <p class="font-semibold text-slate-700 dark:text-slate-200">{{ __('لا يوجد فرع فيه صالة.') }}</p>
            <p class="mt-1 text-sm">{{ __('الطاولات للفرع الذي يستقبل الزبائن في المحل (مطعم أو مقهى). المطبخ السحابي وفروع التوصيل والاستلام فقط بلا طاولات.') }}</p>
            <a href="{{ route('branches.index') }}" class="btn btn-ghost mt-4">{{ __('الفروع') }}</a>
        </div>
    @else
        {{-- الطوابق: تبويب لكل طابق، وفيه أقسامه بطاولاتها --}}
        <div class="card min-w-0 !pt-2">
            <div class="border-b border-slate-200 dark:border-slate-800">
                <nav class="tabs !border-b-0" role="tablist" aria-label="{{ __('الطوابق') }}">
                    @foreach ($floors as $f)
                        <a href="{{ route('restaurant.tables.index', ['branch' => $branch->id, 'floor' => $f->public_id]) }}" role="tab" aria-selected="{{ $f->is($floor) ? 'true' : 'false' }}" @class(['tab', 'tab-on' => $f->is($floor), 'opacity-60' => ! $f->is_active])>{{ $f->label() }} <span class="tab-count">{{ $branch->diningTables->where('dining_floor_id', $f->id)->count() }}</span></a>
                    @endforeach
                </nav>
            </div>

            @if (! $floor)
                <div class="py-12 text-center text-slate-500">{{ __('أضف طابقًا أولًا (الأرضي، الأول، السطح…)، ثم أقسامه، ثم الطاولات.') }}
                    <div class="mt-3"><button type="button" class="btn btn-primary" onclick="openForm('dlg-floor')">+ {{ __('طابق') }}</button></div></div>
            @else
                @php $floorTables = $branch->diningTables->where('dining_floor_id', $floor->id); @endphp
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
                    <div class="min-w-0 flex-1 text-sm text-slate-500">
                        {{ trans_choice('{0} لا طاولات|{1} طاولة واحدة|{2} طاولتان|[3,10] :count طاولات|[11,*] :count طاولة', $floorTables->count()) }} · {{ trans_choice('{0} لا مقاعد|{1} مقعد واحد|{2} مقعدان|[3,10] :count مقاعد|[11,*] :count مقعدًا', $floorTables->sum('seats')) }}
                        @if (! $floor->is_active) · <span class="badge">{{ __('موقوف') }}</span>@endif
                    </div>
                    <button type="button" class="text-sm text-slate-600 underline-offset-4 hover:underline dark:text-slate-300" onclick='openForm("dlg-floor", {{ json_encode(['name' => $floor->name, 'name_en' => $floor->name_en, 'sort' => $floor->sort, 'is_active' => $floor->is_active ? '1' : '0']) }}, "{{ route('restaurant.tables.floors.update', $floor) }}")'>{{ __('تعديل الطابق') }}</button>
                    <form method="POST" action="{{ route('restaurant.tables.floors.destroy', $floor) }}" onsubmit="return confirm(@js(__('حذف «:name»؟', ['name' => $floor->name])))">@csrf @method('DELETE')<button class="text-sm text-rose-600 underline-offset-4 hover:underline">{{ __('حذف') }}</button></form>
                    <button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick="openForm('dlg-section', {dining_floor_id: {{ $floor->id }}, kind: 'mixed'})">+ {{ __('قسم جلوس') }}</button>
                    <button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick="openForm('dlg-floor')">+ {{ __('طابق') }}</button>
                </div>

                @forelse ($floor->sections as $sec)
                    @php $list = $branch->diningTables->where('dining_section_id', $sec->id); @endphp
                    <section @class(['border-t border-slate-100 py-4 dark:border-slate-800', 'opacity-60' => ! $sec->is_active])>
                        <div class="mb-3 flex flex-wrap items-center gap-x-3 gap-y-1">
                            <h2 class="font-semibold">{{ $sec->label() }}</h2>
                            <span class="badge">{{ __($kinds[$sec->kind] ?? '') }}</span>
                            <span class="text-xs tabular-nums text-slate-500">{{ trans_choice('{0} لا طاولات|{1} طاولة واحدة|{2} طاولتان|[3,10] :count طاولات|[11,*] :count طاولة', $list->count()) }} · {{ trans_choice('{0} لا مقاعد|{1} مقعد واحد|{2} مقعدان|[3,10] :count مقاعد|[11,*] :count مقعدًا', $list->sum('seats')) }}</span>
                            @if (! $sec->is_active)<span class="badge">{{ __('موقوف') }}</span>@endif
                            <div class="ms-auto flex items-center gap-3 text-sm">
                                <button type="button" class="font-semibold underline-offset-4 hover:underline" onclick="openForm('dlg-bulk', {dining_section_id: {{ $sec->id }}, prefix: 'T', from: {{ $branch->diningTables->count() + 1 }}, to: {{ $branch->diningTables->count() + 10 }}, seats: 4, min_seats: 1})">+ {{ __('طاولات') }}</button>
                                <button type="button" class="text-slate-600 underline-offset-4 hover:underline dark:text-slate-300" onclick='openForm("dlg-section", {{ json_encode(['dining_floor_id' => $sec->dining_floor_id, 'name' => $sec->name, 'name_en' => $sec->name_en, 'kind' => $sec->kind, 'sort' => $sec->sort, 'is_active' => $sec->is_active ? '1' : '0']) }}, "{{ route('restaurant.tables.sections.update', $sec) }}")'>{{ __('تعديل') }}</button>
                                <form method="POST" action="{{ route('restaurant.tables.sections.destroy', $sec) }}" onsubmit="return confirm(@js(__('حذف «:name»؟', ['name' => $sec->name])))">@csrf @method('DELETE')<button class="text-rose-600 underline-offset-4 hover:underline">{{ __('حذف') }}</button></form>
                            </div>
                        </div>
                        @if ($list->isEmpty())
                            <p class="rounded-xl border border-dashed border-slate-200 p-4 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('لا طاولات في هذا القسم بعد.') }}</p>
                        @else
                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5 2xl:grid-cols-6">
                                @foreach ($list as $t)
                                    @php $kind = $t->kind ?: $sec->kind; $cap = $t->min_seats && $t->min_seats < $t->seats ? $t->min_seats.'–'.$t->seats : $t->seats; @endphp
                                    {{-- منطقة جلوس بلا ترقيم (TAS-3937): لا تُشغل، وعدد طلباتها المفتوحة شارة --}}
                                    @php $areaOrders = $t->open_seating ? $t->open_orders_count : 0; @endphp
                                    <div @class(['rounded-xl border border-slate-200 p-3 dark:border-slate-700', 'opacity-60' => ! $t->is_active])>
                                        <div class="flex flex-wrap items-start justify-between gap-x-2 gap-y-1">
                                            <div class="min-w-0">
                                                <div class="truncate font-bold">{{ $t->name }}</div>
                                                @if (count($seating) > 1)<div class="text-xs font-semibold text-slate-600 dark:text-slate-300" data-unit="{{ $t->unit_type }}">{{ \App\Services\Seating::unit($branch, $t->unit_type) }}@unless (isset($unitTypes[$t->unit_type])) · {{ __('غير مفعّلة') }}@endunless</div>@endif
                                                @if ($t->open_seating)<div class="text-xs font-semibold text-slate-600 dark:text-slate-300">{{ __('منطقة بلا ترقيم') }}</div>@endif
                                                <div class="text-xs text-slate-500">@if ($t->open_seating && ! $t->seats){{ __('بلا حد للسعة') }}@else{!! __('السعة :n', ['n' => '<bdi dir="ltr">'.e($cap).'</bdi>']) !!}@endif @if ($t->shape) · {{ __($shapes[$t->shape] ?? '') }}@endif</div>
                                            </div>
                                            @if ($areaOrders)<span class="badge badge-warn shrink-0">{{ trans_choice('{1} طلب مفتوح|{2} طلبان مفتوحان|[3,10] :count طلبات مفتوحة|[11,*] :count طلبًا مفتوحًا', $areaOrders) }}</span>@elseif ($t->openOrder && ! $t->open_seating)<span class="badge badge-warn shrink-0">{{ __('مشغولة #:n', ['n' => $t->openOrder->number]) }}</span>@elseif (! $t->is_active)<span class="badge shrink-0">{{ __('موقوفة') }}</span>@endif
                                        </div>
                                        @if ($t->kind && $t->kind !== $sec->kind)<div class="mt-1.5"><span class="badge" title="{{ __('نوع الطاولة يختلف عن نوع القسم') }}">{{ __($kinds[$kind]) }}</span></div>@endif
                                        <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-slate-100 pt-2 text-sm dark:border-slate-800">
                                            <button type="button" class="text-slate-600 underline-offset-4 hover:underline dark:text-slate-300" onclick='openForm("dlg-table", {{ json_encode(['name' => $t->name, 'dining_section_id' => $t->dining_section_id, 'min_seats' => $t->min_seats, 'seats' => $t->seats ?: null, 'kind' => $t->kind, 'shape' => $t->shape, 'unit_type' => $t->unit_type, 'open_seating' => $t->open_seating ? '1' : '0', 'sort' => $t->sort, 'is_active' => $t->is_active ? '1' : '0']) }}, "{{ route('restaurant.tables.update', $t) }}")'>{{ __('تعديل') }}</button>
                                            @if ($t->is_active)
                                                <a href="{{ route('restaurant.tables.qr', ['branch' => $branch->id, 'table' => $t->id]) }}" target="_blank" class="font-semibold underline-offset-4 hover:underline">{{ __('رمز QR') }}</a>
                                            @endif
                                            <details class="relative ms-auto">
                                                <summary class="cursor-pointer list-none px-1 text-slate-500" aria-label="{{ __('المزيد') }}">⋯</summary>
                                                <div class="absolute end-0 z-10 mt-1 grid w-40 gap-1 rounded-xl border border-slate-200 bg-white p-1.5 text-sm shadow-lg dark:border-slate-700 dark:bg-slate-900">
                                                    @if ($t->is_active)
                                                        <a href="{{ $t->menuUrl() }}" target="_blank" class="rounded-lg px-2 py-1.5 hover:bg-slate-100 dark:hover:bg-slate-800">{{ __('القائمة') }}</a>
                                                        <form method="POST" action="{{ route('restaurant.tables.qr.renew', $t) }}" onsubmit="return confirm(@js(__('تجديد رمز «:name»؟ يتوقف الرمز المطبوع الحالي، وتطبع بطاقة جديدة.', ['name' => $t->name])))">@csrf<button class="w-full rounded-lg px-2 py-1.5 text-start hover:bg-slate-100 dark:hover:bg-slate-800">{{ __('تجديد الرمز') }}</button></form>
                                                    @endif
                                                    <form method="POST" action="{{ route('restaurant.tables.destroy', $t) }}" onsubmit="return confirm(@js(__('حذف «:name»؟', ['name' => $t->name])))">@csrf @method('DELETE')<button class="w-full rounded-lg px-2 py-1.5 text-start text-rose-600 hover:bg-slate-100 dark:hover:bg-slate-800">{{ __('حذف') }}</button></form>
                                                </div>
                                            </details>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </section>
                @empty
                    <div class="border-t border-slate-100 py-10 text-center text-slate-500 dark:border-slate-800">{{ __('لا أقسام في هذا الطابق. أضف قسمًا (الصالة، الجلسات الخارجية، العائلات، VIP…).') }}</div>
                @endforelse
            @endif
        </div>

        @php $qrMode = \App\Services\TableRequests::mode($branch); @endphp
        {{-- رمز QR الطاولة: الضيف يفتح القائمة من جواله، ويطلب أو يستدعي النادل أو يطلب الحساب --}}
        <form method="POST" action="{{ route('restaurant.tables.qr-mode') }}" class="card mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 !p-4">
            @csrf
            <div class="min-w-0 flex-1 basis-64">
                <div class="font-semibold">{{ __('رمز QR على الطاولة') }}</div>
                <p class="text-sm text-slate-500">{{ __('يمسح الضيف رمز طاولته فيفتح قائمة الطعام على جواله، ويطلب منها ويستدعي النادل أو يطلب الحساب. ويُضاف طلبه إلى طلب الطاولة في «الطاولات» بنقطة البيع وتطبيق النادل.') }}</p>
            </div>
            <label class="sr-only" for="qrMode">{{ __('ما يتيحه الرمز') }}</label>
            <select required id="qrMode" name="mode" class="input !w-auto" onchange="this.form.submit()">
                <option value="auto" @selected($qrMode === 'auto')>{{ __('الطلب يصل المطبخ مباشرة') }}</option>
                <option value="confirm" @selected($qrMode === 'confirm')>{{ __('الطلب ينتظر تأكيد الموظف') }}</option>
                <option value="menu" @selected($qrMode === 'menu')>{{ __('القائمة للعرض فقط') }}</option>
            </select>
        </form>
        {{-- قائمة الفرع بلا طاولة: رابط ثابت للسفري ووسائل التواصل وواجهة المحل، وطرق الطلب منها في صفحة المنيو الإلكتروني --}}
        <div class="card mt-4 flex flex-wrap items-center gap-x-4 gap-y-3 !p-4">
            <div class="min-w-0 flex-1 basis-72">
                <div class="font-semibold">{{ __('رابط قائمة الفرع') }}</div>
                <p class="text-sm text-slate-500">{{ __('قائمة بلا طاولة: ضعها في حسابات التواصل وخرائط Google، أو اطبع رمزها على الواجهة والكاونتر. يُفعَّل الطلب منها (محلي، استلام، من السيارة، توصيل) من صفحة «المنيو الإلكتروني».') }} <a href="{{ route('menu-settings.index', ['branch' => $branch->id]) }}" class="font-semibold underline">{{ __('المنيو الإلكتروني') }}</a></p>
                <div class="mt-2 flex max-w-xl items-center gap-2">
                    <label class="sr-only" for="bMenuUrl">{{ __('رابط قائمة الفرع') }}</label>
                    <input id="bMenuUrl" class="input min-w-0 flex-1 !py-1.5 text-sm" dir="ltr" readonly value="{{ $branch->menuUrl() }}" onfocus="this.select()">
                    <button type="button" class="btn btn-ghost shrink-0 !py-1.5" onclick="navigator.clipboard.writeText(document.getElementById('bMenuUrl').value).then(() => toast(@js(__('نُسخ الرابط')), 'success'))">{{ __('نسخ') }}</button>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ $branch->menuUrl() }}" target="_blank" rel="noopener" class="btn btn-ghost">{{ __('فتح القائمة') }}</a>
                <a href="{{ route('restaurant.tables.qr', ['branch' => $branch->id, 'menu' => 1]) }}" target="_blank" class="btn btn-ghost">{{ __('طباعة الرمز') }}</a>
                <form method="POST" action="{{ route('restaurant.tables.menu-qr.renew', ['branch' => $branch->id]) }}" onsubmit="return confirm(@js(__('تجديد رابط القائمة؟ يتوقف الرابط المنشور والرمز المطبوع الحاليان.')))">@csrf<button class="text-xs text-slate-500 underline-offset-4 hover:underline">{{ __('تجديد الرابط') }}</button></form>
            </div>
        </div>
        {{-- أنواع الطلب التي يقدّمها الفرع في نقطة البيع (TAS-3699): نوع واحد = يُختار تلقائيًا بلا شريط أنواع.
             وحقل العميل لكل نوع: ظاهر افتراضيًا، والتاجر يخفيه حيث لا يحتاجه --}}
        @unless ($branch->isCloud())
            @php $posSvc = \App\Services\RestaurantOrders::services($branch); $posOff = (array) ($branch->pos_customer_off ?? []); @endphp
            <form method="POST" action="{{ route('restaurant.tables.pos-services') }}" class="card mt-4 !p-4" id="posServices">
                @csrf
                <input type="hidden" name="branch_id" value="{{ $branch->id }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="font-semibold">{{ __('أنواع الطلب في نقطة البيع') }}</div>
                        <p class="text-sm text-slate-500">{{ __('ما يقدّمه الفرع فقط يظهر للكاشير. وإذا اخترت نوعًا واحدًا يُختار تلقائيًا ولا يظهر شريط الأنواع.') }}</p>
                    </div>
                    <button class="btn btn-primary shrink-0">{{ __('حفظ') }}</button>
                </div>
                <div class="mt-3 divide-y divide-slate-200 rounded-xl border border-slate-200 dark:divide-slate-700 dark:border-slate-700">
                    @foreach (\App\Models\RestaurantOrder::SERVICES as $key => $label)
                        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-3 py-2.5" data-pos-svc="{{ $key }}">
                            <label class="flex min-w-0 cursor-pointer items-center gap-2 text-sm font-semibold">
                                <input type="checkbox" name="services[]" value="{{ $key }}" class="rounded" @checked(in_array($key, $posSvc, true))> {{ \App\Models\RestaurantOrder::serviceName($key) }}
                            </label>
                            <label class="flex cursor-pointer items-center gap-2 text-sm text-slate-600 dark:text-slate-300" title="{{ __('بحث واختيار عميل أو إضافة عميل جديد في لوحة الطلب') }}">
                                <input type="checkbox" name="customer[]" value="{{ $key }}" class="rounded" @checked(! in_array($key, $posOff, true))> {{ __('حقل العميل') }}
                            </label>
                        </div>
                    @endforeach
                </div>
                <p class="mt-2 text-xs text-slate-500">{{ __('حين يُخفى حقل العميل في الاستلام أو التوصيل يكتب الكاشير جوال العميل فقط.') }}</p>
            </form>
            @if (in_array('dine_in', $posSvc, true))
                @include('restaurant.partials.seating', ['branch' => $branch, 'seating' => $seating])
            @endif
        @endunless
        {{-- وقت الدفع لكل نوع طلب: «قبل التحضير» = يُحفظ الطلب ولا يصل المطبخ حتى يُدفع --}}
        @php $payRules = \App\Models\RestaurantOrder::payRules($branch->establishment); @endphp
        <form method="POST" action="{{ route('restaurant.tables.pay-rules') }}" class="card mt-4 !p-4">
            @csrf
            <div class="font-semibold">{{ __('وقت الدفع حسب نوع الطلب') }}</div>
            <p class="text-sm text-slate-500">{{ __('«قبل التحضير»: يُحفظ الطلب على الطاولة أو باسم الزبون، ولا يصل المطبخ حتى يُدفع في نقطة البيع. «بعد التحضير»: يصل المطبخ فور إرساله ويُدفع لاحقًا.') }}</p>
            <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach (\App\Models\RestaurantOrder::SERVICES as $key => $label)
                    <div>
                        <label class="label" for="pay-{{ $key }}">{{ __($label) }}</label>
                        <select id="pay-{{ $key }}" name="{{ $key }}" class="input" onchange="this.form.requestSubmit()">
                            <option value="after" @selected($payRules[$key] === 'after')>{{ $key === 'dine_in' ? __('بعد الأكل') : (in_array($key, ['pickup', 'delivery'], true) ? __('عند الاستلام') : __('بعد التحضير')) }}</option>
                            <option value="before" @selected($payRules[$key] === 'before')>{{ __('قبل التحضير') }}</option>
                        </select>
                    </div>
                @endforeach
            </div>
        </form>

        {{-- تقديم الطلب المحلي، وبطاقة الطلب في محفظة الجوال بدل البيجر (TAS-3936) --}}
        <div class="card mt-4 grid gap-4 !p-4 lg:grid-cols-2">
            <form method="POST" action="{{ route('restaurant.tables.order-pager') }}" data-dine-in-pickup-setting>
                @csrf
                <label class="label" for="dine-in-pickup">{{ __('تقديم الطلب المحلي') }}</label>
                <select id="dine-in-pickup" name="dine_in_pickup" class="input" onchange="this.form.requestSubmit()">
                    <option value="0" @selected(! \App\Wallet\OrderPass::selfPickup($branch->establishment))>{{ __('يقدّمه الموظف إلى الطاولة') }}</option>
                    <option value="1" @selected(\App\Wallet\OrderPass::selfPickup($branch->establishment))>{{ __('يستلمه الزبون بنفسه من الكاونتر (خدمة ذاتية)') }}</option>
                </select>
                <p class="mt-1 text-sm text-slate-500">{{ __('في الخدمة الذاتية يجلس الزبون على الطاولة، وحين يجهز طلبه يُبلَّغ بأنه «جاهز للاستلام» بدل «يُقدَّم إليك».') }}</p>
            </form>
            @if (\App\Wallet\OrderPass::configured())
                <form method="POST" action="{{ route('restaurant.tables.order-pager') }}" data-order-pager-setting>
                    @csrf
                    <label class="flex items-start gap-3">
                        <input type="hidden" name="order_pager" value="0">
                        <input type="checkbox" name="order_pager" value="1" class="mt-1 rounded" @checked($branch->establishment->settings['order_pager'] ?? true) onchange="this.form.requestSubmit()">
                        <span>
                            <span class="block font-semibold">{{ __('تنبيه جاهزية الطلب في محفظة الجوال (بدل جهاز النداء)') }}</span>
                            <span class="block text-sm text-slate-500">{{ __('يُطبع رمز يمسحه الزبون في فاتورة الطلب الذي لم يُسلَّم، وفي الحساب، وفي قسيمة «رمز التنبيه» للطلب الذي يُدفع عند الاستلام، ويظهر زر في إيصال المنيو، فيضيف طلبه إلى Apple Wallet أو Google Wallet، ويصله إشعار على شاشة القفل حين يحوّله المطبخ إلى «جاهز».') }}</span>
                        </span>
                    </label>
                </form>
            @endif
        </div>

        <x-form-dialog id="dlg-floor" :label="__('طابق')" :action="route('restaurant.tables.floors.store')" :hint="__('مثل: الأرضي، الأول، السطح، الميزانين.')">
            <input type="hidden" name="branch_id" value="{{ $branch->id }}">
            <div><label class="label" for="fl-name">{{ __('اسم الطابق') }}</label><input id="fl-name" name="name" class="input" required maxlength="60" placeholder="{{ __('الطابق الأول') }}"></div>
            <div><label class="label" for="fl-en">{{ __('الاسم بالإنجليزية') }}</label><input id="fl-en" name="name_en" class="input" maxlength="60" dir="ltr" placeholder="First floor"></div>
            <div><label class="label" for="fl-sort">{{ __('الترتيب') }}</label><input id="fl-sort" name="sort" type="number" min="0" class="input" dir="ltr"></div>
            <div data-edit-only class="hidden"><label class="label" for="fl-active">{{ __('الحالة') }}</label><select id="fl-active" name="is_active" class="input"><option value="1">{{ __('مفعّل') }}</option><option value="0">{{ __('موقوف (لا تظهر طاولاته في نقطة البيع)') }}</option></select></div>
        </x-form-dialog>

        <x-form-dialog id="dlg-section" :label="__('قسم جلوس')" :action="route('restaurant.tables.sections.store')" :hint="__('مثل: الصالة، الجلسات الخارجية، العائلات، الخاص، VIP. طاولات القسم تأخذ نوعه، ويمكن تغيير نوع طاولة بعينها.')">
            <div><label class="label" for="sc-floor">{{ __('الطابق') }}</label><select id="sc-floor" name="dining_floor_id" class="input" required>@foreach ($floors as $f)<option value="{{ $f->id }}">{{ $f->label() }}</option>@endforeach</select></div>
            <div><label class="label" for="sc-kind">{{ __('النوع') }}</label><select id="sc-kind" name="kind" class="input" required>@foreach ($kinds as $k => $label)<option value="{{ $k }}">{{ __($label) }}</option>@endforeach</select></div>
            <div><label class="label" for="sc-name">{{ __('اسم القسم') }}</label><input id="sc-name" name="name" class="input" required maxlength="60" placeholder="{{ __('قسم العائلات') }}"></div>
            <div><label class="label" for="sc-en">{{ __('الاسم بالإنجليزية') }}</label><input id="sc-en" name="name_en" class="input" maxlength="60" dir="ltr" placeholder="Family section"></div>
            <div><label class="label" for="sc-sort">{{ __('الترتيب') }}</label><input id="sc-sort" name="sort" type="number" min="0" class="input" dir="ltr"></div>
            <div data-edit-only class="hidden"><label class="label" for="sc-active">{{ __('الحالة') }}</label><select id="sc-active" name="is_active" class="input"><option value="1">{{ __('مفعّل') }}</option><option value="0">{{ __('موقوف (لا تظهر طاولاته في نقطة البيع)') }}</option></select></div>
        </x-form-dialog>

        {{-- حقول السعة والنوع والشكل مشتركة بين الطاولة والإنشاء الجماعي --}}
        @php $capacity = fn ($p) => '
            <div><label class="label" for="'.$p.'-min">'.e(__('أقل عدد')).'</label><input id="'.$p.'-min" name="min_seats" type="number" min="1" max="100" class="input" dir="ltr"></div>
            <div><label class="label" for="'.$p.'-seats">'.e(__('أكثر عدد')).'</label><input id="'.$p.'-seats" name="seats" type="number" min="1" max="100" value="4" class="input" required dir="ltr"></div>
            <div><label class="label" for="'.$p.'-kind">'.e(__('النوع')).'</label><select id="'.$p.'-kind" name="kind" class="input"><option value="">'.e(__('نوع القسم')).'</option>'.collect($kinds)->map(fn ($l, $k) => '<option value="'.$k.'">'.e(__($l)).'</option>')->join('').'</select></div>
            '.(count($unitTypes) > 1 ? '<div><label class="label" for="'.$p.'-unit">'.e(__('طريقة الجلوس')).'</label><select id="'.$p.'-unit" name="unit_type" class="input">'.collect($unitTypes)->map(fn ($l, $k) => '<option value="'.$k.'">'.e($l).'</option>')->join('').'</select></div>' : '<input type="hidden" name="unit_type" value="'.e(array_key_first($unitTypes) ?: 'table').'">').'
            <div><label class="label" for="'.$p.'-shape">'.e(__('الشكل (اختياري)')).'</label><select id="'.$p.'-shape" name="shape" class="input"><option value="">—</option>'.collect($shapes)->map(fn ($l, $k) => '<option value="'.$k.'">'.e(__($l)).'</option>')->join('').'</select></div>'; @endphp

        <x-form-dialog id="dlg-table" :label="$unitLabel" :action="route('restaurant.tables.store')">
            <div><label class="label" for="t-name">{{ __('الاسم أو الرقم') }}</label><input id="t-name" name="name" class="input" required maxlength="50" placeholder="T1"></div>
            <div><label class="label" for="t-section">{{ __('القسم') }}</label><select id="t-section" name="dining_section_id" class="input" required>{!! $sectionOptions() !!}</select></div>
            {{-- المرقمة يختارها الكاشير من المخطط وتُشغل بطلب واحد، والمنطقة بلا ترقيم تأخذ طلبات كثيرة بوصف مكان كل طلب (TAS-3937) --}}
            <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm sm:col-span-2 dark:border-slate-700"><input type="checkbox" name="open_seating" value="1" class="mt-0.5" id="t-open">
                <span><b>{{ __('منطقة جلوس بلا ترقيم') }}</b><span class="block text-xs text-slate-500">{{ __('مثل «الجلسات الخارجية»: يُفتح عليها أكثر من طلب معًا، ولكل طلب وصف مكانه (اسم الزبون، «قرب النافذة»، رقم بطاقة الطلب). ولها رمز QR واحد، والزبون يكتب مكانه عند الطلب. والسعة اختيارية.') }}</span></span></label>
            {!! $capacity('t') !!}
            <div data-edit-only class="hidden"><label class="label" for="t-sort">{{ __('الترتيب') }}</label><input id="t-sort" name="sort" type="number" min="0" class="input" dir="ltr"></div>
            <div data-edit-only class="hidden"><label class="label" for="t-active">{{ __('الحالة') }}</label><select id="t-active" name="is_active" class="input"><option value="1">{{ __('متاحة') }}</option><option value="0">{{ __('موقوفة (لا تظهر في نقطة البيع)') }}</option></select></div>
        </x-form-dialog>

        <x-form-dialog id="dlg-bulk" :label="__('طاولات')" :title="__('إنشاء طاولات دفعة واحدة')" :submit="__('إنشاء')" :action="route('restaurant.tables.bulk')" :hint="__('مثل: البادئة T من 11 إلى 20 = T11 إلى T20. الاسم الموجود في الفرع يُتخطى.')">
            <div class="sm:col-span-2"><label class="label" for="b-section">{{ __('القسم') }}</label><select id="b-section" name="dining_section_id" class="input" required>{!! $sectionOptions() !!}</select></div>
            <div class="grid grid-cols-3 gap-3 sm:col-span-2">
                <div><label class="label" for="b-prefix">{{ __('البادئة') }}</label><input id="b-prefix" name="prefix" class="input" maxlength="40" placeholder="T"></div>
                <div><label class="label" for="b-from">{{ __('من رقم') }}</label><input id="b-from" name="from" type="number" min="0" max="9999" class="input" required dir="ltr"></div>
                <div><label class="label" for="b-to">{{ __('إلى رقم') }}</label><input id="b-to" name="to" type="number" min="0" max="9999" class="input" required dir="ltr"></div>
            </div>
            <p id="b-preview" class="text-sm text-slate-500 sm:col-span-2" aria-live="polite"></p>
            {!! $capacity('b') !!}
        </x-form-dialog>
        <script>
            // الترتيب والحالة للتعديل فقط
            document.querySelectorAll('#dlg-table, #dlg-floor, #dlg-section').forEach(dlg => new MutationObserver(() => {
                if (!dlg.open) return;
                const edit = dlg.querySelector('input[name=_method]').value !== 'POST';
                dlg.querySelectorAll('[data-edit-only]').forEach(el => el.classList.toggle('hidden', !edit));
            }).observe(dlg, {attributes: true, attributeFilter: ['open']}));
            // المنطقة بلا ترقيم: السعة اختيارية، ولا أقل عدد ولا شكل
            (() => {
                const f = document.querySelector('#dlg-table form'), cb = f.open_seating;
                const sync = () => {
                    f.seats.required = !cb.checked; f.seats.placeholder = cb.checked ? __('بلا حد') : '';
                    [f.min_seats, f.shape].forEach(el => el.closest('div').classList.toggle('hidden', cb.checked));
                };
                cb.addEventListener('change', sync);
                new MutationObserver(() => document.getElementById('dlg-table').open && sync()).observe(document.getElementById('dlg-table'), {attributes: true, attributeFilter: ['open']});
            })();
            // معاينة أسماء الإنشاء الجماعي: «T11، T12 … T20 (10 طاولات)»
            (() => {
                const f = document.querySelector('#dlg-bulk form'), out = document.getElementById('b-preview');
                const paint = () => {
                    const p = f.prefix.value.trim(), a = +f.from.value, b = +f.to.value, glue = !p || /[A-Za-z0-9#\-_.]$/.test(p) ? '' : ' ';
                    if (f.from.value === '' || f.to.value === '' || b < a) { out.textContent = ''; return; }
                    const n = b - a + 1, name = x => p + glue + x;
                    // الأسماء بعزل اتجاه (لاتينية داخل نص عربي)، ثم العدد
                    const names = n > 3 ? [name(a), name(a + 1), '…', name(b)] : Array.from({length: n}, (_, i) => name(a + i));
                    out.innerHTML = names.map(x => x === '…' ? x : `<bdi class="font-semibold">${x.replace(/[&<>"]/g, '')}</bdi>`).join(n > 3 ? ' ' : '، ')
                        + ' — ' + (n === 1 ? __('طاولة واحدة') : n === 2 ? __('طاولتان') : (n <= 10 ? __(':n طاولات') : __(':n طاولة')).replace(':n', n));
                };
                f.addEventListener('input', paint);
                new MutationObserver(paint).observe(document.getElementById('dlg-bulk'), {attributes: true, attributeFilter: ['open']});
            })();
        </script>
    @endif
</x-layouts.app>
