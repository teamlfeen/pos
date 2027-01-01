{{-- حالة كل وسيلة من البطاقات (TAS-3772): تظهر للعميل، أو موقوفة بقرار التاجر، أو بانتظار خطوة مع سببها. والإيقاف لكل وسيلة وحدها --}}
@php
    $brandStates = $payments->brandStates($store);
    $brandIcons = ['mada' => ['mada'], 'card' => ['visa', 'mastercard'], 'applepay' => ['applepay']];
    $switch ??= false;
    $compact ??= false; // بطاقة الإضافة ضيقة: قائمة عمودية
@endphp
<ul @class(['grid gap-2', 'sm:grid-cols-3' => ! $compact]) data-card-brands>
    @foreach ($brandStates as $b => $st)
        <li class="flex min-w-0 items-start gap-2 rounded-xl border border-slate-200 px-3 py-2 dark:border-slate-700" data-card-brand="{{ $b }}" data-state="{{ $st['state'] }}">
            <span class="mt-0.5 shrink-0">@include('store.pay-icons', ['only' => $brandIcons[$b], 'wrap' => false])</span>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-1.5 text-sm font-semibold">
                    <bdi>{{ __(\App\Services\StorePayments::CARD_BRANDS[$b]) }}</bdi>
                    @if ($st['state'] === 'on')<span class="badge badge-good">{{ __('مفعّلة') }}</span>
                    @elseif ($st['state'] === 'off')<span class="badge">{{ __('أوقفتها') }}</span>
                    @else<span class="badge badge-warn">{{ __('بانتظار التفعيل') }}</span>
                    @endif
                </div>
                @if ($st['reason'])<p class="mt-0.5 text-xs text-slate-500" data-brand-reason>{{ $st['reason'] }}</p>@endif
            </div>
            @if ($switch)
                <form method="POST" action="{{ route('online-stores.payments.brand', [$store, $b]) }}" class="shrink-0">
                    @csrf @method('PUT')
                    <input type="hidden" name="on" value="{{ $st['state'] === 'off' ? 1 : 0 }}">
                    <button class="underline text-xs" data-brand-switch="{{ $b }}">{{ $st['state'] === 'off' ? __('تشغيل') : __('إيقاف') }}</button>
                </form>
            @endif
        </li>
    @endforeach
</ul>
