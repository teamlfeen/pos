{{-- مجموعة مواصفات في الإعدادات: الاسم بلغتين، ولمن تظهر، والإخفاء، وحقولها --}}
<fieldset class="min-w-0 rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-group data-gi="{{ $gi }}">
    <input type="hidden" name="groups[{{ $gi }}][key]" value="{{ $g['key'] }}">
    <div class="grid items-end gap-2 sm:grid-cols-[1fr_1fr_11rem_auto]">
        <div><label class="label" for="g{{ $gi }}l">{{ __('المجموعة') }}</label><input id="g{{ $gi }}l" name="groups[{{ $gi }}][label]" class="input font-semibold" maxlength="40" value="{{ $g['label'] }}" placeholder="{{ __('مثال: الأمان') }}"></div>
        <div><label class="label" for="g{{ $gi }}e">{{ __('بالإنجليزية') }}</label><input id="g{{ $gi }}e" name="groups[{{ $gi }}][label_en]" class="input" dir="ltr" maxlength="40" value="{{ $g['label_en'] }}"></div>
        <div><label class="label" for="g{{ $gi }}f">{{ __('تظهر في') }}</label><select id="g{{ $gi }}f" name="groups[{{ $gi }}][for]" class="input">@foreach (\App\Support\Vehicles::FOR as $k => $l)<option value="{{ $k }}" @selected($g['for'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
        <div class="flex items-center gap-1">
            <label class="flex items-center gap-1.5 px-1 text-xs text-slate-600 dark:text-slate-300"><input type="checkbox" name="groups[{{ $gi }}][hidden]" value="1" class="rounded" @checked($g['hidden'])> {{ __('مخفية') }}</label>
            <button type="button" class="btn btn-ghost !px-2" data-act="up" data-scope="[data-group]" aria-label="{{ __('تحريك لأعلى') }}">↑</button>
            <button type="button" class="btn btn-ghost !px-2" data-act="down" data-scope="[data-group]" aria-label="{{ __('تحريك لأسفل') }}">↓</button>
            <button type="button" class="btn btn-ghost !px-2 text-rose-600" data-act="del" data-scope="[data-group]" aria-label="{{ __('حذف المجموعة') }}">✕</button>
        </div>
    </div>
    <details class="mt-2 group/f" @if ($gi === '__G__') open @endif>
        <summary class="flex cursor-pointer list-none items-center gap-2 rounded-lg px-1 py-1.5 text-sm text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800">
            <span class="text-slate-400 transition group-open/f:rotate-90 rtl:rotate-180 rtl:group-open/f:rotate-90" aria-hidden="true">›</span>
            <span class="font-semibold">{{ __('الحقول') }} <span class="tabular-nums">({{ count($g['fields']) }})</span></span>
            <span class="min-w-0 flex-1 truncate text-xs text-slate-500">{{ collect($g['fields'])->map(fn ($f) => app()->getLocale() === 'en' && $f['label_en'] ? $f['label_en'] : $f['label'])->join(app()->getLocale() === 'en' ? ', ' : '، ') }}</span>
        </summary>
        <div class="mt-2 space-y-2" data-fields>
            @foreach ($g['fields'] as $fi => $f)
                @include('vehicles._field', ['gi' => $gi, 'fi' => $fi, 'f' => $f])
            @endforeach
        </div>
        <button type="button" class="btn btn-ghost mt-2 !text-sm" data-act="add-field" data-scope="[data-group]">+ {{ __('إضافة حقل') }}</button>
    </details>
</fieldset>
