{{-- حقل مواصفات: الاسم بلغتين، والنوع والوحدة والأيقونة، والخيارات للقائمة، وأين يظهر --}}
@php
    $p = "groups[$gi][fields][$fi]";
    $opts = collect($f['options'] ?? [])->map(fn ($o) => ($o['en'] ?? '') !== '' ? $o['v'].' | '.$o['en'] : $o['v'])->join("\n");
    $id = 'f'.$gi.'_'.$fi;
@endphp
<div class="rounded-lg bg-slate-50 p-2.5 dark:bg-slate-800/50" data-field>
    <input type="hidden" name="{{ $p }}[key]" value="{{ $f['key'] }}">
    <div class="grid items-end gap-2 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_9rem_6rem_6rem_7rem_auto]">
        <div><label class="label" for="{{ $id }}l">{{ __('الحقل') }}</label><input id="{{ $id }}l" name="{{ $p }}[label]" class="input" maxlength="40" value="{{ $f['label'] }}"></div>
        <div><label class="label" for="{{ $id }}e">{{ __('بالإنجليزية') }}</label><input id="{{ $id }}e" name="{{ $p }}[label_en]" class="input" dir="ltr" maxlength="40" value="{{ $f['label_en'] }}"></div>
        <div><label class="label" for="{{ $id }}t">{{ __('النوع') }}</label><select id="{{ $id }}t" name="{{ $p }}[type]" class="input" data-type>@foreach (\App\Support\Vehicles::TYPES as $k => $l)<option value="{{ $k }}" @selected($f['type'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label" for="{{ $id }}u">{{ __('الوحدة') }}</label><input id="{{ $id }}u" name="{{ $p }}[unit]" class="input" maxlength="15" value="{{ $f['unit'] }}" placeholder="{{ __('كم') }}"></div>
        <div><label class="label" for="{{ $id }}ue">{{ __('الوحدة بالإنجليزية') }}</label><input id="{{ $id }}ue" name="{{ $p }}[unit_en]" class="input" dir="ltr" maxlength="15" value="{{ $f['unit_en'] }}" placeholder="km"></div>
        <div><label class="label" for="{{ $id }}i">{{ __('الأيقونة') }}</label><select id="{{ $id }}i" name="{{ $p }}[icon]" class="input">@foreach (\App\Support\Vehicles::ICON_NAMES as $k => $l)<option value="{{ $k }}" @selected($f['icon'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
        <div class="flex items-center">
            <button type="button" class="btn btn-ghost !px-2" data-act="up" data-scope="[data-field]" aria-label="{{ __('تحريك لأعلى') }}">↑</button>
            <button type="button" class="btn btn-ghost !px-2" data-act="down" data-scope="[data-field]" aria-label="{{ __('تحريك لأسفل') }}">↓</button>
            <button type="button" class="btn btn-ghost !px-2 text-rose-600" data-act="del" data-scope="[data-field]" aria-label="{{ __('حذف الحقل') }}">✕</button>
        </div>
    </div>
    <div class="mt-2 {{ $f['type'] === 'select' ? '' : 'hidden' }}" data-options>
        <label class="label" for="{{ $id }}o">{{ __('الخيارات (سطر لكل خيار: عربي | English)') }}</label>
        <textarea id="{{ $id }}o" name="{{ $p }}[options]" rows="3" class="input" maxlength="2000" placeholder="{{ __('سيدان') }} | Sedan">{{ $opts }}</textarea>
    </div>
    <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600 dark:text-slate-300">
        @foreach (['top' => 'أهم المواصفات', 'trim' => 'حسب الفئة', 'filter' => 'فلتر', 'compare' => 'مقارنة', 'hidden' => 'مخفي'] as $k => $l)
            <label class="flex items-center gap-1.5"><input type="checkbox" name="{{ $p }}[{{ $k }}]" value="1" class="rounded" @checked(! empty($f[$k]))> {{ __($l) }}</label>
        @endforeach
    </div>
</div>
