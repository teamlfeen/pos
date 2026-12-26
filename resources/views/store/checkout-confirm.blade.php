{{-- تأكيد الطلب (TAS-2789): الخطأ، والزر البارز، والموافقة، وشارات الثقة ووسائل الدفع، ونص التاجر تحت الزر --}}
<section class="co-confirm rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900" data-confirm-box>
    <input name="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true">
    {{-- الموافقة بالمتابعة بلا مربع اختيار (#88): الإشعار ظاهر قبل الزر، والخادم يبقى يشترطها --}}
    <input type="hidden" name="consent" value="1">
    <div id="err" class="co-error mb-3 hidden rounded-lg bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300" role="alert"></div>
    <button id="sendBtn" class="co-confirm-btn btn btn-primary w-full !py-3.5 text-base font-bold">{{ __('تأكيد الطلب') }}</button>
    <p class="mt-2 hidden text-center text-xs text-slate-500" data-send-why></p>
    {{-- الموافقة على الشروط والأحكام وسياسة الخصوصية (طلب حسن 03/12)، وتُفتحان في نافذة فوق الصفحة (store.legal-peek) --}}
    @php $legalEn = app()->isLocale('en'); $lk = 'underline underline-offset-2 hover:text-slate-900 dark:hover:text-white'; @endphp
    <p class="mt-3 text-xs leading-5 text-slate-500" data-consent-note>{!! __('بإتمام الطلب توافق على :terms و:privacy، ويستخدم :store اسمك وجوالك وعنوانك لتنفيذ الطلب والتواصل بشأنه فقط.', [
        // الشروط: سياسات المتجر إن نشرها التاجر، وإلا شروط المنصة
        'terms' => '<a class="'.$lk.'" href="'.e($policyOn ? \App\Support\StoreDomain::route('store.policies', $store->slug) : route($legalEn ? 'terms.en' : 'terms', [], false)).'" target="_blank" rel="noopener" data-legal-peek>'.e(__('الشروط والأحكام')).'</a>',
        'privacy' => '<a class="'.$lk.'" href="'.e(route($legalEn ? 'privacy.en' : 'privacy', [], false)).'" target="_blank" rel="noopener" data-legal-peek>'.e(__('سياسة الخصوصية')).'</a>',
        'store' => e($store->title())]) !!}</p>
    @include('store.legal-peek')
    @if ($co['trust'])
        <ul class="co-trust mt-4 grid gap-2 border-t border-slate-100 pt-4 text-xs text-slate-600 dark:border-slate-800 dark:text-slate-300" data-trust>
            <li class="flex items-center gap-2">{!! $ic($I['lock'], 'h-4 w-4 text-emerald-600') !!}{{ __('دفع آمن ومشفّر، ولا يحفظ المتجر بيانات بطاقتك') }}</li>
            <li class="flex items-center gap-2">{!! $ic($I['shield'], 'h-4 w-4 text-emerald-600') !!}{{-- غير المسجل في الضريبة يصدر «فاتورة» لا «فاتورة ضريبية» (BUG-4628) --}}{{ filled($store->establishment->vat_number) ? __('فاتورة ضريبية إلكترونية لكل طلب') : __('فاتورة إلكترونية لكل طلب') }}</li>
            @if ($policyOn)<li class="flex items-center gap-2">{!! $ic($I['return'], 'h-4 w-4 text-emerald-600') !!}<a class="underline" href="{{ \App\Support\StoreDomain::route('store.policies', $store->slug) }}" target="_blank">{{ __('سياسة الاستبدال والاسترجاع') }}</a></li>@endif
        </ul>
        @if ($payIcons)<div class="co-pay-logos mt-3 flex justify-center">@include('store.pay-icons', ['only' => $payIcons])</div>@endif
    @endif
    @if ($footnote)<p class="co-footnote mt-3 whitespace-pre-line text-center text-xs leading-5 text-slate-500" dir="auto" data-footnote>{{ $footnote }}</p>@endif
</section>
