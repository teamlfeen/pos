{{-- رصيد الخدمات (TAS-3762): رصيد منفصل عن مستحقات المبيعات، يُدفع منه الاشتراك والإضافات والرسائل والخدمات وبوالص الشحن عبر لفين --}}
<x-layouts.app :title="__('رصيد الخدمات')" :subtitle="__('رصيد تدفع منه الاشتراك والإضافات والرسائل وبوالص الشحن، وهو منفصل عن مستحقات مبيعاتك في محفظة المدفوعات.')">
    @php
        $tz = config('app.display_timezone');
        $balance = (float) $wallet->balance;
        $low = $balance < (float) $wallet->low_alert;
        $short = $wallet->renew_source === 'wallet' && $upcoming > 0 && $balance + ($wallet->use_store_wallet ? $storeAvailable : 0) + 0.004 < $upcoming;
        $canPay = $isOwner && $methods;
        $money = fn ($v) => number_format((float) $v, 2);
    @endphp

    @if ($low || $short)
        <div class="card mb-4 flex flex-wrap items-center justify-between gap-3 border-slate-900 dark:border-white" data-low-balance>
            <div>
                <p class="font-bold">{{ $short ? __('الرصيد لا يكفي للتجديد القادم') : __('رصيد الخدمات منخفض') }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ $short ? __('تجديدك القادم :amount ريال. اشحن الرصيد حتى لا يتوقف اشتراكك.', ['amount' => $money($upcoming)]) : __('الرصيد أقل من حد التنبيه :alert ريال.', ['alert' => $money($wallet->low_alert)]) }}</p>
            </div>
            @if ($canPay)<button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-topup').showModal()">{{ __('اشحن الرصيد') }}</button>@endif
        </div>
    @endif

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat :label="__('الرصيد')" :value="$money($balance)" :money="true" :tone="$low ? 'bad' : null" data-balance="{{ $balance }}" />
        <x-stat :label="__('المتاح في محفظة المدفوعات')" :value="$money($storeAvailable)" :money="true" :hint="$wallet->use_store_wallet ? __('يكمل النقص تلقائيًا') : __('لا يُستخدم تلقائيًا')" data-store-available="{{ $storeAvailable }}" />
        {{-- لا تجديد تلقائي قريب (اشتراك بلا نهاية أو تجديده متوقف): لا يُعرض 0.00 كأنه مبلغ مستحق --}}
        <x-stat :label="__('التجديد القادم')" :value="$upcoming > 0 ? $money($upcoming) : '—'" :money="$upcoming > 0" :hint="$upcoming > 0 ? __('خلال :n أيام', ['n' => \App\Platform\Reminders::DAYS_BEFORE]) : __('لا تجديد تلقائي خلال :n أيام', ['n' => \App\Platform\Reminders::DAYS_BEFORE])" :tone="$short ? 'warn' : null" data-upcoming="{{ $upcoming }}" />
        <x-stat :label="__('المخصوم هذا الشهر')" :value="$money($spentMonth)" :money="true" />
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-2">
        @if ($canPay)
            <button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-topup').showModal()" data-topup>{{ __('شحن الرصيد') }}</button>
        @elseif ($isOwner)
            <span class="text-sm text-slate-500" data-topup-off>{{ __('للشحن تواصل مع الدعم') }}@if (config('platform.support_phone')): <bdi dir="ltr">{{ config('platform.support_phone') }}</bdi>@endif</span>
        @endif
        @if ($isOwner)
            <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" onclick="document.getElementById('dlg-transfer').showModal()" data-transfer @disabled($storeAvailable <= 0)>{{ __('تحويل من محفظة المدفوعات') }}</button>
            <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" onclick="document.getElementById('dlg-wallet-settings').showModal()" data-settings>{{ __('الإعدادات') }}</button>
        @else
            <span class="text-sm text-slate-500">{{ __('يشحن الرصيد مالك المنشأة.') }}</span>
        @endif
        <a href="{{ route('subscription.show') }}" class="btn btn-ghost">{{ __('الباقة والفوترة') }}</a>
    </div>

    <div class="mt-6 grid gap-4 lg:grid-cols-3">
        {{-- طريقة التجديد التلقائي وترتيب مصادر الخصم --}}
        <div class="card" data-renew-source="{{ $wallet->renew_source }}">
            <h2 class="font-bold">{{ __('طريقة التجديد التلقائي') }}</h2>
            <ol class="mt-3 space-y-2 text-sm">
                @php
                    $steps = [['wallet', __('رصيد الخدمات'), $money($balance)]];
                    if ($wallet->use_store_wallet) {
                        $steps[] = ['store', __('محفظة المدفوعات الإلكترونية'), $money($storeAvailable)];
                    }
                    $cardStep = ['card', __('البطاقة المحفوظة'), $card ? $card->brand.' •••• '.$card->last4 : __('لا توجد بطاقة')];
                    $wallet->renew_source === 'card' ? array_unshift($steps, $cardStep) : $steps[] = $cardStep;
                @endphp
                @foreach ($steps as $i => [$key, $label, $detail])
                    <li class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 px-3 py-2.5 dark:border-slate-800" data-step="{{ $key }}">
                        <span class="flex items-center gap-2">
                            <span class="grid size-6 place-items-center rounded-full bg-slate-900 text-xs font-bold text-white dark:bg-white dark:text-slate-900">{{ $i + 1 }}</span>
                            <span class="font-semibold">{{ $label }}</span>
                            @if ($i === 0)<span class="badge">{{ __('طريقة أساسية') }}</span>@endif
                        </span>
                        <span class="whitespace-nowrap text-xs text-slate-500"><bdi>{{ $detail }}</bdi>@if ($key !== 'card') <x-sar />@endif</span>
                    </li>
                @endforeach
            </ol>
            <p class="mt-3 text-xs text-slate-500">{{ __('يُخصم التجديد والإضافات والبوالص بهذا الترتيب، فإن لم يكفِ مصدر انتقل إلى التالي.') }}</p>
            @if ($wallet->auto_topup)
                <p class="mt-3 text-sm" data-auto-topup>{{ __('الشحن التلقائي: :amount ريال حين يقل الرصيد عن :below ريال.', ['amount' => $money($wallet->auto_topup_amount), 'below' => $money($wallet->auto_topup_below)]) }}</p>
                @if ($wallet->auto_topup_error)<p class="mt-1 text-xs text-rose-600">{{ __('تعذّر آخر شحن تلقائي: :e', ['e' => $wallet->auto_topup_error]) }}</p>@endif
            @endif
        </div>

        {{-- سجل الحركات --}}
        <div class="card overflow-x-auto !p-0 lg:col-span-2">
            <div class="flex flex-wrap items-center justify-between gap-2 px-5 pt-5">
                <h2 class="font-bold">{{ __('سجل الحركات') }}</h2>
                <form method="GET" class="flex items-center gap-2">
                    <select name="type" class="input !w-auto" onchange="this.form.submit()" aria-label="{{ __('النوع') }}">
                        <option value="">{{ __('كل الأنواع') }}</option>
                        @foreach (\App\Models\ServiceWalletEntry::TYPES as $k => $label)
                            <option value="{{ $k }}" @selected($type === $k)>{{ __($label) }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
            @if ($entries->isEmpty())
                <p class="px-5 py-8 text-center text-sm text-slate-500">{{ $type ? __('لا حركات من هذا النوع.') : __('لا حركات بعد. اشحن الرصيد أو حوّل إليه من محفظة المدفوعات.') }}</p>
            @else
                <table class="table mt-3" data-entries>
                    <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('النوع') }}</th><th>{{ __('التفاصيل') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('الرصيد بعدها') }}</th></tr></thead>
                    <tbody>
                    @foreach ($entries as $e)
                        <tr data-entry="{{ $e->type }}">
                            <td class="whitespace-nowrap tabular-nums">{{ $e->created_at?->timezone($tz)->format('d/m/Y H:i') }}</td>
                            <td><span @class(['badge whitespace-nowrap', 'badge-good' => (float) $e->amount > 0])>{{ $e->label() }}</span></td>
                            <td class="min-w-40 whitespace-normal">
                                @php $src = $e->source && $e->source !== 'platform' ? __(\App\Models\ServiceWalletEntry::SOURCES[$e->source] ?? $e->source) : null; @endphp
                                {{ $e->note ?: ($src ?? '—') }}@if ($e->note && $src) <span class="text-xs text-slate-500">· {{ $src }}</span>@endif
                                @if ($e->online_payment_id) · <a class="underline" href="{{ route('subscription.invoice', $e->online_payment_id) }}" target="_blank" rel="noopener">{{ __('الفاتورة') }}</a>@endif
                            </td>
                            <td class="whitespace-nowrap tabular-nums font-semibold" dir="ltr">{{ (float) $e->amount > 0 ? '+' : '' }}{{ $money($e->amount) }}</td>
                            <td class="whitespace-nowrap tabular-nums" dir="ltr">{{ $money($e->balance_after) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <div class="px-5 pb-4">{{ $entries->links() }}</div>
            @endif
        </div>
    </div>

    @if ($canPay)
        <dialog id="dlg-topup" class="m-auto w-full max-w-md rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
            <form method="POST" action="{{ route('subscription.pay') }}" class="max-h-[90vh] overflow-y-auto p-6">
                @csrf
                <input type="hidden" name="purpose" value="wallet"><input type="hidden" name="cycle" value="once">
                <div class="flex items-start justify-between gap-3">
                    <h3 class="text-lg font-bold">{{ __('شحن رصيد الخدمات') }}</h3>
                    <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
                </div>
                <div class="mt-4 grid grid-cols-4 gap-2" data-amounts>
                    @foreach ([100, 250, 500, 1000] as $v)
                        <button type="button" class="btn btn-ghost border border-slate-300 !px-2 dark:border-slate-700" onclick="this.form.wallet_amount.value = {{ $v }}"><bdi>{{ $v }}</bdi></button>
                    @endforeach
                </div>
                <label class="mt-3 block text-sm">
                    <span class="font-semibold">{{ __('مبلغ الشحن') }}</span>
                    <span class="mt-1 flex items-center gap-2">
                        <input type="number" name="wallet_amount" inputmode="decimal" step="1" min="{{ \App\Http\Controllers\BillingController::TOPUP_MIN }}" max="{{ \App\Http\Controllers\BillingController::TOPUP_MAX }}"
                            class="input" dir="ltr" required value="{{ old('wallet_amount', max(100, (int) ceil($upcoming - $balance))) }}"><x-sar />
                    </span>
                </label>
                @error('wallet_amount')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                <p class="mt-2 text-xs text-slate-500">{{ __('يُضاف فور تأكيد الدفع ولا ينتهي، وتصلك فاتورته. وللشحن بتحويل بنكي تواصل مع الدعم.') }}</p>
                @include('billing.partials.methods', ['noSaveCard' => true, 'noWallet' => true])
                <button class="btn btn-primary mt-5 w-full" data-pay-now>{{ __('ادفع الآن') }}</button>
            </form>
        </dialog>
        <script>if (location.hash === '#topup' || @js($errors->hasAny(['method', 'wallet_amount']))) document.getElementById('dlg-topup').showModal();</script>
    @endif

    @if ($isOwner)
        <x-form-dialog id="dlg-transfer" :label="__('تحويل')" :title="__('تحويل من محفظة المدفوعات')" :action="route('service-wallet.transfer')" :submit="__('تحويل')"
            :hint="__('يُخصم من المتاح للتسوية في محفظة المدفوعات ويُضاف إلى رصيد الخدمات فورًا.')">
            <label class="block text-sm">
                <span class="font-semibold">{{ __('المبلغ') }}</span>
                <span class="mt-1 flex items-center gap-2"><input type="number" name="amount" step="0.01" min="1" max="{{ $storeAvailable }}" class="input" dir="ltr" required value="{{ old('amount') }}"><x-sar /></span>
                <span class="mt-1 block text-xs text-slate-500">{{ __('المتاح الآن :amount ريال.', ['amount' => $money($storeAvailable)]) }}</span>
            </label>
            @error('amount')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
        </x-form-dialog>

        <x-form-dialog id="dlg-wallet-settings" :label="__('الإعدادات')" :title="__('إعدادات رصيد الخدمات')" :action="route('service-wallet.settings')" wide>
            <p class="fd-sec">{{ __('طريقة التجديد التلقائي') }}</p>
            <div class="col-span-full grid gap-2 sm:grid-cols-2" data-renew-options>
                @foreach (\App\Models\ServiceWallet::RENEW_SOURCES as $k => $label)
                    <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 px-3 py-2.5 text-sm has-[:checked]:border-slate-900 has-[:disabled]:opacity-60 dark:border-slate-800 dark:has-[:checked]:border-white">
                        <input type="radio" name="renew_source" value="{{ $k }}" class="mt-1" required @checked(old('renew_source', $wallet->renew_source) === $k) @disabled($k === 'card' && ! $card)>
                        <span><span class="font-semibold">{{ __($label) }}</span><span class="block text-xs text-slate-500">{{ $k === 'card' ? ($card ? $card->brand.' •••• '.$card->last4 : __('لا توجد بطاقة محفوظة')) : __('وإن لم يكفِ فمن البطاقة') }}</span></span>
                    </label>
                @endforeach
            </div>
            @error('renew_source')<p class="col-span-full text-xs text-rose-600">{{ $message }}</p>@enderror
            <label class="col-span-full flex items-start gap-2 text-sm">
                <input type="hidden" name="use_store_wallet" value="0">
                <input type="checkbox" name="use_store_wallet" value="1" class="mt-1" @checked(old('use_store_wallet', $wallet->use_store_wallet))>
                <span>{{ __('أكمل النقص من محفظة المدفوعات') }}<span class="block text-xs text-slate-500">{{ __('قبل البطاقة، من المتاح للتسوية') }}</span></span>
            </label>
            <p class="fd-sec">{{ __('التنبيه والشحن التلقائي') }}</p>
            <label class="block text-sm">{{ __('حد التنبيه') }}
                <span class="mt-1 flex items-center gap-2"><input type="number" name="low_alert" step="1" min="0" class="input" dir="ltr" required value="{{ old('low_alert', (float) $wallet->low_alert) }}"><x-sar /></span>
            </label>
            <label class="flex items-start gap-2 self-end text-sm">
                <input type="hidden" name="auto_topup" value="0">
                <input type="checkbox" name="auto_topup" value="1" class="mt-1" @checked(old('auto_topup', $wallet->auto_topup)) @disabled(! $card)>
                <span>{{ __('شحن تلقائي من البطاقة') }}@unless ($card)<span class="block text-xs text-slate-500">{{ __('يحتاج بطاقة محفوظة') }}</span>@endunless</span>
            </label>
            @error('auto_topup')<p class="col-span-full text-xs text-rose-600">{{ $message }}</p>@enderror
            <label class="block text-sm">{{ __('حين يقل الرصيد عن') }}
                <span class="mt-1 flex items-center gap-2"><input type="number" name="auto_topup_below" step="1" min="0" class="input" dir="ltr" value="{{ old('auto_topup_below', $wallet->auto_topup_below !== null ? (float) $wallet->auto_topup_below : 50) }}"><x-sar /></span>
            </label>
            <label class="block text-sm">{{ __('مبلغ الشحن التلقائي') }}
                <span class="mt-1 flex items-center gap-2"><input type="number" name="auto_topup_amount" step="1" min="{{ \App\Http\Controllers\BillingController::TOPUP_MIN }}" class="input" dir="ltr" value="{{ old('auto_topup_amount', $wallet->auto_topup_amount !== null ? (float) $wallet->auto_topup_amount : 200) }}"><x-sar /></span>
            </label>
            @error('auto_topup_amount')<p class="col-span-full text-xs text-rose-600">{{ $message }}</p>@enderror
        </x-form-dialog>
        @if ($errors->has('amount'))<script>document.getElementById('dlg-transfer').showModal();</script>@endif
        @if ($errors->hasAny(['renew_source', 'auto_topup', 'auto_topup_amount', 'auto_topup_below', 'low_alert']))<script>document.getElementById('dlg-wallet-settings').showModal();</script>@endif
    @endif
</x-layouts.app>
