{{-- خريطة OpenStreetMap المضمّنة لتحديد العنوان الوطني بلا مفتاح Google (address-map.js): يفتحها زر onclick="addressMap(this)" في النموذج نفسه،
     وتعبّئ الحقول ذات data-addr. تُستعمل في عنوان العميل (party-national-address) وعنوان الفرع (branch-dialog، TAS-3390) --}}
<div data-addr-map hidden class="space-y-2 sm:col-span-2">
    <div class="flex gap-2">
        <input type="search" data-addr-q class="input" placeholder="{{ __('ابحث عن حي أو شارع…') }}" aria-label="{{ __('البحث في الخريطة') }}">
        <button type="button" class="btn btn-ghost shrink-0" data-addr-search>{{ __('بحث') }}</button>
        <button type="button" class="btn btn-ghost shrink-0" data-addr-here title="{{ __('موقعي الحالي') }}">{{ __('موقعي') }}</button>
    </div>
    <div data-addr-canvas dir="ltr" class="z-0 h-64 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700"></div>
    <p data-addr-status class="text-xs text-slate-500">{{ __('اضغط على الخريطة أو اسحب العلامة إلى الموقع، وتُعبّأ الحقول تلقائيًا. راجعها قبل الحفظ.') }}</p>
</div>
