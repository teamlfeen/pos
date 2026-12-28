@php
    $tab = request('tab') === 'templates' ? 'templates' : 'documents';
    $rows = $tab === 'templates' ? $templates : $documents;
    $pagesText = fn ($n) => trans_choice('{1} صفحة واحدة|{2} صفحتان|[3,10] :count صفحات|[11,*] :count صفحة', $n, ['count' => $n]);
@endphp
<x-layouts.app :title="__('تعبئة المستندات')" :subtitle="__('ارفع الاتفاقية أو النموذج، واضغط في أي موضع لتكتب فيه، ثم نزّله PDF جاهزًا')">
    <x-slot:actions>
        @can('fill-documents.create')
            <button type="button" class="btn btn-primary" onclick="openForm('dlg-fill-upload')" data-fill-upload>{{ __('رفع مستند') }}</button>
        @endcan
    </x-slot:actions>

    <div class="tabs mb-4" role="tablist" aria-label="{{ __('تعبئة المستندات') }}">
        <a href="{{ route('fill-documents.index', array_filter(['q' => $q])) }}" @class(['tab', 'tab-on' => $tab === 'documents']) role="tab" aria-selected="{{ $tab === 'documents' ? 'true' : 'false' }}">{{ __('المستندات') }} <span class="tab-count">{{ $documents->count() }}</span></a>
        <a href="{{ route('fill-documents.index', array_filter(['tab' => 'templates', 'q' => $q])) }}" @class(['tab', 'tab-on' => $tab === 'templates']) role="tab" aria-selected="{{ $tab === 'templates' ? 'true' : 'false' }}" data-fill-templates-tab>{{ __('القوالب') }} <span class="tab-count">{{ $templates->count() }}</span></a>
    </div>

    <form method="GET" class="mb-4 flex gap-2">
        @if ($tab === 'templates')<input type="hidden" name="tab" value="templates">@endif
        <input name="q" value="{{ $q }}" class="input max-w-sm" placeholder="{{ __('ابحث باسم المستند') }}" aria-label="{{ __('ابحث باسم المستند') }}">
        <button class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('بحث') }}</button>
    </form>

    @if ($rows->isEmpty())
        <div class="card">
            <x-empty icon="doc" :hint="$tab === 'templates' ? __('افتح مستندًا معبأً واختر «حفظ قالبًا»، فتعبّئ الاتفاقية نفسها مرة أخرى في ثوانٍ.') : __('ارفع ملف PDF أو صورة لاتفاقية أو نموذج، ثم اضغط في أي مكان فيه لتكتب.')">
                {{ $tab === 'templates' ? __('لا توجد قوالب بعد') : __('لا توجد مستندات بعد') }}
            </x-empty>
        </div>
    @else
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" data-fill-list>
            @foreach ($rows as $doc)
                <div class="card flex flex-col gap-3 !p-4" data-fill-row="{{ $doc->public_id }}">
                    <div class="flex items-start gap-3">
                        <div class="grid size-11 shrink-0 place-items-center rounded-xl border border-slate-200 text-xs font-bold text-slate-500 dark:border-slate-700">{{ $doc->kind === 'pdf' ? 'PDF' : __('صورة') }}</div>
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('fill-documents.show', $doc) }}" class="block truncate font-semibold hover:underline">{{ $doc->title }}</a>
                            <div class="mt-0.5 text-xs text-slate-500">
                                {{ $pagesText(max(1, count($doc->pages))) }} · {{ trans_choice('{0} بلا حقول|{1} حقل واحد|{2} حقلان|[3,10] :count حقول|[11,*] :count حقلًا', count($doc->fields ?? []), ['count' => count($doc->fields ?? [])]) }}
                            </div>
                            <div class="text-xs text-slate-500">{{ __('آخر تعديل :time', ['time' => $doc->updated_at->gt(now()->subMinute()) ? __('الآن') : $doc->updated_at->diffForHumans()]) }}@if ($doc->editor) · {{ $doc->editor->name }}@endif</div>
                        </div>
                    </div>
                    <div class="mt-auto flex flex-wrap gap-2">
                        @if ($doc->is_template)
                            <form method="POST" action="{{ route('fill-documents.use', $doc) }}">@csrf
                                <button class="btn btn-primary" data-fill-use>{{ __('تعبئة من القالب') }}</button>
                            </form>
                            <a href="{{ route('fill-documents.show', $doc) }}" class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('تعديل القالب') }}</a>
                        @else
                            <a href="{{ route('fill-documents.show', $doc) }}" class="btn btn-primary">{{ __('فتح وتعبئة') }}</a>
                            @can('fill-documents.print')
                                <a href="{{ route('fill-documents.pdf', [$doc, 'download' => 1]) }}" class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('تنزيل PDF') }}</a>
                            @endcan
                        @endif
                        @can('fill-documents.delete')
                            <form method="POST" action="{{ route('fill-documents.destroy', $doc) }}" class="ms-auto" onsubmit="return confirm(@js($doc->is_template ? __('حذف القالب «:name»؟ المستندات التي عُبّئت منه تبقى.', ['name' => $doc->title]) : __('حذف المستند «:name»؟', ['name' => $doc->title])))">@csrf @method('DELETE')
                                <button class="btn btn-ghost text-rose-600" aria-label="{{ __('حذف') }}">{{ __('حذف') }}</button>
                            </form>
                        @endcan
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @can('fill-documents.create')
        <x-form-dialog id="dlg-fill-upload" :label="__('مستند')" :title="__('رفع مستند للتعبئة')" :action="route('fill-documents.store')" multipart :submit="__('رفع وفتح')"
            :hint="__('PDF أو صورة (JPG وPNG) حتى 20 ميجابايت. يمكنك بعدها الكتابة في أي موضع منه.')">
            <div class="sm:col-span-2"><label class="label">{{ __('الملف') }}</label><input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required class="input"></div>
            <div class="sm:col-span-2"><label class="label">{{ __('اسم المستند') }}</label><input name="title" maxlength="150" class="input" placeholder="{{ __('اسم الملف إن تركته فارغًا') }}"></div>
        </x-form-dialog>
    @endcan
</x-layouts.app>
