{{-- المنشأة لدى بوابة دفع لفين (TAS-2851 المرحلة 2): الحالة والقدرات والحدود والمستندات ونطاقات الرجوع --}}
@php
    $lpSvc = app(\App\Payments\LfeenPayments\Merchants::class);
    $lpClient = app(\App\Payments\LfeenPayments\Client::class);
    $lpLink = $lpSvc->for($store);
    $lpMissing = $lpSvc->missing($store);
    $lpMode = $lpClient->mode();
    $lpModes = ['mock' => __('المحاكي'), 'test' => __('بيئة التجربة'), 'live' => __('الإنتاج')];
    $lpDocs = $lpLink?->latestDocuments() ?? [];
    $lpCapTone = ['active' => 'badge-good', 'pending' => 'badge-warn', 'inactive' => '', 'disabled' => 'badge-bad'];
    $lpCapLabel = ['active' => __('مفعّلة'), 'pending' => __('بانتظار التفعيل'), 'inactive' => __('غير مفعّلة'), 'disabled' => __('موقوفة')];
    $lpAuto = ['commercial_registration' => __('يُرفع تلقائيًا من ملف التوثيق'), 'freelance_certificate' => __('يُرفع تلقائيًا من ملف التوثيق'), 'iban_letter' => __('يُرفع تلقائيًا من شهادة حساب التسوية')];
    $lpTz = config('app.display_timezone');
