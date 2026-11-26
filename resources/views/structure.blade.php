<x-layouts.app title="المنشأة والفروع">
    <div class="card mb-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 class="text-xl font-bold">{{ $establishment->name }}</h2>
                <div class="text-sm text-slate-500">{{ $establishment->name_en }}</div>
            </div>
            <dl class="grid grid-cols-2 gap-x-8 gap-y-1 text-sm sm:grid-cols-4">
                <dt class="text-slate-500">الرقم الضريبي</dt><dd class="tabular-nums">{{ $establishment->vat_number }}</dd>
                <dt class="text-slate-500">السجل التجاري</dt><dd class="tabular-nums">{{ $establishment->cr_number }}</dd>
                <dt class="text-slate-500">الضريبة</dt><dd>{{ (float) $establishment->vat_rate }}%</dd>
                <dt class="text-slate-500">العملة</dt><dd>{{ $establishment->currency }}</dd>
            </dl>
        </div>
    </div>

    @foreach ($establishment->activities as $activity)
        <section class="mb-8">
            <div class="mb-3 flex items-center gap-2">
                <h3 class="text-lg font-bold">نشاط: {{ $activity->name }}</h3>
                <span class="badge bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ \App\Models\Activity::MODES[$activity->mode] }}</span>
                @unless ($activity->is_active)<span class="badge bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">غير مفعّل</span>@endunless
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                @forelse ($activity->branches as $branch)
                    <div class="card">
                        <div class="mb-4 flex items-center justify-between">
                            <div>
                                <div class="font-bold">{{ $branch->name }}</div>
                                <div class="text-xs text-slate-500">رمز الفرع {{ $branch->code }} · {{ $branch->phone }}</div>
                            </div>
                            <span class="badge bg-brand-50 text-brand-700 dark:bg-brand-700/20 dark:text-brand-100">{{ $branch->cashRegisters->count() }} صناديق</span>
                        </div>

                        <div class="mb-4">
                            <div class="mb-2 text-sm font-semibold text-slate-500">المعارض والمستودعات</div>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($branch->locations as $location)
                                    <span @class(['badge px-3 py-1', 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' => $location->type === 'showroom', 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300' => $location->type === 'warehouse'])>
                                        {{ \App\Models\Location::TYPES[$location->type] }}: {{ $location->name }} ({{ $location->code }})
                                    </span>
                                @endforeach
                            </div>
                        </div>

                        <div>
                            <div class="mb-2 text-sm font-semibold text-slate-500">الأقسام</div>
                            <div class="flex flex-wrap gap-2">
                                @forelse ($branch->departments as $department)
                                    <span class="badge border border-slate-200 px-3 py-1 dark:border-slate-700">{{ $department->name }} <span class="ms-1 text-slate-400">← {{ $department->location?->name }}</span></span>
                                @empty
                                    <span class="text-sm text-slate-400">لا توجد أقسام</span>
                                @endforelse
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="card text-sm text-slate-500">لا توجد فروع لهذا النشاط.</div>
                @endforelse
            </div>
        </section>
    @endforeach
</x-layouts.app>
