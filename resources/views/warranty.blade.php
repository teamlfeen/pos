@php $canEdit = auth()->user()->can('stock'); @endphp
<x-layouts.app title="الضمان والوكلاء">
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="ضمانات سارية" :value="$stats['active']" tone="good" />
        <x-stat label="تنتهي خلال 30 يوم" :value="$stats['soon']" :tone="$stats['soon'] ? 'warn' : null" />
        <x-stat label="سارية على المحل" :value="$stats['store']" />
        <x-stat label="سارية على الوكلاء" :value="$stats['agent']" :hint="$agents->where('is_active', true)->count().' وكيل نشط'" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2">
            <form method="GET" class="card mb-4 flex flex-wrap items-end gap-2 !p-3">
                <div class="min-w-64 flex-1"><label class="label !text-xs">بحث</label><input name="q" value="{{ request('q') }}" class="input" placeholder="رقم الفاتورة، جوال العميل أو اسمه، أو الرقم التسلسلي" autofocus></div>
                <div><label class="label !text-xs">الحالة</label><select name="status" class="input !w-40"><option value="">الكل</option>@foreach (['active' => 'سارٍ', 'soon' => 'ينتهي قريباً', 'expired' => 'منتهي'] as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
                <div><label class="label !text-xs">الوكيل</label><select name="agent" class="input !w-44"><option value="">الكل</option>@foreach ($agents as $a)<option value="{{ $a->id }}" @selected(request('agent') == $a->id)>{{ $a->name }}</option>@endforeach</select></div>
                <button class="btn btn-primary">بحث</button>
            </form>
            <div class="card overflow-x-auto !p-0">
                <table class="table">
                    <thead><tr><th>الصنف</th><th>الفاتورة</th><th>العميل</th><th>ينتهي في</th><th>المسؤول</th></tr></thead>
                    <tbody>
                    @forelse ($items as $item)
                        @php $active = $item->warranty_ends_on->toDateString() >= $today; @endphp
                        <tr>
                            <td class="min-w-36"><div class="font-medium">{{ $item->name }}</div>@if ($item->serial_number)<div class="text-xs text-slate-500" dir="ltr">S/N {{ $item->serial_number }}</div>@endif</td>
                            <td class="whitespace-nowrap"><a href="{{ route('invoices.show', $item->invoice) }}" class="underline" dir="ltr">{{ $item->invoice->number }}</a><div class="text-xs text-slate-500">{{ $item->invoice->issued_at->timezone(config('app.display_timezone'))->format('Y-m-d') }} · {{ $item->invoice->branch->name }}</div></td>
                            <td class="whitespace-nowrap">{{ $item->invoice->party?->name ?? 'عميل نقدي' }}@if ($item->invoice->party?->phone)<div class="text-xs text-slate-500" dir="ltr">{{ $item->invoice->party->phone }}</div>@endif</td>
                            <td class="whitespace-nowrap"><span @class(['badge', 'badge-good' => $active, 'badge-bad' => ! $active])>{{ $active ? 'سارٍ' : 'منتهي' }}</span><div class="mt-1 text-xs tabular-nums text-slate-500">{{ $item->warranty_ends_on->format('Y-m-d') }} · {{ $item->warranty_months }} شهر</div></td>
                            <td>@if ($item->warranty_by === 'agent' && $item->warrantyAgent)<div class="font-medium">{{ $item->warrantyAgent->name }}</div><div class="text-xs text-slate-500">{{ $item->warrantyAgent->contactLine(false) }}</div>@else المحل @endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-10 text-center text-slate-500">لا توجد ضمانات بهذا البحث.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                <div class="p-4">{{ $items->links() }}</div>
            </div>
        </div>

        <div class="card h-fit">
            <div class="mb-3 flex items-center justify-between"><h2 class="font-bold">الوكلاء ومراكز الصيانة</h2>@if ($canEdit)<button type="button" class="btn btn-primary !px-3 !py-1" onclick='openForm("dlg-agent", null)'>+ وكيل</button>@endif</div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($agents as $a)
                    <div @class(['py-3', 'opacity-50' => ! $a->is_active])>
                        <div class="flex items-start justify-between gap-2">
                            <div><div class="font-semibold">{{ $a->name }}</div>@if ($a->brand)<div class="text-xs text-slate-500">وكيل {{ $a->brand }}</div>@endif</div>
                            @if ($canEdit)<button type="button" class="text-sm text-slate-500 hover:underline" onclick='openForm("dlg-agent", {{ json_encode($a->only(["name", "brand", "phone", "whatsapp", "email", "city", "address", "service_center", "website", "cr_number", "notes", "is_active"])) }}, "{{ route('warranty.agents.update', $a) }}")'>تعديل</button>@endif
                        </div>
                        <div class="mt-1 space-y-0.5 text-sm text-slate-600 dark:text-slate-300">
                            @if ($a->phone)<div dir="ltr" class="text-end">{{ $a->phone }}</div>@endif
                            @if ($a->service_center || $a->address)<div>{{ $a->service_center ?: trim($a->city.' — '.$a->address, ' —') }}</div>@endif
                            <div class="text-xs text-slate-500">{{ $a->products_count }} صنف مرتبط</div>
                        </div>
                    </div>
                @empty
                    <p class="py-6 text-center text-sm text-slate-500">لا يوجد وكلاء بعد. أضف الوكيل ثم اربطه بالأصناف من شاشة الأصناف.</p>
                @endforelse
            </div>
        </div>
    </div>

    <x-form-dialog id="dlg-agent" label="وكيل" :action="route('warranty.agents.store')" wide>
        <div><label class="label">اسم الوكيل / الشركة</label><input name="name" class="input" required></div>
        <div><label class="label">العلامة التجارية</label><input name="brand" class="input" placeholder="مثال: سامسونج"></div>
        <div><label class="label">الجوال / الهاتف</label><input name="phone" class="input" dir="ltr"></div>
        <div><label class="label">واتساب</label><input name="whatsapp" class="input" dir="ltr"></div>
        <div><label class="label">البريد</label><input name="email" type="email" class="input" dir="ltr"></div>
        <div><label class="label">السجل التجاري</label><input name="cr_number" class="input" dir="ltr" maxlength="10"></div>
        <div><label class="label">المدينة</label><input name="city" class="input"></div>
        <div><label class="label">الموقع الإلكتروني</label><input name="website" type="url" class="input" dir="ltr" placeholder="https://"></div>
        <div class="sm:col-span-2"><label class="label">العنوان</label><input name="address" class="input"></div>
        <div class="sm:col-span-2"><label class="label">مركز الصيانة (يطبع على الفاتورة)</label><input name="service_center" class="input" placeholder="مثال: مركز الصيانة — طريق الملك فهد، الرياض"></div>
        <div class="sm:col-span-2"><label class="label">ملاحظات</label><textarea name="notes" rows="2" class="input"></textarea></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> نشط</label>
    </x-form-dialog>
</x-layouts.app>
