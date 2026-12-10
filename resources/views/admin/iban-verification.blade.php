@php
    $tz = config('app.display_timezone', 'Asia/Riyadh');
    $modes = ['off' => __('موقوف: مراجعة الشهادة يدويًا'), 'live' => __('حقيقي (المزوّد)'), 'mock' => __('تجربة: نجاح دائم')];
    $ivCheck = session('iv_check');
@endphp
<x-layouts.admin title="التحقق من الآيبان" subtitle="قبل إرسال حساب التسوية للمراجعة يُسأل البنك أن الآيبان يخص المنشأة برقمها الموحد (أو برقم هوية صاحب وثيقة العمل الحر)، ويعيد اسم صاحب الحساب.">
    <div class="grid gap-5 lg:grid-cols-3" data-iban-verify="{{ $state['mode'] }}">
        <div class="space-y-5 lg:col-span-2">
            @include('admin.partials.integration-settings', [
                'action' => route('admin.iban-verification.update'), 'prefix' => 'iv', 'config' => 'iban', 'modes' => $modes,
                'fields' => ['base_url' => [__('رابط المزوّد'), false, 'https://…'], 'endpoint' => [__('مسار التحقق'), false, '/api/validate'], 'app_id' => ['App ID', false, ''], 'app_key' => ['App Key', true, '']],
                'notes' => [
                    __('لكل منشأة :n محاولات تحقق في الساعة، لأن كل محاولة طلب مدفوع عند المزوّد.', ['n' => config('iban.attempts_per_hour')]),
                    __('الآيبان الذي يرفضه البنك لا يُرسل للمراجعة، وإذا لم تستجب الخدمة يُرسل الحساب «لم يُتحقق آليًا» وتُعيد التحقق منه في «حسابات التسوية».'),
                ],
            ])

            <form method="POST" action="{{ route('admin.iban-verification.test') }}" class="card space-y-4" data-iv-test>@csrf
                <h2 class="font-bold">{{ __('تحقق تجريبي') }}</h2>
                <div class="grid items-end gap-3 sm:grid-cols-[1fr_1fr_auto]">
                    <div class="min-w-0">
                        <label class="label" for="iv-t-iban">{{ __('الآيبان') }}</label>
                        <input id="iv-t-iban" name="iban" class="input font-mono" dir="ltr" required maxlength="40" value="{{ old('iban') }}" placeholder="SA00 0000 0000 0000 0000 0000">
                        @error('iban')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="iv-t-id">{{ __('الرقم الموحد أو الهوية أو وثيقة العمل الحر') }}</label>
                        <input id="iv-t-id" name="identity" class="input font-mono" dir="ltr" required maxlength="20" autocomplete="off" value="{{ old('identity') }}" placeholder="7000000000 / FL-…">
                        @error('identity')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <button class="btn btn-ghost border border-slate-300 dark:border-slate-700" @disabled(! $state['enabled'])>{{ __('تحقق') }}</button>
                </div>
                @if ($ivCheck)
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-slate-200 p-2.5 text-sm dark:border-slate-800" data-iv-result="{{ $ivCheck['status'] }}">
                        <span class="badge {{ \App\Models\StorePayoutAccount::VERIFY[$ivCheck['status']][2] }}">{{ __(\App\Models\StorePayoutAccount::VERIFY[$ivCheck['status']][1]) }}</span>
                        <bdi dir="ltr" class="font-mono text-xs">{{ \App\Support\Iban::format($ivCheck['iban']) }}</bdi>
                        @if ($ivCheck['name'])<span>{{ __('الاسم لدى البنك:') }} <bdi class="font-medium">{{ $ivCheck['name'] }}</bdi></span>@endif
                        @if ($ivCheck['bank'] || $ivCheck['bank_local'])<span class="text-xs text-slate-500">{{ $ivCheck['bank'] ?: __($ivCheck['bank_local']) }}</span>@endif
                        @if ($ivCheck['via'] ?? null)<span class="w-full text-xs text-slate-500" data-iv-via>{{ __('تحقق عبر:') }} {!! __('هوية صاحب الوثيقة :n (:store) المنتهية بـ :last', ['n' => '<bdi dir="ltr" class="font-mono">'.e($ivCheck['via']['n']).'</bdi>', 'store' => '<bdi>'.e($ivCheck['via']['store']).'</bdi>', 'last' => '<bdi dir="ltr" class="font-mono">'.e($ivCheck['via']['last']).'</bdi>']) !!}</span>@endif
                        @if ($ivCheck['note'])<span class="text-xs text-slate-500"><bdi dir="ltr">{{ $ivCheck['note'] }}</bdi></span>@endif
                    </div>
                @elseif (! $state['enabled'])
                    <p class="text-xs text-slate-500">{{ __('يعمل التحقق التجريبي بعد اختيار الوضع وحفظ المفاتيح.') }}</p>
                @endif
            </form>
        </div>

        <div class="space-y-5 lg:col-start-3 lg:row-start-1">
            <div class="card" data-iv-status>
                <h2 class="font-bold">{{ __('الحالة') }}</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('التحقق الآلي') }}</dt><dd><span class="badge {{ $state['enabled'] ? 'badge-good' : 'badge-warn' }}" data-iv-enabled="{{ $state['enabled'] ? 1 : 0 }}">{{ $state['enabled'] ? __('يعمل') : __('موقوف') }}</span>@if ($state['mode'] === 'mock') <span class="badge badge-warn">{{ __('تجربة') }}</span>@endif</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('حسابات أكّدها البنك') }}</dt><dd class="font-bold tabular-nums">{{ $stats['verified'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('رفضها البنك') }}</dt><dd class="font-bold tabular-nums">{{ $stats['mismatch'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('لم تستجب الخدمة') }}</dt><dd class="font-bold tabular-nums">{{ $stats['unavailable'] }}</dd></div>
                    @if ($stats['last'])<div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('آخر تحقق لحساب') }}</dt><dd><bdi dir="ltr">{{ \Illuminate\Support\Carbon::parse($stats['last'])->timezone($tz)->format('Y-m-d H:i') }}</bdi></dd></div>@endif
                    @include('admin.partials.integration-check', ['check' => $state['check']])
                </dl>
            </div>
            <div class="card space-y-2">
                <h2 class="font-bold">{{ __('حسابات التسوية') }}</h2>
                <p class="text-sm leading-6 text-slate-500">{{ __('نتيجة البنك تظهر على كل حساب، ويُعاد التحقق من الحساب الذي لم تستجب له الخدمة من هناك.') }}</p>
                <a href="{{ route('admin.store-payments.index', ['tab' => 'accounts']) }}" class="btn btn-ghost w-full border border-slate-300 dark:border-slate-700">{{ __('فتح حسابات التسوية') }}</a>
            </div>
        </div>
    </div>
</x-layouts.admin>
