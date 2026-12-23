{{-- رصيد الرسائل (TAS-2883): الأساسية على المنصة حتى الحد اليومي، والثانوية من هذا الرصيد --}}
<x-layouts.app :title="__('رصيد الرسائل')" :subtitle="__('رسائل الدخول والتحقق وروابط الدفع مجانية، والتذكير والتنبيه وطلب التقييم تُخصم من هذا الرصيد.')">
    @php
        $tz = config('app.display_timezone');
        $sms = $settings['price']['sms'];
        $low = $balance < max($lowAlert, $sms);
        $spent = array_sum(array_column($usage, 'cost'));
        $blocked = array_sum(array_column($usage, 'blocked'));
        $mask = fn (string $p) => '•••• '.mb_substr($p, -4);
        // الدفع بالبطاقة أو من رصيد الخدمات (TAS-3762)
        $canPay = $isOwner && ($methods || \App\Platform\ServiceBalance::canSpend(auth()->user()->establishment_id));
    @endphp

    @if ($low)
        <div class="card mb-4 flex flex-wrap items-center justify-between gap-3 border-slate-900 dark:border-white" data-low-balance>
            <div>
                <p class="font-bold">{{ $balance < $sms ? __('نفد رصيد الرسائل') : __('رصيد الرسائل منخفض') }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ __('لا تُرسل رسائل التذكير والتنبيه وطلب التقييم إلا برصيد يكفيها. رسائل الدخول مستمرة.') }}</p>
            </div>
            @if ($canPay)<button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-topup').showModal()">{{ __('اشحن الرصيد') }}</button>@endif
        </div>
    @endif

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat :label="__('الرصيد')" :value="number_format($balance, 2)" :money="true" :tone="$low ? 'bad' : null" data-balance="{{ $balance }}" />
        <x-stat :label="__('يكفي لنحو')" :value="__(':n رسالة', ['n' => number_format($sms > 0 ? floor($balance / $sms) : 0)])" :hint="__('رسالة نصية بسعر :price ريال', ['price' => rtrim(rtrim(number_format($sms, 3), '0'), '.')])" />
        <x-stat :label="__('المخصوم هذا الشهر')" :value="number_format($spent, 2)" :money="true" :hint="$blocked ? __(':n رسالة لم تُرسل لنفاد الرصيد', ['n' => $blocked]) : null" :tone="$blocked ? 'warn' : null" />
        {{-- الحد حسب خدمات الاشتراك وفروعه (TAS-3498)، وبعده تُخصم من الرصيد --}}
        <x-stat :label="__('رسائل مجانية اليوم')" :value="$basicToday.' / '.$basicLimits['daily']" :hint="$basicLimits['monthly'] !== null ? __('هذا الشهر :used من :max، وبعد الحد تُخصم من الرصيد', ['used' => $basicMonth, 'max' => $basicLimits['monthly']]) : __('الدخول والتحقق وروابط الدفع')" data-basic-limits />
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-2">
        @if ($canPay)
            <button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-topup').showModal()" data-topup>{{ __('شحن الرصيد') }}</button>
        @elseif ($isOwner)
            <span class="text-sm text-slate-500">{{ __('للشحن تواصل مع الدعم') }}@if (config('platform.support_phone')): <bdi dir="ltr">{{ config('platform.support_phone') }}</bdi>@endif</span>
        @else
            <span class="text-sm text-slate-500">{{ __('يشحن الرصيد مالك المنشأة.') }}</span>
        @endif
    </div>

    <div class="mt-6 grid gap-4 lg:grid-cols-3">
        <div class="card overflow-x-auto !p-0 lg:col-span-2">
            <h2 class="px-5 pt-5 font-bold">{{ __('أنواع الرسائل') }}</h2>
            <table class="table mt-3" data-kinds>
                <thead><tr><th>{{ __('الرسالة') }}</th><th>{{ __('الفئة') }}</th><th>{{ __('التكلفة عليك') }}</th><th>{{ __('هذا الشهر') }}</th></tr></thead>
                <tbody>
                @foreach (\App\Services\Outbox::KINDS as $kind => [$tier, $label])
                    @continue(in_array($kind, ['signup', 'marketer_login'], true))
                    <tr>
                        <td class="min-w-32">{{ __($label) }}</td>
                        <td><span @class(['badge', 'badge-good' => $tier === 'basic'])>{{ __(\App\Services\Outbox::TIERS[$tier]) }}</span></td>
                        <td class="min-w-36">@if ($tier === 'basic'){{ __('مجانية حتى :n رسالة يوميًا', ['n' => $basicLimits['daily']]) }}@else<bdi>{{ rtrim(rtrim(number_format($sms, 3), '0'), '.') }}</bdi> <x-sar /> {{ __('للرسالة') }}@endif</td>
                        <td class="whitespace-nowrap tabular-nums">{{ number_format($usage[$kind]['sent'] ?? 0) }}@if (($usage[$kind]['blocked'] ?? 0) > 0) <span class="text-xs text-slate-500">{{ __('(:n لم تُرسل)', ['n' => $usage[$kind]['blocked']]) }}</span>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="px-5 pb-5 pt-3 text-xs text-slate-500">{{ __('ما زاد على الحد اليومي للرسائل المجانية يُخصم من الرصيد بسعر الرسالة النصية.') }}</p>
        </div>

        <form method="POST" action="{{ route('message-credits.alert') }}" class="card space-y-3" data-alert-form>
            @csrf @method('PUT')
            <h2 class="font-bold">{{ __('تنبيه انخفاض الرصيد') }}</h2>
            <p class="text-sm text-slate-500">{{ __('يظهر تنبيه في لوحة التحكم حين يقل الرصيد عن هذا المبلغ.') }}</p>
            <div>
                <label class="label" for="low-alert">{{ __('حد التنبيه') }}</label>
                <div class="flex items-center gap-2">
                    <input id="low-alert" name="low_alert" type="number" step="0.01" min="0" class="input" value="{{ old('low_alert', $ownAlert) }}" placeholder="{{ number_format($settings['low_alert'], 2) }}" @disabled(! $isOwner)>
                    <x-sar />
                </div>
                <p class="mt-1 text-xs text-slate-500">{{ __('اتركه فارغًا ليُستخدم الحد الافتراضي (:amount ريال).', ['amount' => number_format($settings['low_alert'], 2)]) }}</p>
            </div>
            @if ($isOwner)<div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>@endif
        </form>
    </div>

    {{-- مزوّد الرسائل الخاص (TAS-3868): حساب التاجر لدى مزوّد رسائل واسم مرسله، يعمل بعد رسالة تجريبية ناجحة --}}
    @php
        $o = $own; $os = $o['saved']; $ost = $o['state'];
        $ownData = ['driver' => $os['driver'] ?? 'madar', 'sender' => $os['sender'] ?? '', 'url' => $os['url'] ?? '', 'fallback' => $os['fallback'] ?? true, 'key' => ''];
    @endphp
    <section class="card mt-4" id="own-sms" data-own-sms="{{ $ost }}">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-[16rem] flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-bold">{{ __('مزوّد رسائل خاص') }}</h2>
                    <span @class(['badge', 'badge-good' => $ost === 'active', 'badge-warn' => $ost === 'pending', 'badge-bad' => $ost === 'blocked'])>{{ __(\App\Services\OwnSms::STATES[$ost]) }}</span>
                </div>
                <p class="mt-1 max-w-3xl text-sm leading-6 text-slate-500">{{ __('اربط حسابك لدى مزوّد رسائل باسم المرسل الخاص بك، فتصل رسائل عملائك باسمك وتُرسل من حسابك بلا خصم من هذا الرصيد ولا حد يومي. بلا ربط تبقى رسائل المنصة كما هي.') }}</p>
                <x-platform-lock :lock="$o['lock']" control="own_sms" class="mt-2" />
                @if (! $o['allowed'] && ! $o['lock'])<p class="mt-2 text-xs text-slate-600 dark:text-slate-300" data-own-blocked>{{ __('أوقفت إدارة المنصة المزوّدات الخاصة، ورسائلك تُرسل عبر المنصة.') }}</p>@endif
            </div>
            @if ($isOwner && $o['allowed'])
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn {{ $ost === 'none' ? 'btn-primary' : 'btn-ghost' }}" onclick="openForm('dlg-own-sms', {{ Js::from($ownData) }}, '{{ route('message-credits.provider') }}')" data-own-edit>{{ $ost === 'none' ? __('ربط مزوّد') : __('تعديل') }}</button>
                    @if ($ost !== 'none')
                        <form method="POST" action="{{ route('message-credits.provider.remove') }}" onsubmit="return confirm(@js(__('إلغاء ربط مزوّد الرسائل؟ تُرسل رسائلك عبر المنصة من رصيدك وحدودها.')))">@csrf @method('DELETE')<button class="btn btn-ghost text-rose-600 dark:text-rose-400">{{ __('إلغاء الربط') }}</button></form>
                    @endif
                </div>
            @endif
        </div>

        @if ($ost !== 'none')
            <div class="mt-4 grid gap-4 border-t border-slate-100 pt-4 lg:grid-cols-3 dark:border-slate-800">
                <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm lg:col-span-2 sm:grid-cols-4">
                    <div><dt class="text-xs text-slate-500">{{ __('المزوّد') }}</dt><dd class="font-semibold">{{ __(\App\Support\Sms::DRIVERS[$os['driver']] ?? $os['driver']) }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('اسم المرسل') }}</dt><dd class="font-semibold" dir="ltr">{{ $os['sender'] ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('أُرسلت منه هذا الشهر') }}</dt><dd class="font-semibold tabular-nums">{{ number_format($o['sent']) }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ $o['balance'] !== null ? __('رصيدك لدى المزوّد') : __('عند تعذّر الإرسال') }}</dt><dd class="font-semibold">{{ $o['balance'] !== null ? __(':n رسالة', ['n' => number_format($o['balance'])]) : (($os['fallback'] ?? true) ? __('عبر المنصة') : __('لا تُرسل')) }}</dd></div>
                </dl>
                @if ($isOwner && $o['allowed'])
                    <form method="POST" action="{{ route('message-credits.provider.test') }}" class="flex items-end gap-2" data-own-test>
                        @csrf
                        <div class="min-w-0 flex-1">
                            <label class="label" for="own-test">{{ $ost === 'pending' ? __('رسالة تجريبية للتفعيل') : __('رسالة تجريبية') }}</label>
                            <input id="own-test" name="phone" class="input" dir="ltr" inputmode="numeric" maxlength="10" placeholder="05xxxxxxxx" value="{{ old('phone') }}" required>
                        </div>
                        <button class="btn {{ $ost === 'pending' ? 'btn-primary' : 'btn-ghost' }}">{{ __('إرسال') }}</button>
                    </form>
                @endif
            </div>
        @endif
    </section>
    @if ($isOwner && $o['allowed'])
        <x-form-dialog id="dlg-own-sms" :label="__('مزوّد الرسائل')" :title="__('مزوّد الرسائل الخاص')" :hint="__('بيانات حسابك لدى المزوّد. المفتاح يُحفظ مشفّرًا ولا يُعرض بعد الحفظ.')" action="#">
            <div class="sm:col-span-2">
                <label class="label" for="os-driver">{{ __('المزوّد') }}</label>
                <select id="os-driver" name="driver" class="input" required onchange="document.getElementById('os-url-box').hidden = this.value !== 'madar'">
                    @foreach (\App\Support\Sms::DRIVERS as $k => $name)<option value="{{ $k }}">{{ __($name) }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="label" for="os-key">{{ __('مفتاح الربط (API Key)') }}</label>
                <input id="os-key" name="key" type="password" class="input font-mono" dir="ltr" autocomplete="new-password" @required(empty($os['key'])) placeholder="{{ ! empty($os['key']) ? __('•••••••• محفوظ — اتركه فارغًا لإبقائه') : '' }}">
            </div>
            <div>
                <label class="label" for="os-sender">{{ __('اسم المرسل') }}</label>
                <input id="os-sender" name="sender" class="input" dir="ltr" maxlength="11" required placeholder="MyStore">
                <p class="mt-1 text-xs text-slate-500">{{ __('كما اعتمده المزوّد لحسابك بالضبط، بحروف لاتينية.') }}</p>
            </div>
            <div class="sm:col-span-2" id="os-url-box" @if (($os['driver'] ?? 'madar') !== 'madar') hidden @endif>
                <label class="label" for="os-url">{{ __('رابط الإرسال') }} <span class="font-normal text-slate-400">{{ __('(اختياري)') }}</span></label>
                <input id="os-url" name="url" class="input font-mono" dir="ltr" placeholder="{{ \App\Support\Sms::MADAR_URL }}">
            </div>
            <label class="flex items-start gap-2 text-sm sm:col-span-2"><input type="hidden" name="fallback" value="0"><input type="checkbox" name="fallback" value="1" class="mt-1"> <span>{{ __('عند تعذّر الإرسال من مزوّدي تُرسل عبر المنصة') }}<span class="block text-xs text-slate-500">{{ __('بحدود المنصة ورصيدك، فلا يتوقف رمز الدخول لعملائك إن نفد رصيدك لدى المزوّد.') }}</span></span></label>
            <p class="text-xs text-slate-500 sm:col-span-2">{{ __('بعد الحفظ أرسل رسالة تجريبية، فإن وصلت بدأ الإرسال من مزوّدك. وتغيير المزوّد أو المفتاح أو اسم المرسل يحتاج رسالة تجريبية جديدة.') }}</p>
        </x-form-dialog>
    @endif

    @if ($reminders !== null)
        {{-- التذكير الآلي للمؤجَّرات: برسالة أو اتصال آلي من هذا الرصيد --}}
        <form method="POST" action="{{ route('message-credits.reminders') }}" class="card mt-4 space-y-4" id="reminders" data-reminders>
            @csrf @method('PUT')
            <div>
                <h2 class="font-bold">{{ __('التذكير الآلي') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ __('يذكّر العميل قبل موعده برسالة نصية (:sms ريال) أو اتصال آلي يقرأ التذكير بصوت واضح (:call ريال للمكالمة).', ['sms' => rtrim(rtrim(number_format($sms, 3), '0'), '.'), 'call' => rtrim(rtrim(number_format($settings['price']['call'], 3), '0'), '.')]) }}</p>
            </div>
            <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-800">
                @foreach ($reminderRules as $key => [$label, $when])
                    @php $r = $reminders[$key]; @endphp
                    <div class="grid items-center gap-3 px-4 py-3 md:grid-cols-[1fr_9rem_15rem_9rem]" data-rule="{{ $key }}">
                        <label class="flex items-center gap-2 font-medium">
                            <input type="hidden" name="r[{{ $key }}][on]" value="0">
                            <input type="checkbox" name="r[{{ $key }}][on]" value="1" @checked(old("r.$key.on", $r['on']))>
                            {{ __($label) }}
                        </label>
                        <select name="r[{{ $key }}][channel]" class="input" required aria-label="{{ __('القناة') }}">
                            <option value="sms" @selected($r['channel'] === 'sms')>{{ __('رسالة نصية') }}</option>
                            <option value="call" @selected($r['channel'] === 'call') @disabled(! $callsOn && $r['channel'] !== 'call')>{{ __('اتصال آلي') }}</option>
                        </select>
                        <select name="r[{{ $key }}][hours]" class="input" required aria-label="{{ __('التوقيت') }}">
                            @foreach (\App\Services\AutoReminders::HOURS as $h)
                                <option value="{{ $h }}" @selected($r['hours'] === $h)>{{ __(':n ساعة :when', ['n' => $h, 'when' => __($when)]) }}</option>
                            @endforeach
                        </select>
                        <select name="r[{{ $key }}][attempts]" class="input" required aria-label="{{ __('محاولات الاتصال') }}">
                            @foreach ([1, 2, 3] as $n)
                                <option value="{{ $n }}" @selected($r['attempts'] === $n)>{{ $n === 1 ? __('محاولة واحدة') : __(':n محاولات', ['n' => $n]) }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>
            <p class="text-xs text-slate-500">{{ __('المكالمة التي لا يرد عليها العميل تُعاد بعد 30 دقيقة حتى عدد المحاولات، والرسالة النصية تُرسل مرة واحدة. وإذا نفد الرصيد يُعاد التذكير كل ساعة حتى الموعد.') }}@unless ($callsOn) {{ __('الاتصال الآلي غير متاح بعد على المنصة.') }}@endunless</p>
            <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
        </form>
    @endif

    {{-- نصوص الرسائل للعملاء (TAS-3280): قالب لكل نوع، والفارغ يعيد النص الافتراضي بلغة العميل --}}
    <form method="POST" action="{{ route('message-credits.texts') }}" class="card mt-4 space-y-4" id="texts" data-texts>
        @csrf @method('PUT')
        <div>
            <h2 class="font-bold">{{ __('نصوص الرسائل') }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ __('اكتب نص كل رسالة تصل إلى عملائك بأسلوب متجرك. المتغيرات بين القوسين تُستبدل عند الإرسال، والحقل الفارغ يعيد النص الافتراضي. رموز التحقق ورسائل الشحنات ثابتة لحماية عملائك.') }}</p>
        </div>
        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($textKinds as $kind => [$label, $default, $vars])
                <div data-text-kind="{{ $kind }}">
                    <label for="t-{{ $kind }}" class="label">{{ __($label) }}</label>
                    <textarea id="t-{{ $kind }}" name="t[{{ $kind }}]" rows="3" maxlength="320" class="input" dir="auto" placeholder="{{ __($default) }}">{{ old("t.$kind", $texts[$kind] ?? __($default)) }}</textarea>
                    <p class="mt-1 flex flex-wrap gap-1 text-xs text-slate-500">@foreach ($vars as $v)<bdi dir="ltr" class="rounded bg-slate-100 px-1.5 py-0.5 font-mono dark:bg-slate-800">{{ $v }}</bdi>@endforeach</p>
                </div>
            @endforeach
        </div>
        <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
    </form>

    <div class="mb-3 mt-8 flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-lg font-bold">{{ __('سجل الرسائل') }}</h2>
        <div class="flex flex-wrap gap-2 text-sm">
            @foreach (['' => 'الكل', 'secondary' => 'ثانوية', 'basic' => 'أساسية'] as $t => $l)
                <a href="{{ route('message-credits.show', array_filter(['tier' => $t, 'status' => request('status')])) }}" @class(['chip', 'chip-on' => (string) request('tier') === $t])>{{ __($l) }}</a>
            @endforeach
            <a href="{{ route('message-credits.show', array_filter(['tier' => request('tier'), 'status' => request('status') === 'blocked' ? null : 'blocked'])) }}" @class(['chip', 'chip-on' => request('status') === 'blocked'])>{{ __('لم تُرسل') }}</a>
        </div>
    </div>
    <div class="card overflow-x-auto !p-0" data-log>
        <table class="table">
            <thead><tr><th>{{ __('الوقت') }}</th><th>{{ __('الرسالة') }}</th><th>{{ __('الجوال') }}</th><th>{{ __('التكلفة') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
            <tbody>
            @forelse ($logs as $m)
                <tr class="whitespace-nowrap">
                    <td><bdi>{{ $m->created_at->timezone($tz)->format('Y-m-d H:i') }}</bdi></td>
                    <td>{{ __(\App\Services\Outbox::KINDS[$m->kind][1] ?? $m->kind) }} <span class="text-xs text-slate-500">· {{ __(\App\Services\Outbox::TIERS[$m->tier] ?? $m->tier) }}</span>@if ($m->provider === 'own') <span class="badge" data-log-own>{{ __('من مزوّدك') }}</span>@endif</td>
                    <td><bdi dir="ltr">{{ $mask($m->phone) }}</bdi></td>
                    <td>@if ((float) $m->cost > 0)<bdi>{{ rtrim(rtrim(number_format($m->cost, 3), '0'), '.') }}</bdi> <x-sar />@else<span class="text-slate-500">{{ __('مجانية') }}</span>@endif</td>
                    <td>
                        @if ($m->status === 'sent')<span class="badge badge-good">{{ __('أُرسلت') }}</span>
                        @else<span class="badge {{ $m->status === 'blocked' ? 'badge-warn' : 'badge-bad' }}">{{ __(\App\Services\Outbox::REASONS[$m->reason] ?? 'لم تُرسل') }}</span>@endif
                    </td>
                </tr>
            @empty
                <x-empty-row :cols="5" :filtered="request()->hasAny(['tier', 'status'])">{{ __('لم تُرسل رسائل بعد.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $logs->links() }}</div>

    @if ($moves->isNotEmpty())
        <h2 class="mb-3 mt-8 text-lg font-bold">{{ __('الشحن والإضافات') }}</h2>
        <div class="card overflow-x-auto !p-0" data-moves>
            <table class="table">
                <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('النوع') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('الرصيد بعدها') }}</th><th>{{ __('ملاحظة') }}</th></tr></thead>
                <tbody>
                @foreach ($moves as $mv)
                    <tr class="whitespace-nowrap">
                        <td><bdi>{{ $mv->created_at->timezone($tz)->format('Y-m-d H:i') }}</bdi></td>
                        <td>{{ __(\App\Models\MessageCreditMove::TYPES[$mv->type] ?? $mv->type) }}</td>
                        <td><bdi dir="ltr">{{ ((float) $mv->amount >= 0 ? '+' : '').number_format($mv->amount, 2) }}</bdi> <x-sar /></td>
                        <td><bdi>{{ number_format($mv->balance_after, 2) }}</bdi> <x-sar /></td>
                        <td class="whitespace-normal">{{ $mv->note ? __($mv->note) : '—' }}@if ($mv->online_payment_id) · <a class="underline" href="{{ route('subscription.invoice', $mv->online_payment_id) }}" target="_blank" rel="noopener">{{ __('الفاتورة') }}</a>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($canPay)
        <dialog id="dlg-topup" class="m-auto w-full max-w-md rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
            <form method="POST" action="{{ route('subscription.pay') }}" class="p-6">
                @csrf
                <input type="hidden" name="purpose" value="credits"><input type="hidden" name="cycle" value="once">
                <div class="flex items-start justify-between gap-3">
                    <h3 class="text-lg font-bold">{{ __('شحن رصيد الرسائل') }}</h3>
                    <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
                </div>
                <div class="mt-4 space-y-2 text-sm" data-packs>
                    @foreach ($settings['packs'] as $i => $pack)
                        @php $credits = \App\Services\MessageCredits::packCredits($pack); @endphp
                        <label class="flex cursor-pointer items-center justify-between gap-2 rounded-xl border border-slate-200 px-3 py-2.5 has-[:checked]:border-slate-900 dark:border-slate-800 dark:has-[:checked]:border-white">
                            <span class="flex items-center gap-2">
                                <input type="radio" name="pack" value="{{ $i }}" @checked((string) old('pack', count($settings['packs']) === 1 ? 0 : 1) === (string) $i)>
                                <span>
                                    <span class="font-bold"><bdi>{{ number_format($pack['amount'], 0) }}</bdi> <x-sar /></span>
                                    <span class="block text-xs text-slate-500">{{ __('نحو :n رسالة', ['n' => number_format($sms > 0 ? floor($credits / $sms) : 0)]) }}</span>
                                </span>
                            </span>
                            @if ($pack['bonus'] > 0)<span class="badge badge-good">{{ __('+:n% رصيد إضافي', ['n' => rtrim(rtrim(number_format($pack['bonus'], 1), '0'), '.')]) }}</span>@endif
                        </label>
                    @endforeach
                    {{-- مبلغ آخر (TAS-3143): بين حدّي المنصة، ورصيده الإضافي حسب شريحة الباقات --}}
                    @php $customOn = old('pack') === 'custom'; @endphp
                    <div class="rounded-xl border border-slate-200 px-3 py-2.5 has-[:checked]:border-slate-900 dark:border-slate-800 dark:has-[:checked]:border-white" data-custom-pack
                        data-min="{{ $settings['custom_min'] }}" data-max="{{ $settings['custom_max'] }}" data-sms="{{ $sms }}" data-tiers='@json(collect($settings['packs'])->map(fn ($p) => [$p['amount'], $p['bonus']])->values())'>
                        <label class="flex cursor-pointer items-center gap-2">
                            <input type="radio" name="pack" value="custom" @checked($customOn)>
                            <span class="font-bold">{{ __('مبلغ آخر') }}</span>
                            <span class="text-xs text-slate-500">{{ __('من :min إلى :max ريال', ['min' => \App\Services\MessageCredits::money($settings['custom_min']), 'max' => \App\Services\MessageCredits::money($settings['custom_max'])]) }}</span>
                        </label>
                        <div class="mt-2 flex items-center gap-2" data-custom-box @unless ($customOn) hidden @endunless>
                            <input type="number" name="credit_amount" inputmode="decimal" step="1" min="{{ $settings['custom_min'] }}" max="{{ $settings['custom_max'] }}" class="input" dir="ltr" value="{{ old('credit_amount') }}"
                                placeholder="{{ \App\Services\MessageCredits::money($settings['custom_min']) }}" aria-label="{{ __('مبلغ الشحن') }}" @disabled(! $customOn)><x-sar />
                        </div>
                        <p class="mt-1 text-xs text-slate-500" data-custom-est @unless ($customOn) hidden @endunless></p>
                        @error('credit_amount')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                </div>
                <p class="mt-2 text-xs text-slate-500">{{ __('دفعة واحدة، والرصيد لا ينتهي. يُضاف فور تأكيد الدفع، وتصلك فاتورته.') }}</p>
                @include('billing.partials.methods', ['noSaveCard' => true])
                @if ($methods)<button class="btn btn-primary mt-5 w-full" data-pay-now>{{ __('ادفع الآن') }}</button>@endif
            </form>
        </dialog>
        <script>
            if (location.hash === '#topup' || @js($errors->hasAny(['method', 'pack', 'credit_amount']))) document.getElementById('dlg-topup').showModal();
            // مبلغ آخر: الحقل يعمل حين يُختار فقط، وعدد الرسائل التقريبي فور الكتابة (TAS-3143)
            (() => {
                const box = document.querySelector('[data-custom-pack]');
                if (!box) return;
                const form = box.closest('form'), input = box.querySelector('[name=credit_amount]'), est = box.querySelector('[data-custom-est]');
                const tiers = JSON.parse(box.dataset.tiers), sms = +box.dataset.sms, min = +box.dataset.min, max = +box.dataset.max;
                const fmt = (n) => Math.floor(n).toLocaleString(document.documentElement.lang === 'ar' ? 'ar-SA-u-nu-latn' : 'en-US');
                const update = () => {
                    const v = parseFloat(input.value);
                    if (!(v > 0)) { est.textContent = @js(__('اكتب مبلغًا من :min إلى :max ريال.')).replace(':min', min).replace(':max', max); return; }
                    if (v < min || v > max) { est.textContent = @js(__('المبلغ من :min إلى :max ريال.')).replace(':min', min).replace(':max', max); return; }
                    const bonus = Math.max(0, ...tiers.filter(([a]) => a <= v + 0.0001).map(([, b]) => b));
                    const credits = v * (1 + bonus / 100);
                    est.textContent = @js(__('نحو :n رسالة')).replace(':n', fmt(sms > 0 ? credits / sms : 0)) + (bonus > 0 ? ' · ' + @js(__('+:n% رصيد إضافي')).replace(':n', bonus) : '');
                };
                const sync = () => {
                    const on = form.querySelector('[name=pack]:checked')?.value === 'custom';
                    box.querySelector('[data-custom-box]').hidden = est.hidden = !on;
                    input.disabled = !on; input.required = on;
                    if (on) { update(); if (document.activeElement?.name === 'pack') input.focus(); }
                };
                form.addEventListener('change', (e) => e.target.name === 'pack' && sync());
                input.addEventListener('input', update);
                sync();
            })();
        </script>
    @endif
</x-layouts.app>
