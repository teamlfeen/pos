{{-- تذييل بوابة النادي (TAS-3618): وصف النادي من «تصميم المتجر» إن كُتب، وحقوق النادي، ومساحة الشريط السفلي على الجوال --}}
@php
    $pFooter = $store->designed()['footer'];
    $pAbout = app()->getLocale() === 'en' && $pFooter['about_en'] ? $pFooter['about_en'] : $pFooter['about'];
@endphp
<footer class="mt-10 border-t border-slate-200 dark:border-slate-800" data-fit-footer>
    <div class="space-y-3 px-4 py-6 text-sm text-slate-500 lg:px-8 2xl:px-12">
        @if ($pAbout)<p class="max-w-2xl leading-6">{{ $pAbout }}</p>@endif
        <div class="flex flex-wrap items-center justify-between gap-3">
            <span>© {{ now()->year }} {{ $est->displayBrand() }}</span>
            <x-made-with-lfeen :est="$est" class="text-slate-500" />
        </div>
    </div>
    <div class="h-20 md:hidden" aria-hidden="true"></div>
</footer>
