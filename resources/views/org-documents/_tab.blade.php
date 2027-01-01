@php
    use App\Models\OrgDocument;
    // قسم «الوثائق» داخل بطاقة المنشأة (TAS-2769): فلتر بالمالك والحالة، وجدول بأقرب انتهاء، وتفاصيل كل وثيقة (المرفقات والسجل) تحت صفها
    $docAlerts = $documents->filter(fn ($d) => in_array($d->state()[0], ['expired', 'soon'], true))->count();
    $docOwner = (string) request('doc_owner', '');
    $docState = (string) request('doc_state', '');
    $docStates = ['expired' => 'منتهية', 'soon' => 'تنتهي قريبًا', 'valid' => 'سارية', 'open' => 'بلا تاريخ انتهاء'];
    $docForm = fn (OrgDocument $d) => ['branch_id' => $d->branch_id ?? '', 'type' => $d->type, 'title' => $d->title, 'number' => $d->number, 'issuer' => $d->issuer,
        'issued_on' => $d->issued_on?->toDateString(), 'expires_on' => $d->expires_on?->toDateString(), 'alert_days' => $d->alert_days, 'notes' => $d->notes];
@endphp
<section id="documents" class="mt-5 scroll-mt-20 border-t border-slate-200 pt-4 dark:border-slate-800" data-documents>
    <div class="mb-3 flex flex-wrap items-center gap-2">
        <span class="font-bold">{{ __('الوثائق') }}</span>
        <span class="text-sm text-slate-500">{{ auth()->user()->establishment?->legal_type === 'freelance' ? __('وثيقة العمل الحر، والرخص، وتواريخ انتهائها مع التنبيه') : __('السجل التجاري، والشهادة الضريبية، والرخص، وتواريخ انتهائها مع التنبيه') }}</span>
        @if ($docAlerts)<span class="badge badge-bad" data-doc-alerts>{{ __(':n تحتاج تجديدًا', ['n' => $docAlerts]) }}</span>@endif
    </div>
    <form method="GET" action="{{ route('structure') }}#documents" class="mb-4 flex flex-wrap items-end gap-2">
        <div><label class="label !text-xs">{{ __('الوثائق') }}</label><select name="doc_owner" class="input !w-48"><option value="">{{ __('المنشأة وكل الفروع') }}</option><option value="est" @selected($docOwner === 'est')>{{ __('المنشأة فقط') }}</option>
            @foreach ($branchesAll as $b)<option value="{{ $b->id }}" @selected($docOwner === (string) $b->id)>{{ $b->name }}</option>@endforeach</select></div>
        <div><label class="label !text-xs">{{ __('الحالة') }}</label><select name="doc_state" class="input !w-40"><option value="">{{ __('الكل') }}</option>@foreach ($docStates as $k => $l)<option value="{{ $k }}" @selected($docState === $k)>{{ __($l) }}</option>@endforeach</select></div>
        <button class="btn btn-primary">{{ __('تطبيق') }}</button>
        @if ($docOwner !== '' || $docState !== '')<a href="{{ route('structure') }}#documents" class="btn btn-ghost">{{ __('مسح') }}</a>@endif
        <div class="ms-auto flex flex-wrap gap-2">
            <div data-cols-slot="structure-documents"></div>
            <a class="btn btn-ghost" target="_blank" rel="noopener" href="{{ route('org-documents.print-list', array_filter(['doc_owner' => $docOwner, 'doc_state' => $docState])) }}">{{ __('طباعة القائمة') }}</a>
            <button type="button" class="btn btn-primary" onclick='openForm("dlg-doc", {branch_id: "{{ ctype_digit($docOwner) ? $docOwner : '' }}", type: "{{ ctype_digit($docOwner) ? 'municipal' : 'cr' }}", alert_days: 30})'>+ {{ __('وثيقة') }}</button>
        </div>
    </form>

    <div class="relative overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
        <table class="table" data-cols="structure-documents">
            <thead><tr>
                <th>{{ __('الوثيقة') }}</th><th>{{ __('تخص') }}</th><th>{{ __('الرقم') }}</th><th data-col-hidden>{{ __('جهة الإصدار') }}</th>
                <th>{{ __('تاريخ الإصدار') }}</th><th>{{ __('تاريخ الانتهاء') }}</th><th>{{ __('الحالة') }}</th><th class="text-center">{{ __('المرفقات') }}</th>
                <th class="w-px"><span class="sr-only">{{ __('إجراءات') }}</span></th>
            </tr></thead>
            <tbody>
                @forelse ($documents as $d)
                    @php [$stKey, $tone, $stText] = $d->state(); @endphp
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40" data-doc-row="{{ $d->public_id }}">
                        {{-- التفاصيل (المرفقات والسجل) تُفتح بزر «+» وحده، لا بالنقر على الصف (TAS-4286) --}}
                        <td><div class="flex items-center gap-2.5">
                            <button type="button" class="grid size-7 shrink-0 place-items-center rounded-full border border-slate-300 text-slate-600 transition hover:border-slate-500 hover:text-slate-900 dark:border-slate-600 dark:text-slate-300 dark:hover:text-white" aria-expanded="false" aria-controls="doc-more-{{ $d->public_id }}" aria-label="{{ __('التفاصيل: :name', ['name' => $d->label()]) }}" data-doc-toggle onclick="docDetails('{{ $d->public_id }}', this)">
                                <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M5 12h14"/><path stroke-linecap="round" d="M12 5v14" data-doc-plus/></svg>
                            </button>
                            <div class="min-w-0"><div class="font-semibold">{{ $d->label() }}</div>@if ($d->replaces_id)<div class="text-xs text-slate-500">{{ __('مجدّدة') }}</div>@endif</div>
                        </div></td>
                        <td>{{ $d->owner() }}</td>
                        <td class="font-mono text-sm" dir="ltr" style="text-align:start">{{ $d->number ?: '—' }}</td>
                        <td>{{ $d->issuer ?: '—' }}</td>
                        <td class="whitespace-nowrap tabular-nums">{{ $d->issued_on?->format('Y-m-d') ?? '—' }}</td>
                        <td class="whitespace-nowrap tabular-nums">{{ $d->expires_on?->format('Y-m-d') ?? '—' }}</td>
                        <td><span @class(['badge whitespace-nowrap', 'badge-'.$tone => $tone, 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' => ! $tone])>{{ $stText }}</span></td>
                        <td class="text-center tabular-nums">{{ $d->files->count() ?: '—' }}</td>
                        <td class="whitespace-nowrap text-end">
                            <x-menu :label="__('إجراءات')">
                                <button type="button" role="menuitem" class="menu-item" onclick='openForm("dlg-doc", {{ json_encode($docForm($d)) }}, "{{ route('org-documents.update', $d) }}")'>{{ __('تعديل') }}</button>
                                <button type="button" role="menuitem" class="menu-item" onclick='docRenew({{ json_encode(['alert_days' => $d->alert_days, 'issuer' => $d->issuer, 'number' => $d->number]) }}, "{{ route('org-documents.renew', $d) }}", {{ json_encode(__('تجديد :name — :owner', ['name' => $d->label(), 'owner' => $d->owner()])) }})'>{{ __('تجديد') }}<small>{{ __('بتاريخ ومرفقات جديدة، وتبقى السابقة في السجل') }}</small></button>
                                <a role="menuitem" class="menu-item" target="_blank" rel="noopener" href="{{ route('org-documents.print', $d) }}">{{ __('طباعة') }}</a>
                                <form method="POST" action="{{ route('org-documents.destroy', $d) }}" onsubmit="return confirm(@js(__('حذف «:name» ومرفقاتها وسجلها؟', ['name' => $d->label()])))">@csrf @method('DELETE')<button role="menuitem" class="menu-item w-full text-rose-600">{{ __('حذف') }}</button></form>
                            </x-menu>
                        </td>
                    </tr>
                    <tr id="doc-more-{{ $d->public_id }}" hidden class="bg-slate-50/60 dark:bg-slate-900/40">
                        <td colspan="9" class="!p-4">
                            <div class="sticky start-4 grid max-w-[calc(100vw-8rem)] gap-4 md:static md:max-w-none md:grid-cols-2">
                                <div>
                                    <div class="mb-2 text-sm font-semibold text-slate-500">{{ __('المرفقات') }}</div>
                                    <div class="flex flex-wrap gap-2">
                                        @forelse ($d->files as $f)
                                            <span class="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-white px-2 py-1 text-sm dark:border-slate-700 dark:bg-slate-900">
                                                <a data-preview data-preview-group="doc-{{ $d->id }}" href="{{ route('org-documents.file', [$d, $f->id]) }}" target="_blank" rel="noopener" class="max-w-48 truncate hover:underline">{{ $f->isImage() ? '🖼' : '📄' }} {{ $f->name }}</a>
                                                <form method="POST" action="{{ route('org-documents.file.destroy', [$d, $f->id]) }}" onsubmit="return confirm(@js(__('حذف المرفق «:name»؟', ['name' => $f->name])))">@csrf @method('DELETE')<button class="px-1 text-slate-400 hover:text-rose-600" aria-label="{{ __('حذف المرفق') }}">✕</button></form>
                                            </span>
                                        @empty
                                            <span class="text-sm text-slate-400">{{ __('لا توجد مرفقات — أضفها من «تعديل».') }}</span>
                                        @endforelse
                                    </div>
                                    @if ($d->notes)<p class="mt-3 text-sm text-slate-600 dark:text-slate-300">{{ $d->notes }}</p>@endif
                                </div>
                                <div>
                                    <div class="mb-2 text-sm font-semibold text-slate-500">{{ __('السجل') }}</div>
                                    <ol class="space-y-1 text-sm">
                                        <li><span class="font-medium">{{ __('الحالية') }}</span> · <bdi dir="ltr">{{ $d->number ?: '—' }}</bdi> · <bdi dir="ltr">{{ $d->issued_on?->format('Y-m-d') ?? '—' }}</bdi> ← <bdi dir="ltr">{{ $d->expires_on?->format('Y-m-d') ?? '—' }}</bdi></li>
                                        @foreach ($d->history() as $old)
                                            <li class="text-slate-500">{{ __('السابقة') }} · <bdi dir="ltr">{{ $old->number ?: '—' }}</bdi> · <bdi dir="ltr">{{ $old->issued_on?->format('Y-m-d') ?? '—' }}</bdi> ← <bdi dir="ltr">{{ $old->expires_on?->format('Y-m-d') ?? '—' }}</bdi>
                                                @foreach ($old->files as $f)<a data-preview data-preview-group="doc-{{ $old->id }}" href="{{ route('org-documents.file', [$old, $f->id]) }}" target="_blank" rel="noopener" class="ms-1 underline">{{ __('مرفق') }}</a>@endforeach</li>
                                        @endforeach
                                    </ol>
                                </div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <x-empty-row cols="9" compact>{{ $docOwner !== '' || $docState !== '' ? __('لا توجد وثائق تطابق الفلتر.') : (auth()->user()->establishment?->legal_type === 'freelance' ? __('لا توجد وثائق بعد. أضف وثيقة العمل الحر، وما يلزم نشاطك من رخص.') : __('لا توجد وثائق بعد. أضف السجل التجاري والشهادة الضريبية للمنشأة، ورخصة البلدية والدفاع المدني لكل فرع.')) }}</x-empty-row>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

{{-- إضافة الوثيقة وتعديلها: المالك (المنشأة أو فرع)، والنوع (والاسم للنوع المخصص)، والبيانات، والمرفقات --}}
<x-form-dialog id="dlg-doc" :label="__('وثيقة')" :action="route('org-documents.store')" :multipart="true" wide :hint="__('المرفقات: PDF أو صور حتى 10 ميجابايت لكل ملف. وتظهر الوثيقة في التنبيهات قبل انتهائها بالمدة المختارة.')">
    <div><label class="label">{{ __('تخص') }}</label><select name="branch_id" class="input" data-on-open onchange="docTypes(this.form)"><option value="">{{ __('المنشأة') }}</option>@foreach ($branchesAll as $b)<option value="{{ $b->id }}">{{ __('فرع :name', ['name' => $b->name]) }}</option>@endforeach</select></div>
    <div><label class="label">{{ __('نوع الوثيقة') }}</label><select name="type" class="input" required data-on-open onchange="docTypes(this.form)">
        <optgroup label="{{ __('وثائق المنشأة') }}">@foreach (\App\Models\OrgDocument::ESTABLISHMENT_TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</optgroup>
        <optgroup label="{{ __('وثائق الفرع') }}">@foreach (\App\Models\OrgDocument::BRANCH_TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</optgroup>
        <option value="{{ \App\Models\OrgDocument::OTHER }}">{{ __('وثيقة أخرى…') }}</option></select></div>
    <div class="sm:col-span-2" data-doc-title hidden><label class="label">{{ __('اسم الوثيقة') }}</label><input name="title" class="input" maxlength="120" placeholder="{{ __('مثل: تصريح الحفلات، شهادة الآيزو') }}"></div>
    <div><label class="label">{{ __('رقم الوثيقة') }}</label><input name="number" class="input" dir="ltr" maxlength="60"></div>
    <div><label class="label">{{ __('جهة الإصدار') }}</label><input name="issuer" class="input" maxlength="120" placeholder="{{ __('مثل: أمانة منطقة الرياض') }}"></div>
    <div><label class="label">{{ __('تاريخ الإصدار') }}</label><input name="issued_on" type="date" class="input"></div>
    <div><label class="label">{{ __('تاريخ الانتهاء') }}</label><input name="expires_on" type="date" class="input"></div>
    <div><label class="label">{{ __('التنبيه قبل الانتهاء') }}</label><select required name="alert_days" class="input">@foreach (\App\Models\OrgDocument::ALERT_DAYS as $n)<option value="{{ $n }}">{{ __(':n يومًا', ['n' => $n]) }}</option>@endforeach</select></div>
    <div><label class="label">{{ __('المرفقات') }}</label><input name="files[]" type="file" class="input" multiple accept="application/pdf,image/jpeg,image/png,image/webp"></div>
    <div class="sm:col-span-2"><label class="label">{{ __('ملاحظات') }}</label><textarea name="notes" class="input" rows="2" maxlength="500"></textarea></div>
</x-form-dialog>

{{-- التجديد: بيانات النسخة الجديدة ومرفقاتها، والسابقة تبقى في السجل --}}
<x-form-dialog id="dlg-doc-renew" :label="__('تجديد الوثيقة')" :action="route('org-documents.store')" :multipart="true" wide :hint="__('تُحفظ النسخة الحالية ومرفقاتها في سجل الوثيقة، وتصبح الجديدة هي السارية.')">
    <div><label class="label">{{ __('رقم الوثيقة') }}</label><input name="number" class="input" dir="ltr" maxlength="60"></div>
    <div><label class="label">{{ __('جهة الإصدار') }}</label><input name="issuer" class="input" maxlength="120"></div>
    <div><label class="label">{{ __('تاريخ الإصدار') }}</label><input name="issued_on" type="date" class="input"></div>
    <div><label class="label">{{ __('تاريخ الانتهاء الجديد') }}</label><input name="expires_on" type="date" class="input" required></div>
    <div><label class="label">{{ __('التنبيه قبل الانتهاء') }}</label><select name="alert_days" class="input">@foreach (\App\Models\OrgDocument::ALERT_DAYS as $n)<option value="{{ $n }}">{{ __(':n يومًا', ['n' => $n]) }}</option>@endforeach</select></div>
    <div><label class="label">{{ __('مرفقات الوثيقة الجديدة') }}</label><input name="files[]" type="file" class="input" multiple accept="application/pdf,image/jpeg,image/png,image/webp"></div>
    <div class="sm:col-span-2"><label class="label">{{ __('ملاحظات') }}</label><textarea name="notes" class="input" rows="2" maxlength="500"></textarea></div>
</x-form-dialog>

<script>
    // تفاصيل الوثيقة تحت صفها
    function docDetails(id, btn) {
        const row = document.getElementById('doc-more-' + id);
        if (!row) return;
        row.hidden = ! row.hidden;
        btn.setAttribute('aria-expanded', String(! row.hidden));
        btn.querySelector('[data-doc-plus]').style.display = row.hidden ? '' : 'none';
    }
    // اسم الوثيقة للنوع «أخرى» فقط، ونوع مقترح يناسب المالك عند الإضافة
    function docTypes(form) {
        const other = form.elements.type.value === @js(\App\Models\OrgDocument::OTHER), box = form.querySelector('[data-doc-title]');
        box.hidden = ! other; box.querySelector('input').required = other;
    }
    function docRenew(values, url, title) {
        openForm('dlg-doc-renew', values, url, 'POST');
        document.querySelector('#dlg-doc-renew [data-title]').textContent = title;
    }
</script>
