<x-layouts.admin title="مدفوعات المتاجر" subtitle="مدفوعات عملاء المتاجر الإلكترونية عبر حساب المنصة (البطاقات البنكية ومزودو التقسيط): المحافظ، والتسويات المستحقة وتنفيذها، والعمولات.">
    @php
        $fmt = fn ($d) => $d?->timezone(config('app.display_timezone'))->format('Y-m-d H:i');
        $f = fn ($v) => number_format((float) $v, 2);
        $days = array_map(fn ($d) => __($d), ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت']);
    @endphp
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-admin-pay-stats>
        <div class="card"><p class="text-sm text-slate-500">{{ __('معلّق في المحافظ') }}</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($totals['pending']) }}</bdi> <x-sar /></p><p class="mt-1 text-xs text-slate-500">{{ __('طلبات لم تكتمل أو في مدة الحجز (:n أيام)', ['n' => $settings['hold_days']]) }}</p></div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('متاح للتسوية') }}</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($totals['available']) }}</bdi> <x-sar /></p><p class="mt-1 text-xs text-slate-500">{{ __('يوم التسوية: :day', ['day' => $days[(int) $settings['payout_weekday']]]) }}</p></div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('تسويات مستحقة') }}</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($totals['due']) }}</bdi> <x-sar /></p><p class="mt-1 text-xs text-slate-500">{{ __('حوّلها بنكيًا ثم سجّل رقم الحوالة') }}</p></div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('رسوم المنصة') }}</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($totals['fees']) }}</bdi> <x-sar /></p><p class="mt-1 text-xs text-slate-500">{{ \App\Services\StorePayments::feeSummary() }}</p></div>
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-2" role="tablist">
        @foreach (\App\Http\Controllers\Admin\StorePaymentController::TABS as $k => $label)
            <a href="?tab={{ $k }}" role="tab" aria-selected="{{ $tab === $k ? 'true' : 'false' }}" @class(['btn !py-1.5 text-sm', 'btn-primary' => $tab === $k, 'btn-ghost' => $tab !== $k])>{{ __($label) }}@if ($k === 'approvals' && $pendingCount)<span class="ms-1.5 rounded-full bg-amber-500 px-1.5 text-xs font-bold text-white" data-approvals-count>{{ $pendingCount }}</span>@endif @if ($k === 'accounts' && $accountsPending)<span class="ms-1.5 rounded-full bg-amber-500 px-1.5 text-xs font-bold text-white" data-accounts-count>{{ $accountsPending }}</span>@endif @if ($k === 'manual' && $manualPending)<span class="ms-1.5 rounded-full bg-amber-500 px-1.5 text-xs font-bold text-white" data-manual-count>{{ $manualPending }}</span>@endif</a>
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
            <span class="ms-auto text-xs text-slate-500">{{ __('الدفع بحساب المنصة يعمل تلقائيًا حين تكتمل بيانات المتجر، وتراجعه هنا لاحقًا: اعتمده أو أوقفه بسبب.') }}</span>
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
                                @if (\App\Platform\PaymentEnv::kind($s->establishment) === 'test')<span class="badge badge-warn" data-test-account>{{ __('حساب تجريبي') }}</span>@endif
                            </div>
                            <p class="mt-0.5 text-sm text-slate-500"><a class="underline" href="{{ route('admin.stores.show', $s->establishment) }}">{{ $s->establishment->name }}</a> · <a class="underline" href="{{ $pr['url'] }}" target="_blank" rel="noopener"><bdi dir="ltr">{{ preg_replace('#^https?://#', '', $pr['url']) }}</bdi></a></p>
                        </div>
                        <p class="text-xs text-slate-500">{{ $s->payments_status === 'pending' ? __('طلب في') : __('بدأ في') }} <bdi>{{ $fmt($s->payments_requested_at) ?? '—' }}</bdi>@if ($s->payments_reviewed_at)<br>{{ __('آخر قرار') }} <bdi>{{ $fmt($s->payments_reviewed_at) }}</bdi>@endif</p>
                    </div>
                    <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-5">
                        <div><dt class="text-xs text-slate-500">{{ __('الرقم الموحد') }}</dt><dd>@if ($pr['cr'])<bdi dir="ltr" class="font-mono">{{ $pr['cr'] }}</bdi>@else<span class="badge badge-warn">{{ __('غير مسجّل') }}</span>@endif</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('الرقم الضريبي') }}</dt><dd>@if ($pr['vat'])<bdi dir="ltr" class="font-mono">{{ $pr['vat'] }}</bdi>@else<span class="badge badge-warn">{{ __('غير مسجّل') }}</span>@endif</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('حساب التسوية') }}</dt><dd>@if ($pr['account']){{ $pr['account']['name'] }}<br><bdi dir="ltr" class="font-mono text-xs text-slate-500">{{ $pr['account']['iban'] }}</bdi><br><a href="?tab=accounts" class="badge {{ \App\Models\StorePayoutAccount::STATUSES[$pr['account']['status']][1] }}">{{ __(\App\Models\StorePayoutAccount::STATUSES[$pr['account']['status']][0]) }}</a>@else<span class="badge badge-bad">{{ __('لم يحدده') }}</span>@endif</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('المنتجات المعروضة للبيع') }}</dt><dd class="tabular-nums">{{ $pr['products'] }}</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('الطرق بحساب المنصة') }}</dt><dd>{{ $methods ? collect($methods)->map(fn ($m) => __(\App\Services\StorePayments::METHODS[$m][0]))->join(__('، ')) : '—' }}</dd></div>
                    </dl>
                    @if ($s->payments_reason)<p class="mt-3 rounded-lg bg-slate-100 p-2 text-sm dark:bg-slate-800">{{ __('السبب المُبلغ للتاجر: :reason', ['reason' => $s->payments_reason]) }}</p>@endif
                    <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                        @if (in_array($s->payments_status, ['active', 'pending', 'rejected', 'suspended'], true))
                            <form method="POST" action="{{ route('admin.store-payments.review', $s) }}" data-approve>@csrf<input type="hidden" name="action" value="approved"><button class="btn btn-primary !py-1.5 text-sm">{{ in_array($s->payments_status, ['active', 'pending'], true) ? __('اعتماد') : __('إعادة الاعتماد') }}</button></form>
                        @endif
                        @if (in_array($s->payments_status, ['active', 'pending', 'approved'], true))
                            <form method="POST" action="{{ route('admin.store-payments.review', $s) }}" class="flex min-w-0 flex-1 items-center gap-2" data-{{ $s->payments_status === 'pending' ? 'reject' : 'suspend' }}>@csrf
                                <input type="hidden" name="action" value="{{ $s->payments_status === 'pending' ? 'rejected' : 'suspended' }}">
                                <input name="reason" class="input min-w-0 flex-1 !py-1.5 text-sm" required maxlength="500" placeholder="{{ $s->payments_status === 'pending' ? __('سبب الرفض (يصل التاجر)') : __('سبب الإيقاف (يصل التاجر)') }}" aria-label="{{ __('السبب') }}">
                                <button class="btn btn-ghost border border-rose-300 !py-1.5 text-sm text-rose-700 dark:border-rose-800 dark:text-rose-300" @if ($s->payments_status !== 'pending') onclick="return confirm(@js(__('إيقاف الدفع الإلكتروني في هذا المتجر فورًا؟')))" @endif>{{ $s->payments_status === 'pending' ? __('رفض') : __('إيقاف') }}</button>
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
                <div class="card py-8 text-center text-sm text-slate-500">{{ $status ? __('لا توجد متاجر بهذه الحالة.') : __('لا توجد متاجر تدفع بحساب المنصة بعد. يظهر المتجر هنا حين يعمل فيه الدفع بحساب المنصة.') }}</div>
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
                                <form method="POST" action="{{ route('admin.store-payments.cancel', $p) }}" class="mt-1" onsubmit="return confirm(@js(__('إلغاء التسوية؟ تعود حركاتها إلى الرصيد المتاح.')))">@csrf<button class="text-xs text-rose-600 dark:text-rose-400 underline">{{ __('إلغاء') }}</button></form>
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
                        <div><dt class="text-xs text-slate-500">{{ __('البنك') }}</dt><dd><x-bank :iban="$a->iban" :name="$a->bank_name" fallback="—" /></dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('صاحب الحساب') }}</dt><dd>{{ $a->holder }} @if ($a->holderMatches())<span class="badge badge-good">{{ __('يطابق اسم المنشأة') }}</span>@else<span class="badge badge-warn">{{ __('يختلف عن اسم المنشأة') }}</span>@endif</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('شهادة الآيبان') }}</dt><dd>@if ($a->hasCertificate())<a data-preview data-preview-title="{{ __('شهادة الآيبان') }}" class="underline" href="{{ route('admin.store-payments.account.certificate', $a->establishment) }}" target="_blank" rel="noopener" data-certificate>{{ __('فتح الشهادة') }}</a>@elseif ($a->certificateMissing())<span class="badge badge-bad" data-certificate-missing>{{ __('الملف غير متوفر') }}</span>@else<span class="badge badge-warn">{{ __('لم تُرفق') }}</span>@endif</dd></div>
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
                        {{-- هوية المالك أو المفوض في التوثيق (TAS-3220) --}}
                        @php $idm = $a->establishment ? \App\Services\LegalVerification::identityMethod($a->establishment) : null; @endphp
                        <span class="badge {{ $idm ? 'badge-good' : 'badge-warn' }}" data-verify-identity="{{ $idm ?? 'none' }}">{{ match ($idm) { 'nafath' => __('هوية المالك: متحققة عبر نفاذ'), 'absher' => __('هوية المالك: متحققة برمز أبشر'), default => __('هوية المالك: لم يُتحقق منها') } }}</span>
                        @if ($a->verified_at)<span class="text-xs text-slate-500 tabular-nums"><bdi dir="ltr">{{ $fmt($a->verified_at) }}</bdi></span>@endif
                        @if (\App\Payments\IbanVerification::enabled() && ! in_array($a->verify_status, ['manual_review', 'manual'], true))
                            <form method="POST" action="{{ route('admin.store-payments.account.verify', $a->establishment) }}" class="ms-auto">@csrf<button class="btn btn-ghost border border-slate-300 !py-1 text-xs dark:border-slate-700" data-reverify>{{ $a->verify_status ? __('إعادة التحقق من البنك') : __('تحقق من البنك') }}</button></form>
                        @endif
                    </div>
                    @if ($a->status === 'rejected' && $a->reason)<p class="mt-3 rounded-lg bg-slate-100 p-2 text-sm dark:bg-slate-800">{{ __('السبب المُبلغ للتاجر: :reason', ['reason' => $a->reason]) }}</p>@endif
                    <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                        @if ($a->verify_status === 'manual_review')
                            {{-- القرار في طلب التحقق اليدوي (TAS-3629) --}}
                            <a class="btn btn-primary !py-1.5 text-sm" href="?tab=manual" data-open-manual>{{ __('فتح طلب التحقق اليدوي') }}</a>
                        @else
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
                        @endif
                    </div>
                </section>
            @empty
                <div class="card text-center text-sm text-slate-500">{{ __('لا توجد حسابات تسوية بعد.') }}</div>
            @endforelse
        </div>
        <div class="mt-3">{{ $accounts->links() }}</div>
    @elseif ($tab === 'manual')
        {{-- طلبات التحقق اليدوي من الآيبان بعد فشل التحقق الآلي مرتين (TAS-3629) --}}
        <p class="mt-4 text-sm text-slate-500">{{ __('حين يفشل التحقق الآلي من آيبان مرتين يتوقف ويصل هنا. راجع الشهادة والمحاولات، ثم وثّقه يدويًا أو ارفضه بسبب يصل إلى التاجر ويفتح له محاولة جديدة.') }}</p>
        <div class="mt-3 space-y-3" data-reviews>
            @forelse ($reviews as $r)
                @php $acc = \App\Services\PayoutAccounts::for($r->establishment_id); $acc = $acc?->iban === $r->iban ? $acc : null; @endphp
                <section class="card" data-review="{{ $r->public_id }}" data-status="{{ $r->status }}">
                    <div class="flex flex-wrap items-start gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-bold"><a class="hover:underline" href="{{ route('admin.stores.show', $r->establishment) }}">{{ $r->establishment->name }}</a></h2>
                                <span class="badge {{ $r->statusBadge() }}">{{ $r->statusLabel() }}</span>
                            </div>
                            @if ($r->identity)<p class="mt-0.5 text-sm text-slate-500">{{ __('رقم التحقق') }} <bdi dir="ltr" class="font-mono">{{ $r->identity }}</bdi></p>@endif
                        </div>
                        <p class="text-xs text-slate-500">{{ __('فُتح في') }} <bdi>{{ $fmt($r->created_at) }}</bdi></p>
                    </div>
                    <dl class="mt-3 grid gap-x-8 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-[max-content_1fr_1.5fr_1fr]">
                        <div class="min-w-0"><dt class="text-xs text-slate-500">{{ __('الآيبان') }}</dt><dd><bdi dir="ltr" class="font-mono sm:whitespace-nowrap">{{ $r->ibanFormatted() }}</bdi></dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('البنك') }}</dt><dd><x-bank :iban="$r->iban" :name="$r->bank_name" fallback="—" /></dd></div>
                        <div class="min-w-0"><dt class="text-xs text-slate-500">{{ __('صاحب الحساب') }}</dt><dd class="break-words">{{ $r->holder }}</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('شهادة الآيبان') }}</dt><dd>@if ($acc?->hasCertificate())<a data-preview data-preview-title="{{ __('شهادة الآيبان') }}" class="underline" href="{{ route('admin.store-payments.account.certificate', $r->establishment) }}" target="_blank" rel="noopener" data-certificate>{{ __('فتح الشهادة') }}</a>@elseif ($acc?->certificateMissing())<span class="badge badge-bad" data-certificate-missing>{{ __('الملف غير متوفر') }}</span>@else<span class="badge badge-warn">{{ __('لم تُرفق') }}</span>@endif</dd></div>
                    </dl>
                    <ol class="mt-3 divide-y divide-slate-200 rounded-lg border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800" data-attempts>
                        @foreach ($r->attempts as $i => $at)
                            <li class="flex flex-wrap items-center gap-x-3 gap-y-1 p-2.5" data-attempt="{{ $at->status }}">
                                <span class="font-semibold">{{ __('المحاولة :n', ['n' => $i + 1]) }}</span>
                                <span class="badge {{ \App\Models\StorePayoutAccount::VERIFY[$at->status][2] ?? 'badge' }}">{{ __(\App\Models\StorePayoutAccount::VERIFY[$at->status][1] ?? $at->status) }}</span>
                                @if ($at->note)<bdi dir="ltr" class="min-w-0 break-words font-mono text-xs text-slate-500">{{ $at->note }}</bdi>@endif
                                @if ($at->verify_name)<span class="min-w-0 break-words">{{ __('الاسم لدى البنك:') }} <bdi>{{ $at->verify_name }}</bdi></span>@endif
                                <span class="ms-auto text-xs text-slate-500">@if ($at->user){{ $at->user->name }} · @endif<bdi class="tabular-nums">{{ $fmt($at->created_at) }}</bdi></span>
                            </li>
                        @endforeach
                    </ol>
                    @if ($r->decided_at && $r->status !== 'pending')
                        <p class="mt-3 rounded-lg bg-slate-100 p-2 text-sm dark:bg-slate-800" data-decision>
                            {{ $r->statusLabel() }}@if ($r->decider) — {{ $r->decider->name }}@endif — <bdi>{{ $fmt($r->decided_at) }}</bdi>@if ($r->reason)<br>{{ __('السبب المُبلغ للتاجر: :reason', ['reason' => $r->reason]) }}@endif
                        </p>
                    @endif
                    @if ($r->isPending() && auth('platform')->user()?->allows('store_payments', 'manage'))
                        <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                            <form method="POST" action="{{ route('admin.store-payments.iban-review', $r) }}" data-approve-review>@csrf<input type="hidden" name="action" value="approve"><button class="btn btn-primary !py-1.5 text-sm">{{ __('توثيق يدوي واعتماد') }}</button></form>
                            <form method="POST" action="{{ route('admin.store-payments.iban-review', $r) }}" class="flex min-w-0 flex-1 items-center gap-2 max-sm:basis-full" data-reject-review>@csrf
                                <input type="hidden" name="action" value="reject">
                                <input name="reason" class="input min-w-0 flex-1 !py-1.5 text-sm" maxlength="300" required placeholder="{{ __('سبب الرفض (يصل إلى التاجر)') }}" aria-label="{{ __('سبب الرفض') }}">
                                <button class="btn btn-ghost shrink-0 border border-slate-300 !py-1.5 text-sm dark:border-slate-700">{{ __('رفض') }}</button>
                            </form>
                        </div>
                    @endif
                </section>
            @empty
                <div class="card text-center text-sm text-slate-500">{{ __('لا توجد طلبات تحقق يدوي.') }}</div>
            @endforelse
        </div>
        <div class="mt-3">{{ $reviews->links() }}</div>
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
                        <td>{{ \App\Services\StorePayments::labelFor($o->provider, $o->brand) }}</td>
                        <td>{{ match ($o->mode) { 'own' => __('حساب المتجر'), 'test' => __('تجريبية'), default => __('المنصة') } }}</td>
                        <td class="text-end tabular-nums">{{ $f($o->amount) }}@if ((float) $o->refunded_amount > 0)<div class="text-xs text-rose-600 dark:text-rose-400">{{ __('مسترد :amount', ['amount' => $f($o->refunded_amount)]) }}</div>@endif</td>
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
    @elseif ($tab === 'settlements')
        {{-- تسويات تابي وتمارا لحساب المنصة (TAS-3089): ما وصل منهما فعلًا، والمعلّق حتى يصل --}}
        <div class="mt-4 grid gap-3 sm:grid-cols-2" data-awaiting-settlement>
            @foreach ($awaiting as $ap => $a)
                <div class="card"><p class="text-sm text-slate-500">{{ __('بانتظار تسوية :name', ['name' => __(\App\Payments\ProviderSettlements::PROVIDERS[$ap])]) }}</p>
                    <p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($a['amount']) }}</bdi> <x-sar /></p>
                    <p class="mt-1 text-xs text-slate-500">{{ __(':n دفعة، أقدمها :date', ['n' => $a['count'], 'date' => $a['oldest'] ? $fmt($a['oldest']) : '—']) }} · {{ $settings['await_'.$ap] ? __('لا تُتاح للتجار قبل التسوية') : __('تُتاح بعد :n أيام من التحصيل', ['n' => $settings['settle_days_'.$ap]]) }}</p></div>
            @endforeach
        </div>
        <section class="card mt-4 overflow-x-auto p-0">
            <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                <h2 class="font-bold">{{ __('كشوف التسوية المستوردة') }}</h2>
                <button type="button" class="btn btn-primary" onclick="openForm('dlg-settlement')" data-settlement-import>{{ __('استيراد كشف تسوية') }}</button>
            </div>
            <table class="table">
                <thead><tr><th>{{ __('المزود') }}</th><th>{{ __('الكشف') }}</th><th>{{ __('التاريخ') }}</th><th class="text-end">{{ __('المبيعات') }}</th><th class="text-end">{{ __('المردود') }}</th><th class="text-end">{{ __('خصم المزود') }}</th><th class="text-end">{{ __('الصافي المحوَّل') }}</th><th>{{ __('المطابقة') }}</th></tr></thead>
                <tbody>
                @forelse ($settlements as $st)
                    <tr class="whitespace-nowrap" data-settlement="{{ $st->id }}">
                        <td>{{ __(\App\Payments\ProviderSettlements::PROVIDERS[$st->provider] ?? $st->provider) }}</td>
                        <td><bdi dir="ltr" class="font-mono text-xs">{{ $st->reference }}</bdi></td>
                        <td><bdi>{{ $st->paid_on?->format('Y-m-d') ?? $fmt($st->created_at) }}</bdi></td>
                        <td class="text-end tabular-nums">{{ $f($st->gross) }}</td>
                        <td class="text-end tabular-nums">{{ $f($st->refunds) }}</td>
                        <td class="text-end tabular-nums">{{ $f($st->fees) }}</td>
                        <td class="text-end font-bold tabular-nums">{{ $f($st->amount) }}</td>
                        <td>
                            <span @class(['badge', 'badge-good' => ! $st->unmatched, 'badge-warn' => (bool) $st->unmatched])>{{ __(':m من :n', ['m' => $st->matched, 'n' => $st->rows]) }}</span>
                            @if ($st->unmatched)
                                <details class="mt-1 text-xs"><summary class="cursor-pointer text-slate-500">{{ __('أسطر لا تطابق دفعة لدينا (:n)', ['n' => count($st->unmatched)]) }}</summary>
                                    <ul class="mt-1 space-y-0.5 font-mono" dir="ltr">@foreach ($st->unmatched as $u)<li>{{ $u }}</li>@endforeach</ul></details>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-row cols="8" compact>{{ __('لم يُستورد كشف تسوية بعد.') }}</x-empty-row>
                @endforelse
                </tbody>
            </table>
        </section>
        <div class="mt-3">{{ $settlements->links() }}</div>
        <x-form-dialog id="dlg-settlement" :label="__('كشف تسوية')" :title="__('استيراد كشف تسوية')" :action="route('admin.store-payments.settlements.import')" multipart :submit="__('استيراد')">
            <div class="sm:col-span-2"><label class="label" for="st-provider">{{ __('المزود') }}</label>
                <select id="st-provider" name="provider" class="input" required>@foreach (\App\Payments\ProviderSettlements::PROVIDERS as $pk => $pl)<option value="{{ $pk }}" @selected(old('provider') === $pk)>{{ __($pl) }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label class="label" for="st-file">{{ __('ملف الكشف') }}</label><input id="st-file" name="file" type="file" accept=".xlsx,.csv" class="input" required></div>
            <p class="text-xs leading-5 text-slate-500 sm:col-span-2">{{ __('تابي: لوحة التاجر ← Money ← الدفعة ← Download report (xlsx). تمارا: كشف التسوية من بوابة الشركاء (xlsx أو CSV). تُطابق الأسطر بمعرّف الدفعة لدى المزود ثم برقم الطلب المرجعي، وكل دفعة مطابقة يُتاح مبلغها للتاجر بعد مدة الحجز.') }}</p>
        </x-form-dialog>
    @else
        <form method="POST" action="{{ route('admin.store-payments.update') }}" class="mt-4 grid gap-5 lg:grid-cols-2" data-admin-pay-settings>
            @csrf @method('PUT')
            <section class="card space-y-4">
                <h2 class="font-bold">{{ __('العمولات والتسوية') }}</h2>
                @php $ex = fn ($provider, $network = null) => \App\Services\StorePayments::feeParts($provider, 100, $network); @endphp
                <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700" data-fee-table>
                    <table class="table [&_td]:px-2 [&_th]:px-2">
                        <thead><tr><th>{{ __('نوع الدفع') }}</th><th>{{ __('النسبة (%)') }}</th><th>{{ __('مبلغ ثابت (ر.س)') }}</th><th class="text-end">{{ __('مثال: 100 ر.س') }}</th></tr></thead>
                        <tbody>
                        @foreach ([['mada', __('مدى'), __('ولو دُفعت بـ Apple Pay'), 'mada_fee_percent', 'mada_fee_fixed', false, $ex('hyperpay', 'mada')], ['card', __('فيزا وماستركارد'), __('وأمريكان إكسبريس'), 'card_fee_percent', 'card_fee_fixed', true, $ex('hyperpay')], ['bnpl', __('التقسيط'), __('تابي وتمارا وغيرهما'), 'bnpl_fee_percent', 'bnpl_fee_fixed', true, $ex('bnpl')]] as [$k, $name, $hint, $pk, $fk, $req, $e])
                            <tr data-fee-row="{{ $k }}">
                                <td class="whitespace-nowrap"><span class="font-semibold">{{ $name }}</span><span class="block text-xs text-slate-500">{{ $hint }}</span></td>
                                <td><input aria-label="{{ $name }} — {{ __('النسبة (%)') }}" name="{{ $pk }}" type="number" step="0.001" min="0" max="{{ $k === 'bnpl' ? 30 : 20 }}" class="input w-20 px-2" dir="ltr" value="{{ $settings[$pk] }}" @if ($req) required @else placeholder="{{ $settings['card_fee_percent'] }}" @endif></td>
                                <td><input aria-label="{{ $name }} — {{ __('مبلغ ثابت لكل عملية (ر.س)') }}" name="{{ $fk }}" type="number" step="0.01" min="0" max="100" class="input w-20 px-2" dir="ltr" value="{{ $settings[$fk] }}" @if ($k === 'card') required @elseif ($k === 'mada') placeholder="{{ $settings['card_fee_fixed'] }}" @else placeholder="0" @endif></td>
                                <td class="whitespace-nowrap text-end" data-fee-example><bdi class="font-semibold">{{ number_format($e['total'], 2) }}</bdi>@if ($e['vat'] > 0)<span class="block text-xs text-slate-500"><bdi>{{ __(':fee + ضريبة :vat', ['fee' => number_format($e['fee'], 2), 'vat' => number_format($e['vat'], 2)]) }}</bdi></span>@endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <label class="flex items-start gap-2 text-sm" data-fee-vat><input type="checkbox" name="fee_vat" value="1" class="mt-0.5" @checked(! empty($settings['fee_vat']))><span>{{ __('تُضاف ضريبة القيمة المضافة (:v%) إلى رسوم الدفع', ['v' => rtrim(rtrim(number_format((float) $settings['vat_rate'], 2), '0'), '.')]) }}<span class="block text-xs text-slate-500">{{ __('تُحسب كما في كشف البنك: الرسم أولًا، ثم ضريبته عليه، ويظهر الاثنان في محفظة التاجر. ونسبة الضريبة من «رسوم تحويل التسوية» أدناه.') }}</span></span></label>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div><label class="label" for="sp-hd">{{ __('مدة الحجز (أيام)') }}</label><input id="sp-hd" name="hold_days" type="number" min="0" max="60" class="input" dir="ltr" value="{{ $settings['hold_days'] }}" required></div>
                    <div class="sm:col-span-2"><label class="label" for="sp-wd">{{ __('يوم التسوية الأسبوعي') }}</label><select id="sp-wd" name="payout_weekday" class="input">@foreach ($days as $i => $d)<option value="{{ $i }}" @selected((int) $settings['payout_weekday'] === $i)>{{ $d }}</option>@endforeach</select></div>
                </div>
                <p class="text-xs leading-5 text-slate-500">{{ __('نسبة مدى الفارغة تعني رسوم فيزا وماستركارد. ونسبة كل مزود تقسيط يمكن تخصيصها في «وصول المبالغ من المزودين».') }} {{ __('الرسوم تُخصم من محفظة المنشأة مع كل دفعة عبر حساب المنصة، وتُرد إن استُرد الطلب. المبلغ يصير متاحًا بعد اكتمال الطلب ومرور مدة الحجز، وتُنشأ التسويات في موعد الدورة التي تختارها كل منشأة (اليوم الأسبوعي أعلاه للدورة الأسبوعية).') }}</p>
                <div data-card-mode><label class="label" for="sp-cm">{{ __('عرض البطاقات للتجار (مدى، فيزا، ماستركارد، Apple Pay)') }}</label>
                    <select id="sp-cm" name="card_mode" class="input">@foreach (\App\Services\PosPayLinks::CARD_MODES as $v => $l)<option value="{{ $v }}" @selected(($settings['card_mode'] ?? 'all') === $v)>{{ __($l) }}</option>@endforeach</select>
                    <p class="mt-1 text-xs text-slate-500">{{ __('«البطاقات طريقة واحدة» يعرضها خيارًا واحدًا في إعداد التاجر ونافذة الكاشير، والعميل يختار نوع بطاقته عند الدفع. ويمكن تخصيصه لمنشأة من ضوابطها.') }}</p></div>
                <h3 class="pt-1 text-sm font-bold" id="provider-arrival">{{ __('وصول المبالغ من المزودين') }}</h3>
                <div class="grid gap-3 sm:grid-cols-3" data-provider-arrival>
                    @foreach (\App\Payments\Bnpl::NAMES as $sk => $sl)
                        <div><label class="label" for="sp-fee-{{ $sk }}">{{ __('عمولة :name (%)', ['name' => __($sl)]) }}</label><input id="sp-fee-{{ $sk }}" name="{{ $sk }}_fee_percent" type="number" step="0.01" min="0" max="30" class="input" dir="ltr" value="{{ $settings[$sk.'_fee_percent'] ?? '' }}" placeholder="{{ $settings['bnpl_fee_percent'] }}"></div>
                    @endforeach
                    <div class="hidden sm:block"></div><div class="hidden sm:block"></div>
                    @foreach (['card' => __('البطاقات')] + array_map(fn ($n) => __($n), \App\Payments\Bnpl::NAMES) as $sk => $sl)
                        <div><label class="label" for="sp-sd-{{ $sk }}">{{ __('وصول :name (أيام)', ['name' => $sl]) }}</label><input id="sp-sd-{{ $sk }}" name="settle_days_{{ $sk }}" type="number" min="0" max="60" class="input" dir="ltr" value="{{ $settings['settle_days_'.$sk] ?? 7 }}" required></div>
                    @endforeach
                    @foreach (array_map(fn ($n) => __($n), \App\Payments\ProviderSettlements::PROVIDERS) as $sk => $sl)
                        <label class="flex items-center gap-2 text-sm sm:col-span-3"><input type="hidden" name="await_{{ $sk }}" value="0"><input type="checkbox" name="await_{{ $sk }}" value="1" @checked($settings['await_'.$sk])> {{ __('لا يُتاح مبلغ :name للتاجر قبل استيراد تسويتها', ['name' => $sl]) }}</label>
                    @endforeach
                </div>
                <p class="text-xs leading-5 text-slate-500">{{ __('العمولة الفارغة = نسبة التقسيط العامة، ويجب أن تغطي عمولة المزود وضريبتها. «الوصول» أقل مدة بين التحصيل ووصول المبلغ إلى حساب المنصة (تابي تحوّل كل اثنين ويصل خلال يومي عمل). ومع تفعيل الانتظار يبقى المبلغ معلّقًا حتى يُستورد كشف تسوية المزود الذي فيه الدفعة من تبويب «تسويات تابي وتمارا».') }}</p>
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
                <h2 class="font-bold" id="bnpl">{{ __('مزودو «اشترِ الآن وادفع لاحقًا» (حساب المنصة)') }}</h2>
                {{-- نتيجة «فحص المفاتيح» لكل مزود (TAS-3067): الفاشل محجوب عن العملاء حتى ينجح --}}
                <div class="grid items-start gap-2 sm:grid-cols-2" data-bnpl-checks>
                    @foreach (array_map(fn ($n) => __($n), \App\Payments\Bnpl::NAMES) as $bp => $bname)
                        @php $chk = $settings[$bp]['checked'] ?? null; @endphp
                        <div class="flex flex-wrap items-center gap-2 rounded-lg border border-slate-200 p-2 text-sm dark:border-slate-700" data-bnpl-check="{{ $bp }}">
                            <span class="font-semibold">{{ $bname }}</span>
                            @if ($chk === null)<span class="badge">{{ __('لم تُفحص') }}</span>
                            @elseif ($chk['ok'])<span class="badge badge-good">{{ __('المفاتيح صحيحة') }}</span>
                            @else<span class="badge badge-bad">{{ __('مرفوضة ومحجوبة عن العملاء') }}</span>@endif
                            @if (! ($settings[$bp]['on'] ?? true))<span class="badge badge-bad" data-bnpl-off>{{ __('موقوف') }}</span>@endif
                            <button type="submit" form="bnpl-check-{{ $bp }}" class="btn btn-ghost ms-auto border border-slate-300 !py-1 text-xs dark:border-slate-700">{{ __('فحص المفاتيح') }}</button>
                            <label class="flex w-full items-center gap-2 text-xs"><input type="hidden" name="{{ $bp }}[on]" value="0"><input type="checkbox" name="{{ $bp }}[on]" value="1" @checked($settings[$bp]['on'] ?? true)> {{ __('مفعّل في المنصة (إيقافه يمنع الدفع الجديد بحساب المنصة في كل المتاجر والروابط والاشتراكات، ويبقى حساب التاجر الخاص يعمل)') }}</label>
                            @if ($reason = \App\Services\StorePayments::checkReason($chk, $bp))<p class="w-full text-xs leading-5 text-rose-600 dark:text-rose-400">{{ $reason }}<span class="block text-slate-500"><bdi dir="ltr">{{ $fmt(\Illuminate\Support\Carbon::parse($chk['at'])) }}</bdi></span></p>@endif
                        </div>
                    @endforeach
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="label" for="sp-tb-sk">{{ __('تابي: المفتاح السري') }}</label><input id="sp-tb-sk" name="tabby[secret_key]" type="password" class="input font-mono" dir="ltr" autocomplete="new-password" placeholder="{{ filled($settings['tabby']['secret_key'] ?? null) ? '•••••••• '.__('محفوظ') : 'sk_…' }}"></div>
                    <div><label class="label" for="sp-tb-mc">{{ __('تابي: رمز التاجر') }}</label><input id="sp-tb-mc" name="tabby[merchant_code]" class="input font-mono" dir="ltr" value="{{ $settings['tabby']['merchant_code'] ?? '' }}"></div>
                    <div class="sm:col-span-2"><label class="label" for="sp-tb-pk">{{ __('تابي: المفتاح العام (لودجت تابي في المتاجر)') }}</label><input id="sp-tb-pk" name="tabby[public_key]" class="input font-mono" dir="ltr" maxlength="120" value="{{ $settings['tabby']['public_key'] ?? '' }}" placeholder="pk_…"></div>
                    <div><label class="label" for="sp-tm-t">{{ __('تمارا: رمز الواجهة') }}</label><input id="sp-tm-t" name="tamara[token]" type="password" class="input font-mono" dir="ltr" autocomplete="new-password" placeholder="{{ filled($settings['tamara']['token'] ?? null) ? '•••••••• '.__('محفوظ') : 'eyJ…' }}"></div>
                    <div><label class="label" for="sp-tm-n">{{ __('تمارا: مفتاح الإشعارات') }}</label><input id="sp-tm-n" name="tamara[notification_key]" type="password" class="input font-mono" dir="ltr" autocomplete="new-password" placeholder="{{ filled($settings['tamara']['notification_key'] ?? null) ? '•••••••• '.__('محفوظ') : '' }}"></div>
                    <div class="sm:col-span-2"><label class="label" for="sp-tm-pk">{{ __('تمارا: المفتاح العام (لودجت تمارا في المتاجر)') }}</label><input id="sp-tm-pk" name="tamara[public_key]" class="input font-mono" dir="ltr" maxlength="120" value="{{ $settings['tamara']['public_key'] ?? '' }}"></div>
                    <div><label class="label" for="sp-mp-id">{{ __('MISpay: معرّف التطبيق (App ID)') }}</label><input id="sp-mp-id" name="mispay[app_id]" class="input font-mono" dir="ltr" maxlength="600" value="{{ $settings['mispay']['app_id'] ?? '' }}"></div>
                    <div><label class="label" for="sp-mp-s">{{ __('MISpay: سر التطبيق (App Secret)') }}</label><input id="sp-mp-s" name="mispay[app_secret]" type="password" class="input font-mono" dir="ltr" autocomplete="new-password" placeholder="{{ filled($settings['mispay']['app_secret'] ?? null) ? '•••••••• '.__('محفوظ') : '' }}"></div>
                    <div><label class="label" for="sp-neo-pk">{{ __('NEO: المفتاح العام') }}</label><input id="sp-neo-pk" name="neo[public_key]" class="input font-mono" dir="ltr" maxlength="600" value="{{ $settings['neo']['public_key'] ?? '' }}"></div>
                    <div><label class="label" for="sp-neo-sk">{{ __('NEO: المفتاح الخاص') }}</label><input id="sp-neo-sk" name="neo[private_key]" type="password" class="input font-mono" dir="ltr" autocomplete="new-password" placeholder="{{ filled($settings['neo']['private_key'] ?? null) ? '•••••••• '.__('محفوظ') : '' }}"></div>
                </div>
                <ul class="list-disc space-y-1 ps-5 text-xs leading-5 text-slate-500">
                    <li>{{ __('البطاقات البنكية ومدى مع Apple Pay تعمل بحساب HyperPay للمنصة، ومفاتيحه في قسم «HyperPay» أدناه.') }}</li>
                    <li>{{ __('رابط الإشعارات: تابي') }} <bdi dir="ltr" class="font-mono">{{ route('payments.bnpl.notify', 'tabby') }}</bdi>{{ __('، وتمارا') }} <bdi dir="ltr" class="font-mono">{{ route('payments.bnpl.notify', 'tamara') }}</bdi>.</li>
                    <li>{{ __('رابط إشعارات تمارا يُسجَّل لديها تلقائيًا عند «فحص المفاتيح» بأحداث الطلب السبعة.') }}</li>
                    <li>{{ __('MISpay: يُرسل إلى فريقها عنوان IP لخادم المنصة ورابط الإشعارات') }} <bdi dir="ltr" class="font-mono">{{ route('payments.bnpl.notify', 'mispay') }}</bdi>{{ __('، وتعطي بعدها معرّف التطبيق وسرّه لبيئتي التجربة والإنتاج.') }}</li>
                    <li>{{ __('NEO: المفتاحان من بوابة تجار NEO (الإعدادات ← التكامل)، ويُضاف فيها رابط الإشعارات') }} <bdi dir="ltr" class="font-mono">{{ route('payments.bnpl.notify', 'neo') }}</bdi>.</li>
                    <li>{{ __('MISpay وNEO يبدآن موقوفين: شغّل كلًّا منهما بعد إدخال مفاتيحه ونجاح «فحص المفاتيح».') }}</li>
                    <li>{{ __('المفاتيح تُحفظ مشفّرة ولا تُعرض بعد الحفظ. اترك الحقل فارغًا لإبقاء المحفوظ.') }}</li>
                </ul>
            </section>
            <div class="lg:col-span-2 flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
        </form>
        @foreach (\App\Payments\Bnpl::keys() as $bp)<form id="bnpl-check-{{ $bp }}" method="POST" action="{{ route('admin.store-payments.bnpl.check', $bp) }}" class="hidden">@csrf</form>@endforeach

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
            {{-- دفع اشتراكات المنصة بالبطاقة عبر HyperPay مباشرة، بلا Apple Pay، ومطفأ حتى إشعار آخر (TAS-3067) --}}
            @php $billingOn = \App\Payments\Billing::online(); @endphp
            <form method="POST" action="{{ route('admin.store-payments.billing-online') }}" class="flex flex-wrap items-center gap-3 rounded-lg border border-slate-200 p-3 dark:border-slate-700" data-billing-online="{{ $billingOn ? 1 : 0 }}">
                @csrf @method('PUT')
                <input type="hidden" name="on" value="{{ $billingOn ? 0 : 1 }}">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2 text-sm font-semibold">{{ __('دفع اشتراكات المنصة بالبطاقة') }} <span class="badge {{ $billingOn ? 'badge-good' : 'badge-warn' }}">{{ $billingOn ? __('مفعّل') : __('متوقف') }}</span></div>
                    <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('يدفع التاجر الاشتراك والإضافات ورصيد الرسائل بمدى أو البطاقات في نموذج واحد بصفحتنا، عبر HyperPay بمفاتيح المنصة أدناه، بلا Apple Pay. وما دام متوقفًا يتعطّل الدفع في صفحة الاشتراك (لا تحويل بنكي)، ويتوقف الخصم التلقائي من البطاقات المحفوظة.') }}</p>
                </div>
                <button class="btn {{ $billingOn ? 'btn-ghost border border-slate-300 dark:border-slate-700' : 'btn-primary' }} !py-1.5 text-sm">{{ $billingOn ? __('إيقاف') : __('تفعيل') }}</button>
            </form>
            {{-- تابي وتمارا في الدفع للمنصة (TAS-3178) بمفاتيح حساب المنصة أعلاه: تفعيل وحدّا المبلغ لكل مزود، بلا تجديد تلقائي --}}
            <form method="POST" action="{{ route('admin.store-payments.billing-bnpl') }}" class="space-y-3 rounded-lg border border-slate-200 p-3 dark:border-slate-700" id="billing-bnpl" data-billing-bnpl>
                @csrf @method('PUT')
                <div class="text-sm font-semibold">{{ __('تابي وتمارا في الدفع للمنصة') }}</div>
                <p class="text-xs leading-5 text-slate-500">{{ __('تظهر في «ادفع لاحقًا» عند دفع الاشتراك والإضافات ورصيد الرسائل والخدمات، بمفاتيح حساب المنصة في قسم «تابي وتمارا» أعلاه. لا يُجدَّد بها تلقائيًا، فالتجديد التلقائي بالبطاقة المحفوظة فقط. اترك الحد فارغًا لبلا حد.') }}</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach (\App\Payments\Billing::BNPL as $bp)
                        @php $bs = \App\Payments\Billing::bnplSetting($bp); $ready = app(\App\Payments\Billing::class)->bnpl($bp)->configured(); @endphp
                        <fieldset class="space-y-2 rounded-lg border border-slate-200 p-3 dark:border-slate-700" data-billing-bnpl-provider="{{ $bp }}">
                            <label class="flex items-center gap-2 text-sm">
                                <input type="hidden" name="{{ $bp }}[on]" value="0">
                                <input type="checkbox" name="{{ $bp }}[on]" value="1" class="size-4 accent-slate-900 dark:accent-white" @checked(old($bp.'.on', $bs['on']))>
                                <b>{{ __(\App\Payments\Bnpl::NAMES[$bp]) }}</b>
                                @unless ($ready)<span class="badge badge-warn">{{ __('المفاتيح ناقصة') }}</span>@endunless
                            </label>
                            <div class="grid grid-cols-2 gap-2">
                                <div><label class="label" for="bb-{{ $bp }}-min">{{ __('أقل مبلغ (ر.س)') }}</label><input id="bb-{{ $bp }}-min" name="{{ $bp }}[min]" type="number" step="0.01" min="0" class="input" dir="ltr" value="{{ old($bp.'.min', $bs['min']) }}">@error($bp.'.min')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror</div>
                                <div><label class="label" for="bb-{{ $bp }}-max">{{ __('أعلى مبلغ (ر.س)') }}</label><input id="bb-{{ $bp }}-max" name="{{ $bp }}[max]" type="number" step="0.01" min="1" class="input" dir="ltr" value="{{ old($bp.'.max', $bs['max']) }}">@error($bp.'.max')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror</div>
                            </div>
                        </fieldset>
                    @endforeach
                </div>
                <div class="flex justify-end"><button class="btn btn-primary !py-1.5 text-sm">{{ __('حفظ') }}</button></div>
            </form>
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
                            @error('hp.'.$name)<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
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
                'billing_merchant' => [__('منشأة المنصة لدى لفين (لدفع الاشتراكات)'), false, 'mer_…'],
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
                        @error('mode')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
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
                            @error('lp.'.$k)<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
                <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800" data-lp-route>
                    <input type="hidden" name="route" value="0">
                    <label class="flex items-start gap-3 text-sm">
                        <input type="checkbox" name="route" value="1" class="mt-1 size-4 accent-slate-900 dark:accent-white" @checked(old('route', $lsv['route']))>
                        <span class="min-w-0"><b>{{ __('تحصيل مدفوعات المتاجر عبر بوابة لفين') }}</b>
                            <span class="mt-0.5 block text-xs leading-5 text-slate-500">{{ __('يمر الدفع بالبطاقات مع Apple Pay، وتابي وتمارا، عبر لفين لكل منشأة مفعّلة لديها بالطريقة نفسها، ويُحوَّل العميل إلى صفحة لفين ثم «جارٍ التأكيد»، ولا تصدر الفاتورة إلا بعد نجاح الدفع. المنشآت غير المفعّلة والحسابات الخاصة تبقى كما هي.') }}</span>
                            @if ($lp['production'] && $lp['mode'] === 'mock')<span class="mt-1 block text-xs text-amber-700 dark:text-amber-300">{{ __('في بيئة الإنتاج لا يُوجَّه دفع العملاء إلى المحاكي.') }}</span>@endif
                        </span>
                    </label>
                    @error('route')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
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
                                    <form method="POST" action="{{ route('admin.store-payments.lfeen-payments.domains.destroy', $rd['domain']) }}" onsubmit="return confirm(@js(__('حذف هذا النطاق من نطاقات الرجوع؟')))">@csrf @method('DELETE')<button class="text-xs text-rose-700 hover:underline dark:text-rose-300">{{ __('حذف') }}</button></form>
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

        {{-- التحقق من الآيبان (TAS-2960) انتقل إلى «التكاملات» (TAS-3050)، والرابط القديم #iban-verify يحوّل إليه --}}
        <section id="iban-verify" class="card mt-5 flex flex-wrap items-center gap-3" data-iban-verify="{{ $ibanVerify['mode'] }}">
            <div class="min-w-0 flex-1">
                <h2 class="font-bold">{{ __('التحقق من الآيبان') }} <bdi dir="ltr" class="text-sm font-normal text-slate-500">vIBAN</bdi></h2>
                <p class="mt-1 text-sm text-slate-500">{{ __('إعداده واختباره في «التكاملات» مع نفاذ والشحن والرسائل.') }}</p>
            </div>
            <span class="badge {{ $ibanVerify['enabled'] ? 'badge-good' : 'badge-warn' }}">{{ $ibanVerify['enabled'] ? '✓ '.__('مفعّل') : '✗ '.__('غير مفعّل') }}</span>
            <a href="{{ route('admin.iban-verification.edit') }}" class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('فتح الإعداد') }}</a>
            <script>location.hash === '#iban-verify' && location.replace(@js(route('admin.iban-verification.edit')));</script>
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
                            @error('domain_file')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                        </div>
                        @if (filled($file['domain_file'] ?? null))
                            <p class="text-xs text-slate-500" data-ap-file>{{ __('المحفوظ:') }} <bdi dir="ltr" class="font-mono">{{ $file['name'] ?? 'apple-developer-merchantid-domain-association' }}</bdi>{{ __('، رُفع :at.', ['at' => \Illuminate\Support\Carbon::parse($file['uploaded_at'])->timezone('Asia/Riyadh')->format('Y-m-d H:i')]) }}</p>
                        @endif
                        <div class="flex flex-wrap justify-end gap-2">
                            <button class="btn btn-primary">{{ __('رفع الملف') }}</button>
                        </div>
                    </form>
                    @if (filled($file['domain_file'] ?? null))
                        <form method="POST" action="{{ route('admin.store-payments.apple-pay') }}" class="flex justify-end" onsubmit="return confirm(@js(__('حذف ملف التوثيق؟ يتوقف Apple Pay على النطاقات الجديدة.')))">@csrf @method('PUT')<input type="hidden" name="remove" value="1"><button class="text-xs text-rose-600 dark:text-rose-400 underline">{{ __('حذف الملف') }}</button></form>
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
