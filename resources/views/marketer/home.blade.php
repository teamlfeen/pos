{{-- بوابة مسوّق المنصة (TAS-2975): الرصيد والرابط والمشتركون والعمولات وطلب السحب --}}
@php
    $en = app()->getLocale() === 'en';
    $f = fn ($v) => number_format((float) $v, 2);
    $d = fn ($t) => $t?->timezone(config('app.display_timezone'))->format('Y-m-d');
    $pending = $payouts->firstWhere('status', 'pending');
    $dt = fn ($t) => $t?->timezone(config('app.display_timezone'))->format('Y-m-d H:i');
    $kinds = \App\Support\ActivityCatalog::kinds();
    $pvStates = ['active' => ['صالح', 'badge-good'], 'expired' => ['منتهٍ', 'badge-bad'], 'disabled' => ['موقوف', 'badge-bad']];
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>@include('partials.auth-head', ['title' => __('بوابة المسوقين')])</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100">
<header class="sticky top-0 z-10 border-b border-slate-200 bg-white/90 backdrop-blur dark:border-slate-800 dark:bg-slate-900/90">
    <div class="mx-auto flex max-w-5xl items-center justify-between gap-3 px-4 py-3">
        <div class="flex min-w-0 items-center gap-3">
            <x-lfeen-logo class="h-7 w-auto shrink-0 text-slate-950 dark:text-white" />
            <span class="hidden h-5 border-s border-slate-300 sm:block dark:border-slate-700"></span>
            <span class="hidden truncate text-sm font-medium text-slate-500 sm:block">{{ __('بوابة المسوقين') }}</span>
        </div>
        <div class="flex items-center gap-2">
            <button type="button" onclick="toggleTheme()" class="grid size-9 place-items-center rounded-full border border-slate-200 text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800" aria-label="{{ __('تبديل الوضع الفاتح/الداكن') }}">
                <svg class="size-4 dark:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
                <svg class="hidden size-4 dark:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
            </button>
            <form method="POST" action="{{ route('locale') }}">@csrf<input type="hidden" name="locale" value="{{ $en ? 'ar' : 'en' }}"><button class="rounded-full border border-slate-200 px-3 py-1.5 text-sm hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" lang="{{ $en ? 'ar' : 'en' }}">{{ $en ? 'العربية' : 'English' }}</button></form>
            <form method="POST" action="{{ route('marketer.logout') }}">@csrf<button class="rounded-full px-3 py-1.5 text-sm text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950">{{ __('خروج') }}</button></form>
        </div>
    </div>
</header>

