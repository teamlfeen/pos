{{-- رمز الهيئة للفاتورة الضريبية، ورابط النسخة الإلكترونية لغيرها --}}
    <div class="c"><img src="{{ $taxFree ? $linkQr : $zatcaQr }}" style="width:{{ $w == 58 ? 28 : 32 }}mm;height:{{ $w == 58 ? 28 : 32 }}mm" alt="QR"></div>
    @if ($taxFree)<div class="c" style="font-size:.85em">امسح الرمز لعرض الفاتورة</div>@endif
