{{-- خطة الإعداد المقترحة من وصف المالك (SetupAdvisor): ما سنجهّزه ولماذا، والأنشطة القريبة للاختيار --}}
@if ($s['plan'])
    <p class="text-sm font-bold">{{ __('ما سنجهّزه لمتجرك') }}</p>
    <ul class="mt-2 space-y-2 text-sm">
        @foreach ($s['plan'] as $p)
            <li class="flex items-start gap-2">
                <svg class="mt-0.5 size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                <span class="min-w-0">
                    <span class="font-semibold">{{ $p['title'] }}</span>
                    @if (filled($p['detail'] ?? null))<span class="text-slate-500"> — {{ $p['detail'] }}</span>@endif
                    @if (filled($p['why'] ?? null))<span class="ms-1 whitespace-nowrap text-xs text-slate-400">{{ __('من وصفك: «:w»', ['w' => $p['why']]) }}</span>@endif
                </span>
            </li>
        @endforeach
    </ul>
    <p class="mt-3 text-xs text-slate-500">{{ __('راجع الاختيارات أدناه وعدّلها إن شئت، ثم أنشئ المتجر.') }}</p>
@else
    <p class="text-sm text-slate-500">{{ __('لم نتعرف على النشاط من الوصف، فاختره من القائمة أو أضف تفاصيل: ماذا تبيع، ومن أين، وكيف يصل للعميل.') }}</p>
@endif
@if (count($s['kinds']) > 1)
    <div class="mt-3 flex flex-wrap items-center gap-2">
        <span class="text-xs text-slate-500">{{ __('أنشطة قريبة:') }}</span>
        @foreach ($s['kinds'] as $k)
            <button type="button" class="badge cursor-pointer" data-pick-kind="{{ $k['kind'] }}" data-pick-mode="{{ $k['mode'] }}">{{ $k['label'] }}</button>
        @endforeach
    </div>
@endif
