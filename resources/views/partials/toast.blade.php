@php
    $tone = ['success' => 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-100',
        'warning' => 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100',
        'error' => 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-100'][$type];
    $icon = ['success' => 'M5 13l4 4L19 7', 'warning' => 'M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z', 'error' => 'M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z'][$type];
@endphp
<div data-toast="{{ $type }}" @if ($banner ?? false) data-fd-banner @endif class="toast pointer-events-auto flex w-full items-start gap-3 rounded-xl border px-4 py-3 text-sm shadow-lg {{ $tone }}" role="{{ $type === 'error' ? 'alert' : 'status' }}">
    <svg class="mt-0.5 size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icon }}"/></svg>
    <div class="min-w-0 flex-1 leading-6">@if ($lines ?? null)@foreach ($lines as $line)<div>{{ $line }}</div>@endforeach @else{{ $message }}@endif</div>
    <button type="button" data-toast-close class="-me-1 shrink-0 rounded-md px-1 opacity-60 hover:opacity-100" aria-label="{{ __('إغلاق') }}">✕</button>
</div>
