{{-- اختيار تصميم بطاقة الهدية (TAS-3283): معاينة مصغّرة لكل تصميم، و$auto يضيف «حسب النشاط» (للإعدادات)، و$required حين يطلبه الخادم (تغيير تصميم البطاقة) --}}
@php
    use App\Support\GiftCardArt;
    $choices = ($auto ?? false) ? ['auto' => __('حسب النشاط')] + GiftCardArt::options() : GiftCardArt::options();
@endphp
<div class="sm:col-span-2">
    <div class="grid grid-cols-3 gap-2 sm:grid-cols-4" role="radiogroup" aria-label="{{ __('التصميم') }}">
        @foreach ($choices as $k => $name)
            <label class="group cursor-pointer text-center">
                <input type="radio" name="design" value="{{ $k }}" class="peer sr-only" @checked(old('design', $selected) === $k) @required($required ?? false)>
                <span class="relative block aspect-[1.586] overflow-hidden rounded-lg bg-slate-900 text-white ring-offset-2 transition group-hover:opacity-90 peer-checked:ring-2 peer-checked:ring-slate-900 peer-focus-visible:ring-2 peer-focus-visible:ring-slate-400 dark:bg-black dark:ring-offset-slate-900 dark:peer-checked:ring-white">
                    {{ GiftCardArt::heroSvg($k === 'auto' ? GiftCardArt::forKind(auth()->user()->establishment->business_kind) : $k, 'absolute inset-0 m-auto h-[78%] w-auto', 4.5) }}
                    @if ($k === 'auto')<span class="absolute inset-x-0 bottom-0 bg-black/70 py-0.5 text-[10px] font-semibold">{{ __('تلقائي') }}</span>@endif
                </span>
                <span class="mt-1 block truncate text-xs text-slate-600 peer-checked:font-bold peer-checked:text-slate-900 dark:text-slate-400 dark:peer-checked:text-white">{{ $name }}</span>
            </label>
        @endforeach
    </div>
</div>
