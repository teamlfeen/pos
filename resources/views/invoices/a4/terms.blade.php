    @if ($terms['terms'] && $terms['position'] === 'front')
        @include('invoices.partials.terms-a4')
    @elseif ($terms['terms'])
        <div class="en" style="text-align:center;font-size:9.5px;color:#71717a">الشروط والأحكام في ظهر الفاتورة · Terms &amp; conditions overleaf</div>
    @endif
