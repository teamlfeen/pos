{{-- طباعة كشف تسوية التاجر (TAS-3370، المرحلة 7) --}}
@php $money = fn ($v) => number_format((float) $v, 2); $tz = config('app.display_timezone'); @endphp
@component('courier._print', ['title' => __('الكشف :number', ['number' => $r->number])])
    <div class="head">
        <div><div class="brand">{{ $r->establishment->displayName() }}</div><div class="title">{{ __('كشف تسوية التاجر') }} <span class="num">{{ $r->number }}</span></div></div>
        <div>{!! \App\Support\Barcode::code128Svg($r->number, 40, 1.3) !!}</div>
    </div>
    <div class="meta">
        <div><div class="muted">{{ __('التاجر') }}</div>{{ $r->party?->name }}</div>
        <div><div class="muted">{{ __('الفترة') }}</div><span class="num">{{ $r->period_from?->format('Y-m-d') }} – {{ $r->period_to?->format('Y-m-d') }}</span></div>
        <div><div class="muted">{{ __('الحالة') }}</div>{{ $r->statusLabel() }}@if ($r->paid_at) <span class="num">{{ $r->paid_at->timezone($tz)->format('Y-m-d') }}</span>@endif</div>
        <div><div class="muted">{{ __('المرجع') }}</div><span class="num">{{ $r->reference ?? '—' }}</span></div>
    </div>
    <table>
        <thead><tr><th>#</th><th>{{ __('البوليصة') }}</th><th>{{ __('المرجع') }}</th><th>{{ __('المستلِم') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('المحصَّل') }}</th><th>{{ __('رسوم الشحن') }}</th></tr></thead>
        <tbody>
            @foreach ($shipments as $s)
                <tr>
                    <td class="num">{{ $loop->iteration }}</td>
                    <td class="num">{{ $s->number }}</td>
                    <td class="num">{{ $s->reference ?? '—' }}</td>
                    <td>{{ $s->receiver_name }} · {{ $s->receiver_city }}</td>
                    <td>{{ $s->statusLabel() }}</td>
                    <td class="num">{{ $s->status === 'delivered' ? $money($s->cod_collected) : '—' }}</td>
                    <td class="num">{{ $s->payer === 'sender' ? $money($s->price) : '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <table>
        <tbody>
            <tr><td>{{ __('المحصَّل له') }}</td><td class="num">{{ $money($r->collected) }} {{ $cur }}</td></tr>
            <tr><td>{{ __('رسوم الشحن') }}</td><td class="num"><bdi dir="ltr">−{{ $money($r->fees) }}</bdi> {{ $cur }}</td></tr>
            <tr><td><b>{{ $r->net >= 0 ? __('الصافي له') : __('الصافي عليه') }}</b></td><td class="num"><b>{{ $money(abs($r->net)) }} {{ $cur }}</b></td></tr>
        </tbody>
    </table>
    <div class="sign"><div>{{ __('عن الشركة (الاسم والتوقيع)') }}</div><div>{{ __('التاجر (الاسم والتوقيع)') }}</div></div>
@endcomponent
