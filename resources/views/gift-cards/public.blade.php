@php
    use App\Models\GiftCard;
    $f = fn ($v) => number_format((float) $v, 2);
    $usable = $card->usable();
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    @include('partials.tab-icon', ['est' => $est])
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('رصيد :type', ['type' => __(GiftCard::TYPES[$card->type])]) }} — {{ $est->displayBrand() }}</title>
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-100 p-4 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100">
    <div class="mx-auto max-w-sm space-y-4 py-6">
        <div class="text-center text-sm font-semibold">{{ $est->displayBrand() }}</div>
        {{-- ألوان بطاقات المحفظة التي اختارها المتجر (BUG-3859)، كما تظهر في Apple Wallet وGoogle Wallet --}}
        @php($col = \App\Wallet\CardDesign::colors($est))
        <div class="relative aspect-[1.586] overflow-hidden rounded-2xl p-5 shadow-xl ring-1 ring-black/10 dark:ring-white/15" style="background: {{ $col['bg'] }}; color: {{ $col['fg'] }}" data-card-face>
            {{ \App\Support\GiftCardArt::face($design, \App\Support\Locales::dir() === 'rtl' ? 'left' : 'right', 'pointer-events-none absolute inset-0 h-full w-full') }}
            <div class="relative flex items-start justify-between">
                <div class="text-lg font-bold">{{ __(GiftCard::TYPES[$card->type]) }}</div>
                <span class="rounded-full border border-current px-2 py-0.5 text-xs opacity-80">{{ __(GiftCard::STATUSES[$card->isExpired() && $card->status === 'active' ? 'expired' : $card->status]) }}</span>
            </div>
            <div class="absolute inset-x-5 bottom-5">
                <div class="text-xs opacity-60">{{ __('الرصيد المتاح') }}</div>
                <div class="text-4xl font-bold tabular-nums"><bdi dir="ltr">{{ $f($usable ? $card->balance : 0) }} <span class="text-sm font-normal opacity-60">SAR</span></bdi></div>
                <div class="mt-2 flex justify-between text-sm"><span class="font-mono tracking-widest" dir="ltr">{{ $card->maskedCode() }}</span><span class="text-xs opacity-60">@if ($card->expires_on){{ __('صالحة حتى') }} <bdi dir="ltr">{{ $card->expires_on->format('Y-m-d') }}</bdi>@else {{ __('بدون انتهاء') }} @endif</span></div>
            </div>
        </div>
        @if ($usable)@include('wallet.buttons', ['pass' => \App\Models\WalletPass::for($card)])@endif
        @if ($card->message)<div class="card text-center italic">«{{ $card->message }}»@if ($card->recipient_name)<div class="mt-1 text-xs not-italic text-slate-500">{{ __('إلى :name', ['name' => $card->recipient_name]) }}</div>@endif</div>@endif
        <div class="card">
            <div class="mb-2 text-sm font-bold">{{ __('آخر الحركات') }}</div>
            @foreach ($uses as $t)
                <div class="flex justify-between border-b border-slate-100 py-2 text-sm last:border-0 dark:border-slate-800">
                    <span>{{ __(GiftCard::TX_TYPES[$t->type] ?? $t->type) }}<span class="block text-xs text-slate-500 tabular-nums" dir="ltr" style="text-align:right">{{ $t->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</span></span>
                    <span class="font-semibold tabular-nums" dir="ltr">{{ $t->amount > 0 ? '+' : '' }}{{ $f($t->amount) }}</span>
                </div>
            @endforeach
        </div>
        <p class="text-center text-xs text-slate-500">{{ __('قدّم البطاقة عند الدفع في أي فرع من فروع :name. لا تُستبدل نقدًا.', ['name' => $est->displayBrand()]) }}</p>
    </div>
    <x-made-with-lfeen :est="$est" class="text-slate-500" />
</body>
</html>
