{{-- طلب التوثيق (TAS-2958): الوثيقة الأساسية حسب نوع الكيان وهوية المالك أو المفوض، ومراجعة المنصة. الشارات تظهر في المتجر بعد الاعتماد --}}
@php
    $lgEst = auth()->user()->establishment;
    $lgOwner = auth()->user()->isOwner();
    $lgFree = $lgEst->legal_type === 'freelance';
    $lgMissing = \App\Services\LegalVerification::missing($lgEst);
    $lgSent = $lgEst->legal_status !== 'none';
    $lgMask = fn (?string $v) => $v ? substr($v, 0, 2).str_repeat('•', max(strlen($v) - 4, 0)).substr($v, -2) : '—';
    $lgBadges = $lgEst->legalBadges();
    $lgNafath = \App\Services\Nafath::enabled();
    $lgNafathOk = \App\Services\Nafath::verifiedFor($lgEst, $lgEst->legal_id_number);
    $lgChecklist = [
        'number' => $lgFree ? __('رقم وثيقة العمل الحر') : __('الرقم الموحد للمنشأة (10 أرقام)'),
        'document' => $lgFree ? __('ملف وثيقة العمل الحر') : __('ملف السجل التجاري'),
        'id_number' => __('رقم هوية المالك أو المفوض'),
        'id_name' => __('الاسم كما في الهوية'),
    ];
