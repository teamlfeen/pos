{{-- «ادعُ تاجرًا» (TAS-3951): رابط الإحالة ورمز QR والمشاركة، واختيار المكافأة، وسجل الإحالات --}}
<x-layouts.app :title="__('ادعُ تاجرًا')" :subtitle="__('شارك رابطك مع أصحاب المتاجر، وعن كل متجر يسجّل منه ويدفع اشتراكه تحصل على مكافأة تختارها.')">
    @php
        $tz = config('app.display_timezone');
        $money = fn ($v) => number_format((float) $v, 2);
        // المكافآت: الشهور المضافة والمبلغ المصروف، وما كان صفرًا لا يُذكر
        $earned = collect([$stats['months'] ? \App\Platform\StoreReferrals::months($stats['months']) : null, $stats['cash'] > 0 ? __(':amount ريال', ['amount' => $money($stats['cash'])]) : null])->filter()->implode(' · ') ?: '0';
        $share = __('أستخدم نظام لفين لإدارة متجري. سجّل متجرك من رابطي:').' '.$url;
    @endphp

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4" data-referral-stats>
        <x-stat :label="__('سجّلوا من رابطك')" :value="$stats['signed']" icon="users" />
        <x-stat :label="__('دفعوا اشتراكهم')" :value="$stats['paid']" tone="good" />
        <x-stat :label="__('في مدة الضمان أو مستحقة')" :value="$stats['pending']" />
        <x-stat :label="__('مكافآتك حتى الآن')" :value="$earned" />
    </div>

    <div class="mt-5 grid gap-5 lg:grid-cols-3">
        <section class="card lg:col-span-2" data-referral-link>
            <h2 class="text-base font-bold">{{ __('رابطك') }}</h2>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <input class="input min-w-0 basis-full font-mono sm:basis-0 sm:flex-1" dir="ltr" value="{{ $url }}" readonly aria-label="{{ __('رابطك') }}" onfocus="this.select()">
                <button type="button" class="btn btn-primary" data-copy-link="{{ $url }}">{{ __('نسخ') }}</button>
                <a class="btn btn-ghost" href="https://wa.me/?text={{ rawurlencode($share) }}" target="_blank" rel="noopener">{{ __('مشاركة في واتساب') }}</a>
            </div>
            <p class="mt-3 text-sm text-slate-500">{{ __('رمزك :code. من يفتح الرابط ثم يسجّل خلال 60 يومًا يُنسب إليك.', ['code' => $est->referral_code]) }}</p>
            <ol class="mt-4 grid gap-2 text-sm sm:grid-cols-3">
                <li class="rounded-xl border border-slate-200 p-3 dark:border-slate-800"><span class="font-bold">1.</span> {{ __('يسجّل التاجر من رابطك.') }}</li>
                <li class="rounded-xl border border-slate-200 p-3 dark:border-slate-800"><span class="font-bold">2.</span> {{ __('يدفع أول اشتراك له.') }}</li>
                <li class="rounded-xl border border-slate-200 p-3 dark:border-slate-800"><span class="font-bold">3.</span> {{ __('بعد :days (مدة ضمان الاسترداد) تُضاف مكافأتك.', ['days' => \App\Support\SalesPolicy::days($guarantee)]) }}</li>
            </ol>
        </section>
        <section class="card flex flex-col items-center justify-center gap-2 text-center" data-referral-qr>
            <div class="rounded-xl bg-white p-2 [&_svg]:size-40">{!! $qr !!}</div>
            <p class="text-sm text-slate-500">{{ __('اعرض الرمز ليصوّره التاجر بجواله.') }}</p>
        </section>
    </div>

    <section class="card mt-5" data-referral-reward>
        <h2 class="text-base font-bold">{{ __('مكافأتك عن كل إحالة') }}</h2>
        <form method="POST" action="{{ route('referrals.reward') }}" class="mt-3 grid gap-3 sm:grid-cols-2">
            @csrf @method('PUT')
            @foreach (\App\Models\StoreReferral::REWARDS as $k => $label)
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white">
                    <input type="radio" name="reward" value="{{ $k }}" class="mt-1" required @checked($est->referral_reward === $k) onchange="this.form.requestSubmit()">
                    <span>
                        <span class="block font-semibold">{{ $k === 'cash' ? __(':amount ريال نقدًا', ['amount' => $money($cash)]) : __('شهر مجاني') }}</span>
                        <span class="text-sm text-slate-500">{{ $k === 'cash' ? __('تحوّلها المنصة إلى حسابك البنكي المعتمد.') : __('يُضاف شهر إلى اشتراكك تلقائيًا عن كل إحالة.') }}</span>
                    </span>
                </label>
            @endforeach
            <noscript><button class="btn btn-primary">{{ __('حفظ') }}</button></noscript>
        </form>
        @if ($est->referral_reward === 'cash' && ! $bank)
            <p class="mt-3 text-sm" data-referral-bank>{{ __('أضف حسابك البنكي واعتمده لتصلك المكافآت النقدية.') }} <a class="font-semibold underline" href="{{ route('structure') }}#payout-account">{{ __('حساب التسوية') }}</a></p>
        @endif
        <p class="mt-2 text-xs text-slate-500">{{ __('الاختيار يسري على الإحالات التي تدفع بعده.') }}</p>
    </section>

    <section class="card mt-5 overflow-x-auto p-0" data-referral-rows>
        <table class="table">
            <thead><tr><th>{{ __('المتجر') }}</th><th>{{ __('سجّل في') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('المكافأة') }}</th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                @php $state = $r->state(); @endphp
                <tr>
                    <td class="font-semibold">{{ \App\Platform\StoreReferrals::brand($r->referred) ?? $r->referred?->name }}</td>
                    <td class="whitespace-nowrap tabular-nums">{{ $r->created_at?->timezone($tz)->format('d/m/Y') }}</td>
                    <td>
                        <span class="badge">{{ __(\App\Models\StoreReferral::STATES[$state]) }}</span>
                        @if ($state === 'pending')<span class="ms-1 text-xs text-slate-500">{{ __('حتى :date', ['date' => $r->available_at->timezone($tz)->format('d/m/Y')]) }}</span>@endif
                        @if ($state === 'granted' && $r->granted_until)<span class="ms-1 text-xs text-slate-500">{{ __('اشتراكك حتى :date', ['date' => $r->granted_until->timezone($tz)->format('d/m/Y')]) }}</span>@endif
                    </td>
                    <td>{{ match ($r->reward) { 'cash' => __(':amount ريال', ['amount' => $money($r->amount)]), 'month' => __('شهر مجاني'), default => '—' } }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="py-8 text-center text-slate-500">{{ __('لم يسجّل أحد من رابطك بعد. شاركه مع من تعرف من أصحاب المتاجر.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
    {{ $rows->links() }}
</x-layouts.app>
