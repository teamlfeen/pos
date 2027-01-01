@php
    use App\Models\Activity;
    use App\Models\Location;
    $isOwner = auth()->user()->isOwner();
    $est = $establishment;
    $sellsPos = \App\Platform\PosControls::sellsPos($est); // بلا محل لا عمود ولا بطاقة للصناديق (TAS-3927)
    $branchesAll = $branches; // نافذة القسم تختار الفرع منها
    // نافذة القسم: مواقع كل فرع (معارض ثم مستودعات) لبناء قائمة «المكان» حسب الفرع المختار
    $deptLocs = $branches->mapWithKeys(fn ($b) => [$b->id => $b->locations->sortBy('type')->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'type' => $l->type, 'active' => (bool) $l->is_active])->values()]);
    $locTypes = collect(Location::TYPES)->map(fn ($l) => __($l));
    // جدول الفروع: فلتر (بحث، نشاط، حالة) وترتيب بالأعمدة عبر رابط الصفحة
    $actById = $est->activities->keyBy('id');
    $cityOf = fn ($b) => ($b->address['city'] ?? null) ?: ($est->address['city'] ?? '');
    $rows = $branches->map(fn ($b) => [
        'b' => $b, 'name' => $b->name, 'code' => $b->code, 'city' => $cityOf($b), 'own_city' => filled($b->address['city'] ?? null),
        'activity' => $actById[$b->activity_id] ?? null, 'registers' => $b->cashRegisters->count(),
        'employees' => (int) ($employeeCounts[$b->id] ?? 0), 'locations' => $b->locations->count(), 'departments' => $b->departments->count(),
        'documents' => (int) ($docCounts[$b->id] ?? 0),
    ]);
    $q = trim((string) request('q'));
    $fAct = request('activity'); $fStatus = request('status');
    $rows = $rows->filter(fn ($r) => ($q === '' || collect([$r['name'], $r['code'], $r['city'], $r['b']->phone])->contains(fn ($v) => $v && mb_stripos($v, $q) !== false))
        && (! $fAct || ($fAct === 'none' ? ! $r['activity'] : (string) $r['b']->activity_id === (string) $fAct))
        && (! $fStatus || ($fStatus === 'active') === $r['b']->is_active));
    $sortable = ['name' => 'الفرع', 'code' => 'الرمز', 'city' => 'المدينة', 'registers' => 'الصناديق', 'employees' => 'الموظفون'];
    $sellsPos || $sortable = array_diff_key($sortable, ['registers' => 1]);
    $sort = array_key_exists(request('sort'), $sortable) ? request('sort') : 'code';
    $dir = request('dir') === 'desc' ? 'desc' : 'asc';
    $rows = $rows->sortBy(fn ($r) => $r[$sort], in_array($sort, ['registers', 'employees'], true) ? SORT_NUMERIC : SORT_NATURAL | SORT_FLAG_CASE, $dir === 'desc')->values();
    $sortUrl = fn ($k) => request()->fullUrlWithQuery(['sort' => $k, 'dir' => $sort === $k && $dir === 'asc' ? 'desc' : 'asc']);
    $filtered = $q !== '' || $fAct || $fStatus;
    $orphans = $branches->whereNull('activity_id')->isNotEmpty();
