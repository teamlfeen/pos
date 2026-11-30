<x-layouts.admin :title="$store->name" :subtitle="'سُجّل في '.$store->created_at->timezone(config('app.display_timezone'))->format('Y-m-d')">
    @php
        $tz = config('app.display_timezone');
        $fmt = fn ($d) => $d?->timezone($tz)->format('Y-m-d');
        $local = fn ($d) => $d?->timezone($tz)->format('Y-m-d\TH:i');
    @endphp
    <x-slot:actions>
        <a href="{{ route('admin.stores.index') }}" class="btn btn-ghost">كل المتاجر</a>
        @if ($sub)
            <button type="button" class="btn btn-primary" onclick="openForm('dlg-payment', {plan_id: '{{ $sub->requested_plan_id ?? $sub->plan_id }}', cycle: '{{ $sub->requested_cycle ?? $sub->cycle }}'}, '{{ route('admin.stores.payment', $store) }}', 'POST'); syncAmount()">تسجيل دفعة</button>
            @if ($sub->status === 'suspended')
                <form method="POST" action="{{ route('admin.stores.resume', $store) }}">@csrf<button class="btn btn-ghost border border-slate-300 dark:border-slate-700">تشغيل المتجر</button></form>
            @else
                <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" onclick="document.getElementById('dlg-suspend').showModal()">إيقاف المتجر</button>
            @endif
        @endif
    </x-slot:actions>

    <div class="grid gap-4 lg:grid-cols-3">
        <section class="card">
            <h2 class="font-bold">المنشأة والمالك</h2>
            <dl class="mt-3 space-y-2 text-sm">
                <div><dt class="text-slate-500">المالك</dt><dd>{{ $owner?->name ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">البريد</dt><dd dir="ltr" class="text-end">{{ $owner?->email ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">الجوال</dt><dd dir="ltr" class="text-end">{{ $owner?->phone ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">الرقم الضريبي</dt><dd dir="ltr" class="text-end">{{ $store->vat_number ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">آخر دخول</dt><dd><bdi>{{ $stats['last_login'] ? \Illuminate\Support\Carbon::parse($stats['last_login'])->timezone($tz)->format('Y-m-d H:i') : '—' }}</bdi></dd></div>
            </dl>
        </section>
        <section class="card">
            <h2 class="font-bold">الاستخدام</h2>
            <div class="mt-3 space-y-3">
                @foreach (\App\Models\Plan::LIMIT_LABELS as $key => $label)
                    @php $max = $sub?->plan?->limit($key); @endphp
                    <div class="flex justify-between text-sm"><span>{{ $label }}</span><bdi class="font-bold">{{ $usage[$key] }} / {{ $max ?? '∞' }}</bdi></div>
                @endforeach
                <div class="flex justify-between border-t border-slate-200 pt-3 text-sm dark:border-slate-800"><span>الأصناف</span><span class="font-bold tabular-nums">{{ $stats['products'] }}</span></div>
                <div class="flex justify-between text-sm"><span>فواتير البيع</span><span class="font-bold tabular-nums">{{ $stats['invoices'] }}</span></div>
                <div class="flex justify-between text-sm"><span>إجمالي المبيعات</span><span class="font-bold"><bdi>{{ number_format($stats['sales'], 2) }}</bdi> <x-sar /></span></div>
            </div>
        </section>
        <section class="card">
            <div class="flex items-center justify-between gap-2">
                <h2 class="font-bold">الاشتراك</h2>
                @if ($sub)<span class="badge {{ $sub->stateBadge() }}" data-sub-state="{{ $sub->state() }}">{{ $sub->stateLabel() }}</span>@endif
            </div>
            @if ($sub)
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">الباقة</dt><dd>{{ $sub->plan->name }} · {{ \App\Models\Subscription::CYCLES[$sub->cycle] ?? '' }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">{{ ['pending' => 'آخر موعد للدفع', 'trial' => 'نهاية المهلة'][$sub->status] ?? 'نهاية الفترة' }}</dt><dd><bdi>{{ $fmt($sub->endsOn()) ?? 'بلا نهاية' }}</bdi></dd></div>
                    @if ($sub->started_at)<div class="flex justify-between"><dt class="text-slate-500">ضمان الاسترداد</dt><dd>@if ($sub->refunded_at)استُخدم في <bdi>{{ $fmt($sub->refunded_at) }}</bdi>@elseif ($sub->inGuarantee())حتى <bdi>{{ $fmt($sub->guaranteeEndsOn()) }}</bdi>@else انتهى @endif</dd></div>@endif
                    @if ($sub->refunded_at)<div class="flex justify-between"><dt class="text-slate-500">المسترد</dt><dd><bdi>{{ number_format($sub->refund_amount, 2) }}</bdi> <x-sar /> · <bdi dir="ltr">{{ $sub->refund_reference }}</bdi></dd></div>@endif
                    @if ($sub->suspend_reason)<div><dt class="text-slate-500">سبب الإيقاف</dt><dd>{{ $sub->suspend_reason }}</dd></div>@endif
                    @if ($sub->requestedPlan)<div class="rounded-lg bg-slate-100 p-2 dark:bg-slate-800">طلب المالك: {{ $sub->requestedPlan->name }} ({{ \App\Models\Subscription::CYCLES[$sub->requested_cycle] ?? '' }}) — <bdi>{{ $fmt($sub->requested_at) }}</bdi></div>@endif
                    @if ($sub->hasOpenCancellation())
                        <div class="rounded-lg border border-slate-300 p-3 dark:border-slate-700" data-cancel-request>
                            <p class="font-bold">{{ $sub->cancel_refund ? 'طلب إلغاء واسترداد (ضمان)' : 'طلب إلغاء: ينتهي مع الفترة المدفوعة' }} — <bdi>{{ $fmt($sub->cancel_requested_at) }}</bdi></p>
                            <p class="mt-1 text-slate-600 dark:text-slate-300">{{ $sub->cancel_reason }}</p>
                            @if ($sub->cancel_refund)
                                <p class="mt-1">المستحق: <bdi class="font-bold">{{ number_format($sub->paidTotal(), 2) }}</bdi> <x-sar /></p>
                                <button type="button" class="btn btn-primary mt-2 w-full" onclick="openForm('dlg-refund', {amount: '{{ $sub->paidTotal() }}'}, '{{ route('admin.stores.refund', $store) }}', 'POST')">تسجيل الاسترداد</button>
                            @endif
                        </div>
                    @endif
                    @if ($sub->admin_notes)<div><dt class="text-slate-500">ملاحظات</dt><dd class="whitespace-pre-line">{{ $sub->admin_notes }}</dd></div>@endif
                </dl>
            @else
                <p class="mt-3 text-sm text-slate-500">لا يوجد اشتراك. أنشئ اشتراكًا من الزر أدناه.</p>
            @endif
            <button type="button" class="btn btn-ghost mt-4 w-full border border-slate-300 dark:border-slate-700" onclick="openForm('dlg-sub', {{ Js::from([
                'plan_id' => $sub?->plan_id ?? $plans->first()?->id, 'cycle' => $sub?->cycle ?? 'monthly',
                'status' => in_array($sub?->status, ['pending', 'trial', 'active', 'cancelled'], true) ? $sub->status : 'active',
                'trial_ends_at' => $local($sub?->trial_ends_at), 'pay_by' => $local($sub?->pay_by), 'ends_at' => $local($sub?->ends_at), 'admin_notes' => $sub?->admin_notes,
            ]) }}, '{{ route('admin.stores.subscription', $store) }}')">تعديل الاشتراك</button>
        </section>
    </div>

    <section class="card mt-4 overflow-x-auto p-0">
        <h2 class="px-5 pt-4 font-bold">الفروع</h2>
        <table class="table mt-2">
            <thead><tr><th>الرمز</th><th>الفرع</th><th>الهاتف</th></tr></thead>
            <tbody>
            @forelse ($store->branches as $b)
                <tr><td dir="ltr" class="text-end">{{ $b->code }}</td><td>{{ $b->name }}</td><td dir="ltr" class="text-end">{{ $b->phone ?? '—' }}</td></tr>
            @empty
                <tr><td colspan="3" class="py-6 text-center text-slate-500">لا توجد فروع.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>

    <section class="card mt-4 overflow-x-auto p-0">
        <h2 class="px-5 pt-4 font-bold">المدفوعات</h2>
        <table class="table mt-2">
            <thead><tr><th>التاريخ</th><th>الباقة</th><th>الفترة</th><th>المبلغ</th><th>الطريقة</th><th>المرجع</th><th>سجّلها</th></tr></thead>
            <tbody>
            @forelse ($payments as $p)
                <tr>
                    <td><bdi>{{ $fmt($p->created_at) }}</bdi></td>
                    <td>{{ $p->plan->name }} · {{ \App\Models\Subscription::CYCLES[$p->cycle] ?? '' }} × {{ $p->periods }}</td>
                    <td>من <bdi>{{ $fmt($p->period_from) }}</bdi> إلى <bdi>{{ $fmt($p->period_to) }}</bdi></td>
                    <td><bdi>{{ number_format($p->amount, 2) }}</bdi> <x-sar /></td>
                    <td>{{ \App\Models\SubscriptionPayment::METHODS[$p->method] ?? $p->method }}</td>
                    <td dir="ltr" class="text-end">{{ $p->reference ?? '—' }}</td>
                    <td>{{ $p->recorder?->name ?? ($p->online_payment_id ? 'الدفع الإلكتروني' : '—') }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-slate-500">لا توجد مدفوعات.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>

    <section class="card mt-4 overflow-x-auto p-0" data-store-online>
        <div class="flex flex-wrap items-center justify-between gap-2 px-5 pt-4">
            <h2 class="font-bold">الدفع الإلكتروني والتجديد التلقائي</h2>
            <p class="text-sm text-slate-500">
                @if ($card) البطاقة: <bdi>{{ $card->label() }}</bdi>@if ($card->expiryText()) · تنتهي <bdi dir="ltr">{{ $card->expiryText() }}</bdi>@endif @else لا توجد بطاقة محفوظة @endif
                · التجديد التلقائي: <b>{{ $sub?->auto_renew && $card ? 'يعمل' : 'متوقف' }}</b>
                @if ($sub?->renew_error) · آخر خطأ: {{ $sub->renew_error }} ({{ $sub->renew_attempts }} محاولة)@endif
            </p>
        </div>
        @if ($addonSubs->isNotEmpty())
            <p class="px-5 pt-2 text-sm">الإضافات المدفوعة:
                @foreach ($addonSubs as $a){{ \App\Support\Addons::ALL[$a->addon_key][0] ?? $a->addon_key }} (حتى <bdi>{{ $fmt($a->ends_at) }}</bdi>{{ $a->auto_renew ? '، تلقائي' : '' }})@if (! $loop->last) · @endif @endforeach
            </p>
        @endif
        <table class="table mt-2">
            <thead><tr><th>التاريخ</th><th>البند</th><th>المبلغ</th><th>الوسيلة</th><th>الحالة</th><th>رمز النتيجة</th><th>المرجع</th></tr></thead>
            <tbody>
            @forelse ($online as $o)
                <tr class="whitespace-nowrap">
                    <td><bdi>{{ $o->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</bdi></td>
                    <td>{{ $o->label() }}@if ($o->recurring) <span class="badge">تلقائي</span>@endif</td>
                    <td><bdi>{{ number_format($o->amount, 2) }}</bdi> <x-sar /></td>
                    <td>{{ $o->methodLabel() }}@if ($o->last4) <bdi dir="ltr">•••• {{ $o->last4 }}</bdi>@endif</td>
                    <td><span class="badge {{ $o->statusBadge() }}">{{ $o->statusLabel() }}</span></td>
                    <td dir="ltr" class="text-end font-mono text-xs" title="{{ $o->result_message }}">{{ $o->result_code ?? '—' }}</td>
                    <td dir="ltr" class="text-end font-mono text-xs">{{ $o->merchant_reference }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-slate-500">لا توجد مدفوعات إلكترونية.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>

    <x-form-dialog id="dlg-sub" label="الاشتراك" :action="route('admin.stores.subscription', $store)">
        <div><label class="label">الباقة</label><select required name="plan_id" class="input">@foreach ($plans as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
        <div><label class="label">الدورة</label><select required name="cycle" class="input">@foreach (\App\Models\Subscription::CYCLES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
        <div class="sm:col-span-2"><label class="label">الحالة</label><select required name="status" class="input"><option value="pending">بانتظار الدفع</option><option value="trial">مهلة يمنحها المشرف</option><option value="active">فعال</option><option value="cancelled">ملغى</option></select></div>
        <div><label class="label">آخر موعد للدفع</label><input type="datetime-local" name="pay_by" class="input" dir="ltr"></div>
        <div><label class="label">نهاية المهلة</label><input type="datetime-local" name="trial_ends_at" class="input" dir="ltr"></div>
        <div class="sm:col-span-2"><label class="label">نهاية الفترة المدفوعة</label><input type="datetime-local" name="ends_at" class="input" dir="ltr"><p class="mt-1 text-xs text-slate-500">اتركه فارغًا لاشتراك بلا نهاية.</p></div>
        <div class="sm:col-span-2"><label class="label">ملاحظات داخلية</label><textarea name="admin_notes" rows="3" class="input"></textarea></div>
    </x-form-dialog>

    <x-form-dialog id="dlg-refund" label="استرداد" :action="route('admin.stores.refund', $store)" hint="بعد تحويل المبلغ للمالك: يُسجَّل الاسترداد ويُلغى الاشتراك فيتوقف الدخول.">
        <div><label class="label">المبلغ المسترد</label><input type="number" step="0.01" min="0" name="amount" class="input" required></div>
        <div><label class="label">مرجع التحويل</label><input name="reference" class="input" dir="ltr" maxlength="100" required></div>
        <div class="sm:col-span-2"><label class="label">ملاحظة</label><textarea name="note" rows="2" class="input" maxlength="2000"></textarea></div>
    </x-form-dialog>

    <x-form-dialog id="dlg-payment" label="دفعة" :action="route('admin.stores.payment', $store)" hint="تمدد الفترة من نهايتها الحالية، أو من اليوم إذا انتهت، وتفعّل الاشتراك.">
        <div><label class="label">الباقة</label><select required name="plan_id" class="input" onchange="syncAmount()">@foreach ($plans as $p)<option value="{{ $p->id }}" data-monthly="{{ $p->price_monthly }}" data-yearly="{{ $p->price_yearly }}" data-biennial="{{ $p->price_biennial }}">{{ $p->name }}</option>@endforeach</select></div>
        <div><label class="label">الدورة</label><select required name="cycle" class="input" onchange="syncAmount()">@foreach (\App\Models\Subscription::CYCLES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
        <div><label class="label">عدد الفترات</label><input required type="number" name="periods" value="1" min="1" max="36" class="input" oninput="syncAmount()"></div>
        <div><label class="label">المبلغ</label><input type="number" step="0.01" min="0" name="amount" class="input" required></div>
        <div><label class="label">الطريقة</label><select required name="method" class="input">@foreach (\App\Models\SubscriptionPayment::METHODS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
        <div><label class="label">المرجع</label><input name="reference" class="input" dir="ltr" maxlength="100"></div>
        <div class="sm:col-span-2"><label class="label">ملاحظة</label><input name="note" class="input" maxlength="500"></div>
    </x-form-dialog>

    <dialog id="dlg-suspend" class="m-auto w-full max-w-md rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <form method="POST" action="{{ route('admin.stores.suspend', $store) }}" class="space-y-4 p-6">
            @csrf
            <h3 class="text-lg font-bold">إيقاف «{{ $store->name }}»</h3>
            <p class="text-sm text-slate-500">لن يستطيع مستخدمو المتجر الدخول إلى النظام حتى تعيد تشغيله، وتبقى بياناته كما هي.</p>
            <div><label class="label">السبب</label><input name="reason" class="input" required maxlength="500"></div>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">إلغاء</button>
                <button class="btn btn-primary">إيقاف</button>
            </div>
        </form>
    </dialog>
    <script>
        // المبلغ المقترح = سعر الباقة للدورة × عدد الفترات
        function syncAmount() {
            const f = document.querySelector('#dlg-payment form'), opt = f.plan_id.selectedOptions[0];
            if (!opt) return;
            f.amount.value = (Number(opt.dataset[f.cycle.value]) * Math.max(1, Number(f.periods.value) || 1)).toFixed(2);
        }
    </script>
</x-layouts.admin>
