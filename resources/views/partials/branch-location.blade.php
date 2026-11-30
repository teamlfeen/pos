{{-- زرّا «الاتجاهات» و«مشاركة الموقع» لفرع (TAS-2744): $url = Branch::directionsUrl()، و$title اسم الفرع للمشاركة، و$class لكل زر.
     المشاركة بـ navigator.share على الجوال، وإلا يُنسخ الرابط. --}}
@if ($url)
    <a href="{{ $url }}" target="_blank" rel="noopener" class="{{ $class }}" data-directions>{{ __('الاتجاهات') }}</a>
    <button type="button" class="{{ $class }}" data-share-location data-url="{{ $url }}" data-title="{{ $title }}" data-copied="{{ __('نُسخ الرابط') }}"
        onclick="(async b => { const d = b.dataset; try { if (navigator.share) { await navigator.share({title: d.title, url: d.url}); return; } } catch (e) { if (e.name === 'AbortError') return; } try { await navigator.clipboard.writeText(d.url); } catch {} const t = b.textContent; b.textContent = d.copied; setTimeout(() => b.textContent = t, 1800); })(this)">{{ __('مشاركة الموقع') }}</button>
@endif
