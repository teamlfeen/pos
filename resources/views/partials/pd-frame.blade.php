{{-- داخل نافذة المعاينة (printDialog) يُخفى شريط الصفحة قبل رسمها، فلا يظهر ثم يختفي؛ أزراره تنتقل إلى رأس النافذة --}}
<script>if (window.self !== window.top) document.documentElement.classList.add('pd-in');</script>
<style>.pd-in [data-pd-toolbar], .pd-in .toolbar { display: none !important; }</style>
