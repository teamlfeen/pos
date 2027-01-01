@php $f = fn ($v) => number_format((float) $v, 2); @endphp
<x-layouts.app :title="__('جرد المخزون')">
    <x-slot:actions><button type="button" class="btn btn-primary" onclick="openForm('dlg-count')">+ {{ __('جرد جديد') }}</button></x-slot:actions>
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('جلسات الجرد')" :value="$stats['count']" :hint="$range->label()" />
        <x-stat :label="__('قيد الجرد الآن')" :value="$stats['open']" :tone="$stats['open'] ? 'warn' : null" :hint="__('جلسات مفتوحة في مواقعك')" />
        <x-stat :label="__('قيمة العجز المعتمد')" :value="$stats['short']" money :tone="$stats['short'] > 0 ? 'bad' : null" :hint="__('بالتكلفة')" />
        <x-stat :label="__('قيمة الزيادة المعتمدة')" :value="$stats['plus']" money :hint="__('بالتكلفة')" />
    </div>
    <x-filter-bar :range="$range" :search="__('رقم الجرد')">
        <div><label class="label !text-xs">{{ __('الموقع') }}</label><select name="location" class="input !w-56"><option value="">{{ __('كل المواقع') }}</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(request('location') == $l->id)>{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select></div>
        <div><label class="label !text-xs">{{ __('الحالة') }}</label><select name="status" class="input !w-40"><option value="">{{ __('كل الحالات') }}</option>@foreach (\App\Models\StockCount::STATUSES as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ __($l) }}</option>@endforeach</select></div>
    </x-filter-bar>
    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>{{ __('رقم الجرد') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('الموقع') }}</th><th>{{ __('النطاق') }}</th><th>{{ __('التقدم') }}</th><th>{{ __('الحالة') }}</th><th class="text-end">{{ __('عجز') }}</th><th class="text-end">{{ __('زيادة') }}</th><th>{{ __('بواسطة') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($counts as $c)
                @php $pct = $c->items_count ? $c->counted_count / $c->items_count * 100 : 0; @endphp
                <tr>
                    <td dir="ltr" class="whitespace-nowrap text-start"><a href="{{ route('stock-counts.show', $c) }}" class="font-medium hover:underline">{{ $c->number }}</a></td>
                    <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $c->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td>
                    <td class="whitespace-nowrap">{{ $c->location->branch->name }} · {{ $c->location->name }}</td>
                    <td class="whitespace-nowrap">{{ $c->scopeLabel() }}@if ($c->blind)<span class="badge ms-1">{{ __('أعمى') }}</span>@endif</td>
                    <td class="min-w-32"><div class="flex items-center gap-2"><div class="h-1.5 flex-1 rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-1.5 rounded-full bg-brand-600" style="width: {{ $pct }}%"></div></div><span class="text-xs tabular-nums text-slate-500">{{ $c->counted_count }}/{{ $c->items_count }}</span></div></td>
                    <td><span @class(['badge whitespace-nowrap', 'badge-warn' => $c->status === 'open', 'badge-good' => $c->status === 'approved', 'badge-bad' => $c->status === 'cancelled'])>{{ __(\App\Models\StockCount::STATUSES[$c->status]) }}</span></td>
                    <td class="whitespace-nowrap text-end tabular-nums {{ $c->shortage_value > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-400' }}">{{ $c->status === 'approved' ? $f($c->shortage_value) : '—' }}</td>
                    <td class="whitespace-nowrap text-end tabular-nums text-slate-500">{{ $c->status === 'approved' ? $f($c->surplus_value) : '—' }}</td>
                    <td class="whitespace-nowrap">{{ $c->creator?->name }}</td>
                    <td class="whitespace-nowrap text-end">
                        <a href="{{ route('stock-counts.print', [$c, 'sheet']) }}" target="_blank" class="text-sm text-slate-500 hover:text-brand-600">{{ __('ورقة الجرد') }}</a>
                        @if ($c->status === 'approved')<a href="{{ route('stock-counts.print', [$c, 'report']) }}" target="_blank" class="ms-2 text-sm text-slate-500 hover:text-brand-600">{{ __('تقرير الفروقات') }}</a>
                        @elseif ($c->status === 'open')<a href="{{ route('stock-counts.show', $c) }}" class="ms-2 text-sm font-medium hover:text-brand-600">{{ __('متابعة العد') }}</a>@endif
                    </td>
                </tr>
            @empty
                <x-empty-row cols="10">{{ __('لا توجد جلسات جرد في الفترة.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $counts->links() }}</div>
    </div>

    <x-form-dialog id="dlg-count" :label="__('جرد')" :action="route('stock-counts.store')">
        <div class="sm:col-span-2"><label class="label">{{ __('الموقع') }}</label><select name="location_id" class="input" required>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(old('location_id') == $l->id)>{{ $l->branch->name }} · {{ $l->name }} ({{ __(\App\Models\Location::TYPES[$l->type] ?? $l->type) }})</option>@endforeach</select></div>
        <div><label class="label">{{ __('النطاق') }}</label><select required name="scope" class="input" data-on-open onchange="document.getElementById('cCat').classList.toggle('hidden', this.value !== 'category'); document.getElementById('cStore').classList.toggle('hidden', this.value !== 'storage')"><option value="full">{{ __('جرد كامل للموقع') }}</option><option value="category" @selected(old('scope') === 'category')>{{ __('تصنيف واحد') }}</option><option value="storage" @selected(old('scope') === 'storage')>{{ __('ظروف تخزين واحدة') }}</option></select></div>
        <div id="cStore" class="{{ old('scope') === 'storage' ? '' : 'hidden' }}"><label class="label">{{ __('ظروف التخزين') }}</label><select name="storage" class="input"><option value="">{{ __('اختر…') }}</option>@foreach (App\Models\Product::STORAGE as $k => [$sLabel])<option value="{{ $k }}" @selected(old('storage') === $k)>{{ __($sLabel) }}</option>@endforeach</select><p class="mt-1 text-xs text-slate-500">{{ __('مثل جرد الثلاجة أو المجمّد وحده') }}</p></div>
        <div id="cCat" class="{{ old('scope') === 'category' ? '' : 'hidden' }}"><label class="label">{{ __('التصنيف') }}</label><select name="category_id" class="input"><option value="">{{ __('اختر…') }}</option>@foreach ($categories as $cat)<option value="{{ $cat->id }}" @selected(old('category_id') == $cat->id)>{{ $cat->name }}</option>@endforeach</select></div>
        <label class="sm:col-span-2 flex items-start gap-2 text-sm"><input type="checkbox" name="blind" value="1" class="mt-1" @checked(old('blind'))> <span>{{ __('جرد أعمى') }} <span class="block text-xs text-slate-500">{{ __('تختفي الكمية الدفترية عن العدّاد وورقة الجرد حتى الاعتماد، ليكون العد مستقلًا.') }}</span></span></label>
        <div class="sm:col-span-2"><label class="label">{{ __('ملاحظات') }}</label><input name="notes" class="input" maxlength="500" placeholder="{{ __('مثال: جرد نهاية الشهر') }}" value="{{ old('notes') }}"></div>
        <p class="sm:col-span-2 text-xs text-slate-500">{{ __('عند البدء تُحفظ الكمية الدفترية لكل صنف. عند الاعتماد يُرحّل الفرق (المعدود − الدفتري) كحركة «جرد مخزون»، فالمبيعات أثناء العد تبقى محسوبة.') }}</p>
    </x-form-dialog>
    @if ($errors->any())<script>addEventListener('DOMContentLoaded', () => document.getElementById('dlg-count').showModal())</script>@endif
</x-layouts.app>
