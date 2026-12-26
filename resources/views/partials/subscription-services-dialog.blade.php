{{-- تعديل خدمات الاشتراك (TAS-3498): الإضافة أثناء الفترة المدفوعة يُضاف فرقها بنسبة المدة المتبقية إلى الفاتورة القادمة --}}
@php
    $picked = old('services', $sub->services ?? \App\Platform\ServicePricing::suggest($sub->establishment->business_mode, $sub->establishment->branches()->where('site_type', 'cloud')->exists() ? 'online' : 'shop'));
    $svcCycle = in_array($sub->cycle, \App\Platform\ServicePricing::CYCLES, true) ? $sub->cycle : 'yearly';
    $unified = \App\Platform\ServicePricing::unified(); // TAS-3635: كل الخدمات ضمن السعر الأساسي
@endphp
<dialog id="dlg-services" class="m-auto w-full max-w-2xl overflow-hidden rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="dlg-services-title">
    <form method="POST" action="{{ route('subscription.services') }}" class="flex max-h-[90dvh] flex-col" onsubmit="if (!this.querySelector('[name=&quot;services[]&quot;]:checked')) { event.preventDefault(); window.toast(@js(__('اختر خدمة واحدة على الأقل.')), 'error'); }">
        @csrf @method('PUT')
        <div class="flex items-start justify-between gap-3 border-b border-slate-200 p-5 dark:border-slate-800">
            <h2 id="dlg-services-title" class="text-lg font-bold">{{ __('خدماتك') }}</h2>
            <button type="button" class="grid size-8 shrink-0 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
        </div>
        <div class="grid gap-3 overflow-y-auto p-5 sm:grid-cols-3">
            @foreach ($coreServices as $svc)
                <label class="flex cursor-pointer flex-col rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white">
                    <span class="flex items-center gap-2 font-bold"><input type="checkbox" name="services[]" value="{{ $svc->key }}" @checked(in_array($svc->key, (array) $picked, true))> {{ $svc->label() }}</span>
                    <span class="mt-1 flex-1 text-xs text-slate-500">{{ $svc->label('description') }}</span>
                    @if ($unified)
                        <span class="mt-2 text-xs text-slate-500">{{ __('ضمن السعر الأساسي') }}</span>
                    @else
                    <span class="mt-2 text-sm"><bdi class="font-bold">{{ number_format($svc->price($svcCycle), 2) }}</bdi> <x-sar /> {{ $svcCycle === 'yearly' ? __('سنويًا') : __('شهريًا') }}</span>
                    <span class="text-xs text-slate-500">{{ $svc->priceNote($svcCycle) }}</span>
                    @endif
                </label>
            @endforeach
            @error('services')<p class="text-sm text-red-600 sm:col-span-3">{{ $message }}</p>@enderror
            <p class="text-xs text-slate-500 sm:col-span-3" data-services-note>
                @if ($unified)
                    {{ ! $sub->services ? __('ينتقل اشتراكك إلى السعر الأساسي الموحد من دفعتك القادمة، وكل الخدمات ضمنه.') : __('كل الخدمات ضمن السعر الأساسي، فاختيارها لا يغيّر سعرك.') }}
                @elseif (! $sub->services)
                    {{ __('ينتقل اشتراكك إلى التسعير حسب الخدمة، ويُطبّق السعر الجديد من دفعتك القادمة.') }}
                @elseif ($remaining !== null)
                    {{ __('إضافة خدمة الآن يضيف فرق سعرها عن المدة المتبقية (:pct% من الفترة) إلى فاتورتك القادمة، والإزالة تخفض سعر التجديد القادم.', ['pct' => min(100, (int) round($remaining * 100))]) }}
                @else
                    {{ __('يُطبّق السعر الجديد على دفعتك القادمة.') }}
                @endif
                @unless ($unified){{ __('خصم الجمع: خدمتان :two%، وثلاث :three%.', ['two' => rtrim(rtrim(number_format(\App\Platform\ServicePricing::bundlePct(2), 1), '0'), '.'), 'three' => rtrim(rtrim(number_format(\App\Platform\ServicePricing::bundlePct(3), 1), '0'), '.')]) }}@endunless
            </p>
        </div>
        <div class="flex justify-end gap-2 border-t border-slate-200 p-4 dark:border-slate-800">
            <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('رجوع') }}</button>
            <button class="btn btn-primary" data-save-services>{{ __('حفظ') }}</button>
        </div>
    </form>
</dialog>
@if ($errors->has('services'))<script>document.getElementById('dlg-services').showModal()</script>@endif
