{{-- نافذة الفرع (يحتاج \$est): openForm('dlg-branch', \$branch->formValues(), route('manage.update', ['branch', \$branch->id])) --}}
<x-form-dialog id="dlg-branch" :label="__('فرع')" :action="route('manage.store', 'branch')" wide :tabs="true" multipart>
    <div class="fd-sec">{{ __('البيانات') }}</div>
    <div><label class="label">{{ __('النشاط') }}</label><select name="activity_id" class="input" data-on-open onchange="const s = (this.selectedOptions[0]?.dataset.sites || '').split(','), t = this.form.elements.site_type; [...t.options].forEach((o) => { o.hidden = o.disabled = (o.value === 'cloud' || !s.includes(o.value)) && o.value !== t.value; });">@foreach ($est->activities->where('is_active', true)->groupBy('mode') as $mode => $acts)<optgroup label="{{ __(\App\Models\Activity::MODES[$mode] ?? $mode) }}">@foreach ($acts as $a)<option value="{{ $a->id }}" data-sites="{{ implode(',', array_unique([...\App\Support\ActivityCatalog::siteTypes(\App\Models\Branch::SITE_TYPES, [$a->kind]), ...(\App\Support\Addons::chosen($est, 'workshop') ? ['service_center'] : [])])) }}">{{ $a->name }}</option>@endforeach</optgroup>@endforeach</select></div>
    <div><label class="label">{{ __('رمز الفرع') }}</label><input name="code" class="input" required dir="ltr" placeholder="DMM"></div>
    <div class="sm:col-span-2"><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required></div>
    {{-- قنوات الفرع (TAS-3866): محل فعلي، ومتجر إلكتروني، ومنيو إلكتروني، قناة أو أكثر (أو قناة واحدة إن قصرتها المنصة).
         بلا «محل» يكون الفرع بلا مقر (site_type = cloud)، ومعه نوع المقر. والخادم يتحقق (BranchChannels::assertValid) --}}
    @php $chSingle = \App\Services\BranchChannels::single($est); $chOffered = \App\Services\BranchChannels::offered($est); $chLock = \App\Platform\PosControls::lock($est, 'branch_channels'); @endphp
    <fieldset class="sm:col-span-2" data-br-channels data-single="{{ $chSingle ? 1 : 0 }}"><legend class="label">{{ __('قنوات البيع') }}</legend>
        <input type="hidden" name="channels_sent" value="1">
        <div class="grid gap-2 sm:grid-cols-3">
            {{-- المعروض ما يعمل لأنشطة المنشأة وإضافاتها فقط (TAS-3969): لا منيو لتجزئة بلا «المنيو الإلكتروني للتجزئة» --}}
            @foreach (\Illuminate\Support\Arr::only(\App\Services\BranchChannels::CHANNELS, $chOffered) as $k => $label)
                <label class="fd-check"><input type="checkbox" name="channels[]" value="{{ $k }}" @checked($k === 'shop' || (! $chSingle && $k === 'menu'))><span><span class="block font-medium">{{ __($label) }}</span><span class="text-xs text-slate-500">{{ __(\App\Services\BranchChannels::HINTS[$k]) }}</span></span></label>
            @endforeach
        </div>
        <p class="mt-1 text-xs text-slate-500">{{ $chSingle ? __('المنصة تسمح بقناة واحدة لكل فرع، فللقناة الأخرى أضف فرعًا مستقلًا. وكل فرع يُحسب في اشتراكك.') : (in_array('menu', $chOffered, true) ? __('اختر قناة أو أكثر للفرع نفسه. والأسرة المنتجة التي تبيع من البيت تختار «منيو إلكتروني» وحده بلا محل. وكل فرع يُحسب في اشتراكك أيًّا كانت قنواته.') : __('اختر قناة أو أكثر للفرع نفسه. وكل فرع يُحسب في اشتراكك أيًّا كانت قنواته.')) }}@if ($chLock && filled($chLock['reason'] ?? null)) <span data-channels-lock>{{ __('سبب المنصة: :reason', ['reason' => $chLock['reason']]) }}</span>@endif</p>
        <p class="mt-1 text-xs text-slate-500" data-br-noshop hidden>{{ __('الفرع بلا محل فواتيره بعنوان المنشأة، ولا يظهر في «مواقع الفروع». وإن كان للزبائن مكان يستلمون منه فحدده في تبويب «نقطة الاستلام».') }}</p>
    </fieldset>
    <div class="sm:col-span-2" data-br-site><label class="label" for="br-site">{{ __('نوع المقر') }}</label><select id="br-site" name="site_type" class="input" required>@foreach (\Illuminate\Support\Arr::except(\App\Models\Branch::SITE_TYPES, 'cloud') as $k => $label)<option value="{{ $k }}">{{ __($label) }}</option>@endforeach<option value="cloud" hidden>{{ __('بلا مقر') }}</option></select></div>
    <div><label class="label">{{ __('الجوال') }}</label><input name="phone" class="input" dir="ltr" inputmode="tel" placeholder="05XXXXXXXX"></div>
    <div><label class="label">{{ __('واتساب') }}</label><input name="whatsapp" class="input" dir="ltr" inputmode="tel" maxlength="20" placeholder="05XXXXXXXX"><p class="mt-1 text-xs text-slate-500">{{ __('يظهر للعملاء زر «واتساب» برسالة جاهزة في صفحة مواقع الفروع بالمتجر.') }}</p></div>
    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('مفعّل') }}</label>
    {{-- نوع فرع النادي وفئة صالته (TAS-3623): يتحقق منهما الاستقبال والبيع، ويظهران في البوابة --}}
    @if (\App\Services\GymMemberships::club($est))
        <div class="fd-sec" data-when="site_type!=cloud">{{ __('النادي') }}</div>
        <div><label class="label" for="br-cg">{{ __('لمن الفرع') }}</label><select id="br-cg" name="club_gender" class="input"><option value="">{{ __('لم يُحدَّد (مختلط)') }}</option>@foreach (\App\Models\Branch::CLUB_GENDERS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select>
            <p class="mt-1 text-xs text-slate-500">{{ __('الاستقبال يرفض دخول من لا يناسبه الفرع، ونقطة البيع لا تبيع فيه باقة لا تناسبه.') }}</p></div>
        <div><label class="label" for="br-ct">{{ __('فئة الصالة') }}</label><select id="br-ct" name="club_tier" class="input"><option value="">{{ __('لم تُحدَّد') }}</option>@foreach (\App\Models\Branch::CLUB_TIERS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select>
            <p class="mt-1 text-xs text-slate-500">{{ __('تُقصر الباقة على فئات صالات من صفحة الباقات، مثل باقة بريميوم لفروع بريميوم.') }}</p></div>
    @endif
    {{-- بيانات الفرع في ترويسة عقد الإيجار والمستندات الرسمية (TAS-3230) --}}
    <div class="fd-sec">{{ __('بيانات المستندات') }}</div>
    <p class="-mt-1 text-xs text-slate-500 sm:col-span-2">{{ __('تظهر في ترويسة عقد الإيجار مع الجوال والواتساب والعنوان. والسجل التجاري يحل محل سجل المنشأة إن كان للفرع سجل فرعي.') }}</p>
    <div><label class="label" for="br-ci-en">{{ __('اسم الفرع بالإنجليزية') }}</label><input id="br-ci-en" name="contact_info[name_en]" class="input" dir="ltr" maxlength="120" placeholder="Jazan Branch"></div>
    <div><label class="label" for="br-ci-addr-en">{{ __('عنوان الفرع بالإنجليزية') }}</label><input id="br-ci-addr-en" name="contact_info[address_en]" class="input" dir="ltr" maxlength="200" placeholder="King Fahd Rd, Al Rawdah, Jazan"></div>
    <div><label class="label" for="br-ci-tel">{{ __('الهاتف الثابت') }}</label><input id="br-ci-tel" name="contact_info[landline]" class="input" dir="ltr" inputmode="tel" maxlength="20" placeholder="0173221100"></div>
    <div><label class="label" for="br-ci-mail">{{ __('البريد الإلكتروني') }}</label><input id="br-ci-mail" name="contact_info[email]" type="email" class="input" dir="ltr" maxlength="120" placeholder="jazan@example.com"></div>
    <div><label class="label" for="br-ci-web">{{ __('الموقع الإلكتروني') }}</label><input id="br-ci-web" name="contact_info[website]" class="input" dir="ltr" maxlength="120" placeholder="example.com"></div>
    <div><label class="label" for="br-ci-cr">{{ __('السجل التجاري للفرع') }}</label><input id="br-ci-cr" name="contact_info[cr_number]" class="input" dir="ltr" inputmode="numeric" maxlength="10" placeholder="5900134504"></div>
    {{-- نقطة استلام الفرع السحابي (طلب حسن #15، TAS-3047): هي نفسها «مكان الاستلام» في إعدادات المنيو --}}
    <div class="fd-sec" data-when="site_type=cloud">{{ __('نقطة الاستلام') }}</div>
    <div class="sm:col-span-2"><label class="label" for="br-pt">{{ __('هل للفرع نقطة استلام يأتي إليها الزبائن؟') }}</label>
        <select id="br-pt" name="point[on]" class="input"><option value="0">{{ __('لا: البيع بالتوصيل أو الشحن فقط') }}</option><option value="1">{{ __('نعم: يستلم الزبون طلبه من نقطة محددة') }}</option></select></div>
    <div data-pt><label class="label" for="br-pt-name">{{ __('اسم نقطة الاستلام') }}</label><input id="br-pt-name" name="point[name]" class="input" maxlength="80" placeholder="{{ __('مثل: بوابة 3 — مجمع المطابخ') }}"></div>
    <div data-pt><label class="label" for="br-pt-addr">{{ __('عنوان النقطة (اختياري)') }}</label><input id="br-pt-addr" name="point[address]" class="input" maxlength="200"></div>
    {{-- شعار نقطة الاستلام (TAS-3776): منفصل عن شعار المتجر، ويظهر في شارة الذيل وخيار الاستلام وصفحة الطلب --}}
    <div data-pt class="sm:col-span-2"><label class="label" for="br-pt-logo">{{ __('شعار نقطة الاستلام (اختياري)') }}</label>
        <div class="flex items-center gap-3"><input type="text" hidden name="point_logo_url" disabled data-pt-logo-url><img alt="" hidden class="size-12 shrink-0 rounded-lg bg-white object-contain p-1 ring-1 ring-slate-200 dark:ring-slate-700" data-pt-logo-img>
            <input id="br-pt-logo" type="file" name="point[logo]" accept="image/jpeg,image/png,image/webp" class="input min-w-0 flex-1"></div>
        <label class="mt-1 hidden items-center gap-2 text-xs text-slate-500" data-pt-logo-rm><input type="hidden" name="point[logo_remove]" value="0"><input type="checkbox" name="point[logo_remove]" value="1" class="size-4">{{ __('حذف الشعار') }}</label>
        <p class="mt-1 text-xs text-slate-500">{{ __('مثل شعار المطعم أو المحل الذي يستلم منه الزبون. بدونه تظهر أيقونة متجر.') }}</p></div>
    <div data-pt class="sm:col-span-2"><label class="label" for="br-pt-note">{{ __('الوصف وإرشادات الوصول') }}</label><input id="br-pt-note" name="point[note]" class="input" maxlength="200" placeholder="{{ __('مثل: المدخل الخلفي، اتصل عند الوصول') }}"></div>
    <div data-pt class="sm:col-span-2"><p class="label">{{ __('موقع النقطة على الخريطة') }}</p>@include('partials.place-picker', ['name' => 'point'])
        <p class="mt-1 text-xs text-slate-500">{{ __('يراها الزبون في المنيو والمتجر مع رابط الاتجاهات، وتعدّلها لاحقًا من هنا أو من إعدادات المنيو.') }}</p></div>
    <div class="fd-sec" data-when="site_type!=cloud">{{ __('العنوان الوطني') }}</div>
    <p class="-mt-1 text-xs text-slate-500 sm:col-span-2">{{ __('اختياري: يظهر في فواتير الفرع ويُرسل إلى هيئة الزكاة بدل عنوان المنشأة. اتركه فارغًا ليُستخدم عنوان المنشأة.') }}</p>
    {{-- كعنوان التوصيل وعنوان العميل (TAS-3390): العنوان المختصر بجواره «جلب الموقع» و«من الخريطة» (geo-picker.js)، وبلا مفتاح Google خريطة
         OpenStreetMap (address-map.js). الموقع المختار يكتب إحداثياته في «الموقع على الخريطة» فيحسب منها Branch الإحداثيات (lat/lng) --}}
    @unless (\App\Support\GoogleMaps::enabled())
    <div class="sm:col-span-2"><button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick="addressMap(this)" data-addr-toggle>{{ __('تحديد الموقع على الخريطة') }}</button></div>
    @include('partials.geo-osm')
    @endunless
    <input type="hidden" name="lat" data-addr="lat"><input type="hidden" name="lng" data-addr="lng">
    @include('partials.geo-short', ['id' => 'br-short', 'name' => 'address[short_address]', 'prefix' => 'address', 'addr' => true])
    <div><label class="label" for="br-city">{{ __('المدينة') }}</label><input id="br-city" name="address[city]" class="input" maxlength="100" data-addr="city"></div>
    <div><label class="label" for="br-dist">{{ __('الحي') }}</label><input id="br-dist" name="address[district]" class="input" maxlength="100" data-addr="district"></div>
    <div class="sm:col-span-2"><label class="label" for="br-street">{{ __('الشارع') }}</label><input id="br-street" name="address[street]" class="input" maxlength="150" data-addr="street"></div>
    <div class="grid grid-cols-3 items-end gap-2 sm:col-span-2">
        <div><label class="label" for="br-bld">{{ __('رقم المبنى') }}</label><input id="br-bld" name="address[building_number]" class="input tabular-nums" dir="ltr" inputmode="numeric" maxlength="4" pattern="\d{4}" placeholder="2322" data-addr="building"></div>
        <div><label class="label" for="br-add">{{ __('الرقم الإضافي') }}</label><input id="br-add" name="address[additional_number]" class="input tabular-nums" dir="ltr" inputmode="numeric" maxlength="4" pattern="\d{4}" placeholder="8228" data-addr="additional_number"></div>
        <div><label class="label" for="br-zip">{{ __('الرمز البريدي') }}</label><input id="br-zip" name="address[postal_code]" class="input tabular-nums" dir="ltr" inputmode="numeric" maxlength="5" pattern="\d{5}" placeholder="12214" data-addr="postal_code"></div>
    </div>
    <div class="sm:col-span-2"><label class="label">{{ __('وصف العنوان (اختياري)') }}</label><input name="address[note]" class="input" maxlength="200" placeholder="{{ __('مثل: مجمع الياسمين، بجوار البنك الأهلي، الدور الأرضي') }}"><p class="mt-1 text-xs text-slate-500">{{ __('يظهر تحت العنوان في الفاتورة.') }}</p></div>
    <div class="sm:col-span-2"><label class="label">{{ __('الموقع على الخريطة (اختياري)') }}</label><input name="map_url" class="input" dir="ltr" data-geo-url maxlength="500" placeholder="https://maps.app.goo.gl/…"><p class="mt-1 text-xs text-slate-500">{{ __('الصق رابط «مشاركة» من Google Maps أو Apple Maps، أو اكتب الإحداثيات مثل 24.7136, 46.6753. يظهر للعملاء زرّا «الاتجاهات» و«مشاركة الموقع» في المنيو والمتجر الإلكتروني.') }}</p></div>
    {{-- ملكية المقر (طلب حسن #117): الملك ببياناته، وعقد الإيجار ودفعاته والخدمات في تبويبات الفرع (TAS-2865) --}}
    <div class="fd-sec" data-when="site_type!=cloud">{{ __('الملكية والخدمات') }}</div>
    <div class="sm:col-span-2"><label class="label" for="br-own">{{ __('ملكية المقر') }}</label>
        <select id="br-own" name="ownership" class="input"><option value="">{{ __('لم تُحدَّد') }}</option>@foreach (\App\Models\Branch::OWNERSHIP as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    <div data-owned><label class="label" for="br-since">{{ __('تاريخ التملك') }}</label><input id="br-since" name="owned_since" type="date" class="input" dir="ltr"></div>
    <div data-owned><label class="label" for="br-value">{{ __('قيمة العقار') }}</label><input id="br-value" name="property_value" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr"></div>
    <div data-owned class="sm:col-span-2"><label class="label" for="br-deed">{{ __('رقم الصك') }}</label><input id="br-deed" name="deed_number" class="input" dir="ltr" maxlength="60"></div>
    <p class="rounded-xl bg-slate-50 p-3 text-sm text-slate-600 sm:col-span-2 dark:bg-slate-800/60 dark:text-slate-300">{{ __('عقد الإيجار ودفعاته وتنبيهات استحقاقه، والخدمات (الكهرباء والماء والاتصالات) وفواتيرها الشهرية، والربح والخسارة: افتح الفرع من القائمة، ثم تبويبات «الملكية والإيجار» و«الخدمات» و«الربح والخسارة».') }}</p>
</x-form-dialog>
<script>
    // بيانات التملك تظهر للمقر المملوك فقط (وتتعطل فلا تُرسل لغيره)، ونقطة الاستلام بحقولها مع «نعم»
    (() => {
        const dlg = document.getElementById('dlg-branch'), sel = document.getElementById('br-own');
        const sync = () => dlg.querySelectorAll('[data-owned]').forEach((d) => { d.hidden = sel.value !== 'owned'; d.querySelectorAll('input').forEach((i) => { if (!sel.disabled) i.disabled = d.hidden; }); });
        // حقول نقطة الاستلام تظهر مع «نعم»، وتبقى قيمها لو أُغلقت مؤقتًا
        const pt = document.getElementById('br-pt');
        const syncPt = () => dlg.querySelectorAll('[data-pt]').forEach((d) => { d.hidden = pt.value !== '1'; d.querySelector('[name="point[name]"]')?.toggleAttribute('required', !d.hidden && !pt.disabled); });
        sel.addEventListener('change', sync);
        pt.addEventListener('change', syncPt);
        // معاينة الشعار الحالي (القيمة من formValues في حقل مخفي معطّل لا يُرسل)
        const syncLogo = () => { const url = dlg.querySelector('[data-pt-logo-url]').value, img = dlg.querySelector('[data-pt-logo-img]'), rm = dlg.querySelector('[data-pt-logo-rm]');
            img.hidden = !url; url ? img.src = url : img.removeAttribute('src'); rm.classList.toggle('hidden', !url); rm.classList.toggle('flex', !!url); };
        // القنوات: «محل» يُظهر نوع المقر، وبدونه الفرع بلا مقر (cloud). وقناة واحدة إن قصرتها المنصة
        const chs = [...dlg.querySelectorAll('[name="channels[]"]')], site = document.getElementById('br-site'), single = dlg.querySelector('[data-br-channels]').dataset.single === '1';
        const syncCh = (e) => {
            if (single && e?.target.checked) chs.forEach((c) => { if (c !== e.target) c.checked = false; });
            const shop = chs.find((c) => c.value === 'shop').checked;
            dlg.querySelector('[data-br-site]').hidden = !shop;
            dlg.querySelector('[data-br-noshop]').hidden = shop;
            if (!shop) site.value = 'cloud'; else if (site.value === 'cloud') site.value = 'store';
            [...site.options].forEach((o) => { if (o.value === 'cloud') o.hidden = true; o.disabled = o.value === 'cloud' ? shop : o.disabled; });
            chs[0].setCustomValidity(chs.some((c) => c.checked) ? '' : @js(__('اختر قناة بيع واحدة على الأقل للفرع.')));
        };
        chs.forEach((c) => c.addEventListener('change', syncCh));
        new MutationObserver(() => dlg.open && setTimeout(() => { sync(); syncPt(); syncLogo(); syncCh(); site.dispatchEvent(new Event('change', { bubbles: true })); })).observe(dlg, { attributes: true, attributeFilter: ['open'] });
    })();
</script>
