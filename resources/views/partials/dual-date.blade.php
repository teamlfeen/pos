{{-- تاريخ بالتقويم الميلادي أو الهجري (TAS-3052): <name>_cal = g|h، والميلادي <name>_g، والهجري <name>_hd/_hm/_hy.
     $name، $label، $years [من، إلى] للسنة الهجرية، و$locked نص يعرض قيمة ثابتة (من نفاذ) بدل الحقول.
     التسمية يليها مباشرة غلاف الحقول، فتظهر علامة * من CSS --}}
<div class="sm:col-span-2" data-dual-date="{{ $name }}">
    <label class="label" for="dd-{{ $name }}">{{ $label }}</label>
    @if ($locked ?? null)
        <p class="input bg-slate-50 dark:bg-slate-800/60" data-dd-locked>{{ $locked }} <span class="text-xs text-slate-500">· {{ __('من نفاذ') }}</span></p>
    @else
        <div class="flex flex-wrap items-center gap-2">
            <div class="flex shrink-0 gap-1.5" role="radiogroup" aria-label="{{ __('التقويم') }}">
                <label class="chip cursor-pointer"><input type="radio" name="{{ $name }}_cal" value="g" class="sr-only" checked> {{ __('ميلادي') }}</label>
                <label class="chip cursor-pointer"><input type="radio" name="{{ $name }}_cal" value="h" class="sr-only"> {{ __('هجري') }}</label>
            </div>
            <div class="min-w-48 flex-1" data-cal="g"><input type="date" id="dd-{{ $name }}" name="{{ $name }}_g" class="input" dir="ltr" required></div>
            <div class="grid min-w-64 flex-1 grid-cols-[4.5rem_1fr_5.5rem] gap-2" data-cal="h" hidden>
                <select name="{{ $name }}_hd" class="input" aria-label="{{ __('اليوم') }}" disabled required><option value="">{{ __('اليوم') }}</option>@for ($d = 1; $d <= 30; $d++)<option value="{{ $d }}">{{ $d }}</option>@endfor</select>
                <select name="{{ $name }}_hm" class="input" aria-label="{{ __('الشهر') }}" disabled required><option value="">{{ __('الشهر') }}</option>@foreach (\App\Support\Hijri::MONTHS as $i => $m)<option value="{{ $i + 1 }}">{{ $i + 1 }} · {{ __($m) }}</option>@endforeach</select>
                <select name="{{ $name }}_hy" class="input" aria-label="{{ __('السنة') }}" disabled required><option value="">{{ __('السنة') }}</option>@foreach (range($years[1], $years[0]) as $y)<option value="{{ $y }}">{{ $y }}</option>@endforeach</select>
            </div>
        </div>
    @endif
</div>
