{{-- تصميم المتجر ← التذييل (TAS-2785): كل عنصر يختفي من المتجر إن تُرك فارغًا --}}
@php
    $S = \App\Models\OnlineStore::class;
    $groups = $f['groups'] ?? [['title' => __('روابط مهمة', [], 'ar'), 'title_en' => __('روابط مهمة', [], 'en'), 'links' => [['kind' => 'policies'], ['kind' => 'privacy'], ['kind' => 'terms']]]];
    $linkData = [
        'kinds' => collect($S::LINK_KINDS)->map(fn ($l) => __($l)),
        'page' => $pages->map(fn ($p) => ['v' => $p->slug, 't' => $p->title.($p->is_active ? '' : ' ('.__('مخفية').')')])->values(),
        'category' => $cats->map(fn ($c) => ['v' => $c['cat'], 't' => $c['path']])->values(),
        'product' => $products->map(fn ($p) => ['v' => $p['pid'], 't' => $p['name']])->values(),
    ];
@endphp
<div class="grid gap-5 lg:grid-cols-2" id="panel-footer" data-panel="footer">
    <input type="hidden" name="footer_form" value="1">
    <div class="space-y-5">
        <section class="card space-y-3">
            <h2 class="text-base font-bold">{{ __('نبذة المتجر') }}</h2>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="footer[logo]" value="0"><input type="checkbox" name="footer[logo]" value="1" @checked($f['logo'])> {{ __('الشعار بجانب اسم المتجر') }}</label>
            <div><label class="label" for="ft-about">{{ __('النبذة') }}</label><textarea id="ft-about" name="footer[about]" rows="3" maxlength="400" class="input" placeholder="{{ $store->tagline ?: __('سطران عن متجرك وما يميّزه') }}">{{ old('footer.about', $f['about']) }}</textarea></div>
            <div><label class="label" for="ft-about-en">{{ __('النبذة بالإنجليزية (اختياري)') }}</label><textarea id="ft-about-en" name="footer[about_en]" rows="2" maxlength="400" class="input" dir="ltr">{{ old('footer.about_en', $f['about_en']) }}</textarea></div>
        </section>

        <section class="card">
            <h2 class="text-base font-bold">{{ __('تواصل معنا') }}</h2>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <div><label class="label" for="ft-wa">{{ __('واتساب') }}</label><input id="ft-wa" name="footer[contact][whatsapp]" value="{{ old('footer.contact.whatsapp', $f['contact']['whatsapp']) }}" class="input" dir="ltr" inputmode="tel" maxlength="20" placeholder="05xxxxxxxx"></div>
                <div><label class="label" for="ft-phone">{{ __('الجوال') }}</label><input id="ft-phone" name="footer[contact][phone]" value="{{ old('footer.contact.phone', $f['contact']['phone']) }}" class="input" dir="ltr" inputmode="tel" maxlength="20" placeholder="05xxxxxxxx"></div>
                <div><label class="label" for="ft-tg">{{ __('تيليجرام') }}</label><input id="ft-tg" name="footer[contact][telegram]" value="{{ old('footer.contact.telegram', $f['contact']['telegram']) }}" class="input" dir="ltr" maxlength="100" placeholder="@store {{ __('أو') }} https://t.me/…"></div>
                <div><label class="label" for="ft-email">{{ __('البريد الإلكتروني') }}</label><input id="ft-email" type="email" name="footer[contact][email]" value="{{ old('footer.contact.email', $f['contact']['email']) }}" class="input" dir="ltr" maxlength="120"></div>
            </div>
            <label class="mt-3 flex items-center gap-2 text-sm"><input type="hidden" name="footer[whatsapp_float]" value="0"><input type="checkbox" name="footer[whatsapp_float]" value="1" @checked($f['whatsapp_float'])> {{ __('زر واتساب عائم في كل الصفحات') }}</label>
        </section>

        <section class="card">
            <h2 class="text-base font-bold">{{ __('حسابات التواصل الاجتماعي') }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('اسم الحساب (مثل ‎@store) أو رابطه الكامل. يظهر رمز كل حساب تكتبه.') }}</p>
            {{-- شكل الأيقونات في الذيل و«تواصل معنا» (TAS-3059) --}}
            <fieldset class="mt-3" data-social-style>
                <legend class="label">{{ __('شكل الأيقونات') }}</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach (\App\Support\SocialBrand::STYLES as $k => $l)
                        <label class="chip gap-2"><input type="radio" name="footer[social_style]" value="{{ $k }}" class="sr-only" @checked($f['social_style'] === $k)>
                            <span class="flex -space-x-1.5 rtl:space-x-reverse" aria-hidden="true">@foreach (['instagram', 'snapchat', 'x', 'whatsapp'] as $i)@if ($k === 'brand')@include('store.social-badge', ['icon' => $i, 'size' => 'size-6'])@else<span class="grid size-6 place-items-center rounded-full border border-slate-300 bg-white text-slate-600 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-300">@include('store.social-icon', ['icon' => $i, 'class' => 'size-3'])</span>@endif @endforeach</span>{{ __($l) }}</label>
                    @endforeach
                </div>
            </fieldset>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                @foreach ($S::SOCIALS as $k => $label)
                    <div><label class="label inline-flex items-center gap-1.5" for="ft-s-{{ $k }}">@include('store.social-icon', ['icon' => $k, 'class' => 'h-3.5 w-3.5']){{ __($label) }}</label><input id="ft-s-{{ $k }}" name="footer[social][{{ $k }}]" value="{{ old('footer.social.'.$k, $f['social'][$k]) }}" class="input" dir="ltr" maxlength="300" placeholder="https://…"></div>
                @endforeach
            </div>
        </section>
    </div>

    <div class="space-y-5">
        <section class="card">
            <div class="flex items-center justify-between gap-2"><h2 class="text-base font-bold">{{ __('مجموعات الروابط') }}</h2><span class="text-xs text-slate-500">{{ __('حتى :n مجموعات', ['n' => $S::MAX_LINK_GROUPS]) }}</span></div>
            <p class="mt-1 text-xs text-slate-500">{{ __('مثل «روابط مهمة». الرابط صفحة من المتجر (سياسة، أو قسم، أو منتج، أو صفحة كتبتها) أو رابط خارجي يفتح في تبويب جديد. اترك الاسم فارغًا ليظهر اسم الصفحة.') }}</p>
            <div class="mt-3 space-y-3" id="ftGroups"></div>
            <button type="button" class="btn btn-ghost mt-3 !py-1.5 text-sm" id="ftAddGroup">+ {{ __('مجموعة') }}</button>
        </section>

        <section class="card">
            @php
                $legalEst = $store->establishment;
                $legalApproved = (array) $legalEst->legal_approved;
                $badgeInfo = ['sbc' => [__('موثّق لدى منصة الأعمال'), $legalEst->sbc_url], 'freelance' => [__('وثيقة العمل الحر'), $legalEst->legal_type === 'freelance' ? $legalEst->freelance_number : null], 'cr' => [__('الرقم الموحد'), $legalEst->legal_type === 'freelance' ? null : $legalEst->cr_number], 'vat' => [__('الرقم الضريبي'), $legalEst->legal_type === 'freelance' ? null : $legalEst->vat_number]];
            @endphp
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base font-bold">{{ __('شارات التوثيق') }}</h2>
                <span class="badge {{ $legalEst->legalStateBadge() }}" data-legal-state="{{ $legalEst->legal_status }}">{{ $legalEst->legalStateLabel() }}</span>
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ __('تُكتب الأرقام ورابط منصة الأعمال في «بيانات المنشأة ← تعديل المنشأة ← التوثيق»، وتظهر الشارة في المتجر بعد أن تعتمدها إدارة المنصة. اختر هنا ما يظهر منها.') }} <a href="{{ route('structure') }}" class="font-semibold underline-offset-4 hover:underline">{{ __('بيانات المنشأة') }}</a></p>
            @if ($legalEst->legal_status === 'rejected' && $legalEst->legal_note)<p class="mt-1 text-xs font-semibold">{{ __('سبب عدم الاعتماد: :reason', ['reason' => $legalEst->legal_note]) }}</p>@endif
            <input type="hidden" name="footer[badges][]" value="">
            <div class="mt-3 grid gap-2 sm:grid-cols-2" data-footer-badge-picks>
                @foreach ($badgeInfo as $k => [$label, $value])
                    @php $ok = isset($legalApproved[$k]); @endphp
                    <label class="fd-check min-w-0">
                        <input type="checkbox" name="footer[badges][]" value="{{ $k }}" @checked(in_array($k, $f['badges'], true))>
                        <span class="min-w-0 flex-1"><span class="block font-medium">{{ $label }}</span>
                            <span class="block truncate text-xs text-slate-500" dir="ltr">{{ $ok && $k !== 'sbc' ? $legalApproved[$k] : ($value ?: '—') }}</span>
                            <span class="text-xs {{ $ok ? 'font-semibold' : 'text-slate-500' }}">{{ $ok ? __('معتمدة') : ($value ? __('بانتظار الاعتماد') : __('غير مُدخلة')) }}</span></span>
                    </label>
                @endforeach
            </div>
        </section>

        @include('online-store-design-marks')

        <section class="card">
            <h2 class="text-base font-bold">{{ __('وسائل الدفع') }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('تظهر في التذييل تلقائيًا من طرق الدفع المفعّلة في متجرك، وتختفي حين تُوقف طريقة منها. لا تحتاج إلى ضبطها هنا.') }}</p>
            @php $livePay = $store->livePaymentLogos(); @endphp
            <div class="mt-3 flex flex-wrap gap-2" data-pay-status>
                @foreach ($S::PAY_LOGOS as $k => $label)
                    @php $on = in_array($k, $livePay, true); @endphp
                    <span @class(['flex items-center gap-2 rounded-xl border px-3 py-2 text-xs', 'border-slate-900 dark:border-white' => $on, 'border-dashed border-slate-200 opacity-50 dark:border-slate-700' => ! $on]) data-pay-state="{{ $k }}:{{ $on ? 'on' : 'off' }}">
                        @if ($k === 'cod'){{ __($label) }}@else @include('store.pay-icons', ['only' => [$k]])@endif
                        @unless ($on)<span class="text-slate-500">{{ __('غير مفعّلة') }}</span>@endunless
                    </span>
                @endforeach
            </div>
            <a href="{{ route('online-stores.payments', $store) }}" class="mt-3 inline-block text-xs font-semibold underline underline-offset-4">{{ __('إدارة طرق الدفع') }}</a>
        </section>

        <section class="card">
            <label class="label" for="ft-copy">{{ __('سطر الحقوق') }}</label>
            <input id="ft-copy" name="footer[copyright]" value="{{ old('footer.copyright', $f['copyright']) }}" class="input" maxlength="160" placeholder="© {{ now()->year }} {{ $store->title() }}. {{ __('جميع الحقوق محفوظة.') }}">
        </section>
    </div>
