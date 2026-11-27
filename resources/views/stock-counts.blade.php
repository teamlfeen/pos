@php $f = fn ($v) => number_format((float) $v, 2); @endphp
<x-layouts.app title="جرد المخزون">
    <x-slot:actions><button type="button" class="btn btn-primary" onclick="openForm('dlg-count')">+ جرد جديد</button></x-slot:actions>
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="جلسات الجرد" :value="$stats['count']" :hint="$range->label()" />
        <x-stat label="قيد الجرد الآن" :value="$stats['open']" :tone="$stats['open'] ? 'warn' : null" hint="جلسات مفتوحة في مواقعك" />
        <x-stat label="قيمة العجز المعتمد" :value="$stats['short']" money :tone="$stats['short'] > 0 ? 'bad' : null" hint="بالتكلفة" />
        <x-stat label="قيمة الزيادة المعتمدة" :value="$stats['plus']" money hint="بالتكلفة" />
    </div>
    <x-filter-bar :range="$range" search="رقم الجرد">
        <div><label class="label !text-xs">الموقع</label><select name="location" class="input !w-56"><option value="">كل المواقع</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(request('location') == $l->id)>{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select></div>
        <div><label class="label !text-xs">الحالة</label><select name="status" class="input !w-40"><option value="">كل الحالات</option>@foreach (\App\Models\StockCount::STATUSES as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
    </x-filter-bar>
    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>رقم الجرد</th><th>التاريخ</th><th>الموقع</th><th>النطاق</th><th>التقدم</th><th>الحالة</th><th class="text-end">عجز</th><th class="text-end">زيادة</th><th>بواسطة</th><th></th></tr></thead>
            <tbody>
            @forelse ($counts as $c)
                @php $pct = $c->items_count ? $c->counted_count / $c->items_count * 100 : 0; @endphp
                <tr>
                    <td dir="ltr" class="whitespace-nowrap text-start"><a href="{{ route('stock-counts.show', $c) }}" class="font-medium hover:underline">{{ $c->number }}</a></td>
                    <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $c->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td>
                    <td class="whitespace-nowrap">{{ $c->location->branch->name }} · {{ $c->location->name }}</td>
                    <td class="whitespace-nowrap">{{ $c->scope === 'category' ? 'تصنيف: '.$c->category?->name : 'كامل' }}@if ($c->blind)<span class="badge ms-1">أعمى</span>@endif</td>
                    <td class="min-w-32"><div class="flex items-center gap-2"><div class="h-1.5 flex-1 rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-1.5 rounded-full bg-brand-600" style="width: {{ $pct }}%"></div></div><span class="text-xs tabular-nums text-slate-500">{{ $c->counted_count }}/{{ $c->items_count }}</span></div></td>
                    <td><span @class(['badge whitespace-nowrap', 'badge-warn' => $c->status === 'open', 'badge-good' => $c->status === 'approved', 'badge-bad' => $c->status === 'cancelled'])>{{ \App\Models\StockCount::STATUSES[$c->status] }}</span></td>
                    <td class="whitespace-nowrap text-end tabular-nums {{ $c->shortage_value > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-400' }}">{{ $c->status === 'approved' ? $f($c->shortage_value) : '—' }}</td>
                    <td class="whitespace-nowrap text-end tabular-nums text-slate-500">{{ $c->status === 'approved' ? $f($c->surplus_value) : '—' }}</td>
                    <td class="whitespace-nowrap">{{ $c->creator?->name }}</td>
                    <td class="whitespace-nowrap text-end">
                        <a href="{{ route('stock-counts.print', [$c, 'sheet']) }}" target="_blank" class="text-sm text-slate-500 hover:text-brand-600">ورقة الجرد</a>
                        @if ($c->status === 'approved')<a href="{{ route('stock-counts.print', [$c, 'report']) }}" target="_blank" class="ms-2 text-sm text-slate-500 hover:text-brand-600">تقرير الفروقات</a>
                        @elseif ($c->status === 'open')<a href="{{ route('stock-counts.show', $c) }}" class="ms-2 text-sm font-medium hover:text-brand-600">متابعة العد</a>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="10" class="py-6 text-center text-slate-500">لا توجد جلسات جرد في الفترة.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $counts->links() }}</div>
    </div>

    <x-form-dialog id="dlg-count" label="جرد" :action="route('stock-counts.store')">
        <div class="sm:col-span-2"><label class="label">الموقع</label><select name="location_id" class="input" required>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(old('location_id') == $l->id)>{{ $l->branch->name }} · {{ $l->name }} ({{ \App\Models\Location::TYPES[$l->type] ?? $l->type }})</option>@endforeach</select></div>
        <div><label class="label">النطاق</label><select name="scope" class="input" data-on-open onchange="document.getElementById('cCat').classList.toggle('hidden', this.value !== 'category')"><option value="full">جرد كامل للموقع</option><option value="category" @selected(old('scope') === 'category')>تصنيف واحد</option></select></div>
        <div id="cCat" class="{{ old('scope') === 'category' ? '' : 'hidden' }}"><label class="label">التصنيف</label><select name="category_id" class="input"><option value="">اختر…</option>@foreach ($categories as $cat)<option value="{{ $cat->id }}" @selected(old('category_id') == $cat->id)>{{ $cat->name }}</option>@endforeach</select></div>
        <label class="sm:col-span-2 flex items-start gap-2 text-sm"><input type="checkbox" name="blind" value="1" class="mt-1" @checked(old('blind'))> <span>جرد أعمى <span class="block text-xs text-slate-500">تختفي الكمية الدفترية عن العدّاد وورقة الجرد حتى الاعتماد، عشان يكون العد مستقل.</span></span></label>
        <div class="sm:col-span-2"><label class="label">ملاحظات</label><input name="notes" class="input" maxlength="500" placeholder="مثال: جرد نهاية الشهر" value="{{ old('notes') }}"></div>
        <p class="sm:col-span-2 text-xs text-slate-500">عند البدء تُحفظ الكمية الدفترية لكل صنف. عند الاعتماد يُرحّل الفرق (المعدود − الدفتري) كحركة «جرد مخزون»، فالمبيعات أثناء العد تبقى محسوبة.</p>
    </x-form-dialog>
    @if ($errors->any())<script>addEventListener('DOMContentLoaded', () => document.getElementById('dlg-count').showModal())</script>@endif
</x-layouts.app>
