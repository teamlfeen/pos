{{-- شريط إعلان واحد في تصميم المتجر (TAS-2802). $a = null للقالب الفارغ، و$stateOf = [الحالة، الاسم] --}}
@php
    $brand = ! ($a['bg'] ?? null);
    $accent = $brand && ($a['tone'] ?? null) === 'accent';
    $local = fn ($v) => $v ? str_replace(' ', 'T', $v) : '';
    $badges = ['always' => 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300', 'live' => 'bg-slate-900 text-white dark:bg-white dark:text-slate-900', 'soon' => 'border border-slate-300 text-slate-600 dark:border-slate-600 dark:text-slate-300', 'ended' => 'bg-slate-100 text-slate-400 line-through dark:bg-slate-800'];
@endphp
<div class="space-y-2 rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-announce-row>
    <div class="flex items-center gap-2">
        <div @class(['min-w-0 flex-1 truncate rounded-lg px-3 py-1.5 text-center text-xs font-medium', 'bg-slate-900 text-white' => $brand && ! $accent, 'bg-accent-600 text-on-accent' => $accent]) @unless ($brand) style="background:{{ $a['bg'] }};color:{{ $a['fg'] ?? \App\Support\CustomTheme::onColor($a['bg']) }}" @endunless data-an-sample data-empty="{{ __('نص الشريط') }}">{{ $a['text'] ?? __('نص الشريط') }}</div>
        @if ($stateOf)<span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-medium {{ $badges[$stateOf[0]] }}" data-announce-state="{{ $stateOf[0] }}">{{ $stateOf[1] }}</span>@endif
        <button type="button" class="btn btn-ghost !px-2 !py-1" data-an-move="-1" aria-label="{{ __('أعلى') }}">↑</button>
        <button type="button" class="btn btn-ghost !px-2 !py-1" data-an-move="1" aria-label="{{ __('أسفل') }}">↓</button>
        <button type="button" class="btn btn-ghost !px-2 !py-1 text-xs" data-an-remove>{{ __('حذف') }}</button>
    </div>
    <div class="grid gap-2 sm:grid-cols-2">
        <input data-n="text" value="{{ $a['text'] ?? '' }}" class="input !py-1.5 text-sm" maxlength="160" required placeholder="{{ __('النص') }}" aria-label="{{ __('النص') }}">
        <input data-n="text_en" value="{{ $a['text_en'] ?? '' }}" class="input !py-1.5 text-sm" maxlength="160" dir="ltr" placeholder="{{ __('النص بالإنجليزية (اختياري)') }}" aria-label="{{ __('النص بالإنجليزية (اختياري)') }}">
        <input data-n="link" value="{{ $a['link'] ?? '' }}" class="input !py-1.5 text-sm sm:col-span-2" dir="ltr" maxlength="300" placeholder="{{ __('الرابط (اختياري)') }} https://…" aria-label="{{ __('الرابط (اختياري)') }}">
        <input data-n="cta" value="{{ $a['cta'] ?? '' }}" class="input !py-1.5 text-sm" maxlength="30" placeholder="{{ __('نص الزر (اختياري)، مثل «اطلبه الآن»') }}" aria-label="{{ __('نص الزر') }}">
        <input data-n="cta_en" value="{{ $a['cta_en'] ?? '' }}" class="input !py-1.5 text-sm" maxlength="30" dir="ltr" placeholder="{{ __('نص الزر بالإنجليزية (اختياري)') }}" aria-label="{{ __('نص الزر بالإنجليزية (اختياري)') }}">
        <div class="flex flex-wrap items-center gap-3 text-xs sm:col-span-2">
            <label class="flex items-center gap-1.5"><input type="checkbox" data-n="brand" value="1" @checked($brand)> {{ __('ألوان الهوية') }}</label>
            {{-- TAS-2864: لون الهوية الأساسي أو الثانوي --}}
            <select data-n="tone" class="input !w-auto !py-1 text-xs" aria-label="{{ __('لون الهوية') }}" data-an-tone @unless ($brand) hidden @endunless>
                <option value="">{{ __('الأساسي') }}</option>
                <option value="accent" @selected($accent)>{{ __('الثانوي') }}</option>
            </select>
            <span class="flex items-center gap-3" data-an-colors @if ($brand) hidden @endif>
                <label class="flex items-center gap-1.5">{{ __('الخلفية') }}<input type="color" data-n="bg" value="{{ $a['bg'] ?? '#111827' }}" class="h-8 w-12 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-600 dark:bg-slate-900"></label>
                <label class="flex items-center gap-1.5">{{ __('النص') }}<input type="color" data-n="fg" value="{{ $a['fg'] ?? (($a['bg'] ?? null) ? \App\Support\CustomTheme::onColor($a['bg']) : '#ffffff') }}" class="h-8 w-12 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-600 dark:bg-slate-900"></label>
            </span>
        </div>
        <label class="text-xs text-slate-500">{{ __('يبدأ (فارغ = الآن)') }}<input type="datetime-local" data-n="starts_at" value="{{ $local($a['starts_at'] ?? null) }}" class="input mt-0.5 !py-1.5 text-sm" dir="ltr"></label>
        <label class="text-xs text-slate-500">{{ __('ينتهي (فارغ = دائم)') }}<input type="datetime-local" data-n="ends_at" value="{{ $local($a['ends_at'] ?? null) }}" class="input mt-0.5 !py-1.5 text-sm" dir="ltr"></label>
    </div>
</div>
