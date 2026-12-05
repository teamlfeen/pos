{{-- المنشأة لدى بوابة دفع لفين (TAS-2851 المرحلة 2): الحالة والقدرات والحدود والمستندات ونطاقات الرجوع --}}
@php
    $lpSvc = app(\App\Payments\LfeenPayments\Merchants::class);
    $lpClient = app(\App\Payments\LfeenPayments\Client::class);
    $lpLink = $lpSvc->for($store);
    $lpMissing = $lpSvc->missing($store);
    $lpMode = $lpClient->mode();
    $lpModes = ['mock' => __('المحاكي'), 'test' => __('بيئة التجربة'), 'live' => __('الإنتاج')];
    $lpDocs = $lpLink?->latestDocuments() ?? [];
    $lpDue = $lpLink?->documentsDue() ?? [];
    $lpRequired = (array) ($lpLink?->requirements['documents_required'] ?? array_keys(\App\Models\LfeenPayMerchant::DOCUMENTS));
    $lpCapTone = ['active' => 'badge-good', 'pending' => 'badge-warn', 'inactive' => '', 'disabled' => 'badge-bad'];
    $lpCapLabel = ['active' => __('مفعّلة'), 'pending' => __('بانتظار التفعيل'), 'inactive' => __('غير مفعّلة'), 'disabled' => __('موقوفة')];
    $lpAuto = ['commercial_registration' => __('يُرفع تلقائيًا من ملف التوثيق'), 'iban_letter' => __('يُرفع تلقائيًا من شهادة حساب التسوية')];
    $lpTz = config('app.display_timezone');
