{{--
    اختيار المتغير بصف لكل خيار (TAS-2872): اللون بصورته، والمقاس بأزراره بترتيبه القياسي. يرسمها الخادم، ويحدّث VariantPicker
    الحالة: المختار، والنافد مشطوب، والتركيبة غير الموجودة باهتة، و«آخر قطعة». $rows = [{name, values, swatches: {قيمة: رابط}}]
--}}
@php $guideRow = $guide ? ($rows->search(fn ($r) => preg_match('/مقاس|المقاس|العمر|الطول|size|age/iu', $r['name'])) ?: $rows->count() - 1) : -1; @endphp
<div class="space-y-5" data-opt-picker>
    @foreach ($rows as $i => $row)
        @php $id = 'opt'.($prefix ?? '').$i; @endphp
        <div data-opt-row="{{ $row['name'] }}">
            <div class="mb-2 flex items-center justify-between gap-3">
                <div class="text-sm font-bold" id="{{ $id }}">{{ $row['name'] }}: <span class="font-normal text-slate-500" data-opt-sel>{{ $selVals[$row['name']] ?? '' }}</span></div>
                @if ($i === $guideRow)
                    <button type="button" class="inline-flex items-center gap-1 text-sm font-medium underline underline-offset-4" data-open-guide>
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 7h18v10H3zM7 7v4M11 7v6M15 7v4M19 7v6"/></svg>{{ __('دليل المقاسات') }}
                    </button>
                @endif
            </div>
            <div class="flex flex-wrap gap-2" role="radiogroup" aria-labelledby="{{ $id }}">
                @foreach ($row['values'] as $val)
                    @php $sw = $row['swatches'][$val] ?? null; @endphp
                    <button type="button" role="radio" data-opt-name="{{ $row['name'] }}" data-opt-val="{{ $val }}" aria-checked="{{ ($selVals[$row['name']] ?? null) === $val ? 'true' : 'false' }}"
                        class="{{ $sw ? 'inline-flex items-center gap-2 !py-1 !ps-1' : 'min-w-12' }} rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium transition aria-checked:border-slate-900 aria-checked:bg-slate-900 aria-checked:text-white dark:border-slate-700 dark:aria-checked:border-white dark:aria-checked:bg-white dark:aria-checked:text-slate-900 data-[out]:text-slate-400 data-[out]:line-through data-[none]:border-dashed data-[none]:opacity-40 aria-checked:data-[out]:text-slate-300">@if ($sw)<img src="{{ $sw }}" alt="" loading="lazy" class="h-9 w-9 rounded-lg bg-white object-contain">@endif<span>{{ $val }}</span></button>
                @endforeach
            </div>
        </div>
    @endforeach
    @if ($lastPiece ?? true)<p class="hidden text-sm font-bold text-amber-600" data-last-piece>{{ __('آخر قطعة — اطلبها قبل نفادها') }}</p>@endif
</div>
