@php
    use App\Models\DataImport;
    use App\Services\DataImporter;
    $draft = $import->status === 'draft';
    $map = $import->mapping();
    $noted = array_keys($map, DataImporter::NOTE, true);
    $fieldCols = array_diff_key($map, array_flip($noted));
    $canNote = isset($fields['notes']);
    $grouped = collect($groups)->flatten()->flip();
    $ready = $counts['create'] + $counts['update'];
    $badge = ['create' => 'badge-good', 'update' => '', 'skip' => 'badge-warn', 'error' => 'badge-bad'];
    // النتيجة تحفظ الرقم الداخلي، والرابط بالمعرّف العام
    $key = fn ($model, $id) => $model::query()->whereKey($id)->value('public_id');
    $link = fn ($r) => ! empty($r['id']) ? match ($import->type) { 'products' => route('products', ['q' => $r['key'] ?? $r['label']]), 'employees' => ($k = $key(\App\Models\Employee::class, $r['id'])) ? route('hr.employees.show', $k) : null, default => ($k = $key(\App\Models\Party::class, $r['id'])) ? route('parties.show', $k) : null } : null;
    $tabs = ['' => [__('الكل'), $import->total_rows], 'create' => [__('جديد'), $counts['create']], 'update' => [__('تحديث'), $counts['update']], 'skip' => [__('تجاهل'), $counts['skip']], 'error' => [__('أخطاء'), $counts['error']], 'warnings' => [__('تنبيهات'), $warned]];
