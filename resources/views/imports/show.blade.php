@php
    use App\Models\DataImport;
    use App\Services\DataImporter;
    $draft = $import->status === 'draft';
    $map = $import->mapping();
    $ready = $counts['create'] + $counts['update'];
    $badge = ['create' => 'badge-good', 'update' => '', 'skip' => 'badge-warn', 'error' => 'badge-bad'];
    $link = fn ($r) => ! empty($r['id']) ? ($import->type === 'products' ? route('products', ['q' => $r['key'] ?? $r['label']]) : route('parties.show', $r['id'])) : null;
    $tabs = ['' => ['الكل', $import->total_rows], 'create' => ['جديد', $counts['create']], 'update' => ['تحديث', $counts['update']], 'skip' => ['تجاهل', $counts['skip']], 'error' => ['أخطاء', $counts['error']], 'warnings' => ['تنبيهات', $warned]];
@endphp
<x-layouts.app :title="'استيراد '.$import->typeLabel().' '.$import->number">
    <x-slot:actions>
        <a href="{{ route('imports.index', ['type' => $import->type]) }}" class="btn btn-ghost">سجل الاستيراد</a>
        @if ($counts['error'] + $counts['skip'])<a href="{{ route('imports.errors', $import) }}" class="btn btn-ghost">تحميل الصفوف المرفوضة</a>@endif
    </x-slot:actions>

    <div class="card mb-4 flex flex-wrap items-center justify-between gap-3 !py-3">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2"><span class="font-semibold" dir="ltr">{{ $import->number }}</span><span class="truncate text-sm text-slate-500" dir="auto">{{ $import->file_name }}</span>
                <span class="badge {{ $draft ? '' : 'badge-good' }}">{{ $draft ? 'معاينة — لم يُحفظ شيء' : 'منفّذ' }}</span></div>
            <div class="mt-0.5 text-xs text-slate-500">{{ $import->total_rows }} صف · {{ count($import->headers) }} عمود · {{ $import->user?->name }} · <span dir="ltr">{{ ($import->completed_at ?? $import->created_at)->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</span>@unless ($draft) · {{ DataImport::MODES[$import->mode] }}@endunless</div>
        </div>
        @if ($draft)
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('imports.destroy', $import) }}" onsubmit="return confirm('إلغاء هذا الملف؟')">@csrf @method('DELETE')<button class="btn btn-ghost">إلغاء</button></form>
                <form method="POST" action="{{ route('imports.run', $import) }}" onsubmit="this.querySelector('button').disabled = true">@csrf
                    <button class="btn btn-primary" @disabled(! $ready || $missing)>استيراد {{ $ready }} صف</button>
                </form>
            </div>
        @endif
    </div>
    @error('mapping')<div class="mb-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $message }}</div>@enderror
    @if ($draft && $missing)<div class="mb-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-300">اربط الأعمدة المطلوبة قبل الاستيراد: <b>{{ implode('، ', $missing) }}</b>.</div>@endif

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat :label="$draft ? 'سيُضاف جديد' : 'أُضيف جديد'" :value="$counts['create']" tone="good" />
        <x-stat :label="$draft ? 'سيُحدَّث' : 'حُدِّث'" :value="$counts['update']" :hint="$import->mode === 'upsert' ? 'الخلايا المعبّاة فقط' : 'التحديث معطّل'" />
        <x-stat label="تجاهل (موجود)" :value="$counts['skip']" :tone="$counts['skip'] ? 'warn' : null" />
        <x-stat label="أخطاء" :value="$counts['error']" :tone="$counts['error'] ? 'bad' : null" :hint="$counts['error'] ? 'صحّحها في الملف وارفعه مرة أخرى' : 'كل الصفوف سليمة'" />
    </div>

    @if ($draft)
        <form method="POST" action="{{ route('imports.update', $import) }}" class="card mb-4 !p-0">@csrf @method('PUT')
            <details @if ($missing || $errors->any()) open @endif>
                <summary class="flex cursor-pointer list-none flex-wrap items-center justify-between gap-2 px-4 py-3">
                    <span class="font-semibold">ربط الأعمدة والخيارات</span>
                    <span class="text-xs text-slate-500">{{ count($map) }} من {{ count($import->headers) }} عمود مربوط · {{ DataImport::MODES[$import->mode] }}</span>
                </summary>
                <div class="border-t border-slate-200 p-4 dark:border-slate-700">
                    <div class="mb-4 grid gap-3 md:grid-cols-2">
                        <div>
                            <div class="label">إذا كان الصف موجودًا مسبقًا</div>
                            @foreach (DataImport::MODES as $k => $l)
                                <label class="flex items-center gap-2 py-0.5 text-sm"><input type="radio" name="mode" value="{{ $k }}" @checked($import->mode === $k)> {{ $l }}</label>
                            @endforeach
                        </div>
                        @if ($import->type === 'products')
                            <div><label class="label">موقع المخزون (للكمية الافتتاحية وحد الطلب)</label>
                                <select name="location_id" class="input"><option value="">—</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(($import->options['location_id'] ?? null) == $l->id)>{{ $l->branch->code }} · {{ $l->name }}</option>@endforeach</select></div>
                        @endif
                    </div>
                    <div class="overflow-x-auto">
                        <table class="table">
                            <thead><tr><th>العمود في الملف</th><th>أمثلة</th><th class="w-64">يستورد إلى</th></tr></thead>
                            <tbody>
                            @foreach ($import->headers as $i => $h)
                                <tr>
                                    <td class="font-medium" dir="auto">{{ $h ?: '(بدون عنوان)' }}</td>
                                    <td class="max-w-72 truncate text-slate-500" dir="auto">{{ $samples[$i] ?: '—' }}</td>
                                    <td><select name="mapping[{{ $i }}]" class="input !py-1.5 text-sm"><option value="">— لا يستورد —</option>@foreach ($fields as $k => $f)<option value="{{ $k }}" @selected(($map[$i] ?? null) === $k)>{{ $f[0] }}{{ $f[2] ? ' *' : '' }}</option>@endforeach</select></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3 flex justify-end"><button class="btn btn-primary">تحديث المعاينة</button></div>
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
                <thead><tr><th class="w-14">الصف</th><th class="w-20">النتيجة</th><th>{{ $import->type === 'products' ? 'الصنف' : 'الاسم' }}</th><th>{{ $import->type === 'products' ? 'الرمز / الباركود' : 'الرمز / الجوال' }}</th><th>ملاحظات</th></tr></thead>
                <tbody>
                @forelse ($list as $r)
                    <tr>
                        <td class="tabular-nums text-slate-500">{{ $r['row'] }}</td>
                        <td><span class="badge {{ $badge[$r['action']] }}">{{ DataImporter::ACTIONS[$r['action']] }}</span></td>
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
                    <tr><td colspan="5" class="py-8 text-center text-slate-500">لا توجد صفوف هنا.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($listTotal > $list->count())<div class="border-t border-slate-200 p-3 text-center text-xs text-slate-500 dark:border-slate-700">يعرض أول {{ $list->count() }} من {{ $listTotal }} — {{ $draft ? 'ستُنفَّذ كلها' : 'الباقي في ملف الصفوف المرفوضة' }}.</div>@endif
    </div>
</x-layouts.app>
