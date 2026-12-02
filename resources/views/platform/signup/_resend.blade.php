{{-- زر إعادة الإرسال معطّل بعدّاد حتى تنتهي مهلة الإرسال السابق --}}
<script>
    document.querySelectorAll('[data-resend]').forEach((btn) => {
        let left = parseInt(btn.dataset.resend, 10) || 0;
        const tick = () => {
            btn.disabled = left > 0;
            btn.textContent = left > 0 ? btn.dataset.waitLabel.replace(':s', left) : btn.dataset.label;
            if (left-- > 0) setTimeout(tick, 1000);
        };
        tick();
    });
</script>
