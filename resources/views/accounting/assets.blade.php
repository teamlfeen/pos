@php use App\Models\FixedAsset; $fmt = fn ($v) => number_format((float) $v, 2); @endphp
<x-layouts.app title="الأصول الثابتة" subtitle="سجل الأصول وإهلاكها الشهري بالقسط الثابت، والبيع والإتلاف — وتُقيَّد كلها تلقائيًا">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-asset'); faPlan()">+ أصل ثابت</button>
    </x-slot:actions>
    @include('accounting._tabs')

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="تكلفة الأصول القائمة" :value="$stats['cost']" money :hint="$stats['count'].' أصل'" />
        <x-stat label="مجمع الإهلاك" :value="$stats['accumulated']" money />
        <x-stat label="القيمة الدفترية" :value="$stats['book']" money />
        <x-stat label="الإهلاك الشهري" :value="$stats['monthly']" money :hint="$lastRun ? 'آخر ترحيل '.$lastRun : 'لم يُرحَّل إهلاك بعد'" :tone="$stats['pending'] ? 'warn' : null" />
    </div>

    <div class="grid gap-4 2xl:grid-cols-4">
        <div class="2xl:col-span-3">
            <form method="GET" class="card mb-4 flex flex-wrap items-end gap-2 !p-3">
                @if (request('branch'))<input type="hidden" name="branch" value="{{ request('branch') }}">@endif
                <div><label class="label !text-xs" for="f-st">الحالة</label><select id="f-st" name="status" class="input !w-40">@foreach (['active' => 'قيد الاستخدام', 'disposed' => 'مستبعدة', 'all' => 'الكل'] as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach</select></div>
                <div><label class="label !text-xs" for="f-cat">الفئة</label><select id="f-cat" name="category" class="input !w-48"><option value="">الكل</option>@foreach (FixedAsset::CATEGORIES as $k => [$l])<option value="{{ $k }}" @selected(request('category') === $k)>{{ $l }}</option>@endforeach</select></div>
                <button class="btn btn-primary">عرض</button>
            </form>
            <div class="card overflow-x-auto !p-0">
                <table class="table">
                    <thead><tr><th>الأصل</th><th>الفئة</th><th>الموقع</th><th class="text-end">التكلفة</th><th class="text-end">مجمع الإهلاك</th><th class="text-end">القيمة الدفترية</th><th class="text-end">شهريًا</th><th>الحالة</th></tr></thead>
                    <tbody>
                    @forelse ($assets as $a)
                        <tr>
                            <td class="min-w-48"><a href="{{ route('accounting.assets.show', $a) }}" class="font-semibold hover:underline">{{ $a->name }}</a><div class="text-xs text-slate-500"><bdi dir="ltr">{{ $a->code }}</bdi> · <bdi dir="ltr">{{ $a->acquired_on->toDateString() }}</bdi></div></td>
                            <td class="whitespace-nowrap text-sm">{{ $a->categoryLabel() }}<div class="text-xs text-slate-500">{{ $a->useful_life_months }} شهر</div></td>
                            <td class="min-w-32 text-sm">{{ $a->department?->name ?? $a->branch?->name ?? 'المنشأة' }}@if ($a->department)<div class="text-xs text-slate-500">{{ $a->branch?->name }}</div>@endif</td>
                            <td class="whitespace-nowrap text-end tabular-nums">{{ $fmt($a->cost) }}</td>
                            <td class="whitespace-nowrap text-end tabular-nums">{{ $fmt($a->accumulated()) }}</td>
                            <td class="whitespace-nowrap text-end font-semibold tabular-nums">{{ $fmt($a->status === 'disposed' ? 0 : $a->bookValue()) }}</td>
                            <td class="whitespace-nowrap text-end tabular-nums text-slate-500">{{ $a->status === 'active' && ! $a->fullyDepreciated() ? $fmt($a->monthly()) : '—' }}</td>
                            <td class="whitespace-nowrap"><span class="{{ $a->statusBadge() }}">{{ $a->statusLabel() }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-10 text-center text-slate-500">لا توجد أصول. أضف الأثاث والأجهزة والسيارات والديكورات لكي تُحتسب في الميزانية ويُوزَّع إهلاكها على الأقسام.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card h-fit">
            <h2 class="mb-1 font-bold">ترحيل الإهلاك</h2>
            <p class="mb-3 text-xs text-slate-500">يُرحِّل كل شهر غير مُرحَّل حتى الشهر المختار بقيد واحد لكل شهر (مصروف الإهلاك / مجمع الإهلاك) موزّع على الأقسام.</p>
            <form method="POST" action="{{ route('accounting.assets.depreciate') }}" class="flex items-end gap-2">@csrf
                <div class="flex-1 sm:max-w-xs"><label class="label !text-xs" for="dep-month">حتى شهر</label><input id="dep-month" name="month" type="month" value="{{ $month }}" max="{{ $month }}" class="input" required></div>
                <button class="btn btn-primary">ترحيل</button>
            </form>
            @if ($stats['pending'])<p class="mt-2 text-xs text-amber-600 dark:text-amber-400">يوجد {{ $stats['pending'] }} شهر لم يُرحَّل إهلاكه.</p>@endif
            <div class="mt-4 divide-y divide-slate-100 text-sm dark:divide-slate-800">
                @forelse ($runs as $r)
                    <div class="flex items-center justify-between gap-2 py-2">
                        <div><div class="font-medium">{{ $r->monthLabel() }}</div>@if ($r->entry)<a href="{{ route('accounting.entries.show', $r->entry) }}" class="text-xs text-slate-500 hover:underline" dir="ltr">{{ $r->entry->number }}</a>@endif</div>
                        <div class="flex items-center gap-2">
                            <b class="tabular-nums">{{ $fmt($r->total) }}</b>
                            @if ($loop->first)
                                <form method="POST" action="{{ route('accounting.assets.runs.destroy', $r) }}" onsubmit="return confirm('حذف ترحيل إهلاك {{ $r->monthLabel() }}؟')">@csrf @method('DELETE')<button class="text-xs text-rose-600 hover:underline" aria-label="حذف ترحيل {{ $r->monthLabel() }}">حذف</button></form>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="py-3 text-center text-slate-500">لا يوجد ترحيل بعد.</p>
                @endforelse
            </div>
        </div>
    </div>

    @include('accounting._asset-form')
</x-layouts.app>
