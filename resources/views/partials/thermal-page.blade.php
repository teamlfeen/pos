{{-- مقاس صفحة الطباعة الحرارية (BUG-3685): «size: 72mm auto» غير صالح فيتجاهله المتصفح ويطبع على ورق الطابعة الافتراضي
     (لفة بطول أمتار، ويبدأ من أول المنطقة القابلة للطباعة فيُقص الطرف الأيمن). نحسب طول المحتوى ونعطي الصفحة مقاسًا صريحًا:
     العرض = المنطقة القابلة للطباعة، والطول = أطول جزء (الجزء الذي يبدأ صفحة جديدة كالقسيمة وإيصال الشبكة صفحة مستقلة). --}}
{{-- والصفحة بعرض الورق كله (80 أو 58) لا بعرض المنطقة القابلة للطباعة: Chrome يطبع على ورق الطابعة (80) فيكبّر صفحة 72 إليه،
     ورأس الطابعة يغطي أول 72 ملم من يسار الورق، فخرج الطرف الأيمن مرة أخرى (BUG-3705، إيصال VIP). المحتوى (بعرض $mm) يبدأ بعد ربع الفرق
     من اليسار وحاشيتاه ربع الفرق ونصف ملم، فيبقى النص داخل الرأس سواء كان الرأس من يسار الورق أو في وسطه، ولا يُكبَّر ولا يُصغَّر. --}}
@unless ($forPdf ?? false)
@php $paper = $mm <= 48 ? $mm + 10 : $mm + 8; $off = ($paper - $mm) / 4; @endphp
<style>@media print { html, body { width: {{ $paper }}mm; } .r, .paper { margin-left: {{ $off }}mm !important; margin-right: {{ $paper - $mm - $off }}mm !important; padding-left: {{ $off + .5 }}mm !important; padding-right: {{ $off + .5 }}mm !important; } }</style>
<script>
(() => {
    const width = {{ (float) $paper }};
    const style = document.createElement('style');
    document.head.appendChild(style);
    const fit = () => {
        const roots = [...document.querySelectorAll('.r, .paper')];
        if (!roots.length) return;
        const top = (el) => el.getBoundingClientRect().top + scrollY;
        const start = top(roots[0]);
        const end = Math.max(...roots.map((el) => top(el) + el.offsetHeight));
        const cuts = [...document.querySelectorAll('.coupon, .r + .r')].map(top).filter((y) => y > start && y < end).sort((a, b) => a - b);
        let longest = 0, from = start;
        for (const y of [...cuts, end]) { longest = Math.max(longest, y - from); from = y; }
        const mm = Math.ceil(longest * 25.4 / 96) + 4;
        style.textContent = '@page { size: ' + width + 'mm ' + mm + 'mm; margin: 0; }';
        // تطبيق سطح المكتب يرسل المقاس نفسه إلى الطابعة صراحة (TAS-3273)، فلا يعتمد على ورق تعريف الطابعة
        document.documentElement.dataset.printPage = width + 'x' + mm;
    };
    fit();
    addEventListener('load', fit);
    addEventListener('beforeprint', fit);
    document.fonts?.ready.then(fit);
})();
</script>
@endunless
