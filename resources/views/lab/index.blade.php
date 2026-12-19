{{-- طلبات الفحص (TAS-2982): أرقام الحالات، وتابات بالحالة (المفتوحة افتراضيًا)، وبحث بالرقم أو المريض أو الجوال أو باركود العينة،
     ومسح الباركود ينقل العينة خطوة، وطلب جديد من نافذة (المريض، وجهة الطلب، والفحوص والباقات بالمجموع) --}}
@php
    $st = \App\Models\LabOrder::STATUSES;
    $open = (int) collect($counts)->except(['delivered', 'cancelled'])->sum();
    $cur = \App\Support\Currency::symbol(auth()->user()->establishment->currency);
    $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $groups = ['panel' => __('الباقات'), 'lab' => __('التحاليل'), 'radiology' => __('الأشعة')];
@endphp
<x-layouts.app :title="__('طلبات الفحص')">
    <x-slot:actions>
        @can('settings')<a href="{{ route('lab.catalog.index') }}" class="btn btn-ghost">{{ __('دليل الفحوص') }}</a>@endcan
        <button type="button" class="btn btn-primary" onclick='openForm("dlg-lab", {source: "walk_in"})' @disabled($tests->isEmpty())>+ {{ __('طلب فحص') }}</button>
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat :label="__('بانتظار العينة')" :value="(int) ($counts['ordered'] ?? 0)" :tone="($counts['ordered'] ?? 0) ? 'warn' : null" />
        <x-stat :label="__('في المختبر')" :value="(int) (($counts['collected'] ?? 0) + ($counts['in_lab'] ?? 0))" />
        <x-stat :label="__('بانتظار الاعتماد')" :value="(int) ($counts['ready'] ?? 0)" :tone="($counts['ready'] ?? 0) ? 'warn' : null" />
        <x-stat :label="__('معتمدة لم تُسلَّم')" :value="(int) ($counts['approved'] ?? 0)" :tone="($counts['approved'] ?? 0) ? 'good' : null" />
    </div>

    @if ($tests->isEmpty())
        <div class="card mb-4 text-center">
            <div class="font-bold">{{ __('دليل الفحوص فارغ') }}</div>
            <p class="mx-auto mt-1 max-w-lg text-sm text-slate-500">{{ __('أضف التحاليل وفحوص الأشعة وأسعارها أولًا، أو ابدأ بالدليل الجاهز ثم عدّله.') }}</p>
            @can('settings')<a href="{{ route('lab.catalog.index') }}" class="btn btn-primary mt-3">{{ __('دليل الفحوص') }}</a>@endcan
        </div>
    @endif

    <div class="card">
        <div class="mb-3 flex flex-wrap items-center gap-2">
            <div class="flex flex-wrap gap-1.5">
                <a href="{{ route('lab.index') }}" data-ws="same" @class(['chip', 'chip-on' => ! $status && ! $q])>{{ __('المفتوحة') }} {{ $open }}</a>
                @foreach ($st as $k => $l)
                    <a href="{{ request()->fullUrlWithQuery(['status' => $k, 'page' => null]) }}" data-ws="same" @class(['chip', 'chip-on' => $status === $k])>{{ __($l) }}@if ($counts[$k] ?? 0) {{ $counts[$k] }}@endif</a>
                @endforeach
            </div>
            <form method="POST" action="{{ route('lab.scan') }}" class="flex min-w-0 basis-56 gap-2">@csrf
                <input name="barcode" class="input" dir="ltr" autocomplete="off" required placeholder="{{ __('امسح باركود العينة') }}" aria-label="{{ __('باركود العينة') }}">
            </form>
            <form method="GET" class="ms-auto flex min-w-0 flex-1 basis-56 gap-2 sm:max-w-xs">
                <input name="q" value="{{ $q }}" class="input" type="search" placeholder="{{ __('رقم الطلب أو المريض أو الجوال') }}" aria-label="{{ __('بحث') }}">
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('المريض') }}</th><th>{{ __('جهة الطلب') }}</th><th>{{ __('الفحوص') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                <tbody>
                @forelse ($orders as $o)
                    <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50" onclick="if (!event.target.closest('a')) this.querySelector('a').click()">
                        <td dir="ltr" class="whitespace-nowrap text-start"><a href="{{ route('lab.orders.show', $o) }}" class="font-semibold hover:underline">{{ $o->number }}</a><div class="text-xs text-slate-500">{{ $o->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</div></td>
                        <td>{{ $o->patient_name }}@if ($o->patient_phone)<div class="text-xs text-slate-500" dir="ltr">{{ $o->patient_phone }}</div>@endif</td>
                        <td>{{ $o->doctor_name ?: __(\App\Models\LabOrder::SOURCES[$o->source]) }}@if ($o->referrer)<div class="text-xs text-slate-500">{{ $o->referrer }}</div>@endif</td>
                        <td class="tabular-nums">{{ $o->items_count }}</td>
                        <td class="whitespace-nowrap tabular-nums">{{ $money($o->total) }} {{ $cur }}</td>
                        <td><span @class(['badge whitespace-nowrap', 'badge-warn' => in_array($o->status, ['ordered', 'ready'], true), 'badge-good' => $o->status === 'approved', 'badge-bad' => $o->status === 'cancelled'])>{{ __($st[$o->status]) }}</span></td>
                    </tr>
                @empty
                    <x-empty-row cols="6">{{ __('لا توجد طلبات فحص.') }}</x-empty-row>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    </div>

    <x-form-dialog id="dlg-lab" :label="__('طلب فحص')" :action="route('lab.store')" :hint="__('بعد الحفظ تُطبع ملصقات العينات بباركود لكل أنبوب.')" wide :tabs="true">
        <div class="fd-sec">{{ __('المريض') }}</div>
        @if ($branches->count() > 1)
            <div><label class="label" for="lb-branch">{{ __('الفرع') }}</label><select required id="lb-branch" name="branch_id" class="input">@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        @else
            <input type="hidden" name="branch_id" value="{{ $branches->first()?->id }}">
        @endif
        <div class="sm:col-span-2"><label class="label" for="lb-party">{{ __('العميل') }}</label>
            <select id="lb-party" name="party_id" class="input" data-picker="customer" onchange="labParty(this)"><option value="">{{ __('مريض غير مسجل (اكتب بياناته)') }}</option>@foreach ($parties as $p)<option value="{{ $p->id }}" data-name="{{ $p->name }}" data-phone="{{ $p->phone }}" data-sex="{{ $p->gender }}" data-birth="{{ $p->birth_date?->format('Y-m-d') }}">{{ $p->name }}@if ($p->phone) — {{ $p->phone }}@endif</option>@endforeach</select></div>
        <div><label class="label" for="lb-name">{{ __('اسم المريض') }}</label><input id="lb-name" name="patient_name" class="input" maxlength="120"></div>
        <div><label class="label" for="lb-phone">{{ __('الجوال') }}</label><input id="lb-phone" name="patient_phone" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx" maxlength="20"></div>
        <div><label class="label" for="lb-sex">{{ __('الجنس') }}</label><select id="lb-sex" name="patient_sex" class="input"><option value="">—</option>@foreach (\App\Models\Party::GENDERS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label" for="lb-birth">{{ __('تاريخ الميلاد') }}</label><input id="lb-birth" name="patient_birth_date" type="date" class="input" max="{{ now()->toDateString() }}"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('الجنس وتاريخ الميلاد يحددان القيم المرجعية للنتيجة.') }}</p>

        <div class="fd-sec">{{ __('جهة الطلب') }}</div>
        <div class="sm:col-span-2"><div class="label">{{ __('الطلب') }}</div>
            <div class="flex flex-wrap gap-1.5">@foreach (\App\Models\LabOrder::SOURCES as $k => $l)<label class="chip cursor-pointer"><input type="radio" name="source" value="{{ $k }}" class="sr-only" required> {{ __($l) }}</label>@endforeach</div></div>
        <div data-when="source=doctor"><label class="label" for="lb-doc">{{ __('الطبيب الطالب') }}</label><input id="lb-doc" name="doctor_name" class="input" maxlength="120"></div>
        <div data-when="source=doctor"><label class="label" for="lb-ref">{{ __('العيادة أو الجهة المحيلة') }}</label><input id="lb-ref" name="referrer" class="input" maxlength="120"></div>
        <div class="sm:col-span-2"><label class="label" for="lb-notes">{{ __('ملاحظات') }}</label><input id="lb-notes" name="notes" class="input" maxlength="500" placeholder="{{ __('صائم، أدوية يتناولها…') }}"></div>

        <div class="fd-sec">{{ __('الفحوص') }}</div>
        <div class="sm:col-span-2 space-y-3" data-lab-tests>
            <input type="search" class="input" placeholder="{{ __('ابحث بالاسم أو الرمز') }}" aria-label="{{ __('بحث في الفحوص') }}" oninput="labFilter(this)">
            @foreach ($groups as $kind => $label)
                @php $list = $tests->where('kind', $kind); @endphp
                @if ($list->isNotEmpty())
                    <div><div class="mb-1 text-xs font-semibold text-slate-500">{{ $label }}</div>
                        <div class="grid gap-1.5 sm:grid-cols-2">
                            @foreach ($list as $t)
                                <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white" data-q="{{ mb_strtolower($t->name.' '.$t->name_en.' '.$t->code) }}">
                                    <input type="checkbox" name="tests[]" value="{{ $t->id }}" data-price="{{ (float) $t->price }}" onchange="labTotal()">
                                    <span class="min-w-0 flex-1"><span class="font-medium">{{ $t->displayName() }}</span> <span class="text-xs text-slate-500" dir="ltr">{{ $t->code }}</span>
                                        @if ($t->instructions)<span class="block text-xs text-slate-500">{{ $t->instructions }}</span>@endif</span>
                                    <span class="shrink-0 tabular-nums text-slate-600 dark:text-slate-300">{{ $money($t->price) }}</span>
                                </label>
                            @endforeach
                        </div></div>
                @endif
            @endforeach
            <div class="flex justify-between border-t border-slate-200 pt-2 font-bold dark:border-slate-700"><span>{{ __('المجموع') }}</span><span class="tabular-nums"><span data-lab-total>0</span> {{ $cur }}</span></div>
        </div>
    </x-form-dialog>

    <script>
        function labParty(sel) {
            const o = sel.selectedOptions[0], f = sel.form;
            if (!o || !o.value) return;
            f.patient_name.value = o.dataset.name || '';
            f.patient_phone.value = o.dataset.phone || '';
            if (o.dataset.sex) f.patient_sex.value = o.dataset.sex;
            if (o.dataset.birth) f.patient_birth_date.value = o.dataset.birth;
        }
        function labFilter(inp) {
            const q = inp.value.trim().toLowerCase();
            inp.closest('[data-lab-tests]').querySelectorAll('[data-q]').forEach(l => { l.hidden = q && !l.dataset.q.includes(q); });
        }
        function labTotal() {
            const box = document.querySelector('[data-lab-tests]');
            const sum = [...box.querySelectorAll('input[name="tests[]"]:checked')].reduce((s, c) => s + (+c.dataset.price || 0), 0);
            box.querySelector('[data-lab-total]').textContent = (Math.round(sum * 100) / 100).toLocaleString('en-US');
        }
    </script>
</x-layouts.app>
