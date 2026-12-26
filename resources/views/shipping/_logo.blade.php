{{-- شعار شركة شحن، وأول حرفين من اسمها إن لم يوجد الشعار أو تعذّر تحميله --}}
<span @class(['relative inline-flex shrink-0 items-center justify-center overflow-hidden bg-white ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-slate-700', $class ?? 'size-10 rounded-xl']) title="{{ $name }}" data-carrier-logo>
    <span class="text-[10px] font-bold text-slate-500" aria-hidden="true">{{ mb_substr($name, 0, 2) }}</span>
    @if ($logo ?? null)<img src="{{ $logo }}" alt="{{ $name }}" class="absolute inset-0 size-full bg-white object-contain p-1" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">@endif
</span>
