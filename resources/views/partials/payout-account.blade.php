{{-- حساب التسوية للمدفوعات الإلكترونية (TAS-2953): مصدر واحد في «بيانات المنشأة» و«محفظة المدفوعات». تحدده المنشأة وتعتمده المنصة --}}
@php
    $payAcc = \App\Services\PayoutAccounts::for(auth()->user()->establishment_id);
    $payEst = auth()->user()->establishment;
    $payOwner = auth()->user()->isOwner();
    $payVerify = \App\Payments\IbanVerification::enabled();
    $payIdentity = \App\Services\PayoutAccounts::identity($payEst);
    $payLfeen = app(\App\Payments\LfeenPayments\Merchants::class)->for($payEst);
@endphp
<section id="payout-account" class="card mb-6 min-w-0 scroll-mt-20" data-payout-account @if ($payAcc) data-status="{{ $payAcc->status }}" @endif>
    <div class="flex flex-wrap items-start gap-3">
        <svg class="mt-0.5 size-6 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 10h18M5 10v8m4-8v8m6-8v8m4-8v8M3 21h18M12 3l9 5H3z"/></svg>
        <div class="min-w-0 flex-1 basis-64">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="font-bold">{{ __('حساب التسوية') }}</h2>
                @if ($payAcc)<span class="badge {{ $payAcc->statusBadge() }}" data-payout-status>{{ $payAcc->statusLabel() }}</span>@endif
            </div>
            <p class="mt-0.5 text-sm text-slate-500">{{ __('الحساب البنكي الذي تحوّل إليه المنصة مدفوعات متجرك الإلكتروني (البطاقات وتابي وتمارا) بعد خصم رسومها.') }}</p>
        </div>
        @if ($payOwner)
            <button type="button" class="btn {{ $payAcc ? 'btn-ghost' : 'btn-primary' }} shrink-0 max-sm:w-full" data-payout-edit
                onclick='openForm("dlg-payout-account", {{ json_encode(["iban" => $payAcc?->ibanFormatted(), "holder" => $payAcc->holder ?? $payEst->name], JSON_HEX_APOS | JSON_UNESCAPED_UNICODE) }}, "{{ route('payout-account.update') }}")'>{{ $payAcc ? __('تغيير الحساب') : __('إضافة حساب التسوية') }}</button>
        @endif
    </div>

    @if ($payAcc)
        <dl class="mt-4 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div class="min-w-0"><dt class="text-xs text-slate-500">{{ __('الآيبان') }}</dt><dd><bdi dir="ltr" class="font-mono break-all">{{ $payAcc->ibanFormatted() }}</bdi></dd></div>
            <div><dt class="text-xs text-slate-500">{{ __('البنك') }}</dt><dd><x-bank :iban="$payAcc->iban" :name="$payAcc->bank_name" fallback="—" /></dd></div>
            <div class="min-w-0"><dt class="text-xs text-slate-500">{{ __('صاحب الحساب') }}</dt><dd class="break-words">{{ $payAcc->holder }}</dd></div>
            <div><dt class="text-xs text-slate-500">{{ __('شهادة الآيبان') }}</dt><dd>@if ($payAcc->hasCertificate())<a data-preview data-preview-title="{{ __('شهادة الآيبان') }}" class="underline" href="{{ route('payout-account.certificate') }}" target="_blank" rel="noopener">{{ __('عرض الشهادة') }}</a>@elseif ($payAcc->certificateMissing())<span class="badge badge-bad" data-certificate-missing>{{ __('الملف غير متوفر') }}</span>@else—@endif</dd></div>
        </dl>
        @if ($payAcc->verify_status || $payVerify)
            <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm" data-payout-verify="{{ $payAcc->verify_status ?? 'none' }}">
                <span class="badge {{ $payAcc->verifyBadge() }}">{{ $payAcc->ibanTrusted() ? '✓' : '!' }} {{ $payAcc->verifyLabel() }}</span>
                @if ($payAcc->verify_name)<span class="min-w-0 break-words text-slate-600 dark:text-slate-400">{{ __('الاسم لدى البنك:') }} <bdi>{{ $payAcc->verify_name }}</bdi></span>@endif
                @if ($payAcc->verified_at)<span class="text-xs text-slate-500 tabular-nums"><bdi dir="ltr">{{ $payAcc->verified_at->timezone(config('app.display_timezone'))->format('Y-m-d') }}</bdi></span>@endif
            </div>
        @endif
        @if ($payAcc->status === 'pending' && $payAcc->verify_status === 'manual_review')
            {{-- التحقق اليدوي (TAS-3629): لا خطوة على التاجر --}}
            <p class="mt-3 rounded-lg bg-amber-50 p-2.5 text-sm text-amber-800 dark:bg-amber-500/10 dark:text-amber-200" data-payout-manual>{{ __('تعذّر التحقق الآلي من البنك مرتين، فأحلنا الآيبان إلى فريق المنصة ليتحقق منه يدويًا. لا يلزمك أي إجراء، ويصلك إشعار بالنتيجة. يعمل الدفع الإلكتروني الآن، ويبقى رصيدك محفوظًا في محفظة المدفوعات.') }}</p>
        @elseif ($payAcc->status === 'pending')
            <p class="mt-3 rounded-lg bg-amber-50 p-2.5 text-sm text-amber-800 dark:bg-amber-500/10 dark:text-amber-200">{{ __('يعمل الدفع الإلكتروني الآن، وتراجع المنصة الحساب وشهادته قبل أول تحويل إليه. يبقى رصيدك محفوظًا في محفظة المدفوعات.') }}</p>
        @elseif ($payAcc->status === 'rejected')
            <p class="mt-3 rounded-lg bg-rose-50 p-2.5 text-sm text-rose-800 dark:bg-rose-500/10 dark:text-rose-200" data-payout-reason>{{ __('لم تعتمد المنصة الحساب. السبب: :reason', ['reason' => $payAcc->reason]) }} {{ __('صحّح البيانات أو أرفق الشهادة الصحيحة ثم احفظ.') }}</p>
        @endif
        {{-- المنشأة لدى بوابة دفع لفين: تُسجَّل باعتماد المنصة وحده، ولا يرفع المالك شيئًا (TAS-3546). يظهر هنا قرار لفين بالتقييد أو الإيقاف --}}
        @if ($payLfeen?->registered())
            <div class="mt-4 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-800" data-payout-lfeen="{{ $payLfeen->status }}">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold">{{ __('بوابة الدفع') }}</span>
                    <span class="badge {{ $payLfeen->statusBadge() }}">{{ $payLfeen->statusLabel() }}</span>
                </div>
                @if (in_array($payLfeen->status, ['restricted', 'suspended'], true))
                    {{-- قرار لفين يصل بحدث merchant.updated --}}
                    <p class="mt-2 text-slate-600 dark:text-slate-400" data-payout-lfeen-hold>{{ $payLfeen->status === 'suspended' ? __('أوقفت بوابة الدفع الدفع الإلكتروني لمنشأتك. تواصل مع الدعم لمعرفة السبب.') : __('قيّدت بوابة الدفع بعض طرق الدفع الإلكتروني لمنشأتك. تواصل مع الدعم لمعرفة السبب.') }}</p>
                @elseif ($payLfeen->status === 'pending_review')
                    <p class="mt-2 text-slate-600 dark:text-slate-400">{{ __('سُجّلت منشأتك لدى بوابة الدفع، ويكتمل تفعيلها قريبًا دون أي إجراء منك.') }}</p>
                @elseif ($payLfeen->isActive())
                    <p class="mt-2 text-slate-600 dark:text-slate-400">{{ __('الدفع الإلكتروني مفعّل لمنشأتك.') }}</p>
                @endif
            </div>
        @endif
    @else
        <p class="mt-3 rounded-lg bg-slate-100 p-2.5 text-sm dark:bg-slate-800">{{ __('لم تحدد حساب التسوية بعد، فلا تُنشأ لك تسوية حتى تحدده وتعتمده المنصة.') }}</p>
    @endif
