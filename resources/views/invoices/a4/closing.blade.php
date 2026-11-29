    <div class="thanks">{{ $terms['closing'] }}@if ($terms['closing'] === \App\Support\InvoiceTerms::DEFAULT_CLOSING) <span class="en" style="font-size:10px">Thank you for your business</span>@endif</div>
    @if ($terms['footer'] && $terms['footer_place']['a4'] === 'bottom')<div style="text-align:center;white-space:pre-line;color:#3f3f46;margin-top:2px">{{ $terms['footer'] }}</div>@endif
