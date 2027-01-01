@php
    use App\Models\Invoice;
    use App\Models\ZatcaEgsUnit;
    $egsTone = ['active' => 'good', 'compliance_ready' => 'warn', 'compliance_pending' => 'warn', 'suspended' => 'bad', 'expired' => 'bad', 'deactivated' => '', 'not_onboarded' => ''];
    $steps = ['تجهيز الوحدة', 'رمز OTP', 'فحوصات الامتثال', 'التفعيل'];
    $isOwner = auth()->user()->isOwner();
    $stepOf = fn ($egs) => match ($egs?->status) { null => 0, 'not_onboarded' => 1, 'compliance_pending' => 2, 'compliance_ready' => 3, default => 4 };
@endphp
<x-layouts.app :title="__('الفوترة الإلكترونية')" :subtitle="__('المرحلة الثانية من فاتورة: كل فرع وحدة توليد فواتير (EGS) مسجّلة في الهيئة، وكل فاتورة تُوقَّع وتُرسل تلقائيًا.')">
    <x-slot:actions>
        <form method="POST" action="{{ route('zatca.run') }}">@csrf<button class="btn btn-primary">{{ __('إرسال المعلّق الآن') }}</button></form>
    </x-slot:actions>

    <div class="mb-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @php $sum = fn (array $keys) => $counts->sum(fn ($c) => collect($keys)->sum(fn ($k) => $c[$k] ?? 0)); @endphp
        <x-stat :label="__('فروع مفعّلة')" :value="$branches->filter(fn ($b) => $b->zatcaEgs?->status === 'active')->count().' / '.$branches->count()" />
        <x-stat :label="__('مُبلَّغة أو معتمدة')" :value="$sum(['reported', 'reported_warnings', 'cleared', 'cleared_warnings'])" tone="good" />
        <x-stat :label="__('بانتظار الإرسال')" :value="$sum(['pending_report', 'pending_clearance'])" :tone="$sum(['pending_report', 'pending_clearance']) ? 'warn' : null" :hint="__('تُرسل تلقائيًا كل دقيقة')" />
        <x-stat :label="__('مرفوضة')" :value="$sum(['rejected'])" :tone="$sum(['rejected']) ? 'bad' : null" :hint="__('تحتاج مراجعة وإشعار دائن')" />
    </div>

    <div class="grid gap-4 xl:grid-cols-2">
        @foreach ($branches as $branch)
            @php $egs = $branch->zatcaEgs; $step = $stepOf($egs); $miss = $missing[$branch->id]; $c = $counts[$branch->id] ?? collect(); @endphp
            <section class="card space-y-4" id="branch-{{ $branch->id }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="text-lg font-bold">{{ $branch->code }} · {{ $branch->name }}</div>
                        <div class="mt-1 text-sm text-slate-500">
                            @if ($egs)
                                {{ __(ZatcaEgsUnit::ENVIRONMENTS[$egs->environment] ?? $egs->environment) }} · <span dir="ltr">{{ $egs->common_name }}</span>
                            @else
                                {{ __('غير مسجّل — الفواتير بـ QR المرحلة الأولى') }}
                            @endif
                        </div>
                    </div>
                    <span class="badge {{ Invoice::TONE_CLASSES[$egsTone[$egs?->status ?? 'not_onboarded']] }}">{{ __(ZatcaEgsUnit::STATUSES[$egs?->status ?? 'not_onboarded']) }}</span>
                </div>

                {{-- خطوات التسجيل --}}
                <ol class="grid grid-cols-4 gap-2 text-center text-xs">
                    @foreach ($steps as $i => $label)
                        <li @class(['rounded-full border px-2 py-1.5',
                            'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' => $i === $step,
                            'border-slate-300 text-slate-700 dark:border-slate-600 dark:text-slate-200' => $i < $step,
                            'border-dashed border-slate-200 text-slate-400 dark:border-slate-700' => $i > $step])>{{ $i < $step ? '✓ ' : ($i + 1).'. ' }}{{ __($label) }}</li>
                    @endforeach
                </ol>

                @if ($miss && $step < 4)
                    {{-- كل نقص سطر: الضغط يفتح نافذة المنشأة أو الفرع على الخانة نفسها، والحفظ يعود إلى هذه الصفحة --}}
                    <div class="rounded-xl border border-amber-300 bg-amber-50 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
                        <div class="px-3 pt-3 font-semibold">{{ __('أكمل بيانات البائع التي تطلبها الهيئة') }}</div>
                        <ul class="mt-2 divide-y divide-amber-200 border-t border-amber-200 dark:divide-amber-900 dark:border-amber-900">
                            @foreach ($miss as $m)
                                <li>
                                    @if ($isOwner)
                                        <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-start hover:bg-amber-100 dark:hover:bg-amber-900/40"
                                            onclick='zatcaFix({{ json_encode($m["target"] === "branch" ? ["dlg-branch", $branch->formValues(true), route("manage.update", ["branch", $branch->id])] : ["dlg-est", $est->formValues(), route("manage.establishment")], JSON_HEX_APOS) }}, {{ json_encode($m['field']) }})'>
                                            <span class="size-1.5 shrink-0 rounded-full bg-amber-500"></span>
                                            <span class="flex-1">{{ $m['label'] }}</span>
                                            <span class="text-xs text-amber-700 dark:text-amber-400">{{ $m['target'] === 'branch' ? __('بيانات الفرع') : __('بيانات المنشأة') }}</span>
                                            <svg class="size-4 shrink-0 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>
                                        </button>
                                    @else
                                        <div class="flex items-center gap-2 px-3 py-2"><span class="size-1.5 shrink-0 rounded-full bg-amber-500"></span><span class="flex-1">{{ $m['label'] }}</span><span class="text-xs">{{ $m['target'] === 'branch' ? __('بيانات الفرع') : __('بيانات المنشأة') }}</span></div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        @unless ($isOwner)<p class="border-t border-amber-200 px-3 py-2 text-xs dark:border-amber-900">{{ __('يكملها مالك المنشأة.') }}</p>@endunless
                    </div>
                @endif

                @if ($egs?->last_error && $egs->last_error['step'] !== 'compliance')
                    <div class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700 dark:border-rose-900 dark:bg-rose-950 dark:text-rose-300">
                        {{ __('آخر خطأ') }} ({{ $egs->last_error['step'] }}{{ isset($egs->last_error['status']) ? ' · HTTP '.$egs->last_error['status'] : '' }}): {{ __($egs->last_error['message'] ?? '') }}
                        @if ($egs->status === 'suspended')<div class="mt-1 text-xs" data-zatca-recheck>{{ __('يُعاد فحص الصلاحية تلقائيًا كل ساعة، وتعود الوحدة فعّالة عند أول فاتورة تقبلها الهيئة. ويمكنك الضغط على «إعادة الإرسال» لفاتورة معلّقة لتفحصها الآن.') }}</div>@endif
                    </div>
                @endif

                {{-- الإجراء الحالي --}}
                @if ($step <= 1)
                    <form data-once method="POST" action="{{ route('zatca.prepare', $branch) }}" class="flex flex-wrap items-end gap-2">
                        @csrf
                        @php $envs = ZatcaEgsUnit::environments(); @endphp
                        @if (count($envs) > 1)
                        <div class="min-w-44 flex-1"><label class="label">{{ __('البيئة') }}</label>
                            <select name="environment" class="input" required>@foreach ($envs as $k => $l)<option value="{{ $k }}" @selected(($egs?->environment ?? 'simulation') === $k)>{{ __($l) }}</option>@endforeach</select>
                        </div>
                        @else
                        <input type="hidden" name="environment" value="{{ array_key_first($envs) }}">
                        <p class="min-w-44 flex-1 text-sm text-slate-500">{{ __('التسجيل على بيئة الهيئة الفعلية (الإنتاج).') }}</p>
                        @endif
                        <button class="btn {{ $egs ? 'btn-ghost' : 'btn-primary' }}" @disabled($miss)>{{ $egs ? __('تغيير البيئة') : __('تجهيز الوحدة') }}</button>
                    </form>
                @endif
                @if ($step === 1)
                    <form data-once method="POST" action="{{ route('zatca.otp', $egs) }}" class="flex flex-wrap items-end gap-2">
                        @csrf
                        <div class="min-w-44 flex-1"><label class="label">{{ __('رمز OTP من بوابة فاتورة') }}</label><input name="otp" inputmode="numeric" maxlength="6" class="input tracking-[0.4em] tabular-nums" dir="ltr" placeholder="123456" required></div>
                        <button class="btn btn-primary">{{ __('إرسال الرمز') }}</button>
                    </form>
                    <p class="text-xs text-slate-500">{{ __('من بوابة فاتورة (fatoora.zatca.gov.sa) ← «إضافة وحدة» ← أصدر رمز OTP (صالح لمدة ساعة). يُولَّد المفتاح وطلب الشهادة هنا، ولا يُحفظ شيء قبل موافقة الهيئة.') }}</p>
                @elseif ($step === 2)
                    <div class="flex flex-wrap items-center gap-2">
                        <form data-once method="POST" action="{{ route('zatca.checks', $egs) }}">@csrf<button class="btn btn-primary">{{ __('تشغيل فحوصات الامتثال (6 عينات)') }}</button></form>
                        <span class="text-xs text-slate-500">{{ __('ضريبية ومبسطة × فاتورة ومدين ودائن، بسلسلة منفصلة لا تؤثر في عدّاد الفواتير.') }}</span>
                    </div>
                @elseif ($step === 3)
                    <form data-once method="POST" action="{{ route('zatca.activate', $egs) }}" class="flex flex-wrap items-center gap-2">@csrf<button class="btn btn-primary">{{ __('تفعيل الفرع (شهادة الإنتاج)') }}</button><span class="text-xs text-slate-500">{{ __('بعد التفعيل تُوقَّع كل فاتورة من صناديق الفرع وتُرسل.') }}</span></form>
                @elseif ($step === 4)
                    <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                        <div><dt class="text-xs text-slate-500">{{ __('تاريخ التفعيل') }}</dt><dd class="font-medium">{{ $egs->activated_at?->timezone(config('app.display_timezone'))->format('Y-m-d') ?? '—' }}</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('انتهاء الشهادة') }}</dt><dd @class(['font-medium', 'text-rose-600' => $egs->certificate_expires_at?->lt(now()->addDays(30))])>{{ $egs->certificate_expires_at?->format('Y-m-d') ?? '—' }}</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('عدّاد الفواتير (ICV)') }}</dt><dd class="font-medium tabular-nums">{{ number_format($egs->invoice_counter) }}</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('آخر بصمة') }}</dt><dd class="truncate font-mono text-xs" dir="ltr" title="{{ $egs->previous_hash }}">{{ $egs->previous_hash ? substr($egs->previous_hash, 0, 16).'…' : '—' }}</dd></div>
                    </dl>
                @endif

                @if ($egs && (($checks['egs'] ?? null) === $egs->id || ($egs->last_error['step'] ?? null) === 'compliance'))
                    @php $results = ($checks['egs'] ?? null) === $egs->id ? $checks['results'] : $egs->last_error['results']; $names = ['sale' => 'فاتورة', 'debit_note' => 'إشعار مدين', 'credit_note' => 'إشعار دائن']; @endphp
                    <table class="table text-sm">
                        <thead><tr><th>{{ __('العينة') }}</th><th>{{ __('النتيجة') }}</th><th>{{ __('رسالة الهيئة') }}</th></tr></thead>
                        <tbody>
                        @foreach ($results as $r)
                            <tr><td class="whitespace-nowrap">{{ $r['type'] === 'standard' ? __('ضريبية') : __('مبسطة') }} · {{ __($names[$r['kind']]) }}</td>
                                <td><span class="badge {{ Invoice::TONE_CLASSES[$r['ok'] ? 'good' : 'bad'] }}">{{ $r['ok'] ? __('ناجحة') : __('فشلت') }}{{ $r['status'] ? ' · '.$r['status'] : '' }}</span></td>
                                <td class="text-xs text-slate-500" dir="auto">{{ $r['ok'] ? '' : $r['message'] }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif

                {{-- فواتير الفرع حسب الحالة --}}
                @if ($c->isNotEmpty())
                    <div class="flex flex-wrap gap-2 border-t border-slate-100 pt-3 dark:border-slate-800">
                        @foreach (Invoice::ZATCA_STATUSES as $k => [$label, $tone])
                            @if ($c[$k] ?? 0)
                                <a href="{{ route('invoices.index', ['branch_id' => $branch->id, 'zatca_status' => $k]) }}" class="badge {{ Invoice::TONE_CLASSES[$tone] }} hover:opacity-80">{{ __($label) }} <b class="ms-1 tabular-nums">{{ number_format($c[$k]) }}</b></a>
                            @endif
                        @endforeach
                    </div>
                @endif

                @if ($egs && $step > 0)
                    <div class="flex flex-wrap gap-2 text-sm">
                        @if ($egs->status === 'active')
                            <form method="POST" action="{{ route('zatca.state', [$egs, 'deactivate']) }}" onsubmit="return confirm('{{ __('تعطيل الفوترة الإلكترونية لهذا الفرع؟ ستعود الفواتير الجديدة إلى المرحلة الأولى.') }}')">@csrf<button class="btn btn-ghost">{{ __('تعطيل') }}</button></form>
                        @elseif ($egs->status === 'deactivated')
                            <form method="POST" action="{{ route('zatca.state', [$egs, 'reactivate']) }}">@csrf<button class="btn btn-primary">{{ __('إعادة التفعيل') }}</button></form>
                        @endif
                        @if ($egs->status !== 'active')
                            <form method="POST" action="{{ route('zatca.state', [$egs, 'reset']) }}" onsubmit="return confirm('{{ __('إعادة التسجيل من البداية؟ ستُحذف الشهادات وتبقى سلسلة الفواتير.') }}')">@csrf<button class="btn btn-ghost">{{ __('إعادة التسجيل من البداية') }}</button></form>
                        @endif
                    </div>
                @endif
            </section>
        @endforeach
    </div>

    <section class="card mt-6 overflow-x-auto">
        <div class="mb-3 flex items-center justify-between"><h2 class="font-bold">{{ __('فواتير تحتاج متابعة') }}</h2><span class="text-xs text-slate-500">{{ __('المرفوضة أولًا ثم المعلّقة') }}</span></div>
        <table class="table">
            <thead><tr><th>{{ __('الفاتورة') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('النوع') }}</th><th>{{ __('الحالة') }}</th><th class="text-center">{{ __('المحاولات') }}</th><th>{{ __('رد الهيئة') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($attention as $inv)
                @php
                    [$zl, $zc] = $inv->zatcaBadge();
                    $why = \App\Zatca\Reporter::explain($inv->zatca_response ?? []);
                    $next = in_array($inv->zatca_status, \App\Zatca\Reporter::PENDING, true) ? $inv->zatca_next_attempt_at?->timezone(config('app.display_timezone')) : null;
                @endphp
                <tr>
                    <td><a href="{{ route('invoices.show', $inv) }}" class="font-medium hover:underline">{{ $inv->number }}</a><div class="text-xs text-slate-500">{{ $inv->issued_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</div></td>
                    <td>{{ $inv->branch?->code }}</td>
                    <td class="text-sm">{{ $inv->type === 'standard' ? __('ضريبية (اعتماد)') : __('مبسطة (إبلاغ)') }}</td>
                    <td><span class="badge {{ $zc }}">{{ __($zl) }}</span></td>
                    <td class="text-center tabular-nums">{{ $inv->zatca_attempts }}</td>
                    <td class="min-w-56 max-w-md text-xs text-slate-500" dir="auto" data-zatca-why>
                        {{ $why ?? '—' }}
                        @if ($next)<div class="mt-0.5 tabular-nums" data-zatca-next>{{ __('المحاولة التالية :time', ['time' => "\u{2066}".($next->isToday() ? $next->format('H:i') : $next->format('Y-m-d H:i'))."\u{2069}"]) }}</div>@endif
                    </td>
                    <td class="whitespace-nowrap text-sm">
                        <form method="POST" action="{{ route('invoices.zatca-resubmit', $inv) }}" class="inline">@csrf<button class="me-3 text-slate-600 hover:underline dark:text-slate-300">{{ __('إعادة الإرسال') }}</button></form>
                        <a href="{{ route('invoices.zatca-xml', $inv) }}" class="text-slate-600 hover:underline dark:text-slate-300">XML</a>
                    </td>
                </tr>
            @empty
                <x-empty-row cols="7">{{ __('لا توجد فواتير معلّقة أو مرفوضة.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
    </section>

    @if ($isOwner)
        @include('partials.est-dialog')
        @include('partials.branch-dialog')
        <script>
            // يفتح نافذة الإكمال على تبويب الخانة الناقصة ويضع المؤشر فيها
            function zatcaFix([id, values, url], field) {
                openForm(id, values, url);
                const dlg = document.getElementById(id), el = dlg.querySelector(`[name="${field}"]`);
                if (el) { dlg.showTabOf?.(el); setTimeout(() => el.focus(), 50); }
            }
        </script>
    @endif
</x-layouts.app>