@endphp
<x-layouts.app :title="__('الفروع')">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <p class="max-w-2xl text-sm text-slate-500">{{ \App\Platform\PosControls::words(__('اضغط على الفرع لمعاينة بياناته وأقسامه ووثائقه وصناديقه ومواقعه وموظفيه.'), __('اضغط على الفرع لمعاينة بياناته وأقسامه ووثائقه ومواقعه وموظفيه.')) }}</p>
        @if ($isOwner)<button type="button" class="btn btn-primary" onclick='openForm("dlg-branch", {is_active: 1, site_type: "store"})'>+ {{ __('فرع') }}</button>@endif
    </div>

    <div @class(["mb-6 grid grid-cols-2 gap-3", "lg:grid-cols-4" => $sellsPos, "lg:grid-cols-3" => ! $sellsPos])>
        <x-stat :label="__('الفروع')" :value="$branches->count()" :hint="__(':n يعمل', ['n' => $branches->where('is_active', true)->count()])" />
        @if ($sellsPos)<x-stat :label="__('الصناديق')" :value="$branches->sum(fn ($b) => $b->cashRegisters->count())" :href="route('registers')" />@endif
        <x-stat :label="__('الموظفون')" :value="$employeeCounts->sum()" :hint="__('النشطون في الفروع')" />
        <x-stat :label="__('الوثائق')" :value="$docCounts->sum()" :href="route('structure').'#documents'" />
    </div>

    <div class="card min-w-0">
        <form method="GET" action="{{ route('branches.index') }}" class="mb-4 flex flex-wrap items-end gap-2" data-branch-filters>
            <div class="min-w-48 flex-1"><label class="label !text-xs">{{ __('بحث') }}</label><input name="q" value="{{ $q }}" class="input" placeholder="{{ __('الاسم، الرمز، المدينة، الجوال') }}"></div>
            <div><label class="label !text-xs">{{ __('النشاط') }}</label><select name="activity" class="input !w-48"><option value="">{{ __('الكل') }}</option>
                @foreach ($est->activities->groupBy('mode') as $mode => $acts)<optgroup label="{{ __(Activity::MODES[$mode] ?? $mode) }}">@foreach ($acts as $a)<option value="{{ $a->id }}" @selected((string) $fAct === (string) $a->id)>{{ $a->name }}</option>@endforeach</optgroup>@endforeach
                @if ($orphans)<option value="none" @selected($fAct === 'none')>{{ __('بدون نشاط') }}</option>@endif</select></div>
            <div><label class="label !text-xs">{{ __('الحالة') }}</label><select name="status" class="input !w-32"><option value="">{{ __('الكل') }}</option><option value="active" @selected($fStatus === 'active')>{{ __('يعمل') }}</option><option value="inactive" @selected($fStatus === 'inactive')>{{ __('موقوف') }}</option></select></div>
            <input type="hidden" name="sort" value="{{ request('sort') }}"><input type="hidden" name="dir" value="{{ request('dir') }}">
            <button class="btn btn-primary">{{ __('تطبيق') }}</button>
            @if ($filtered)<a href="{{ route('branches.index') }}" class="btn btn-ghost">{{ __('مسح') }}</a>@endif
            <div class="ms-auto" data-cols-slot="branches"></div>
        </form>

        <div class="relative overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
            <table class="table" data-cols="branches">
                <thead><tr>
                    @foreach (['name', 'code', 'city'] as $k)
                        <th data-col-label="{{ __($sortable[$k]) }}"><a href="{{ $sortUrl($k) }}" class="inline-flex items-center gap-1 hover:text-slate-900 dark:hover:text-white" @if ($sort === $k) aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif>{{ __($sortable[$k]) }}<span class="text-[10px] {{ $sort === $k ? '' : 'opacity-0' }}" aria-hidden="true">{{ $sort === $k && $dir === 'desc' ? '▼' : '▲' }}</span></a></th>
                    @endforeach
                    <th>{{ __('النشاط') }}</th>
                    @foreach (array_intersect(['registers', 'employees'], array_keys($sortable)) as $k)
                        <th class="text-center" data-col-label="{{ __($sortable[$k]) }}"><a href="{{ $sortUrl($k) }}" class="inline-flex items-center gap-1 hover:text-slate-900 dark:hover:text-white" @if ($sort === $k) aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif>{{ __($sortable[$k]) }}<span class="text-[10px] {{ $sort === $k ? '' : 'opacity-0' }}" aria-hidden="true">{{ $sort === $k && $dir === 'desc' ? '▼' : '▲' }}</span></a></th>
                    @endforeach
                    <th class="text-center" data-col-hidden>{{ __('المواقع') }}</th>
                    <th class="text-center" data-col-hidden>{{ __('الأقسام') }}</th>
                    <th class="text-center" data-col-hidden>{{ __('الوثائق') }}</th>
                    <th>{{ __('الحالة') }}</th>
                    <th class="w-px"><span class="sr-only">{{ __('إجراءات') }}</span></th>
                </tr></thead>
                <tbody>
                    @forelse ($rows as $r)
                        @php $b = $r['b']; @endphp
                        <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/40" data-branch-row="{{ $b->id }}" data-peek="{{ route('branches.show', $b) }}">
                            <td><div class="font-semibold">{{ $b->name }}@if (! in_array($b->site_type ?? 'store', ['store', 'cloud'], true)) <span class="badge ms-1 align-middle" data-site-type="{{ $b->site_type }}">{{ $b->siteTypeLabel() }}</span>@endif @foreach ($b->clubLabels() as $t) <span class="badge ms-1 align-middle" data-club-type>{{ $t }}</span>@endforeach</div>
                                {{-- قنوات البيع (TAS-3866) --}}
                                <div class="mt-1 flex flex-wrap gap-1" data-branch-channels="{{ implode(',', \App\Services\BranchChannels::effective($b)) }}">@foreach (\App\Services\BranchChannels::labels($b) as $l)<span class="rounded-full border border-slate-300 px-2 py-0.5 text-[11px] text-slate-600 dark:border-slate-700 dark:text-slate-300">{{ $l }}</span>@endforeach</div>@if ($b->phone)<div class="text-xs text-slate-500" dir="ltr" style="text-align:start">{{ $b->phone }}</div>@endif</td>
                            <td class="font-mono text-sm" dir="ltr" style="text-align:start">{{ $b->code }}</td>
                            <td>{{ $r['city'] ?: '—' }}@if ($r['city'] && ! $r['own_city'])<div class="text-xs text-slate-500">{{ __('عنوان المنشأة') }}</div>@endif</td>
                            <td>@if ($r['activity'])<div class="whitespace-nowrap font-medium">{{ $r['activity']->name }}</div><div class="text-xs text-slate-500">{{ $r['activity']->categoryLabel() }}</div>@else<span class="badge badge-warn">{{ __('بدون نشاط') }}</span>@endif</td>
                            @if ($sellsPos)<td class="text-center tabular-nums">{{ $r['registers'] }}</td>@endif
                            <td class="text-center tabular-nums">{{ $r['employees'] }}</td>
                            <td class="text-center tabular-nums">{{ $r['locations'] }}</td>
                            <td class="text-center tabular-nums">{{ $r['departments'] }}</td>
                            <td class="text-center tabular-nums">{{ $r['documents'] }}</td>
                            <td><span @class(['badge', 'badge-good' => $b->is_active, 'badge-bad' => ! $b->is_active])>{{ $b->is_active ? __('يعمل') : __('موقوف') }}</span></td>
                            <td class="whitespace-nowrap text-end">
                                @if ($isOwner)<button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" onclick='openForm("dlg-branch", {{ json_encode($b->formValues()) }}, "{{ route('manage.update', ['branch', $b->id]) }}")'>{{ __('تعديل') }}</button>@endif
                                <a href="{{ route('branches.show', $b) }}" class="btn btn-ghost !px-3 !py-1 text-sm" data-peek-link data-peek="{{ route('branches.show', $b) }}">{{ __('معاينة') }}</a>
                            </td>
                        </tr>
                    @empty
                        <x-empty-row cols="11" compact>{{ $filtered ? __('لا توجد فروع تطابق الفلتر.') : __('لا توجد فروع بعد.') }}</x-empty-row>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @include('branches._dialogs')
    @if (\App\Support\BranchBrand::enabled($establishment))@include('branches._brand-dialog')@endif
    <script>
        // تبويبات نافذة المعاينة: يُحفظ آخر تبويب، وبعد حفظ نافذة فُتحت من المعاينة تعود المعاينة نفسها على التبويب نفسه
        document.addEventListener('click', (e) => {
            const t = e.target.closest('[data-btab]');
            if (! t) return;
            const root = t.closest('[data-btabs]');
            root.querySelectorAll('[data-btab]').forEach((b) => { const on = b === t; b.setAttribute('aria-selected', on); b.classList.toggle('tab-on', on); });
            root.querySelectorAll('[data-bpanel]').forEach((p) => { p.hidden = p.dataset.bpanel !== t.dataset.btab; });
            sessionStorage.branchTab = t.dataset.btab;
        });
        new MutationObserver(() => {
            const root = document.querySelector('.pv-dlg [data-btabs]:not([data-ready])');
            if (! root) return;
            root.dataset.ready = '1';
            (root.querySelector(`[data-btab="${sessionStorage.branchTab}"]`) || root.querySelector('[data-btab]'))?.click();
        }).observe(document.body, { childList: true, subtree: true });
        document.addEventListener('submit', () => {
            const url = document.querySelector('.pv-dlg[open] [data-branch-peek]')?.dataset.branchPeek;
            if (url) sessionStorage.branchPeekReopen = url;
        }, true);
        addEventListener('DOMContentLoaded', () => {
            const open = new URLSearchParams(location.search).get('open');
            const url = sessionStorage.branchPeekReopen || (open ? @js(route('branches.index', [], false)) + '/' + encodeURIComponent(open) : null);
            delete sessionStorage.branchPeekReopen;
            if (url) window.peek.open(url);
        });
    </script>
    {{-- ?edit=<فرع> يفتح نافذة تعديله مباشرة (روابط «جاهزية المتجر»، TAS-3771) --}}
    @if ($isOwner && filled(request('edit')) && ($editB = $branches->firstWhere('public_id', (string) request('edit'))))
        <script>document.addEventListener('DOMContentLoaded', () => openForm('dlg-branch', {{ Illuminate\Support\Js::from($editB->formValues()) }}, @json(route('manage.update', ['branch', $editB->id]))));</script>
    @endif
</x-layouts.app>
