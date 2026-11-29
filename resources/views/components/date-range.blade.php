@props(['from' => null, 'to' => null, 'fromName' => 'from', 'toName' => 'to', 'submit' => false, 'placeholder' => null])
{{-- حقل فترة واحد بدل «من/إلى»: اختصارات وتقويم (resources/js/datepicker.js). القيمتان في حقلين مخفيين بنفس الأسماء، و:submit يرسل النموذج عند التطبيق --}}
<div data-date-range @if ($submit) data-submit @endif @if ($placeholder) data-placeholder="{{ $placeholder }}" @endif {{ $attributes->merge(['class' => 'relative']) }}>
    <input type="hidden" name="{{ $fromName }}" value="{{ $from }}" data-from>
    <input type="hidden" name="{{ $toName }}" value="{{ $to }}" data-to>
    <button type="button" data-open class="input flex w-full items-center gap-2 text-start" aria-haspopup="dialog" aria-label="{{ __('الفترة') }}">
        <svg class="size-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path stroke-linecap="round" d="M3 10h18M8 3v4M16 3v4"/></svg>
        <span data-label class="flex-1 truncate">{{ $from || $to ? trim($from.' → '.$to, ' →') : ($placeholder ?? __('كل التواريخ')) }}</span>
        <svg class="size-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
    </button>
</div>
