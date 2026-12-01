<x-layouts.admin title="مدفوعات المتاجر" subtitle="مدفوعات عملاء المتاجر الإلكترونية عبر حساب المنصة (البطاقات البنكية وتابي وتمارا): المحافظ، والتسويات المستحقة وتنفيذها، والعمولات.">
    @php
        $fmt = fn ($d) => $d?->timezone(config('app.display_timezone'))->format('Y-m-d H:i');
        $f = fn ($v) => number_format((float) $v, 2);
        $days = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
    @endphp
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-admin-pay-stats>
        <div class="card"><p class="text-sm text-slate-500">معلّق في المحافظ</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($totals['pending']) }}</bdi> <x-sar /></p><p class="mt-1 text-xs text-slate-500">طلبات لم تكتمل أو في مدة الحجز ({{ $settings['hold_days'] }} أيام)</p></div>
        <div class="card"><p class="text-sm text-slate-500">متاح للتسوية</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($totals['available']) }}</bdi> <x-sar /></p><p class="mt-1 text-xs text-slate-500">يوم التسوية: {{ $days[(int) $settings['payout_weekday']] }}</p></div>
        <div class="card"><p class="text-sm text-slate-500">تسويات مستحقة</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($totals['due']) }}</bdi> <x-sar /></p><p class="mt-1 text-xs text-slate-500">حوّلها بنكيًا ثم سجّل رقم الحوالة</p></div>
        <div class="card"><p class="text-sm text-slate-500">رسوم المنصة</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($totals['fees']) }}</bdi> <x-sar /></p><p class="mt-1 text-xs text-slate-500">البطاقات {{ rtrim(rtrim((string) $settings['card_fee_percent'], '0'), '.') }}% + {{ $f($settings['card_fee_fixed']) }}، والتقسيط {{ rtrim(rtrim((string) $settings['bnpl_fee_percent'], '0'), '.') }}%</p></div>
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-2" role="tablist">
        @foreach (\App\Http\Controllers\Admin\StorePaymentController::TABS as $k => $label)
            <a href="?tab={{ $k }}" role="tab" aria-selected="{{ $tab === $k ? 'true' : 'false' }}" @class(['btn !py-1.5 text-sm', 'btn-primary' => $tab === $k, 'btn-ghost' => $tab !== $k])>{{ $label }}@if ($k === 'approvals' && $pendingCount)<span class="ms-1.5 rounded-full bg-amber-500 px-1.5 text-xs font-bold text-white" data-approvals-count>{{ $pendingCount }}</span>@endif</a>
        @endforeach
        @if ($tab === 'payouts')
            <form method="POST" action="{{ route('admin.store-payments.prepare') }}" class="ms-auto">@csrf<button class="btn btn-ghost border border-slate-300 dark:border-slate-700">إنشاء التسويات المستحقة الآن</button></form>
        @endif
    </div>

    @if ($tab === 'approvals')
        @php $st = \App\Services\StoreApproval::STATUSES; $acts = \App\Services\StoreApproval::ACTIONS; @endphp
        <div class="mt-4 flex flex-wrap items-center gap-2 text-sm" data-approval-filter>
            <a href="?tab=approvals" @class(['rounded-full border px-3 py-1', 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' => ! $status, 'border-slate-300 dark:border-slate-700' => $status])>الكل</a>
            @foreach ($st as $k => [$label])
                <a href="?tab=approvals&status={{ $k }}" @class(['rounded-full border px-3 py-1', 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' => $status === $k, 'border-slate-300 dark:border-slate-700' => $status !== $k])>{{ $label }}</a>
            @endforeach
            <span class="ms-auto text-xs text-slate-500">الاعتماد شرط للدفع الإلكتروني بحساب المنصة فقط، والمتجر بحسابه الخاص لا يحتاجه.</span>
        </div>
        <div class="mt-3 space-y-3" data-approvals>
            @forelse ($stores as $s)
                @php $pr = \App\Services\StoreApproval::profile($s); $methods = \App\Services\StoreApproval::platformMethods($s); @endphp
                <section class="card" data-approval="{{ $s->public_id }}">
                    <div class="flex flex-wrap items-start gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-bold">{{ $s->name }}</h2>
                                <span class="badge {{ $st[$s->payments_status][1] ?? 'badge' }}">{{ $st[$s->payments_status][0] ?? $s->payments_status }}</span>
                            </div>
                            <p class="mt-0.5 text-sm text-slate-500"><a class="underline" href="{{ route('admin.stores.show', $s->establishment) }}">{{ $s->establishment->name }}</a> · <a class="underline" href="{{ $pr['url'] }}" target="_blank" rel="noopener"><bdi dir="ltr">{{ preg_replace('#^https?://#', '', $pr['url']) }}</bdi></a></p>
                        </div>
                        <p class="text-xs text-slate-500">طلب في <bdi>{{ $fmt($s->payments_requested_at) ?? '—' }}</bdi>@if ($s->payments_reviewed_at)<br>آخر قرار <bdi>{{ $fmt($s->payments_reviewed_at) }}</bdi>@endif</p>
                    </div>
                    <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-5">
                        <div><dt class="text-xs text-slate-500">السجل التجاري</dt><dd>@if ($pr['cr'])<bdi dir="ltr" class="font-mono">{{ $pr['cr'] }}</bdi>@else<span class="badge badge-warn">غير مسجّل</span>@endif</dd></div>
                        <div><dt class="text-xs text-slate-500">الرقم الضريبي</dt><dd>@if ($pr['vat'])<bdi dir="ltr" class="font-mono">{{ $pr['vat'] }}</bdi>@else<span class="badge badge-warn">غير مسجّل</span>@endif</dd></div>
                        <div><dt class="text-xs text-slate-500">حساب التسوية</dt><dd>@if ($pr['account']){{ $pr['account']['name'] }}<br><bdi dir="ltr" class="font-mono text-xs text-slate-500">{{ $pr['account']['iban'] }}</bdi>@else<span class="badge badge-bad">لم يحدده</span>@endif</dd></div>
                        <div><dt class="text-xs text-slate-500">المنتجات المعروضة للبيع</dt><dd class="tabular-nums">{{ $pr['products'] }}</dd></div>
                        <div><dt class="text-xs text-slate-500">الطرق بحساب المنصة</dt><dd>{{ $methods ? collect($methods)->map(fn ($m) => \App\Services\StorePayments::METHODS[$m][0])->join('، ') : '—' }}</dd></div>
                    </dl>
                    @if ($s->payments_reason)<p class="mt-3 rounded-lg bg-slate-100 p-2 text-sm dark:bg-slate-800">السبب المُبلغ للتاجر: {{ $s->payments_reason }}</p>@endif
                    <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                        @if (in_array($s->payments_status, ['pending', 'rejected', 'suspended'], true))
                            <form method="POST" action="{{ route('admin.store-payments.review', $s) }}" data-approve>@csrf<input type="hidden" name="action" value="approved"><button class="btn btn-primary !py-1.5 text-sm">{{ $s->payments_status === 'pending' ? 'اعتماد' : 'إعادة الاعتماد' }}</button></form>
                        @endif
                        @if (in_array($s->payments_status, ['pending', 'approved'], true))
                            <form method="POST" action="{{ route('admin.store-payments.review', $s) }}" class="flex min-w-0 flex-1 items-center gap-2" data-{{ $s->payments_status === 'pending' ? 'reject' : 'suspend' }}>@csrf
                                <input type="hidden" name="action" value="{{ $s->payments_status === 'pending' ? 'rejected' : 'suspended' }}">
                                <input name="reason" class="input min-w-0 flex-1 !py-1.5 text-sm" required maxlength="500" placeholder="{{ $s->payments_status === 'pending' ? 'سبب الرفض (يصل التاجر)' : 'سبب الإيقاف (يصل التاجر)' }}" aria-label="السبب">
                                <button class="btn btn-ghost border border-rose-300 !py-1.5 text-sm text-rose-700 dark:border-rose-800 dark:text-rose-300" @if ($s->payments_status === 'approved') onclick="return confirm('إيقاف الدفع الإلكتروني في هذا المتجر فورًا؟')" @endif>{{ $s->payments_status === 'pending' ? 'رفض' : 'إيقاف' }}</button>
                            </form>
                        @endif
                    </div>
                    @if ($s->paymentReviews->isNotEmpty())
                        <details class="mt-3 text-sm" data-approval-log>
                            <summary class="cursor-pointer text-slate-500">سجل القرارات ({{ $s->paymentReviews->count() }})</summary>
                            <ol class="mt-2 space-y-1.5 border-s border-slate-200 ps-4 dark:border-slate-700">
                                @foreach ($s->paymentReviews as $r)
                                    <li><span class="font-medium">{{ $acts[$r->action] ?? $r->action }}</span> · <span class="text-slate-500">{{ $r->admin?->name ?? $r->user?->name ?? '—' }} · <bdi>{{ $fmt($r->created_at) }}</bdi></span>@if ($r->reason)<div class="text-slate-600 dark:text-slate-300">{{ $r->reason }}</div>@endif</li>
                                @endforeach
                            </ol>
                        </details>
                    @endif
                </section>
            @empty
                <div class="card py-8 text-center text-sm text-slate-500">لا توجد طلبات اعتماد{{ $status ? ' بهذه الحالة' : '' }}. يرسل التاجر الطلب من «إضافات المتجر» حين يفعّل الدفع الإلكتروني بحساب المنصة.</div>
            @endforelse
        </div>
        <div class="mt-3">{{ $stores->links() }}</div>
    @elseif ($tab === 'payouts')
        <section class="card mt-4 overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>التسوية</th><th>المنشأة</th><th>الحساب المستلم</th><th class="text-end">المدفوعات</th><th class="text-end">الرسوم</th><th class="text-end">الصافي</th><th>الحالة</th><th></th></tr></thead>
                <tbody>
                @forelse ($payouts as $p)
                    <tr class="whitespace-nowrap">
                        <td><a class="font-semibold underline" href="{{ route('admin.store-payments.show', $p) }}"><bdi dir="ltr">{{ $p->number }}</bdi></a><div class="text-xs text-slate-500"><bdi>{{ $fmt($p->created_at) }}</bdi></div></td>
                        <td><a class="underline" href="{{ route('admin.stores.show', $p->establishment) }}">{{ $p->establishment->name }}</a></td>
                        <td class="text-sm">{{ $p->holder }}<div><bdi dir="ltr" class="font-mono text-xs text-slate-500">{{ $p->iban }}</bdi></div></td>
                        <td class="text-end tabular-nums">{{ $f($p->gross) }}</td>
                        <td class="text-end tabular-nums">{{ $f($p->fees) }}</td>
                        <td class="text-end font-bold tabular-nums">{{ $f($p->net) }}</td>
                        <td><span class="badge {{ $p->statusBadge() }}">{{ $p->statusLabel() }}</span>@if ($p->reference)<div class="text-xs text-slate-500"><bdi dir="ltr">{{ $p->reference }}</bdi></div>@endif</td>
                        <td class="text-end">
                            @if ($p->status === 'pending')
                                <form method="POST" action="{{ route('admin.store-payments.pay', $p) }}" class="flex items-center justify-end gap-1" data-payout-pay>@csrf
                                    <input name="reference" class="input !w-36 !py-1 text-xs" dir="ltr" required placeholder="رقم الحوالة" aria-label="رقم الحوالة">
                                    <button class="btn btn-primary !py-1 text-xs">تنفيذ</button>
                                </form>
                                <form method="POST" action="{{ route('admin.store-payments.cancel', $p) }}" class="mt-1" onsubmit="return confirm('إلغاء التسوية؟ تعود حركاتها إلى الرصيد المتاح.')">@csrf<button class="text-xs text-rose-600 underline">إلغاء</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-8 text-center text-sm text-slate-500">لا توجد تسويات بعد. تُنشأ كل {{ $days[(int) $settings['payout_weekday']] }} للمنشآت التي لها رصيد متاح وحساب استلام.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
        <div class="mt-3">{{ $payouts->links() }}</div>
    @elseif ($tab === 'wallets')
        <section class="card mt-4 overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>المنشأة</th><th class="text-end">معلّق</th><th class="text-end">متاح</th><th class="text-end">حُوّل</th><th>حساب الاستلام</th></tr></thead>
                <tbody>
                @forelse ($wallets as $w)
                    <tr class="whitespace-nowrap">
                        <td><a class="underline" href="{{ route('admin.stores.show', $w['est']) }}">{{ $w['est']->name }}</a></td>
                        <td class="text-end tabular-nums">{{ $f($w['b']['pending']) }}</td>
                        <td class="text-end font-bold tabular-nums">{{ $f($w['b']['available']) }}</td>
                        <td class="text-end tabular-nums">{{ $f($w['b']['paid']) }}</td>
                        <td class="text-sm">@if ($w['account']){{ $w['account']->name }} <bdi dir="ltr" class="font-mono text-xs text-slate-500">{{ $w['account']->iban }}</bdi>@else<span class="badge badge-warn">لم يحدده</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8 text-center text-sm text-slate-500">لا توجد مدفوعات عبر حساب المنصة بعد.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
    @elseif ($tab === 'payments')
        <section class="card mt-4 overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>التاريخ</th><th>المنشأة</th><th>الطلب</th><th>الطريقة</th><th>الحساب</th><th class="text-end">المبلغ</th><th class="text-end">الرسوم</th><th>الحالة</th><th>المرجع</th></tr></thead>
                <tbody>
                @forelse ($payments as $o)
                    <tr class="whitespace-nowrap">
                        <td><bdi>{{ $fmt($o->created_at) }}</bdi></td>
                        <td>{{ $o->establishment?->name }}</td>
                        <td><bdi dir="ltr">{{ $o->order?->number ?? '—' }}</bdi></td>
                        <td>{{ \App\Services\StorePayments::label($o) }}</td>
                        <td>{{ $o->mode === 'own' ? 'حساب المتجر' : 'المنصة' }}</td>
                        <td class="text-end tabular-nums">{{ $f($o->amount) }}@if ((float) $o->refunded_amount > 0)<div class="text-xs text-rose-600">مسترد {{ $f($o->refunded_amount) }}</div>@endif</td>
                        <td class="text-end tabular-nums">{{ $f($o->fee) }}</td>
                        <td><span class="badge {{ $o->statusBadge() }}">{{ $o->statusLabel() }}</span></td>
                        <td><bdi dir="ltr" class="font-mono text-xs">{{ $o->merchant_reference }}</bdi></td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="py-8 text-center text-sm text-slate-500">لا توجد مدفوعات من المتاجر بعد.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
        <div class="mt-3">{{ $payments->links() }}</div>
    @else
        <form method="POST" action="{{ route('admin.store-payments.update') }}" class="mt-4 grid gap-5 lg:grid-cols-2" data-admin-pay-settings>
            @csrf @method('PUT')
            <section class="card space-y-4">
                <h2 class="font-bold">العمولات والتسوية</h2>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div><label class="label" for="sp-cp">البطاقات (%)</label><input id="sp-cp" name="card_fee_percent" type="number" step="0.01" min="0" max="20" class="input" dir="ltr" value="{{ $settings['card_fee_percent'] }}" required></div>
                    <div><label class="label" for="sp-cf">+ لكل عملية (ر.س)</label><input id="sp-cf" name="card_fee_fixed" type="number" step="0.01" min="0" max="100" class="input" dir="ltr" value="{{ $settings['card_fee_fixed'] }}" required></div>
                    <div><label class="label" for="sp-bp">التقسيط (%)</label><input id="sp-bp" name="bnpl_fee_percent" type="number" step="0.01" min="0" max="30" class="input" dir="ltr" value="{{ $settings['bnpl_fee_percent'] }}" required></div>
                    <div><label class="label" for="sp-hd">مدة الحجز (أيام)</label><input id="sp-hd" name="hold_days" type="number" min="0" max="60" class="input" dir="ltr" value="{{ $settings['hold_days'] }}" required></div>
                    <div class="sm:col-span-2"><label class="label" for="sp-wd">يوم التسوية الأسبوعي</label><select id="sp-wd" name="payout_weekday" class="input">@foreach ($days as $i => $d)<option value="{{ $i }}" @selected((int) $settings['payout_weekday'] === $i)>{{ $d }}</option>@endforeach</select></div>
                </div>
                <p class="text-xs leading-5 text-slate-500">الرسوم تُخصم من محفظة المنشأة مع كل دفعة عبر حساب المنصة، وتُرد إن استُرد الطلب. المبلغ يصير متاحًا بعد اكتمال الطلب ومرور مدة الحجز، وتُنشأ التسويات في يومها لكل منشأة حددت حساب الاستلام.</p>
            </section>
            <section class="card space-y-4">
                <h2 class="font-bold">تابي وتمارا (حساب المنصة)</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="label" for="sp-tb-sk">تابي: المفتاح السري</label><input id="sp-tb-sk" name="tabby[secret_key]" type="password" class="input font-mono" dir="ltr" autocomplete="new-password" placeholder="{{ filled($settings['tabby']['secret_key'] ?? null) ? '•••••••• محفوظ' : 'sk_…' }}"></div>
                    <div><label class="label" for="sp-tb-mc">تابي: رمز التاجر</label><input id="sp-tb-mc" name="tabby[merchant_code]" class="input font-mono" dir="ltr" value="{{ $settings['tabby']['merchant_code'] ?? '' }}"></div>
                    <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="tabby[live]" value="0"><input type="checkbox" name="tabby[live]" value="1" @checked($settings['tabby']['live'] ?? false)> حساب تابي الحقيقي</label>
                    <div><label class="label" for="sp-tm-t">تمارا: رمز الواجهة</label><input id="sp-tm-t" name="tamara[token]" type="password" class="input font-mono" dir="ltr" autocomplete="new-password" placeholder="{{ filled($settings['tamara']['token'] ?? null) ? '•••••••• محفوظ' : 'eyJ…' }}"></div>
                    <div><label class="label" for="sp-tm-n">تمارا: مفتاح الإشعارات</label><input id="sp-tm-n" name="tamara[notification_key]" type="password" class="input font-mono" dir="ltr" autocomplete="new-password" placeholder="{{ filled($settings['tamara']['notification_key'] ?? null) ? '•••••••• محفوظ' : '' }}"></div>
                    <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="tamara[live]" value="0"><input type="checkbox" name="tamara[live]" value="1" @checked($settings['tamara']['live'] ?? false)> حساب تمارا الحقيقي (وإلا بيئة التجربة)</label>
                </div>
                <ul class="list-disc space-y-1 ps-5 text-xs leading-5 text-slate-500">
                    <li>البطاقات البنكية تعمل بحساب HyperPay للمنصة (المفاتيح في إعداد الخادم، وحالتها في «المدفوعات الإلكترونية»).</li>
                    <li>رابط الإشعارات: تابي <bdi dir="ltr" class="font-mono">{{ route('payments.bnpl.notify', 'tabby') }}</bdi>، وتمارا <bdi dir="ltr" class="font-mono">{{ route('payments.bnpl.notify', 'tamara') }}</bdi>.</li>
                    <li>المفاتيح تُحفظ مشفّرة ولا تُعرض بعد الحفظ. اترك الحقل فارغًا لإبقاء المحفوظ.</li>
                </ul>
            </section>
            <div class="lg:col-span-2 flex justify-end"><button class="btn btn-primary">حفظ</button></div>
        </form>

        {{-- Apple Pay (TAS-2815): ملف توثيق النطاق من HyperPay يُقدَّم على كل النطاقات، وقائمة النطاقات لتسجيلها --}}
        @php $ap = $applePay; $file = $ap['file']; @endphp
        <section class="card mt-5 space-y-4" data-apple-pay>
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="font-bold"><bdi dir="ltr">Apple Pay</bdi></h2>
                @foreach ([['بوابة HyperPay', $ap['gateway']], ['معرّف Apple Pay في البوابة', $ap['entity']], ['ملف توثيق النطاق', filled($file['domain_file'] ?? null)]] as [$label, $ok])
                    <span class="badge {{ $ok ? 'badge-good' : 'badge-warn' }}" data-ap-check="{{ $ok ? 'ok' : 'missing' }}">{{ $ok ? '✓' : '✗' }} {{ $label }}</span>
                @endforeach
                <span class="text-xs text-slate-500">البيئة: {{ ['live' => 'حقيقية', 'test' => 'تجريبية', 'simulator' => 'المحاكي'][$ap['mode']] ?? $ap['mode'] }}</span>
            </div>
            <div class="grid gap-5 lg:grid-cols-2">
                <div class="space-y-3">
                    <form method="POST" action="{{ route('admin.store-payments.apple-pay') }}" enctype="multipart/form-data" class="space-y-3" data-ap-upload>
                        @csrf @method('PUT')
                        <div>
                            <label class="label" for="ap-file">ملف توثيق النطاق</label>
                            <input id="ap-file" name="domain_file" type="file" class="input" required>
                            @error('domain_file')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                        </div>
                        @if (filled($file['domain_file'] ?? null))
                            <p class="text-xs text-slate-500" data-ap-file>المحفوظ: <bdi dir="ltr" class="font-mono">{{ $file['name'] ?? 'apple-developer-merchantid-domain-association' }}</bdi>، رُفع {{ \Illuminate\Support\Carbon::parse($file['uploaded_at'])->timezone('Asia/Riyadh')->format('Y-m-d H:i') }}.</p>
                        @endif
                        <div class="flex flex-wrap justify-end gap-2">
                            <button class="btn btn-primary">رفع الملف</button>
                        </div>
                    </form>
                    @if (filled($file['domain_file'] ?? null))
                        <form method="POST" action="{{ route('admin.store-payments.apple-pay') }}" class="flex justify-end" onsubmit="return confirm('حذف ملف التوثيق؟ يتوقف Apple Pay على النطاقات الجديدة.')">@csrf @method('PUT')<input type="hidden" name="remove" value="1"><button class="text-xs text-rose-600 underline">حذف الملف</button></form>
                    @endif
                    <ol class="list-decimal space-y-1 ps-5 text-xs leading-5 text-slate-500">
                        <li>يُفعَّل Apple Pay في حساب HyperPay، ويُضبط معرّفه في إعداد الخادم (<bdi dir="ltr" class="font-mono">HYPERPAY_ENTITY_APPLEPAY</bdi>) مع التوكن ومعرّفات مدى والبطاقات.</li>
                        <li>يُرفع هنا ملف التوثيق الذي يعطيه HyperPay، فيُقدَّم على <bdi dir="ltr" class="font-mono">/.well-known/apple-developer-merchantid-domain-association</bdi> في كل نطاق.</li>
                        <li>تُرسل النطاقات المقابلة إلى HyperPay ليسجلها لدى Apple. وكل نطاق جديد توثقه منشأة يظهر في القائمة ويحتاج تسجيلًا.</li>
                    </ol>
                </div>
                <div>
                    <h3 class="mb-2 text-sm font-semibold">النطاقات التي يظهر فيها زر Apple Pay ({{ count($ap['domains']) }})</h3>
                    <ul class="divide-y divide-slate-200 rounded-lg border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800" data-ap-domains>
                        @forelse ($ap['domains'] as $d)
                            <li class="flex items-center justify-between gap-3 px-3 py-2">
                                <a href="https://{{ $d['domain'] }}/.well-known/apple-developer-merchantid-domain-association" target="_blank" rel="noopener" class="truncate font-mono underline-offset-2 hover:underline" dir="ltr">{{ $d['domain'] }}</a>
                                <span class="shrink-0 text-xs text-slate-500">{{ $d['owner'] ?? 'المنصة' }}</span>
                            </li>
                        @empty
                            <li class="px-3 py-4 text-center text-xs text-slate-500">لا توجد نطاقات بعد: نطاق المنصة يُضبط في APP_URL وPOS_MAIN_HOSTS، ونطاقات المنشآت تظهر بعد توثيقها.</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </section>
    @endif
</x-layouts.admin>
