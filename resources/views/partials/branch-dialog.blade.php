{{-- نافذة الفرع (يحتاج \$est): openForm('dlg-branch', \$branch->formValues(), route('manage.update', ['branch', \$branch->id])) --}}
<x-form-dialog id="dlg-branch" :label="__('فرع')" :action="route('manage.store', 'branch')" wide :tabs="true">
    <div class="fd-sec">{{ __('البيانات') }}</div>
    <div><label class="label">{{ __('النشاط') }}</label><select name="activity_id" class="input">@foreach ($est->activities->where('is_active', true)->groupBy('mode') as $mode => $acts)<optgroup label="{{ __(\App\Models\Activity::MODES[$mode] ?? $mode) }}">@foreach ($acts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</optgroup>@endforeach</select></div>
    <div><label class="label">{{ __('رمز الفرع') }}</label><input name="code" class="input" required dir="ltr" placeholder="DMM"></div>
    <div class="sm:col-span-2"><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required></div>
    <div class="sm:col-span-2"><label class="label">{{ __('نوع الفرع') }}</label><select name="site_type" class="input" required>@foreach (\App\Models\Branch::SITE_TYPES as $k => $label)<option value="{{ $k }}">{{ __($label) }}</option>@endforeach</select><p class="mt-1 text-xs text-slate-500">{{ __('المحل والمعرض والمستودع ومركز الصيانة والمكتب والمصنع فروع لها موقع فعلي. والسحابي فرع بلا محل لبيع المنتجات الرقمية أو البيع عبر الإنترنت: بلا عنوان ولا موقع، وفواتيره بعنوان المنشأة، ولا يظهر في «مواقع الفروع» ولا «الاستلام من الفرع» في المتجر.') }}</p></div>
    <div><label class="label">{{ __('الهاتف') }}</label><input name="phone" class="input" dir="ltr"></div>
    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('مفعّل') }}</label>
    <div class="fd-sec" data-when="site_type!=cloud">{{ __('العنوان الوطني') }}</div>
    <p class="-mt-1 text-xs text-slate-500 sm:col-span-2">{{ __('اختياري: يظهر في فواتير الفرع ويُرسل إلى هيئة الزكاة بدل عنوان المنشأة. اتركه فارغًا ليُستخدم عنوان المنشأة.') }}</p>
    <div><label class="label">{{ __('المدينة') }}</label><input name="address[city]" class="input"></div>
    <div><label class="label">{{ __('الحي') }}</label><input name="address[district]" class="input"></div>
    <div><label class="label">{{ __('الشارع') }}</label><input name="address[street]" class="input"></div>
    <div><label class="label">{{ __('رقم المبنى') }}</label><input name="address[building_number]" class="input" dir="ltr" inputmode="numeric" maxlength="4" placeholder="2322"></div>
    <div><label class="label">{{ __('الرقم الإضافي') }}</label><input name="address[additional_number]" class="input" dir="ltr" inputmode="numeric" maxlength="4" placeholder="8228"></div>
    <div><label class="label">{{ __('الرمز البريدي') }}</label><input name="address[postal_code]" class="input" dir="ltr" inputmode="numeric" maxlength="5" placeholder="12214"></div>
    <div><label class="label">{{ __('العنوان المختصر') }}</label><input name="address[short_address]" class="input uppercase" dir="ltr" maxlength="8" placeholder="RRRD2929"></div>
    <div class="sm:col-span-2"><label class="label">{{ __('وصف العنوان (اختياري)') }}</label><input name="address[note]" class="input" maxlength="200" placeholder="{{ __('مثل: مجمع الياسمين، بجوار البنك الأهلي، الدور الأرضي') }}"><p class="mt-1 text-xs text-slate-500">{{ __('يظهر تحت العنوان في الفاتورة.') }}</p></div>
    <div class="sm:col-span-2"><label class="label">{{ __('الموقع على الخريطة (اختياري)') }}</label><input name="map_url" class="input" dir="ltr" maxlength="500" placeholder="https://maps.app.goo.gl/…"><p class="mt-1 text-xs text-slate-500">{{ __('الصق رابط «مشاركة» من Google Maps أو Apple Maps، أو اكتب الإحداثيات مثل 24.7136, 46.6753. يظهر للعملاء زرّا «الاتجاهات» و«مشاركة الموقع» في المنيو والمتجر الإلكتروني.') }}</p></div>
</x-form-dialog>