@endphp
<section id="legal" class="card mb-6 min-w-0 scroll-mt-20" data-legal-request data-status="{{ $lgEst->legal_status }}">
    <div class="flex flex-wrap items-start gap-3">
        <svg class="mt-0.5 size-6 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8.5-7 10-4-1.5-7-5.5-7-10V6z"/><path d="M9 12l2 2 4-4"/></svg>
        <div class="min-w-0 flex-1 basis-64">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="font-bold">{{ __('توثيق المنشأة') }}</h2>
                <span class="badge {{ $lgEst->legalStateBadge() }}" data-legal-badge>{{ $lgEst->legalStateLabel() }}</span>
            </div>
            <p class="mt-0.5 text-sm text-slate-500">{{ __('ترسل الوثيقة الأساسية وهوية المالك أو المفوض، وتراجعها المنصة، ثم تظهر شارات التوثيق في تذييل متجرك الإلكتروني.') }}</p>
        </div>
        @if ($lgOwner)
            <button type="button" class="btn {{ $lgSent ? 'btn-ghost' : 'btn-primary' }} shrink-0 max-sm:w-full" data-legal-open
                onclick='openForm("dlg-legal", {{ json_encode([
                    'legal_type' => $lgEst->legal_type ?: 'company', 'cr_number' => $lgEst->cr_number, 'freelance_number' => $lgEst->freelance_number, 'sbc_url' => $lgEst->sbc_url,
                    'id_number' => $lgEst->legal_id_number, 'id_name' => $lgEst->legal_id_name, 'id_role' => $lgEst->legal_id_role ?: 'owner', 'activity' => $lgEst->legal_activity,
                ], JSON_HEX_APOS | JSON_UNESCAPED_UNICODE) }}, "{{ route('legal-request.update') }}")'>{{ $lgSent ? __('تحديث طلب التوثيق') : __('طلب التوثيق') }}</button>
        @endif
    </div>

    @if ($lgSent)
        <dl class="mt-4 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div><dt class="text-xs text-slate-500">{{ __('نوع الكيان') }}</dt><dd>{{ __(\App\Models\Establishment::LEGAL_TYPES[$lgEst->legal_type] ?? '—') }}</dd></div>
            <div class="min-w-0"><dt class="text-xs text-slate-500">{{ $lgFree ? __('وثيقة العمل الحر') : __('الرقم الموحد') }}</dt>
                <dd><bdi dir="ltr" class="font-mono">{{ ($lgFree ? $lgEst->freelance_number : $lgEst->cr_number) ?: '—' }}</bdi>
                    @if ($lgEst->legal_doc_path) · <a data-preview class="underline" href="{{ route('legal-request.document') }}" target="_blank" rel="noopener" data-legal-doc>{{ __('عرض الملف') }}</a>@endif</dd></div>
            <div><dt class="text-xs text-slate-500">{{ \App\Support\SaudiId::kind($lgEst->legal_id_number) ?? __('الهوية') }} · {{ __(\App\Services\LegalVerification::ID_ROLES[$lgEst->legal_id_role] ?? 'المالك') }}</dt><dd><bdi dir="ltr" class="font-mono">{{ $lgMask($lgEst->legal_id_number) }}</bdi>@if ($lgNafathOk) <span class="badge badge-good" data-legal-nafath>✓ {{ __('متحقق عبر نفاذ') }}</span>@endif</dd></div>
            <div class="min-w-0"><dt class="text-xs text-slate-500">{{ __('الاسم كما في الهوية') }}</dt><dd class="break-words">{{ $lgEst->legal_id_name ?: '—' }}</dd></div>
        </dl>
        @if ($lgEst->legal_status === 'pending')
            <p class="mt-3 rounded-lg bg-amber-50 p-2.5 text-sm text-amber-800 dark:bg-amber-500/10 dark:text-amber-200">{!! str_replace('@@D@@', '<bdi dir="ltr">'.e($lgEst->legal_submitted_at?->timezone(config('app.display_timezone', 'Asia/Riyadh'))->format('Y-m-d H:i') ?? '').'</bdi>', e(__('أُرسل الطلب :date، وتراجعه المنصة عادة خلال يومي عمل. ستصلك النتيجة بالبريد وفي الإشعارات.', ['date' => '@@D@@']))) !!}</p>
        @elseif ($lgEst->legal_status === 'rejected')
            <p class="mt-3 rounded-lg bg-rose-50 p-2.5 text-sm text-rose-800 dark:bg-rose-500/10 dark:text-rose-200" data-legal-reason>{{ __('لم تعتمد المنصة الطلب. السبب: :reason.', ['reason' => rtrim($lgEst->legal_note, '.')]) }} {{ __('صحّح الطلب ثم أرسله من جديد.') }}</p>
        @elseif ($lgEst->legal_status === 'approved' && $lgBadges)
            <p class="mt-3 flex flex-wrap items-center gap-2 text-sm"><span class="text-slate-500">{{ __('الشارات المعتمدة:') }}</span>
                @foreach ($lgBadges as $b)<span class="badge bg-slate-900 text-white dark:bg-white dark:text-slate-900">{{ $b['label'] }}</span>@endforeach</p>
        @endif
    @endif

    @if ($lgEst->legal_status === 'none' || ($lgEst->legal_status === 'rejected' && $lgMissing))
        <div class="mt-3 rounded-lg bg-slate-100 p-3 text-sm dark:bg-slate-800" data-legal-missing>
            <p class="font-semibold">{{ $lgMissing ? __('ما يلزم لإرسال الطلب') : __('الطلب مكتمل، فأرسله للمراجعة') }}</p>
            <ul class="mt-1.5 grid gap-1 sm:grid-cols-2">
                @foreach ($lgChecklist as $k => $label)
                    <li class="flex items-center gap-2" @isset($lgMissing[$k]) data-missing="{{ $k }}" @endisset>
                        @isset($lgMissing[$k])<span class="grid size-4 shrink-0 place-items-center rounded-full border border-slate-400" aria-hidden="true"></span>
                        @else<span class="grid size-4 shrink-0 place-items-center rounded-full bg-slate-900 text-[10px] text-white dark:bg-white dark:text-slate-900" aria-hidden="true">✓</span>@endisset
                        <span @class(['text-slate-500' => isset($lgMissing[$k])])>{{ $label }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</section>

@if ($lgOwner)
    @once
        @php($lgDoc = fn ($t) => $lgEst->legal_doc_path && $lgEst->legal_doc_type === $t)
        <x-form-dialog id="dlg-legal" :label="__('طلب التوثيق')" :title="__('طلب التوثيق')" :action="route('legal-request.update')" multipart wide :steps="true" :submit="__('إرسال الطلب')"
            :hint="__('تراجعه المنصة، وأي تغيير لاحق في الأرقام أو الملف أو الهوية يعيده إلى المراجعة.')">
            <div class="fd-sec">{{ __('نوع الكيان') }}</div>
            <div class="sm:col-span-2 grid gap-2 sm:grid-cols-2" data-legal-type>
                <label class="fd-check"><input type="radio" name="legal_type" value="company" required><span><span class="block font-medium">{{ __('مؤسسة أو شركة') }}</span><span class="text-xs text-slate-500">{{ __('لها سجل تجاري من وزارة التجارة.') }}</span></span></label>
                <label class="fd-check"><input type="radio" name="legal_type" value="freelance" required><span><span class="block font-medium">{{ __('عمل حر') }}</span><span class="text-xs text-slate-500">{{ __('فرد بوثيقة العمل الحر من منصة العمل الحر.') }}</span></span></label>
            </div>
            <p class="sm:col-span-2 text-xs text-slate-500">{{ __('اختر ما يطابق وثيقتك الرسمية، فالوثيقة المطلوبة في الخطوة التالية تتبع نوع الكيان.') }}</p>

            <div class="fd-sec" data-when="legal_type=company">{{ __('السجل التجاري') }}</div>
            <div class="sm:col-span-2">
                <label class="label" for="lg-cr">{{ __('الرقم الموحد للمنشأة') }}</label>
                <input id="lg-cr" name="cr_number" class="input font-mono" dir="ltr" required inputmode="numeric" maxlength="10" pattern="[0-9٠-٩]{10}" placeholder="7012345678" autocomplete="off">
                <p class="mt-1 text-xs text-slate-500">{{ __('عشرة أرقام تبدأ عادةً بـ7، كما في شهادة السجل التجاري.') }}</p>
            </div>
            <div class="sm:col-span-2">
                <label class="label" for="lg-cr-file">{{ __('ملف السجل التجاري') }}</label>
                <input id="lg-cr-file" type="file" name="document" class="input" accept=".pdf,.jpg,.jpeg,.png,.webp" @unless ($lgDoc('company')) required @endunless>
                <p class="mt-1 text-xs text-slate-500">{{ $lgDoc('company') ? __('اتركه فارغًا لإبقاء الملف الحالي (:name). PDF أو صورة حتى 5 ميجابايت.', ['name' => $lgEst->legal_doc_name]) : __('شهادة السجل التجاري سارية المفعول من منصة وزارة التجارة. PDF أو صورة حتى 5 ميجابايت.') }}</p>
            </div>

            <div class="fd-sec" data-when="legal_type=freelance">{{ __('وثيقة العمل الحر') }}</div>
            <div class="sm:col-span-2">
                <label class="label" for="lg-fl">{{ __('رقم وثيقة العمل الحر') }}</label>
                <input id="lg-fl" name="freelance_number" class="input font-mono" dir="ltr" required maxlength="20" pattern="\s*([Ff][Ll])?[\s\-]*[0-9]{6,12}\s*" placeholder="FL-891075461" autocomplete="off">
            </div>
            <div class="sm:col-span-2">
                <label class="label" for="lg-fl-file">{{ __('ملف وثيقة العمل الحر') }}</label>
                <input id="lg-fl-file" type="file" name="document" class="input" accept=".pdf,.jpg,.jpeg,.png,.webp" @unless ($lgDoc('freelance')) required @endunless>
                <p class="mt-1 text-xs text-slate-500">{{ $lgDoc('freelance') ? __('اتركه فارغًا لإبقاء الملف الحالي (:name). PDF أو صورة حتى 5 ميجابايت.', ['name' => $lgEst->legal_doc_name]) : __('الوثيقة سارية المفعول من منصة العمل الحر. PDF أو صورة حتى 5 ميجابايت.') }}</p>
            </div>

            <div class="fd-sec">{{ __('الهوية') }}</div>
            <div class="sm:col-span-2"><span class="label">{{ __('صاحب الهوية') }}</span>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach (\App\Services\LegalVerification::ID_ROLES as $k => $label)
                        <label class="fd-check"><input type="radio" name="id_role" value="{{ $k }}" required><span class="font-medium">{{ __($label) }}</span></label>
                    @endforeach
                </div>
            </div>
            <div>
                <label class="label" for="lg-id">{{ __('رقم الهوية الوطنية أو الإقامة') }}</label>
                <input id="lg-id" name="id_number" class="input font-mono" dir="ltr" required inputmode="numeric" maxlength="10" pattern="[12١٢][0-9٠-٩]{9}" placeholder="1XXXXXXXXX" autocomplete="off" data-id-input>
                <p class="mt-1 text-xs text-slate-500" data-id-hint aria-live="polite">{{ __('عشرة أرقام: الهوية الوطنية تبدأ بـ 1، والإقامة بـ 2.') }}</p>
            </div>
            @if ($lgNafath)
                <div>
                    <label class="label" for="lg-id-name">{{ __('الاسم الرسمي من نفاذ') }}</label>
                    <input id="lg-id-name" name="id_name" class="input bg-slate-50 dark:bg-slate-800/60" readonly tabindex="-1" maxlength="150" placeholder="{{ __('يظهر بعد التحقق عبر نفاذ') }}" data-nafath-name>
                    <p class="mt-1 text-xs text-slate-500">{{ __('يُؤخذ الاسم من نفاذ كما هو في الأحوال المدنية، ولا يُكتب يدويًا.') }}</p>
                </div>
                {{-- نفاذ (TAS-2961): يكتب التاجر رقم الهوية فيصل طلب إلى تطبيق نفاذ، ولا تكتمل الخطوة إلا بعد نجاحه --}}
                <div class="sm:col-span-2 rounded-xl border border-slate-200 p-3 dark:border-slate-800" data-nafath data-state="{{ $lgNafathOk ? 'done' : 'idle' }}"
                    data-start="{{ route('legal-request.nafath') }}" data-status="{{ route('legal-request.nafath') }}" data-verified-id="{{ $lgEst->legal_nafath_at ? $lgEst->legal_nafath_id : '' }}" data-verified-name="{{ $lgEst->legal_nafath_at ? $lgEst->legal_nafath_name : '' }}">
                    <div class="flex flex-wrap items-center gap-3">
                        <svg class="size-8 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M12 3l8 4v5c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V7z"/><path d="M9.5 11.5a2.5 2.5 0 1 1 5 0v1.5h-5z"/></svg>
                        <div class="min-w-0 flex-1 basis-56">
                            <p class="font-bold">{{ __('التحقق عبر نفاذ') }}</p>
                            <p class="text-sm text-slate-600 dark:text-slate-400" data-nafath-text aria-live="polite">{{ $lgNafathOk ? __('تحقق نفاذ من الهوية، وثُبّت الاسم الرسمي في الطلب.') : __('يصل طلب إلى تطبيق نفاذ على جوال صاحب الهوية، فيختار فيه الرقم الذي يظهر هنا.') }}</p>
                        </div>
                        <span class="hidden min-w-16 rounded-xl border-2 border-current px-3 py-1 text-center font-mono text-3xl font-bold tabular-nums" dir="ltr" data-nafath-random aria-label="{{ __('الرقم في تطبيق نفاذ') }}"></span>
                        <span class="hidden text-xs tabular-nums text-slate-500" dir="ltr" data-nafath-timer></span>
                        <span class="badge badge-good hidden" data-nafath-ok>✓ {{ __('متحقق عبر نفاذ') }}</span>
                        <button type="button" class="btn btn-primary max-sm:w-full" data-nafath-start>{{ __('أرسل طلب نفاذ') }}</button>
                    </div>
                </div>
            @else
                <div>
                    <label class="label" for="lg-id-name">{{ __('الاسم كما في الهوية') }}</label>
                    <input id="lg-id-name" name="id_name" class="input" required minlength="3" maxlength="150" autocomplete="name">
                    <p class="mt-1 text-xs text-slate-500">{{ __('الاسم الكامل كما هو مكتوب في الهوية، وتطابقه المنصة مع الوثيقة.') }}</p>
                </div>
            @endif

            <div class="fd-sec">{{ __('المراجعة والإرسال') }}</div>
            <dl class="sm:col-span-2 grid gap-x-6 gap-y-2 rounded-lg border border-slate-200 p-3 text-sm sm:grid-cols-2 dark:border-slate-800" data-legal-summary></dl>
            <div class="sm:col-span-2">
                <label class="label" for="lg-sbc">{{ __('رابط التوثيق في المركز السعودي للأعمال (اختياري)') }}</label>
                <input id="lg-sbc" name="sbc_url" class="input" dir="ltr" maxlength="300" inputmode="url" placeholder="https://eauthenticate.saudibusiness.gov.sa/…">
                <p class="mt-1 text-xs text-slate-500">{{ __('انسخ رابط شهادة التوثيق من منصة الأعمال. يُقبل الرابط من موقعها الرسمي فقط، ويظهر في المتجر شارة «موثّق لدى منصة الأعمال» تفتحه.') }}</p>
            </div>
            {{-- نشاط السجل (TAS-2972): تقترح منه المنصة فئات النشاط المسموحة للمنشأة --}}
            <div class="sm:col-span-2">
                <label class="label" for="lg-activity">{{ __('نشاط السجل التجاري (اختياري)') }}</label>
                <input id="lg-activity" name="activity" class="input" maxlength="200" placeholder="{{ __('مثل: 472111 البيع بالتجزئة للمواد الغذائية') }}">
                <p class="mt-1 text-xs text-slate-500">{{ __('رمز النشاط أو وصفه كما في السجل أو الوثيقة. تحدد المنصة منه فئات النشاط المسموحة لمنشأتك.') }}</p>
            </div>
            <label class="fd-check sm:col-span-2"><input type="checkbox" name="confirm" value="1" required><span class="text-sm">{{ __('أقرّ بأن البيانات صحيحة، وأن الوثيقة سارية وتخص هذه المنشأة، وأن صاحب الهوية مالكها أو مفوض عنها.') }}</span></label>
        </x-form-dialog>
        <script>
            (() => {
                const dlg = document.getElementById('dlg-legal'), form = dlg.querySelector('form');
                const input = form.querySelector('[data-id-input]'), hint = form.querySelector('[data-id-hint]'), base = hint.textContent;
                const digits = (v) => v.replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/\D/g, '');
                // خانة الفحص (لون): المواضع الفردية تُضاعف ويُجمع رقماها، والمجموع يقبل القسمة على 10
                const valid = (v) => /^[12]\d{9}$/.test(v) && [...v].reduce((s, d, i) => { let n = +d; if (i % 2 === 0) { n *= 2; if (n > 9) n -= 9; } return s + n; }, 0) % 10 === 0;
                const check = () => {
                    const v = digits(input.value);
                    if (v.length < 10) { input.setCustomValidity(''); hint.textContent = base; return; }
                    const ok = valid(v);
                    input.setCustomValidity(ok ? '' : __('رقم الهوية غير صحيح: هوية وطنية تبدأ بـ 1 أو إقامة تبدأ بـ 2، بعشرة أرقام، وتحقّق من الأرقام.'));
                    hint.textContent = ok ? (v[0] === '1' ? __('هوية وطنية صحيحة') : __('إقامة صحيحة')) : __('رقم الهوية غير صحيح: هوية وطنية تبدأ بـ 1 أو إقامة تبدأ بـ 2، بعشرة أرقام، وتحقّق من الأرقام.');
                };
                input.addEventListener('input', check);
                // نفاذ (TAS-2961): بدء الطلب وعرض الرقم ومتابعة الحالة، والخطوة لا تكتمل إلا لرقم تحقق منه نفاذ
                const nf = form.querySelector('[data-nafath]');
                if (nf) {
                    const q = (s) => nf.querySelector(s), nameIn = form.querySelector('[data-nafath-name]'), btn = q('[data-nafath-start]');
                    let verified = nf.dataset.verifiedId, vname = nf.dataset.verifiedName, poll = null, tick = null;
                    const set = (state, text, extra = {}) => {
                        nf.dataset.state = state;
                        if (text) q('[data-nafath-text]').textContent = text;
                        q('[data-nafath-random]').classList.toggle('hidden', state !== 'waiting');
                        q('[data-nafath-timer]').classList.toggle('hidden', state !== 'waiting');
                        q('[data-nafath-ok]').classList.toggle('hidden', state !== 'done');
                        btn.classList.toggle('hidden', state === 'waiting' || state === 'done');
                        btn.textContent = state === 'error' ? __('أعد المحاولة') : __('أرسل طلب نفاذ');
                        if (extra.random) q('[data-nafath-random]').textContent = extra.random;
                    };
                    const stop = () => { clearInterval(poll); clearInterval(tick); poll = tick = null; };
                    const sync = () => {
                        const v = digits(input.value), ok = v.length === 10 && v === verified;
                        nameIn.value = ok ? vname : '';
                        if (ok) { stop(); set('done', __('تحقق نفاذ من الهوية، وثُبّت الاسم الرسمي في الطلب.')); } else if (nf.dataset.state === 'done') set('idle', __('يصل طلب إلى تطبيق نفاذ على جوال صاحب الهوية، فيختار فيه الرقم الذي يظهر هنا.'));
                        if (!input.validationMessage || input.validationMessage === __('تحقق من الهوية عبر نفاذ قبل إرسال الطلب.')) input.setCustomValidity(v.length === 10 && !ok ? __('تحقق من الهوية عبر نفاذ قبل إرسال الطلب.') : '');
                    };
                    const apply = (r) => {
                        if (r.status === 'completed') { verified = r.national_id; vname = r.name || ''; stop(); sync(); window.toast?.(r.message, 'success'); return; }
                        if (r.status !== 'pending') { stop(); set('error', r.message); return; }
                        set('waiting', r.message, { random: r.random });
                    };
                    const json = async (res) => { const r = await res.json().catch(() => ({})); if (!res.ok) throw new Error(r.errors ? Object.values(r.errors)[0][0] : (r.message || __('تعذّر الاتصال بنفاذ الآن. حاول بعد دقائق.'))); return r; };
                    btn.addEventListener('click', async () => {
                        check();
                        if (input.validationMessage && input.validationMessage !== __('تحقق من الهوية عبر نفاذ قبل إرسال الطلب.')) { input.reportValidity(); return; }
                        btn.disabled = true;
                        try {
                            const r = await json(await fetch(nf.dataset.start, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': form.querySelector('input[name=_token]').value }, body: JSON.stringify({ id_number: digits(input.value) }) }));
                            apply(r);
                            if (r.status !== 'pending') return;
                            let left = r.seconds; stop();
                            const show = () => { q('[data-nafath-timer]').textContent = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`; };
                            show(); tick = setInterval(() => { left = Math.max(0, left - 1); show(); }, 1000);
                            poll = setInterval(async () => { try { apply(await json(await fetch(`${nf.dataset.status}/${r.id}`, { headers: { Accept: 'application/json' } }))); } catch (e) { stop(); set('error', e.message); } }, 3000);
                        } catch (e) { set('error', e.message); } finally { btn.disabled = false; }
                    });
                    input.addEventListener('input', sync);
                    dlg.addEventListener('fd-step', sync);
                    sync();
                }
                // ملخص الطلب في خطوة المراجعة
                const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
                dlg.addEventListener('fd-step', () => {
                    check();
                    const f = form.elements, free = f.legal_type.value === 'freelance';
                    const file = [...form.querySelectorAll('input[name=document]')].find((el) => !el.disabled);
                    const rows = [
                        [__('نوع الكيان'), free ? __('عمل حر') : __('مؤسسة أو شركة')],
                        [free ? __('رقم وثيقة العمل الحر') : __('الرقم الموحد للمنشأة'), free ? f.freelance_number.value : f.cr_number.value, true],
                        [__('الملف'), file?.files[0]?.name || (file?.required ? '—' : __('الملف الحالي'))],
                        [__('صاحب الهوية'), [...f.id_role].find((r) => r.checked)?.closest('label').textContent.trim() || '—'],
                        [__('رقم الهوية'), digits(f.id_number.value), true],
                        [__('الاسم كما في الهوية'), f.id_name.value],
                    ];
                    form.querySelector('[data-legal-summary]').innerHTML = rows.map(([k, v, ltr]) => `<div class="min-w-0"><dt class="text-xs text-slate-500">${esc(k)}</dt><dd class="break-words ${ltr ? 'font-mono' : ''}">${ltr ? `<bdi dir="ltr">${esc(v || '—')}</bdi>` : esc(v || '—')}</dd></div>`).join('');
                });
            })();
        </script>
    @endonce
@endif
