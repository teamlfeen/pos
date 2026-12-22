{{-- الرمز الترويجي (TAS-3701): وجهة يختارها التاجر (بطاقة الولاء، المتجر، المنيو، رابط) بنص قصير، منفصل عن رمز الهيئة --}}
    @php $promoMm = $w == 58 ? 24 : 28; @endphp
    <div class="c" data-promo>
        <div style="font-weight:bold;white-space:pre-line">{{ $tpl['promo_text'] ?? (\App\Support\PrintTemplates::PROMO_HINTS[$tpl['promo_target']] ?? '') }}</div>
        <img src="{{ \App\Support\Barcode::qrBranded($promoUrl, 160, $est, true) }}" style="width:{{ $promoMm }}mm;height:{{ $promoMm }}mm;margin-top:2px" alt="QR">
    </div>
