{{-- مرجع حركة المحفظة أو كشف التسوية (TAS-3426): الطلب أو الفاتورة أو إشعار الدائن رابطًا يفتح المستند، وتنبيه بما أُرجع ورُدّ من المتجر مباشرة.
     link: يرجع رابط المستند (فاتورة أو إشعار)، أو null بلا رابط. orderLink: رابط طلب المتجر حين لا فاتورة له. --}}
@props(['entry', 'link', 'orderLink' => null])
@php
    $r = $entry->reference();
    // رقم طلب المتجر يفتح الطلب حيث توجد صفحته، وغيره يفتح الفاتورة أو الإشعار
    $url = $r['order'] && $orderLink && $r['label'] === $r['order']->number ? $orderLink($r['order']) : ($r['invoice'] ? $link($r['invoice']) : null);
@endphp
<div data-entry-ref>
    @if ($r['label'])
        @if ($url)
            <a href="{{ $url }}" class="whitespace-nowrap underline underline-offset-2" target="_blank" rel="noopener"><bdi dir="ltr">{{ $r['label'] }}</bdi></a>
        @else
            <bdi dir="ltr" class="whitespace-nowrap">{{ $r['label'] }}</bdi>
        @endif
        @if ($r['sub'])
            <div class="text-xs text-slate-500"><bdi dir="ltr">{{ $r['sub'] }}</bdi></div>
        @endif
    @else
        —
    @endif
    @if ($r['returned'])
        <div class="mt-0.5 max-w-xs whitespace-normal text-xs text-slate-500" data-returned>{{ __('أُرجعت بالإشعار :n، ورُدّ :a ر.س للعميل من المتجر مباشرة لا عبر البوابة، فيبقى المبلغ مستحقًا للمتجر.', ['n' => implode('، ', $r['returned']['numbers']), 'a' => number_format($r['returned']['amount'], 2)]) }}</div>
    @endif
</div>
