{{-- نتيجة العملية (نجاح، تنبيه، فشل): تنبيه صغير في الزاوية العلوية يختفي وحده، ويُغلق بـ ✕، ويثبت ما دام المؤشر فوقه.
     يُرسم من الخادم (يعمل بلا سكربت)، وwindow.toast(نص، نوع) يضيف تنبيهًا من السكربتات --}}
<div id="toasts" class="pointer-events-none fixed inset-x-3 top-3 z-[100] flex flex-col items-end gap-2 sm:inset-x-auto sm:end-4 sm:top-4 sm:w-96" aria-live="polite" role="status">
    @foreach (['status' => 'success', 'warning' => 'warning', 'error' => 'error'] as $key => $type)
        @if (session($key))
            @include('partials.toast', ['type' => $type, 'message' => session($key)])
        @endif
    @endforeach
    {{-- أخطاء التحقق خارج النوافذ (نافذة النموذج المعاد فتحها تعرضها بنفسها وتحذف هذا التنبيه: data-fd-banner) --}}
    @if (($withErrors ?? false) && $errors->any())
        @include('partials.toast', ['type' => 'error', 'message' => null, 'lines' => $errors->all(), 'banner' => true])
    @endif
</div>
