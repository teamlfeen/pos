// الوضع الفاتح/الداكن: يتحفظ في المتصفح، والافتراضي حسب إعداد الجهاز
window.toggleTheme = () => {
    const dark = document.documentElement.classList.toggle('dark');
    localStorage.setItem('theme', dark ? 'dark' : 'light');
};
