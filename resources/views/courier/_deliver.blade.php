{{-- نافذتا التسليم وتعذّر التسليم (TAS-3370، المرحلة 3). تُفتح بـ deliverShipment(قيم) وfailShipment(رابط):
     الحقول الشرطية (التحصيل، والهوية، والتوقيع، والصورة) تظهر حسب نوع الشحنة، والموقع يُلتقط من الجهاز إن سمح --}}
<x-form-dialog id="dlg-deliver" :label="__('تسليم الشحنة')" :title="__('تسليم الشحنة')" :action="route('courier.shipments.index')" multipart :submit="__('تأكيد التسليم')">
    <input type="hidden" name="_cod" value="0"><input type="hidden" name="_id" value="0"><input type="hidden" name="_sig" value="0" data-on-open>
    <input type="hidden" name="lat"><input type="hidden" name="lng"><input type="hidden" name="signature">
    <p class="text-sm sm:col-span-2" data-deliver-head></p>
    <div><label class="label" for="dl-name">{{ __('اسم المستلم') }}</label><input id="dl-name" name="recipient_name" class="input" required maxlength="120"></div>
    <div><label class="label" for="dl-rel">{{ __('صلته بالمستلم') }}</label>
        <select id="dl-rel" name="relation" class="input">@foreach (\App\Courier\Operations::RELATIONS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    <div><label class="label" for="dl-code">{{ __('رمز التسليم') }}</label><input id="dl-code" name="code" class="input tabular-nums" dir="ltr" inputmode="numeric" maxlength="6" autocomplete="off">
        <p class="mt-1 text-xs text-slate-500">{{ __('وصل المستلمَ في الرسالة. إلزامي في الاستلام من نقطة أو خزانة.') }}</p></div>
    <div data-when="_id=1"><label class="label" for="dl-idn">{{ __('رقم هوية المستلم') }}</label><input id="dl-idn" name="id_number" class="input tabular-nums" dir="ltr" maxlength="30" required></div>
    <div class="sm:col-span-2" data-when="_cod=1"><label class="label" for="dl-cod">{{ __('طريقة التحصيل') }}</label>
        <select id="dl-cod" name="cod_method" class="input" required>@foreach (\App\Courier\Operations::COD_METHODS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    <div class="sm:col-span-2">
        <div class="mb-1 flex items-center justify-between gap-2"><span class="label !mb-0">{{ __('توقيع المستلم') }}</span>
            <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" onclick="podSig.clear()">{{ __('مسح التوقيع') }}</button></div>
        <canvas id="dl-pad" class="block h-40 w-full touch-none rounded-xl border-2 border-dashed border-slate-300 bg-white dark:border-slate-600" aria-label="{{ __('وقّع هنا بإصبعك أو بالقلم') }}"></canvas>
        <p class="mt-1 text-xs text-slate-500" data-sig-hint></p>
    </div>
    <div class="sm:col-span-2"><label class="label" for="dl-photo">{{ __('صورة عند التسليم') }}</label><input id="dl-photo" type="file" name="photo" accept="image/*" capture="environment" class="input"></div>
</x-form-dialog>

<x-form-dialog id="dlg-fail" :label="__('تعذّر التسليم')" :title="__('تعذّر التسليم')" :action="route('courier.shipments.index')" :submit="__('تسجيل')">
    <div class="sm:col-span-2"><label class="label" for="fl-note">{{ __('السبب') }}</label>
        <input id="fl-note" name="note" class="input" required maxlength="250" list="fail-reasons">
        <datalist id="fail-reasons">@foreach ([__('المستلم لا يرد'), __('العنوان غير صحيح'), __('المستلم طلب موعدًا آخر'), __('رفض الاستلام'), __('لم يدفع مبلغ التحصيل')] as $r)<option value="{{ $r }}">@endforeach</datalist></div>
</x-form-dialog>

<script>
    const podSig = (() => {
        const c = document.getElementById('dl-pad'), ctx = c.getContext('2d');
        let drawn = false, last = null;
        const fit = () => {
            const r = c.getBoundingClientRect(), d = window.devicePixelRatio || 1;
            c.width = r.width * d; c.height = r.height * d;
            ctx.setTransform(d, 0, 0, d, 0, 0); ctx.lineWidth = 2.4; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#000';
            drawn = false;
        };
        const at = e => { const r = c.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; };
        c.addEventListener('pointerdown', e => { c.setPointerCapture(e.pointerId); last = at(e); ctx.beginPath(); ctx.arc(last[0], last[1], 1.1, 0, 7); ctx.fill(); drawn = true; });
        c.addEventListener('pointermove', e => { if (!last) return; const p = at(e); ctx.beginPath(); ctx.moveTo(...last); ctx.lineTo(...p); ctx.stroke(); last = p; });
        ['pointerup', 'pointercancel', 'pointerleave'].forEach(t => c.addEventListener(t, () => { last = null; }));
        const form = c.closest('form');
        form.addEventListener('submit', e => {
            form.elements.signature.value = drawn ? c.toDataURL('image/png') : '';
            if (!drawn && form.elements._sig.value === '1') { e.preventDefault(); e.stopImmediatePropagation(); window.toast(__('نوع الشحنة يتطلب توقيع المستلم.'), 'warning'); }
        }, true);
        return {fit, clear: () => { ctx.clearRect(0, 0, c.width, c.height); drawn = false; }};
    })();
    // s = {url, number, receiver, cod, cod_label, id, sig, photo}
    function deliverShipment(s) {
        openForm('dlg-deliver', {_cod: s.cod ? 1 : 0, _id: s.id ? 1 : 0, _sig: s.sig ? 1 : 0, recipient_name: s.receiver, relation: 'self'}, s.url, 'POST');
        const form = document.getElementById('dlg-deliver').querySelector('form');
        form.querySelector('[data-deliver-head]').textContent = s.number + (s.cod ? ' · ' + __('حصّل :amount').replace(':amount', s.cod_label) : '');
        form.querySelector('[data-sig-hint]').textContent = s.sig ? __('نوع الشحنة يتطلب توقيع المستلم.') : __('اختياري.');
        form.elements.photo.required = !!s.photo;
        requestAnimationFrame(podSig.fit);
        navigator.geolocation?.getCurrentPosition(p => { form.elements.lat.value = p.coords.latitude; form.elements.lng.value = p.coords.longitude; }, () => {}, {timeout: 8000});
    }
    function failShipment(url) { openForm('dlg-fail', {}, url, 'POST'); }
</script>