<main class="mx-auto max-w-5xl space-y-5 px-4 py-6">
    @if (session('status'))<div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-900 dark:bg-rose-950 dark:text-rose-200" role="alert">{{ $errors->first() }}</div>@endif

    <div class="flex flex-wrap items-end justify-between gap-2">
        <div>
            <h1 class="text-2xl font-extrabold">{{ __('أهلًا :name', ['name' => $m->name]) }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ __('كل متجر يشترك برابطك أو برمزك يحصل على خصم، وتكسب أنت عمولة عن اشتراكه.') }}</p>
        </div>
        <a href="{{ route('marketer.terms') }}" class="text-sm underline">{{ __('شروط البرنامج') }}</a>
    </div>

    @unless ($m->approved())
        <section class="card space-y-2" data-marketer-status="{{ $m->status }}">
            <h2 class="font-bold">{{ $m->status === 'rejected' ? __('لم يُقبل طلبك') : __('طلبك قيد المراجعة') }}</h2>
            @if ($m->status === 'rejected')
                <p class="text-sm">{{ __('السبب: :r', ['r' => $m->reject_reason]) }}</p>
                <p class="text-sm text-slate-500">{{ __('للاستفسار تواصل مع فريق :brand.', ['brand' => \App\Support\Brand::name()]) }}</p>
            @else
                <p class="text-sm text-slate-500">{{ __('نراجع طلبات التسجيل خلال يومي عمل، ونرسل لك رمزك ورابطك على جوالك فور الاعتماد.') }}</p>
            @endif
        </section>
    @else
    {{-- أداء الرابط --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4" data-marketer-stats>
        <div class="card"><p class="text-sm text-slate-500">{{ __('النقرات') }}</p><p class="mt-1 text-xl font-extrabold tabular-nums sm:text-2xl">{{ number_format($stats['clicks']) }}</p></div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('التسجيلات') }}</p><p class="mt-1 text-xl font-extrabold tabular-nums sm:text-2xl">{{ number_format($stats['signups']) }}</p></div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('المشتركون') }}</p><p class="mt-1 text-xl font-extrabold tabular-nums sm:text-2xl">{{ number_format($stats['paying']) }}</p></div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('نسبة التحويل') }}</p><p class="mt-1 text-xl font-extrabold tabular-nums sm:text-2xl" dir="ltr">{{ $stats['conversion'] === null ? '—' : $stats['conversion'].'%' }}</p><p class="mt-1 text-xs text-slate-500">{{ __('من النقرات إلى الاشتراك') }}</p></div>
    </div>

    {{-- الرصيد --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4" data-marketer-balances>
        <div class="card"><p class="text-sm text-slate-500">{{ __('قابل للسحب') }}</p><p class="mt-1 text-xl font-extrabold sm:text-2xl"><bdi>{{ $f($balances['available']) }}</bdi> <x-sar /></p></div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('معلّق') }}</p><p class="mt-1 text-xl font-extrabold sm:text-2xl"><bdi>{{ $f($balances['pending']) }}</bdi> <x-sar /></p><p class="mt-1 text-xs text-slate-500">{{ __('يصير قابلًا للسحب بعد :n يومًا من الدفع', ['n' => $settings['hold_days']]) }}</p></div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('في طلب سحب') }}</p><p class="mt-1 text-xl font-extrabold sm:text-2xl"><bdi>{{ $f($balances['requested']) }}</bdi> <x-sar /></p></div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('حُوّل لك') }}</p><p class="mt-1 text-xl font-extrabold sm:text-2xl"><bdi>{{ $f($balances['paid']) }}</bdi> <x-sar /></p></div>
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        {{-- الرابط والرمز --}}
        <section class="card space-y-3" data-marketer-link>
            <h2 class="font-bold">{{ __('رابطك ورمزك') }}</h2>
            <div class="flex items-center justify-between gap-3 rounded-xl bg-slate-100 px-3 py-2 dark:bg-slate-800">
                <span class="text-sm text-slate-500">{{ __('الرمز') }}</span><b class="font-mono text-lg tracking-widest" dir="ltr">{{ $m->code }}</b>
            </div>
            <input class="input text-xs" dir="ltr" readonly value="{{ $link }}" onfocus="this.select()" aria-label="{{ __('الرابط') }}">
            <div class="grid grid-cols-2 gap-2">
                <button type="button" class="btn btn-ghost border border-slate-200 dark:border-slate-700" onclick="navigator.clipboard?.writeText(@js($link)).then(() => { this.textContent = @js(__('تم النسخ')); })">{{ __('نسخ الرابط') }}</button>
                <a class="btn btn-primary" target="_blank" rel="noopener" href="https://wa.me/?text={{ rawurlencode(__('نظام نقاط بيع ومتجر إلكتروني لمحلك، واشترك برابطي واحصل على خصم:')."\n".$link) }}">{{ __('مشاركة واتساب') }}</a>
            </div>
            <details class="rounded-xl border border-slate-200 px-3 py-2 dark:border-slate-700"><summary class="cursor-pointer text-sm font-medium">{{ __('رمز QR للرابط') }}</summary>
                <div class="mt-2 flex flex-wrap items-center gap-3"><img src="{{ \App\Support\Barcode::qrDataUri($link, 200) }}" alt="QR" width="120" height="120" class="rounded-lg bg-white p-1"><a download="qr-{{ $m->code }}.svg" href="{{ \App\Support\Barcode::qrDataUri($link, 600) }}" class="btn btn-ghost">{{ __('تنزيل') }}</a></div>
            </details>
            <p class="text-xs text-slate-500">{{ __('الرابط يبقى محفوظًا عند الزائر :n يومًا، أو يكتب صاحب المتجر رمزك في صفحة الاشتراك قبل أول دفعة.', ['n' => $settings['cookie_days']]) }}</p>
        </section>

        {{-- طلب السحب --}}
        <section class="card space-y-3" data-marketer-payout>
            <h2 class="font-bold">{{ __('سحب الرصيد') }}</h2>
            @if ($pending)
                <p class="rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">{!! __('طلب سحب :amount ريال بانتظار التحويل منذ :date.', ['amount' => $f($pending->amount), 'date' => '<bdi class="whitespace-nowrap">'.$d($pending->created_at).'</bdi>']) !!}</p>
            @elseif ($balances['available'] >= max(0.01, $settings['min_payout']))
                <form method="POST" action="{{ route('marketer.payout') }}" class="space-y-3">@csrf
                    <div><label class="label" for="mk-iban">{{ __('الآيبان') }}</label><input id="mk-iban" name="iban" class="input font-mono" dir="ltr" maxlength="34" value="{{ old('iban', $m->iban) }}" placeholder="SA00 0000 0000 0000 0000 0000" required></div>
                    <div><label class="label" for="mk-holder">{{ __('اسم صاحب الحساب') }}</label><input id="mk-holder" name="holder" class="input" maxlength="120" value="{{ old('holder', $m->holder ?? $m->name) }}"></div>
                    <button class="btn btn-primary w-full">{{ __('اطلب سحب :amount ريال', ['amount' => $f($balances['available'])]) }}</button>
                </form>
            @else
                <p class="rounded-xl bg-slate-100 px-3 py-2 text-sm text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ __('أقل مبلغ للسحب :min ريال. المتاح الآن :amount ريال.', ['min' => $f($settings['min_payout']), 'amount' => $f($balances['available'])]) }}</p>
            @endif
            <details class="rounded-xl border border-slate-200 px-3 py-2 dark:border-slate-700" data-marketer-bank @if ($errors->has('iban') || $errors->has('holder')) open @endif>
                <summary class="cursor-pointer text-sm font-medium">{{ __('بيانات البنك') }} @if ($m->iban)<span class="font-mono text-xs text-slate-500" dir="ltr">{{ $m->maskedIban() }}</span>@endif</summary>
                <form method="POST" action="{{ route('marketer.bank') }}" class="mt-2 space-y-2">@csrf
                    <div><label class="label" for="mk-b-iban">{{ __('الآيبان') }}</label><input id="mk-b-iban" name="iban" class="input font-mono" dir="ltr" maxlength="34" placeholder="SA00 0000 0000 0000 0000 0000" required></div>
                    <div><label class="label" for="mk-b-holder">{{ __('اسم صاحب الحساب') }}</label><input id="mk-b-holder" name="holder" class="input" maxlength="120" value="{{ $m->holder ?? $m->name }}" required><p class="mt-1 text-xs text-slate-500">{{ __('نحوّل إلى حساب باسمك فقط.') }}</p></div>
                    <button class="btn btn-ghost w-full border border-slate-200 dark:border-slate-700">{{ __('حفظ بيانات البنك') }}</button>
                </form>
            </details>
            @if ($payouts->isNotEmpty())
                <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                    @foreach ($payouts as $p)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <span><bdi class="font-medium tabular-nums">{{ $f($p->amount) }}</bdi> <x-sar /> <span class="text-xs text-slate-500">· {{ $d($p->created_at) }}</span>@if ($p->reference)<span class="text-xs text-slate-500"> · {{ __('حوالة :ref', ['ref' => $p->reference]) }}</span>@endif</span>
                            <span class="badge {{ \App\Models\MarketerPayout::TONES[$p->status] ?? '' }}">{{ $p->statusLabel() }}</span>
                            @if ($p->reject_reason)<span class="w-full text-xs text-slate-500">{{ __('السبب: :r', ['r' => $p->reject_reason]) }}</span>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    {{-- روابط التجربة (TAS-3182): حساب تجربة جاهز لنشاط العميل، والاشتراك من داخله يُنسب إلى المسوّق --}}
    <section class="card space-y-3" id="previews" data-marketer-previews>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 flex-1">
                <h2 class="font-bold">{{ __('روابط التجربة') }}</h2>
                <p class="mt-1 text-sm leading-6 text-slate-500">{{ __('حساب تجريبي جاهز لنشاط عميلك، فيه أصناف وعملاء ومبيعات، ويدخله برابط دون كلمة مرور. لا تُرسل منه رسائل، وكل رمز تحقق فيه 111111، والدفع فيه تجريبي.') }}</p>
            </div>
            <button type="button" class="btn btn-primary shrink-0" onclick="openForm('dlg-mk-preview', {duration: 'week', attachments: ['store']})" data-new-preview>{{ __('رابط تجربة جديد') }}</button>
        </div>
        <p class="rounded-xl bg-slate-100 px-3 py-2 text-xs leading-5 text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ __('إن اشترك عميلك من زر «ابدأ اشتراكك» داخل التجربة يُنسب الاشتراك إليك. ولك حتى :n روابط صالحة معًا.', ['n' => \App\Models\PreviewLink::MARKETER_ACTIVE]) }}</p>
        @if ($previews->isEmpty())
            <p class="py-6 text-center text-sm text-slate-500">{{ __('لا توجد روابط تجربة بعد.') }}</p>
        @else
            <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                @foreach ($previews as $pv)
                    @php
                        [$stLabel, $stTone] = $pvStates[$pv->state()];
                        $kindName = __($kinds[$pv->kind] ?? $pv->kind);
                        $share = __('جرّب :brand على نشاطك قبل أن تشترك: حساب تجريبي جاهز لـ«:kind» يفتح من هذا الرابط مباشرة حتى :date.', ['brand' => \App\Support\Brand::name(), 'kind' => $kindName, 'date' => $d($pv->expires_at)])."\n".$pv->url();
                    @endphp
                    <li @class(['flex flex-wrap items-center gap-x-4 gap-y-2 py-3', 'rounded-xl bg-emerald-50 px-2 dark:bg-emerald-950/40' => session('preview_new') === $pv->id]) data-marketer-preview="{{ $pv->id }}">
                        <div class="min-w-0 flex-1">
                            <div class="font-medium">{{ $kindName }}@if ($pv->note) <span class="font-normal text-slate-500">· {{ $pv->note }}</span>@endif</div>
                            <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
                                <span class="badge {{ $stTone }}">{{ __($stLabel) }}</span>
                                @foreach ($pv->attachments as $a)<span class="badge">{{ __(\App\Models\PreviewLink::ATTACHMENTS[$a] ?? $a) }}</span>@endforeach
                                <span class="whitespace-nowrap">{!! __('حتى :date', ['date' => '<bdi>'.e($dt($pv->expires_at)).'</bdi>']) !!}</span>
                                <span class="whitespace-nowrap">· {{ __('مرات الدخول: :n', ['n' => $pv->visits]) }}</span>
                            </div>
                        </div>
                        @if ($pv->state() === 'active')
                            <div class="grid w-full grid-cols-2 gap-2 sm:flex sm:w-auto">
                                <button type="button" class="btn btn-ghost whitespace-nowrap border border-slate-200 dark:border-slate-700" onclick="navigator.clipboard?.writeText(@js($pv->url())).then(() => { this.textContent = @js(__('تم النسخ')); })">{{ __('نسخ الرابط') }}</button>
                                <a class="btn btn-primary whitespace-nowrap" target="_blank" rel="noopener" href="https://wa.me/?text={{ rawurlencode($share) }}">{{ __('مشاركة واتساب') }}</a>
                                <form method="POST" action="{{ route('marketer.previews.stop', $pv) }}" class="col-span-2" onsubmit="return confirm(@js(__('إيقاف هذا الرابط؟ لن يدخل به أحد بعد الآن.')))">@csrf<button class="btn btn-ghost w-full whitespace-nowrap text-rose-600">{{ __('إيقاف الرابط') }}</button></form>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- المشتركون --}}
    <section class="card overflow-x-auto" data-marketer-stores>
        <h2 class="mb-3 font-bold">{{ __('المتاجر عن طريقك') }} <span class="text-sm font-normal text-slate-500">({{ $stores->count() }})</span></h2>
        @if ($stores->isEmpty())
            <p class="py-6 text-center text-sm text-slate-500">{{ __('لا توجد متاجر بعد. شارك رابطك لتبدأ.') }}</p>
        @else
            <table class="table">
                <thead><tr><th>{{ __('المتجر') }}</th><th>{{ __('التسجيل') }}</th><th class="hidden sm:table-cell">{{ __('الباقة') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                <tbody>
                @foreach ($stores as $s)
                    @php
                        $sub = $s->subscription;
                        [$label, $tone] = match (true) {
                            $sub?->status === 'cancelled' => [__('ملغى'), 'badge-bad'],
                            isset($payingIds[$s->id]) && $sub?->status === 'active' => [__('مشترك'), 'badge-good'],
                            isset($payingIds[$s->id]) => [__(\App\Models\Subscription::STATUSES[$sub?->status] ?? 'مشترك'), 'badge'],
                            default => [__('تجربة'), 'badge-warn'],
                        };
                    @endphp
                    <tr><td class="font-medium">{{ \App\Http\Controllers\MarketerPortalController::short($s->name) }}</td><td class="whitespace-nowrap tabular-nums">{{ $d($s->marketer_at) }}</td>
                        <td class="hidden sm:table-cell">{{ $sub?->plan?->label() ?? '—' }}</td>
                        <td><span class="badge whitespace-nowrap {{ $tone }}">{{ $label }}</span></td></tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>

    {{-- العمولات --}}
    <section class="card overflow-x-auto" data-marketer-commissions>
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><h2 class="font-bold">{{ __('كشف العمولات') }}</h2>@if ($commissions->isNotEmpty())<a href="{{ route('marketer.statement') }}" class="btn btn-ghost border border-slate-200 dark:border-slate-700">{{ __('تنزيل الكشف CSV') }}</a>@endif</div>
        @if ($commissions->isEmpty())
            <p class="py-6 text-center text-sm text-slate-500">{{ __('تظهر هنا عمولة كل اشتراك مدفوع عن طريقك.') }}</p>
        @else
            <table class="table">
                <thead><tr><th>{{ __('المتجر') }}</th><th class="hidden sm:table-cell">{{ __('النوع') }}</th><th class="hidden text-end sm:table-cell">{{ __('الاشتراك') }}</th><th class="text-end">{{ __('العمولة') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                <tbody>
                @foreach ($commissions as $c)
                    <tr>
                        <td><span class="font-medium">{{ \App\Http\Controllers\MarketerPortalController::short($c->establishment?->name) }}</span><div class="whitespace-nowrap text-xs text-slate-500">{{ $d($c->created_at) }}<span class="sm:hidden"> · {{ __(\App\Models\MarketerCommission::KINDS[$c->kind] ?? $c->kind) }}</span></div></td>
                        <td class="hidden sm:table-cell">{{ __(\App\Models\MarketerCommission::KINDS[$c->kind] ?? $c->kind) }}</td>
                        <td class="hidden text-end tabular-nums sm:table-cell">{{ $c->kind === 'reversal' ? '—' : $f($c->paid) }}</td>
                        <td class="text-end font-semibold tabular-nums"><bdi dir="ltr">{{ $f($c->amount) }}</bdi></td>
                        <td><span class="badge whitespace-nowrap {{ \App\Models\MarketerCommission::TONES[$c->state()] ?? '' }}">{{ $c->stateLabel() }}</span>@if ($c->state() === 'pending')<div class="text-xs text-slate-500">{{ __('متاحة في :date', ['date' => $d($c->available_at)]) }}</div>@endif<div class="mt-0.5 max-w-56 text-xs text-slate-500">{{ $c->reason() }}</div></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>
    @endunless
</main>
@if ($m->approved())
    <x-form-dialog id="dlg-mk-preview" :label="__('رابط تجربة')" :submit="__('إنشاء الرابط')" :action="route('marketer.previews.store')">
        @include('partials.preview-kind', ['prefix' => 'mp'])
        <div>
            <label class="label" for="mp-duration">{{ __('المدة') }}</label>
            <select id="mp-duration" name="duration" class="input" required>
                @foreach (\App\Models\PreviewLink::MARKETER_DURATIONS as $k)<option value="{{ $k }}">{{ __(\App\Models\PreviewLink::DURATIONS[$k][0]) }}</option>@endforeach
            </select>
        </div>
        <div><label class="label" for="mp-note">{{ __('اسم العميل') }}</label><input id="mp-note" name="note" class="input" maxlength="120" placeholder="{{ __('يظهر لك فقط') }}"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('يُنشأ الحساب خلال ثوانٍ، ثم تنسخ رابطه أو ترسله واتساب.') }}</p>
    </x-form-dialog>
    @include('partials.open-form')
@endif
@include('partials.iban-hint')
</body>
</html>
