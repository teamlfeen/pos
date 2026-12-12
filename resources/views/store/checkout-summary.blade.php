{{-- ملخص إتمام الطلب (TAS-2789): الشعار وصور المنتجات والإجمالي، والأسطر بتعديل الكمية، وكود الخصم، وتفاصيل الإجمالي.
     $collapsible: الأسطر خلف زر «تفاصيل الطلب» (تخطيط العمود الواحد) --}}
<section class="co-summary rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900" aria-labelledby="coSumTitle" data-summary-box>
    <div class="co-sum-head flex items-center gap-3">
        @if ($logo)<img src="{{ $logo }}" alt="" class="co-sum-logo h-12 w-12 shrink-0 rounded-full bg-white object-contain p-1 ring-1 ring-slate-200 dark:ring-slate-700">@endif
        <div class="min-w-0 flex-1">
            <h2 id="coSumTitle" class="text-lg font-bold">{{ __('ملخص الطلب') }}</h2>
            <div class="flex items-center gap-2">@if ($co['thumbs'])<span class="co-thumbs flex -space-x-2 rtl:space-x-reverse" data-thumbs></span>@endif<span class="text-xs text-slate-500" data-count-label></span></div>
        </div>
        <div class="text-end"><div class="text-xl font-extrabold tabular-nums" data-total-copy>0.00</div><div class="text-xs text-slate-500">{{ $cur }}</div></div>
    </div>
    @if ($collapsible)
        <button type="button" class="co-sum-toggle mx-auto mt-3 flex items-center gap-1 rounded-full border border-slate-200 px-4 py-1.5 text-sm font-medium hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800" aria-expanded="false" aria-controls="sumLines" data-sum-toggle>{{ __('تفاصيل الطلب') }}{!! $ic($I['chev'], 'co-chev h-4 w-4 transition') !!}</button>
    @endif
    <div class="co-sum-body">
        <div id="sumLines" @class(['hidden' => $collapsible, 'max-lg:hidden' => ! $collapsible])>
            <div id="lines" class="co-lines mt-3 max-h-80 divide-y divide-slate-100 overflow-y-auto dark:divide-slate-800" data-lines></div>
        </div>
        <div id="noLines" class="hidden py-4 text-center text-sm text-slate-500">{{ __('السلة فارغة.') }} <a class="underline" href="{{ \App\Support\StoreDomain::route('store.products', $store->slug) }}">{{ __('تسوّق الآن') }}</a></div>
        @if ($hasCodes)
            <details class="co-coupon mt-3 rounded-xl border border-dashed border-slate-300 px-3 py-2 dark:border-slate-700" data-coupon>
                <summary class="flex cursor-pointer list-none items-center gap-2 text-sm font-medium [&::-webkit-details-marker]:hidden">{!! $ic($I['tag'], 'h-4 w-4 text-slate-500') !!}<span class="flex-1">{{ __('لديك كود خصم؟') }}</span><span class="font-mono text-xs text-emerald-700 dark:text-emerald-400" data-code-applied></span>{!! $ic($I['chev'], 'h-4 w-4 text-slate-400') !!}</summary>
                <div class="mt-2"><label class="label" for="c-code">{{ __('كود الخصم') }}</label>
                    <div class="flex gap-2"><input id="c-code" class="input font-mono uppercase tracking-wider" dir="ltr" maxlength="40" autocomplete="off" placeholder="WINTER25"><button type="button" id="codeBtn" class="btn btn-ghost shrink-0">{{ __('تطبيق') }}</button></div>
                    <p id="codeMsg" class="mt-1 hidden text-xs" role="status" aria-live="polite"></p>
                </div>
            </details>
        @endif
        @if ($referral)
            {{-- بطاقة عميل أو رمز إحالة (TAS-2974): تصوير البطاقة أو رفع صورتها أو كتابة رقمها، فتذهب مكافأة الطلب لصاحبها --}}
            <details class="co-coupon mt-3 rounded-xl border border-dashed border-slate-300 px-3 py-2 dark:border-slate-700" data-ref-box @if ($referral['code']) open @endif>
                <summary class="flex cursor-pointer list-none items-center gap-2 text-sm font-medium [&::-webkit-details-marker]:hidden">{!! $ic($I['idcard'], 'h-4 w-4 text-slate-500') !!}<span class="flex-1">{{ __('لديك بطاقة عميل أو رمز إحالة؟') }}</span><span class="truncate text-xs text-emerald-700 dark:text-emerald-400" data-ref-applied>{{ $referral['name'] }}</span>{!! $ic($I['chev'], 'h-4 w-4 text-slate-400') !!}</summary>
                <div class="mt-2">
                    <p class="mb-2 text-xs text-slate-500">{{ __('صوّر بطاقة صديقك أو ارفع صورتها، فيكسب صاحبها نقاط هذا الطلب.') }}</p>
                    <label class="label" for="c-ref">{{ __('رقم البطاقة أو رمز الإحالة') }}</label>
                    <div class="flex gap-2"><input id="c-ref" class="input font-mono uppercase tracking-wider" dir="ltr" maxlength="200" autocomplete="off" placeholder="C-0012" value="{{ $referral['code'] }}" data-cam-scan="fill"><button type="button" id="refBtn" class="btn btn-ghost shrink-0">{{ __('تطبيق') }}</button></div>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <button type="button" class="btn btn-ghost !px-3 !py-1.5 text-sm" data-ref-cam>{!! $ic($I['cam'], 'h-4 w-4') !!}{{ __('تصوير البطاقة') }}</button>
                        <label class="btn btn-ghost cursor-pointer !px-3 !py-1.5 text-sm">{!! $ic($I['img'], 'h-4 w-4') !!}{{ __('رفع صورة البطاقة') }}<input type="file" accept="image/*" class="sr-only" data-ref-file></label>
                    </div>
                    <p id="refMsg" @class(['mt-2 text-xs', 'text-emerald-700 dark:text-emerald-400' => $referral['message'], 'hidden' => ! $referral['message']]) role="status" aria-live="polite">{{ $referral['message'] }}</p>
                </div>
            </details>
        @endif
    </div>
    <dl class="co-totals mt-4 space-y-1.5 border-t border-slate-200 pt-3 text-sm dark:border-slate-800">
        <div class="flex justify-between"><dt class="text-slate-500">{{ __('المنتجات') }}</dt><dd id="tSub" class="tabular-nums">0.00</dd></div>
        <div id="tSaveRow" class="hidden justify-between text-emerald-700 dark:text-emerald-400"><dt>{{ __('وفّرت بالعروض') }}</dt><dd id="tSave" class="tabular-nums"></dd></div>
        <div id="tDelRow" class="hidden justify-between"><dt class="text-slate-500">{{ __('التوصيل') }}</dt><dd id="tDel" class="tabular-nums"></dd></div>
        <div class="co-grand flex items-baseline justify-between border-t border-slate-200 pt-2 text-lg font-bold dark:border-slate-800"><dt>{{ __('الإجمالي') }}</dt><dd><span id="tTotal" class="tabular-nums">0.00</span> <span class="text-xs font-normal text-slate-500">{{ $cur }}</span></dd></div>
        <div id="tBalRow" class="hidden justify-between text-emerald-700 dark:text-emerald-400" data-balance-row><dt>{{ __('من رصيدك') }}</dt><dd id="tBal" class="tabular-nums" dir="ltr"></dd></div>
        <div id="tRestRow" class="hidden justify-between font-semibold"><dt>{{ __('المتبقي') }}</dt><dd id="tRest" class="tabular-nums"></dd></div>
        <div id="tNowRow" class="hidden justify-between font-semibold" data-pay-now><dt>{{ __('تدفع الآن (عربون)') }}</dt><dd id="tNow" class="tabular-nums"></dd></div>
        <div id="tLaterRow" class="hidden justify-between text-slate-500"><dt>{{ __('عند الاستلام') }}</dt><dd id="tLater" class="tabular-nums"></dd></div>
        <div id="tVatRow" class="hidden justify-between text-xs text-slate-500"><dt>{{ __('شامل ضريبة القيمة المضافة') }}</dt><dd id="tVat" class="tabular-nums"></dd></div>
        <div id="tHint" class="hidden rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300"></div>
    </dl>
</section>
