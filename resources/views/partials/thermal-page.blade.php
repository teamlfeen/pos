{{-- مقاس صفحة الطباعة الحرارية (BUG-3685): «size: 72mm auto» غير صالح فيتجاهله المتصفح ويطبع على ورق الطابعة الافتراضي
     (لفة بطول أمتار، ويبدأ من أول المنطقة القابلة للطباعة فيُقص الطرف الأيمن). نحسب طول المحتوى ونعطي الصفحة مقاسًا صريحًا:
     العرض = المنطقة القابلة للطباعة، والطول = أطول جزء (الجزء الذي يبدأ صفحة جديدة كالقسيمة وإيصال الشبكة صفحة مستقلة). --}}
{{-- والصفحة بعرض الورق كله (80 أو 58) والإيصال في وسطها (طلب حسن 09/12، BUG-3705/BUG-3710). موضع رأس الطابعة على الورق يختلف بين
     التعريفات: في VIP قُص الطرف الأيمن حين كان المحتوى بعرض 72، ثم الأيسر حين أُزيح يسارًا. لذلك النص في الوسط بحاشية تُبقيه داخل
     رأس عرضه 72 ملم أينما وقع على ورق 80 (من 8.5 إلى 71.5 ملم)، ولورق 58 من 7.5 إلى 50.5 ملم. --}}
@unless ($forPdf ?? false)
@php $paper = $mm <= 48 ? $mm + 10 : $mm + 8; $side = ($paper - $mm) / 2; $pad = $mm <= 48 ? 2.5 : 4.5; @endphp
<style>@media print { html, body { width: {{ $paper }}mm; } .r, .paper { margin-left: {{ $side }}mm !important; margin-right: {{ $side }}mm !important; padding-left: {{ $pad }}mm !important; padding-right: {{ $pad }}mm !important; } }</style>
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
