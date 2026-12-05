{{-- جدول دليل المقاسات (TAS-2872): عناوين القوالب الجاهزة تُترجم ونص التاجر يبقى كما هو، وأعمدة القياس تحمل قيمتها بالسنتيمتر في data-cm ليحوّلها مبدّل الوحدة إلى إنش --}}
<div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700">
    <table class="w-full text-center text-xs tabular-nums sm:text-sm" data-guide-table>
        <thead class="bg-slate-50 dark:bg-slate-800/60">
            <tr>
                @foreach ($guide['cols'] as $i => $c)
                    <th scope="col" class="px-1.5 py-2 font-bold leading-tight sm:px-3">{{ __($c) }}@if (in_array($i, $guide['measure'] ?? [], true)) <span class="text-xs font-normal text-slate-500" data-unit>({{ __('سم') }})</span>@endif</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($guide['rows'] as $r)
                <tr class="border-t border-slate-100 dark:border-slate-800">
                    @foreach ($guide['cols'] as $i => $c)
                        @if ($i === 0)
                            <th scope="row" class="whitespace-nowrap px-1.5 py-2 font-bold sm:px-3">{{ $r[$i] ?? '' }}</th>
                        @else
                            <td class="whitespace-nowrap px-1.5 py-2 sm:px-3" @if (in_array($i, $guide['measure'] ?? [], true)) data-cm="{{ $r[$i] ?? '' }}" @endif>{{ $r[$i] ?? '' }}</td>
                        @endif
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@if (! empty($guide['note']))<p class="mt-3 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ __($guide['note']) }}</p>@endif
