{{-- مسببات الحساسية في نافذة الصنف: قسم الأغذية، أو قائمة الطعام للمطعم (TAS-3048) --}}
<fieldset class="sm:col-span-2 min-w-0">
    <legend class="label">{{ __('مسببات الحساسية') }}</legend>
    <div class="flex flex-wrap gap-2">
        @foreach (\App\Models\Product::ALLERGENS as $k => $a)
            <label class="flex cursor-pointer items-center gap-1.5 rounded-full border border-slate-300 px-3 py-1.5 text-sm has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900"><input type="checkbox" name="allergens[]" value="{{ $k }}" class="sr-only"><span aria-hidden="true">{{ $a[1] }}</span>{{ __($a[0]) }}</label>
        @endforeach
    </div>
</fieldset>
