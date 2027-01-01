{{-- naPin(): رمز العنوان الوطني لقوائم العناوين المرسومة بالسكربت (نسخة components/na-pin بمعرّف تدرّج فريد لكل رسم) --}}
<script>
    window.naPin ??= (() => {
        let n = 0;
        const label = @json(__('العنوان الوطني'));
        return () => {
            const id = 'naj' + (++n);
            return `<svg class="na-pin inline-block size-[1.15em] shrink-0 align-[-0.22em]" viewBox="0 0 24 24" fill="none" stroke-linecap="round" role="img" aria-label="${label}" data-na-pin><defs><linearGradient id="${id}" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#16a6c9"/><stop offset=".55" stop-color="#5a4fa8" class="na-mid"/><stop offset="1" stop-color="#e3263b"/></linearGradient></defs><g stroke="url(#${id})"><path d="M12 20.2 7.1 12.6a5.6 5.6 0 1 1 9.8 0Z" stroke-width="1.9" stroke-linejoin="round"/><path d="M9.2 2.3a8.6 8.6 0 0 1 6.1.4" stroke-width="1.4" stroke-dasharray="2.2 1.1"/><path d="M5.6 4.9A8.4 8.4 0 0 0 4.1 12.4M18.4 4.9a8.4 8.4 0 0 1 1.5 7.5" stroke-width="1.5" stroke-dasharray="2.6 1.2"/><path d="M5.4 15.2 9.6 21.4M18.6 15.2 14.4 21.4" stroke-width="1.4" stroke-dasharray="2.4 1.1"/></g></svg>`;
        };
    })();
</script>
