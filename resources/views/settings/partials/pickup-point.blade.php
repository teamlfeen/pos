{{-- بطاقة نقطة استلام في إعداد المنيو (TAS-3234): $i مفتاح الحقول (أو __i__ في القالب)، و$p قيمها، و$center مركز الخريطة، و$open تفتح البطاقة --}}
@php
    $n = "ordering[points][$i]"; $e = "ordering.points.$i"; $photo = \App\Support\MenuDesign::mediaUrl($p['photo'] ?? null); $logo = \App\Support\MenuDesign::mediaUrl($p['logo'] ?? null);
    $bad = $errors->has("$e.*"); $on = ! in_array($p['on'] ?? true, [false, '0', 0], true);
@endphp
<details @class(['group rounded-2xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900', 'border-rose-400' => $bad]) data-point @if ($open || $bad) open @endif>
    <summary class="flex cursor-pointer list-none items-center gap-3 p-3 [&::-webkit-details-marker]:hidden">
        <span class="grid size-9 shrink-0 place-items-center overflow-hidden rounded-xl bg-slate-100 dark:bg-slate-800">
            @if ($photo)<img src="{{ $photo }}" alt="" class="size-full object-cover" data-pt-thumb>@else
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>@endif
        </span>
        <span class="min-w-0 flex-1">
            <b class="block truncate" data-pt-title data-empty="{{ __('نقطة استلام جديدة') }}">{{ ($p['name'] ?? '') ?: __('نقطة استلام جديدة') }}</b>
            <span class="block truncate text-xs text-slate-500" data-pt-sub>{{ $p['address'] ?? '' }}</span>
        </span>
        <span @class(['shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-500 dark:bg-slate-800', 'hidden' => $on]) data-pt-off>{{ __('موقوفة') }}</span>
        <svg class="size-4 shrink-0 text-slate-400 transition group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
    </summary>
    <div class="grid gap-3 border-t border-slate-100 p-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)] dark:border-slate-800">
        <input type="hidden" name="{{ $n }}[id]" value="{{ $p['id'] ?? '' }}">
        <div class="space-y-3">
            <div>
                <label class="label" for="pName-{{ $i }}">{{ __('اسم نقطة الاستلام') }}</label>
                <input id="pName-{{ $i }}" name="{{ $n }}[name]" maxlength="80" class="input" value="{{ $p['name'] ?? '' }}" placeholder="{{ __('مثل: بوابة 3 — مجمع المطابخ') }}" data-pt-name @if ($i !== '__i__') required @else disabled @endif>
                @error("$e.name")<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="pAddr-{{ $i }}">{{ __('عنوان النقطة (اختياري)') }}</label>
                <input id="pAddr-{{ $i }}" name="{{ $n }}[address]" maxlength="200" class="input" value="{{ $p['address'] ?? '' }}" placeholder="{{ __('مثل: حي الملقا، طريق أنس بن مالك') }}" data-pt-addr>
            </div>
            <div>
                <label class="label" for="pNote-{{ $i }}">{{ __('الوصف وإرشادات الوصول') }}</label>
                <textarea id="pNote-{{ $i }}" name="{{ $n }}[note]" maxlength="200" rows="2" class="input" placeholder="{{ __('مثل: المدخل الخلفي، اتصل عند الوصول') }}">{{ $p['note'] ?? '' }}</textarea>
            </div>
            <div>
                <label class="label" for="pHours-{{ $i }}">{{ __('أوقات الاستلام (اختياري)') }}</label>
                <input id="pHours-{{ $i }}" name="{{ $n }}[hours]" maxlength="80" class="input" value="{{ $p['hours'] ?? '' }}" placeholder="{{ __('مثل: يوميًا من 4 عصرًا حتى 12 ليلًا') }}">
            </div>
            <div>
                <label class="label" for="pPhoto-{{ $i }}">{{ __('صورة المكان (اختياري)') }}</label>
                <div class="flex items-center gap-3">
                    <img src="{{ $photo }}" alt="" @class(['h-16 w-24 shrink-0 rounded-lg object-cover', 'hidden' => ! $photo]) data-pt-photo>
                    <input id="pPhoto-{{ $i }}" type="file" name="{{ $n }}[photo]" accept="image/jpeg,image/png,image/webp" class="input min-w-0 flex-1" data-crop="1200x800" data-crop-shape="rounded" data-crop-title="{{ __('قص صورة نقطة الاستلام') }}" data-pt-file>
                </div>
                @if ($photo)<label class="mt-1 flex items-center gap-2 text-xs text-slate-500"><input type="checkbox" name="{{ $n }}[photo_remove]" value="1" class="size-4">{{ __('حذف الصورة') }}</label>@endif
                <p class="mt-1 text-xs text-slate-500">{{ __('صورة المدخل أو اللافتة تساعد الزبون على الوصول.') }}</p>
                @error("$e.photo")<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            {{-- شعار النقطة (TAS-3776): منفصل عن شعار المتجر، ويظهر في شارة الذيل وخيار الاستلام وصفحة الطلب --}}
            <div>
                <label class="label" for="pLogo-{{ $i }}">{{ __('شعار نقطة الاستلام (اختياري)') }}</label>
                <div class="flex items-center gap-3">
                    @if ($logo)<img src="{{ $logo }}" alt="" class="size-12 shrink-0 rounded-lg bg-white object-contain p-1 ring-1 ring-slate-200 dark:ring-slate-700" data-pt-logo>@endif
                    <input id="pLogo-{{ $i }}" type="file" name="{{ $n }}[logo]" accept="image/jpeg,image/png,image/webp" class="input min-w-0 flex-1">
                </div>
                @if ($logo)<label class="mt-1 flex items-center gap-2 text-xs text-slate-500"><input type="checkbox" name="{{ $n }}[logo_remove]" value="1" class="size-4">{{ __('حذف الشعار') }}</label>@endif
                <p class="mt-1 text-xs text-slate-500">{{ __('مثل شعار المطعم أو المحل الذي يستلم منه الزبون. بدونه تظهر أيقونة متجر.') }}</p>
                @error("$e.logo")<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <details class="text-sm" @if ($p['map'] ?? null) open @endif>
                <summary class="cursor-pointer text-xs text-slate-500">{{ __('أو الصق رابط الموقع من Google Maps') }}</summary>
                <input name="{{ $n }}[map]" maxlength="500" class="input mt-2" dir="ltr" value="{{ $p['map'] ?? '' }}" placeholder="https://maps.google.com/…" aria-label="{{ __('رابط الموقع على الخريطة') }}">
                @error("$e.map")<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </details>
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3 dark:border-slate-800">
                <label class="flex cursor-pointer items-center gap-2 text-sm font-semibold">
                    <input type="hidden" name="{{ $n }}[on]" value="0"><input type="checkbox" name="{{ $n }}[on]" value="1" class="size-5" @checked($on) data-pt-on>
                    {{ __('تظهر للزبائن') }}
                </label>
                <button type="button" class="btn btn-ghost text-rose-600" data-pt-remove>
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg>
                    {{ __('حذف النقطة') }}
                </button>
            </div>
        </div>
        <div>
            <p class="label">{{ __('موقع النقطة على الخريطة') }}</p>
            @include('partials.place-picker', ['name' => $n, 'lat' => $p['lat'] ?? '', 'lng' => $p['lng'] ?? '', 'center' => $center])
        </div>
    </div>
</details>
