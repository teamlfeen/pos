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
        @if ($branch)<button type="button" class="btn btn-primary" onclick="openForm('dlg-table')">+ {{ __('طاولة') }}</button>@endif
    </x-slot:actions>

    @if (! $branch)
        <div class="card text-center text-slate-500">{{ __('لا يوجد فرع متاح لك.') }}</div>
    @else
        @if ($branch->activity?->mode !== 'restaurant')
            <div class="mb-4 rounded-xl border border-slate-300 p-3 text-sm dark:border-slate-700">{{ __('نشاط هذا الفرع ليس «مطاعم»، فلا تظهر الطاولات في نقطة البيع. غيّر نشاط الفرع من «المنشأة والفروع».') }} <a href="{{ route('structure') }}" class="font-semibold underline">{{ __('المنشأة والفروع') }}</a></div>
        @endif
        @php $tables = $branch->diningTables; @endphp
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
                        </div>
                    @endforeach
                </div>
            @endforeach
        @endif

        <x-form-dialog id="dlg-table" :label="__('طاولة')" :action="route('restaurant.tables.store')" :hint="__('لإضافة مجموعة: اكتب الاسم «طاولة» والعدد 10، فتُضاف «طاولة 1» إلى «طاولة 10» (أو تكمل بعد آخر رقم موجود).')">
            <input type="hidden" name="branch_id" value="{{ $branch->id }}">
            <div><label class="label" for="t-name">{{ __('اسم الطاولة') }} <span class="text-rose-500">*</span></label><input id="t-name" name="name" class="input" required maxlength="50" placeholder="{{ __('طاولة 1') }}"></div>
            <div><label class="label" for="t-area">{{ __('المنطقة (اختياري)') }}</label><input id="t-area" name="area" class="input" maxlength="60" list="t-areas" placeholder="{{ __('الصالة، الجلسات الخارجية، العائلات…') }}">
                <datalist id="t-areas">@foreach ($tables->pluck('area')->filter()->unique() as $a)<option value="{{ $a }}"></option>@endforeach</datalist></div>
            <div><label class="label" for="t-seats">{{ __('عدد المقاعد') }} <span class="text-rose-500">*</span></label><input id="t-seats" name="seats" type="number" min="1" max="100" value="4" class="input" required dir="ltr"></div>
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
