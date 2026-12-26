{{--
    عناصر الفاتورة وترتيبها في نافذة القالب: قائمة الأقسام لكل مجموعة (A4 والحراري) تُسحب أو تُنقل بالسهمين، ولكل قسم مربع إظهاره
    وحقوله الاختيارية، و«عكس الجهتين» للأقسام ذات الجهتين في A4. الإلزامي نظامًا (PrintTemplates::BLOCKS) يُنقل ولا يُخفى.
    القائمة غير الظاهرة لنوع الطباعة الحالي تُعطَّل حقولها (tplSync) فلا تُرسل.
--}}
@php use App\Support\PrintTemplates as PT; $taxFree ??= PT::taxFree($est); @endphp
<input type="hidden" name="layout" value="1">
<div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
    <div class="mb-3">
        <div class="text-sm font-bold">{{ __('عناصر الفاتورة وترتيبها') }}</div>
        <p class="mt-0.5 text-xs text-slate-500">{{ $taxFree ? __('اسحب القسم أو انقله بالسهمين، واضغط على الحقل لإخفائه أو إظهاره. الأقسام الأساسية لا تُخفى.') : __('اسحب القسم أو انقله بالسهمين، واضغط على الحقل لإخفائه أو إظهاره. الأقسام الإلزامية تشترطها هيئة الزكاة فلا تُخفى.') }}</p>
    </div>
    <div data-only="a4" class="mb-3">
        <label class="label">{{ __('أعمدة رأس الصفحة') }}</label>
        <select name="header" class="input">@foreach (PT::HEADERS as $v => $l)<option value="{{ $v }}">{{ __($l) }}</option>@endforeach</select>
    </div>
    @foreach (array_keys(PT::BLOCKS) as $g) @php $blocks = PT::blocks($g, $taxFree); @endphp
        <ol class="space-y-1.5" data-only="{{ $g }}" data-layout="{{ $g }}">
            @foreach ($blocks as $k => [$label, $locked])
                @php $fields = array_filter(PT::FIELDS[$g], fn ($f) => $f[1] === $k); @endphp
                <li class="rounded-lg border border-slate-200 bg-white p-2 dark:border-slate-700 dark:bg-slate-900" data-block="{{ $k }}" draggable="true">
                    <input type="hidden" name="order[]" value="{{ $k }}">
                    <div class="flex items-center gap-1.5">
                        <span class="cursor-grab select-none px-0.5 text-slate-400" aria-hidden="true">⠿</span>
                        <label class="flex min-w-0 flex-1 items-center gap-2 text-sm font-medium">
                            <input type="checkbox" name="show[]" value="{{ $k }}" checked @if ($locked) disabled data-locked @endif>
                            <span class="truncate">{{ __($label) }}</span>
                        </label>
                        @if ($locked)<span class="shrink-0 rounded-full bg-slate-100 px-1.5 py-0.5 text-[11px] text-slate-500 dark:bg-slate-800 dark:text-slate-400" title="{{ $taxFree ? __('أساس كل فاتورة') : __('بيانات تشترطها هيئة الزكاة في الفاتورة الضريبية') }}">{{ $taxFree ? __('أساسي') : __('إلزامي') }}</span>@endif
                        @if ($g === 'a4' && in_array($k, PT::SWAPPABLE, true))
                            <label class="shrink-0 cursor-pointer rounded-full border border-slate-200 px-2 py-0.5 text-[11px] has-[:checked]:border-slate-900 has-[:checked]:font-bold dark:border-slate-700 dark:has-[:checked]:border-white" title="{{ __('عكس الجهتين') }}"><input type="checkbox" name="swap[]" value="{{ $k }}" class="sr-only">⇄ {{ __('عكس') }}</label>
                        @endif
                        <button type="button" class="act !size-7 shrink-0" data-move="-1" aria-label="{{ __('إلى الأعلى') }}" title="{{ __('إلى الأعلى') }}">↑</button>
                        <button type="button" class="act !size-7 shrink-0" data-move="1" aria-label="{{ __('إلى الأسفل') }}" title="{{ __('إلى الأسفل') }}">↓</button>
                    </div>
                    @if ($fields)
                        <div class="mt-1.5 flex flex-wrap gap-1 ps-6">
                            @foreach ($fields as $fk => [$fl])
                                <label class="chip cursor-pointer !py-0.5 text-xs has-[:not(:checked)]:line-through has-[:not(:checked)]:opacity-60"><input type="checkbox" name="show[]" value="{{ $fk }}" checked class="sr-only">{{ __($fl) }}</label>
                            @endforeach
                        </div>
                    @endif
                </li>
            @endforeach
        </ol>
    @endforeach
</div>
