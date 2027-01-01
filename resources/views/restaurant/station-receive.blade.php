{{-- طريقة استلام قسم المطبخ (TAS-2886): الشاشة أو الطابعة أو الاثنان، والطابعة من «الطابعات» --}}
<fieldset class="sm:col-span-2">
    <legend class="label">{{ __('وجهة التذاكر') }}</legend>
    <div class="grid gap-2 sm:grid-cols-3">
        @foreach (\App\Services\Printing::RECEIVE as $k => $l)
            <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-slate-100 dark:has-[:checked]:ring-slate-100">
                <input type="radio" name="receive" value="{{ $k }}" data-receive-pick data-on-open onchange="syncReceive(this.form)" @checked($k === 'screen')> {{ __($l) }}
            </label>
        @endforeach
    </div>
</fieldset>
<div class="sm:col-span-2" data-receive-printer hidden>
    <label class="label" for="{{ $prefix }}-printer">{{ __('الطابعة') }}</label>
    @if ($printers->isEmpty())
        <select id="{{ $prefix }}-printer" name="printer_id" class="input" disabled><option value="">{{ __('لا توجد طابعات بعد') }}</option></select>
        <p class="mt-1 text-xs text-amber-700 dark:text-amber-400">{{ __('أضف طابعة المطبخ أولًا من') }} <a href="{{ route('printers.index') }}" class="font-semibold underline">{{ __('الطابعات') }}</a>.</p>
    @else
        <select id="{{ $prefix }}-printer" name="printer_id" class="input">
            <option value="">{{ __('اختر الطابعة') }}</option>
            @foreach ($printers as $p)<option value="{{ $p->id }}">{{ $p->name }} · {{ __(\App\Models\Printer::CONNECTIONS[$p->connection]) }}@if ($p->branch) · {{ $p->branch->name }}@endif</option>@endforeach
        </select>
        <p class="mt-1 text-xs text-slate-500">{{ __('طابعة الشبكة يطبع عليها أي جهاز في الفرع فيه وسيط الطباعة، ولو لم تكن شاشة المطبخ مفتوحة. «الطابعة» وحدها لا تُظهر التذكرة في شاشة المطبخ.') }}</p>
    @endif
</div>
