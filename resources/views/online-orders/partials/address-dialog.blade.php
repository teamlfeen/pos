{{-- نافذة عنوان التوصيل في «طلب جديد» (TAS-3956) بفكرة نافذة العنوان في المتجر: عناوين العميل المحفوظة للاختيار، و«إضافة عنوان جديد»
     بالبحث و«موقعي» والخريطة (partials/place-picker)، والموقع يعبّئ حقول العنوان الوطني (reverseAddress في place-picker.js).
     عرضية على الشاشات الكبيرة: الخريطة في عمود والحقول في عمود، والرأس وزر الحفظ ظاهران دائمًا. السكربت في create.blade.php --}}
<dialog id="moAddrDlg" aria-labelledby="maTitle" class="mx-auto mt-3 mb-auto max-h-[calc(100svh-1.5rem)] w-[min(64rem,calc(100%-1.5rem))] overflow-hidden rounded-2xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-black/50 sm:m-auto dark:bg-slate-900 dark:text-slate-100">
    <form class="flex max-h-[calc(100svh-1.5rem)] flex-col" novalidate>
        <div class="flex shrink-0 items-center gap-2 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
            <button type="button" class="-ms-2 grid size-9 place-items-center rounded-full text-xl text-slate-500 hover:bg-slate-100 rtl:rotate-180 dark:hover:bg-slate-800" data-ma-back hidden aria-label="{{ __('العناوين المحفوظة') }}" title="{{ __('العناوين المحفوظة') }}">←</button>
            <div class="min-w-0 flex-1"><h2 id="maTitle" class="text-lg font-bold">{{ __('عنوان التوصيل') }}</h2><p class="truncate text-xs text-slate-500" data-ma-sub></p></div>
            <button type="button" class="grid size-9 place-items-center rounded-full text-2xl text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" data-ma-close aria-label="{{ __('إغلاق') }}">×</button>
        </div>

        {{-- العناوين المحفوظة: النقر يختار العنوان ويغلق النافذة --}}
        <div class="flex-1 space-y-2 overflow-y-auto p-5" data-ma-view="list">
            <div class="grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label="{{ __('العناوين المحفوظة') }}" data-ma-list></div>
            <button type="button" class="flex w-full items-center justify-center gap-2 rounded-xl border-2 border-dashed border-slate-300 p-4 text-sm font-semibold text-slate-700 hover:border-slate-500 dark:border-slate-700 dark:text-slate-200 dark:hover:border-slate-500" data-ma-add>
                <x-pin class="size-4" /> {{ __('إضافة عنوان جديد') }}
            </button>
        </div>

        {{-- عنوان جديد: الخريطة والبحث، ثم الحقول --}}
        <div class="flex-1 overflow-y-auto p-5" data-ma-view="add" hidden>
            <div class="grid gap-5 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]">
                <div class="space-y-2">
                    <p class="text-sm text-slate-500">{{ __('ابحث عن الحي أو المكان، أو انقر الموقع على الخريطة، أو اضغط «موقعي».') }}</p>
                    @include('partials.place-picker', ['name' => 'pin', 'center' => $manual['center'] ?? null])
                    <p class="hidden text-xs text-slate-600 dark:text-slate-300" data-ma-status role="status" aria-live="polite"></p>
                </div>
                <div class="space-y-3">
                    <div>
                        <label class="label" for="ma-label">{{ __('اسم العنوان') }}</label>
                        <div class="flex flex-wrap items-center gap-2">
                            @foreach ([__('المنزل'), __('المكتب'), __('أخرى')] as $chip)
                                <button type="button" class="rounded-full border border-slate-300 px-3 py-1 text-sm aria-pressed:border-slate-900 aria-pressed:bg-slate-900 aria-pressed:text-white dark:border-slate-600 dark:aria-pressed:border-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900" data-ma-chip="{{ $chip }}" aria-pressed="false">{{ $chip }}</button>
                            @endforeach
                            <input id="ma-label" name="label" class="input min-w-0 flex-1 basis-32 !py-1.5" maxlength="100" placeholder="{{ __('مثال: بيت العائلة') }}" aria-label="{{ __('اسم العنوان') }}" hidden>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="label" for="ma-short">{{ __('العنوان المختصر') }}</label><input id="ma-short" name="short_address" class="input font-mono uppercase tracking-wider" dir="ltr" maxlength="8" pattern="[A-Za-z]{4}[0-9]{4}" placeholder="ABCD1234" autocomplete="off"></div>
                        <div><label class="label" for="ma-region">{{ __('المنطقة') }}</label><input id="ma-region" name="region" class="input" maxlength="60" list="ma-regions"><datalist id="ma-regions">@foreach (\App\Support\NationalAddress::REGIONS as $r)<option value="{{ $r }}">@endforeach</datalist></div>
                        <div><label class="label" for="ma-city">{{ __('المدينة') }}</label><input id="ma-city" name="city" class="input" maxlength="100"></div>
                        <div><label class="label" for="ma-dist">{{ __('الحي') }}</label><input id="ma-dist" name="district" class="input" maxlength="100"></div>
                        <div class="col-span-2"><label class="label" for="ma-street">{{ __('الشارع') }}</label><input id="ma-street" name="street" class="input" maxlength="150"></div>
                        <div class="col-span-2 grid grid-cols-3 gap-2">
                            <div><label class="label" for="ma-bld">{{ __('رقم المبنى') }}</label><input id="ma-bld" name="building" class="input tabular-nums" dir="ltr" inputmode="numeric" maxlength="20"></div>
                            <div><label class="label" for="ma-add">{{ __('الرقم الإضافي') }}</label><input id="ma-add" name="additional_number" class="input tabular-nums" dir="ltr" inputmode="numeric" maxlength="4" pattern="\d{4}"></div>
                            <div><label class="label" for="ma-zip">{{ __('الرمز البريدي') }}</label><input id="ma-zip" name="postal_code" class="input tabular-nums" dir="ltr" inputmode="numeric" maxlength="5" pattern="\d{5}"></div>
                        </div>
                        <div class="col-span-2"><label class="label" for="ma-details">{{ __('وصف المبنى') }} <span class="font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="ma-details" name="details" class="input" maxlength="255" placeholder="{{ __('مثال: عمارة بيضاء، الدور الثاني، شقة 4') }}"></div>
                    </div>
                    <p id="maErr" class="hidden rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-300" role="alert"></p>
                </div>
            </div>
        </div>
        <div class="flex shrink-0 items-center gap-2 border-t border-slate-200 px-5 pt-3 pb-[max(.75rem,env(safe-area-inset-bottom))] dark:border-slate-800" data-ma-view="add" hidden>
            <button class="btn btn-primary flex-1 sm:flex-none" data-ma-save>{{ __('حفظ العنوان') }}</button>
            <button type="button" class="btn btn-ghost" data-ma-cancel>{{ __('إلغاء') }}</button>
        </div>
    </form>
</dialog>
