{{-- صورة البنر للجوال (TAS-3771): اختيارية، وبلا اسم = قالب بنر جديد يأخذ اسمه عند الحفظ --}}
<label class="flex cursor-pointer items-center gap-2 rounded-lg border border-dashed border-slate-300 p-1.5 text-[11px] text-slate-600 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-800/60" data-banner-mobile data-change-label="{{ __('صورة الجوال — تغيير') }}">
    <img alt="" @if ($mobile) src="{{ $store->bannerUrl($mobile) }}" @endif class="h-12 w-9 shrink-0 rounded bg-slate-100 object-cover dark:bg-slate-800" data-mobile-img @unless ($mobile) hidden @endunless>
    <span data-mobile-label>{{ $mobile ? __('صورة الجوال — تغيير') : '+ '.__('صورة للجوال (اختيارية)') }}</span>
    <input type="file" @if ($name) name="{{ $name }}[mobile_file]" @else data-n="mobile_file" @endif accept="image/*" class="sr-only" data-mobile-file data-crop="1080x1350,1080x1080,1080x1920" data-crop-original data-crop-title="{{ __('صورة الجوال') }}">
</label>
@if ($mobile)
    <label class="flex items-center gap-1 text-[11px] text-slate-500"><input type="checkbox" name="{{ $name }}[remove_mobile]" value="1"> {{ __('حذف صورة الجوال') }}</label>
@endif