</section>

@if ($payOwner)
    @once
        <x-form-dialog id="dlg-payout-account" :label="__('حساب التسوية')" :title="__('حساب التسوية')" :action="route('payout-account.update')" multipart :hint="__('يُرسل إلى المنصة للمراجعة، وتغييره لاحقًا يعيده إلى المراجعة.')">
            @if ($payVerify)
                <div class="sm:col-span-2 flex gap-2 rounded-lg bg-slate-100 p-2.5 text-sm dark:bg-slate-800" data-payout-verify-note>
                    <svg class="mt-0.5 size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l8 4v5c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V7z"/><path d="m9 12 2 2 4-4"/></svg>
                    @if ($payIdentity)
                        <p>{{ __('نتحقق من البنك عند الحفظ أن الآيبان يخص صاحب الرقم :id، ولا يُرسل حساب لا يجتاز التحقق.', ['id' => $payIdentity]) }}</p>
                    @else
                        <p>{{ __('أكمل طلب التوثيق أولًا: نتحقق من البنك أن الآيبان يخص المنشأة برقمها الموحد، أو برقم هوية صاحب وثيقة العمل الحر.') }}</p>
                    @endif
                </div>
            @endif
            <div class="sm:col-span-2">
                <label class="label" for="pa-iban">{{ __('الآيبان') }}</label>
                <input id="pa-iban" name="iban" class="input font-mono" dir="ltr" required maxlength="40" autocomplete="off" inputmode="text" placeholder="SA00 0000 0000 0000 0000 0000" data-iban-input>
                <p class="mt-1 text-xs text-slate-500" data-iban-bank aria-live="polite">{{ __('يبدأ بـ SA ويليه 22 رقمًا، ويُستنتج البنك منه.') }}</p>
            </div>
            <div class="sm:col-span-2">
                <label class="label" for="pa-holder">{{ __('اسم صاحب الحساب') }}</label>
                <input id="pa-holder" name="holder" class="input" required minlength="3" maxlength="150">
                <p class="mt-1 text-xs text-slate-500">{{ __('كما في شهادة الآيبان، ويطابق اسم المنشأة أو السجل التجاري (:name).', ['name' => $payEst->name]) }}</p>
            </div>
            <div class="sm:col-span-2">
                <label class="label" for="pa-cert">{{ __('شهادة الآيبان') }}</label>
                <input id="pa-cert" type="file" name="certificate" class="input" accept=".pdf,.jpg,.jpeg,.png,.webp" @if (! $payAcc?->hasCertificate()) required @endif>
                <p class="mt-1 text-xs text-slate-500">{{ $payAcc?->hasCertificate() ? __('اتركها فارغة لإبقاء الشهادة الحالية. PDF أو صورة حتى 5 ميجابايت.') : __('من تطبيق البنك أو موقعه. PDF أو صورة حتى 5 ميجابايت.') }}</p>
            </div>
        </x-form-dialog>
        @include('partials.iban-hint')
    @endonce
@endif
