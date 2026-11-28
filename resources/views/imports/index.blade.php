@php
    use App\Models\DataImport;
    use App\Services\DataImporter;
    $back = ['products' => 'products', 'customers' => 'customers', 'suppliers' => 'suppliers', 'employees' => 'hr.index'];
    $hints = [
        'products' => __('يُتعرَّف على الصنف الموجود برمزه أو باركوده. يُضاف التصنيف الجديد تلقائيًا، وتدخل الكمية الافتتاحية موقع المخزون الذي تختاره بتكلفة الصنف (قيد رصيد افتتاحي).'),
        'customers' => __('يُتعرَّف على العميل الموجود برمزه أو جواله أو رقمه الضريبي. يُوحَّد الجوال بصيغة 05xxxxxxxx، ويُسجَّل الرصيد الافتتاحي قيدًا في الدفاتر.'),
        'suppliers' => __('يُتعرَّف على المورد الموجود برمزه أو جواله أو رقمه الضريبي. يصبح العنوان «الفرع الرئيسي» للمورد، والرصيد الافتتاحي = المستحق له.'),
        'employees' => __('يُتعرَّف على الموظف الموجود برقمه الوظيفي أو رقم هويته أو جواله. الحقول الناقصة تأخذ قيمًا افتراضية (سعودي، ذكر، دوام كامل، على رأس العمل، الفرع الأول، والمباشرة اليوم) مع تنبيه، والقسم الجديد يُضاف للفرع. ملف «تصدير» من صفحة الموظفين يُعاد استيراده لتحديث البيانات.'),
    ];
    $tone = ['draft' => '', 'completed' => 'badge-good'];
