<x-layouts.admin title="مدفوعات المتاجر" subtitle="مدفوعات عملاء المتاجر الإلكترونية عبر حساب المنصة (البطاقات البنكية وتابي وتمارا): المحافظ، والتسويات المستحقة وتنفيذها، والعمولات.">
    @php
        $fmt = fn ($d) => $d?->timezone(config('app.display_timezone'))->format('Y-m-d H:i');
        $f = fn ($v) => number_format((float) $v, 2);
        $days = array_map(fn ($d) => __($d), ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت']);
    @endphp
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-admin-pay-stats>
        <div class="card"><p class="text-sm text-slate-500">{{ __('معلّق في المحافظ') }}</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($totals['pending']) }}</bdi> <x-sar /></p><p class="mt-1 text-xs text-slate-500">{{ __('طلبات لم تكتمل أو في مدة الحجز (:n أيام)', ['n' => $settings['hold_days']]) }}</p></div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('متاح للتسوية') }}</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($totals['available']) }}</bdi> <x-sar /></p><p class="mt-1 text-xs text-slate-500">{{ __('يوم التسوية: :day', ['day' => $days[(int) $settings['payout_weekday']]]) }}</p></div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('تسويات مستحقة') }}</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($totals['due']) }}</bdi> <x-sar /></p><p class="mt-1 text-xs text-slate-500">{{ __('حوّلها بنكيًا ثم سجّل رقم الحوالة') }}</p></div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('رسوم المنصة') }}</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($totals['fees']) }}</bdi> <x-sar /></p><p class="mt-1 text-xs text-slate-500">{{ __('البطاقات :card% + :fixed، والتقسيط :bnpl%', ['card' => rtrim(rtrim((string) $settings['card_fee_percent'], '0'), '.'), 'fixed' => $f($settings['card_fee_fixed']), 'bnpl' => rtrim(rtrim((string) $settings['bnpl_fee_percent'], '0'), '.')]) }}</p></div>
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-2" role="tablist">
        @foreach (\App\Http\Controllers\Admin\StorePaymentController::TABS as $k => $label)
            <a href="?tab={{ $k }}" role="tab" aria-selected="{{ $tab === $k ? 'true' : 'false' }}" @class(['btn !py-1.5 text-sm', 'btn-primary' => $tab === $k, 'btn-ghost' => $tab !== $k])>{{ __($label) }}@if ($k === 'approvals' && $pendingCount)<span class="ms-1.5 rounded-full bg-amber-500 px-1.5 text-xs font-bold text-white" data-approvals-count>{{ $pendingCount }}</span>@endif @if ($k === 'accounts' && $accountsPending)<span class="ms-1.5 rounded-full bg-amber-500 px-1.5 text-xs font-bold text-white" data-accounts-count>{{ $accountsPending }}</span>@endif</a>
        @endforeach
        @if ($tab === 'payouts')
            <form method="POST" action="{{ route('admin.store-payments.prepare') }}" class="ms-auto">@csrf<button class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('إنشاء التسويات المستحقة الآن') }}</button></form>
        @endif
    </div>

    @if ($tab === 'approvals')
        @php $st = \App\Services\StoreApproval::STATUSES; $acts = \App\Services\StoreApproval::ACTIONS; @endphp
        <div class="mt-4 flex flex-wrap items-center gap-2 text-sm" data-approval-filter>
            <a href="?tab=approvals" @class(['rounded-full border px-3 py-1', 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' => ! $status, 'border-slate-300 dark:border-slate-700' => $status])>{{ __('الكل') }}</a>
            @foreach ($st as $k => [$label])
                <a href="?tab=approvals&status={{ $k }}" @class(['rounded-full border px-3 py-1', 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' => $status === $k, 'border-slate-300 dark:border-slate-700' => $status !== $k])>{{ __($label) }}</a>
            @endforeach
            <span class="ms-auto text-xs text-slate-500">{{ __('الاعتماد شرط للدفع الإلكتروني بحساب المنصة فقط، والمتجر بحسابه الخاص لا يحتاجه.') }}</span>
        </div>
        <div class="mt-3 space-y-3" data-approvals>
            @forelse ($stores as $s)
                @php $pr = \App\Services\StoreApproval::profile($s); $methods = \App\Services\StoreApproval::platformMethods($s); @endphp
                <section class="card" data-approval="{{ $s->public_id }}">
                    <div class="flex flex-wrap items-start gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-bold">{{ $s->name }}</h2>
                                <span class="badge {{ $st[$s->payments_status][1] ?? 'badge' }}">{{ __($st[$s->payments_status][0] ?? $s->payments_status) }}</span>
                            </div>
                            <p class="mt-0.5 text-sm text-slate-500"><a class="underline" href="{{ route('admin.stores.show', $s->establishment) }}">{{ $s->establishment->name }}</a> · <a class="underline" href="{{ $pr['url'] }}" target="_blank" rel="noopener"><bdi dir="ltr">{{ preg_replace('#^https?://#', '', $pr['url']) }}</bdi></a></p>
                        </div>
                        <p class="text-xs text-slate-500">{{ __('طلب في') }} <bdi>{{ $fmt($s->payments_requested_at) ?? '—' }}</bdi>@if ($s->payments_reviewed_at)<br>{{ __('آخر قرار') }} <bdi>{{ $fmt($s->payments_reviewed_at) }}</bdi>@endif</p>
                    </div>
                    <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-5">
                        <div><dt class="text-xs text-slate-500">{{ __('الرقم الموحد') }}</dt><dd>@if ($pr['cr'])<bdi dir="ltr" class="font-mono">{{ $pr['cr'] }}</bdi>@else<span class="badge badge-warn">{{ __('غير مسجّل') }}</span>@endif</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('الرقم الضريبي') }}</dt><dd>@if ($pr['vat'])<bdi dir="ltr" class="font-mono">{{ $pr['vat'] }}</bdi>@else<span class="badge badge-warn">{{ __('غير مسجّل') }}</span>@endif</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('حساب التسوية') }}</dt><dd>@if ($pr['account']){{ $pr['account']['name'] }}<br><bdi dir="ltr" class="font-mono text-xs text-slate-500">{{ $pr['account']['iban'] }}</bdi><br><a href="?tab=accounts" class="badge {{ \App\Models\StorePayoutAccount::STATUSES[$pr['account']['status']][1] }}">{{ __(\App\Models\StorePayoutAccount::STATUSES[$pr['account']['status']][0]) }}</a>@else<span class="badge badge-bad">{{ __('لم يحدده') }}</span>@endif</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('المنتجات المعروضة للبيع') }}</dt><dd class="tabular-nums">{{ $pr['products'] }}</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('الطرق بحساب المنصة') }}</dt><dd>{{ $methods ? collect($methods)->map(fn ($m) => __(\App\Services\StorePayments::METHODS[$m][0]))->join('، ') : '—' }}</dd></div>
                    </dl>
                    @if ($s->payments_reason)<p class="mt-3 rounded-lg bg-slate-100 p-2 text-sm dark:bg-slate-800">{{ __('السبب المُبلغ للتاجر: :reason', ['reason' => $s->payments_reason]) }}</p>@endif
                    <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                        @if (in_array($s->payments_status, ['pending', 'rejected', 'suspended'], true))
                            <form method="POST" action="{{ route('admin.store-payments.review', $s) }}" data-approve>@csrf<input type="hidden" name="action" value="approved"><button class="btn btn-primary !py-1.5 text-sm">{{ $s->payments_status === 'pending' ? __('اعتماد') : __('إعادة الاعتماد') }}</button></form>
                        @endif
                        @if (in_array($s->payments_status, ['pending', 'approved'], true))
                            <form method="POST" action="{{ route('admin.store-payments.review', $s) }}" class="flex min-w-0 flex-1 items-center gap-2" data-{{ $s->payments_status === 'pending' ? 'reject' : 'suspend' }}>@csrf
                                <input type="hidden" name="action" value="{{ $s->payments_status === 'pending' ? 'rejected' : 'suspended' }}">
                                <input name="reason" class="input min-w-0 flex-1 !py-1.5 text-sm" required maxlength="500" placeholder="{{ $s->payments_status === 'pending' ? __('سبب الرفض (يصل التاجر)') : __('سبب الإيقاف (يصل التاجر)') }}" aria-label="{{ __('السبب') }}">
                                <button class="btn btn-ghost border border-rose-300 !py-1.5 text-sm text-rose-700 dark:border-rose-800 dark:text-rose-300" @if ($s->payments_status === 'approved') onclick="return confirm(@js(__('إيقاف الدفع الإلكتروني في هذا المتجر فورًا؟')))" @endif>{{ $s->payments_status === 'pending' ? __('رفض') : __('إيقاف') }}</button>
                            </form>
                        @endif
                    </div>
                    @if ($s->paymentReviews->isNotEmpty())
                        <details class="mt-3 text-sm" data-approval-log>
                            <summary class="cursor-pointer text-slate-500">{{ __('سجل القرارات (:n)', ['n' => $s->paymentReviews->count()]) }}</summary>
                            <ol class="mt-2 space-y-1.5 border-s border-slate-200 ps-4 dark:border-slate-700">
                                @foreach ($s->paymentReviews as $r)
                                    <li><span class="font-medium">{{ __($acts[$r->action] ?? $r->action) }}</span> · <span class="text-slate-500">{{ $r->admin?->name ?? $r->user?->name ?? '—' }} · <bdi>{{ $fmt($r->created_at) }}</bdi></span>@if ($r->reason)<div class="text-slate-600 dark:text-slate-300">{{ $r->reason }}</div>@endif</li>
                                @endforeach
                            </ol>
                        </details>
                    @endif
                </section>
            @empty
                <div class="card py-8 text-center text-sm text-slate-500">{{ $status ? __('لا توجد طلبات اعتماد بهذه الحالة. يرسل التاجر الطلب من «إضافات المتجر» حين يفعّل الدفع الإلكتروني بحساب المنصة.') : __('لا توجد طلبات اعتماد. يرسل التاجر الطلب من «إضافات المتجر» حين يفعّل الدفع الإلكتروني بحساب المنصة.') }}</div>
            @endforelse
        </div>
        <div class="mt-3">{{ $stores->links() }}</div>
    @elseif ($tab === 'payouts')
        <section class="card mt-4 overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('التسوية') }}</th><th>{{ __('المنشأة') }}</th><th>{{ __('الحساب المستلم') }}</th><th class="text-end">{{ __('المدفوعات') }}</th><th class="text-end">{{ __('الرسوم') }}</th><th class="text-end">{{ __('الصافي') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($payouts as $p)
                    <tr class="whitespace-nowrap">
                        <td><a class="font-semibold underline" href="{{ route('admin.store-payments.show', $p) }}"><bdi dir="ltr">{{ $p->number }}</bdi></a><div class="text-xs text-slate-500"><bdi>{{ $fmt($p->created_at) }}</bdi></div></td>
                        <td><a class="underline" href="{{ route('admin.stores.show', $p->establishment) }}">{{ $p->establishment->name }}</a></td>
                        <td class="text-sm">{{ $p->holder }}<div><bdi dir="ltr" class="font-mono text-xs text-slate-500">{{ $p->iban }}</bdi></div></td>
                        <td class="text-end tabular-nums">{{ $f($p->gross) }}</td>
                        <td class="text-end tabular-nums">{{ $f($p->fees) }}@if ((float) $p->shipping)<div class="text-xs text-slate-500">{{ __('شحن :amount', ['amount' => $f($p->shipping)]) }}</div>@endif</td>
                        <td class="text-end font-bold tabular-nums">{{ $f($p->net) }}</td>
                        <td><span class="badge {{ $p->statusBadge() }}">{{ $p->statusLabel() }}</span>@if ($p->reference)<div class="text-xs text-slate-500"><bdi dir="ltr">{{ $p->reference }}</bdi></div>@endif</td>
                        <td class="text-end">
                            @if ($p->status === 'pending')
                                <form method="POST" action="{{ route('admin.store-payments.pay', $p) }}" class="flex items-center justify-end gap-1" data-payout-pay>@csrf
                                    <input name="reference" class="input !w-36 !py-1 text-xs" dir="ltr" required placeholder="{{ __('رقم الحوالة') }}" aria-label="{{ __('رقم الحوالة') }}">
                                    <button class="btn btn-primary !py-1 text-xs">{{ __('تنفيذ') }}</button>
                                </form>
                                <form method="POST" action="{{ route('admin.store-payments.cancel', $p) }}" class="mt-1" onsubmit="return confirm(@js(__('إلغاء التسوية؟ تعود حركاتها إلى الرصيد المتاح.')))">@csrf<button class="text-xs text-rose-600 underline">{{ __('إلغاء') }}</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-row cols="8" compact>{{ __('لا توجد تسويات بعد. تُنشأ كل :day للمنشآت التي لها رصيد متاح وحساب استلام.', ['day' => $days[(int) $settings['payout_weekday']]]) }}</x-empty-row>
                @endforelse
                </tbody>
            </table>
        </section>
        <div class="mt-3">{{ $payouts->links() }}</div>
    @elseif ($tab === 'accounts')
        {{-- حسابات التسوية (TAS-2953): المراجع يطابق الآيبان واسم صاحبه مع الشهادة واسم المنشأة، ثم يعتمد أو يرفض بسبب --}}
        <div class="mt-4 flex flex-wrap items-center gap-2 text-sm" data-account-filter>
            <a href="?tab=accounts" @class(['rounded-full border px-3 py-1', 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' => ! $status, 'border-slate-300 dark:border-slate-700' => $status])>{{ __('الكل') }}</a>
            @foreach (\App\Models\StorePayoutAccount::STATUSES as $k => [$label])
                <a href="?tab=accounts&status={{ $k }}" @class(['rounded-full border px-3 py-1', 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' => $status === $k, 'border-slate-300 dark:border-slate-700' => $status !== $k])>{{ __($label) }}</a>
            @endforeach
            <span class="ms-auto text-xs text-slate-500">{{ __('لا تُنشأ تسوية إلا لحساب معتمد، وتغيير الحساب يعيده إلى المراجعة.') }}</span>
        </div>
        <div class="mt-3 space-y-3" data-accounts>
            @forelse ($accounts as $a)
                <section class="card" data-account="{{ $a->establishment->public_id }}">
                    <div class="flex flex-wrap items-start gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-bold"><a class="hover:underline" href="{{ route('admin.stores.show', $a->establishment) }}">{{ $a->establishment->name }}</a></h2>
                                <span class="badge {{ $a->statusBadge() }}">{{ $a->statusLabel() }}</span>
                            </div>
                            @if ($a->establishment->cr_number)<p class="mt-0.5 text-sm text-slate-500">{{ __('الرقم الموحد') }} <bdi dir="ltr" class="font-mono">{{ $a->establishment->cr_number }}</bdi></p>@endif
                        </div>
                        <p class="text-xs text-slate-500">{{ __('أُرسل في') }} <bdi>{{ $fmt($a->submitted_at) ?? '—' }}</bdi>@if ($a->reviewed_at)<br>{{ __('آخر قرار') }} <bdi>{{ $fmt($a->reviewed_at) }}</bdi>@endif</p>
                    </div>
                    <dl class="mt-3 grid gap-x-8 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-[max-content_1fr_1.5fr_1fr]">
                        <div class="min-w-0"><dt class="text-xs text-slate-500">{{ __('الآيبان') }}</dt><dd><bdi dir="ltr" class="font-mono sm:whitespace-nowrap">{{ $a->ibanFormatted() }}</bdi></dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('البنك') }}</dt><dd>{{ $a->bank_name ? __($a->bank_name) : '—' }}</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('صاحب الحساب') }}</dt><dd>{{ $a->holder }} @if ($a->holderMatches())<span class="badge badge-good">{{ __('يطابق اسم المنشأة') }}</span>@else<span class="badge badge-warn">{{ __('يختلف عن اسم المنشأة') }}</span>@endif</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('شهادة الآيبان') }}</dt><dd>@if ($a->certificate_path)<a data-preview data-preview-title="{{ __('شهادة الآيبان') }}" class="underline" href="{{ route('admin.store-payments.account.certificate', $a->establishment) }}" target="_blank" rel="noopener" data-certificate>{{ __('فتح الشهادة') }}</a>@else<span class="badge badge-warn">{{ __('لم تُرفق') }}</span>@endif</dd></div>
                    </dl>
                    @php $nameOk = $a->bankNameMatches(); @endphp
                    <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-lg border border-slate-200 p-2.5 text-sm dark:border-slate-800" data-verify="{{ $a->verify_status ?? 'none' }}">
                        <span class="badge {{ $a->verifyBadge() }}">{{ $a->verifyLabel(false) }}</span>
                        @if ($a->verify_identity)<span class="text-xs text-slate-500">{{ __('بالرقم') }} <bdi dir="ltr" class="font-mono">{{ $a->verify_identity }}</bdi></span>@endif
                        @if ($a->verify_name)
                            <span class="min-w-0 break-words">{{ __('الاسم لدى البنك:') }} <bdi class="font-medium">{{ $a->verify_name }}</bdi></span>
                            <span class="badge {{ $nameOk ? 'badge-good' : 'badge-warn' }}" data-verify-name="{{ $nameOk ? 1 : 0 }}">{{ $nameOk ? __('يطابق صاحب الحساب') : __('يختلف عن الاسم المكتوب واسم المنشأة') }}</span>
                        @endif
                        @if ($a->verify_bank)<span class="text-xs text-slate-500"><bdi>{{ $a->verify_bank }}</bdi></span>@endif
                        @if ($a->verified_at)<span class="text-xs text-slate-500 tabular-nums"><bdi dir="ltr">{{ $fmt($a->verified_at) }}</bdi></span>@endif
                        @if (\App\Payments\IbanVerification::enabled())
                            <form method="POST" action="{{ route('admin.store-payments.account.verify', $a->establishment) }}" class="ms-auto">@csrf<button class="btn btn-ghost border border-slate-300 !py-1 text-xs dark:border-slate-700" data-reverify>{{ $a->verify_status ? __('إعادة التحقق من البنك') : __('تحقق من البنك') }}</button></form>
                        @endif
                    </div>
                    @if ($a->status === 'rejected' && $a->reason)<p class="mt-3 rounded-lg bg-slate-100 p-2 text-sm dark:bg-slate-800">{{ __('السبب المُبلغ للتاجر: :reason', ['reason' => $a->reason]) }}</p>@endif
                    <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                        @if ($a->status !== 'approved' && $a->verify_status !== 'mismatch')
                            <form method="POST" action="{{ route('admin.store-payments.account', $a->establishment) }}" data-approve-account>@csrf<input type="hidden" name="action" value="approve"><button class="btn btn-primary !py-1.5 text-sm">{{ __('اعتماد الحساب') }}</button></form>
                        @endif
                        @if ($a->status !== 'rejected')
                            <form method="POST" action="{{ route('admin.store-payments.account', $a->establishment) }}" class="flex min-w-0 flex-1 items-center gap-2" data-reject-account>@csrf
                                <input type="hidden" name="action" value="reject">
                                <input name="reason" class="input min-w-0 flex-1 !py-1.5 text-sm" maxlength="300" required placeholder="{{ __('سبب الرفض (يصل إلى التاجر)') }}" aria-label="{{ __('سبب الرفض') }}">
                                <button class="btn btn-ghost shrink-0 border border-slate-300 !py-1.5 text-sm dark:border-slate-700">{{ __('رفض') }}</button>
                            </form>
                        @endif
                    </div>
                </section>
            @empty
                <div class="card text-center text-sm text-slate-500">{{ __('لا توجد حسابات تسوية بعد.') }}</div>
            @endforelse
        </div>
        <div class="mt-3">{{ $accounts->links() }}</div>
    @elseif ($tab === 'wallets')
        <section class="card mt-4 overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('المنشأة') }}</th><th class="text-end">{{ __('معلّق') }}</th><th class="text-end">{{ __('متاح') }}</th><th class="text-end">{{ __('حُوّل') }}</th><th>{{ __('حساب الاستلام') }}</th></tr></thead>
                <tbody>
                @forelse ($wallets as $w)
                    <tr class="whitespace-nowrap">
                        <td><a class="underline" href="{{ route('admin.stores.show', $w['est']) }}">{{ $w['est']->name }}</a></td>
                        <td class="text-end tabular-nums">{{ $f($w['b']['pending']) }}</td>
                        <td class="text-end font-bold tabular-nums">{{ $f($w['b']['available']) }}</td>
                        <td class="text-end tabular-nums">{{ $f($w['b']['paid']) }}</td>
                        <td class="text-sm">@if ($w['account']){{ $w['account']->holder }} <bdi dir="ltr" class="font-mono text-xs text-slate-500">{{ $w['account']->ibanFormatted() }}</bdi> <span class="badge {{ $w['account']->statusBadge() }}">{{ $w['account']->statusLabel() }}</span>@else<span class="badge badge-warn">{{ __('لم يحدده') }}</span>@endif</td>
                    </tr>
                @empty
                    <x-empty-row cols="5" compact>{{ __('لا توجد مدفوعات عبر حساب المنصة بعد.') }}</x-empty-row>
                @endforelse
                </tbody>
            </table>
        </section>
    @elseif ($tab === 'payments')
        <section class="card mt-4 overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('المنشأة') }}</th><th>{{ __('الطلب') }}</th><th>{{ __('الطريقة') }}</th><th>{{ __('الحساب') }}</th><th class="text-end">{{ __('المبلغ') }}</th><th class="text-end">{{ __('الرسوم') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('المرجع') }}</th></tr></thead>
                <tbody>
                @forelse ($payments as $o)
                    <tr class="whitespace-nowrap">
                        <td><bdi>{{ $fmt($o->created_at) }}</bdi></td>
                        <td>{{ $o->establishment?->name }}</td>
                        <td><bdi dir="ltr">{{ $o->order?->number ?? $o->invoice?->number ?? '—' }}</bdi></td>
                        <td>{{ __(\App\Services\StorePayments::label($o)) }}</td>
                        <td>{{ $o->mode === 'own' ? __('حساب المتجر') : __('المنصة') }}</td>
                        <td class="text-end tabular-nums">{{ $f($o->amount) }}@if ((float) $o->refunded_amount > 0)<div class="text-xs text-rose-600">{{ __('مسترد :amount', ['amount' => $f($o->refunded_amount)]) }}</div>@endif</td>
                        <td class="text-end tabular-nums">{{ $f($o->fee) }}</td>
                        <td><span class="badge {{ $o->statusBadge() }}">{{ $o->statusLabel() }}</span></td>
                        <td><bdi dir="ltr" class="font-mono text-xs">{{ $o->merchant_reference }}</bdi></td>
                    </tr>
                @empty
                    <x-empty-row cols="9" compact>{{ __('لا توجد مدفوعات من المتاجر بعد.') }}</x-empty-row>
                @endforelse
                </tbody>
            </table>
        </section>
        <div class="mt-3">{{ $payments->links() }}</div>
    @else
        <form method="POST" action="{{ route('admin.store-payments.update') }}" class="mt-4 grid gap-5 lg:grid-cols-2" data-admin-pay-settings>
            @csrf @method('PUT')
            <section class="card space-y-4">
                <h2 class="font-bold">{{ __('العمولات والتسوية') }}</h2>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div><label class="label" for="sp-cp">{{ __('البطاقات (%)') }}</label><input id="sp-cp" name="card_fee_percent" type="number" step="0.01" min="0" max="20" class="input" dir="ltr" value="{{ $settings['card_fee_percent'] }}" required></div>
                    <div><label class="label" for="sp-cf">{{ __('+ لكل عملية (ر.س)') }}</label><input id="sp-cf" name="card_fee_fixed" type="number" step="0.01" min="0" max="100" class="input" dir="ltr" value="{{ $settings['card_fee_fixed'] }}" required></div>
                    <div><label class="label" for="sp-bp">{{ __('التقسيط (%)') }}</label><input id="sp-bp" name="bnpl_fee_percent" type="number" step="0.01" min="0" max="30" class="input" dir="ltr" value="{{ $settings['bnpl_fee_percent'] }}" required></div>
                    <div><label class="label" for="sp-hd">{{ __('مدة الحجز (أيام)') }}</label><input id="sp-hd" name="hold_days" type="number" min="0" max="60" class="input" dir="ltr" value="{{ $settings['hold_days'] }}" required></div>
                    <div class="sm:col-span-2"><label class="label" for="sp-wd">{{ __('يوم التسوية الأسبوعي') }}</label><select id="sp-wd" name="payout_weekday" class="input">@foreach ($days as $i => $d)<option value="{{ $i }}" @selected((int) $settings['payout_weekday'] === $i)>{{ $d }}</option>@endforeach</select></div>
                </div>
                <p class="text-xs leading-5 text-slate-500">{{ __('الرسوم تُخصم من محفظة المنشأة مع كل دفعة عبر حساب المنصة، وتُرد إن استُرد الطلب. المبلغ يصير متاحًا بعد اكتمال الطلب ومرور مدة الحجز، وتُنشأ التسويات في موعد الدورة التي تختارها كل منشأة (اليوم الأسبوعي أعلاه للدورة الأسبوعية).') }}</p>
                <h3 class="pt-1 text-sm font-bold" id="transfer-fees">{{ __('رسوم تحويل التسوية') }}</h3>
                <div class="grid gap-3 sm:grid-cols-3" data-transfer-fees>
                    <div><label class="label" for="sp-tt">{{ __('حد المبلغ (ر.س)') }}</label><input id="sp-tt" name="transfer_fee_threshold" type="number" step="0.01" min="0" class="input" dir="ltr" value="{{ $settings['transfer_fee_threshold'] }}" required></div>
                    <div><label class="label" for="sp-ts">{{ __('أقل من الحد (ر.س)') }}</label><input id="sp-ts" name="transfer_fee_small" type="number" step="0.01" min="0" max="500" class="input" dir="ltr" value="{{ $settings['transfer_fee_small'] }}" required></div>
                    <div><label class="label" for="sp-tl">{{ __('الحد فأكثر (ر.س)') }}</label><input id="sp-tl" name="transfer_fee_large" type="number" step="0.01" min="0" max="500" class="input" dir="ltr" value="{{ $settings['transfer_fee_large'] }}" required></div>
                    <div class="sm:col-span-2"><label class="label" for="sp-vn">{{ __('الرقم الضريبي للمنصة') }}</label><input id="sp-vn" name="vat_number" class="input font-mono" dir="ltr" inputmode="numeric" maxlength="15" placeholder="3XXXXXXXXXXXXX3" value="{{ old('vat_number', $settings['vat_number']) }}"></div>
                    <div><label class="label" for="sp-vr">{{ __('نسبة الضريبة (%)') }}</label><input id="sp-vr" name="vat_rate" type="number" step="0.01" min="0" max="30" class="input" dir="ltr" value="{{ $settings['vat_rate'] }}" required></div>
                </div>
                <p class="text-xs leading-5 text-slate-500">{{ __('تُخصم من كل تسوية حسب مبلغها، وتظهر في كشفها. تُضاف الضريبة على الرسوم فقط إن أُدخل الرقم الضريبي للمنصة.') }}</p>
            </section>
            <section class="card space-y-4">
                <h2 class="font-bold">{{ __('تابي وتمارا (حساب المنصة)') }}</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="label" for="sp-tb-sk">{{ __('تابي: المفتاح السري') }}</label><input id="sp-tb-sk" name="tabby[secret_key]" type="password" class="input font-mono" dir="ltr" autocomplete="new-password" placeholder="{{ filled($settings['tabby']['secret_key'] ?? null) ? '•••••••• '.__('محفوظ') : 'sk_…' }}"></div>
                    <div><label class="label" for="sp-tb-mc">{{ __('تابي: رمز التاجر') }}</label><input id="sp-tb-mc" name="tabby[merchant_code]" class="input font-mono" dir="ltr" value="{{ $settings['tabby']['merchant_code'] ?? '' }}"></div>
                    <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="tabby[live]" value="0"><input type="checkbox" name="tabby[live]" value="1" @checked($settings['tabby']['live'] ?? false)> {{ __('حساب تابي الحقيقي') }}</label>
                    <div><label class="label" for="sp-tm-t">{{ __('تمارا: رمز الواجهة') }}</label><input id="sp-tm-t" name="tamara[token]" type="password" class="input font-mono" dir="ltr" autocomplete="new-password" placeholder="{{ filled($settings['tamara']['token'] ?? null) ? '•••••••• '.__('محفوظ') : 'eyJ…' }}"></div>
                    <div><label class="label" for="sp-tm-n">{{ __('تمارا: مفتاح الإشعارات') }}</label><input id="sp-tm-n" name="tamara[notification_key]" type="password" class="input font-mono" dir="ltr" autocomplete="new-password" placeholder="{{ filled($settings['tamara']['notification_key'] ?? null) ? '•••••••• '.__('محفوظ') : '' }}"></div>
                    <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="tamara[live]" value="0"><input type="checkbox" name="tamara[live]" value="1" @checked($settings['tamara']['live'] ?? false)> {{ __('حساب تمارا الحقيقي (وإلا بيئة التجربة)') }}</label>
                </div>
                <ul class="list-disc space-y-1 ps-5 text-xs leading-5 text-slate-500">
                    <li>{{ __('البطاقات البنكية ومدى وApple Pay تعمل بحساب HyperPay للمنصة، ومفاتيحه في قسم «HyperPay» أدناه.') }}</li>
                    <li>{{ __('رابط الإشعارات: تابي') }} <bdi dir="ltr" class="font-mono">{{ route('payments.bnpl.notify', 'tabby') }}</bdi>{{ __('، وتمارا') }} <bdi dir="ltr" class="font-mono">{{ route('payments.bnpl.notify', 'tamara') }}</bdi>.</li>
                    <li>{{ __('المفاتيح تُحفظ مشفّرة ولا تُعرض بعد الحفظ. اترك الحقل فارغًا لإبقاء المحفوظ.') }}</li>
                </ul>
            </section>
            <div class="lg:col-span-2 flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
        </form>

        {{-- HyperPay (TAS-2949): مفاتيح حساب المنصة للبطاقات ومدى وApple Pay. المحفوظ هنا يتقدّم على .env، وزر «تحقق» ينشئ صفحة دفع تجريبية --}}
        @php
            $hp = $hyperpay; $sv = $hp['saved'];
            $hpFields = [
                'token' => ['رمز الوصول (Access token)', true, 'OGE4…'],
                'entities.mada' => ['معرّف مدى (Entity ID)', false, ''],
                'entities.card' => ['معرّف البطاقات: فيزا وماستركارد', false, ''],
                'entities.applepay' => ['معرّف Apple Pay', false, ''],
                'entities.default' => ['المعرّف العام (اختياري)', false, ''],
                'recurring_entities.mada' => ['مدى: معرّف الخصم المتكرر (اختياري)', false, ''],
                'recurring_entities.card' => ['البطاقات: معرّف الخصم المتكرر (اختياري)', false, ''],
                'webhook_secret' => ['سر الـ Webhook (hex)', true, ''],
            ];
            $modeNames = ['live' => __('حقيقية'), 'test' => __('تجريبية'), 'simulator' => __('المحاكي')];
            $methodNames = ['mada' => __('مدى'), 'card' => __('البطاقات'), 'applepay' => 'Apple Pay'];
            $check = session('hp_check');
        @endphp
        <section id="hyperpay" class="card mt-5 space-y-4 scroll-mt-20" data-hyperpay>
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="font-bold"><bdi dir="ltr">HyperPay</bdi></h2>
                @foreach ($methodNames as $m => $label)
                    <span class="badge {{ in_array($m, $hp['methods'], true) ? 'badge-good' : 'badge-warn' }}" data-hp-method="{{ $m }}">{{ in_array($m, $hp['methods'], true) ? '✓' : '✗' }} {{ $label }}</span>
                @endforeach
                <span class="text-xs text-slate-500" data-hp-mode="{{ $hp['mode'] }}">{{ __('البيئة: :mode', ['mode' => $modeNames[$hp['mode']] ?? $hp['mode']]) }}</span>
                <form method="POST" action="{{ route('admin.store-payments.hyperpay.check') }}" class="ms-auto">@csrf<button class="btn btn-ghost border border-slate-300 !py-1.5 text-sm dark:border-slate-700" data-hp-check>{{ __('تحقق من المفاتيح') }}</button></form>
            </div>
            @if ($check)
                <ul class="divide-y divide-slate-200 rounded-lg border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800" data-hp-results>
                    @foreach ($check['results'] as $m => $r)
                        <li class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2" data-hp-result="{{ $m }}" data-ok="{{ $r['ok'] ? 1 : 0 }}">
                            <span class="badge {{ $r['ok'] ? 'badge-good' : 'badge-bad' }}">{{ $r['ok'] ? '✓' : '✗' }} {{ $methodNames[$m] ?? $m }}</span>
                            <span class="min-w-0 flex-1 break-words text-xs text-slate-600 dark:text-slate-400"><bdi dir="ltr" class="font-mono">{{ $r['code'] ?? '—' }}</bdi> <bdi dir="ltr">{{ $r['message'] }}</bdi></span>
                        </li>
                    @endforeach
                </ul>
            @endif
            <form method="POST" action="{{ route('admin.store-payments.hyperpay') }}" class="space-y-4" data-hp-form>
                @csrf @method('PUT')
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="label" for="hp-mode">{{ __('البيئة') }}</label>
                        <select id="hp-mode" name="mode" class="input">
                            <option value="" @selected(! $sv['mode'])>{{ __('من إعداد الخادم (:mode)', ['mode' => $modeNames[config('hyperpay.mode')] ?? config('hyperpay.mode')]) }}</option>
                            <option value="test" @selected($sv['mode'] === 'test')>{{ __('تجريبية') }} (eu-test.oppwa.com)</option>
                            <option value="live" @selected($sv['mode'] === 'live')>{{ __('حقيقية') }} (eu-prod.oppwa.com)</option>
                        </select>
                    </div>
                    @foreach ($hpFields as $k => [$label, $secret, $ph])
                        @php $name = str_replace('.', '_', $k); $isSaved = $sv['saved'][$k] ?? false; $fromEnv = ! $isSaved && ($sv['env'][$k] ?? false); @endphp
                        <div data-hp-field="{{ $name }}">
                            <div class="flex items-center justify-between gap-2">
                                <label class="label" for="hp-{{ $name }}">{{ __($label) }}</label>
                                @if ($isSaved)
                                    <label class="flex items-center gap-1 text-xs text-slate-500"><input type="checkbox" name="clear[]" value="{{ $name }}"> {{ __('حذف المحفوظ') }}</label>
                                @elseif ($fromEnv)
                                    <span class="text-xs text-slate-500">{{ __('من إعداد الخادم') }}</span>
                                @endif
                            </div>
                            <input id="hp-{{ $name }}" name="hp[{{ $name }}]" @if ($secret) type="password" autocomplete="new-password" @endif class="input font-mono" dir="ltr"
                                @if ($secret) placeholder="{{ $isSaved ? '•••••••• '.__('محفوظ') : ($fromEnv ? '•••••••• '.__('من إعداد الخادم') : $ph) }}" @else value="{{ old('hp.'.$name, $sv['values'][$k]) }}" placeholder="{{ $fromEnv ? config('hyperpay.'.$k) : '' }}" @endif>
                            @error('hp.'.$name)<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
                <ul class="list-disc space-y-1 ps-5 text-xs leading-5 text-slate-500">
                    <li>{{ __('تُعطيك HyperPay معرّفًا منفصلًا لكل وسيلة. الوسيلة بلا معرّف لا تظهر للعملاء، والبطاقات تستخدم المعرّف العام إن لم يكن لها معرّف خاص.') }}</li>
                    <li>{{ __('الرمز والسر يُحفظان مشفّرين ولا يُعرضان بعد الحفظ. الحقل الفارغ يبقي المحفوظ، وما لم يُحفظ هنا يُؤخذ من إعداد الخادم.') }}</li>
                    <li>{{ __('رابط الـ Webhook في لوحة HyperPay:') }} <bdi dir="ltr" class="font-mono break-all">{{ $hp['webhook'] }}</bdi></li>
                    <li>{{ __('«تحقق من المفاتيح» ينشئ صفحة دفع بريال واحد لكل وسيلة دون أي خصم، فيتأكد أن الرمز والمعرّفات صحيحة في البيئة المختارة. احفظ قبل التحقق.') }}</li>
                </ul>
                <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ مفاتيح HyperPay') }}</button></div>
            </form>
        </section>

        {{-- بوابة دفع لفين (TAS-2851): البيئة وبيانات العميل، واختبار الاتصال، وآخر النداءات برقم Request-Id --}}
        @php
            $lp = $lfeenPayments; $lsv = $lp['saved']; $lpCheck = session('lp_check');
            $lpModes = ['mock' => __('المحاكي بلا اتصال'), 'test' => __('تجريبية'), 'live' => __('حقيقية')];
            $lpFields = [
                'client_id' => [__('معرّف العميل (client_id)'), false, 'cli_test_…'],
                'client_secret' => [__('سر العميل (client_secret)'), true, ''],
                'scope' => [__('الصلاحيات (scope، اختياري)'), false, 'payments.write merchants.write'],
                'base_url' => [__('رابط الـ API (اختياري)'), false, $lp['base_url']],
                'webhook_secret' => [__('سر توقيع الإشعارات (webhook secret)'), true, ''],
            ];
        @endphp
        <section id="lfeen-payments" class="card mt-5 space-y-4 scroll-mt-20" data-lfeen-payments="{{ $lp['mode'] }}">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="font-bold">{{ __('بوابة دفع لفين') }}</h2>
                <span class="badge {{ $lp['configured'] ? 'badge-good' : 'badge-warn' }}" data-lp-configured="{{ $lp['configured'] ? 1 : 0 }}">{{ $lp['configured'] ? __('مكتمل الإعداد') : __('ينقصه معرّف العميل أو سره') }}</span>
                <span class="text-xs text-slate-500">{{ __('البيئة: :mode', ['mode' => $lpModes[$lp['mode']]]) }}</span>
                <span class="badge {{ $lp['routing'] ? 'badge-good' : '' }}" data-lp-routing="{{ $lp['routing'] ? 1 : 0 }}">{{ $lp['routing'] ? __('تحصيل المدفوعات عبر لفين مفعّل') : __('التحصيل عبر لفين موقوف') }}</span>
                @if ($lp['token_expires_at'])
                    <span class="text-xs text-slate-500" data-lp-token>{{ __('التوكن صالح حتى :time', ['time' => \Illuminate\Support\Carbon::createFromTimestamp($lp['token_expires_at'])->timezone(config('app.display_timezone'))->format('H:i')]) }}</span>
                @endif
                <form method="POST" action="{{ route('admin.store-payments.lfeen-payments.check') }}" class="ms-auto">@csrf<button class="btn btn-ghost border border-slate-300 !py-1.5 text-sm dark:border-slate-700" data-lp-check>{{ __('اختبار الاتصال') }}</button></form>
            </div>
            @if ($lpCheck)
                <div class="rounded-lg border border-slate-200 px-3 py-2 text-sm dark:border-slate-800" data-lp-result="{{ $lpCheck['ok'] ? 1 : 0 }}">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span class="badge {{ $lpCheck['ok'] ? 'badge-good' : 'badge-bad' }}">{{ $lpCheck['ok'] ? '✓ '.__('متصل') : '✗ '.__('غير متصل') }}</span>
                        @if ($lpCheck['ok'])
                            <span><bdi>{{ $lpCheck['client']['name'] ?? '' }}</bdi> · <bdi dir="ltr" class="font-mono text-xs">{{ $lpCheck['client']['client_id'] ?? $lpCheck['client']['id'] ?? '' }}</bdi></span>
                        @else
                            <span class="min-w-0 flex-1 break-words text-xs text-slate-600 dark:text-slate-400"><bdi dir="ltr" class="font-mono">{{ $lpCheck['code'] }}</bdi> <bdi dir="ltr">{{ $lpCheck['message'] }}</bdi>@if (! empty($lpCheck['retry_after'])) · {{ __('أعد المحاولة بعد :s ثانية', ['s' => $lpCheck['retry_after']]) }}@endif</span>
                        @endif
                        <span class="ms-auto text-xs text-slate-500"><bdi dir="ltr">{{ $lpCheck['ms'] }} ms</bdi></span>
                    </div>
                    @if ($lpCheck['ok'] && $lp['production'] && ($lpCheck['client']['livemode'] ?? null) === false)
                        <p class="mt-1 text-xs text-amber-700 dark:text-amber-300" data-lp-livemode>{{ __('بيانات العميل هذه تجريبية (livemode=false) والنظام يعمل في بيئة الإنتاج، فلن يُحصَّل أي مال حقيقي. أدخل بيانات لفين الحقيقية (cli_live_).') }}</p>
                    @endif
                    @if ($lpCheck['ok'] && ! empty($lpCheck['client']['scopes']))
                        <div class="mt-1 flex flex-wrap gap-1">@foreach ($lpCheck['client']['scopes'] as $sc)<span class="badge font-mono" dir="ltr">{{ $sc }}</span>@endforeach</div>
                    @endif
                    @if ($lpCheck['request_id'])
                        <div class="mt-1 text-xs text-slate-500"><bdi dir="ltr">Request-Id:</bdi> <bdi dir="ltr" class="font-mono select-all break-all">{{ $lpCheck['request_id'] }}</bdi></div>
                    @endif
                </div>
            @endif
            <form method="POST" action="{{ route('admin.store-payments.lfeen-payments') }}" class="space-y-4" data-lp-form>
                @csrf @method('PUT')
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="label" for="lp-mode">{{ __('البيئة') }}</label>
                        <select id="lp-mode" name="mode" class="input">
                            <option value="" @selected(! $lsv['mode'])>{{ __('من إعداد الخادم (:mode)', ['mode' => $lpModes[config('lfeenpay.mode')] ?? config('lfeenpay.mode')]) }}</option>
                            @foreach ($lpModes as $m => $label)
                                <option value="{{ $m }}" @selected($lsv['mode'] === $m)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('mode')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    @foreach ($lpFields as $k => [$label, $secret, $ph])
                        @php $isSaved = $lsv['saved'][$k] ?? false; $fromEnv = ! $isSaved && ($lsv['env'][$k] ?? false); @endphp
                        <div data-lp-field="{{ $k }}">
                            <div class="flex items-center justify-between gap-2">
                                <label class="label" for="lp-{{ $k }}">{{ $label }}</label>
                                @if ($isSaved)
                                    <label class="flex items-center gap-1 text-xs text-slate-500"><input type="checkbox" name="clear[]" value="{{ $k }}"> {{ __('حذف المحفوظ') }}</label>
                                @elseif ($fromEnv)
                                    <span class="text-xs text-slate-500">{{ __('من إعداد الخادم') }}</span>
                                @endif
                            </div>
                            <input id="lp-{{ $k }}" name="lp[{{ $k }}]" @if ($secret) type="password" autocomplete="new-password" @endif class="input font-mono placeholder:font-sans" dir="ltr"
                                @if ($secret) placeholder="{{ $isSaved ? '•••••••• '.__('محفوظ').($lsv['fingerprint'] ? ' · '.$lsv['fingerprint'] : '') : ($fromEnv ? '•••••••• '.__('من إعداد الخادم') : ($lp['mode'] === 'mock' ? __('بيانات المحاكي') : '')) }}" @else value="{{ old('lp.'.$k, $lsv['values'][$k]) }}" placeholder="{{ $k === 'client_id' && $lp['mode'] === 'mock' && ! $isSaved ? $lp['client_id'] : $ph }}" @endif>
                            @error('lp.'.$k)<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
                <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800" data-lp-route>
                    <input type="hidden" name="route" value="0">
                    <label class="flex items-start gap-3 text-sm">
                        <input type="checkbox" name="route" value="1" class="mt-1 size-4 accent-slate-900 dark:accent-white" @checked(old('route', $lsv['route']))>
                        <span class="min-w-0"><b>{{ __('تحصيل مدفوعات المتاجر عبر بوابة لفين') }}</b>
                            <span class="mt-0.5 block text-xs leading-5 text-slate-500">{{ __('يمر الدفع بالبطاقات وApple Pay وتابي وتمارا عبر لفين لكل منشأة مفعّلة لديها بالطريقة نفسها، ويُحوَّل العميل إلى صفحة لفين ثم «جارٍ التأكيد»، ولا تصدر الفاتورة إلا بعد نجاح الدفع. المنشآت غير المفعّلة والحسابات الخاصة تبقى كما هي.') }}</span>
                            @if ($lp['production'] && $lp['mode'] === 'mock')<span class="mt-1 block text-xs text-amber-700 dark:text-amber-300">{{ __('في بيئة الإنتاج لا يُوجَّه دفع العملاء إلى المحاكي.') }}</span>@endif
                        </span>
                    </label>
                    @error('route')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <ul class="list-disc space-y-1 ps-5 text-xs leading-5 text-slate-500">
                    <li>{{ __('المحاكي يعمل داخل النظام بعقد لفين نفسه دون اتصال بالشبكة، ببيانات دخول ثابتة، حتى تُفتح بيئة التجربة لدى لفين.') }}</li>
                    <li>{{ __('السر يُحفظ مشفّرًا بمفتاح مستقل عن مفتاح التطبيق ولا يُعرض بعد الحفظ، وتظهر بصمته فقط. تغيير البيئة أو العميل أو السر يطلب توكنًا جديدًا تلقائيًا.') }}</li>
                    <li>{{ __('التوكن يُجدَّد قبل انتهائه بدقيقتين، وإذا رفضه لفين يُطلب توكن جديد مرة واحدة. ولكل نداء رقم Request-Id يظهر أدناه، فأرسله لفريق لفين عند أي مشكلة.') }}</li>
                </ul>
                <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ إعداد بوابة لفين') }}</button></div>
            </form>
            {{-- رابط الإشعارات لدى لفين (TAS-3040): التسجيل يعطي سر التوقيع فيُحفظ مشفّرًا فورًا، وتبديل السر، وإشعار تجريبي (webhook.ping) --}}
            @php $wh = $lp['webhook']; @endphp
            <div id="lfeen-webhook" class="scroll-mt-20 space-y-2 rounded-xl border border-slate-200 p-4 dark:border-slate-800" data-lp-webhook-endpoint="{{ ($wh['enabled'] ?? false) ? 1 : 0 }}">
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-sm font-semibold">{{ __('رابط الإشعارات') }}</h3>
                    @if ($wh !== null)
                        @php $current = ($wh['url'] ?? null) === $lp['webhook_url']; @endphp
                        <span class="badge {{ ($wh['enabled'] ?? false) && $current ? 'badge-good' : 'badge-warn' }}">{{ ! ($wh['url'] ?? null) ? __('غير مسجّل') : ($current ? __('مسجّل') : __('مسجّل برابط آخر')) }}</span>
                    @endif
                </div>
                <p class="text-xs text-slate-500">{{ __('يرسل لفين إلى هذا الرابط نتيجة كل دفعة واسترداد. عند التسجيل يعطي لفين سر التوقيع مرة واحدة فيُحفظ مشفّرًا فورًا.') }}</p>
                <div class="flex flex-wrap items-center gap-1.5 text-xs text-slate-500"><span>{{ __('رابط النظام:') }}</span><bdi dir="ltr" class="select-all break-all font-mono">{{ $lp['webhook_url'] }}</bdi></div>
                @if ($wh === null)
                    <p class="text-sm text-slate-500">{{ $lp['configured'] ? __('تعذّرت قراءة رابط الإشعارات من لفين الآن.') : __('أكمل إعداد العميل أولًا.') }}</p>
                @else
                    <dl class="grid gap-x-4 gap-y-1 text-xs sm:grid-cols-[auto_1fr]">
                        @if ($wh['url'] ?? null)<dt class="text-slate-500">{{ __('المسجّل لدى لفين') }}</dt><dd><bdi dir="ltr" class="break-all font-mono">{{ $wh['url'] }}</bdi></dd>@endif
                        @if ($wh['secret_hint'] ?? null)<dt class="text-slate-500">{{ __('السر') }}</dt><dd><bdi dir="ltr" class="font-mono">{{ $wh['secret_hint'] }}</bdi> · {{ $lsv['saved']['webhook_secret'] ?? false ? __('محفوظ هنا') : __('غير محفوظ هنا') }}</dd>@endif
                        @if ($wh['previous_secret_expires_at'] ?? null)<dt class="text-slate-500">{{ __('السر السابق مقبول حتى') }}</dt><dd>{{ \Illuminate\Support\Carbon::parse($wh['previous_secret_expires_at'])->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</dd>@endif
                    </dl>
                    <div class="flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('admin.store-payments.lfeen-payments.webhook') }}">@csrf<input type="hidden" name="action" value="register"><button class="btn btn-primary !py-1.5 text-sm" data-lp-wh="register">{{ ($wh['url'] ?? null) === $lp['webhook_url'] ? __('إعادة التسجيل') : __('تسجيل الرابط لدى لفين') }}</button></form>
                        @if ($wh['url'] ?? null)
                            <form method="POST" action="{{ route('admin.store-payments.lfeen-payments.webhook') }}" onsubmit="return confirm(@js(__('يُصدر لفين سرًا جديدًا ويبقى السابق مقبولًا مدة قصيرة. متابعة؟')))">@csrf<input type="hidden" name="action" value="rotate"><button class="btn btn-ghost border border-slate-300 !py-1.5 text-sm dark:border-slate-700" data-lp-wh="rotate">{{ __('تبديل السر') }}</button></form>
                            <form method="POST" action="{{ route('admin.store-payments.lfeen-payments.webhook') }}">@csrf<input type="hidden" name="action" value="test"><button class="btn btn-ghost border border-slate-300 !py-1.5 text-sm dark:border-slate-700" data-lp-wh="test">{{ __('إشعار تجريبي') }}</button></form>
                        @endif
                    </div>
                @endif
            </div>
            {{-- نطاقات المنصة لدى لفين (TAS-2851): يعود إليها العميل بعد الدفع، وتعمل بعد تفعيل لفين لها --}}
            <div id="lfeen-domains" class="scroll-mt-20 space-y-2 rounded-xl border border-slate-200 p-4 dark:border-slate-800" data-lp-domains>
                <h3 class="text-sm font-semibold">{{ __('نطاقات المنصة') }}</h3>
                <p class="text-xs text-slate-500">{{ __('النطاقات التي يعود إليها العميل بعد الدفع لكل المتاجر، مثل نطاق النظام ونطاقات المتاجر الفرعية. يفعّلها فريق لفين بعد المراجعة.') }}</p>
                @if ($lp['domains'] === null)
                    <p class="text-sm text-slate-500">{{ $lp['configured'] ? __('تعذّرت قراءة النطاقات من لفين الآن.') : __('أكمل إعداد العميل أولًا.') }}</p>
                @else
                    <ul class="divide-y divide-slate-200 rounded-lg border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800">
                        @forelse ($lp['domains'] as $rd)
                            <li class="flex items-center justify-between gap-2 px-3 py-2">
                                <bdi dir="ltr" class="min-w-0 truncate font-mono">{{ $rd['domain'] }}</bdi>
                                <span class="flex items-center gap-2">
                                    <span class="badge {{ ($rd['status'] ?? '') === 'active' ? 'badge-good' : 'badge-warn' }}">{{ ($rd['status'] ?? '') === 'active' ? __('يعمل') : __('بانتظار لفين') }}</span>
                                    <form method="POST" action="{{ route('admin.store-payments.lfeen-payments.domains.destroy', $rd['id']) }}" onsubmit="return confirm(@js(__('حذف هذا النطاق من نطاقات الرجوع؟')))">@csrf @method('DELETE')<button class="text-xs text-rose-700 hover:underline dark:text-rose-300">{{ __('حذف') }}</button></form>
                                </span>
                            </li>
                        @empty
                            <li class="px-3 py-2 text-slate-500">{{ __('لم يُسجَّل نطاق بعد.') }}</li>
                        @endforelse
                    </ul>
                    <form method="POST" action="{{ route('admin.store-payments.lfeen-payments.domains.store') }}" class="flex flex-wrap items-end gap-2">
                        @csrf
                        <div class="min-w-0 flex-1"><label class="label" for="lp-pdomain">{{ __('إضافة نطاق') }}</label><input id="lp-pdomain" name="domain" dir="ltr" class="input" value="{{ parse_url(config('app.url'), PHP_URL_HOST) }}" maxlength="253" required></div>
                        <button class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('إضافة') }}</button>
                    </form>
                @endif
            </div>

            @if ($lp['merchants']->isNotEmpty())
                <div class="space-y-2" data-lp-merchants>
                    <h3 class="text-sm font-semibold">{{ __('المنشآت المسجلة في هذه البيئة') }}</h3>
                    <ul class="divide-y divide-slate-200 rounded-lg border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800">
                        @foreach ($lp['merchants'] as $lm)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                                <a href="{{ route('admin.stores.show', $lm->establishment) }}#lfeen-merchant" class="min-w-0 truncate hover:underline">{{ $lm->establishment?->name }}</a>
                                <span class="flex items-center gap-2"><bdi dir="ltr" class="hidden font-mono text-xs text-slate-500 sm:inline">{{ $lm->merchant_id }}</bdi>@if ($lm->documentsDue())<span class="badge badge-warn">{{ __('مستندات ناقصة: :n', ['n' => count($lm->documentsDue())]) }}</span>@endif<span class="badge {{ $lm->statusBadge() }}">{{ $lm->statusLabel() }}</span></span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($lp['calls']->isNotEmpty())
                <div class="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-800" data-lp-calls>
                    <table class="w-full text-xs">
                        <thead class="text-slate-500"><tr class="text-start"><th class="px-3 py-1.5 text-start">{{ __('الوقت') }}</th><th class="px-3 py-1.5 text-start">{{ __('النداء') }}</th><th class="px-3 py-1.5 text-start">{{ __('النتيجة') }}</th><th class="hidden px-3 py-1.5 text-start sm:table-cell">Request-Id</th></tr></thead>
                        <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                            @foreach ($lp['calls'] as $c)
                                <tr>
                                    <td class="whitespace-nowrap px-3 py-1.5"><bdi dir="ltr">{{ $c->created_at?->timezone(config('app.display_timezone'))->format('H:i:s') }}</bdi></td>
                                    <td class="px-3 py-1.5 font-mono sm:whitespace-nowrap"><bdi dir="ltr" class="break-all sm:whitespace-nowrap sm:break-normal">{{ $c->method }} {{ $c->path }}</bdi><div class="whitespace-normal break-all text-[11px] text-slate-500 sm:hidden"><bdi dir="ltr" class="select-all">{{ $c->request_id }}</bdi></div></td>
                                    <td class="whitespace-nowrap px-3 py-1.5"><span class="badge {{ $c->status && $c->status < 400 ? 'badge-good' : 'badge-bad' }}"><bdi dir="ltr">{{ $c->status ?? '—' }}{{ $c->code ? ' '.$c->code : '' }}</bdi></span> <span class="hidden text-slate-500 sm:inline"><bdi dir="ltr">{{ $c->duration_ms }} ms</bdi></span></td>
                                    <td class="hidden whitespace-nowrap px-3 py-1.5 font-mono sm:table-cell"><bdi dir="ltr" class="select-all">{{ $c->request_id }}</bdi></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- التحقق من الآيبان عند البنك (TAS-2960): مزوّد vIBAN كما في إقامتك. يُسأل البنك قبل إرسال حساب التسوية للمراجعة --}}
        @php
            $iv = $ibanVerify; $ivCheck = session('iv_check');
            $ivModes = ['off' => __('متوقف: مراجعة الشهادة يدويًا'), 'live' => __('حقيقي (المزوّد)'), 'mock' => __('تجريبي: نجاح دائم')];
            $ivFields = ['base_url' => [__('رابط المزوّد'), false, 'https://…'], 'endpoint' => [__('مسار التحقق'), false, '/api/validate'], 'app_id' => ['App ID', false, ''], 'app_key' => ['App Key', true, '']];
        @endphp
        <section id="iban-verify" class="card mt-5 space-y-4 scroll-mt-20" data-iban-verify="{{ $iv['mode'] }}">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="font-bold">{{ __('التحقق من الآيبان') }} <bdi dir="ltr" class="text-sm font-normal text-slate-500">vIBAN</bdi></h2>
                <span class="badge {{ $iv['enabled'] ? 'badge-good' : 'badge-warn' }}" data-iv-enabled="{{ $iv['enabled'] ? 1 : 0 }}">{{ $iv['enabled'] ? '✓ '.__('مفعّل') : '✗ '.__('غير مفعّل') }}</span>
                <span class="text-xs text-slate-500">{{ __('البيئة: :mode', ['mode' => $ivModes[$iv['mode']]]) }}</span>
            </div>
            <p class="text-sm text-slate-600 dark:text-slate-400">{{ __('قبل إرسال حساب التسوية للمراجعة يُسأل البنك أن الآيبان يخص المنشأة برقمها الموحد (أو برقم هوية صاحب وثيقة العمل الحر)، ويعيد اسم صاحب الحساب. الآيبان الذي يرفضه البنك لا يُرسل، وإذا لم تستجب الخدمة يُرسل الحساب «لم يُتحقق آليًا» وتُعيد التحقق منه في «حسابات التسوية».') }}</p>
            <form method="POST" action="{{ route('admin.store-payments.iban-verification') }}" class="space-y-4" data-iv-form>@csrf @method('PUT')
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="label" for="iv-mode">{{ __('البيئة') }}</label>
                        <select id="iv-mode" name="mode" class="input">
                            <option value="" @selected(! $iv['mode_saved'])>{{ __('من إعداد الخادم (:mode)', ['mode' => $ivModes[config('iban.mode')] ?? config('iban.mode')]) }}</option>
                            @foreach ($ivModes as $k => $label)
                                @continue($k === 'mock' && $iv['production'])
                                <option value="{{ $k }}" @selected($iv['mode_saved'] === $k)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('mode')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    @foreach ($ivFields as $k => [$label, $secret, $ph])
                        @php $isSaved = $iv['saved'][$k] ?? false; $fromEnv = $iv['env'][$k] ?? false; @endphp
                        <div class="min-w-0">
                            <div class="flex items-center justify-between gap-2">
                                <label class="label" for="iv-{{ $k }}">{{ $label }}</label>
                                @if (! $isSaved && $fromEnv)<span class="text-xs text-slate-500">{{ __('من إعداد الخادم') }}</span>@endif
                            </div>
                            <input id="iv-{{ $k }}" name="iv[{{ $k }}]" @if ($secret) type="password" autocomplete="new-password" @endif class="input font-mono" dir="ltr"
                                @if ($secret) placeholder="{{ $isSaved ? '•••••••• '.__('محفوظ') : ($fromEnv ? '•••••••• '.__('من إعداد الخادم') : '') }}" @else value="{{ old('iv.'.$k, $iv['values'][$k]) }}" placeholder="{{ $fromEnv ? config('iban.'.$k) : $ph }}" @endif>
                            @error('iv.'.$k)<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
                <ul class="list-disc space-y-1 ps-5 text-xs leading-5 text-slate-500">
                    <li>{{ __('المفتاح يُحفظ مشفّرًا ولا يُعرض بعد الحفظ. الحقل الفارغ يبقي المحفوظ، وما لم يُحفظ هنا يُؤخذ من إعداد الخادم.') }}</li>
                    <li>{{ __('لكل منشأة :n محاولات تحقق في الساعة، لأن كل محاولة طلب مدفوع عند المزوّد.', ['n' => config('iban.attempts_per_hour')]) }}</li>
                </ul>
                <div class="flex flex-wrap items-center justify-end gap-3">
                    @if ($iv['saved'])<label class="flex items-center gap-1 text-xs text-slate-500"><input type="checkbox" name="clear" value="1"> {{ __('حذف المحفوظ والعودة إلى إعداد الخادم') }}</label>@endif
                    <button class="btn btn-primary">{{ __('حفظ إعداد التحقق') }}</button>
                </div>
            </form>
            <form method="POST" action="{{ route('admin.store-payments.iban-verification.test') }}" class="grid items-end gap-3 border-t border-slate-200 pt-4 sm:grid-cols-[1fr_12rem_auto] dark:border-slate-800" data-iv-test>@csrf
                <div class="min-w-0">
                    <label class="label" for="iv-t-iban">{{ __('تحقق تجريبي: الآيبان') }}</label>
                    <input id="iv-t-iban" name="iban" class="input font-mono" dir="ltr" required maxlength="40" value="{{ old('iban') }}" placeholder="SA00 0000 0000 0000 0000 0000">
                    @error('iban')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="iv-t-id">{{ __('الرقم الموحد أو رقم الهوية') }}</label>
                    <input id="iv-t-id" name="identity" class="input font-mono" dir="ltr" required inputmode="numeric" maxlength="12" value="{{ old('identity') }}" placeholder="7000000000">
                    @error('identity')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <button class="btn btn-ghost border border-slate-300 dark:border-slate-700" @disabled(! $iv['enabled'])>{{ __('تحقق') }}</button>
            </form>
            @if ($ivCheck)
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-slate-200 p-2.5 text-sm dark:border-slate-800" data-iv-result="{{ $ivCheck['status'] }}">
                    <span class="badge {{ \App\Models\StorePayoutAccount::VERIFY[$ivCheck['status']][2] }}">{{ __(\App\Models\StorePayoutAccount::VERIFY[$ivCheck['status']][1]) }}</span>
                    <bdi dir="ltr" class="font-mono text-xs">{{ \App\Support\Iban::format($ivCheck['iban']) }}</bdi>
                    @if ($ivCheck['name'])<span>{{ __('الاسم لدى البنك:') }} <bdi class="font-medium">{{ $ivCheck['name'] }}</bdi></span>@endif
                    @if ($ivCheck['bank'] || $ivCheck['bank_local'])<span class="text-xs text-slate-500">{{ $ivCheck['bank'] ?: __($ivCheck['bank_local']) }}</span>@endif
                    @if ($ivCheck['note'])<span class="text-xs text-slate-500"><bdi dir="ltr">{{ $ivCheck['note'] }}</bdi></span>@endif
                </div>
            @endif
        </section>

        {{-- Apple Pay (TAS-2815): ملف توثيق النطاق من HyperPay يُقدَّم على كل النطاقات، وقائمة النطاقات لتسجيلها --}}
        @php $ap = $applePay; $file = $ap['file']; @endphp
        <section class="card mt-5 space-y-4" data-apple-pay>
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="font-bold"><bdi dir="ltr">Apple Pay</bdi></h2>
                @foreach ([[__('بوابة HyperPay'), $ap['gateway']], [__('معرّف Apple Pay في البوابة'), $ap['entity']], [__('ملف توثيق النطاق'), filled($file['domain_file'] ?? null)]] as [$label, $ok])
                    <span class="badge {{ $ok ? 'badge-good' : 'badge-warn' }}" data-ap-check="{{ $ok ? 'ok' : 'missing' }}">{{ $ok ? '✓' : '✗' }} {{ $label }}</span>
                @endforeach
                <span class="text-xs text-slate-500">{{ __('البيئة: :mode', ['mode' => $modeNames[$ap['mode']] ?? $ap['mode']]) }}</span>
            </div>
            <div class="grid gap-5 lg:grid-cols-2">
                <div class="space-y-3">
                    <form method="POST" action="{{ route('admin.store-payments.apple-pay') }}" enctype="multipart/form-data" class="space-y-3" data-ap-upload>
                        @csrf @method('PUT')
                        <div>
                            <label class="label" for="ap-file">{{ __('ملف توثيق النطاق') }}</label>
                            <input id="ap-file" name="domain_file" type="file" class="input" required>
                            @error('domain_file')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                        </div>
                        @if (filled($file['domain_file'] ?? null))
                            <p class="text-xs text-slate-500" data-ap-file>{{ __('المحفوظ:') }} <bdi dir="ltr" class="font-mono">{{ $file['name'] ?? 'apple-developer-merchantid-domain-association' }}</bdi>{{ __('، رُفع :at.', ['at' => \Illuminate\Support\Carbon::parse($file['uploaded_at'])->timezone('Asia/Riyadh')->format('Y-m-d H:i')]) }}</p>
                        @endif
                        <div class="flex flex-wrap justify-end gap-2">
                            <button class="btn btn-primary">{{ __('رفع الملف') }}</button>
                        </div>
                    </form>
                    @if (filled($file['domain_file'] ?? null))
                        <form method="POST" action="{{ route('admin.store-payments.apple-pay') }}" class="flex justify-end" onsubmit="return confirm(@js(__('حذف ملف التوثيق؟ يتوقف Apple Pay على النطاقات الجديدة.')))">@csrf @method('PUT')<input type="hidden" name="remove" value="1"><button class="text-xs text-rose-600 underline">{{ __('حذف الملف') }}</button></form>
                    @endif
                    <ol class="list-decimal space-y-1 ps-5 text-xs leading-5 text-slate-500">
                        <li>{{ __('يُفعَّل Apple Pay في حساب HyperPay، ويُضبط معرّفه في قسم «HyperPay» أعلاه مع الرمز ومعرّفات مدى والبطاقات.') }}</li>
                        <li>{{ __('يُرفع هنا ملف التوثيق الذي يعطيه HyperPay، فيُقدَّم على') }} <bdi dir="ltr" class="font-mono">/.well-known/apple-developer-merchantid-domain-association</bdi> {{ __('في كل نطاق.') }}</li>
                        <li>{{ __('تُرسل النطاقات المقابلة إلى HyperPay ليسجلها لدى Apple. وكل نطاق جديد توثقه منشأة يظهر في القائمة ويحتاج تسجيلًا.') }}</li>
                    </ol>
                </div>
                <div>
                    <h3 class="mb-2 text-sm font-semibold">{{ __('النطاقات التي يظهر فيها زر Apple Pay (:n)', ['n' => count($ap['domains'])]) }}</h3>
                    <ul class="divide-y divide-slate-200 rounded-lg border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800" data-ap-domains>
                        @forelse ($ap['domains'] as $d)
                            <li class="flex items-center justify-between gap-3 px-3 py-2">
                                <a href="https://{{ $d['domain'] }}/.well-known/apple-developer-merchantid-domain-association" target="_blank" rel="noopener" class="truncate font-mono underline-offset-2 hover:underline" dir="ltr">{{ $d['domain'] }}</a>
                                <span class="shrink-0 text-xs text-slate-500">{{ $d['owner'] ?? __('المنصة') }}</span>
                            </li>
                        @empty
                            <li class="px-3 py-4 text-center text-xs text-slate-500">{{ __('لا توجد نطاقات بعد: نطاق المنصة يُضبط في APP_URL وPOS_MAIN_HOSTS، ونطاقات المنشآت تظهر بعد توثيقها.') }}</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </section>
    @endif
</x-layouts.admin>