@endphp
<section class="card mt-4 scroll-mt-20" id="lfeen-merchant" data-lfeen-merchant="{{ $lpLink?->status ?? 'none' }}">
    <div class="flex flex-wrap items-center gap-2">
        <h2 class="font-bold">{{ __('بوابة دفع لفين') }}</h2>
        <span class="badge {{ $lpLink?->registered() ? $lpLink->statusBadge() : '' }}" data-lfeen-status>{{ $lpLink ? $lpLink->statusLabel() : __('لم تُسجَّل بعد') }}</span>
        <span class="badge">{{ $lpModes[$lpMode] ?? $lpMode }}</span>
    </div>
    <p class="mt-1 text-sm text-slate-500">{{ __('اعتماد حساب التسوية هنا هو القرار الوحيد: تُسجَّل المنشأة لدى لفين تلقائيًا من بياناتها الموثقة (الاسم، والسجل التجاري أو وثيقة العمل الحر، والرقم الضريبي، والآيبان المعتمد، وبريد المالك)، وأي تغيير فيها يصل وحده. وقرار لفين بالتقييد أو الإيقاف يصل بإشعار ويظهر للتاجر.') }}</p>

    {{-- حساب التسوية الذي أرسله التاجر وينتظر قرار المنصة (BUG-4209): يُعرض هنا بحالته وتحقق البنك، ويُعتمد من مكانه --}}
    @php
        $lpAcc = $lpLink?->registered() ? null : \App\Services\PayoutAccounts::for($store->id);
        $lpAcc = $lpAcc?->isApproved() ? null : $lpAcc;
        $lpMissing = $lpAcc ? array_values(array_diff($lpMissing, [__('حساب تسوية معتمد من المنصة')])) : $lpMissing;
    @endphp
    @if ($lpMissing && ! $lpLink?->registered())
        <p class="mt-3 rounded-lg bg-amber-50 p-2.5 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200" data-lfeen-missing>{{ __('تُسجَّل المنشأة تلقائيًا عند استكمال: :list.', ['list' => implode('، ', $lpMissing)]) }}</p>
    @endif
    @if ($lpAcc)
        <div class="mt-3 rounded-xl border border-slate-200 p-4 text-sm dark:border-slate-800" data-lfeen-account="{{ $lpAcc->status }}">
            <p class="font-semibold">
                @if ($lpAcc->status === 'rejected') {{ __('رفضت المنصة حساب التسوية، وينتظر أن يرسل التاجر حسابًا صحيحًا.') }}
                @else {!! __('أرسل التاجر حساب التسوية في :date، وهو بانتظار اعتمادك. تُسجَّل المنشأة لدى لفين خلال ساعة من اعتماده.', ['date' => '<bdi dir="ltr" class="tabular-nums">'.e($lpAcc->submitted_at?->timezone($lpTz)->format('Y-m-d H:i') ?? '—').'</bdi>']) !!}
                @endif
            </p>
            <dl class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_auto_1fr_auto] lg:gap-x-6">
                <div class="min-w-0"><dt class="text-xs text-slate-500">{{ __('صاحب الحساب') }}</dt><dd class="break-words">{{ $lpAcc->holder }}</dd></div>
                <div class="min-w-0"><dt class="text-xs text-slate-500">{{ __('الآيبان') }}</dt><dd><bdi dir="ltr" class="whitespace-nowrap font-mono">{{ $lpAcc->ibanFormatted() }}</bdi></dd></div>
                <div class="min-w-0"><dt class="text-xs text-slate-500">{{ __('التحقق من البنك') }}</dt><dd><span class="badge {{ $lpAcc->verifyBadge() }}" data-lfeen-account-verify="{{ $lpAcc->verify_status ?? 'none' }}">{{ $lpAcc->verifyLabel(false) }}</span></dd></div>
                <div class="min-w-0"><dt class="text-xs text-slate-500">{{ __('شهادة الآيبان') }}</dt><dd>@if ($lpAcc->hasCertificate())<a data-preview data-preview-title="{{ __('شهادة الآيبان') }}" class="underline" href="{{ route('admin.store-payments.account.certificate', $store) }}" target="_blank" rel="noopener">{{ __('فتح الشهادة') }}</a>@elseif ($lpAcc->certificateMissing())<span class="badge badge-bad" data-certificate-missing>{{ __('الملف غير متوفر') }}</span>@else<span class="badge badge-warn">{{ __('لم تُرفق') }}</span>@endif</dd></div>
            </dl>
            @if ($lpAcc->status === 'rejected' && $lpAcc->reason)<p class="mt-3 text-slate-600 dark:text-slate-300">{{ __('السبب المُبلغ للتاجر: :reason', ['reason' => $lpAcc->reason]) }}</p>@endif
            <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                @if ($lpAcc->status === 'pending' && ! in_array($lpAcc->verify_status, [\App\Payments\IbanVerification::MISMATCH, \App\Payments\IbanVerification::MANUAL_REVIEW], true) && auth('platform')->user()?->allows('store_payments', 'manage'))
                    <form method="POST" action="{{ route('admin.store-payments.account', $store) }}" data-lfeen-approve-account>@csrf<input type="hidden" name="action" value="approve"><button class="btn btn-primary !py-1.5 text-sm">{{ __('اعتماد الحساب') }}</button></form>
                @endif
                <a href="{{ route('admin.store-payments.index', ['tab' => 'accounts']) }}" class="btn btn-ghost border border-slate-300 !py-1.5 text-sm dark:border-slate-700">{{ __('المراجعة والرفض في مدفوعات المتاجر') }}</a>
            </div>
        </div>
    @endif
    @if ($lpLink?->last_error)
        <p class="mt-3 rounded-lg bg-rose-50 p-2.5 text-sm text-rose-800 dark:bg-rose-500/10 dark:text-rose-200" data-lfeen-error>
            {{ __('آخر خطأ من لفين:') }} <bdi dir="ltr" class="font-mono">{{ $lpLink->last_error['code'] ?? '' }}</bdi>@if ($lpLink->last_error['param'] ?? null) · <bdi dir="ltr" class="font-mono">{{ $lpLink->last_error['param'] }}</bdi>@endif
            @if ($lpLink->last_error['message'] ?? null)<span class="block" data-lfeen-error-message><bdi dir="ltr">{{ $lpLink->last_error['message'] }}</bdi></span>@endif
            @if (! $lpLink->registered() && ($lpLink->last_error['at'] ?? null))<span class="block text-xs">{{ __('تعيد المنصة المحاولة آليًا كل ساعة. آخر محاولة: :date', ['date' => \Illuminate\Support\Carbon::parse($lpLink->last_error['at'])->timezone($lpTz)->format('Y-m-d H:i')]) }}</span>@endif
            @if ($lpLink->last_error['request_id'] ?? null)<span class="block text-xs">{{ __('معرّف الطلب') }} <bdi dir="ltr" class="font-mono">{{ $lpLink->last_error['request_id'] }}</bdi></span>@endif
        </p>
    @endif

    @if ($lpLink?->registered())
        <dl class="mt-4 grid gap-3 rounded-xl border border-slate-200 p-4 text-sm sm:grid-cols-2 lg:grid-cols-4 dark:border-slate-800">
            <div class="min-w-0"><dt class="text-xs text-slate-500">{{ __('رقم المنشأة لدى لفين') }}</dt><dd><bdi dir="ltr" class="break-all font-mono" data-lfeen-id>{{ $lpLink->merchant_id }}</bdi></dd></div>
            <div class="min-w-0"><dt class="text-xs text-slate-500">{{ __('المرجع') }}</dt><dd><bdi dir="ltr" class="break-all font-mono">{{ $lpLink->reference }}</bdi></dd></div>
            <div class="min-w-0"><dt class="text-xs text-slate-500">{{ __('حساب التسوية') }}</dt><dd><bdi dir="ltr" class="font-mono">•••• {{ $lpLink->iban_last4 ?: '—' }}</bdi></dd></div>
            <div class="min-w-0"><dt class="text-xs text-slate-500">{{ __('آخر مزامنة') }}</dt><dd><bdi dir="ltr" class="tabular-nums">{{ $lpLink->synced_at?->timezone($lpTz)->format('Y-m-d H:i') ?? '—' }}</bdi></dd></div>
        </dl>

        <div class="mt-4 grid gap-4 lg:grid-cols-2">
            <div class="min-w-0">
                <h3 class="text-sm font-semibold">{{ __('طرق الدفع') }}</h3>
                <ul class="mt-2 divide-y divide-slate-200 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800" data-lfeen-capabilities>
                    @foreach (\App\Models\LfeenPayMerchant::CAPABILITIES as $k => $label)
                        @php $cs = $lpLink->capabilityStatus($k) ?? 'inactive'; @endphp
                        <li class="flex items-center justify-between gap-2 px-3 py-2"><span>{{ __($label) }}</span><span class="badge {{ $lpCapTone[$cs] ?? '' }}">{{ $lpCapLabel[$cs] ?? $cs }}</span></li>
                    @endforeach
                </ul>
            </div>
            <div class="min-w-0">
                <h3 class="text-sm font-semibold">{{ __('حدود المبالغ') }}</h3>
                <ul class="mt-2 divide-y divide-slate-200 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800" data-lfeen-limits>
                    <li class="flex items-center justify-between gap-2 px-3 py-2"><span>{{ __('حد العملية الواحدة') }}</span><bdi class="tabular-nums">{{ $lpLink->limitSar('per_transaction') !== null ? number_format($lpLink->limitSar('per_transaction'), 2).' '.__('ر.س') : '—' }}</bdi></li>
                    <li class="flex items-center justify-between gap-2 px-3 py-2"><span>{{ __('حد رابط الدفع') }}</span><bdi class="tabular-nums">{{ $lpLink->limitSar('link.per_transaction') !== null ? number_format($lpLink->limitSar('link.per_transaction'), 2).' '.__('ر.س') : '—' }}</bdi></li>
                </ul>
                <p class="mt-1 text-xs text-slate-500">{{ __('يحددها لفين، وتظهر هنا كما في آخر مزامنة.') }}</p>
            </div>
        </div>

        {{-- المستندات للسجل لدى لفين لا شرط للتفعيل (TAS-3546): يُرفع ما وُثّق عندنا تلقائيًا --}}
        <h3 class="mt-5 text-sm font-semibold">{{ __('المستندات') }}</h3>
        <p class="text-xs text-slate-500">{{ __('تُرفع تلقائيًا للسجل لدى لفين، وليست شرطًا للتفعيل.') }}</p>
        <ul class="mt-2 divide-y divide-slate-200 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800" data-lfeen-documents>
            @forelse ($lpDocs as $type => $d)
                <li class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 px-3 py-2.5" data-doc="{{ $type }}">
                    <div class="min-w-0 flex-1 basis-56"><span class="font-medium">{{ __(\App\Models\LfeenPayMerchant::DOCUMENTS[$type] ?? $type) }}</span>@if (isset($lpAuto[$type]))<span class="block text-xs text-slate-500">{{ $lpAuto[$type] }}</span>@endif</div>
                    <span class="block max-w-[16rem] truncate text-xs text-slate-500" title="{{ $d['filename'] ?? '' }}"><bdi>{{ $d['filename'] ?? '' }}</bdi></span>
                </li>
            @empty
                <li class="px-3 py-2 text-slate-500">{{ __('لم يُرفع مستند بعد.') }}</li>
            @endforelse
        </ul>

        <h3 class="mt-5 text-sm font-semibold">{{ __('نطاقات الرجوع') }}</h3>
        <p class="text-xs text-slate-500">{{ __('النطاقات التي يعود إليها العميل بعد الدفع. نطاقات المنشأة الموثقة تُضاف تلقائيًا، وتعمل فورًا.') }}</p>
        <ul class="mt-2 divide-y divide-slate-200 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800" data-lfeen-domains>
            @forelse ((array) $lpLink->return_domains as $rd)
                <li class="flex items-center justify-between gap-2 px-3 py-2">
                    <bdi dir="ltr" class="min-w-0 truncate font-mono">{{ $rd['domain'] }}</bdi>
                    <span class="flex items-center gap-2">
                        <span class="badge {{ ($rd['status'] ?? '') === 'active' ? 'badge-good' : 'badge-warn' }}">{{ ($rd['status'] ?? '') === 'active' ? __('يعمل') : __('بانتظار لفين') }}</span>
                        <form method="POST" action="{{ route('admin.stores.lfeen.domains.destroy', [$store, $rd['domain']]) }}" onsubmit="return confirm(@js(__('حذف هذا النطاق من نطاقات الرجوع؟')))">@csrf @method('DELETE')<button class="text-xs text-rose-700 hover:underline dark:text-rose-300">{{ __('حذف') }}</button></form>
                    </span>
                </li>
            @empty
                <li class="px-3 py-2 text-slate-500">{{ __('لا نطاقات خاصة. الدفع يعود إلى نطاق المنصة.') }}</li>
            @endforelse
        </ul>
        <form method="POST" action="{{ route('admin.stores.lfeen.domains.store', $store) }}" class="mt-3 flex flex-wrap items-end gap-2">
            @csrf
            <div class="min-w-0 flex-1"><label class="label" for="lp-domain">{{ __('إضافة نطاق') }}</label><input id="lp-domain" name="domain" dir="ltr" class="input" placeholder="shop.example.com" maxlength="253" required></div>
            <button class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('إضافة') }}</button>
        </form>

        @if ($lpMode === 'mock')
            <form method="POST" action="{{ route('admin.stores.lfeen.mock-review', $store) }}" class="mt-5 flex flex-wrap items-center gap-2 rounded-xl border border-dashed border-slate-300 p-3 text-sm dark:border-slate-700" data-lfeen-mock>
                @csrf
                <span class="text-slate-500">{{ __('المحاكي: قرار أدمن لفين') }}</span>
                <button name="decision" value="activate" class="btn btn-ghost border border-slate-300 !py-1 text-xs dark:border-slate-700">{{ __('تفعيل') }}</button>
                <button name="decision" value="restrict" class="btn btn-ghost border border-slate-300 !py-1 text-xs dark:border-slate-700">{{ __('تقييد') }}</button>
                <button name="decision" value="suspend" class="btn btn-ghost border border-slate-300 !py-1 text-xs dark:border-slate-700">{{ __('إيقاف') }}</button>
            </form>
        @endif
    @endif
</section>
