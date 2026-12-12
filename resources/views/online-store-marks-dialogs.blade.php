{{-- نافذتا شارة التاجر والعلامة التجارية (TAS-2962)، خارج نموذج التصميم --}}
<x-form-dialog id="dlg-store-badge" :label="__('شارة في ذيل المتجر')" :action="route('online-stores.badges.store', $store)" multipart :hint="__('تظهر بجانب شارات التوثيق المعتمدة من المنصة، ولا تغيّرها.')">
    <div><label class="label" for="sb-title">{{ __('نص الشارة') }}</label><input id="sb-title" name="title" class="input" required maxlength="60" placeholder="{{ __('مثل: موثّق في معروف') }}"></div>
    <div><label class="label" for="sb-title-en">{{ __('النص بالإنجليزية') }}</label><input id="sb-title-en" name="title_en" class="input" dir="ltr" maxlength="60" placeholder="Verified on Maroof"></div>
    <div><label class="label" for="sb-sub">{{ __('سطر ثانٍ (اختياري)') }}</label><input id="sb-sub" name="subtitle" class="input" maxlength="80" placeholder="{{ __('مثل: رقم 123456') }}"></div>
    <div><label class="label" for="sb-sub-en">{{ __('السطر الثاني بالإنجليزية') }}</label><input id="sb-sub-en" name="subtitle_en" class="input" dir="ltr" maxlength="80"></div>
    <div class="sm:col-span-2"><label class="label" for="sb-link">{{ __('الرابط (اختياري)') }}</label><input id="sb-link" name="link" class="input" dir="ltr" maxlength="300" inputmode="url" placeholder="https://…"></div>
    <div class="sm:col-span-2"><label class="label" for="sb-image">{{ __('الصورة أو الشعار') }}</label><input id="sb-image" type="file" name="image" class="input" accept=".png,.jpg,.jpeg,.webp">
        <p class="mt-1 text-xs text-slate-500">{{ __('PNG شفاف أو JPG أو WebP حتى 2 ميجابايت. اتركه فارغًا لإبقاء الصورة الحالية.') }}</p>
        <label class="mt-2 inline-flex items-center gap-2 text-xs"><input type="hidden" name="remove_image" value="0"><input type="checkbox" name="remove_image" value="1"> {{ __('إزالة الصورة الحالية') }}</label></div>
    <label class="fd-check sm:col-span-2"><input type="hidden" name="is_visible" value="0"><input type="checkbox" name="is_visible" value="1"><span class="font-medium">{{ __('تظهر في المتجر') }}</span></label>
</x-form-dialog>

<x-form-dialog id="dlg-store-brand" :label="__('علامة تجارية')" :action="route('online-stores.brands.store', $store)" multipart :hint="__('الاسم نفسه في حقل «العلامة التجارية» بالأصناف، فتفتح العلامة منتجاتها في المتجر.')">
    <div><label class="label" for="br-name">{{ __('اسم العلامة') }}</label><input id="br-name" name="name" class="input" required maxlength="100" placeholder="{{ __('مثل: سامسونج') }}"></div>
    <div><label class="label" for="br-name-en">{{ __('الاسم بالإنجليزية') }}</label><input id="br-name-en" name="name_en" class="input" dir="ltr" maxlength="100" placeholder="Samsung"></div>
    <div class="sm:col-span-2"><label class="label" for="br-logo">{{ __('الشعار') }}</label><input id="br-logo" type="file" name="logo" class="input" accept=".png,.jpg,.jpeg,.webp">
        <p class="mt-1 text-xs text-slate-500">{{ __('PNG شفاف أو JPG أو WebP حتى 2 ميجابايت. بلا شعار يظهر اسم العلامة.') }}</p>
        <label class="mt-2 inline-flex items-center gap-2 text-xs"><input type="hidden" name="remove_logo" value="0"><input type="checkbox" name="remove_logo" value="1"> {{ __('إزالة الشعار الحالي') }}</label></div>
    <label class="fd-check sm:col-span-2"><input type="hidden" name="in_store" value="0"><input type="checkbox" name="in_store" value="1"><span class="font-medium">{{ __('تظهر في قسم العلامات بالمتجر') }}</span></label>
</x-form-dialog>

<script>
    // أزرار الترتيب والإخفاء والحذف داخل نموذج التصميم: طلب مستقل بنموذج مؤقت
    document.addEventListener('click', (e) => {
        const b = e.target.closest('[data-mark-post]');
        if (!b || b.disabled || (b.dataset.confirm && !confirm(b.dataset.confirm))) return;
        const f = Object.assign(document.createElement('form'), { method: 'post', action: b.dataset.markPost });
        f.innerHTML = `<input type="hidden" name="_token" value="${document.querySelector('meta[name=csrf-token]').content}"><input type="hidden" name="action" value="${b.dataset.action}">`;
        document.body.append(f); f.submit();
    });
</script>
