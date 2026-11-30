@php
    use App\Models\MailAccount;
    use App\Mailbox\Documents;
    $providers = collect(MailAccount::PROVIDERS)->map(fn ($p) => ['smtp' => $p['smtp'], 'imap' => $p['imap'], 'hint' => __($p['hint'])]);
    $hasDefault = $accounts->contains(fn ($a) => ! $a->branch_id);
    $edit = fn ($a) => ['provider' => $a->provider, 'branch_id' => (string) $a->branch_id, 'from_name' => $a->from_name, 'from_address' => $a->from_address, 'reply_to' => $a->reply_to,
        'smtp_host' => $a->smtp_host, 'smtp_port' => $a->smtp_port, 'smtp_encryption' => $a->smtp_encryption, 'username' => $a->username,
        'imap_enabled' => $a->imap_enabled ? '1' : '0', 'imap_host' => $a->imap_host, 'imap_port' => $a->imap_port, 'imap_encryption' => $a->imap_encryption, 'imap_scope' => $a->imap_scope,
        'signature' => $a->signature, 'is_active' => $a->is_active ? '1' : '0'];
@endphp
<x-layouts.app :title="__('البريد الإلكتروني')">
    <x-slot:subtitle>{{ __('اربط بريد المنشأة (وبريدًا خاصًا لأي فرع) لترسل منه الفواتير وعروض الأسعار وأوامر الشراء وكشوف الحساب بمرفق PDF، وتصلك ردود العملاء والموردين في صندوق البريد مربوطة بالمستند.') }}</x-slot:subtitle>
    <x-slot:actions>
        <a href="{{ route('mail.index') }}" class="btn btn-ghost">{{ __('صندوق البريد') }}</a>
        <button type="button" class="btn btn-primary" onclick="openMail()">+ {{ __('ربط بريد') }}</button>
    </x-slot:actions>

    <div class="card min-w-0 !pt-2" data-tabs="mail">
        <div class="tabs mb-4" role="tablist" aria-label="{{ __('البريد الإلكتروني') }}">
            <button type="button" role="tab" class="tab" data-tab="accounts">{{ __('الحسابات') }} <span class="tab-count">{{ $accounts->count() }}</span></button>
            <button type="button" role="tab" class="tab" data-tab="templates">{{ __('قوالب الرسائل والإرسال التلقائي') }}</button>
        </div>

        <section data-panel="accounts" role="tabpanel" hidden>
            @if ($accounts->isEmpty())
                <div class="rounded-xl border border-dashed border-slate-300 p-8 text-center dark:border-slate-700">
                    <div class="font-bold">{{ __('لم يُربط بريد بعد') }}</div>
                    <p class="mx-auto mt-1 max-w-xl text-sm text-slate-500">{{ __('يعمل مع حسابات Google (Gmail أو Workspace)، وحسابات Microsoft 365 أو Outlook، وأي مزود يدعم الإرسال والاستقبال (SMTP/IMAP). اختر المزود فتُملأ بيانات الخادم تلقائيًا، ثم اكتب البريد وكلمة مرور التطبيق.') }}</p>
                    <button type="button" class="btn btn-primary mt-4" onclick="openMail()">+ {{ __('ربط بريد') }}</button>
                </div>
            @else
                <div class="grid gap-3 lg:grid-cols-2">
                    @foreach ($accounts as $a)
                        <div @class(['rounded-xl border border-slate-200 p-4 dark:border-slate-800', 'opacity-60' => ! $a->is_active])>
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="text-xs text-slate-500">{{ $a->branch ? __('بريد فرع :name', ['name' => $a->branch->name]) : __('بريد المنشأة الافتراضي') }}</div>
                                    <div class="mt-0.5 truncate font-bold">{{ $a->from_name }}</div>
                                    <div class="truncate text-sm text-slate-600 dark:text-slate-300" dir="ltr">{{ $a->from_address }}</div>
                                </div>
                                @if (! $a->is_active)
                                    <span class="badge shrink-0">{{ __('موقوف') }}</span>
                                @elseif ($a->status === 'ok')
                                    <span class="badge shrink-0 border-emerald-300 text-emerald-700 dark:border-emerald-800 dark:text-emerald-400">{{ __('متصل') }}</span>
                                @elseif ($a->status === 'error')
                                    <span class="badge shrink-0 border-rose-300 text-rose-700 dark:border-rose-800 dark:text-rose-400">{{ __('خطأ في الاتصال') }}</span>
                                @else
                                    <span class="badge shrink-0">{{ __('لم يُفحص') }}</span>
                                @endif
                            </div>
                            <dl class="mt-3 grid gap-1 text-sm">
                                <div class="flex gap-2"><dt class="w-24 shrink-0 text-slate-500">{{ __('الإرسال') }}</dt><dd class="min-w-0 truncate" dir="ltr">{{ $a->smtp_host }}:{{ $a->smtp_port }} · {{ MailAccount::ENCRYPTIONS[$a->smtp_encryption] ?? '' }}</dd></div>
                                <div class="flex gap-2"><dt class="w-24 shrink-0 text-slate-500">{{ __('الاستقبال') }}</dt><dd class="min-w-0">
                                    @if ($a->imap_enabled)
                                        <span dir="ltr">{{ $a->imap_host }}:{{ $a->imap_port }}</span>
                                        <span class="text-slate-500">· {{ $a->synced_at ? __('آخر جلب :time', ['time' => $a->synced_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i')]) : __('لم يُجلب بعد') }}</span>
                                    @else
                                        <span class="text-slate-500">{{ __('غير مفعّل (إرسال فقط)') }}</span>
                                    @endif
                                </dd></div>
                            </dl>
                            @if ($a->status === 'error' && $a->last_error)
                                <p class="mt-2 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700 dark:border-rose-900 dark:bg-rose-950 dark:text-rose-300">{{ $a->last_error }}</p>
                            @endif
                            <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                                <form method="POST" action="{{ route('mail-accounts.check', $a) }}">@csrf<button class="btn btn-ghost !px-3 !py-1 text-xs">{{ __('فحص الاتصال') }}</button></form>
                                <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" onclick='openTest("{{ route('mail-accounts.test', $a) }}")'>{{ __('رسالة تجربة') }}</button>
                                @if ($a->imap_enabled)<form method="POST" action="{{ route('mail-accounts.sync', $a) }}">@csrf<button class="btn btn-ghost !px-3 !py-1 text-xs">{{ __('جلب الوارد الآن') }}</button></form>@endif
                                <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" onclick='openMail(@json($edit($a)), "{{ route('mail-accounts.update', $a) }}")'>{{ __('تعديل') }}</button>
                                <form method="POST" action="{{ route('mail-accounts.destroy', $a) }}" class="ms-auto" onsubmit="return confirm(@js(__('إزالة البريد :address؟ تبقى الرسائل السابقة في السجل.', ['address' => $a->from_address])))">@csrf @method('DELETE')<button class="text-xs text-rose-600 underline-offset-4 hover:underline">{{ __('إزالة') }}</button></form>
                            </div>
                        </div>
                    @endforeach
                </div>
                <p class="mt-3 text-xs text-slate-500">{{ __('مستندات كل فرع تُرسل من بريده إن رُبط له بريد، وإلا من بريد المنشأة الافتراضي.') }}</p>
            @endif

            <div class="mt-5 rounded-xl border border-slate-200 p-4 text-sm dark:border-slate-800">
                <div class="font-semibold">{{ __('الربط المباشر بحساب Google أو Microsoft') }}</div>
                <p class="mt-1 text-slate-500">{{ __('الربط هنا بكلمة مرور التطبيق عبر الإرسال والاستقبال المعتادين (SMTP/IMAP)، ويعمل مع حسابات Gmail، وحسابات Microsoft 365. أما الدخول المباشر بزر «المتابعة مع Google» أو «المتابعة مع Microsoft» دون كلمة مرور فيتطلب تسجيل تطبيق النظام لدى الشركتين، وسيُضاف بعد ذلك.') }}</p>
            </div>
        </section>

        <section data-panel="templates" role="tabpanel" hidden>
            <form method="POST" action="{{ route('mail-accounts.templates') }}" class="space-y-5">
                @csrf @method('PUT')
                <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                    <div class="font-semibold">{{ __('الإرسال التلقائي') }}</div>
                    <div class="mt-2 space-y-2">
                        @foreach (\App\Http\Controllers\MailAccountController::AUTO as $k => $label)
                            <label class="flex cursor-pointer items-start gap-2 text-sm"><input type="hidden" name="auto[{{ $k }}]" value="0"><input type="checkbox" name="auto[{{ $k }}]" value="1" class="mt-0.5 rounded" @checked($auto[$k] ?? false)><span>{{ __($label) }}</span></label>
                        @endforeach
                    </div>
                    <p class="mt-2 text-xs text-slate-500">{{ __('يُرسل المستند مرة واحدة فقط، وللطرف الذي له بريد في ملفه، وتظهر الرسالة في صندوق البريد بعلامة «تلقائي».') }}</p>
                </div>

                <div class="grid gap-4 lg:grid-cols-[1fr_15rem]">
                    <div class="space-y-4">
                        @foreach ($templates as $k => $t)
                            <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                                <div class="font-semibold">{{ __($t['label']) }}</div>
                                <div class="mt-2"><label class="label" for="t-{{ $k }}-s">{{ __('العنوان') }}</label><input id="t-{{ $k }}-s" name="templates[{{ $k }}][subject]" class="input" required maxlength="200" value="{{ old("templates.{$k}.subject", $t['subject']) }}"></div>
                                <div class="mt-2"><label class="label" for="t-{{ $k }}-b">{{ __('نص الرسالة') }}</label><textarea id="t-{{ $k }}-b" name="templates[{{ $k }}][body]" class="input min-h-40" required maxlength="5000">{{ old("templates.{$k}.body", $t['body']) }}</textarea></div>
                            </div>
                        @endforeach
                    </div>
                    <aside class="h-fit rounded-xl border border-slate-200 p-4 text-sm lg:sticky lg:top-4 dark:border-slate-800">
                        <div class="font-semibold">{{ __('المتغيرات') }}</div>
                        <p class="mt-1 text-xs text-slate-500">{{ __('تُستبدل عند الإرسال ببيانات المستند.') }}</p>
                        <ul class="mt-2 space-y-1">@foreach (Documents::PLACEHOLDERS as $ph => $l)<li class="flex justify-between gap-2"><code class="text-xs" dir="ltr">{{ $ph }}</code><span class="text-xs text-slate-500">{{ __($l) }}</span></li>@endforeach</ul>
                    </aside>
                </div>
                <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
            </form>
        </section>
    </div>

    <x-form-dialog id="dlg-mail" :label="__('بريد')" :action="route('mail-accounts.store')" :wide="true" :tabs="true">
        <div class="fd-sec">{{ __('الحساب') }}</div>
        <div><label class="label" for="m-provider">{{ __('المزود') }}</label>
            <select id="m-provider" name="provider" class="input" required onchange="mailPreset(this)">@foreach (MailAccount::PROVIDERS as $k => $p)<option value="{{ $k }}">{{ __($p['label']) }}</option>@endforeach</select></div>
        <div><label class="label" for="m-branch">{{ __('يُستخدم لـ') }}</label>
            <select id="m-branch" name="branch_id" class="input"><option value="">{{ __('المنشأة (الافتراضي لكل الفروع)') }}</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ __('فرع :name', ['name' => $b->name]) }}</option>@endforeach</select></div>
        <p class="sm:col-span-2 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600 dark:bg-slate-800/60 dark:text-slate-300" data-mail-hint></p>
        <div><label class="label" for="m-name">{{ __('اسم المرسل') }}</label><input id="m-name" name="from_name" class="input" required maxlength="120" value="{{ auth()->user()->establishment->brand_name ?: auth()->user()->establishment->name }}"></div>
        <div><label class="label" for="m-from">{{ __('عنوان البريد') }}</label><input id="m-from" name="from_address" type="email" class="input" dir="ltr" required maxlength="190" placeholder="sales@example.com" oninput="const u = this.form.elements.username; if (!u.dataset.touched) u.value = this.value"></div>
        <div><label class="label" for="m-user">{{ __('اسم المستخدم') }}</label><input id="m-user" name="username" class="input" dir="ltr" required maxlength="190" autocomplete="off" oninput="this.dataset.touched = 1"></div>
        <div><label class="label" for="m-secret">{{ __('كلمة المرور') }}</label><input id="m-secret" name="secret" type="password" class="input" dir="ltr" required maxlength="500" autocomplete="new-password"><p class="mt-1 hidden text-xs text-slate-500" data-edit-only>{{ __('اتركها فارغة لتبقى كلمة المرور المحفوظة.') }}</p></div>
        <div><label class="label" for="m-reply">{{ __('الرد إلى (اختياري)') }}</label><input id="m-reply" name="reply_to" type="email" class="input" dir="ltr" maxlength="190"></div>
        <div data-edit-only class="hidden"><label class="label" for="m-active">{{ __('الحالة') }}</label><select id="m-active" name="is_active" class="input"><option value="1">{{ __('مفعّل') }}</option><option value="0">{{ __('موقوف') }}</option></select></div>
        <div class="sm:col-span-2"><label class="label" for="m-sig">{{ __('التوقيع (اختياري)') }}</label><textarea id="m-sig" name="signature" class="input min-h-20" maxlength="1000" placeholder="{{ __('الاسم، المسمى، الجوال…') }}"></textarea></div>

        <div class="fd-sec">{{ __('خادم الإرسال (SMTP)') }}</div>
        <div class="sm:col-span-2"><label class="label" for="m-shost">{{ __('خادم الإرسال') }}</label><input id="m-shost" name="smtp_host" class="input" dir="ltr" required maxlength="190" placeholder="smtp.example.com"></div>
        <div><label class="label" for="m-sport">{{ __('منفذ الإرسال') }}</label><input id="m-sport" name="smtp_port" type="number" min="1" max="65535" class="input" dir="ltr" required value="587"></div>
        <div><label class="label" for="m-senc">{{ __('التشفير') }}</label><select id="m-senc" name="smtp_encryption" class="input" required>@foreach (MailAccount::ENCRYPTIONS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>

        <div class="fd-sec">{{ __('الاستقبال (IMAP)') }}</div>
        <label class="sm:col-span-2 flex cursor-pointer items-start gap-2 text-sm"><input type="hidden" name="imap_enabled" value="0"><input type="checkbox" name="imap_enabled" value="1" class="mt-0.5 rounded" checked data-on-open onchange="document.querySelectorAll('#dlg-mail [data-imap]').forEach(el => { el.classList.toggle('hidden', !this.checked); el.querySelectorAll('input,select').forEach(i => i.required = this.checked && i.dataset.req === '1'); })"><span>{{ __('استقبال الرسائل: ردود العملاء والموردين تظهر في صندوق البريد مربوطة بالمستند والطرف') }}</span></label>
        <div class="sm:col-span-2" data-imap><label class="label" for="m-ihost">{{ __('خادم الاستقبال') }}</label><input id="m-ihost" name="imap_host" class="input" dir="ltr" maxlength="190" data-req="1" required placeholder="imap.example.com"></div>
        <div data-imap><label class="label" for="m-iport">{{ __('منفذ الاستقبال') }}</label><input id="m-iport" name="imap_port" type="number" min="1" max="65535" class="input" dir="ltr" data-req="1" required value="993"></div>
        <div data-imap><label class="label" for="m-ienc">{{ __('تشفير الاستقبال') }}</label><select id="m-ienc" name="imap_encryption" class="input" data-req="1" required><option value="ssl">SSL/TLS</option><option value="tls">STARTTLS</option></select></div>
        <div class="sm:col-span-2" data-imap><label class="label" for="m-iscope">{{ __('ما يُجلب') }}</label><select id="m-iscope" name="imap_scope" class="input">@foreach (MailAccount::SCOPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select>
            <p class="mt-1 text-xs text-slate-500">{{ __('أول جلب يشمل آخر 14 يومًا، ثم الجديد كل خمس دقائق.') }}</p></div>
    </x-form-dialog>

    <dialog id="dlg-test" class="fd m-auto w-full max-w-md rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <form method="POST" class="space-y-3 p-6">
            @csrf
            <h3 class="text-lg font-bold">{{ __('رسالة تجربة') }}</h3>
            <div><label class="label" for="t-to">{{ __('أرسل التجربة إلى') }}</label><input id="t-to" name="to" type="email" class="input" dir="ltr" required value="{{ auth()->user()->email }}"></div>
            <div class="flex justify-end gap-2"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button><button class="btn btn-primary">{{ __('إرسال') }}</button></div>
        </form>
    </dialog>

    <script>
        const MAIL_PROVIDERS = @json($providers);
        function mailPreset(sel, keep = false) {
            const p = MAIL_PROVIDERS[sel.value], f = sel.form.elements;
            sel.form.querySelector('[data-mail-hint]').textContent = p?.hint || '';
            if (!p || keep) return;
            if (p.smtp[0] || !f.smtp_host.value) { f.smtp_host.value = p.smtp[0]; f.smtp_port.value = p.smtp[1]; f.smtp_encryption.value = p.smtp[2]; }
            if (p.imap[0] || !f.imap_host.value) { f.imap_host.value = p.imap[0]; f.imap_port.value = p.imap[1]; f.imap_encryption.value = p.imap[2]; }
        }
        function openMail(v = null, url = null) {
            openForm('dlg-mail', v || {provider: 'gmail', imap_enabled: '1', branch_id: @json($hasDefault && $branches->isNotEmpty() ? (string) $branches->first()->id : '')}, url);
            const dlg = document.getElementById('dlg-mail'), f = dlg.querySelector('form');
            dlg.querySelectorAll('[data-edit-only]').forEach(el => el.classList.toggle('hidden', !url));
            f.elements.secret.required = !url;
            f.elements.username.dataset.touched = url ? 1 : '';
            mailPreset(f.elements.provider, !!url);
        }
        function openTest(url) { const d = document.getElementById('dlg-test'); d.querySelector('form').action = url; d.showModal(); }
    </script>
</x-layouts.app>
