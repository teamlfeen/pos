{{-- تتبع أمر الشغل للعميل (رابط موقّع من رمز QR بالإيصال): الحالة ومراحلها وموعد التسليم، بلا أسعار ولا بيانات شخصية --}}
@php
    $tz = config('app.display_timezone');
    $steps = \App\Models\WorkOrder::stepsFor($order->kind);
    $cur = array_search($order->status, $steps, true);
    $at = ['new' => $order->created_at, 'confirmed' => null, 'on_way' => null, 'in_progress' => $order->started_at, 'ready' => $order->ready_at, 'delivered' => $order->delivered_at];
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('أمر الشغل :number', ['number' => $order->number]) }} — {{ $h['name'] }}</title>
    <script>if ((localStorage.theme || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : '')) === 'dark') document.documentElement.classList.add('dark');</script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    <style>:root { --wo: {{ $h['color'] }}; --wo-on: {{ $h['on'] }}; } :root.dark { --wo: #fafafa; --wo-on: #09090b; } .wo-bg { background: var(--wo); color: var(--wo-on); }</style>
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900 dark:bg-slate-950 dark:text-slate-100">
    <main class="mx-auto max-w-md space-y-4 p-4">
        <div class="text-center">
            @if ($h['logo'])<img src="{{ $h['logo'] }}" alt="{{ $h['name'] }}" class="mx-auto mb-2 max-h-16 max-w-[50%] rounded bg-white p-1">@endif
            <div class="text-lg font-bold">{{ $h['name'] }}</div>
            <div class="text-sm text-slate-500">{{ $order->branch->name }}</div>
        </div>
        <div class="card space-y-3">
            <div class="flex items-center justify-between gap-2">
                <div><div class="text-xs text-slate-500">{{ __('أمر الشغل') }}</div><div class="font-bold" dir="ltr">{{ $order->number }}</div></div>
                <span class="wo-bg rounded-full px-3 py-1 text-sm font-semibold">{{ \App\Models\WorkOrder::statusLabel($order->status, $order->kind) }}</span>
            </div>
            <div class="text-sm">{{ $order->item }}</div>
            @if ($order->status === 'cancelled')
                <p class="text-sm text-rose-600">{{ __('أُلغي هذا الأمر. تواصل مع المركز للاستفسار.') }}</p>
            @else
                <ol class="space-y-2">
                    @foreach ($steps as $i => $k)
                        <li class="flex items-center gap-2 text-sm">
                            <span @class(['grid size-6 shrink-0 place-items-center rounded-full text-xs font-bold', 'wo-bg' => $i <= $cur, 'bg-slate-200 text-slate-500 dark:bg-slate-800' => $i > $cur])>{{ $i < $cur ? '✓' : $i + 1 }}</span>
                            <span @class(['font-semibold' => $i === $cur, 'text-slate-400' => $i > $cur])>{{ \App\Models\WorkOrder::statusLabel($k, $order->kind) }}</span>
                            @if ($at[$k] && $i <= $cur)<span class="ms-auto text-xs text-slate-500 tabular-nums">{{ $at[$k]->timezone($tz)->format('Y-m-d H:i') }}</span>@endif
                        </li>
                    @endforeach
                </ol>
                @if ($order->promised_on && $cur < 2)<p class="text-sm">{{ __('موعد التسليم المتوقع') }}: <b>{{ $order->promised_on->format('Y-m-d') }}</b></p>@endif
                @if ($order->status === 'ready')<p class="text-sm font-semibold">{{ __('جاهز للاستلام. أحضر الإيصال عند الاستلام.') }}</p>@endif
                @if ($order->isHome() && $order->scheduled_at && $cur < 4)<p class="text-sm">{{ __('موعد الزيارة') }}: <b class="tabular-nums" dir="ltr">{{ $order->scheduled_at->timezone($tz)->format('Y-m-d H:i') }}</b></p>@endif
                @if ($order->isHome() && $order->technician && in_array($order->status, ['on_way', 'in_progress'], true))<p class="text-sm">{{ __('الفني') }}: <b>{{ $order->technician->name }}</b></p>@endif
            @endif
        </div>
        {{-- طلب ضمان مجاني على زيارة منجزة خلال مدة ضمان خدماتها (TAS-3953) --}}
        @if ($order->isHome() && $order->status === 'delivered' && ($until = $order->warrantyUntil()))
            <form method="POST" action="{{ \Illuminate\Support\Facades\URL::signedRoute('work-orders.track.warranty', ['order' => $order->public_id]) }}" class="card space-y-2">
                @csrf
                <div class="font-semibold">{{ __('طلب ضمان') }}</div>
                <p class="text-sm text-slate-500">{{ __('الخدمة مضمونة حتى :date. إن عادت المشكلة صفها، ويزورك الفني بلا تكلفة.', ['date' => $until]) }}</p>
                <textarea name="problem" rows="3" class="input" required minlength="3" maxlength="2000" aria-label="{{ __('وصف المشكلة') }}" placeholder="{{ __('مثال: المكيف لا يبرد بعد الغسيل') }}"></textarea>
                @error('problem')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                <button class="btn btn-primary w-full">{{ __('إرسال طلب الضمان') }}</button>
            </form>
        @endif
        @if (session('warranty'))<p class="card text-sm font-semibold">{{ session('warranty') }}</p>@endif
        @if ($h['footer'])<p class="whitespace-pre-line text-center text-xs text-slate-500">{{ $h['footer'] }}</p>@endif
        <x-made-with-lfeen :est="$est" class="text-slate-500" />
    </main>
</body>
</html>
