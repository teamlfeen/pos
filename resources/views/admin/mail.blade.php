<x-layouts.admin title="البريد" subtitle="عناوين إرسال رسائل النظام لكل غرض، ودخول خادم البريد. بلا نطاق تخرج الرسائل من عنوان ملف البيئة.">
    @php $on = filled($s['domain']); $domain = old('domain', $s['domain']) ?: 'lfeen.com'; @endphp
    <div class="grid gap-5 lg:grid-cols-3">
        <form method="POST" action="{{ route('admin.mail.update') }}" class="card space-y-5 lg:col-span-2" id="mail-settings">
            @csrf @method('PUT')
            <h2 class="font-bold">{{ __('النطاق والاسم') }}</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="label" for="mail-domain">{{ __('نطاق البريد') }}</label>
                    <input id="mail-domain" name="domain" class="input font-mono" dir="ltr" maxlength="100" value="{{ old('domain', $s['domain']) }}" placeholder="lfeen.com">
                </div>
                <div>
                    <label class="label" for="mail-name">{{ __('الاسم الظاهر') }}</label>
                    <input id="mail-name" name="name" class="input" maxlength="100" value="{{ old('name', $s['name']) }}" placeholder="{{ __('نظام لفين | LFEEN System') }}">
                </div>
                <div>
                    <label class="label" for="mail-dkim">{{ __('محدد DKIM') }}</label>
                    <input id="mail-dkim" name="dkim" class="input font-mono" dir="ltr" maxlength="60" value="{{ old('dkim', $s['dkim']) }}" placeholder="mail">
                </div>
            </div>
            @unless ($on)
                <p class="rounded-xl border border-dashed border-slate-400 p-3 text-sm font-medium dark:border-slate-500" id="mail-no-domain">{{ __('العناوين أدناه غير مفعّلة لأن النطاق فارغ، فتخرج الرسائل الآن من :address. اكتب النطاق، أو احفظ مع حساب خادم البريد فيُؤخذ النطاق من بريده.', ['address' => $env['address']]) }}</p>
            @endunless

            <div class="border-t border-slate-200 pt-4 dark:border-slate-800">
                <h2 class="font-bold">{{ __('العناوين حسب الغرض') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('كل رسالة تخرج من عنوان غرضها. كلمة مرور العنوان اختيارية: إن كان له صندوق مستقل في خادم البريد، وإلا يُرسل بالحساب العام.') }}</p>
                <div class="mt-3 space-y-3">
                    @foreach (\App\Support\MailSenders::PURPOSES as $p => [$local, $label, $desc])
                        @php $v = $s['purposes'][$p]; @endphp
                        <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-purpose="{{ $p }}">
                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                <h3 class="font-semibold">{{ __($label) }}</h3>
                                <p class="text-xs text-slate-500">{{ __($desc) }}</p>
                            </div>
                            <div class="mt-2 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                                <div class="sm:col-span-2">
                                    <label class="label" for="mail-{{ $p }}-local">{{ __('العنوان') }}</label>
                                    <div class="flex items-center gap-1" dir="ltr">
                                        <input id="mail-{{ $p }}-local" name="purposes[{{ $p }}][local]" class="input font-mono" maxlength="64" value="{{ old("purposes.$p.local", $v['local']) }}" required>
                                        <span class="shrink-0 font-mono text-sm text-slate-500">{{ '@'.$domain }}</span>
                                    </div>
                                </div>
                                <div>
                                    <label class="label" for="mail-{{ $p }}-name">{{ __('الاسم') }}</label>
                                    @if ($p === 'orders')
                                        <input id="mail-{{ $p }}-name" class="input" value="{{ __('اسم المتجر') }}" disabled>
                                    @else
                                        <input id="mail-{{ $p }}-name" name="purposes[{{ $p }}][name]" class="input" maxlength="100" value="{{ old("purposes.$p.name", $v['name']) }}" placeholder="{{ __('الاسم الظاهر') }}">
                                    @endif
                                </div>
                                <div>
                                    <label class="label" for="mail-{{ $p }}-reply">{{ __('الرد إلى') }}</label>
                                    @if ($p === 'orders')
                                        <input id="mail-{{ $p }}-reply" class="input" value="{{ __('بريد تواصل المتجر') }}" disabled>
                                    @else
                                        <input id="mail-{{ $p }}-reply" name="purposes[{{ $p }}][reply_to]" type="email" class="input font-mono" dir="ltr" maxlength="150" value="{{ old("purposes.$p.reply_to", $v['reply_to']) }}" placeholder="{{ $p === 'support' ? (config('platform.support_email') ?: $local.'@'.$domain) : '' }}">
                                    @endif
                                </div>
                                <div>
                                    <label class="label" for="mail-{{ $p }}-pass">{{ __('كلمة مرور العنوان') }}</label>
                                    <input id="mail-{{ $p }}-pass" name="purposes[{{ $p }}][password]" type="password" class="input" dir="ltr" autocomplete="new-password" placeholder="{{ filled($v['password']) ? __('•••• محفوظة') : __('(اختيارية)') }}">
                                    @if (filled($v['password']))
                                        <label class="mt-1 flex items-center gap-1 text-xs text-slate-500"><input type="checkbox" name="purposes[{{ $p }}][forget]" value="1"> {{ __('احذفها واستخدم الحساب العام') }}</label>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="border-t border-slate-200 pt-4 dark:border-slate-800">
                <h2 class="font-bold">{{ __('خادم البريد (SMTP)') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('يرفض الخادم الإرسال من عنوان لا يملكه الحساب، فاضبط حسابًا على النطاق نفسه. بلا خادم هنا يُرسل بدخول ملف البيئة.') }}</p>
                <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    <div class="lg:col-span-2">
                        <label class="label" for="mail-host">{{ __('خادم البريد') }}</label>
                        <input id="mail-host" name="smtp[host]" class="input font-mono" dir="ltr" maxlength="150" value="{{ old('smtp.host', $s['smtp']['host'] ?? '') }}" placeholder="{{ $env['host'] ?: 'mail.example.com' }}">
                    </div>
                    <div class="lg:col-span-2">
                        <label class="label" for="mail-scheme">{{ __('التشفير') }}</label>
                        <select id="mail-scheme" name="smtp[scheme]" class="input" dir="ltr">
                            @foreach (\App\Support\MailSenders::SCHEMES as $k => $label)
                                <option value="{{ $k }}" @selected(old('smtp.scheme', $s['smtp']['scheme'] ?? 'smtps') === $k)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label" for="mail-port">{{ __('المنفذ') }}</label>
                        <input id="mail-port" name="smtp[port]" class="input tabular-nums" dir="ltr" inputmode="numeric" value="{{ old('smtp.port', $s['smtp']['port'] ?? 465) }}">
                    </div>
                    <div class="lg:col-span-2">
                        <label class="label" for="mail-user">{{ __('اسم المستخدم') }}</label>
                        <input id="mail-user" name="smtp[username]" class="input font-mono" dir="ltr" maxlength="150" autocomplete="off" value="{{ old('smtp.username', $s['smtp']['username'] ?? '') }}" placeholder="no-reply{{ '@'.$domain }}">
                    </div>
                    <div class="lg:col-span-2">
                        <label class="label" for="mail-pass">{{ __('كلمة المرور') }}</label>
                        <input id="mail-pass" name="smtp[password]" type="password" class="input" dir="ltr" autocomplete="new-password" placeholder="{{ filled($s['smtp']['password'] ?? null) ? __('•••••••• محفوظة — اتركها فارغة لإبقائها') : '' }}">
                    </div>
                </div>
            </div>
            <div class="flex justify-end border-t border-slate-200 pt-4 dark:border-slate-800"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
        </form>

        <div class="space-y-5">
            <div class="card">
                <h2 class="font-bold">{{ __('الحالة') }}</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('العناوين') }}</dt><dd><span class="badge {{ $on ? 'badge-good' : 'badge-warn' }}">{{ $on ? __('من اللوحة') : __('من ملف البيئة') }}</span></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('الدخول') }}</dt><dd>{{ $s['smtp'] ? __('من اللوحة') : __('من ملف البيئة') }}</dd></div>
                    @foreach ($senders as $p => [$address, $name, $reply])
                        <div class="border-t border-slate-100 pt-2 dark:border-slate-800">
                            <dt class="text-xs text-slate-500">{{ __(\App\Support\MailSenders::PURPOSES[$p][1]) }}</dt>
                            <dd class="text-sm">{{ $p === 'orders' ? __('اسم المتجر') : $name }}</dd>
                            <dd class="break-all font-mono text-xs" dir="ltr">{{ $address }}</dd>
                            @if ($reply)<dd class="break-all font-mono text-xs text-slate-500" dir="ltr">Reply-To: {{ $reply }}</dd>@endif
                        </div>
                    @endforeach
                </dl>
            </div>

            @if ($dns)
                <div class="card" id="mail-dns">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="font-bold">{{ __('سجلات النطاق') }}</h2>
                        <a href="{{ route('admin.mail.edit', ['recheck' => 1]) }}#mail-dns" class="btn btn-ghost px-3 py-1 text-xs">{{ __('إعادة الفحص') }}</a>
                    </div>
                    <dl class="mt-3 space-y-2 text-sm">
                        @foreach (['mx' => 'MX', 'spf' => 'SPF', 'dkim' => 'DKIM', 'dmarc' => 'DMARC'] as $k => $label)
                            @php $val = is_array($dns[$k]) ? implode(', ', $dns[$k]) : $dns[$k]; @endphp
                            <div>
                                <div class="flex justify-between gap-3"><dt class="font-semibold" dir="ltr">{{ $label }}</dt><dd><span class="badge {{ filled($val) ? 'badge-good' : 'badge-bad' }}">{{ filled($val) ? __('موجود') : __('غير موجود') }}</span></dd></div>
                                @if (filled($val))<p class="mt-0.5 truncate font-mono text-xs text-slate-500" dir="ltr" title="{{ $val }}">{{ $val }}</p>@endif
                            </div>
                        @endforeach
                    </dl>
                    @if ($dns['failed'] ?? false)<p class="mt-3 text-xs text-amber-600 dark:text-amber-400">{{ __('تعذّر فحص بعض السجلات الآن، فأعد الفحص بعد قليل.') }}</p>@endif
                    <p class="mt-3 text-xs text-slate-500">{{ __('دون SPF وDKIM وDMARC تذهب الرسائل إلى البريد المزعج. تُضاف عند مزوّد النطاق.') }}</p>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.mail.test') }}" class="card space-y-3" id="mail-test">
                @csrf
                <h2 class="font-bold">{{ __('رسالة تجربة') }}</h2>
                <div>
                    <label class="label" for="mail-test-purpose">{{ __('من عنوان') }}</label>
                    <select id="mail-test-purpose" name="purpose" class="input" required>
                        @foreach ($senders as $p => [$address])
                            <option value="{{ $p }}" @selected(old('purpose') === $p)>{{ __(\App\Support\MailSenders::PURPOSES[$p][1]) }} — {{ $address }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="mail-test-email">{{ __('إلى') }}</label>
                    <input id="mail-test-email" name="email" type="email" class="input font-mono" dir="ltr" maxlength="150" value="{{ old('email', auth('platform')->user()->email) }}" required>
                </div>
                <button class="btn btn-ghost w-full">{{ __('إرسال') }}</button>
            </form>
        </div>
    </div>
</x-layouts.admin>
