{{-- الوضع الفاتح أو الداكن قبل رسم الصفحة، حسب اختيار التاجر (#76): toggle يتبع زر العميل وإلا فاتح (طلب حسن #41)، وauto الجهاز فقط، وlight/dark ثابت --}}
<script>
    (m => { if (m === 'dark' || (m !== 'light' && ((m === 'toggle' && localStorage.theme === 'dark') || (m === 'auto' && matchMedia('(prefers-color-scheme: dark)').matches)))) document.documentElement.classList.add('dark'); })(@json($mode ?? 'toggle'));
</script>
