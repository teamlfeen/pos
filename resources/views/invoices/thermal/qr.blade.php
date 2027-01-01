{{-- رمز الهيئة للفاتورة الضريبية، ورابط النسخة الإلكترونية لغيرها --}}
    @php $qrMm = \App\Support\PrintTemplates::qrMm((string) $w, $tpl['qr_size'] ?? null); @endphp
    <div class="c"><img src="{{ $taxFree || ! $zatcaQr ? $linkQr : $zatcaQr }}" style="width:{{ $qrMm }}mm;height:{{ $qrMm }}mm" alt="QR"></div>
    @if ($taxFree)<div class="c" style="font-size:.85em">امسح الرمز لعرض الفاتورة</div>@endif