@endphp
<x-layouts.app :title="__('استيراد').' '.$import->typeLabel().' '.$import->number">
    <x-slot:actions>
        <a href="{{ route('imports.index', ['type' => $import->type]) }}" class="btn btn-ghost">{{ __('سجل الاستيراد') }}</a>
        @if ($counts['error'] + $counts['skip'])<a href="{{ route('imports.errors', $import) }}" class="btn btn-ghost">{{ __('تحميل الصفوف المرفوضة') }}</a>@endif
    </x-slot:actions>

    <div class="card mb-4 flex flex-wrap items-center justify-between gap-3 !py-3">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2"><span class="font-semibold" dir="ltr">{{ $import->number }}</span><span class="truncate text-sm text-slate-500" dir="auto">{{ $import->file_name }}</span>
                <span class="badge {{ $draft ? '' : 'badge-good' }}">{{ $draft ? __('معاينة — لم يُحفظ شيء') : __('منفّذ') }}</span></div>
            <div class="mt-0.5 text-xs text-slate-500">{{ __(':n صف', ['n' => $import->total_rows]) }} · {{ __(':n عمود', ['n' => count($import->headers)]) }} · {{ $import->user?->name }} · <span dir="ltr">{{ ($import->completed_at ?? $import->created_at)->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</span>@unless ($draft) · {{ __(DataImport::MODES[$import->mode]) }}@endunless</div>
        </div>
        @if ($draft)
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('imports.destroy', $import) }}" onsubmit="return confirm(@js(__('إلغاء هذا الملف؟')))">@csrf @method('DELETE')<button class="btn btn-ghost">{{ __('إلغاء') }}</button></form>
                <form method="POST" action="{{ route('imports.run', $import) }}" onsubmit="this.querySelector('button').disabled = true">@csrf
                    <button class="btn btn-primary" @disabled(! $ready || $missing)>{{ __('استيراد :n صف', ['n' => $ready]) }}</button>
                </form>
            </div>
        @endif
    </div>
    @error('mapping')<div class="mb-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $message }}</div>@enderror
    @if ($draft && $missing)<div class="mb-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-300">{{ __('اربط الأعمدة المطلوبة قبل الاستيراد:') }} <b>{{ implode(__('، '), array_map('__', $missing)) }}</b>.</div>@endif
    @foreach ($notices as $n)<div class="mb-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-300">{{ $n }}</div>@endforeach

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat :label="$draft ? __('سيُضاف جديد') : __('أُضيف جديد')" :value="$counts['create']" tone="good" />
        <x-stat :label="$draft ? __('سيُحدَّث') : __('حُدِّث')" :value="$counts['update']" :hint="$import->mode === 'upsert' ? __('الخلايا المعبّاة فقط') : __('التحديث معطّل')" />
        <x-stat :label="__('تجاهل (موجود)')" :value="$counts['skip']" :tone="$counts['skip'] ? 'warn' : null" />
        <x-stat :label="__('أخطاء')" :value="$counts['error']" :tone="$counts['error'] ? 'bad' : null" :hint="$counts['error'] ? __('صحّحها في الملف وارفعه مرة أخرى') : __('كل الصفوف سليمة')" />
    </div>

    @if ($draft)
        <form method="POST" action="{{ route('imports.update', $import) }}" class="card mb-4 !p-0">@csrf @method('PUT')
            <details @if ($missing || $errors->any() || $unknown) open @endif>
                <summary class="flex cursor-pointer list-none flex-wrap items-center justify-between gap-2 px-4 py-3">
                    <span class="font-semibold">{{ __('ربط الأعمدة والخيارات') }}</span>
                    <span class="text-xs text-slate-500">{{ __(':n من :total عمود مربوط', ['n' => count($fieldCols), 'total' => count($import->headers) - $grouped->count()]) }}@if ($noted) · {{ __(':n إلى الملاحظات', ['n' => count($noted)]) }}@endif @if ($unknown) · <span class="text-amber-600 dark:text-amber-400">{{ __(':n قيمة تحتاج ربطًا', ['n' => collect($unknown)->sum(fn ($u) => count($u['values']))]) }}</span>@endif · {{ __(DataImport::MODES[$import->mode]) }}</span>
                </summary>
                <div class="border-t border-slate-200 p-4 dark:border-slate-700">
                    <div class="mb-4 grid gap-3 md:grid-cols-2">
                        <div>
                            <div class="label">{{ __('إذا كان الصف موجودًا مسبقًا') }}</div>
                            @foreach (DataImport::MODES as $k => $l)
                                <label class="flex items-center gap-2 py-0.5 text-sm"><input type="radio" name="mode" value="{{ $k }}" @checked($import->mode === $k)> {{ __($l) }}</label>
                            @endforeach
                        </div>
                        @if ($import->type === 'products')
                            <div><label class="label">{{ __('موقع المخزون (للكمية الافتتاحية وحد الطلب)') }}</label>
                                <select name="location_id" class="input"><option value="">—</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(($import->options['location_id'] ?? null) == $l->id)>{{ $l->branch->code }} · {{ $l->name }}</option>@endforeach</select></div>
                        @endif
                    </div>
                    @if ($groups)
                        <div class="mb-4 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                            <div class="font-semibold">{{ __('أعمدة المواقع في الملف') }}</div>
                            <p class="mt-0.5 text-xs text-slate-500">{{ __('سعر البيع وسعر الجملة والتكلفة والضريبة تُقرأ من كل المواقع (الأكثر تكرارًا). اربط الموقع بمكانه عندنا لتُستورد كمياته، ويصير سعره سعرًا خاصًا لفرعه إذا اختلف.') }}</p>
                            <div class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                @foreach ($groups as $key => $cols)
                                    <div><label class="label">{{ __('الموقع «:key»', ['key' => $key]) }} <span class="text-xs font-normal text-slate-400">({{ collect(array_keys($cols))->map(fn ($f) => __(DataImporter::GROUP_FIELDS[$f][0]))->implode(__('، ')) }})</span></label>
                                        <select name="group_locations[{{ $key }}]" class="input"><option value="">— {{ __('لا تُستورد كمياته') }} —</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(($import->options['locations'][$key] ?? null) == $l->id)>{{ $l->branch->code }} · {{ $l->name }}</option>@endforeach</select></div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    {{-- حقول النظام مقابل أعمدة الملف --}}
                    <div class="mb-4">
                        <div class="label">{{ __('حقول النظام') }}</div>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($fields as $k => $f)
                                @php $col = array_search($k, $map, true); @endphp
                                @if ($col !== false)
                                    <span class="rounded-lg border border-slate-300 px-2 py-1 text-xs dark:border-slate-600"><b>{{ __($f[0]) }}</b> ← <span dir="auto">{{ $import->headers[$col] ?: '('.__('بدون عنوان').')' }}</span></span>
                                @elseif ($f[2])
                                    <span class="rounded-lg border border-amber-400 px-2 py-1 text-xs text-amber-700 dark:text-amber-300">{{ __($f[0]) }} * — {{ __('غير مربوط') }}</span>
                                @else
                                    <span class="rounded-lg border border-dashed border-slate-200 px-2 py-1 text-xs text-slate-400 dark:border-slate-700">{{ __($f[0]) }}</span>
                                @endif
                            @endforeach
                        </div>
                    </div>
                    @if ($unknown)
                        <div class="mb-4 rounded-xl border border-amber-300 p-3 dark:border-amber-700">
                            <div class="font-semibold">{{ __('ربط القيم') }}</div>
                            <p class="mt-0.5 text-xs text-slate-500">{{ __('قيم في الملف لا تطابق خيارات النظام. اختر ما يقابل كل قيمة، والقيمة التي لا تُربط تأخذ البديل المكتوب بجانبها.') }}</p>
                            <div class="mt-3 grid gap-3 md:grid-cols-2">
                                @foreach ($unknown as $field => $u)
                                    @foreach ($u['values'] as $v)
                                        @php $i = $loop->index; @endphp
                                        <div><label class="label"><span class="text-slate-500">{{ __($u['label']) }}:</span> «<span dir="auto">{{ \Illuminate\Support\Str::limit($v['raw'], 60) }}</span>» <span class="text-xs font-normal text-slate-400">({{ __(':n صف', ['n' => $v['count']]) }})</span></label>
                                            <input type="hidden" name="values[{{ $field }}][{{ $i }}][raw]" value="{{ $v['raw'] }}">
                                            <select name="values[{{ $field }}][{{ $i }}][to]" class="input !py-1.5 text-sm">
                                                <option value="">— {{ $u['fallback'] !== null ? __('البديل: :v', ['v' => __($u['options'][$u['fallback']])]) : __('القيمة الافتراضية') }} —</option>
                                                @foreach ($u['options'] as $k => $l)<option value="{{ $k }}" @selected($v['to'] === (string) $k)>{{ __($l) }}</option>@endforeach
                                            </select></div>
                                    @endforeach
                                @endforeach
                            </div>
                        </div>
                    @endif
                    <div class="overflow-x-auto">
                        <table class="table">
                            <thead><tr><th>{{ __('العمود في الملف') }}</th><th>{{ __('أمثلة') }}</th><th class="w-64">{{ __('يستورد إلى') }}</th></tr></thead>
                            <tbody>
                            @foreach ($import->headers as $i => $h)
                                @continue($grouped->has($i))
                                <tr>
                                    <td class="font-medium" dir="auto">{{ $h ?: '('.__('بدون عنوان').')' }}</td>
                                    <td class="max-w-72 truncate text-slate-500" dir="auto">{{ $samples[$i] ?: '—' }}</td>
                                    <td><select name="mapping[{{ $i }}]" class="input !py-1.5 text-sm"><option value="">— {{ __('لا يستورد') }} —</option>@if ($canNote)<option value="{{ DataImporter::NOTE }}" @selected(($map[$i] ?? null) === DataImporter::NOTE)>{{ __('يُحفظ في الملاحظات') }}</option>@endif @foreach ($fields as $k => $f)<option value="{{ $k }}" @selected(($map[$i] ?? null) === $k)>{{ __($f[0]) }}{{ $f[2] ? ' *' : '' }}</option>@endforeach</select></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    {{-- قيم افتراضية: تملأ الخلايا الفارغة، أو العمود كله إن لم يكن في الملف --}}
                    @php $defs = $import->options['defaults'] ?? []; @endphp
                    <details class="mt-4 rounded-xl border border-slate-200 dark:border-slate-700" @if ($defs) open @endif>
                        <summary class="flex cursor-pointer list-none flex-wrap items-center justify-between gap-2 px-3 py-2.5">
                            <span class="font-semibold">{{ __('قيم افتراضية') }}@if ($defs) <span class="badge ms-1">{{ count($defs) }}</span>@endif</span>
                            <span class="text-xs text-slate-500">{{ __('تُستخدم للصفوف التي خانتها فارغة، أو لكل الصفوف إذا لم يكن الحقل في الملف.') }}</span>
                        </summary>
                        <div class="grid gap-3 border-t border-slate-200 p-3 sm:grid-cols-2 xl:grid-cols-4 dark:border-slate-700">
                            @foreach ($defaultable as $k => $opts)
                                <div><label class="label">{{ __($fields[$k][0]) }}{{ $fields[$k][2] ? ' *' : '' }} <span class="text-xs font-normal text-slate-400">{{ in_array($k, $map, true) ? __('(للفارغ)') : __('(ليس في الملف)') }}</span></label>
                                    @if ($opts)
                                        <select name="defaults[{{ $k }}]" class="input !py-1.5 text-sm"><option value="">—</option>@foreach ($opts as $v => $l)<option value="{{ $v }}" @selected(($defs[$k] ?? null) === (string) $v)>{{ __($l) }}</option>@endforeach</select>
                                    @else
                                        <input name="defaults[{{ $k }}]" class="input !py-1.5 text-sm" maxlength="150" value="{{ $defs[$k] ?? '' }}" placeholder="—" dir="auto">
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </details>
                    <div class="mt-3 flex justify-end"><button class="btn btn-primary">{{ __('تحديث المعاينة') }}</button></div>
                </div>
            </details>
        </form>
    @endif

    <div class="card !p-0">
        <div class="tabs px-2">
            @foreach ($tabs as $k => [$l, $n])
                <a href="{{ route('imports.show', [$import, 'show' => $k ?: null]) }}" @class(['tab', 'tab-on' => ($show ?? '') === $k])>{{ $l }} <span class="tab-count">{{ $n }}</span></a>
            @endforeach
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th class="w-14">{{ __('الصف') }}</th><th class="w-20">{{ __('النتيجة') }}</th><th>{{ $import->type === 'products' ? __('الصنف') : __('الاسم') }}</th><th>{{ match ($import->type) { 'products' => __('الرمز / الباركود'), 'employees' => __('الرقم / الهوية / الجوال'), default => __('الرمز / الجوال') } }}</th><th>{{ __('ملاحظات') }}</th></tr></thead>
                <tbody>
                @forelse ($list as $r)
                    <tr>
                        <td class="tabular-nums text-slate-500">{{ $r['row'] }}</td>
                        <td><span class="badge {{ $badge[$r['action']] }}">{{ __(DataImporter::ACTIONS[$r['action']]) }}</span></td>
                        <td class="font-medium" dir="auto">
                            @if (! $draft && ($u = $link($r)) && in_array($r['action'], ['create', 'update'], true))<a href="{{ $u }}" class="hover:underline">{{ $r['label'] ?: '—' }}</a>@else{{ $r['label'] ?: '—' }}@endif
                        </td>
                        <td class="whitespace-nowrap tabular-nums text-slate-500" dir="ltr">{{ $r['key'] ?? '—' }}</td>
                        <td class="text-xs">
                            @foreach ($r['messages'] as $m)<div @class(['text-rose-600 dark:text-rose-400' => $r['action'] === 'error', 'text-slate-500' => $r['action'] !== 'error'])>{{ $m }}</div>@endforeach
                            @foreach ($r['warnings'] ?? [] as $m)<div class="text-amber-600 dark:text-amber-400">⚠ {{ $m }}</div>@endforeach
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8 text-center text-slate-500">{{ __('لا توجد صفوف هنا.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($listTotal > $list->count())<div class="border-t border-slate-200 p-3 text-center text-xs text-slate-500 dark:border-slate-700">{{ __('يعرض أول :n من :total', ['n' => $list->count(), 'total' => $listTotal]) }} — {{ $draft ? __('ستُنفَّذ كلها') : __('الباقي في ملف الصفوف المرفوضة') }}.</div>@endif
    </div>
</x-layouts.app>
