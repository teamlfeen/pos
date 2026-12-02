@php $branch = $branches->firstWhere('id', $branchId); @endphp
<x-layouts.app :title="__('الطاولات')">
    <x-slot:subtitle>{{ __('طاولات صالة كل فرع. تظهر في نقطة البيع ليُفتح عليها الطلب ويُرسل إلى المطبخ، والطاولة المشغولة عليها رقم طلبها.') }}</x-slot:subtitle>
    <x-slot:actions>
        @if ($branches->count() > 1)
            <form method="GET" class="flex items-center gap-2">
                <label class="sr-only" for="tBranch">{{ __('الفرع') }}</label>
                <select id="tBranch" name="branch" class="input !py-1.5" onchange="this.form.submit()">
                    @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($b->id === $branchId)>{{ $b->name }}</option>@endforeach
                </select>
            </form>
        @endif
        @if ($branch && $branch->diningTables->where('is_active', true)->isNotEmpty())<a href="{{ route('restaurant.tables.qr', ['branch' => $branch->id]) }}" target="_blank" class="btn btn-ghost">{{ __('طباعة رموز QR') }}</a>@endif
        @if ($branch)<button type="button" class="btn btn-primary" onclick="openForm('dlg-table')">+ {{ __('طاولة') }}</button>@endif
    </x-slot:actions>

    @if (! $branch)
        <div class="card text-center text-slate-500">{{ __('لا يوجد فرع متاح لك.') }}</div>
    @else
        @if ($branch->activity?->mode !== 'restaurant')
            <div class="mb-4 rounded-xl border border-slate-300 p-3 text-sm dark:border-slate-700">{{ __('نشاط هذا الفرع ليس من فئة «المطاعم والمقاهي»، فلا تظهر الطاولات في نقطة البيع. غيّر نشاط الفرع من صفحة الفروع.') }} <a href="{{ route('branches.index') }}" class="font-semibold underline">{{ __('الفروع') }}</a></div>
        @endif
        @php $tables = $branch->diningTables; $qrMode = \App\Services\TableRequests::mode($branch); @endphp
        {{-- رمز QR الطاولة: الضيف يفتح القائمة من جواله، ويطلب أو يستدعي النادل أو يطلب الحساب --}}
        <form method="POST" action="{{ route('restaurant.tables.qr-mode') }}" class="card mb-4 flex flex-wrap items-center gap-x-4 gap-y-2 !p-4">
            @csrf
            <div class="min-w-0 flex-1">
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
        <div class="card mb-4 flex flex-wrap items-center gap-x-4 gap-y-3 !p-4">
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
        {{-- وقت الدفع لكل نوع طلب: «قبل التحضير» = يُحفظ الطلب ولا يصل المطبخ حتى يُدفع --}}
        @php $payRules = \App\Models\RestaurantOrder::payRules($branch->establishment); @endphp
        <form method="POST" action="{{ route('restaurant.tables.pay-rules') }}" class="card mb-4 !p-4">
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
        @if ($tables->isEmpty())
            <div class="card py-12 text-center text-slate-500">{{ __('لا توجد طاولات في هذا الفرع بعد. أضف طاولة، أو مجموعة مرقّمة دفعة واحدة.') }}</div>
        @else
            @foreach ($tables->groupBy(fn ($t) => $t->area ?: __('بدون منطقة')) as $area => $group)
                <h2 class="mb-2 mt-5 text-sm font-semibold text-slate-500 first:mt-0">{{ $area }} <span class="badge tabular-nums">{{ $group->count() }}</span></h2>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5 2xl:grid-cols-6">
                    @foreach ($group as $t)
                        <div @class(['card !p-4', 'opacity-60' => ! $t->is_active])>
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0"><div class="truncate font-bold">{{ $t->name }}</div><div class="text-xs text-slate-500">{{ __(':n مقاعد', ['n' => $t->seats]) }}</div></div>
                                @if ($t->openOrder)<span class="badge badge-warn shrink-0">{{ __('مشغولة #:n', ['n' => $t->openOrder->number]) }}</span>@elseif (! $t->is_active)<span class="badge shrink-0">{{ __('موقوفة') }}</span>@else<span class="badge shrink-0">{{ __('متاحة') }}</span>@endif
                            </div>
                            <div class="mt-3 flex items-center gap-3 text-sm">
                                <button type="button" class="text-slate-600 underline-offset-4 hover:underline dark:text-slate-300" onclick='openForm("dlg-table", {{ json_encode(['name' => $t->name, 'area' => $t->area, 'seats' => $t->seats, 'sort' => $t->sort, 'is_active' => $t->is_active ? '1' : '0']) }}, "{{ route('restaurant.tables.update', $t) }}")'>{{ __('تعديل') }}</button>
                                <form method="POST" action="{{ route('restaurant.tables.destroy', $t) }}" onsubmit="return confirm(@js(__('حذف «:name»؟', ['name' => $t->name])))">@csrf @method('DELETE')<button class="text-rose-600 underline-offset-4 hover:underline">{{ __('حذف') }}</button></form>
                            </div>
                            @if ($t->is_active)
                                <div class="mt-2 flex items-center gap-3 border-t border-slate-100 pt-2 text-sm dark:border-slate-800">
                                    <a href="{{ route('restaurant.tables.qr', ['branch' => $branch->id, 'table' => $t->id]) }}" target="_blank" class="font-semibold underline-offset-4 hover:underline">{{ __('رمز QR') }}</a>
                                    <a href="{{ $t->menuUrl() }}" target="_blank" class="text-slate-600 underline-offset-4 hover:underline dark:text-slate-300">{{ __('القائمة') }}</a>
                                    <form method="POST" action="{{ route('restaurant.tables.qr.renew', $t) }}" class="ms-auto" onsubmit="return confirm(@js(__('تجديد رمز «:name»؟ يتوقف الرمز المطبوع الحالي، وتطبع بطاقة جديدة.', ['name' => $t->name])))">@csrf<button class="text-xs text-slate-500 underline-offset-4 hover:underline" title="{{ __('إذا انتشر الرابط أو تلفت البطاقة') }}">{{ __('تجديد') }}</button></form>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endforeach
        @endif

        <x-form-dialog id="dlg-table" :label="__('طاولة')" :action="route('restaurant.tables.store')" :hint="__('لإضافة مجموعة: اكتب الاسم «طاولة» والعدد 10، فتُضاف «طاولة 1» إلى «طاولة 10» (أو تكمل بعد آخر رقم موجود).')">
            <input type="hidden" name="branch_id" value="{{ $branch->id }}">
            <div><label class="label" for="t-name">{{ __('اسم الطاولة') }}</label><input id="t-name" name="name" class="input" required maxlength="50" placeholder="{{ __('طاولة 1') }}"></div>
            <div><label class="label" for="t-area">{{ __('المنطقة (اختياري)') }}</label><input id="t-area" name="area" class="input" maxlength="60" list="t-areas" placeholder="{{ __('الصالة، الجلسات الخارجية، العائلات…') }}">
                <datalist id="t-areas">@foreach ($tables->pluck('area')->filter()->unique() as $a)<option value="{{ $a }}"></option>@endforeach</datalist></div>
            <div><label class="label" for="t-seats">{{ __('عدد المقاعد') }}</label><input id="t-seats" name="seats" type="number" min="1" max="100" value="4" class="input" required dir="ltr"></div>
            <div data-new-only><label class="label" for="t-count">{{ __('العدد') }}</label><input id="t-count" name="count" type="number" min="1" max="100" value="1" class="input" dir="ltr"><p class="mt-1 text-xs text-slate-500">{{ __('أكثر من 1 = مجموعة مرقّمة بالاسم أعلاه.') }}</p></div>
            <div data-edit-only class="hidden"><label class="label" for="t-sort">{{ __('الترتيب') }}</label><input id="t-sort" name="sort" type="number" min="0" class="input" dir="ltr"></div>
            <div data-edit-only class="hidden"><label class="label" for="t-active">{{ __('الحالة') }}</label><select id="t-active" name="is_active" class="input"><option value="1">{{ __('متاحة') }}</option><option value="0">{{ __('موقوفة (لا تظهر في نقطة البيع)') }}</option></select></div>
        </x-form-dialog>
        <script>
            // الحقول حسب الحالة: «العدد» للإضافة فقط، والترتيب والحالة للتعديل فقط
            const tDlg = document.getElementById('dlg-table');
            new MutationObserver(() => {
                if (!tDlg.open) return;
                const edit = tDlg.querySelector('input[name=_method]').value !== 'POST';
                tDlg.querySelectorAll('[data-new-only]').forEach(el => el.classList.toggle('hidden', edit));
                tDlg.querySelectorAll('[data-edit-only]').forEach(el => el.classList.toggle('hidden', !edit));
                if (edit) tDlg.querySelector('[name=count]').value = 1;
            }).observe(tDlg, {attributes: true, attributeFilter: ['open']});
        </script>
    @endif
</x-layouts.app>
