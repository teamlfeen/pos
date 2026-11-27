@php use App\Models\CustomField; @endphp
<x-layouts.app title="الحقول الإضافية">
    <x-slot:actions><button type="button" class="btn btn-primary" onclick="openForm('dlg-field', {entity: '{{ $entity }}', is_active: 1})">+ حقل</button></x-slot:actions>

    <p class="mb-4 max-w-3xl text-sm text-slate-500">حقول خاصة بنشاطك (مثل: المقاس، بلد المنشأ، رقم العضوية، المندوب المسؤول) تظهر في نافذة الإضافة والتعديل، وقيمها في صفحة السجل، وما تختار له «يظهر في القائمة» يظهر تحت الاسم في القوائم.</p>

    <div class="tabs mb-4" role="tablist">
        @foreach (CustomField::ENTITIES as $k => $l)
            <a href="{{ route('custom-fields.index', ['entity' => $k]) }}" @class(['tab', 'tab-on' => $entity === $k])>{{ $l }} <span class="tab-count">{{ $counts[$k] ?? 0 }}</span></a>
        @endforeach
    </div>

    <div class="card overflow-x-auto !p-0">
        <table class="table">
            <thead><tr><th class="w-20">الترتيب</th><th>الحقل</th><th>النوع</th><th>مطلوب</th><th>في القائمة</th><th class="text-end">سجلات فيها قيمة</th><th>الحالة</th><th></th></tr></thead>
            <tbody>
            @forelse ($fields as $i => $f)
                <tr @class(['opacity-60' => ! $f->is_active])>
                    <td class="whitespace-nowrap">
                        <form method="POST" action="{{ route('custom-fields.move', $f) }}" class="inline-flex gap-1">@csrf
                            <button name="dir" value="up" class="btn btn-ghost !px-2 !py-0.5" @disabled($i === 0) aria-label="نقل لأعلى">↑</button>
                            <button name="dir" value="down" class="btn btn-ghost !px-2 !py-0.5" @disabled($i === $fields->count() - 1) aria-label="نقل لأسفل">↓</button>
                        </form>
                    </td>
                    <td class="font-medium">{{ $f->label }}@if ($f->type === 'select')<div class="mt-0.5 max-w-80 truncate text-xs font-normal text-slate-500">{{ implode(' · ', $f->options ?? []) }}</div>@endif</td>
                    <td class="whitespace-nowrap">{{ CustomField::TYPES[$f->type] }}</td>
                    <td>{{ $f->is_required ? 'نعم' : '—' }}</td>
                    <td>{{ $f->show_in_list ? 'نعم' : '—' }}</td>
                    <td class="text-end tabular-nums">{{ $used[$f->id] ?? 0 }}</td>
                    <td><span @class(['badge', 'badge-good' => $f->is_active])>{{ $f->is_active ? 'مفعّل' : 'موقوف' }}</span></td>
                    <td class="whitespace-nowrap text-end">
                        <button type="button" class="btn btn-ghost !py-1 text-xs" onclick='openForm("dlg-field", {{ json_encode(['label' => $f->label, 'type' => $f->type, 'options_text' => implode("\n", $f->options ?? []), 'is_required' => $f->is_required, 'show_in_list' => $f->show_in_list, 'is_active' => $f->is_active]) }}, "{{ route('custom-fields.update', $f) }}")'>تعديل</button>
                        <form method="POST" action="{{ route('custom-fields.destroy', $f) }}" class="inline" onsubmit="return confirm('حذف «{{ $f->label }}»؟{{ ($used[$f->id] ?? 0) ? ' قيمه في '.$used[$f->id].' سجل ستُحذف — الأفضل إيقافه.' : '' }}')">@csrf @method('DELETE')<button class="btn btn-ghost !py-1 text-xs text-rose-600">حذف</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="py-10 text-center text-slate-500">لا توجد حقول إضافية {{ CustomField::ENTITIES[$entity] === 'الأصناف' ? 'للأصناف' : 'لـ'.CustomField::ENTITIES[$entity] }} — أضف أول حقل.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <x-form-dialog id="dlg-field" label="حقل" :action="route('custom-fields.store')" hint="يظهر الحقل في تبويب «حقول إضافية» في نافذة الإضافة والتعديل.">
        <input type="hidden" name="entity" value="{{ $entity }}">
        <div class="sm:col-span-2"><label class="label" for="cf-label">اسم الحقل</label><input id="cf-label" name="label" class="input" required maxlength="60" placeholder="مثال: بلد المنشأ"></div>
        <div class="sm:col-span-2"><label class="label" for="cf-type">النوع</label>
            <select id="cf-type" name="type" class="input" data-on-open onchange="document.getElementById('cf-opts').hidden = this.value !== 'select'">@foreach (CustomField::TYPES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div id="cf-opts" class="sm:col-span-2" hidden><label class="label" for="cf-options">الخيارات</label><textarea id="cf-options" name="options_text" rows="4" class="input" placeholder="كل خيار في سطر"></textarea></div>
        <label class="fd-check"><input type="hidden" name="is_required" value="0"><input type="checkbox" name="is_required" value="1"><span><span class="block font-medium">مطلوب</span><span class="text-xs text-slate-500">لا يُحفظ السجل بدونه</span></span></label>
        <label class="fd-check"><input type="hidden" name="show_in_list" value="0"><input type="checkbox" name="show_in_list" value="1"><span><span class="block font-medium">يظهر في القائمة</span><span class="text-xs text-slate-500">تحت الاسم في قائمة {{ CustomField::ENTITIES[$entity] }}</span></span></label>
        <label class="fd-check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked><span><span class="block font-medium">مفعّل</span><span class="text-xs text-slate-500">الموقوف يختفي من النوافذ وقيمه تبقى</span></span></label>
    </x-form-dialog>
</x-layouts.app>
