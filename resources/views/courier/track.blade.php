{{-- تتبع الشحنة للعموم (TAS-3370): برابط الرسالة، أو برقم البوليصة وآخر أربعة أرقام من جوال المستلم. لا يظهر من بيانات
     المستلم إلا اسمه الأول ومدينته، ولا شيء من بيانات المرسل غير اسمه --}}
@php
    $tz = config('app.display_timezone');
    $steps = ['created', 'picked_up', 'in_transit', $s?->method === 'door' ? 'out_for_delivery' : 'ready_for_pickup', 'delivered'];
    $reached = $s ? $s->events->pluck('status')->map(fn ($st) => $st === 'at_hub' ? 'in_transit' : $st)->all() : [];
    // التتبع الحي: آخر موقع للمندوب ما دامت الشحنة معه في جولة خارجة
    $live = $s?->status === 'out_for_delivery' ? $s->run?->liveLocation() : null;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    @if ($s?->status === 'out_for_delivery')<meta http-equiv="refresh" content="60">@endif
    <title>{{ $s ? __('تتبع الشحنة :number', ['number' => $s->number]) : __('تتبع شحنة') }}</title>
    <script>if ((localStorage.theme || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : '')) === 'dark') document.documentElement.classList.add('dark');</script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900 dark:bg-slate-950 dark:text-slate-100">
    <main class="mx-auto max-w-md space-y-4 p-4">
        @if ($s)
            <div class="text-center">
                <div class="text-sm text-slate-500">{{ $s->establishment->displayName() }}</div>
                <h1 class="text-xl font-bold">{{ __('تتبع الشحنة') }} <bdi dir="ltr" class="tabular-nums">{{ $s->number }}</bdi></h1>
                <div class="text-sm text-slate-500">{{ __('من :sender إلى :receiver في :city', ['sender' => $s->sender_name, 'receiver' => \App\Models\Shipment::maskName($s->receiver_name), 'city' => $s->receiver_city]) }}</div>
            </div>

            @if (session('status'))<div class="rounded-lg border border-slate-300 bg-white p-3 text-sm font-semibold dark:border-slate-600 dark:bg-slate-900" role="status">{{ session('status') }}</div>@endif
            @if ($errors->any())<div class="rounded-lg border border-slate-300 p-3 text-sm font-semibold dark:border-slate-600" role="alert">{{ $errors->first() }}</div>@endif

            <div class="card text-center" data-status="{{ $s->status }}">
                <div class="text-2xl font-bold">{{ $s->statusLabel() }}</div>
                <div class="mt-1 text-sm text-slate-500" dir="ltr">{{ $s->status_at?->timezone($tz)->format('Y-m-d H:i') }}</div>
                @unless (in_array($s->status, ['cancelled', 'returning', 'returned', 'failed'], true))
                    <ol class="mt-4 grid grid-cols-5 gap-1" aria-hidden="true">
                        @foreach ($steps as $st)
                            <li @class(['h-1.5 rounded-full', 'bg-slate-900 dark:bg-white' => in_array($st, $reached, true), 'bg-slate-200 dark:bg-slate-700' => ! in_array($st, $reached, true)])></li>
                        @endforeach
                    </ol>
                @endunless
                @if (! $s->isFinal() && ($partner = \App\Courier\Shipments::partner($s)))
                    <div class="mt-4 rounded-lg border border-slate-200 p-3 text-sm dark:border-slate-700" data-partner>{{ __('توصلها :name برقم', ['name' => $partner['name']]) }} @if ($partner['url'])<a class="font-semibold underline" href="{{ $partner['url'] }}" target="_blank" rel="noopener" dir="ltr">{{ $partner['awb'] }}</a>@else<b dir="ltr">{{ $partner['awb'] }}</b>@endif</div>
                @endif
                @if ($s->cod_amount > 0 && ! $s->isFinal())
                    <div class="mt-4 rounded-lg border border-slate-200 p-3 text-sm dark:border-slate-700">{{ __('المبلغ المطلوب عند الاستلام') }}: <b class="tabular-nums">{{ number_format($s->cod_amount, 2) }} {{ __('ر.س') }}</b></div>
                @endif
            </div>

            @if ($s->status === 'ready_for_pickup' && $s->compartment)
                {{-- الخزانة: QR يمسحه المستلم على شاشتها (الرابط سري برسالته)، ورمز الفتح، ومدة الحفظ وتمديدها مرة --}}
                <div class="card space-y-2 text-center text-sm" data-locker>
                    <div class="font-bold">{{ __('امسح الرمز على شاشة الخزانة') }}</div>
                    <div class="mx-auto w-44 rounded-lg bg-white p-2 [&_svg]:h-auto [&_svg]:w-full">{!! \App\Support\Barcode::qrSvg($s->token.'.'.$s->delivery_code, 180) !!}</div>
                    <div>{{ __('أو أدخل رمز الفتح') }}: <b dir="ltr" class="text-lg tracking-widest tabular-nums">{{ $s->delivery_code }}</b></div>
                    <div class="text-slate-500">{{ __('تُحفظ حتى :date', ['date' => $s->hold_until?->timezone($tz)->format('Y-m-d H:i')]) }}</div>
                    @if (\App\Courier\Lockers::canExtend($s))
                        <form method="POST" action="{{ route('shipment.extend', $s->token) }}">@csrf
                            <button class="btn btn-ghost w-full">{{ __('مدّد الحفظ يومًا') }}</button>
                        </form>
                    @endif
                </div>
            @endif

            @if (($lockers ?? collect())->isNotEmpty())
                <form method="POST" action="{{ route('shipment.redirect', $s->token) }}" class="card space-y-2 text-sm">@csrf
                    <div class="font-bold">{{ __('استلمها من خزانة بدل التوصيل') }}</div>
                    <div class="text-slate-500">{{ __('تصل شحنتك إلى الخزانة، ويصلك رمز الفتح برسالة، فتستلمها في أي وقت.') }}</div>
                    <select name="point" class="input w-full" required>
                        @foreach ($lockers as $l)
                            <option value="{{ $l->public_id }}">{{ $l->displayName() }}{{ $l->district ? ' — '.$l->district : '' }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-primary w-full">{{ __('اختر هذه الخزانة') }}</button>
                </form>
            @endif

            @if ($live)
                <div class="card space-y-1 text-sm">
                    <div class="font-bold">{{ __('المندوب في الطريق إليك') }}</div>
                    <div class="text-slate-500">{{ __('آخر تحديث لموقعه: :time', ['time' => $live['at']->timezone($tz)->format('H:i')]) }}</div>
                    <a href="{{ $live['url'] }}" target="_blank" rel="noopener" class="btn btn-ghost mt-2 w-full">{{ __('موقع المندوب على الخريطة') }}</a>
                </div>
            @endif

            @if ($s->destination && ! $s->isFinal())
                @php $d = $s->destination; @endphp
                <div class="card space-y-1 text-sm">
                    <div class="font-bold">{{ __('الاستلام من: :point', ['point' => $d->displayName()]) }}</div>
                    <div class="text-slate-500">{{ $d->typeLabel() }} · {{ $d->city }}{{ $d->district ? '، '.$d->district : '' }}</div>
                    @if ($d->address)<div>{{ $d->address }}</div>@endif
                    <div class="text-slate-500">{{ $d->alwaysOpen() ? __('مفتوحة على مدار الساعة') : __('من :open إلى :close', ['open' => $d->hours['open'] ?? '—', 'close' => $d->hours['close'] ?? '—']) }}</div>
                    @if ($d->type === 'locker')<div>{{ __('يصلك رمز فتح الخانة برسالة حين تصبح الشحنة جاهزة.') }}</div>@endif
                    @if ($d->mapUrl())<a href="{{ $d->mapUrl() }}" target="_blank" rel="noopener" class="btn btn-ghost mt-2 w-full">{{ __('الموقع على الخريطة') }}</a>@endif
                </div>
            @endif

            <div class="card">
                <div class="mb-3 font-bold">{{ __('سجل الشحنة') }}</div>
                <ol class="relative space-y-4 border-s border-slate-200 ps-5 dark:border-slate-700">
                    @foreach ($s->events->reverse() as $e)
                        <li>
                            <span @class(['absolute -start-1.5 mt-1.5 size-3 rounded-full border-2 border-white dark:border-slate-900', 'bg-slate-900 dark:bg-white' => $loop->first, 'bg-slate-300 dark:bg-slate-600' => ! $loop->first])></span>
                            <div class="font-semibold">{{ __(\App\Models\Shipment::STATUSES[$e->status] ?? $e->status) }}</div>
                            <div class="text-sm text-slate-500"><span dir="ltr">{{ $e->created_at?->timezone($tz)->format('Y-m-d H:i') }}</span>@if ($e->point?->city) · {{ $e->point->city }}@endif</div>
                        </li>
                    @endforeach
                </ol>
            </div>
        @else
            <div class="text-center">
                <h1 class="text-xl font-bold">{{ __('تتبع شحنة') }}</h1>
                <div class="text-sm text-slate-500">{{ __('اكتب رقم البوليصة وآخر أربعة أرقام من جوال المستلم.') }}</div>
            </div>
            <form method="GET" action="{{ route('shipment.lookup') }}" class="card space-y-3">
                @if ($errors->any())<div class="rounded-lg border border-slate-300 p-3 text-sm font-semibold dark:border-slate-600" role="alert">{{ $errors->first() }}</div>@endif
                <div><label class="label" for="t-n">{{ __('رقم البوليصة') }}</label><input id="t-n" name="number" class="input tabular-nums" required maxlength="20" inputmode="numeric" dir="ltr" value="{{ old('number', request('number')) }}"></div>
                <div><label class="label" for="t-p">{{ __('آخر أربعة أرقام من الجوال') }}</label><input id="t-p" name="phone" class="input tabular-nums" required pattern="[0-9]{4}" maxlength="4" inputmode="numeric" dir="ltr" value="{{ old('phone') }}"></div>
                <button class="btn btn-primary w-full">{{ __('تتبّع') }}</button>
            </form>
        @endif
    </main>
</body>
</html>
