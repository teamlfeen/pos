{{-- محرر حقول طريقة الدفع أو مرفقاتها ($part = fields|attachments) لأنواع $types: لكل بند «لا يُطلب / اختياري / إجباري».
     مع أكثر من نوع يظهر بند النوع المختار فقط (data-req-types)، و$inherit يضيف «حسب إعداد النوع» فيُعطّل البنود. --}}
@php
    use App\Services\PaymentMethods as PM;
    $catalog = $part === 'fields' ? PM::FIELDS : PM::ATTACHMENTS;
    $allowed = $part === 'fields' ? PM::TYPE_FIELDS : PM::TYPE_ATTACHMENTS;
    $rows = collect($catalog)->keys()->filter(fn ($k) => collect($types)->contains(fn ($t) => in_array($k, $allowed[$t], true)));
@endphp
<div class="space-y-2 sm:col-span-2" data-req-editor>
    @if ($inherit ?? false)
        <label class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700"><input type="hidden" name="req[inherit]" value="0"><input type="checkbox" name="req[inherit]" value="1" checked data-req-inherit data-on-open> <span><b>{{ __('حسب إعداد النوع') }}</b> <span class="text-xs text-slate-500">{{ __('ألغِ التحديد لتخصيص هذه الطريقة') }}</span></span></label>
    @endif
    <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-700 [form:has([data-req-inherit]:checked)_&]:pointer-events-none [form:has([data-req-inherit]:checked)_&]:opacity-50">
        @foreach ($rows as $key)
            <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2" data-req-types="{{ collect($types)->filter(fn ($t) => in_array($key, $allowed[$t], true))->implode(' ') }}">
                <span class="text-sm font-medium">
                    @if ($key === 'reference')
                        @foreach ($types as $t)<span data-req-types="{{ $t }}">{{ __(PM::REFERENCE_LABELS[$t]) }}</span>@endforeach
                    @else{{ __($part === 'fields' ? $catalog[$key][0] : $catalog[$key]) }}@endif
                </span>
                <div class="grid grid-cols-3 gap-1 rounded-xl bg-slate-100 p-1 text-xs dark:bg-slate-800" role="radiogroup" aria-label="{{ __($part === 'fields' ? ($catalog[$key][0]) : $catalog[$key]) }}">
                    <label class="pk-seg"><input type="radio" name="req[{{ $part }}][{{ $key }}]" value="" class="sr-only" checked><span class="!px-2.5 !py-1.5">{{ __('لا يُطلب') }}</span></label>
                    <label class="pk-seg"><input type="radio" name="req[{{ $part }}][{{ $key }}]" value="optional" class="sr-only"><span class="!px-2.5 !py-1.5">{{ __('اختياري') }}</span></label>
                    <label class="pk-seg"><input type="radio" name="req[{{ $part }}][{{ $key }}]" value="required" class="sr-only"><span class="!px-2.5 !py-1.5">{{ __('إجباري') }}</span></label>
                </div>
            </div>
        @endforeach
    </div>
    <p class="text-xs text-slate-500">{{ $part === 'fields' ? __('تظهر الحقول المطلوبة في نافذة الدفع بنقطة البيع وفي السندات وتطبيق الموظف، والإجباري لا تُحفظ الدفعة بدونه.') : __('صورة أو PDF حتى 5 ميجابايت، وتظهر مع الدفعة في الفاتورة وسجل الحركات.') }}</p>
</div>
