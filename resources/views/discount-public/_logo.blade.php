{{-- شعار الشريك أو أيقونة فئته: $partner و$size (كلاس الحجم) --}}
@if ($u = $partner->logoUrl())
    <img src="{{ $u }}" alt="" class="{{ $size ?? 'size-14' }} shrink-0 rounded-xl border border-slate-200 bg-white object-contain p-1 dark:border-slate-700" loading="lazy">
@else
    <span class="{{ $size ?? 'size-14' }} grid shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200" aria-hidden="true">
        <svg class="size-1/2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $partner->category?->iconPath() ?? \App\Models\DiscountCategory::ICONS['store'] }}"/></svg>
    </span>
@endif
