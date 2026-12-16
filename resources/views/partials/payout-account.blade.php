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
            <div><dt class="text-xs text-slate-500">{{ __('شهادة الآيبان') }}</dt><dd>@if ($payAcc->certificate_path)<a data-preview data-preview-title="{{ __('شهادة الآيبان') }}" class="underline" href="{{ route('payout-account.certificate') }}" target="_blank" rel="noopener">{{ __('عرض الشهادة') }}</a>@else—@endif</dd></div>
        </dl>
        @if ($payAcc->verify_status || $payVerify)
            <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm" data-payout-verify="{{ $payAcc->verify_status ?? 'none' }}">
                <span class="badge {{ $payAcc->verifyBadge() }}">{{ $payAcc->verify_status === 'verified' ? '✓' : '!' }} {{ $payAcc->verifyLabel() }}</span>
                @if ($payAcc->verify_name)<span class="min-w-0 break-words text-slate-600 dark:text-slate-400">{{ __('الاسم لدى البنك:') }} <bdi>{{ $payAcc->verify_name }}</bdi></span>@endif
                @if ($payAcc->verified_at)<span class="text-xs text-slate-500 tabular-nums"><bdi dir="ltr">{{ $payAcc->verified_at->timezone(config('app.display_timezone'))->format('Y-m-d') }}</bdi></span>@endif
            </div>
        @endif
        @if ($payAcc->status === 'pending')
            <p class="mt-3 rounded-lg bg-amber-50 p-2.5 text-sm text-amber-800 dark:bg-amber-500/10 dark:text-amber-200">{{ __('يعمل الدفع الإلكتروني الآن، وتراجع المنصة الحساب وشهادته قبل أول تحويل إليه. يبقى رصيدك محفوظًا في محفظة المدفوعات.') }}</p>
        @elseif ($payAcc->status === 'rejected')
            <p class="mt-3 rounded-lg bg-rose-50 p-2.5 text-sm text-rose-800 dark:bg-rose-500/10 dark:text-rose-200" data-payout-reason>{{ __('لم تعتمد المنصة الحساب. السبب: :reason', ['reason' => $payAcc->reason]) }} {{ __('صحّح البيانات أو أرفق الشهادة الصحيحة ثم احفظ.') }}</p>
        @endif
        {{-- المنشأة لدى بوابة دفع لفين (TAS-2851): حالتها، والمستندات التي تطلبها ويرفعها المالك هنا --}}
        @if ($payLfeen?->registered())
            @php $lfDue = $payLfeen->documentsDue(); $lfDocs = $payLfeen->latestDocuments(); @endphp
            <div class="mt-4 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-800" data-payout-lfeen="{{ $payLfeen->status }}">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold">{{ __('بوابة الدفع') }}</span>
                    <span class="badge {{ $payLfeen->statusBadge() }}">{{ $payLfeen->statusLabel() }}</span>
                </div>
                @if (in_array($payLfeen->status, ['restricted', 'suspended'], true))
                    {{-- قرار لفين يصل بحدث merchant.updated (TAS-3546) --}}
                    <p class="mt-2 text-slate-600 dark:text-slate-400" data-payout-lfeen-hold>{{ $payLfeen->status === 'suspended' ? __('أوقفت بوابة الدفع الدفع الإلكتروني لمنشأتك. تواصل مع الدعم لمعرفة السبب.') : __('قيّدت بوابة الدفع بعض طرق الدفع الإلكتروني لمنشأتك. تواصل مع الدعم لمعرفة السبب.') }}</p>
                @endif
                @if ($lfDue)
                    <p class="mt-2 text-slate-600 dark:text-slate-400">{{ __('تطلب بوابة الدفع المستندات التالية لتفعيل الدفع الإلكتروني:') }}</p>
                    <ul class="mt-1 list-inside list-disc space-y-0.5" data-payout-lfeen-due>
                        @foreach ($lfDue as $t)
                            <li>{{ __(\App\Models\LfeenPayMerchant::DOCUMENTS[$t] ?? $t) }}@if (($lfDocs[$t]['status'] ?? null) === 'rejected')<span class="block ps-5 text-xs text-rose-700 dark:text-rose-300">{{ __('رُفض الملف السابق') }}</span>@endif</li>
                        @endforeach
                    </ul>
                    @if ($payOwner)
                        <form method="POST" action="{{ route('payout-account.lfeen-document') }}" enctype="multipart/form-data" class="mt-3 grid gap-2 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                            @csrf
                            <div class="min-w-0"><label class="label" for="lf-type">{{ __('المستند') }}</label>
                                <select id="lf-type" name="type" class="input" required>@foreach ($lfDue as $t)<option value="{{ $t }}">{{ __(\App\Models\LfeenPayMerchant::DOCUMENTS[$t] ?? $t) }}</option>@endforeach</select></div>
                            <div class="min-w-0"><label class="label" for="lf-file">{{ __('الملف (PDF أو JPG أو PNG حتى 10 ميغابايت)') }}</label><input id="lf-file" type="file" name="document" accept=".pdf,.jpg,.jpeg,.png" class="input" required></div>
                            <button class="btn btn-primary max-sm:w-full">{{ __('إرسال') }}</button>
                        </form>
                    @endif
                @elseif ($payLfeen->status === 'pending_review')
                    <p class="mt-2 text-slate-600 dark:text-slate-400">{{ __('وصلت مستنداتك إلى بوابة الدفع، وهي قيد المراجعة.') }}</p>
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
                <input id="pa-cert" type="file" name="certificate" class="input" accept=".pdf,.jpg,.jpeg,.png,.webp" @if (! $payAcc?->certificate_path) required @endif>
                <p class="mt-1 text-xs text-slate-500">{{ $payAcc?->certificate_path ? __('اتركها فارغة لإبقاء الشهادة الحالية. PDF أو صورة حتى 5 ميجابايت.') : __('من تطبيق البنك أو موقعه. PDF أو صورة حتى 5 ميجابايت.') }}</p>
            </div>
        </x-form-dialog>
        <script>
            (() => {
                const banks = @json(collect(\App\Support\Banks::LIST)->keys()->mapWithKeys(fn ($c) => [$c => ['n' => __(\App\Support\Banks::get($c)['name']), 'logo' => \App\Support\Banks::get($c)['logo']]]));
                const input = document.querySelector('[data-iban-input]'), out = document.querySelector('[data-iban-bank]'), hint = out?.textContent;
                const valid = v => {
                    if (!/^SA\d{22}$/.test(v)) return false;
                    const d = (v.slice(4) + v.slice(0, 4)).replace(/[A-Z]/g, c => c.charCodeAt(0) - 55);
                    let r = 0; for (let i = 0; i < d.length; i += 7) r = Number(String(r) + d.slice(i, i + 7)) % 97;
                    return r === 1;
                };
                const check = () => {
                    const v = input.value.replace(/[\s-]+/g, '').toUpperCase();
                    if (!v) { out.textContent = hint; input.setCustomValidity(''); return; }
                    const ok = valid(v), bank = banks[v.slice(4, 6)];
                    input.setCustomValidity(ok || v.length < 24 ? '' : __('الآيبان غير صحيح: يبدأ بـ SA ويليه 22 رقمًا، وتحقّق من الأرقام.'));
                    out.textContent = ok ? (bank ? __('البنك: :bank').replace(':bank', bank.n) : __('آيبان صحيح')) : (v.length < 24 ? hint : __('الآيبان غير صحيح: يبدأ بـ SA ويليه 22 رقمًا، وتحقّق من الأرقام.'));
                    // شعار البنك قبل اسمه فور اكتمال الآيبان (TAS-3357)
                    if (ok && bank?.logo) {
                        const box = document.createElement('span'), img = document.createElement('img');
                        box.className = 'me-2 inline-flex h-5 w-9 shrink-0 items-center justify-center overflow-hidden rounded border border-slate-200 bg-white p-0.5 align-middle dark:border-slate-700';
                        img.src = bank.logo; img.alt = ''; img.className = 'max-h-full max-w-full object-contain';
                        box.append(img); out.prepend(box);
                    }
                };
                input?.addEventListener('input', check);
                input?.addEventListener('change', check);
            })();
        </script>
    @endonce
@endif