@endphp
<section class="card mt-4 scroll-mt-20" id="lfeen-merchant" data-lfeen-merchant="{{ $lpLink?->status ?? 'none' }}">
    <div class="flex flex-wrap items-center gap-2">
        <h2 class="font-bold">{{ __('بوابة دفع لفين') }}</h2>
        <span class="badge {{ $lpLink?->registered() ? $lpLink->statusBadge() : '' }}" data-lfeen-status>{{ $lpLink ? $lpLink->statusLabel() : __('لم تُسجَّل بعد') }}</span>
        <span class="badge">{{ $lpModes[$lpMode] ?? $lpMode }}</span>
        <div class="ms-auto flex flex-wrap gap-2">
            @if ($lpLink?->registered())
                <form method="POST" action="{{ route('admin.stores.lfeen.sync', $store) }}">@csrf<button class="btn btn-ghost border border-slate-300 !py-1.5 text-sm dark:border-slate-700" data-lfeen-sync>{{ __('مزامنة') }}</button></form>
            @else
                <form method="POST" action="{{ route('admin.stores.lfeen.register', $store) }}">@csrf<button class="btn btn-primary !py-1.5 text-sm" @disabled($lpMissing) data-lfeen-register>{{ __('تسجيل المنشأة لدى لفين') }}</button></form>
            @endif
        </div>
    </div>
    <p class="mt-1 text-sm text-slate-500">{{ __('تُسجَّل المنشأة من بياناتها الموثقة هنا: الاسم، والسجل التجاري أو وثيقة العمل الحر، والرقم الضريبي، والآيبان المعتمد، وبريد المالك. وأي تغيير فيها يُرسل إلى لفين عند المزامنة، واعتماد آيبان جديد يرسله تلقائيًا.') }}</p>

    @if ($lpMissing && ! $lpLink?->registered())
        <p class="mt-3 rounded-lg bg-amber-50 p-2.5 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200" data-lfeen-missing>{{ __('لا تُسجَّل المنشأة قبل استكمال: :list.', ['list' => implode('، ', $lpMissing)]) }}</p>
    @endif
    @if ($lpLink?->last_error)
        <p class="mt-3 rounded-lg bg-rose-50 p-2.5 text-sm text-rose-800 dark:bg-rose-500/10 dark:text-rose-200" data-lfeen-error>
            {{ __('آخر خطأ من لفين:') }} <bdi dir="ltr" class="font-mono">{{ $lpLink->last_error['code'] ?? '' }}</bdi>@if ($lpLink->last_error['param'] ?? null) · <bdi dir="ltr" class="font-mono">{{ $lpLink->last_error['param'] }}</bdi>@endif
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
                        @php $cs = $lpLink->capabilities[$k]['status'] ?? 'inactive'; @endphp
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

        <h3 class="mt-5 text-sm font-semibold">{{ __('المستندات') }}</h3>
        <ul class="mt-2 divide-y divide-slate-200 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800" data-lfeen-documents>
            @foreach (\App\Models\LfeenPayMerchant::DOCUMENTS as $type => $label)
                @continue(! in_array($type, $lpRequired, true) && ! isset($lpDocs[$type]))
                @php $d = $lpDocs[$type] ?? null; $due = in_array($type, $lpDue, true); @endphp
                <li class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 px-3 py-2.5" data-doc="{{ $type }}">
                    <div class="min-w-0 flex-1 basis-56"><span class="font-medium">{{ __($label) }}</span>@if (isset($lpAuto[$type]))<span class="block text-xs text-slate-500">{{ $lpAuto[$type] }}</span>@endif</div>
                    <div class="min-w-0 text-end">
                        @if ($d && ! ($due && $d['status'] !== 'rejected'))
                            <span class="badge {{ \App\Models\LfeenPayMerchant::DOCUMENT_STATUSES[$d['status']][1] ?? '' }}">{{ __(\App\Models\LfeenPayMerchant::DOCUMENT_STATUSES[$d['status']][0] ?? $d['status']) }}</span>
                        @else
                            <span class="badge badge-bad">{{ $d ? __('مطلوب مستند جديد') : __('مطلوب') }}</span>
                        @endif
                        @if ($d)<span class="block max-w-[16rem] truncate text-xs text-slate-500" title="{{ $d['filename'] ?? '' }}"><bdi>{{ $d['filename'] ?? '' }}</bdi></span>@endif
                        @if (($d['status'] ?? null) === 'rejected' && ($d['rejection_reason'] ?? null))<span class="block text-xs text-rose-700 dark:text-rose-300">{{ __('سبب الرفض:') }} <bdi>{{ $d['rejection_reason'] }}</bdi></span>@endif
                    </div>
                </li>
            @endforeach
        </ul>
        <form method="POST" action="{{ route('admin.stores.lfeen.document', $store) }}" enctype="multipart/form-data" class="mt-3 grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end" data-lfeen-upload>
            @csrf
            <div class="min-w-0"><label class="label" for="lp-doc-type">{{ __('نوع المستند') }}</label>
                <select id="lp-doc-type" name="type" class="input" required>
                    @foreach (\App\Models\LfeenPayMerchant::DOCUMENTS as $type => $label)
                        <option value="{{ $type }}" @selected(old('type', $lpDue[0] ?? null) === $type)>{{ __($label) }}</option>
                    @endforeach
                </select></div>
            <div class="min-w-0"><label class="label" for="lp-doc-file">{{ __('الملف (PDF أو JPG أو PNG حتى 10 ميغابايت)') }}</label><input id="lp-doc-file" type="file" name="document" accept=".pdf,.jpg,.jpeg,.png" class="input" required></div>
            <button class="btn btn-primary">{{ __('رفع إلى لفين') }}</button>
        </form>

        <h3 class="mt-5 text-sm font-semibold">{{ __('نطاقات الرجوع') }}</h3>
        <p class="text-xs text-slate-500">{{ __('النطاقات التي يعود إليها العميل بعد الدفع. نطاقات المنشأة الموثقة تُضاف تلقائيًا، وتعمل فورًا.') }}</p>
        <ul class="mt-2 divide-y divide-slate-200 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800" data-lfeen-domains>
            @forelse ((array) $lpLink->return_domains as $rd)
                <li class="flex items-center justify-between gap-2 px-3 py-2">
                    <bdi dir="ltr" class="min-w-0 truncate font-mono">{{ $rd['domain'] }}</bdi>
                    <span class="flex items-center gap-2">
                        <span class="badge {{ ($rd['status'] ?? '') === 'active' ? 'badge-good' : 'badge-warn' }}">{{ ($rd['status'] ?? '') === 'active' ? __('يعمل') : __('بانتظار لفين') }}</span>
                        <form method="POST" action="{{ route('admin.stores.lfeen.domains.destroy', [$store, $rd['id']]) }}" onsubmit="return confirm(@js(__('حذف هذا النطاق من نطاقات الرجوع؟')))">@csrf @method('DELETE')<button class="text-xs text-rose-700 hover:underline dark:text-rose-300">{{ __('حذف') }}</button></form>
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
                <span class="text-slate-500">{{ __('المحاكي: قرار مراجعي لفين') }}</span>
                <button name="decision" value="approve" class="btn btn-ghost border border-slate-300 !py-1 text-xs dark:border-slate-700">{{ __('قبول المستندات وتفعيل المنشأة') }}</button>
                <button name="decision" value="reject_documents" class="btn btn-ghost border border-slate-300 !py-1 text-xs dark:border-slate-700">{{ __('رفض المستندات') }}</button>
                <button name="decision" value="restrict" class="btn btn-ghost border border-slate-300 !py-1 text-xs dark:border-slate-700">{{ __('تقييد') }}</button>
                <button name="decision" value="suspend" class="btn btn-ghost border border-slate-300 !py-1 text-xs dark:border-slate-700">{{ __('إيقاف') }}</button>
            </form>
        @endif
    @endif
</section>
