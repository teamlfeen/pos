{{-- آخر اختبار من اللوحة (SavedIntegration::recordCheck): الوقت والنتيجة، ويُمسح إذا تغيّر الإعداد --}}
<div class="flex justify-between gap-3" data-last-check="{{ $check ? ($check['ok'] ? 'ok' : 'failed') : 'none' }}">
    <dt class="text-slate-500">{{ __('آخر فحص') }}</dt>
    <dd class="text-end">
        @if ($check)
            <span class="badge {{ $check['ok'] ? 'badge-good' : 'badge-bad' }}">{{ $check['ok'] ? __('نجح') : __('فشل') }}</span>
            <bdi dir="ltr" class="text-xs text-slate-500">{{ \Illuminate\Support\Carbon::parse($check['at'])->timezone(config('app.display_timezone', 'Asia/Riyadh'))->format('Y-m-d H:i') }}</bdi>
            @if (! $check['ok'] && $check['note'])<span class="block text-xs text-slate-500">{{-- رسائلنا تُحفظ بالعربية (مفتاح الترجمة) فتتبع اتجاه الصفحة، وخطأ المزود الخام يبقى من اليسار --}}<bdi dir="{{ preg_match('/\p{Arabic}/u', $check['note']) ? (app()->getLocale() === 'ar' ? 'rtl' : 'ltr') : 'ltr' }}">{{ __($check['note']) }}</bdi></span>@endif
        @else
            <span class="text-slate-500">{{ __('لم يُختبر بعد') }}</span>
        @endif
    </dd>
</div>
