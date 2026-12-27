{{-- رأس جدول المواد الخام: لا سعر بيع ولا باركود للخامة، والمهم نوعها ومورّدها وتكلفتها ورصيدها وقيمته وأين تُستخدم --}}
<tr>
    @if ($canStock)<th class="w-8"><input type="checkbox" class="size-4 align-middle" data-pick-all aria-label="{{ __('تحديد كل الخامات في الصفحة') }}"></th>@endif
    <th>{{ __('الخامة') }}</th><th>{{ __('النوع') }}</th><th>{{ __('المورد') }}</th>
    @if ($canCost)<th class="text-end">{{ __('التكلفة / الوحدة') }}</th>@endif
    @foreach ($locations as $location)
        <th class="whitespace-nowrap text-center">{{ $location->branch->code }}<div class="text-xs font-normal">{{ $location->name }}</div></th>
    @endforeach
    <th class="text-center">{{ __('الرصيد') }}</th>
    @if ($canCost)<th class="text-end">{{ __('القيمة') }}</th>@endif
    <th class="whitespace-nowrap">{{ __('تدخل في') }}</th><th></th>
</tr>
