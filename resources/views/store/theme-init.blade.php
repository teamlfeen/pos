{{-- الوضع الفاتح أو الداكن قبل رسم الصفحة، حسب اختيار التاجر (#76): toggle يتبع زر العميل ثم الجهاز، وauto الجهاز فقط، وlight/dark ثابت --}}
<script>
    (m => { if (m === 'dark' || (m !== 'light' && ((m === 'toggle' && localStorage.theme === 'dark') || ((m === 'auto' || !('theme' in localStorage)) && matchMedia('(prefers-color-scheme: dark)').matches)))) document.documentElement.classList.add('dark'); })(@json($mode ?? 'toggle'));
</script>