</div>

<template id="ftGroupTpl">
    <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-ft-group>
        <div class="flex flex-wrap items-center gap-2">
            <input data-g="title" class="input !w-auto min-w-0 flex-1 !py-1.5 text-sm" maxlength="60" placeholder="{{ __('عنوان المجموعة') }}" aria-label="{{ __('عنوان المجموعة') }}">
            <input data-g="title_en" class="input !w-auto min-w-0 flex-1 !py-1.5 text-sm" dir="ltr" maxlength="60" placeholder="Title (English)" aria-label="{{ __('العنوان بالإنجليزية') }}">
            <button type="button" class="text-xs text-rose-600 underline" data-ft-del-group>{{ __('حذف المجموعة') }}</button>
        </div>
        <ol class="@container mt-2 space-y-2" data-ft-links></ol>
        <button type="button" class="btn btn-ghost mt-2 !py-1 text-xs" data-ft-add-link>+ {{ __('رابط') }}</button>
    </div>
</template>
<template id="ftLinkTpl">
    <li class="grid gap-2 rounded-lg bg-slate-50 p-2 @md:grid-cols-[9rem_1fr_auto] dark:bg-slate-800/60" data-ft-link>
        <select data-l="kind" class="input !py-1.5 text-sm" aria-label="{{ __('نوع الرابط') }}"></select>
        <div class="min-w-0">
            <select data-l="target-select" class="input !py-1.5 text-sm" aria-label="{{ __('الصفحة') }}"></select>
            <input data-l="target-url" class="input !py-1.5 text-sm" dir="ltr" maxlength="300" placeholder="https://…" aria-label="{{ __('الرابط') }}">
        </div>
        <span class="flex items-center gap-1">
            <button type="button" class="btn btn-ghost !px-2 !py-1" data-ft-move="-1" aria-label="{{ __('أعلى') }}">↑</button>
            <button type="button" class="btn btn-ghost !px-2 !py-1" data-ft-move="1" aria-label="{{ __('أسفل') }}">↓</button>
            <button type="button" class="btn btn-ghost !px-2 !py-1 text-rose-600" data-ft-del-link aria-label="{{ __('حذف') }}">✕</button>
        </span>
        <input data-l="label" class="input !py-1.5 text-sm @md:col-start-2" maxlength="60" placeholder="{{ __('الاسم الظاهر (اختياري)') }}" aria-label="{{ __('الاسم الظاهر') }}">
        <input data-l="label_en" class="input !py-1.5 text-sm @md:col-start-2" dir="ltr" maxlength="60" placeholder="Label (English)" aria-label="{{ __('الاسم بالإنجليزية') }}">
    </li>
