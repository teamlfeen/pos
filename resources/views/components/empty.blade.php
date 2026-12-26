@props(['icon' => null, 'hint' => null, 'filtered' => null, 'clear' => null, 'compact' => false, 'actions' => null])
{{-- الحالة الفارغة الموحّدة (TAS-2844): أيقونة حسب نوع الصفحة، وعنوان (المحتوى)، وسطر إرشاد، وزر الإجراء ($action) حين يناسب.
     وحين يكون الفراغ نتيجة بحث أو فلاتر: أيقونة بحث ورسالة «لا توجد نتائج مطابقة» وزر «مسح الفلاتر». --}}
@php
    [$kindIcon, $kindHint] = \App\Support\EmptyState::kind(request()->route()?->getName(), \App\Platform\PosControls::sellsPos(auth()->user()?->establishment));
    $filtered ??= \App\Support\EmptyState::filtered(request());
    $title = trim((string) $slot);
    // نص من جملتين («لا توجد حركات بعد. تظهر هنا…»): الأولى عنوان والباقي إرشاد
    if (! str_contains($title, '<') && preg_match('/^(.+?)(?:\.|\s—)\s+(.+)$/u', $title, $m)) {
        [$title, $hint] = [$m[1], $hint ?? html_entity_decode($m[2], ENT_QUOTES)];
    }
@endphp
<div {{ $attributes->merge(['class' => 'empty-state '.($compact ? 'py-6' : 'py-12'), 'data-empty' => $filtered ? 'filtered' : 'empty']) }}>
    <span class="empty-state-icon"><x-icon :name="$filtered ? 'search' : ($icon ?? $kindIcon)" class="size-7" /></span>
    @if ($filtered)
        <p class="empty-state-title">{{ __('لا توجد نتائج مطابقة') }}</p>
        <p class="empty-state-hint">{{ __('جرّب كلمة أخرى أو امسح الفلاتر لعرض كل السجلات.') }}</p>
        <a href="{{ $clear ?? \App\Support\EmptyState::clearUrl(request()) }}" class="btn btn-ghost mt-1" data-empty-clear>{{ __('مسح الفلاتر') }}</a>
    @else
        <p class="empty-state-title">{!! $title !== '' ? rtrim($title, '.') : e(__('لا توجد سجلات بعد')) !!}</p>
        <p class="empty-state-hint">{{ $hint ?? __($kindHint) }}</p>
        @php $actions ??= $action ?? null; @endphp
        @if ($actions && trim((string) $actions) !== '')
            <div class="mt-1 flex flex-wrap justify-center gap-2">{{ $actions }}</div>
        @endif
    @endif
</div>
