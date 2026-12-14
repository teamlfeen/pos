{{-- قبل الحفظ (TAS-3498): ما يُضاف إلى الفاتورة القادمة إن زاد العدد على المشمول أثناء الفترة المدفوعة (عند الإضافة فقط) --}}
@php $extraCharge = auth()->user()?->establishment_id ? \App\Platform\ExtraCharges::preview(auth()->user()->establishment_id, $kind) : null; @endphp
@if ($extraCharge > 0)
    <p class="rounded-lg bg-slate-100 px-3 py-2 text-sm sm:col-span-2 dark:bg-slate-800" data-when="_method=POST" data-extra-charge>{{ __('سيُضاف :amount ريال إلى فاتورتك القادمة عن المدة المتبقية من اشتراكك، لأن العدد يزيد على المشمول.', ['amount' => number_format($extraCharge, 2)]) }}</p>
@endif
