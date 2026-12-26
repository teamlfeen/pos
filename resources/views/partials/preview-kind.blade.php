{{-- اختيار نشاط رابط التجربة (TAS-3176/3182): في لوحة المنصة وبوابة المسوّق --}}
@php
    $kinds = \App\Support\ActivityCatalog::kinds();
    $profiles = \App\Platform\DemoAccounts::profiles();
    $previews = \App\Platform\PreviewLinks::profiles();
@endphp
<div class="sm:col-span-2">
    <label class="label" for="{{ $prefix }}-kind">{{ __('النشاط') }}</label>
    <select id="{{ $prefix }}-kind" name="kind" class="input" required data-preview-kind>
        <option value="">{{ __('اختر النشاط') }}</option>
        @foreach (\App\Support\ActivityCatalog::SECTORS as $sector)
            @php $own = array_intersect_key($sector['kinds'], $previews); @endphp
            @if ($own)
                <optgroup label="{{ __($sector['label']) }}">
                    @foreach ($own as $kind => $def)
                        @php $p = $profiles[$previews[$kind]]; @endphp
                        <option value="{{ $kind }}" data-allowed="{{ implode(',', \App\Platform\PreviewLinks::allowed($kind)) }}" data-defaults="{{ implode(',', \App\Platform\PreviewLinks::defaults($kind)) }}">{{ __($def[0]) }}@if ($p['kind'] !== $kind) — {{ __('بأصناف :kind', ['kind' => __($kinds[$p['kind']] ?? $p['kind'])]) }}@endif</option>
                    @endforeach
                </optgroup>
            @endif
        @endforeach
    </select>
    <p class="mt-1 text-xs text-slate-500">{{ __('النشاط الذي ليس له أصناف خاصة يأخذ أصناف نشاط قريب من فئته، كما يظهر بجانبه.') }}</p>
</div>
{{-- ما يُرفق حسب أصول النشاط (TAS-3803، PreviewLinks::allowed): يظهر الصالح فقط، ويُختار الافتراضي عند تغيير النشاط --}}
<fieldset class="sm:col-span-2" data-preview-attach>
    <legend class="label">{{ __('ما يُرفق بالحساب') }}</legend>
    <div class="flex flex-wrap gap-4" data-attach-list>
        @foreach (\App\Models\PreviewLink::ATTACHMENTS as $k => $l)
            <label class="flex items-center gap-2 text-sm" data-attach="{{ $k }}"><input type="checkbox" name="attachments[]" value="{{ $k }}"> {{ __($l) }}</label>
        @endforeach
    </div>
    <p class="mt-1 text-xs text-slate-500" data-attach-note="retail">{{ __('في التجزئة يصل طلب المنيو إلى المتجر الإلكتروني، فيُرفق المتجر معه.') }}</p>
    <p class="mt-1 hidden text-xs text-slate-500" data-attach-note="restaurant">{{ __('المطعم والمقهى بالمنيو الإلكتروني والطلب منه (محلي واستلام)، ومعه الطاولات والمطبخ، بلا متجر بسلة.') }}</p>
    <p class="mt-1 hidden text-xs text-slate-500" data-attach-note="gym">{{ __('النادي ببوابة مشتركيه المستقلة: الاشتراك والعضوية والحجز، وتُنشأ معه تلقائيًا.') }}</p>
</fieldset>
<script>
    (() => {
        const kind = document.getElementById(@js($prefix.'-kind')), box = kind.closest('form').querySelector('[data-preview-attach]');
        kind.addEventListener('change', () => {
            const o = kind.selectedOptions[0], allowed = (o?.value ? o.dataset.allowed : 'store,menu,menu_order').split(',').filter(Boolean), defs = (o?.dataset.defaults || '').split(',');
            box.querySelectorAll('[data-attach]').forEach((l) => { const on = allowed.includes(l.dataset.attach); l.hidden = !on; l.querySelector('input').checked = on && defs.includes(l.dataset.attach); l.querySelector('input').disabled = !on; });
            box.querySelector('[data-attach-list]').hidden = !allowed.length;
            const type = !o?.value ? 'retail' : !allowed.length ? 'gym' : allowed.includes('store') ? 'retail' : 'restaurant';
            box.querySelectorAll('[data-attach-note]').forEach((p) => p.classList.toggle('hidden', p.dataset.attachNote !== type));
        });
    })();
</script>
