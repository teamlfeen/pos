@php
    use App\Support\PrintTemplates as PT;
    // المستندات المطبوعة مجمّعة، و«ملصقات الباركود» آخر مجموعة المشتريات والمخزون (صفحتها label-templates)
    $labelsUrl = route('label-templates.index');
    $isLabels = $doc === \App\Support\LabelTemplates::DOCUMENT;
    // أوراق أمر الشغل لها صفحة إعدادات خاصة (TAS-3145): الأقسام والنصوص بلغتين والورق واللون
    // «الفاتورة» لغير المسجل في الضريبة (PrintTemplates::docName)
    $navEst = auth()->user()?->establishment;
    $docUrl = fn ($k) => $k === 'work_order' ? route('work-orders.print-settings') : route('print-templates.index', ['doc' => $k]);
@endphp
<nav aria-label="{{ __('المستندات المطبوعة') }}" class="min-w-0">
    <select class="input lg:hidden" aria-label="{{ __('المستند') }}" onchange="location.href = this.value">
        @foreach (PT::GROUPS as $g => $gl)
            <optgroup label="{{ __($gl) }}">@foreach (PT::DOCUMENTS as $k => [$n, $dg])@continue($dg !== $g)<option value="{{ $docUrl($k) }}" @selected($k === $doc)>{{ __(PT::docName($k, $navEst)) }}</option>@endforeach
                @if ($g === 'purchases')<option value="{{ $labelsUrl }}" @selected($isLabels)>{{ __('ملصقات الباركود') }}</option>@endif</optgroup>
        @endforeach
    </select>
    <div class="hidden space-y-4 lg:block">
        @foreach (PT::GROUPS as $g => $gl)
            <div>
                <div class="mb-1 px-2 text-xs font-bold text-slate-500">{{ __($gl) }}</div>
                <ul class="space-y-0.5">
                    @foreach (PT::DOCUMENTS as $k => [$n, $dg])
                        @continue($dg !== $g)
                        @include('settings.print-nav-item', ['url' => $docUrl($k), 'name' => PT::docName($k, $navEst), 'active' => $k === $doc, 'count' => $counts[$k] ?? 0])
                    @endforeach
                    @if ($g === 'purchases')
                        @include('settings.print-nav-item', ['url' => $labelsUrl, 'name' => 'ملصقات الباركود', 'active' => $isLabels, 'count' => $counts[\App\Support\LabelTemplates::DOCUMENT] ?? 0])
                    @endif
                </ul>
            </div>
        @endforeach
    </div>
</nav>
