@props(['name' => 'chart'])
{{-- أيقونات خطية موحّدة (24×24) بالاسم؛ ويمكن تمرير مسار SVG مباشرة --}}
@php
    $paths = [
        'chart' => 'M4 19V5M4 19h16M8 15v-4M12 15V8M16 15v-6',
        'money' => 'M3 7h18v10H3zM12 15a3 3 0 100-6 3 3 0 000 6zM6 10v.01M18 14v.01',
        'wallet' => 'M4 7a2 2 0 012-2h12v4M4 7v10a2 2 0 002 2h14V9H6a2 2 0 01-2-2zM16 14h.01',
        'receipt' => 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6M9 16h3',
        'cart' => 'M3 4h2l2.4 11h10.2L20 7H6.2M9 20a1 1 0 100-2 1 1 0 000 2zM17 20a1 1 0 100-2 1 1 0 000 2z',
        'users' => 'M16 19v-1a4 4 0 00-4-4H7a4 4 0 00-4 4v1M9.5 10a3 3 0 100-6 3 3 0 000 6zM21 19v-1a4 4 0 00-3-3.85M15.5 4.15a3 3 0 010 5.7',
        'box' => 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8',
        'return' => 'M9 14L4 9l5-5M4 9h11a5 5 0 010 10h-3',
        'trend' => 'M3 17l6-6 4 4 8-8M15 7h6v6',
        'down' => 'M3 7l6 6 4-4 8 8M15 17h6v-6',
        'clock' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 7v5l3 2',
        'alert' => 'M12 9v4M12 17h.01M10.3 3.9L2 18a2 2 0 001.7 3h16.6a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z',
        'check' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM8 12l3 3 5-6',
        'truck' => 'M3 6h11v10H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4z',
        'tag' => 'M3 12V4h8l9 9-8 8-9-9zM7.5 7.5h.01',
        'bank' => 'M3 10l9-6 9 6M5 10v8M9 10v8M15 10v8M19 10v8M3 21h18',
        'scale' => 'M12 3v18M5 7h14M5 7l-3 7a3 3 0 006 0zM19 7l-3 7a3 3 0 006 0zM8 21h8',
        'star' => 'M12 3l2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9z',
        'gift' => 'M4 11h16v10H4zM3 7h18v4H3zM12 7v14M12 7S10 3 7.5 4 8 7 12 7zM12 7s2-4 4.5-3S16 7 12 7z',
        'percent' => 'M19 5L5 19M7 9a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4z',
        'calendar' => 'M4 6h16v15H4zM4 10h16M8 3v4M16 3v4',
        'wrench' => 'M14.7 6.3a4 4 0 00-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 005.4-5.4l-2.6 2.6-2.4-.6-.6-2.4z',
        'print' => 'M7 9V3h10v6M7 17H4v-6a2 2 0 012-2h12a2 2 0 012 2v6h-3M7 14h10v7H7z',
        'edit' => 'M4 20h4L19 9l-4-4L4 16v4zM13.5 6.5l4 4',
        'trash' => 'M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3',
        'copy' => 'M9 9h11v11H9zM5 15H4V4h11v1',
        'mail' => 'M3 6h18v12H3zM3 7l9 6 9-6',
        'eye' => 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12zM12 15a3 3 0 100-6 3 3 0 000 6z',
        'hash' => 'M5 9h14M5 15h14M10 3L8 21M16 3l-2 18',
    ];
    $d = $paths[$name] ?? $name;
@endphp
<svg {{ $attributes->merge(['class' => 'size-5']) }} fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $d }}"/></svg>
