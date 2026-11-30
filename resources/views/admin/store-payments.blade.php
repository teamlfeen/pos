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
            <a href="?tab={{ $k }}" role="tab" aria-selected="{{ $tab === $k ? 'true' : 'false' }}" @class(['btn !py-1.5 text-sm', 'btn-primary' => $tab === $k, 'btn-ghost' => $tab !== $k])>{{ $label }}</a>
        @endforeach
        @if ($tab === 'payouts')
            <form method="POST" action="{{ route('admin.store-payments.prepare') }}" class="ms-auto">@csrf<button class="btn btn-ghost border border-slate-300 dark:border-slate-700">إنشاء التسويات المستحقة الآن</button></form>
        @endif
    </div>

    @if ($tab === 'payouts')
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
    @endif
</x-layouts.admin>
