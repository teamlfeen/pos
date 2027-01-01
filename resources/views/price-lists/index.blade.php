@php
    $f = fn ($v) => number_format((float) $v, 2);
    $states = ['active' => ['سارية', 'badge-good'], 'scheduled' => ['مجدولة', 'badge-warn'], 'expired' => ['منتهية', ''], 'paused' => ['موقوفة', 'badge-bad']];
    $pct = fn ($v) => rtrim(rtrim(number_format(abs((float) $v), 3), '0'), '.');
@endphp
<x-layouts.app :title="__('قوائم الأسعار والمجموعات')">
    <x-slot:actions>
        @if ($tab === 'groups')
            <button type="button" class="btn btn-primary" onclick="openForm('dlg-group')">+ {{ __('مجموعة عملاء') }}</button>
        @else
            <button type="button" class="btn btn-primary" onclick="openForm('dlg-list', {is_active: 1, rounding: '0.01'})">+ {{ __('قائمة أسعار') }}</button>
        @endif
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat :label="__('قوائم سارية')" :value="$lists->filter(fn ($l) => $l->state() === 'active')->count()" tone="good" :hint="__('من :n قائمة', ['n' => $lists->count()])" />
        <x-stat :label="__('عملاء بأسعار خاصة')" :value="$linked" :hint="__(':n مجموعة عملاء', ['n' => $groups->count()])" />
        <x-stat :label="__('مبيعات بالقوائم (90 يومًا)')" :value="$usage->sum('sales')" money :hint="__(':n فاتورة', ['n' => $usage->sum('invoices')])" />
        <x-stat :label="__('فرق السعر عن التجزئة')" :value="$usage->sum('saving')" money :hint="__('ما وفّره عملاء القوائم')" />
    </div>

    <div class="mb-4 flex w-fit flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800">
        <a href="{{ route('price-lists.index') }}" @class(['rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $tab === 'lists', 'text-slate-500' => $tab !== 'lists'])>{{ __('قوائم الأسعار') }} <span class="text-xs tabular-nums text-slate-400">{{ $lists->count() }}</span></a>
        <a href="{{ route('price-lists.index', ['tab' => 'groups']) }}" @class(['rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $tab === 'groups', 'text-slate-500' => $tab !== 'groups'])>{{ __('مجموعات العملاء') }} <span class="text-xs tabular-nums text-slate-400">{{ $groups->count() }}</span></a>
    </div>

    @if ($tab === 'lists')
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($lists as $l)
                @php
                    [$label, $cls] = $states[$l->state()]; $label = __($label);
                    $u = $usage[$l->id] ?? null;
                    $values = ['name' => $l->name, 'code' => $l->code, 'adjust_pct' => $l->adjust_pct ?: null, 'rounding' => $l->rounding ? (string) (float) $l->rounding : '0.01',
                        'with_promotions' => $l->with_promotions, 'branch_ids[]' => array_map('strval', $l->branch_ids ?? $branches->pluck('id')->all()),
                        'starts_on' => $l->starts_on?->toDateString(), 'ends_on' => $l->ends_on?->toDateString(), 'is_active' => $l->is_active, 'notes' => $l->notes];
                @endphp
                <div class="card flex flex-col">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <a href="{{ route('price-lists.show', $l) }}" class="font-bold hover:underline">{{ $l->name }}</a>@if ($l->code) <span class="text-xs text-slate-400" dir="ltr">{{ $l->code }}</span>@endif
                            <div class="mt-0.5 text-sm text-slate-600 dark:text-slate-300">{{ $l->summary() }}</div>
                        </div>
                        <span class="badge {{ $cls }} shrink-0">{{ $label }}</span>
                    </div>
                    <dl class="mt-3 space-y-1 text-xs text-slate-500">
                        <div class="flex gap-2"><dt class="w-16 shrink-0">{{ __('العملاء') }}</dt><dd class="text-slate-700 dark:text-slate-300">{{ __(':n مباشر', ['n' => $l->parties_count]) }} · {{ __(':n مجموعة', ['n' => $l->groups_count]) }}</dd></div>
                        <div class="flex gap-2"><dt class="w-16 shrink-0">{{ __('الفترة') }}</dt><dd class="tabular-nums">{{ $l->starts_on?->toDateString() ?? __('من الآن') }} ← {{ $l->ends_on?->toDateString() ?? __('مفتوحة') }}</dd></div>
                        <div class="flex gap-2"><dt class="w-16 shrink-0">{{ __('الفروع') }}</dt><dd>{{ $l->branch_ids ? $branches->whereIn('id', $l->branch_ids)->pluck('name')->join(__('، ')) : __('كل الفروع') }}</dd></div>
                        <div class="flex gap-2"><dt class="w-16 shrink-0">{{ __('العروض') }}</dt><dd>{{ $l->with_promotions ? __('تجتمع مع العروض الترويجية') : __('بدون العروض الترويجية') }}</dd></div>
                    </dl>
                    <div class="mt-4 flex items-center justify-between gap-2 border-t border-slate-100 pt-3 text-xs dark:border-slate-800">
                        <span class="tabular-nums text-slate-500">{{ $u ? __(':n فاتورة', ['n' => $u->invoices]).' · '.$f($u->sales) : __('لم تُستخدم بعد') }}</span>
                        <span class="flex gap-1">
                            <a href="{{ route('price-lists.show', $l) }}" class="btn btn-ghost !px-3 !py-1 text-xs">{{ __('الأسعار') }}</a>
                            <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" onclick="openForm('dlg-list', {{ json_encode($values, JSON_UNESCAPED_UNICODE) }}, '{{ route('price-lists.update', $l) }}')">{{ __('تعديل') }}</button>
                            <form method="POST" action="{{ route('price-lists.toggle', $l) }}">@csrf<button class="btn btn-ghost !px-3 !py-1 text-xs">{{ $l->is_active ? __('إيقاف') : __('تفعيل') }}</button></form>
                        </span>
                    </div>
                </div>
            @empty
                <div class="card col-span-full py-10 text-center text-slate-500">
                    <div class="font-semibold text-slate-700 dark:text-slate-200">{{ __('لا توجد قوائم أسعار بعد') }}</div>
                    <p class="mt-1 text-sm">{{ \App\Platform\PosControls::words(__('أنشئ قائمة «جملة» أو «شركات» بنسبة خصم عامة أو أسعار خاصة لكل صنف وشرائح كمية، واربطها بعميل أو مجموعة — تنطبق تلقائيًا في نقطة البيع وعروض الأسعار والتطبيق.'), __('أنشئ قائمة «جملة» أو «شركات» بنسبة خصم عامة أو أسعار خاصة لكل صنف وشرائح كمية، واربطها بعميل أو مجموعة، فتنطبق تلقائيًا في عروض الأسعار والتطبيق.')) }}</p>
                </div>
            @endforelse
        </div>
    @else
        <div class="card overflow-x-auto !p-0">
            <table class="table">
                <thead><tr><th>{{ __('المجموعة') }}</th><th>{{ __('قائمة الأسعار') }}</th><th class="text-end">{{ __('العملاء') }}</th><th>{{ __('ملاحظات') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($groups as $g)
                        <tr>
                            <td class="font-medium">{{ $g->name }}</td>
                            <td>{{ $g->priceList?->name ?? __('أسعار التجزئة') }}</td>
                            <td class="text-end tabular-nums"><a href="{{ route('customers', ['group' => $g->id]) }}" class="hover:underline">{{ $g->parties_count }}</a></td>
                            <td class="text-sm text-slate-500">{{ $g->notes ?? '—' }}</td>
                            <td class="whitespace-nowrap text-end">
                                <button type="button" class="act" title="{{ __('تعديل') }}" aria-label="{{ __('تعديل') }}" onclick='openForm("dlg-group", {{ json_encode($g->only(['name', 'price_list_id', 'notes']), JSON_UNESCAPED_UNICODE) }}, "{{ route('customer-groups.update', $g) }}")'><x-icon name="edit" class="size-4" /></button>
                                <form method="POST" action="{{ route('customer-groups.destroy', $g) }}" class="inline" onsubmit="return confirm(@js(__('حذف المجموعة؟ العملاء يبقون بدون مجموعة.')))">@csrf @method('DELETE')<button class="act act-danger" title="{{ __('حذف') }}" aria-label="{{ __('حذف') }}"><x-icon name="trash" class="size-4" /></button></form>
                            </td>
                        </tr>
                    @empty
                        <x-empty-row cols="5">{{ __('لا توجد مجموعات. مثال: «تجار الجملة» بقائمة الجملة، و«شركات» بقائمة الشركات — وحدد مجموعة العميل من نافذة العميل.') }}</x-empty-row>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    <x-form-dialog id="dlg-list" :label="__('قائمة أسعار')" :action="route('price-lists.store')" wide :tabs="true">
        <div class="fd-sec">{{ __('البيانات') }}</div>
        <div><label class="label">{{ __('اسم القائمة') }}</label><input name="name" class="input" required maxlength="120" placeholder="{{ __('مثال: الجملة، الشركات، VIP') }}"></div>
        <div><label class="label">{{ __('الرمز (اختياري)') }}</label><input name="code" class="input" dir="ltr" maxlength="20" placeholder="WHOLESALE"></div>
        <div><label class="label">{{ __('تبدأ') }}</label><input name="starts_on" type="date" class="input" dir="ltr"></div>
        <div><label class="label">{{ __('تنتهي') }}</label><input name="ends_on" type="date" class="input" dir="ltr"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('الفروع') }}</label><div class="flex flex-wrap gap-2">@foreach ($branches as $b)<label class="flex items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1 text-sm dark:border-slate-700"><input type="checkbox" name="branch_ids[]" value="{{ $b->id }}" checked> {{ $b->name }}</label>@endforeach</div></div>
        <div class="sm:col-span-2"><label class="label">{{ __('ملاحظات') }}</label><input name="notes" class="input" maxlength="500"></div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" checked> {{ __('مفعّلة') }}</label>
        <div class="fd-sec">{{ __('التسعير') }}</div>
        <div><label class="label">{{ __('النسبة على سعر التجزئة لبقية الأصناف') }}</label><input name="adjust_pct" type="number" step="0.001" min="-100" max="1000" class="input" dir="ltr" placeholder="{{ __('−10 = خصم 10%، فارغ = بدون') }}"></div>
        <div><label class="label">{{ __('تقريب السعر الناتج من النسبة') }}</label><select name="rounding" class="input">@foreach (['0.01' => 'بدون (هللة)', '0.05' => '0.05', '0.1' => '0.10', '0.25' => '0.25', '0.5' => '0.50', '1' => 'ريال كامل', '5' => '5 ريال'] as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select></div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="with_promotions" value="1"> {{ __('تجتمع مع العروض الترويجية') }}</label>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ \App\Platform\PosControls::words(__('الأولوية: السعر الخاص للصنف (أو للصنف الأب لكل متغيراته) ← سعر الوحدة الأساسية × عدد الوحدات ← نسبة التصنيف ← النسبة العامة. السعر المعدّل يدويًا في الصندوق يبقى كما هو.'), __('الأولوية: السعر الخاص للصنف (أو للصنف الأب لكل متغيراته) ← سعر الوحدة الأساسية × عدد الوحدات ← نسبة التصنيف ← النسبة العامة.')) }}</p>
    </x-form-dialog>

    <x-form-dialog id="dlg-group" :label="__('مجموعة عملاء')" :action="route('customer-groups.store')">
        <div class="sm:col-span-2"><label class="label">{{ __('اسم المجموعة') }}</label><input name="name" class="input" required maxlength="120" placeholder="{{ __('مثال: تجار الجملة') }}"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('قائمة الأسعار') }}</label><select name="price_list_id" class="input"><option value="">{{ __('أسعار التجزئة') }}</option>@foreach ($lists as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select></div>
        <div class="sm:col-span-2"><label class="label">{{ __('ملاحظات') }}</label><input name="notes" class="input" maxlength="500"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('العميل يأخذ قائمة مجموعته، إلا إذا حددت له قائمة خاصة في نافذة العميل.') }}</p>
    </x-form-dialog>
    @if ($errors->any())<script>addEventListener('DOMContentLoaded', () => document.getElementById(@js($tab === 'groups' ? 'dlg-group' : 'dlg-list')).showModal())</script>@endif
</x-layouts.app>
