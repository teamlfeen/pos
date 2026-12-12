{{-- لون اختياري في تصميم المتجر (TAS-2923): «تلقائي» = لا يُحفظ لون فيتبع «الألوان والخط»، ومخصص = منتقي اللون.
     $base = بادئة الاسم (intro، header، style، ls[card])، و$key = المفتاح، و$value = اللون المحفوظ أو null، و$default = لون المنتقي المبدئي --}}
<div class="flex min-h-9 flex-wrap items-center gap-x-3 gap-y-1 text-sm" data-color-field>
    <span class="min-w-28 text-slate-600 dark:text-slate-300">{{ $label }}</span>
    <label class="flex items-center gap-1.5"><input type="checkbox" name="{{ $base }}[{{ $key }}_on]" value="1" @checked($value) data-color-on> {{ __('مخصص') }}</label>
    <input type="color" name="{{ $base }}[{{ $key }}]" value="{{ $value ?? ($default ?? '#111111') }}" class="h-8 w-12 cursor-pointer rounded-lg border border-slate-300 bg-white p-0.5 dark:border-slate-600 dark:bg-slate-900" aria-label="{{ $label }}" data-color-input @if (! $value) hidden @endif>
    <span class="text-xs text-slate-400" data-color-auto @if ($value) hidden @endif>{{ $auto ?? __('تلقائي') }}</span>
</div>
