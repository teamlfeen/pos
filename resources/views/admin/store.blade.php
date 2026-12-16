<x-layouts.admin :title="$store->name" :subtitle="__('سُجّل في :date', ['date' => $store->created_at->timezone(config('app.display_timezone'))->format('Y-m-d')])">
    @php
        $tz = config('app.display_timezone');
        $fmt = fn ($d) => $d?->timezone($tz)->format('Y-m-d');
        $local = fn ($d) => $d?->timezone($tz)->format('Y-m-d\TH:i');
    @endphp
    <x-slot:actions>
        <a href="{{ route('admin.stores.index') }}" class="btn btn-ghost">{{ __('كل المتاجر') }}</a>
        @if ($sub)
            <button type="button" class="btn btn-primary" onclick="openForm('dlg-payment', {plan_id: '{{ $sub->requested_plan_id ?? $sub->plan_id }}', cycle: '{{ $sub->requested_cycle ?? $sub->cycle }}'}, '{{ route('admin.stores.payment', $store) }}', 'POST'); syncAmount()">{{ __('تسجيل دفعة') }}</button>
            @if ($sub->status === 'suspended')
                <form method="POST" action="{{ route('admin.stores.resume', $store) }}">@csrf<button class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('تشغيل المتجر') }}</button></form>
            @else
                <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" onclick="document.getElementById('dlg-suspend').showModal()">{{ __('إيقاف المتجر') }}</button>
            @endif
        @endif
    </x-slot:actions>

    @if ($store->is_demo)
        {{-- المنشأة التجريبية (TAS-3043) --}}
        <section class="card mb-4 flex flex-wrap items-center gap-x-6 gap-y-3 border-dashed" data-demo-store>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2"><span class="badge badge-warn">{{ __('تجريبية') }}</span><h2 class="font-bold">{{ __('منشأة تجريبية') }}</h2></div>
                <p class="mt-1 text-sm text-slate-500">{{ __('الدفع في متجرها الإلكتروني بوضع التجربة (بطاقات HyperPay التجريبية ومحاكي تابي وتمارا)، ولا يدخل في محفظة المتجر ولا التسويات، ولا تُحسب في إحصاءات المنصة وإيراداتها.') }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" onclick="document.getElementById('dlg-demo-real').showModal()">{{ __('تحويل إلى منشأة حقيقية') }}</button>
                <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" onclick="document.getElementById('dlg-demo-delete').showModal()">{{ __('حذف المنشأة') }}</button>
            </div>
        </section>
    @endif

    {{-- سجل التاجر في تبويبات (TAS-3168، واختُصرت في TAS-3448): التبويب يبقى بعد الحفظ، ورابط #قسم يفتح تبويبه، وروابط التبويبات القديمة (#tab-payments…) تفتح التبويب الذي ضمّها --}}
    <div data-tabs="store" data-remember>
    <div class="tabs mb-4" role="tablist" aria-label="{{ __('سجل :name', ['name' => $store->name]) }}">
        <button type="button" role="tab" class="tab" data-tab="overview">{{ __('نظرة عامة') }}</button>
        <button type="button" role="tab" class="tab" data-tab="channels" data-tab-alias="activities">{{ __('القنوات والفروع') }} <span class="tab-count">{{ $store->branches->count() }}</span></button>
        <button type="button" role="tab" class="tab" data-tab="billing" data-tab-alias="addons">{{ __('الاشتراك والإضافات') }}</button>
        @php $settingsDue = ($store->legal_status === 'pending' ? 1 : 0) + $store->sectorRequests()->where('status', 'pending')->count(); @endphp
        <button type="button" role="tab" class="tab" data-tab="settings" data-tab-alias="payments legal">{{ __('الإعدادات') }}@if ($settingsDue) <span class="tab-count" data-settings-due>{{ $settingsDue }}</span>@endif</button>
        <button type="button" role="tab" class="tab" data-tab="log">{{ __('السجل') }}</button>
    </div>

    <div class="grid gap-4 lg:grid-cols-3" data-panel="overview" role="tabpanel">
        <section class="card">
            <h2 class="font-bold">{{ __('المنشأة والمالك') }}</h2>
            <dl class="mt-3 space-y-2 text-sm">
                <div><dt class="text-slate-500">{{ __('المالك') }}</dt><dd>{{ $owner?->name ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">{{ __('البريد') }}</dt><dd class="flex flex-wrap items-center justify-between gap-2"><span dir="ltr">{{ $owner?->email ?? '—' }}</span>@if ($owner)<span @class(['badge', 'badge-good' => $owner->email_verified_at, 'badge-warn' => ! $owner->email_verified_at]) data-owner-email="{{ $owner->email_verified_at ? 'verified' : 'unverified' }}">{{ $owner->email_verified_at ? __('موثّق') : __('غير موثّق') }}</span>@endif</dd></div>
                <div><dt class="text-slate-500">{{ __('الجوال') }}</dt><dd class="flex flex-wrap items-center justify-between gap-2"><span dir="ltr">{{ $owner?->phone ?? '—' }}</span>@if ($owner?->phone)<span @class(['badge', 'badge-good' => $owner->phone_verified_at, 'badge-warn' => ! $owner->phone_verified_at])>{{ $owner->phone_verified_at ? __('موثّق') : __('غير موثّق') }}</span>@endif</dd></div>
                @unless ($store->legal_type === 'freelance')<div><dt class="text-slate-500">{{ __('الرقم الضريبي') }}</dt><dd dir="ltr" class="text-end">{{ $store->vat_number ?? '—' }}</dd></div>@endunless
                <div><dt class="text-slate-500">{{ __('نوع الكيان') }}</dt><dd>{{ isset(\App\Models\Establishment::LEGAL_TYPES[$store->legal_type]) ? __(\App\Models\Establishment::LEGAL_TYPES[$store->legal_type]) : '—' }} · <a href="#legal" class="hover:underline">{{ __(\App\Models\Establishment::LEGAL_STATES[$store->legal_status][0] ?? '') }}</a></dd></div>
                {{-- شارة «صُنع بحب في لفين» (TAS-3191): نقرات الشارة في هذا المتجر، ومن اشترك منها، ومن أي متجر جاء هو --}}
                @php $badgeSignups = \App\Models\Establishment::query()->where('referred_by_establishment_id', $store->id)->count(); $badgeFrom = $store->referred_by_establishment_id ? \App\Models\Establishment::find($store->referred_by_establishment_id) : null; @endphp
                <div data-made-stats><dt class="text-slate-500">{{ __('شارة «صُنع بحب في لفين»') }}</dt><dd>{{ __('النقرات :c · المشتركون منها :s', ['c' => number_format($store->badge_clicks), 's' => $badgeSignups]) }}@if ($badgeFrom)<span class="block text-xs text-slate-500" data-made-from>{{ __('جاء هذا المتجر من شارة') }} <a href="{{ route('admin.stores.show', $badgeFrom) }}" class="font-semibold hover:underline">{{ $badgeFrom->name }}</a></span>@endif</dd></div>
                <div><dt class="text-slate-500">{{ __('آخر دخول') }}</dt><dd><bdi>{{ $stats['last_login'] ? \Illuminate\Support\Carbon::parse($stats['last_login'])->timezone($tz)->format('Y-m-d H:i') : '—' }}</bdi></dd></div>
            </dl>
            @if ($owner)
                {{-- بيانات دخول المالك (TAS-3051): كل إجراء بسبب يُسجَّل ويُشعَر المالك بالبريد --}}
                <div class="mt-4 flex flex-wrap gap-2 border-t border-slate-200 pt-3 dark:border-slate-800" data-owner-actions>
                    <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" onclick="openForm('dlg-owner', {name: @js($owner->name), email: @js($owner->email), phone: @js($owner->phone)}, '{{ route('admin.stores.owner', $store) }}', 'PUT')">{{ __('تعديل بيانات المالك') }}</button>
                    <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" onclick="openForm('dlg-owner-pass')">{{ $owner->isPendingInvite() ? __('إعادة إرسال الدعوة') : __('رابط تعيين كلمة المرور') }}</button>
                    @unless ($owner->email_verified_at)
                        <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" onclick="openForm('dlg-owner-verify')">{{ __('إعادة إرسال التوثيق') }}</button>
                    @endunless
                </div>
            @endif
        </section>
        <section class="card">
            <h2 class="font-bold">{{ __('استخدام الباقة') }}</h2>
            <div class="mt-3 space-y-3">
                {{-- لا صناديق لمتجر لا يبيع من نقطة البيع (TAS-3558) --}}
                @foreach (\App\Models\Plan::LIMIT_LABELS as $key => $label)
                    @continue($key === 'registers' && ! $record['channels']['show']['pos'])
                    @php $max = $sub?->plan?->limit($key); @endphp
                    <div class="flex justify-between text-sm"><span>{{ __($label) }}</span><bdi class="font-bold">{{ $usage[$key] }} / {{ $max ?? '∞' }}</bdi></div>
                @endforeach
                <div class="flex justify-between border-t border-slate-200 pt-3 text-sm dark:border-slate-800"><span>{{ __('الأصناف') }}</span><span class="font-bold tabular-nums">{{ $stats['products'] }}</span></div>
                <div class="flex justify-between text-sm"><span>{{ __('فواتير البيع') }}</span><span class="font-bold tabular-nums">{{ $stats['invoices'] }}</span></div>
                <div class="flex justify-between text-sm"><span>{{ __('إجمالي المبيعات') }}</span><span class="font-bold"><bdi>{{ number_format($stats['sales'], 2) }}</bdi> <x-sar /></span></div>
            </div>
        </section>
        <section class="card">
            <div class="flex items-center justify-between gap-2">
                <h2 class="font-bold">{{ __('الاشتراك') }}</h2>
                @if ($sub)<span class="badge {{ $sub->stateBadge() }}" data-sub-state="{{ $sub->state() }}">{{ $sub->stateLabel() }}</span>@endif
            </div>
            @if ($sub)
                <dl class="mt-3 space-y-2 text-sm">
                    @if (is_array($sub->services))
                        {{-- الاشتراك بالخدمات (TAS-3498): الخدمات المختارة بدل اسم الباقة (TAS-3558) --}}
                        <div class="flex justify-between gap-3" data-sub-services><dt class="shrink-0 text-slate-500">{{ __('الخدمات') }}</dt><dd class="text-end">{{ \App\Platform\ServicePricing::catalog()->whereIn('key', $sub->services)->map(fn ($c) => $c->label())->implode(app()->getLocale() === 'ar' ? '، ' : ', ') ?: '—' }} · {{ __(\App\Models\Subscription::CYCLES[$sub->cycle] ?? '') }}</dd></div>
                    @else
                        <div class="flex justify-between"><dt class="text-slate-500">{{ __('الباقة') }}</dt><dd>{{ $sub->plan->label() }} · {{ __(\App\Models\Subscription::CYCLES[$sub->cycle] ?? '') }}</dd></div>
                    @endif
                    <div class="flex justify-between"><dt class="text-slate-500">{{ __(['pending' => 'آخر موعد للدفع', 'trial' => 'نهاية المهلة'][$sub->status] ?? 'نهاية الفترة') }}</dt><dd><bdi>{{ $fmt($sub->endsOn()) ?? __('بلا نهاية') }}</bdi></dd></div>
                    @if ($sub->started_at)<div class="flex justify-between"><dt class="text-slate-500">{{ __('ضمان الاسترداد') }}</dt><dd>@if ($sub->refunded_at){{ __('استُخدم في') }} <bdi>{{ $fmt($sub->refunded_at) }}</bdi>@elseif ($sub->inGuarantee()){{ __('حتى') }} <bdi>{{ $fmt($sub->guaranteeEndsOn()) }}</bdi>@else {{ __('انتهى') }} @endif</dd></div>@endif
                    @if ($sub->refunded_at)<div class="flex justify-between"><dt class="text-slate-500">{{ __('المسترد') }}</dt><dd><bdi>{{ number_format($sub->refund_amount, 2) }}</bdi> <x-sar /> · <bdi dir="ltr">{{ $sub->refund_reference }}</bdi></dd></div>@endif
                    @if ($sub->suspend_reason)<div><dt class="text-slate-500">{{ __('سبب الإيقاف') }}</dt><dd>{{ $sub->suspend_reason }}</dd></div>@endif
                    @if ($sub->requestedPlan)<div class="rounded-lg bg-slate-100 p-2 dark:bg-slate-800">{{ __('طلب المالك:') }} {{ $sub->requestedPlan->label() }} ({{ __(\App\Models\Subscription::CYCLES[$sub->requested_cycle] ?? '') }}) — <bdi>{{ $fmt($sub->requested_at) }}</bdi></div>@endif
                    @if ($sub->hasOpenCancellation())
                        <div class="rounded-lg border border-slate-300 p-3 dark:border-slate-700" data-cancel-request>
                            <p class="font-bold">{{ $sub->cancel_refund ? __('طلب إلغاء واسترداد (ضمان)') : __('طلب إلغاء: ينتهي مع الفترة المدفوعة') }} — <bdi>{{ $fmt($sub->cancel_requested_at) }}</bdi></p>
                            <p class="mt-1 text-slate-600 dark:text-slate-300">{{ $sub->cancel_reason }}</p>
                            @if ($sub->cancel_refund)
                                <p class="mt-1">{{ __('المستحق:') }} <bdi class="font-bold">{{ number_format($sub->paidTotal(), 2) }}</bdi> <x-sar /></p>
                                <button type="button" class="btn btn-primary mt-2 w-full" onclick="openForm('dlg-refund', {amount: '{{ $sub->paidTotal() }}'}, '{{ route('admin.stores.refund', $store) }}', 'POST')">{{ __('تسجيل الاسترداد') }}</button>
                            @endif
                        </div>
                    @endif
                    @if ($sub->admin_notes)<div><dt class="text-slate-500">{{ __('ملاحظات') }}</dt><dd class="whitespace-pre-line">{{ $sub->admin_notes }}</dd></div>@endif
                </dl>
            @else
                <p class="mt-3 text-sm text-slate-500">{{ __('لا يوجد اشتراك. أنشئ اشتراكًا من الزر أدناه.') }}</p>
            @endif
            <button type="button" class="btn btn-ghost mt-4 w-full border border-slate-300 dark:border-slate-700" onclick="openForm('dlg-sub', {{ Js::from([
                'plan_id' => $sub?->plan_id ?? $plans->first()?->id, 'cycle' => $sub?->cycle ?? 'monthly',
                'status' => in_array($sub?->status, ['pending', 'trial', 'active', 'cancelled'], true) ? $sub->status : 'active',
                'trial_ends_at' => $local($sub?->trial_ends_at), 'pay_by' => $local($sub?->pay_by), 'ends_at' => $local($sub?->ends_at), 'admin_notes' => $sub?->admin_notes,
            ]) }}, '{{ route('admin.stores.subscription', $store) }}')">{{ __('تعديل الاشتراك') }}</button>
        </section>
    </div>

    {{-- ملخص السجل: كل بطاقة تفتح تبويبها --}}
    @php $rc = $record['channels']; @endphp
    <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4" data-panel="overview" role="tabpanel" data-record-summary>
        {{-- القنوات التي تخص المنشأة فقط (TAS-3558): لا منيو لمتجر بلا إضافته، ولا صناديق لمتجر إلكتروني وحده --}}
        @php
            $rcParts = array_filter([
                $rc['show']['stores'] ? __('المتاجر :n', ['n' => $rc['stores']->count()]) : null,
                $rc['show']['menus'] ? __('المنيو :n', ['n' => $rc['menus']->where('on', true)->count()]) : null,
                $rc['show']['pos'] ? __('الصناديق :n', ['n' => $rc['registers']]) : null,
            ]);
        @endphp
        <x-stat :label="__('قنوات البيع')" :value="implode(' · ', $rcParts) ?: '—'" :hint="__('أجهزة التطبيقات :d', ['d' => $rc['app'] + $rc['desktop']])" href="#tab-channels" />
        <x-stat :label="__('الأنشطة والفروع')" :value="__('الأنشطة :a · الفروع :b', ['a' => $store->activities->where('is_active', true)->count(), 'b' => $store->branches->count()])" :hint="$store->branches->where('site_type', 'cloud')->count() ? __('الفروع السحابية: :n', ['n' => $store->branches->where('site_type', 'cloud')->count()]) : null" href="#tab-channels" />
        {{-- كل الإضافات المفعّلة للمنشأة، لا المدفوعة وحدها (TAS-3558): المتجر الإلكتروني المفعّل مع خدمته كان يظهر 0 --}}
        <x-stat :label="__('الإضافات المفعّلة')" :value="count(\App\Support\Addons::enabled($store))" :hint="__('الخدمات المطلوبة: :n', ['n' => $record['serviceOrders']->count()])" href="#tab-billing" />
        <x-stat :label="__('المسوق')" :value="$record['marketer']?->name ?? __('بلا مسوق')" :hint="$record['marketer']?->code" href="#tab-billing" />
    </div>

    <div data-panel="channels" role="tabpanel" hidden>@include('admin.partials.store-channels')</div>

    <div data-panel="channels" role="tabpanel" hidden>@include('admin.partials.store-activities')</div>

    {{-- هوية الفروع (TAS-2971): ميزة تمنحها المنصة، ثم يضبط التاجر لكل فرع علامته من صفحة الفروع --}}
    @php
        $bbOn = \App\Support\BranchBrand::enabled($store);
    @endphp
    <section class="card mt-4 overflow-x-auto p-0" id="branch-brands" data-panel="channels" role="tabpanel" hidden data-branch-brands="{{ $bbOn ? 'on' : 'off' }}">
        <div class="flex flex-wrap items-start justify-between gap-3 px-5 pt-4">
            <div class="min-w-0">
                <h2 class="font-bold">{{ __('الفروع') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ __('هوية الفروع') }}: <span @class(['font-semibold', 'text-emerald-700 dark:text-emerald-400' => $bbOn])>{{ $bbOn ? __('مفعّلة') : __('غير مفعّلة') }}</span> · {{ $record['channels']['show']['menus'] && $record['channels']['show']['pos'] ? __('لكل فرع اسم علامة وشعار ولون تظهر لعملائه في المنيو والفواتير وشاشة العميل.')
                    : ($record['channels']['show']['pos'] ? __('لكل فرع اسم علامة وشعار ولون تظهر لعملائه في الفواتير وشاشة العميل.')
                        : ($record['channels']['show']['menus'] ? __('لكل فرع اسم علامة وشعار ولون تظهر لعملائه في المنيو والفواتير.') : __('لكل فرع اسم علامة وشعار ولون تظهر لعملائه في الفواتير.'))) }}</p>
            </div>
            <form method="POST" action="{{ route('admin.stores.branch-brands', $store) }}">@csrf<input type="hidden" name="on" value="{{ $bbOn ? 0 : 1 }}">
                <button @class(['btn', 'btn-primary' => ! $bbOn, 'btn-ghost border border-slate-300 dark:border-slate-700' => $bbOn])>{{ $bbOn ? __('إلغاء هوية الفروع') : __('تفعيل هوية الفروع') }}</button>
            </form>
        </div>
        @if ($log = $store->branch_brands['log'] ?? [])
            <ul class="mx-5 mt-3 space-y-1 border-s-2 border-slate-200 ps-3 text-xs text-slate-500 dark:border-slate-700">
                @foreach (array_slice($log, 0, 5) as $entry)
                    <li>{{ $entry['on'] ? __('فعّلها') : __('ألغاها') }} <span class="font-medium text-slate-700 dark:text-slate-300">{{ $entry['by'] ?: '—' }}</span> · <bdi dir="ltr">{{ \Illuminate\Support\Carbon::parse($entry['at'])->timezone($tz)->format('Y-m-d H:i') }}</bdi></li>
                @endforeach
            </ul>
        @endif
        <table class="table mt-2">
            <thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('الهاتف') }}</th>@if ($bbOn)<th>{{ __('العلامة') }}</th>@endif</tr></thead>
            <tbody>
            @forelse ($store->branches as $b)
                <tr><td dir="ltr" class="text-end">{{ $b->code }}</td><td>{{ $b->name }}</td><td dir="ltr" class="text-end">{{ $b->phone ?? '—' }}</td>
                    @if ($bbOn)<td>{{ \App\Support\BranchBrand::active($b->setRelation('establishment', $store)) ? \App\Support\BranchBrand::name($b, $store) : __('هوية المنشأة') }}</td>@endif</tr>
            @empty
                <x-empty-row :cols="$bbOn ? 4 : 3">{{ __('لا توجد فروع.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
    </section>

    {{-- نسخ تطبيق سطح المكتب المرتبطة (TAS-3110): إلغاء الاشتراك يُبطلها كلها تلقائيًا قبل حفظه --}}
    @if ($record['channels']['show']['pos'])
    <section class="card mt-4 overflow-x-auto p-0" id="desktop-devices" data-panel="channels" role="tabpanel" hidden>
        <div class="flex flex-wrap items-start justify-between gap-3 px-5 pt-4">
            <div class="min-w-0">
                <h2 class="font-bold">{{ __('أجهزة تطبيق سطح المكتب') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ __('كل نسخة مثبتة تتحقق من ترخيصها كل 30 دقيقة، وتتوقف بعد 72 ساعة دون اتصال. إلغاء الاشتراك يُبطلها كلها ويمسح بياناتها من الأجهزة.') }}</p>
            </div>
            @if ($desktopDevices->contains(fn ($d) => ! $d->isRevoked()))
                <form method="POST" action="{{ route('admin.stores.desktop.revoke-all', $store) }}" onsubmit="return confirm(@js(__('إبطال كل أجهزة المتجر؟')))">@csrf @method('DELETE')<button class="btn btn-ghost border border-slate-300 text-rose-600 dark:text-rose-400 dark:border-slate-700">{{ __('إبطال الكل') }}</button></form>
            @endif
        </div>
        <div class="mt-2">@include('partials.desktop-devices', ['devices' => $desktopDevices, 'revokeUrl' => fn ($d) => route('admin.stores.desktop.revoke', [$store, $d])])</div>
    </section>
    @endif

    <section class="card mt-4 overflow-x-auto p-0" id="subscription-payments" data-panel="billing" role="tabpanel" hidden>
        <h2 class="px-5 pt-4 font-bold">{{ __('مدفوعات الاشتراك') }}</h2>
        <table class="table mt-2">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('الباقة') }}</th><th>{{ __('الفترة') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('الطريقة') }}</th><th>{{ __('المرجع') }}</th><th>{{ __('سجّلها') }}</th></tr></thead>
            <tbody>
            @forelse ($payments as $p)
                <tr>
                    <td><bdi>{{ $fmt($p->created_at) }}</bdi></td>
                    <td>{{ $p->plan->label() }} · {{ __(\App\Models\Subscription::CYCLES[$p->cycle] ?? '') }} × {{ $p->periods }}</td>
                    <td>{{ __('من') }} <bdi>{{ $fmt($p->period_from) }}</bdi> {{ __('إلى') }} <bdi>{{ $fmt($p->period_to) }}</bdi></td>
                    <td><bdi>{{ number_format($p->amount, 2) }}</bdi> <x-sar /></td>
                    <td>{{ __(\App\Models\SubscriptionPayment::METHODS[$p->method] ?? \App\Payments\Bnpl::NAMES[$p->method] ?? $p->method) }}</td>
                    <td dir="ltr" class="text-end">{{ $p->reference ?? '—' }}</td>
                    <td>{{ $p->recorder?->name ?? ($p->online_payment_id ? __('الدفع الإلكتروني') : '—') }}</td>
                </tr>
            @empty
                <x-empty-row cols="7">{{ __('لا توجد مدفوعات.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
    </section>

    <section class="card mt-4 overflow-x-auto p-0" data-store-online data-panel="billing" role="tabpanel" hidden>
        <div class="flex flex-wrap items-center justify-between gap-2 px-5 pt-4">
            <h2 class="font-bold">{{ __('الدفع الإلكتروني والتجديد التلقائي') }}</h2>
            <p class="text-sm text-slate-500">
                @if ($card) {{ __('البطاقة:') }} <bdi>{{ $card->label() }}</bdi>@if ($card->expiryText()) · {{ __('تنتهي') }} <bdi dir="ltr">{{ $card->expiryText() }}</bdi>@endif @else {{ __('لا توجد بطاقة محفوظة') }} @endif
                · {{ __('التجديد التلقائي:') }} <b>{{ $sub?->auto_renew && $card ? __('يعمل') : __('متوقف') }}</b>
                @if ($sub?->renew_error) · {{ __('آخر خطأ:') }} {{ $sub->renew_error }} ({{ __(':n محاولة', ['n' => $sub->renew_attempts]) }})@endif
            </p>
        </div>
        <table class="table mt-2">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('البند') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('الوسيلة') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('رمز النتيجة') }}</th><th>{{ __('المرجع') }}</th><th>{{ __('الفاتورة') }}</th></tr></thead>
            <tbody>
            @forelse ($online as $o)
                <tr class="whitespace-nowrap">
                    <td><bdi>{{ $o->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</bdi></td>
                    <td>{{ $o->label() }}@if ($o->recurring) <span class="badge">{{ __('تلقائي') }}</span>@endif</td>
                    <td><bdi>{{ number_format($o->amount, 2) }}</bdi> <x-sar /></td>
                    <td>{{ $o->methodLabel() }}@if ($o->last4) <bdi dir="ltr">•••• {{ $o->last4 }}</bdi>@endif</td>
                    <td><span class="badge {{ $o->statusBadge() }}">{{ $o->statusLabel() }}</span></td>
                    <td dir="ltr" class="text-end font-mono text-xs" title="{{ $o->result_message }}">{{ $o->result_code ?? '—' }}</td>
                    <td dir="ltr" class="text-end font-mono text-xs">{{ $o->merchant_reference }}</td>
                    <td>@if ($o->status === 'paid' && $o->purpose !== 'store_order')<a class="underline" href="{{ route('admin.payments.invoice', $o) }}" target="_blank" rel="noopener">{{ __('عرض') }}</a>@else — @endif</td>
                </tr>
            @empty
                <x-empty-row cols="8">{{ __('لا توجد مدفوعات إلكترونية.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
    </section>

    {{-- إضافات المتجر: النوع والمبلغ والتجديد والحالة والفواتير والحركات (TAS-2882) --}}
    <section class="mt-4" id="addons" data-store-addons data-panel="billing" role="tabpanel" hidden>
        <h2 class="mb-2 font-bold">{{ __('الإضافات') }}</h2>
        @include('partials.addon-ledger', ['invoiceRoute' => 'admin.payments.invoice'])
    </section>

    <div data-panel="billing" role="tabpanel" hidden>@include('admin.partials.store-services')</div>

    {{-- رصيد الرسائل (TAS-2883): الرصيد واستهلاك الشهر، ومنحة أو تعديل بسبب يراه التاجر في سجل الشحن --}}
    @php
        $mcUsage = \App\Services\MessageCredits::usage($store, now($tz)->startOfMonth()->utc(), now());
        $mcMoves = \App\Models\MessageCreditMove::query()->where('establishment_id', $store->id)->latest('id')->limit(5)->get();
    @endphp
    <section class="card mt-4" id="message-credits" data-panel="billing" role="tabpanel" hidden data-message-credits>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-bold">{{ __('رصيد الرسائل') }}</h2>
            <span class="text-lg font-extrabold tabular-nums" data-mc-balance><bdi>{{ number_format(\App\Services\MessageCredits::balance($store), 2) }}</bdi> <x-sar /></span>
        </div>
        <p class="mt-1 text-xs text-slate-500">{{ __('هذا الشهر: :sent رسالة ثانوية بـ :cost ريال، و:blocked لم تُرسل لنفاد الرصيد.', ['sent' => array_sum(array_column($mcUsage, 'sent')), 'cost' => number_format(array_sum(array_column($mcUsage, 'cost')), 2), 'blocked' => array_sum(array_column($mcUsage, 'blocked'))]) }}</p>
        <form method="POST" action="{{ route('admin.stores.message-credits', $store) }}" class="mt-4 grid gap-3 sm:grid-cols-[10rem_10rem_1fr_auto] sm:items-end">
            @csrf
            <div>
                <label class="label" for="mc-type">{{ __('العملية') }}</label>
                <select id="mc-type" name="type" class="input" required><option value="grant">{{ __('منحة') }}</option><option value="adjust">{{ __('تعديل (+/−)') }}</option></select>
            </div>
            <div>
                <label class="label" for="mc-amount">{{ __('المبلغ') }}</label>
                <input id="mc-amount" name="amount" type="number" step="0.01" class="input" value="{{ old('amount') }}" required>
            </div>
            <div>
                <label class="label" for="mc-note">{{ __('السبب') }}</label>
                <input id="mc-note" name="note" class="input" maxlength="200" value="{{ old('note') }}" placeholder="{{ __('يظهر للتاجر في سجل الشحن') }}" required>
            </div>
            <button class="btn btn-primary">{{ __('تنفيذ') }}</button>
        </form>
        @if ($mcMoves->isNotEmpty())
            <ul class="mt-4 divide-y divide-slate-100 text-sm dark:divide-slate-800">
                @foreach ($mcMoves as $mv)
                    <li class="flex flex-wrap justify-between gap-2 py-2"><span>{{ __(\App\Models\MessageCreditMove::TYPES[$mv->type] ?? $mv->type) }} · {{ $mv->note ? __($mv->note) : '' }}@if ($mv->by_name) <span class="text-xs text-slate-500">— {{ $mv->by_name }}</span>@endif</span><span class="tabular-nums"><bdi dir="ltr">{{ ((float) $mv->amount >= 0 ? '+' : '').number_format($mv->amount, 2) }}</bdi> · <bdi>{{ $mv->created_at->timezone($tz)->format('Y-m-d') }}</bdi></span></li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- إعدادات التاجر (TAS-3448): مدفوعاته وبيئة الدفع والتوثيق والضوابط في تبويب واحد، والروابط تنقل إلى كل قسم --}}
    {{-- ضوابط البيع تتبع قنوات المنشأة (BUG-4209): لا يظهر للمتجر الإلكتروني وحده ما يخص نقطة البيع أو التأجير --}}
    @php $pcControls = \App\Platform\PosControls::applicable($store); $pcTitle = \App\Platform\PosControls::title($pcControls); @endphp
    <nav class="card flex flex-wrap items-center gap-2 !py-3" data-panel="settings" role="tabpanel" hidden aria-label="{{ __('أقسام الإعدادات') }}" data-settings-jump>
        @foreach (array_filter(['lfeen-merchant' => 'بوابة دفع لفين', 'payment-env' => 'نوع الحساب وبيئة الدفع', 'legal' => 'التوثيق وشارات المتجر', 'pos-controls' => $pcControls ? $pcTitle : null, 'activity-access' => 'فئات النشاط المسموحة']) as $id => $label)
            <a href="#{{ $id }}" class="rounded-full border border-slate-300 px-3 py-1 text-sm hover:border-slate-500 hover:bg-slate-50 dark:border-slate-700 dark:hover:border-slate-500 dark:hover:bg-slate-800">{{ __($label) }}</a>
        @endforeach
    </nav>

    <div data-panel="settings" role="tabpanel" hidden>@include('admin.partials.lfeen-merchant')</div>

    {{-- نوع الحساب وبيئات مزودي الدفع (TAS-3093): الحقيقي على الإنتاج دائمًا، والتجريبي للاختبارات بما تتيحه المنصة --}}
    @php $peKind = \App\Platform\PaymentEnv::kind($store); $peEnvs = \App\Platform\PaymentEnv::envs($store); $peMeta = $store->settings['payment_env'] ?? []; @endphp
    <section class="card mt-4" id="payment-env" data-panel="settings" role="tabpanel" hidden data-payment-env="{{ $peKind }}">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-bold">{{ __('نوع الحساب وبيئة الدفع') }}</h2>
            <span @class(['badge', 'badge-warn' => $peKind === 'test', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $peKind !== 'test'])>{{ __(\App\Platform\PaymentEnv::KINDS[$peKind]) }} · {{ collect($peEnvs)->map(fn ($e) => __(\App\Platform\PaymentEnv::ENVS[$e]))->join(__('، ')) }}</span>
        </div>
        <p class="mt-1 text-xs text-slate-500">{{ __('الحساب الحقيقي يتصل بتمارا وتابي والبطاقات على بيئة الإنتاج دائمًا. والحساب التجريبي للاختبارات والعروض: تتيح له بيئة التجربة أو الإنتاج، وإن أتحت البيئتين اختار التاجر لكل حساب خاص. حساب المنصة على الإنتاج دائمًا.') }}</p>
        @if ($store->is_demo)
            <p class="mt-3 text-sm" data-pe-demo>{{ __('منشأة تجريبية: الدفع فيها بوضع التجربة دائمًا أيًا كانت المفاتيح، حتى تحوّلها إلى منشأة حقيقية.') }}</p>
        @else
        <form method="POST" action="{{ route('admin.stores.payment-env', $store) }}" class="mt-4 flex flex-wrap items-center gap-x-6 gap-y-3" data-pe-form>
            @csrf @method('PUT')
            @foreach (\App\Platform\PaymentEnv::KINDS as $k => $l)
                <label class="flex items-center gap-2 text-sm"><input type="radio" name="kind" value="{{ $k }}" required @checked(old('kind', $peKind) === $k) onchange="this.form.querySelector('[data-pe-envs]').hidden = this.value !== 'test'"> {{ __($l) }}</label>
            @endforeach
            <span class="flex flex-wrap items-center gap-4 text-sm" data-pe-envs @if (old('kind', $peKind) !== 'test') hidden @endif>
                <span class="text-slate-500">{{ __('البيئات المتاحة:') }}</span>
                @foreach (\App\Platform\PaymentEnv::ENVS as $e => $l)
                    <label class="flex items-center gap-2"><input type="checkbox" name="envs[]" value="{{ $e }}" @checked(in_array($e, old('envs', $peKind === 'test' ? $peEnvs : ['test']), true))> {{ __($l) }}</label>
                @endforeach
            </span>
            <button class="btn btn-primary ms-auto">{{ __('حفظ') }}</button>
        </form>
        @endif
        @if (! empty($peMeta['at']))<p class="mt-2 text-xs text-slate-500">{{ __('آخر تغيير: :by في :at', ['by' => $peMeta['by'] ?: __('فريق المنصة'), 'at' => \Illuminate\Support\Carbon::parse($peMeta['at'])->timezone($tz)->format('Y-m-d H:i')]) }}</p>@endif
    </section>

    {{-- توثيق المنشأة (TAS-2787): القيم كما كتبها التاجر قابلة للتصحيح، والشارات المختارة وحدها تظهر في متجره --}}
    @php
        $approvedLegal = (array) $store->legal_approved;
        $claims = \App\Services\LegalVerification::claims($store);
        $badgeNames = ['sbc' => 'موثّق لدى منصة الأعمال', 'freelance' => 'وثيقة العمل الحر', 'cr' => 'الرقم الموحد', 'vat' => 'الرقم الضريبي'];
    @endphp
    <section class="card mt-4" id="legal" data-panel="settings" role="tabpanel" hidden data-admin-legal="{{ $store->legal_status }}">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-bold">{{ __('التوثيق وشارات المتجر') }}</h2>
            <span class="badge {{ $store->legalStateBadge() }}">{{ __(\App\Models\Establishment::LEGAL_STATES[$store->legal_status][0] ?? '') }}</span>
        </div>
        <p class="mt-1 text-xs text-slate-500">
            @if ($store->legal_submitted_at){{ __('أُرسل للمراجعة') }} <bdi>{{ $store->legal_submitted_at->timezone($tz)->format('Y-m-d H:i') }}</bdi>.@endif
            @if ($store->legal_reviewed_at) {{ __('آخر قرار') }} <bdi>{{ $store->legal_reviewed_at->timezone($tz)->format('Y-m-d H:i') }}</bdi>.@endif
            @if ($store->legal_status === 'rejected' && $store->legal_note) {{ __('السبب:') }} {{ $store->legal_note }}@endif
            {{ __('تحقق من الأرقام في مصادرها، وافتح رابط منصة الأعمال وتأكد أن الشهادة باسم هذه المنشأة قبل الاعتماد.') }}
        </p>
        {{-- طلب التوثيق (TAS-2958): الوثيقة الأساسية وهوية المالك أو المفوض ومطابقة الاسم --}}
        @php
            $lgMissing = \App\Services\LegalVerification::missing($store);
            $lgIdOk = \App\Support\SaudiId::valid($store->legal_id_number);
            $lgMatchOwner = \App\Services\LegalVerification::idNameMatches($store, $owner?->name);
            $lgMatchEst = \App\Services\LegalVerification::idNameMatches($store, $store->name) || \App\Services\LegalVerification::idNameMatches($store, $store->name_en);
            $lgYes = 'badge bg-slate-900 text-white dark:bg-white dark:text-slate-900';
            $lgNo = 'badge border border-dashed border-slate-400 text-slate-600 dark:text-slate-300';
        @endphp
        <div class="mt-4 grid gap-3 rounded-xl border border-slate-200 p-4 text-sm sm:grid-cols-2 lg:grid-cols-4 dark:border-slate-800" data-admin-legal-request>
            <div class="min-w-0"><div class="text-xs text-slate-500">{{ $store->legal_type === 'freelance' ? __('وثيقة العمل الحر') : __('الرقم الموحد') }}</div>
                <div><bdi dir="ltr" class="font-mono">{{ ($store->legal_type === 'freelance' ? $store->freelance_number : $store->cr_number) ?: '—' }}</bdi></div>
                @if ($store->legal_doc_path)
                    <a data-preview href="{{ route('admin.stores.legal.document', $store) }}" target="_blank" rel="noopener" class="mt-1 inline-block underline" data-admin-legal-doc>{{ __('فتح الملف') }}</a>
                    <span class="block truncate text-xs text-slate-500" dir="ltr" title="{{ $store->legal_doc_name }}">{{ $store->legal_doc_name }}</span>
                    @if ($store->legal_doc_type !== $store->legal_type)<span class="{{ $lgNo }} mt-1">{{ __('الملف لنوع كيان آخر') }}</span>@endif
                @else
                    <span class="{{ $lgNo }} mt-1">{{ __('بلا ملف') }}</span>
                @endif
            </div>
            <div class="min-w-0"><div class="text-xs text-slate-500">{{ $store->legal_id_role === 'delegate' ? __('هوية المفوض عن المنشأة') : __('هوية المالك') }}</div>
                <div><bdi dir="ltr" class="font-mono">{{ $store->legal_id_number ?: '—' }}</bdi></div>
                @if ($store->legal_id_number)<span class="{{ $lgIdOk ? $lgYes : $lgNo }} mt-1">{{ $lgIdOk ? \App\Support\SaudiId::kind($store->legal_id_number).' · '.__('رقم صحيح') : __('رقم غير صحيح') }}</span>@endif
            </div>
            <div class="min-w-0"><div class="text-xs text-slate-500">{{ __('الاسم كما في الهوية') }}</div>
                <div class="break-words">{{ $store->legal_id_name ?: '—' }}</div>
                {{-- نفاذ (TAS-2961): الرقم الذي تحقق منه نفاذ واسمه الرسمي ووقته --}}
                @if (\App\Services\Nafath::verifiedFor($store, $store->legal_id_number))
                    <span class="{{ $lgYes }} mt-1" data-admin-nafath>✓ {{ __('متحقق عبر نفاذ') }}</span>
                    <span class="block text-xs text-slate-500"><bdi dir="ltr" class="tabular-nums">{{ $store->legal_nafath_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</bdi>@if ($store->legal_nafath_name_en) · <bdi dir="ltr">{{ $store->legal_nafath_name_en }}</bdi>@endif</span>
                @elseif (\App\Services\Absher::verifiedFor($store, $store->legal_id_number))
                    {{-- رمز أبشر (TAS-3220): وصل الرمز إلى جوال صاحب الهوية المسجّل، ومن أدخله ومتى --}}
                    <span class="{{ $lgYes }} mt-1" data-admin-absher>✓ {{ __('متحقق برمز أبشر') }}</span>
                    <span class="block text-xs text-slate-500"><bdi dir="ltr" class="tabular-nums">{{ $store->legal_absher_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</bdi>@if ($by = \App\Models\User::find($store->legal_absher_by)) · {{ $by->name }}@endif</span>
                @elseif ($store->legal_id_number)
                    <span class="{{ $lgNo }} mt-1" data-admin-nafath-missing>{{ __('لم يُتحقق من الهوية') }}</span>
                @endif
            </div>
            <div class="min-w-0"><div class="text-xs text-slate-500">{{ __('مطابقة الاسم') }}</div>
                {{-- بلا اسم في الهوية لا مطابقة تُعرض (TAS-3558)، فالنقص ظاهر في قائمة ما ينقص الطلب --}}
                <div class="mt-0.5 flex flex-wrap gap-1" data-admin-legal-match>
                    @if (filled($store->legal_id_name))
                        <span class="{{ $lgMatchOwner ? $lgYes : $lgNo }}" title="{{ $owner?->name }}">{{ $lgMatchOwner ? __('يطابق اسم المالك في الحساب') : __('لا يطابق اسم المالك في الحساب') }}</span>
                        @if ($store->legal_type === 'freelance')<span class="{{ $lgMatchEst ? $lgYes : $lgNo }}">{{ $lgMatchEst ? __('يطابق اسم المنشأة') : __('لا يطابق اسم المنشأة') }}</span>@endif
                    @else
                        <span>—</span>
                    @endif
                </div>
                <p class="mt-1 text-xs text-slate-500">{{ $store->legal_type === 'freelance' ? __('وثيقة العمل الحر باسم صاحبها، فيجب أن يطابقها الاسم في الهوية.') : __('طابق الاسم مع المالك أو المفوض في السجل التجاري.') }}</p>
            </div>
            @if ($store->legal_type === 'freelance')
                {{-- بيانات المالك في العمل الحر (TAS-3052) --}}
                <div class="grid gap-3 border-t border-slate-200 pt-3 sm:col-span-2 sm:grid-cols-2 lg:col-span-4 lg:grid-cols-4 dark:border-slate-800" data-admin-legal-owner>
                    <div class="min-w-0"><div class="text-xs text-slate-500">{{ __('تاريخ الميلاد') }}</div><div>{{ \App\Services\LegalVerification::dateHtml($store, 'birth') }}</div>
                        @if ($store->legal_birth_date)<span class="block text-xs text-slate-500">{{ __(':n سنة', ['n' => $store->legal_birth_date->age]) }}</span>@endif</div>
                    <div class="min-w-0"><div class="text-xs text-slate-500">{{ __('تنتهي الهوية في') }}</div><div>{{ \App\Services\LegalVerification::dateHtml($store, 'expiry') }}</div>
                        @if ($store->legal_id_expiry)<span class="{{ $store->legal_id_expiry->lt(today()) ? $lgNo : $lgYes }} mt-1">{{ $store->legal_id_expiry->lt(today()) ? __('منتهية') : __('سارية') }}</span>@endif</div>
                    <div class="min-w-0"><div class="text-xs text-slate-500">{{ __('الجنسية') }}</div><div>{{ \App\Support\Nationalities::name($store->legal_nationality) ?? '—' }}</div></div>
                    <div class="min-w-0"><div class="text-xs text-slate-500">{{ __('صورة الهوية') }}</div>
                        @if ($store->legal_id_image_path)
                            <a data-preview href="{{ route('admin.stores.legal.id-image', $store) }}" target="_blank" rel="noopener" class="underline" data-admin-legal-id-image>{{ __('فتح الصورة') }}</a>
                        @else<div>{{ \App\Services\Nafath::verifiedFor($store, $store->legal_id_number) ? __('لا حاجة (متحقق عبر نفاذ)') : '—' }}</div>@endif
                        @if ($store->legal_nafath_data)<span class="block text-xs text-slate-500">{{ __('التواريخ والجنسية من نفاذ') }}</span>@endif
                    </div>
                </div>
            @endif
            @if ($lgMissing)
                <p class="rounded-lg bg-rose-50 p-2.5 text-rose-800 sm:col-span-2 lg:col-span-4 dark:bg-rose-500/10 dark:text-rose-200" data-admin-legal-missing>{{ __('لا يُعتمد طلب ينقصه: :list.', ['list' => implode(__('، '), $lgMissing)]) }}</p>
            @endif
        </div>
        <form method="POST" action="{{ route('admin.stores.legal', $store) }}" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @csrf
            <div class="sm:col-span-2 lg:col-span-4"><span class="label">{{ __('نوع الكيان') }}</span>
                <div class="flex flex-wrap gap-4 text-sm">
                    @foreach (\App\Models\Establishment::LEGAL_TYPES as $k => $label)
                        <label class="flex items-center gap-2"><input type="radio" name="legal_type" value="{{ $k }}" data-lt="{{ $k }}" required @checked(old('legal_type', $store->legal_type) === $k)> {{ __($label) }}</label>
                    @endforeach
                </div>
            </div>
            {{-- حقل نوع الكيان المختار وحده (BUG-3556): الرقم الموحد للمنشأة، أو وثيقة العمل الحر --}}
            <div class="[form:has([data-lt=freelance]:checked)_&]:hidden" data-lt-field="company"><label class="label" for="lg-cr">{{ __('الرقم الموحد') }}</label><input id="lg-cr" name="cr_number" value="{{ old('cr_number', $store->cr_number) }}" class="input" dir="ltr" maxlength="10" inputmode="numeric"></div>
            <div class="[form:has([data-lt=company]:checked)_&]:hidden" data-lt-field="freelance"><label class="label" for="lg-fl">{{ __('رقم وثيقة العمل الحر') }}</label><input id="lg-fl" name="freelance_number" value="{{ old('freelance_number', $store->freelance_number) }}" class="input" dir="ltr" maxlength="20" placeholder="FL-891075461"></div>
            {{-- العمل الحر بلا ضريبة (BUG-4209): لا رقم ضريبي ولا شارته --}}
            <div class="[form:has([data-lt=freelance]:checked)_&]:hidden" data-lt-field="vat"><span class="label">{{ __('الرقم الضريبي') }}</span><div class="input flex items-center bg-slate-50 dark:bg-slate-800/50" dir="ltr">{{ $store->vat_number ?: '—' }}</div></div>
            <div><label class="label" for="lg-sbc">{{ __('رابط منصة الأعمال') }}</label>
                <div class="flex gap-1"><input id="lg-sbc" name="sbc_url" value="{{ old('sbc_url', $store->sbc_url) }}" class="input min-w-0 flex-1" dir="ltr" maxlength="300">
                    @if ($store->sbc_url)<a href="{{ $store->sbc_url }}" target="_blank" rel="noopener noreferrer" class="btn btn-ghost shrink-0 border border-slate-300 !px-2 dark:border-slate-700" title="{{ __('فتح الرابط') }}">{{ __('فتح') }}</a>@endif</div>
            </div>
            <div class="sm:col-span-2 lg:col-span-4"><span class="label">{{ __('الشارات المعتمدة في المتجر') }}</span>
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($badgeNames as $k => $label)
                        <label @class(['fd-check min-w-0', 'opacity-50' => ! isset($claims[$k]), '[form:has([data-lt=freelance]:checked)_&]:hidden' => in_array($k, ['cr', 'vat'], true), '[form:has([data-lt=company]:checked)_&]:hidden' => $k === 'freelance'])>
                            <input type="checkbox" name="badges[]" value="{{ $k }}" @checked(isset($claims[$k]) && (isset($approvedLegal[$k]) || $store->legal_status === 'pending')) @disabled(! isset($claims[$k]))>
                            <span class="min-w-0 flex-1"><span class="block font-medium">{{ __($label) }}</span><span class="block truncate text-start text-xs text-slate-500" dir="ltr" title="{{ $claims[$k] ?? '' }}">{{ $claims[$k] ?? __('غير مُدخل') }}</span>
                                @if (isset($approvedLegal[$k]))<span class="text-xs font-semibold">{{ __('معتمدة حاليًا') }}</span>@endif</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="sm:col-span-2 lg:col-span-4"><label class="label" for="lg-note">{{ __('سبب عدم الاعتماد (يصل إلى التاجر)') }}</label><input id="lg-note" name="note" value="{{ old('note') }}" class="input" maxlength="300" placeholder="{{ __('مثل: رابط منصة الأعمال لشهادة منشأة أخرى') }}"></div>
            <div class="flex flex-wrap gap-2 sm:col-span-2 lg:col-span-4">
                <button name="action" value="approve" class="btn btn-primary" @disabled($lgMissing)>{{ __('اعتماد الشارات المختارة') }}</button>
                <button name="action" value="reject" class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('عدم الاعتماد') }}</button>
            </div>
        </form>
    </section>

    {{-- ضوابط البيع (TAS-3020): قيمة تثبّتها المنصة بسبب يراه التاجر، أو «حسب التاجر» --}}
    @if ($pcControls)
    @php $pcLocks = \App\Platform\PosControls::locks($store); @endphp
    <section class="card mt-4" id="pos-controls" data-panel="settings" role="tabpanel" hidden data-pos-controls="{{ count($pcLocks) }}" data-pc-keys="{{ implode(',', array_keys($pcControls)) }}">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-bold">{{ __($pcTitle) }}</h2>
            <span @class(['badge', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $pcLocks, 'border border-slate-300 text-slate-600 dark:border-slate-700 dark:text-slate-300' => ! $pcLocks])>{{ $pcLocks ? __('مثبّت من المنصة: :n', ['n' => count($pcLocks)]) : __('كل الإعدادات حسب التاجر') }}</span>
        </div>
        <p class="mt-1 text-xs text-slate-500">{{ __('الإعداد المثبّت يُطبَّق بدل اختيار التاجر، ويراه التاجر مقفلًا مع السبب. وإعداد التاجر المحفوظ يعود كما كان عند اختيار «حسب التاجر».') }}</p>

        <form method="POST" action="{{ route('admin.stores.pos-controls', $store) }}" class="mt-4 space-y-3" data-pc-form>
            @csrf @method('PUT')
            <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-800">
                @foreach ($pcControls as $key => $c)
                    @php $lock = $pcLocks[$key] ?? null; $cur = old("c.$key", $lock ? ($c['type'] === 'bool' ? ($lock['value'] ? '1' : '0') : $lock['value']) : ''); @endphp
                    <div class="grid items-center gap-2 px-4 py-3 sm:grid-cols-[1fr_15rem]" data-pc="{{ $key }}" data-pc-state="{{ $lock ? 'locked' : 'merchant' }}">
                        <div class="min-w-0">
                            <label class="block text-sm font-medium" for="pc-{{ $key }}">{{ __($c['label']) }}</label>
                            <p class="text-xs text-slate-500">{{ __('إعداد التاجر: :v', ['v' => \App\Platform\PosControls::merchantLabel($store, $key)]) }}@if ($lock) · <span class="font-medium text-slate-700 dark:text-slate-300">{{ __('ثبّته :by في :at', ['by' => $lock['by'] ?: __('فريق المنصة'), 'at' => \Illuminate\Support\Carbon::parse($lock['at'])->timezone($tz)->format('Y-m-d')]) }}</span>@endif</p>
                        </div>
                        @if (in_array($c['type'], ['number', 'int'], true))
                            <input id="pc-{{ $key }}" name="c[{{ $key }}]" type="number" class="input" min="{{ $c['min'] }}" max="{{ $c['max'] }}" step="{{ $c['type'] === 'int' ? 1 : 0.01 }}" inputmode="decimal" value="{{ $cur }}" placeholder="{{ __('حسب التاجر') }}" dir="ltr">
                        @else
                            <select id="pc-{{ $key }}" name="c[{{ $key }}]" class="input">
                                <option value="">{{ __('حسب التاجر') }}</option>
                                @foreach ($c['type'] === 'bool' ? \App\Platform\PosControls::BOOL_OPTIONS : $c['options'] as $v => $l)
                                    <option value="{{ $v }}" @selected((string) $cur === (string) $v)>{{ __('تثبيت: :v', ['v' => __($l)]) }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>
                @endforeach
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <input name="reason" required minlength="3" maxlength="300" class="input h-10 min-w-0 flex-1" value="{{ old('reason') }}" placeholder="{{ __('سبب التغيير (يظهر للتاجر بجانب الإعداد)، مثل: الآجل موقوف حتى توثيق السجل التجاري') }}" aria-label="{{ __('السبب') }}">
                <button class="btn btn-primary">{{ __('حفظ الضوابط') }}</button>
            </div>
        </form>

        <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800" data-pc-log>
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-slate-500 dark:bg-slate-800/50"><tr>
                    <th class="px-4 py-2 text-start font-medium">{{ __('الوقت') }}</th><th class="px-3 py-2 text-start font-medium">{{ __('الإعداد') }}</th>
                    <th class="px-3 py-2 text-start font-medium">{{ __('قبل') }}</th><th class="px-3 py-2 text-start font-medium">{{ __('بعد') }}</th>
                    <th class="px-3 py-2 text-start font-medium">{{ __('مَن غيّره') }}</th><th class="px-3 py-2 text-start font-medium">{{ __('السبب') }}</th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($controlLog as $c)
                        <tr>
                            <td class="whitespace-nowrap px-4 py-2"><bdi dir="ltr">{{ $c->created_at?->timezone($tz)->format('Y-m-d H:i') }}</bdi></td>
                            <td class="min-w-36 px-3 py-2">{{ $c->label() }}</td>
                            <td class="min-w-28 px-3 py-2 text-slate-500">{{ $c->before() }}</td>
                            <td class="min-w-28 px-3 py-2 font-medium">{{ $c->after() }}</td>
                            <td class="whitespace-nowrap px-3 py-2">{{ $c->admin?->name ?? __('فريق المنصة') }}</td>
                            <td class="min-w-40 px-3 py-2 text-slate-500">{{ $c->reason }}</td>
                        </tr>
                    @empty
                        <x-empty-row :cols="6" compact>{{ __('لم تغيّر المنصة شيئًا في إعدادات هذه المنشأة بعد.') }}</x-empty-row>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @endif

    {{-- فئات النشاط المسموحة (TAS-2972): القفل على فئات حسب السجل التجاري أو الفتح، وطلبات التاجر، والسجل --}}
    @php
        $aaLocked = \App\Platform\ActivityAccess::locked($store);
        $aaSectors = \App\Platform\ActivityAccess::sectors($store);
        $aaSuggest = \App\Platform\ActivityAccess::suggest($store);
        $aaChecked = $aaLocked ? $aaSectors : array_keys($aaSuggest);
        $aaPending = $store->sectorRequests()->where('status', 'pending')->with('user:id,name')->latest('id')->get();
        $aaDone = $store->sectorRequests()->where('status', '!=', 'pending')->latest('decided_at')->limit(5)->get();
        $aaActs = $store->activities()->where('is_active', true)->orderByDesc('is_primary')->get();
    @endphp
    <section class="card mt-4" id="activity-access" data-panel="settings" role="tabpanel" hidden data-activity-access="{{ $aaLocked ? 'locked' : 'open' }}">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-bold">{{ __('فئات النشاط المسموحة') }}</h2>
            <span @class(['badge', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $aaLocked, 'border border-slate-300 text-slate-600 dark:border-slate-700 dark:text-slate-300' => ! $aaLocked])>{{ $aaLocked ? __('مقفلة على :n فئة', ['n' => count($aaSectors)]) : __('مفتوحة لكل الفئات') }}</span>
        </div>
        <p class="mt-1 text-xs text-slate-500">{{ __('المقفلة لا يضيف التاجر فيها نشاطًا ولا يغيّر نوعه إلا إلى الفئات المسموحة، وأنشطته الحالية تبقى كما هي. قارن الفئات بنشاط السجل التجاري قبل الحفظ.') }}</p>

        <dl class="mt-3 grid gap-3 rounded-xl border border-slate-200 p-4 text-sm sm:grid-cols-2 dark:border-slate-800">
            <div class="min-w-0"><dt class="text-xs text-slate-500">{{ __('نشاط السجل التجاري (من طلب التوثيق)') }}</dt><dd class="break-words" data-aa-legal>{{ $store->legal_activity ?: __('لم يكتبه التاجر') }}</dd></div>
            <div class="min-w-0"><dt class="text-xs text-slate-500">{{ __('أنشطة المنشأة الحالية') }}</dt>
                <dd class="mt-0.5 flex flex-wrap gap-1">@forelse ($aaActs as $a)<span @class(['badge', 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300', '!bg-slate-900 !text-white dark:!bg-white dark:!text-slate-900' => $a->is_primary])>{{ $a->kindName() }} · {{ __(\App\Support\ActivityCatalog::SECTORS[\App\Support\ActivityCatalog::sectorOf($a->kind)]['label'] ?? '') }}</span>@empty — @endforelse</dd></div>
        </dl>

        @if ($aaPending->isNotEmpty())
            <div class="mt-4 space-y-2" data-aa-requests>
                <h3 class="text-sm font-bold">{{ __('طلبات النشاط بانتظار القرار') }}</h3>
                @foreach ($aaPending as $r)
                    <div class="rounded-xl border border-slate-300 p-3 text-sm dark:border-slate-700" data-aa-request="{{ $r->id }}">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-semibold" data-aa-summary>{{ $r->summary() }}@if ($r->type !== 'sector') <span class="text-xs font-normal text-slate-500">· {{ __(\App\Support\ActivityCatalog::SECTORS[$r->sector]['label'] ?? '') }}</span>@endif</span>
                            <span class="text-xs text-slate-500">{{ $r->user?->name ?? '—' }} · <bdi dir="ltr">{{ $r->created_at->timezone($tz)->format('Y-m-d H:i') }}</bdi></span>
                        </div>
                        @if ($r->reason)<p class="mt-1 break-words text-slate-600 dark:text-slate-300">{{ $r->reason }}</p>@endif
                        <form method="POST" action="{{ route('admin.sector-requests.decide', $r) }}" class="mt-2 flex flex-wrap items-center gap-2">@csrf
                            <input name="note" class="input h-9 min-w-0 flex-1 text-sm" maxlength="300" placeholder="{{ __('سبب الرفض (يصل إلى التاجر)') }}" aria-label="{{ __('سبب الرفض') }}">
                            <button name="action" value="approve" class="btn btn-primary">{{ $r->type === 'sector' ? __('قبول وفتح الفئة') : __('قبول وتطبيق') }}</button>
                            <button name="action" value="reject" class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('رفض') }}</button>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('admin.stores.activity-access', $store) }}" class="mt-4 space-y-3" data-aa-form>
            @csrf @method('PUT')
            <div class="grid gap-2 sm:grid-cols-2">
                <label class="fd-check"><input type="radio" name="locked" value="0" required @checked(! $aaLocked)><span><span class="block font-medium">{{ __('مفتوحة') }}</span><span class="text-xs text-slate-500">{{ __('يختار التاجر أي فئة نشاط.') }}</span></span></label>
                <label class="fd-check"><input type="radio" name="locked" value="1" required @checked($aaLocked)><span><span class="block font-medium">{{ __('مقفلة على الفئات المختارة') }}</span><span class="text-xs text-slate-500">{{ __('حسب السجل التجاري، وغيرها بطلب يُراجع هنا.') }}</span></span></label>
            </div>
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3" data-aa-sectors>
                @foreach (\App\Support\ActivityCatalog::SECTORS as $key => $sector)
                    <label class="fd-check items-start"><input type="checkbox" name="sectors[]" value="{{ $key }}" @checked(in_array($key, $aaChecked, true))>
                        <span class="min-w-0"><span class="block font-medium">{{ __($sector['label']) }} <bdi dir="ltr" class="text-xs font-normal text-slate-400">ISIC {{ $sector['isic'] }}</bdi></span>
                            @isset($aaSuggest[$key])<span class="mt-0.5 inline-block rounded-full border border-dashed border-slate-400 px-2 text-[11px] text-slate-600 dark:text-slate-300" data-aa-suggested>{{ __('مقترحة') }} · {{ $aaSuggest[$key] }}</span>@endisset
                        </span></label>
                @endforeach
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <input name="note" class="input h-10 min-w-0 flex-1" maxlength="200" placeholder="{{ __('ملاحظة للسجل (اختياري)، مثل: حسب السجل 7012345678') }}" aria-label="{{ __('ملاحظة') }}">
                <button class="btn btn-primary">{{ __('حفظ فئات النشاط') }}</button>
            </div>
        </form>

        @php $aaLog = \App\Platform\ActivityAccess::log($store); @endphp
        @if ($aaLog || $aaDone->isNotEmpty())
            <ul class="mt-4 space-y-1 border-s-2 border-slate-200 ps-3 text-xs text-slate-500 dark:border-slate-700" data-aa-log>
                @foreach (array_slice($aaLog, 0, 6) as $e)
                    <li>{{ $e['locked'] ? __('قفلها على: :list', ['list' => collect($e['sectors'])->map(fn ($k) => __(\App\Support\ActivityCatalog::SECTORS[$k]['label'] ?? $k))->implode(__('، '))]) : __('فتح كل الفئات') }}
                        · <span class="font-medium text-slate-700 dark:text-slate-300">{{ $e['by'] ?: '—' }}</span> · <bdi dir="ltr">{{ \Illuminate\Support\Carbon::parse($e['at'])->timezone($tz)->format('Y-m-d H:i') }}</bdi>@if ($e['note'] ?? null) · {{ $e['note'] }}@endif</li>
                @endforeach
                @foreach ($aaDone as $r)
                    <li>{{ $r->status === 'approved' ? __('قُبل: :what', ['what' => $r->summary()]) : __('رُفض: :what', ['what' => $r->summary()]) }} · <span class="font-medium text-slate-700 dark:text-slate-300">{{ $r->decided_by ?: '—' }}</span> · <bdi dir="ltr">{{ $r->decided_at?->timezone($tz)->format('Y-m-d H:i') }}</bdi>@if ($r->note) · {{ $r->note }}@endif</li>
                @endforeach
            </ul>
        @endif
    </section>

    <div class="mt-4" data-panel="log" role="tabpanel" hidden>@include('admin.partials.store-logins')</div>

    @if ($owner)
        <section class="card mt-4 overflow-x-auto p-0" id="account-log" data-account-log data-panel="log" role="tabpanel" hidden>
            <h2 class="px-5 pt-4 font-bold">{{ __('سجل بيانات الدخول') }}</h2>
            <p class="px-5 text-xs text-slate-500">{{ __('تغييرات البريد والجوال وكلمة المرور لمستخدمي المتجر، من أصحابها أو من فريق المنصة.') }}</p>
            <table class="mt-3 w-full text-sm">
                <thead class="bg-slate-50 text-slate-500 dark:bg-slate-800/50"><tr>
                    <th class="px-5 py-2 text-start font-medium">{{ __('الوقت') }}</th><th class="px-3 py-2 text-start font-medium">{{ __('المستخدم') }}</th>
                    <th class="px-3 py-2 text-start font-medium">{{ __('التغيير') }}</th><th class="px-3 py-2 text-start font-medium">{{ __('التفاصيل') }}</th>
                    <th class="px-3 py-2 text-start font-medium">{{ __('مَن غيّره') }}</th><th class="px-3 py-2 text-start font-medium">{{ __('السبب') }}</th>
                </tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($accountLog as $c)
                        <tr>
                            <td class="whitespace-nowrap px-5 py-2"><bdi>{{ $c->created_at?->timezone($tz)->format('Y-m-d H:i') }}</bdi></td>
                            <td class="whitespace-nowrap px-3 py-2">{{ $c->user?->name }}</td>
                            <td class="whitespace-nowrap px-3 py-2">{{ $c->label() }}</td>
                            <td class="px-3 py-2">@if ($c->change_type === 'name'){{ $c->detail() }}@else<bdi dir="ltr">{{ $c->detail(ltr: true) }}</bdi>@endif</td>
                            <td class="whitespace-nowrap px-3 py-2">{{ $c->actor === 'platform' ? ($c->admin?->name ?? __('فريق المنصة')) : __('صاحب الحساب') }}</td>
                            <td class="min-w-48 px-3 py-2 text-slate-500">{{ $c->reason ?? '—' }}</td>
                        </tr>
                    @empty
                        <x-empty-row :cols="6" compact>{{ __('لا تغييرات بعد.') }}</x-empty-row>
                    @endforelse
                </tbody>
            </table>
        </section>

        <x-form-dialog id="dlg-owner" :label="__('المالك')" :title="__('تعديل بيانات المالك')" :action="route('admin.stores.owner', $store)" :hint="__('يُشعَر المالك بالبريد بكل تغيير وسببه. البريد الجديد يحتاج توثيقًا، ولا تتغير كلمة المرور من هنا.')">
            <div class="sm:col-span-2"><label class="label">{{ __('اسم المالك') }}</label><input name="name" required maxlength="120" class="input"></div>
            <div><label class="label">{{ __('البريد الإلكتروني') }}</label><input type="email" name="email" required maxlength="190" class="input" dir="ltr"></div>
            <div><label class="label">{{ __('الجوال') }}</label><input type="tel" name="phone" maxlength="20" class="input" dir="ltr" placeholder="05XXXXXXXX"></div>
            <div class="sm:col-span-2"><label class="label">{{ __('سبب التعديل') }}</label><textarea name="reason" rows="2" required minlength="3" maxlength="500" class="input" placeholder="{{ __('مثال: طلب المالك ذلك من الدعم في التذكرة رقم…') }}"></textarea></div>
        </x-form-dialog>
        <x-form-dialog id="dlg-owner-pass" :label="__('كلمة المرور')" :title="$owner->isPendingInvite() ? __('إعادة إرسال الدعوة') : __('رابط تعيين كلمة المرور')" :action="route('admin.stores.owner.password-link', $store)" :submit="__('إرسال الرابط')" :hint="__('يصل إلى :email رابط يعيّن به المالك كلمة مرور جديدة بنفسه.', ['email' => $owner->email])">
            <div class="sm:col-span-2"><label class="label">{{ __('السبب') }}</label><textarea name="reason" rows="2" required minlength="3" maxlength="500" class="input"></textarea></div>
        </x-form-dialog>
        <x-form-dialog id="dlg-owner-verify" :label="__('التوثيق')" :title="__('إعادة إرسال التوثيق')" :action="route('admin.stores.owner.verification', $store)" :submit="__('إرسال الرابط')" :hint="__('يصل إلى :email رابط توثيق صالح :days أيام.', ['email' => $owner->email, 'days' => \App\Services\AccountSecurity::VERIFY_DAYS])">
            <div class="sm:col-span-2"><label class="label">{{ __('السبب') }}</label><textarea name="reason" rows="2" required minlength="3" maxlength="500" class="input"></textarea></div>
        </x-form-dialog>
    @endif

    </div>

    <x-form-dialog id="dlg-sub" :label="__('الاشتراك')" :action="route('admin.stores.subscription', $store)">
        <div><label class="label">{{ __('الباقة') }}</label><select required name="plan_id" class="input">@foreach ($plans as $p)<option value="{{ $p->id }}">{{ $p->label() }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('الدورة') }}</label><select required name="cycle" class="input">@foreach (\App\Models\Subscription::CYCLES as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select></div>
        <div class="sm:col-span-2"><label class="label">{{ __('الحالة') }}</label><select required name="status" class="input"><option value="pending">{{ __('بانتظار الدفع') }}</option><option value="trial">{{ __('مهلة يمنحها المشرف') }}</option><option value="active">{{ __('فعال') }}</option><option value="cancelled">{{ __('ملغى') }}</option></select></div>
        <div><label class="label">{{ __('آخر موعد للدفع') }}</label><input type="datetime-local" name="pay_by" class="input" dir="ltr"></div>
        <div><label class="label">{{ __('نهاية المهلة') }}</label><input type="datetime-local" name="trial_ends_at" class="input" dir="ltr"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('نهاية الفترة المدفوعة') }}</label><input type="datetime-local" name="ends_at" class="input" dir="ltr"><p class="mt-1 text-xs text-slate-500">{{ __('اتركه فارغًا لاشتراك بلا نهاية.') }}</p></div>
        <div class="sm:col-span-2"><label class="label">{{ __('ملاحظات داخلية') }}</label><textarea name="admin_notes" rows="3" class="input"></textarea></div>
    </x-form-dialog>

    <x-form-dialog id="dlg-refund" :label="__('استرداد')" :action="route('admin.stores.refund', $store)" :hint="__('بعد تحويل المبلغ للمالك: يُسجَّل الاسترداد ويُلغى الاشتراك فيتوقف الدخول.')">
        <div><label class="label">{{ __('المبلغ المسترد') }}</label><input type="number" step="0.01" min="0" name="amount" class="input" required></div>
        <div><label class="label">{{ __('مرجع التحويل') }}</label><input name="reference" class="input" dir="ltr" maxlength="100" required></div>
        <div class="sm:col-span-2"><label class="label">{{ __('ملاحظة') }}</label><textarea name="note" rows="2" class="input" maxlength="2000"></textarea></div>
    </x-form-dialog>

    <x-form-dialog id="dlg-payment" :label="__('دفعة')" :action="route('admin.stores.payment', $store)" :hint="__('تمدد الفترة من نهايتها الحالية، أو من اليوم إذا انتهت، وتفعّل الاشتراك.')">
        <div><label class="label">{{ __('الباقة') }}</label><select required name="plan_id" class="input" onchange="syncAmount()">@php
            // سعر المتجر حسب فئة نشاطه وأنشطته الإضافية وشروط اشتراكه (TAS-3164)
            $storeSub = \App\Models\Subscription::query()->where('establishment_id', $store->id)->first()?->setRelation('establishment', $store);
            $storePrice = fn ($pl, $cy) => in_array($cy, $pl->cycles(), true) ? ($storeSub ? \App\Platform\PlanPricing::forSubscription($storeSub, $pl, $cy) : \App\Platform\PlanPricing::forEstablishment($pl, $cy, $store))['total'] : 0;
        @endphp
        @foreach ($plans as $p)<option value="{{ $p->id }}" data-monthly="{{ $storePrice($p, 'monthly') }}" data-yearly="{{ $storePrice($p, 'yearly') }}" data-biennial="{{ $storePrice($p, 'biennial') }}">{{ $p->label() }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('الدورة') }}</label><select required name="cycle" class="input" onchange="syncAmount()">@foreach (\App\Models\Subscription::CYCLES as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('عدد الفترات') }}</label><input required type="number" name="periods" value="1" min="1" max="36" class="input" oninput="syncAmount()"></div>
        <div><label class="label">{{ __('المبلغ') }}</label><input type="number" step="0.01" min="0" name="amount" class="input" required></div>
        @php
            // خصم مسوّق المنصة (TAS-2975) لكل باقة ودورة لفترة واحدة: يُطرح من المبلغ المقترح، وعمولته تُحسب من السعر قبل الخصم
            $mkDisc = [];
            foreach ($plans as $pl) { foreach ($pl->cycles() as $cy) { $q = \App\Platform\Marketing::quote($store, $pl->id, $cy, $storePrice($pl, $cy)); if ($q) { $mkDisc[$pl->id][$cy] = $q['discount']; } } }
            $mkName = $store->marketer_id ? \App\Models\Marketer::find($store->marketer_id) : null;
        @endphp
        @if ($mkName)<p class="text-xs text-emerald-700 sm:col-span-2 dark:text-emerald-400" data-marketer-hint>{{ __('المتجر عن طريق المسوّق :name (:code): المبلغ المقترح بعد خصمه، والعمولة تُحسب تلقائيًا عند التسجيل.', ['name' => $mkName->name, 'code' => $mkName->code]) }}</p>@endif
        <div><label class="label">{{ __('الطريقة') }}</label><select required name="method" class="input">@foreach (\App\Models\SubscriptionPayment::METHODS as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('المرجع') }}</label><input name="reference" class="input" dir="ltr" maxlength="100"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('ملاحظة') }}</label><input name="note" class="input" maxlength="500"></div>
    </x-form-dialog>

    @if ($store->is_demo)
        <dialog id="dlg-demo-real" class="m-auto w-full max-w-md rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
            <form method="POST" action="{{ route('admin.stores.demo-real', $store) }}" class="space-y-4 p-6">
                @csrf
                <h3 class="text-lg font-bold">{{ __('تحويل «:name» إلى منشأة حقيقية', ['name' => $store->name]) }}</h3>
                <p class="text-sm text-slate-500">{{ __('يصير الدفع فيها بالإنتاج ويعمل حين تكتمل بياناتها كباقي المتاجر، ويصير اشتراكها بانتظار الدفع بمهلته المعتادة. تبقى دفعات التجربة السابقة في سجلها خارج المحفظة.') }}</p>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button>
                    <button class="btn btn-primary">{{ __('تحويل') }}</button>
                </div>
            </form>
        </dialog>
        <dialog id="dlg-demo-delete" class="m-auto w-full max-w-md rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
            <form method="POST" action="{{ route('admin.stores.destroy', $store) }}" class="space-y-4 p-6">
                @csrf @method('DELETE')
                <h3 class="text-lg font-bold">{{ __('حذف «:name»', ['name' => $store->name]) }}</h3>
                <p class="text-sm text-slate-500">{{ __('تُحذف المنشأة نهائيًا بكل بياناتها ومستخدميها ومتجرها الإلكتروني، ولا يمكن التراجع.') }}</p>
                <div><label class="label">{{ __('اكتب اسم المنشأة للتأكيد') }}</label><input name="confirm" class="input" required maxlength="120" dir="auto" autocomplete="off" placeholder="{{ $store->name }}"></div>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button>
                    <button class="btn btn-primary">{{ __('حذف نهائيًا') }}</button>
                </div>
            </form>
        </dialog>
    @endif
    <dialog id="dlg-suspend" class="m-auto w-full max-w-md rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <form method="POST" action="{{ route('admin.stores.suspend', $store) }}" class="space-y-4 p-6">
            @csrf
            <h3 class="text-lg font-bold">{{ __('إيقاف «:name»', ['name' => $store->name]) }}</h3>
            <p class="text-sm text-slate-500">{{ __('لن يستطيع مستخدمو المتجر الدخول إلى النظام حتى تعيد تشغيله، وتبقى بياناته كما هي.') }}</p>
            <div><label class="label">{{ __('السبب') }}</label><input name="reason" class="input" required maxlength="500"></div>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button>
                <button class="btn btn-primary">{{ __('إيقاف') }}</button>
            </div>
        </form>
    </dialog>
    <script>
        // المبلغ المقترح = سعر الباقة للدورة × عدد الفترات
        function syncAmount() {
            const f = document.querySelector('#dlg-payment form'), opt = f.plan_id.selectedOptions[0];
            if (!opt) return;
            const n = Math.max(1, Number(f.periods.value) || 1), disc = (@json($mkDisc)[opt.value] || {})[f.cycle.value] || 0;
            f.amount.value = ((Number(opt.dataset[f.cycle.value]) - disc) * n).toFixed(2);
        }
    </script>
</x-layouts.admin>
