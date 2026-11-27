@php
    $f = fn ($v) => number_format((float) $v, 2);
    $states = ['active' => ['سارية', 'badge-good'], 'scheduled' => ['مجدولة', 'badge-warn'], 'expired' => ['منتهية', ''], 'paused' => ['موقوفة', 'badge-bad']];
    $pct = fn ($v) => rtrim(rtrim(number_format(abs((float) $v), 3), '0'), '.');
@endphp
<x-layouts.app title="قوائم الأسعار والمجموعات">
    <x-slot:actions>
        @if ($tab === 'groups')
            <button type="button" class="btn btn-primary" onclick="openForm('dlg-group')">+ مجموعة عملاء</button>
        @else
            <button type="button" class="btn btn-primary" onclick="openForm('dlg-list', {is_active: 1, rounding: '0.01'})">+ قائمة أسعار</button>
        @endif
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat label="قوائم سارية" :value="$lists->filter(fn ($l) => $l->state() === 'active')->count()" tone="good" :hint="'من '.$lists->count().' قائمة'" />
        <x-stat label="عملاء بأسعار خاصة" :value="$linked" :hint="$groups->count().' مجموعة عملاء'" />
        <x-stat label="مبيعات بالقوائم (90 يومًا)" :value="$usage->sum('sales')" money :hint="$usage->sum('invoices').' فاتورة'" />
        <x-stat label="فرق السعر عن التجزئة" :value="$usage->sum('saving')" money hint="ما وفّره عملاء القوائم" />
    </div>

    <div class="mb-4 flex w-fit flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800">
        <a href="{{ route('price-lists.index') }}" @class(['rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $tab === 'lists', 'text-slate-500' => $tab !== 'lists'])>قوائم الأسعار <span class="text-xs tabular-nums text-slate-400">{{ $lists->count() }}</span></a>
        <a href="{{ route('price-lists.index', ['tab' => 'groups']) }}" @class(['rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $tab === 'groups', 'text-slate-500' => $tab !== 'groups'])>مجموعات العملاء <span class="text-xs tabular-nums text-slate-400">{{ $groups->count() }}</span></a>
    </div>

    @if ($tab === 'lists')
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($lists as $l)
                @php
                    [$label, $cls] = $states[$l->state()];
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
                        <div class="flex gap-2"><dt class="w-16 shrink-0">العملاء</dt><dd class="text-slate-700 dark:text-slate-300">{{ $l->parties_count }} مباشر · {{ $l->groups_count }} مجموعة</dd></div>
                        <div class="flex gap-2"><dt class="w-16 shrink-0">الفترة</dt><dd class="tabular-nums">{{ $l->starts_on?->toDateString() ?? 'من الآن' }} ← {{ $l->ends_on?->toDateString() ?? 'مفتوحة' }}</dd></div>
                        <div class="flex gap-2"><dt class="w-16 shrink-0">الفروع</dt><dd>{{ $l->branch_ids ? $branches->whereIn('id', $l->branch_ids)->pluck('name')->join('، ') : 'كل الفروع' }}</dd></div>
                        <div class="flex gap-2"><dt class="w-16 shrink-0">العروض</dt><dd>{{ $l->with_promotions ? 'تجتمع مع العروض الترويجية' : 'بدون العروض الترويجية' }}</dd></div>
                    </dl>
                    <div class="mt-4 flex items-center justify-between gap-2 border-t border-slate-100 pt-3 text-xs dark:border-slate-800">
                        <span class="tabular-nums text-slate-500">{{ $u ? $u->invoices.' فاتورة · '.$f($u->sales) : 'لم تُستخدم بعد' }}</span>
                        <span class="flex gap-1">
                            <a href="{{ route('price-lists.show', $l) }}" class="btn btn-ghost !px-3 !py-1 text-xs">الأسعار</a>
                            <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" onclick="openForm('dlg-list', {{ json_encode($values, JSON_UNESCAPED_UNICODE) }}, '{{ route('price-lists.update', $l) }}')">تعديل</button>
                            <form method="POST" action="{{ route('price-lists.toggle', $l) }}">@csrf<button class="btn btn-ghost !px-3 !py-1 text-xs">{{ $l->is_active ? 'إيقاف' : 'تفعيل' }}</button></form>
                        </span>
                    </div>
                </div>
            @empty
                <div class="card col-span-full py-10 text-center text-slate-500">
                    <div class="font-semibold text-slate-700 dark:text-slate-200">لا توجد قوائم أسعار بعد</div>
                    <p class="mt-1 text-sm">أنشئ قائمة «جملة» أو «شركات» بنسبة خصم عامة أو أسعار خاصة لكل صنف وشرائح كمية، واربطها بعميل أو مجموعة — تنطبق تلقائيًا في نقطة البيع وعروض الأسعار والتطبيق.</p>
                </div>
            @endforelse
        </div>
    @else
        <div class="card overflow-x-auto !p-0">
            <table class="table">
                <thead><tr><th>المجموعة</th><th>قائمة الأسعار</th><th class="text-end">العملاء</th><th>ملاحظات</th><th></th></tr></thead>
                <tbody>
                    @forelse ($groups as $g)
                        <tr>
                            <td class="font-medium">{{ $g->name }}</td>
                            <td>{{ $g->priceList?->name ?? 'أسعار التجزئة' }}</td>
                            <td class="text-end tabular-nums"><a href="{{ route('customers', ['group' => $g->id]) }}" class="hover:underline">{{ $g->parties_count }}</a></td>
                            <td class="text-sm text-slate-500">{{ $g->notes ?? '—' }}</td>
                            <td class="whitespace-nowrap text-end">
                                <button type="button" class="text-sm text-slate-500 hover:text-brand-600" onclick='openForm("dlg-group", {{ json_encode($g->only(['name', 'price_list_id', 'notes']), JSON_UNESCAPED_UNICODE) }}, "{{ route('customer-groups.update', $g) }}")'>تعديل</button>
                                <form method="POST" action="{{ route('customer-groups.destroy', $g) }}" class="inline" onsubmit="return confirm('حذف المجموعة؟ العملاء يبقون بدون مجموعة.')">@csrf @method('DELETE')<button class="ms-2 text-sm text-rose-600 hover:underline">حذف</button></form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-10 text-center text-slate-500">لا توجد مجموعات. مثال: «تجار الجملة» بقائمة الجملة، و«شركات» بقائمة الشركات — وحدد مجموعة العميل من نافذة العميل.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    <x-form-dialog id="dlg-list" label="قائمة أسعار" :action="route('price-lists.store')" wide>
        <div><label class="label">اسم القائمة</label><input name="name" class="input" required maxlength="120" placeholder="مثال: الجملة، الشركات، VIP"></div>
        <div><label class="label">الرمز (اختياري)</label><input name="code" class="input" dir="ltr" maxlength="20" placeholder="WHOLESALE"></div>
        <div><label class="label">النسبة على سعر التجزئة لبقية الأصناف</label><input name="adjust_pct" type="number" step="0.001" min="-100" max="1000" class="input" dir="ltr" placeholder="−10 = خصم 10%، فارغ = بدون"></div>
        <div><label class="label">تقريب السعر الناتج من النسبة</label><select name="rounding" class="input">@foreach (['0.01' => 'بدون (هللة)', '0.05' => '0.05', '0.1' => '0.10', '0.25' => '0.25', '0.5' => '0.50', '1' => 'ريال كامل', '5' => '5 ريال'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
        <div><label class="label">تبدأ</label><input name="starts_on" type="date" class="input" dir="ltr"></div>
        <div><label class="label">تنتهي</label><input name="ends_on" type="date" class="input" dir="ltr"></div>
        <div class="sm:col-span-2"><label class="label">الفروع</label><div class="flex flex-wrap gap-2">@foreach ($branches as $b)<label class="flex items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1 text-sm dark:border-slate-700"><input type="checkbox" name="branch_ids[]" value="{{ $b->id }}" checked> {{ $b->name }}</label>@endforeach</div></div>
        <div class="sm:col-span-2"><label class="label">ملاحظات</label><input name="notes" class="input" maxlength="500"></div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="with_promotions" value="1"> تجتمع مع العروض الترويجية</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" checked> مفعّلة</label>
        <p class="text-xs text-slate-500 sm:col-span-2">الأولوية: السعر الخاص للصنف (أو للصنف الأب لكل متغيراته) ← سعر الوحدة الأساسية × عدد الوحدات ← نسبة التصنيف ← النسبة العامة. السعر المعدّل يدويًا في الصندوق يبقى كما هو.</p>
    </x-form-dialog>

    <x-form-dialog id="dlg-group" label="مجموعة عملاء" :action="route('customer-groups.store')">
        <div class="sm:col-span-2"><label class="label">اسم المجموعة</label><input name="name" class="input" required maxlength="120" placeholder="مثال: تجار الجملة"></div>
        <div class="sm:col-span-2"><label class="label">قائمة الأسعار</label><select name="price_list_id" class="input"><option value="">أسعار التجزئة</option>@foreach ($lists as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select></div>
        <div class="sm:col-span-2"><label class="label">ملاحظات</label><input name="notes" class="input" maxlength="500"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">العميل يأخذ قائمة مجموعته، إلا إذا حددت له قائمة خاصة في نافذة العميل.</p>
    </x-form-dialog>
    @if ($errors->any())<script>addEventListener('DOMContentLoaded', () => document.getElementById(@js($tab === 'groups' ? 'dlg-group' : 'dlg-list')).showModal())</script>@endif
</x-layouts.app>