@endphp
<x-layouts.app :title="__('استيراد البيانات')">
    <x-slot:actions><a href="{{ route($back[$active]) }}" class="btn btn-ghost">{{ __('رجوع إلى :name', ['name' => __(DataImport::TYPES[$active])]) }}</a></x-slot:actions>

    <div class="tabs mb-4" role="tablist">
        @foreach ($types as $t)
            <a href="{{ route('imports.index', ['type' => $t]) }}" @class(['tab', 'tab-on' => $active === $t])>{{ __(DataImport::TYPES[$t]) }}</a>
        @endforeach
    </div>

    <div class="mb-6 grid gap-4 lg:grid-cols-5">
        <div class="card lg:col-span-3">
            <h2 class="mb-1 font-semibold">{{ __('استيراد :name من Excel أو CSV', ['name' => __(DataImport::TYPES[$active])]) }}</h2>
            <p class="mb-4 text-sm text-slate-500">{{ $hints[$active] }}</p>
            <form method="POST" action="{{ route('imports.store') }}" enctype="multipart/form-data" class="space-y-3">@csrf
                <input type="hidden" name="type" value="{{ $active }}">
                <label class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-slate-300 px-4 py-8 text-center hover:border-slate-500 dark:border-slate-700 dark:hover:border-slate-500" id="drop">
                    <svg class="h-8 w-8 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0l-4 4m4-4l4 4M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2"/></svg>
                    <span class="font-medium" id="dropName">{{ __('اسحب الملف هنا أو اضغط للاختيار') }}</span>
                    <span class="text-xs text-slate-500">{{ __('xlsx أو csv · حتى :n صف · أول صف = عناوين الأعمدة', ['n' => number_format(\App\Support\Spreadsheet::MAX_ROWS)]) }}</span>
                    <input type="file" name="file" accept=".xlsx,.csv,.txt" class="sr-only" required onchange="document.getElementById('dropName').textContent = this.files[0]?.name || __('اختر الملف')">
                </label>
                @error('file')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs text-slate-500">{{ __('بعد الرفع تظهر معاينة لكل صف قبل حفظ أي شيء.') }}</span>
                    <button class="btn btn-primary">{{ __('رفع ومعاينة') }}</button>
                </div>
            </form>
        </div>
        <div class="card lg:col-span-2">
            <h2 class="mb-1 font-semibold">{{ __('القالب') }}</h2>
            <p class="mb-3 text-sm text-slate-500">{{ __('املأه في Excel أو استخدم ملفك — تُربط الأعمدة تلقائيًا بالاسم (عربي أو إنجليزي) ويمكنك تعديل الربط.') }}</p>
            <div class="mb-4 flex flex-wrap gap-2">
                <a href="{{ route('imports.template', [$active, 'xlsx']) }}" class="btn btn-ghost">{{ __('تحميل قالب Excel') }}</a>
                <a href="{{ route('imports.template', [$active, 'csv']) }}" class="btn btn-ghost">CSV</a>
            </div>
            <div class="flex flex-wrap gap-1.5 text-xs">
                @foreach (DataImporter::fields($active, auth()->user()->establishment_id) as $f)
                    <span @class(['badge', 'badge-warn' => $f[2]])>{{ __($f[0]) }}{{ $f[2] ? ' *' : '' }}</span>
                @endforeach
            </div>
            <p class="mt-2 text-xs text-slate-500">* {{ __('مطلوب للجديد.') }}</p>
        </div>
    </div>

    <div class="card !p-0">
        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-slate-700"><h2 class="font-semibold">{{ __('سجل الاستيراد') }}</h2><span class="text-xs text-slate-500">{{ __(':n ملف', ['n' => $imports->total()]) }}</span></div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('النوع') }}</th><th>{{ __('الملف') }}</th><th>{{ __('بواسطة') }}</th><th>{{ __('التاريخ') }}</th><th class="text-end">{{ __('الصفوف') }}</th><th class="text-end">{{ __('جديد') }}</th><th class="text-end">{{ __('تحديث') }}</th><th class="text-end">{{ __('لم يُضف') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                <tbody>
                @forelse ($imports as $imp)
                    <tr>
                        <td class="whitespace-nowrap"><a href="{{ route('imports.show', $imp) }}" class="font-medium tabular-nums hover:underline" dir="ltr">{{ $imp->number }}</a></td>
                        <td>{{ $imp->typeLabel() }}</td>
                        <td class="max-w-56 truncate" title="{{ $imp->file_name }}" dir="auto">{{ $imp->file_name }}</td>
                        <td class="whitespace-nowrap">{{ $imp->user?->name ?? '—' }}</td>
                        <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $imp->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td>
                        <td class="text-end tabular-nums">{{ $imp->total_rows }}</td>
                        <td class="text-end tabular-nums">{{ $imp->status === 'completed' ? $imp->created_count : '—' }}</td>
                        <td class="text-end tabular-nums">{{ $imp->status === 'completed' ? $imp->updated_count : '—' }}</td>
                        <td @class(['text-end tabular-nums', 'text-rose-600' => $imp->skipped_count])>{{ $imp->status === 'completed' ? $imp->skipped_count : '—' }}</td>
                        <td><span class="badge {{ $tone[$imp->status] ?? '' }}">{{ $imp->status === 'completed' ? __('منفّذ') : __('بانتظار التنفيذ') }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="py-8 text-center text-slate-500">{{ __('لا يوجد استيراد سابق.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($imports->hasPages())<div class="p-3">{{ $imports->links() }}</div>@endif
    </div>
    <script>
        (() => {
            const drop = document.getElementById('drop'), input = drop.querySelector('input');
            ['dragenter', 'dragover'].forEach(e => drop.addEventListener(e, ev => { ev.preventDefault(); drop.classList.add('border-slate-500'); }));
            ['dragleave', 'drop'].forEach(e => drop.addEventListener(e, ev => { ev.preventDefault(); drop.classList.remove('border-slate-500'); }));
            drop.addEventListener('drop', ev => { if (ev.dataTransfer.files.length) { input.files = ev.dataTransfer.files; input.dispatchEvent(new Event('change')); } });
        })();
    </script>
</x-layouts.app>
