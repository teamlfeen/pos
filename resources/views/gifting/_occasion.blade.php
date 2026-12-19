{{-- صف مناسبة في إعدادات الهدايا: الاسم بلغتيه، والفترة، والقسم، وقالب البطاقة، والإخفاء --}}
<div class="grid gap-2 rounded-xl border border-slate-200 p-3 sm:grid-cols-12 dark:border-slate-700" data-occ-row>
    <input type="hidden" name="occasions[{{ $i }}][key]" value="{{ $o['key'] }}">
    <div class="sm:col-span-3"><label class="label !text-xs">{{ __('المناسبة') }}</label><input name="occasions[{{ $i }}][name]" value="{{ $o['name'] }}" class="input" maxlength="60" placeholder="{{ __('مثال: عيد الأم') }}"></div>
    <div class="sm:col-span-3"><label class="label !text-xs">{{ __('بالإنجليزي') }}</label><input name="occasions[{{ $i }}][name_en]" value="{{ $o['name_en'] }}" class="input" maxlength="60" dir="ltr"></div>
    <div class="sm:col-span-1"><label class="label !text-xs">{{ __('من') }}</label><input name="occasions[{{ $i }}][from]" value="{{ $o['from'] }}" class="input tabular-nums" placeholder="03-10" pattern="\d{2}-\d{2}" dir="ltr"></div>
    <div class="sm:col-span-1"><label class="label !text-xs">{{ __('إلى') }}</label><input name="occasions[{{ $i }}][to]" value="{{ $o['to'] }}" class="input tabular-nums" placeholder="03-21" pattern="\d{2}-\d{2}" dir="ltr"></div>
    <div class="sm:col-span-2"><label class="label !text-xs">{{ __('القسم') }}</label><select name="occasions[{{ $i }}][category_id]" class="input"><option value="">{{ __('كل المنتجات') }}</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected((int) ($o['category_id'] ?? 0) === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div class="sm:col-span-2"><label class="label !text-xs">{{ __('البطاقة') }}</label><select name="occasions[{{ $i }}][card]" class="input"><option value="">—</option>@foreach (\App\Support\Gifting::CARDS as $k => $c)<option value="{{ $k }}" @selected(($o['card'] ?? null) === $k)>{{ \App\Support\Gifting::cardLabel($k) }}</option>@endforeach</select></div>
    <div class="flex items-center justify-between gap-2 sm:col-span-12">
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="occasions[{{ $i }}][hidden]" value="0"><input type="checkbox" name="occasions[{{ $i }}][hidden]" value="1" class="rounded" @checked(! empty($o['hidden']))> {{ __('مخفية') }}</label>
        <button type="button" class="text-sm text-rose-600 underline-offset-4 hover:underline" data-del-row>{{ __('حذف') }}</button>
    </div>
</div>
