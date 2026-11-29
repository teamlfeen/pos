    <div class="c b">{{ $title }}</div>
    @isset($copyLabel)<div class="c" style="margin-top:3px"><span style="display:inline-block;border:1.5px solid #000;border-radius:4px;padding:1px 8px;font-weight:bold">{{ $copyLabel }}</span></div>@endisset
    @if ($tpl['show_barcode'] ?? true)<div class="c" style="margin-top:3px"><img src="{{ $barcode }}" style="width:{{ $w == 58 ? 40 : 56 }}mm;height:9mm" alt="{{ $invoice->number }}"></div>@endif