</template>
<script>
    (() => {
        const D = @json($linkData), MAXG = {{ $S::MAX_LINK_GROUPS }}, MAXL = {{ $S::MAX_GROUP_LINKS }};
        const box = document.getElementById('ftGroups'), addG = document.getElementById('ftAddGroup');
        const lists = {page: D.page, category: D.category, product: D.product};
        const fill = (row, target) => {
            const kind = row.querySelector('[data-l=kind]').value, sel = row.querySelector('[data-l=target-select]'), url = row.querySelector('[data-l=target-url]');
            sel.hidden = !lists[kind]; url.hidden = kind !== 'url';
            if (lists[kind]) {
                sel.replaceChildren(...(lists[kind].length ? lists[kind] : [{v: '', t: __('لا يوجد بعد')}]).map(o => new Option(o.t, o.v)));
                if (target !== undefined) sel.value = target;
            }
            if (kind === 'url' && target !== undefined) url.value = target;
        };
        const addLink = (ol, l = {kind: 'page'}) => {
            if (ol.children.length >= MAXL) return window.toast(__('الحد 10 روابط في المجموعة.'), 'warning');
            const row = document.getElementById('ftLinkTpl').content.firstElementChild.cloneNode(true);
            const kind = row.querySelector('[data-l=kind]');
            Object.entries(D.kinds).forEach(([v, t]) => kind.add(new Option(t, v)));
            kind.value = l.kind; kind.addEventListener('change', () => fill(row));
            row.querySelector('[data-l=label]').value = l.label || ''; row.querySelector('[data-l=label_en]').value = l.label_en || '';
            fill(row, l.target || ''); ol.append(row);
        };
        const addGroup = (g = {title: '', links: []}) => {
            const el = document.getElementById('ftGroupTpl').content.firstElementChild.cloneNode(true);
            el.querySelector('[data-g=title]').value = g.title || ''; el.querySelector('[data-g=title_en]').value = g.title_en || '';
            const ol = el.querySelector('[data-ft-links]');
            (g.links || []).forEach(l => addLink(ol, l));
            box.append(el); sync();
        };
        const sync = () => addG.hidden = box.children.length >= MAXG;
        box.addEventListener('click', e => {
            const t = e.target;
            if (t.closest('[data-ft-del-group]')) { t.closest('[data-ft-group]').remove(); sync(); }
            else if (t.closest('[data-ft-add-link]')) addLink(t.closest('[data-ft-group]').querySelector('[data-ft-links]'));
            else if (t.closest('[data-ft-del-link]')) t.closest('[data-ft-link]').remove();
            else if (t.closest('[data-ft-move]')) {
                const li = t.closest('[data-ft-link]'), up = +t.closest('[data-ft-move]').dataset.ftMove < 0;
                up ? li.previousElementSibling && li.parentNode.insertBefore(li, li.previousElementSibling) : li.nextElementSibling && li.parentNode.insertBefore(li.nextElementSibling, li);
            }
        });
        addG.onclick = () => addGroup({title: '', links: [{kind: 'page'}]});
        @json($groups).forEach(addGroup);
        document.getElementById('designForm').addEventListener('submit', () => {
            [...box.children].forEach((g, gi) => {
                g.querySelectorAll('[data-g]').forEach(el => el.name = `footer[groups][${gi}][${el.dataset.g}]`);
                [...g.querySelectorAll('[data-ft-link]')].forEach((li, i) => {
                    const p = `footer[groups][${gi}][links][${i}]`, kind = li.querySelector('[data-l=kind]').value;
                    li.querySelectorAll('[data-l]').forEach(el => el.removeAttribute('name'));
                    li.querySelector('[data-l=kind]').name = p + '[kind]';
                    li.querySelector('[data-l=label]').name = p + '[label]'; li.querySelector('[data-l=label_en]').name = p + '[label_en]';
                    if (lists[kind]) li.querySelector('[data-l=target-select]').name = p + '[target]';
                    if (kind === 'url') li.querySelector('[data-l=target-url]').name = p + '[target]';
                });
            });
            // لا مجموعات = يحفظها فارغة (بلا هذا الحقل يعدّها الخادم «لم تُحفظ بعد»)
            if (!box.children.length) { const h = document.createElement('input'); h.type = 'hidden'; h.name = 'footer[groups]'; h.value = ''; box.append(h); }
        });
    })();
</script>
