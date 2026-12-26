{{-- المسوقون بالعمولة (TAS-2975): التقرير، وطلبات السحب، والنسب لكل باقة ومدة --}}
<x-layouts.admin title="المسوقون بالعمولة" subtitle="مسوقون برموز وروابط يمنحون المشترك خصمًا ويكسبون عمولة من سعر الباقة. العمولة تُعلّق مدةً ثم تصير قابلة للسحب، وتُلغى إن استُرد الاشتراك.">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-marketer')">{{ __('إضافة مسوّق') }}</button>
    </x-slot:actions>
    @php $f = fn ($v) => number_format((float) $v, 2); $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); @endphp
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-marketer-totals>
        <div class="card"><p class="text-sm text-slate-500">{{ __('مبيعات عبر المسوقين') }}</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($totals['sales']) }}</bdi> <x-sar /></p><p class="mt-1 text-xs text-slate-500">{{ __('المتاجر الدافعة: :n من :all', ['n' => $totals['paying'], 'all' => $totals['stores']]) }}</p></div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('العمولات المستحقة') }}</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($totals['due']) }}</bdi> <x-sar /></p><p class="mt-1 text-xs text-slate-500">{{ __('حُوّل منها :paid', ['paid' => $f($totals['paid'])]) }}</p></div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('خصومات المشتركين') }}</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($totals['discounts']) }}</bdi> <x-sar /></p></div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('صافي العائد بعد العمولات') }}</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($totals['net']) }}</bdi> <x-sar /></p><p class="mt-1 text-xs text-slate-500">{{ __('المسوقون الفعّالون: :n', ['n' => $totals['marketers']]) }}</p></div>
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-2" role="tablist">
        @foreach (\App\Http\Controllers\Admin\MarketerController::TABS as $k => $label)
            <a href="?tab={{ $k }}" role="tab" aria-selected="{{ $tab === $k ? 'true' : 'false' }}" @class(['btn !py-1.5 text-sm', 'btn-primary' => $tab === $k, 'btn-ghost' => $tab !== $k])>{{ __($label) }}@if ($k === 'requests' && $pendingCount)<span class="ms-1.5 rounded-full bg-amber-500 px-1.5 text-xs font-bold text-white">{{ $pendingCount }}</span>@endif @if ($k === 'payouts' && $totals['payouts_pending'])<span class="ms-1.5 rounded-full bg-amber-500 px-1.5 text-xs font-bold text-white">{{ $totals['payouts_pending'] }}</span>@endif</a>
        @endforeach
        @unless ($settings['on'])<span class="badge badge-bad ms-auto">{{ __('التسويق بالعمولة موقوف') }}</span>@endunless
    </div>

    @if ($tab === 'marketers')
        <div class="card mt-4 overflow-x-auto" data-marketers>
            @if ($rows->isEmpty())
                <x-empty>{{ __('لا يوجد مسوقون بعد. أضف مسوّقًا فيأخذ رمزًا ورابطًا يشاركهما.') }}</x-empty>
            @else
                <table class="table">
                    <thead><tr><th>{{ __('المسوّق') }}</th><th>{{ __('الرمز') }}</th><th class="text-end">{{ __('المتاجر') }}</th><th class="text-end">{{ __('الدافعون') }}</th><th class="text-end">{{ __('المبيعات') }}</th><th class="text-end">{{ __('العمولات') }}</th><th class="text-end">{{ __('المستحق') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                    <tbody>
                    @foreach ($rows as $r)
                        <tr>
                            <td><a href="{{ route('admin.marketers.show', $r->marketer) }}" class="font-medium hover:underline">{{ $r->marketer->name }}</a><div dir="ltr" class="text-start text-xs text-slate-500">{{ $r->marketer->phone }}</div></td>
                            <td dir="ltr" class="text-start font-mono">{{ $r->marketer->code }}</td>
                            <td class="text-end tabular-nums">{{ $r->stores }}@if ($r->marketer->max_uses)<span class="text-xs text-slate-500">/{{ $r->marketer->max_uses }}</span>@endif</td>
                            <td class="text-end tabular-nums">{{ $r->paying }}</td>
                            <td class="text-end tabular-nums">{{ $f($r->sales) }}</td>
                            <td class="text-end tabular-nums">{{ $f($r->earned) }}</td>
                            <td class="text-end font-semibold tabular-nums">{{ $f($r->due) }}</td>
                            <td>@php $ok = \App\Platform\Marketing::usable($r->marketer); @endphp<span class="badge {{ $ok ? 'badge-good' : ($r->marketer->is_active ? 'badge-warn' : 'badge-bad') }}">{{ $ok ? __('فعّال') : ($r->marketer->is_active ? __('انتهى الرمز') : __('موقوف')) }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @elseif ($tab === 'requests')
        {{-- طلبات التسجيل الذاتي (TAS-3127) --}}
        <div class="card mt-4 overflow-x-auto" data-marketer-requests>
            @if ($requests->isEmpty())
                <x-empty>{{ __('لا توجد طلبات تسجيل. رابط التسجيل للمسوقين: :url', ['url' => route('marketer.join')]) }}</x-empty>
            @else
                <table class="table">
                    <thead><tr><th>{{ __('المسوّق') }}</th><th>{{ __('المدينة') }}</th><th>{{ __('القنوات') }}</th><th>{{ __('الطلب') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($requests as $q)
                        <tr>
                            <td><a href="{{ route('admin.marketers.show', $q) }}" class="font-medium hover:underline">{{ $q->name }}</a><div class="text-xs text-slate-500" dir="ltr">{{ $q->phone }} · {{ $q->email }}</div>@if ($q->cr_number)<div class="text-xs text-slate-500">{{ __('سجل :n', ['n' => $q->cr_number]) }}</div>@endif</td>
                            <td>{{ $q->city }}</td>
                            <td class="text-sm">{{ collect($q->channels ?? [])->map(fn ($c) => __(\App\Models\Marketer::CHANNELS[$c] ?? $c))->implode('، ') }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ $q->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td>
                            <td><span @class(['badge', 'badge-warn' => $q->status === 'pending', 'badge-bad' => $q->status === 'rejected'])>{{ __(\App\Models\Marketer::STATUSES[$q->status]) }}</span>@if ($q->reject_reason)<div class="text-xs text-slate-500">{{ $q->reject_reason }}</div>@endif</td>
                            <td class="whitespace-nowrap text-end">
                                <form method="POST" action="{{ route('admin.marketers.approve', $q) }}" class="inline">@csrf<button class="btn btn-primary !px-3 !py-1.5 text-sm">{{ __('اعتماد') }}</button></form>
                                @if ($q->status === 'pending')<button type="button" class="btn btn-ghost !px-3 !py-1.5 text-sm text-rose-600 dark:text-rose-400" onclick='openForm("dlg-mk-deny", {}, @json(route('admin.marketers.reject', $q)))'>{{ __('رفض') }}</button>@endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
        <x-form-dialog id="dlg-mk-deny" :label="__('رفض طلب التسجيل')" :title="__('رفض طلب التسجيل')" :submit="__('رفض')" :action="'#'">
            <div class="sm:col-span-2"><label class="label" for="mk-deny-reason">{{ __('سبب الرفض') }}</label><input id="mk-deny-reason" name="reason" class="input" minlength="3" maxlength="255" required><p class="mt-1 text-xs text-slate-500">{{ __('يراه المسوّق في بوابته.') }}</p></div>
        </x-form-dialog>
    @elseif ($tab === 'payouts')
        <div class="card mt-4 overflow-x-auto" data-marketer-payouts>
            @if ($payouts->isEmpty())
                <x-empty>{{ __('لا توجد طلبات سحب.') }}</x-empty>
            @else
                <table class="table">
                    <thead><tr><th>{{ __('المسوّق') }}</th><th class="text-end">{{ __('المبلغ') }}</th><th>{{ __('الآيبان') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($payouts as $p)
                        @php $info = [$p->marketer->name, $f($p->amount), $p->iban ? trim(chunk_split($p->iban, 4, ' ')) : null]; @endphp
                        <tr>
                            <td><a href="{{ route('admin.marketers.show', $p->marketer) }}" class="font-medium hover:underline">{{ $p->marketer->name }}</a><div class="text-xs text-slate-500">{{ $p->holder }}</div></td>
                            <td class="text-end font-semibold tabular-nums">{{ $f($p->amount) }}</td>
                            <td dir="ltr" class="text-start font-mono text-xs">{{ $p->iban ? trim(chunk_split($p->iban, 4, ' ')) : '—' }}</td>
                            <td class="tabular-nums">{{ $p->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td>
                            <td><span class="badge {{ \App\Models\MarketerPayout::TONES[$p->status] ?? '' }}">{{ $p->statusLabel() }}</span>@if ($p->reference)<div class="text-xs text-slate-500">{{ $p->reference }}</div>@endif @if ($p->reject_reason)<div class="text-xs text-slate-500">{{ $p->reject_reason }}</div>@endif</td>
                            <td class="whitespace-nowrap text-end">
                                @if ($p->status === 'pending')
                                    <button type="button" class="btn btn-primary !px-3 !py-1.5 text-sm" onclick='openForm("dlg-mk-pay", {}, @json(route('admin.marketers.payouts.pay', $p))); mkInfo("dlg-mk-pay", @json($info))'>{{ __('سجّل التحويل') }}</button>
                                    <button type="button" class="btn btn-ghost !px-3 !py-1.5 text-sm text-rose-600 dark:text-rose-400" onclick='openForm("dlg-mk-reject", {}, @json(route('admin.marketers.payouts.reject', $p))); mkInfo("dlg-mk-reject", @json($info))'>{{ __('رفض') }}</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
        <x-form-dialog id="dlg-mk-pay" :label="__('تحويل رصيد مسوّق')" :title="__('تحويل رصيد مسوّق')" :submit="__('سجّل التحويل')" :action="'#'">
            <div class="text-sm sm:col-span-2" data-mk-info></div>
            <div class="sm:col-span-2"><label class="label" for="mkp-ref">{{ __('رقم الحوالة') }}</label><input id="mkp-ref" name="reference" class="input" required maxlength="100" dir="auto"></div>
            <p class="text-xs text-slate-500 sm:col-span-2">{{ __('حوّل المبلغ إلى الآيبان من حساب المنصة أولًا، ثم سجّل رقم الحوالة هنا.') }}</p>
        </x-form-dialog>
        <x-form-dialog id="dlg-mk-reject" :label="__('رفض طلب السحب')" :title="__('رفض طلب السحب')" :submit="__('رفض')" :action="'#'">
            <div class="text-sm sm:col-span-2" data-mk-info></div>
            <div class="sm:col-span-2"><label class="label" for="mkr-reason">{{ __('سبب الرفض') }}</label><input id="mkr-reason" name="reason" class="input" required minlength="3" maxlength="255" placeholder="{{ __('مثال: الآيبان غير صحيح') }}"></div>
            <p class="text-xs text-slate-500 sm:col-span-2">{{ __('يرى المسوّق السبب في بوابته، وتعود عمولاته قابلة للسحب.') }}</p>
        </x-form-dialog>
    @else
        <form method="POST" action="{{ route('admin.marketers.settings') }}" class="mt-4 space-y-4" data-marketer-settings>@csrf @method('PUT')
            <section class="card space-y-4">
                <label class="fd-check"><input type="hidden" name="on" value="0"><input type="checkbox" name="on" value="1" @checked($settings['on'])><span><span class="block font-medium">{{ __('التسويق بالعمولة مفعّل') }}</span><span class="text-xs text-slate-500">{{ __('عند الإيقاف لا تُقبل الرموز ولا تُحسب عمولات جديدة') }}</span></span></label>
                <label class="fd-check"><input type="hidden" name="auto_approve" value="0"><input type="checkbox" name="auto_approve" value="1" @checked($settings['auto_approve'])><span><span class="block font-medium">{{ __('اعتماد التسجيل الذاتي تلقائيًا') }}</span><span class="text-xs text-slate-500">{{ __('يأخذ المسوّق رمزه فور تأكيد جواله، دون مراجعة. صفحة التسجيل: :url', ['url' => route('marketer.join')]) }}</span></span></label>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div><label class="label">{{ __('خصم المشترك') }}</label><div class="flex gap-2"><input name="discount" type="number" step="0.0001" min="0" class="input tabular-nums" value="{{ old('discount', $settings['discount']) }}" required dir="ltr">
                        <select name="discount_type" class="input w-28 shrink-0">@foreach (\App\Platform\Marketing::TYPES as $k => $l)<option value="{{ $k }}" @selected($settings['discount_type'] === $k)>{{ $k === 'pct' ? '%' : __('ر.س') }}</option>@endforeach</select></div></div>
                    <div><label class="label">{{ __('عمولة المسوّق') }}</label><div class="flex gap-2"><input name="commission" type="number" step="0.0001" min="0" class="input tabular-nums" value="{{ old('commission', $settings['commission']) }}" required dir="ltr">
                        <select name="commission_type" class="input w-28 shrink-0">@foreach (\App\Platform\Marketing::TYPES as $k => $l)<option value="{{ $k }}" @selected($settings['commission_type'] === $k)>{{ $k === 'pct' ? '%' : __('ر.س') }}</option>@endforeach</select></div></div>
                    <div><label class="label">{{ __('مدة تعليق العمولة (أيام)') }}</label><input name="hold_days" type="number" min="0" class="input tabular-nums" value="{{ old('hold_days', $settings['hold_days']) }}" required></div>
                    <div><label class="label">{{ __('أقل مبلغ للسحب (ر.س)') }}</label><input name="min_payout" type="number" step="0.01" min="0" class="input tabular-nums" value="{{ old('min_payout', $settings['min_payout']) }}" required></div>
                    <div><label class="label">{{ __('عمولة التجديد') }}</label><select name="renewals" class="input">@foreach (\App\Platform\Marketing::RENEWALS as $k => $l)<option value="{{ $k }}" @selected($settings['renewals'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
                    <div><label class="label">{{ __('مدة عمولة التجديد (أشهر)') }}</label><input name="renewal_months" type="number" min="1" max="120" class="input tabular-nums" value="{{ old('renewal_months', $settings['renewal_months']) }}"></div>
                    <div><label class="label">{{ __('مدة حفظ الرابط (أيام)') }}</label><input name="cookie_days" type="number" min="1" class="input tabular-nums" value="{{ old('cookie_days', $settings['cookie_days']) }}" required></div>
                </div>
                <p class="text-xs leading-6 text-slate-500">{{ __('الخصم والعمولة من سعر الباقة قبل الخصم. مثال بالافتراضي: اشتراك 1500 ← يدفع المشترك 1450، ويكسب المسوّق 100.') }}</p>
            </section>
            <section class="card overflow-x-auto">
                <h2 class="font-bold">{{ __('نسب خاصة لكل باقة ومدة') }}</h2>
                <p class="mt-1 text-xs text-slate-500">{{ __('اترك الحقل فارغًا ليأخذ الافتراضي. وتظهر بجانب كل مدة النتيجة على سعرها.') }}</p>
                <table class="table mt-3">
                    <thead><tr><th>{{ __('الباقة والمدة') }}</th><th class="text-end">{{ __('السعر') }}</th><th>{{ __('خصم المشترك') }}</th><th>{{ __('عمولة المسوّق') }}</th><th class="text-end">{{ __('يدفع / يكسب') }}</th></tr></thead>
                    <tbody>
                    @foreach ($plans as $plan)
                        @foreach ($plan->cycles() as $cycle)
                            @php $r = \App\Platform\Marketing::rate($plan->id, $cycle); $own = $settings['rates'][$plan->id][$cycle] ?? null; $price = $plan->price($cycle);
                                $disc = round(min($price, $r['discount_type'] === 'fixed' ? $r['discount'] : $price * $r['discount'] / 100), 2); $comm = round(min($price, $r['commission_type'] === 'fixed' ? $r['commission'] : $price * $r['commission'] / 100), 2); @endphp
                            <tr>
                                <td><span class="font-medium">{{ $plan->label() }}</span> · {{ __(\App\Models\Subscription::CYCLES[$cycle]) }}</td>
                                <td class="text-end tabular-nums">{{ $f($price) }}</td>
                                <td><div class="flex min-w-40 gap-1"><input name="rates[{{ $plan->id }}][{{ $cycle }}][discount]" type="number" step="0.0001" min="0" class="input !py-1.5 tabular-nums" value="{{ $own['discount'] ?? '' }}" placeholder="{{ $pct($settings['discount']) }}" dir="ltr">
                                    <select name="rates[{{ $plan->id }}][{{ $cycle }}][discount_type]" class="input w-20 shrink-0 !py-1.5">@foreach (\App\Platform\Marketing::TYPES as $k => $l)<option value="{{ $k }}" @selected(($own['discount_type'] ?? $settings['discount_type']) === $k)>{{ $k === 'pct' ? '%' : __('ر.س') }}</option>@endforeach</select></div></td>
                                <td><div class="flex min-w-40 gap-1"><input name="rates[{{ $plan->id }}][{{ $cycle }}][commission]" type="number" step="0.0001" min="0" class="input !py-1.5 tabular-nums" value="{{ $own['commission'] ?? '' }}" placeholder="{{ $pct($settings['commission']) }}" dir="ltr">
                                    <select name="rates[{{ $plan->id }}][{{ $cycle }}][commission_type]" class="input w-20 shrink-0 !py-1.5">@foreach (\App\Platform\Marketing::TYPES as $k => $l)<option value="{{ $k }}" @selected(($own['commission_type'] ?? $settings['commission_type']) === $k)>{{ $k === 'pct' ? '%' : __('ر.س') }}</option>@endforeach</select></div></td>
                                <td class="whitespace-nowrap text-end tabular-nums"><bdi>{{ $f($price - $disc) }}</bdi> / <bdi>{{ $f($comm) }}</bdi></td>
                            </tr>
                        @endforeach
                    @endforeach
                    </tbody>
                </table>
            </section>
            <div><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
        </form>
    @endif

    @include('admin.partials.marketer-dialog')
    <script>
        // بيانات الطلب في نافذتي التحويل والرفض: كل جزء في <bdi> حتى لا يختلط الاتجاه
        function mkInfo(id, parts) {
            document.querySelector('#' + id + ' [data-mk-info]').replaceChildren(...parts.filter(Boolean).flatMap((t, i) => { const b = document.createElement('bdi'); b.textContent = t; if (i === 0) b.className = 'font-bold'; if (i === 2) { b.dir = 'ltr'; b.className = 'font-mono'; } return i ? [' · ', b] : [b]; }));
        }
    </script>
</x-layouts.admin>
