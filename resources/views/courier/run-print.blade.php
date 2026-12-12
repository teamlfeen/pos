{{-- كشف المندوب للطباعة (TAS-3370، المرحلة 3): الشحنات بعناوينها وجوالاتها ومبالغ التحصيل، وخانة للنتيجة، وتوقيع المندوب --}}
@php
    $tz = config('app.display_timezone');
    $money = fn ($v) => number_format((float) $v, 2);
@endphp
@component('courier._print', ['title' => __('الجولة :number', ['number' => $r->number])])
    <div class="head">
        <div><div class="brand">{{ $r->establishment->displayName() }}</div><div class="title">{{ __('كشف المندوب') }} <span class="num">{{ $r->number }}</span></div></div>
        <div>{!! \App\Support\Barcode::code128Svg($r->number, 40, 1.3) !!}</div>
    </div>
    <div class="meta">
        <div><div class="muted">{{ __('المندوب') }}</div>{{ $r->driver->name }}</div>
        <div><div class="muted">{{ __('المحطة') }}</div>{{ $r->point->displayName() }}</div>
        <div><div class="muted">{{ __('الخروج') }}</div><span class="num">{{ ($r->started_at ?? $r->created_at)->timezone($tz)->format('Y-m-d H:i') }}</span></div>
        <div><div class="muted">{{ __('التحصيل المتوقع') }}</div><span class="num">{{ $money($r->shipments->sum('cod_amount')) }} {{ $cur }}</span></div>
    </div>
    <table>
        <thead><tr><th>#</th><th>{{ __('البوليصة') }}</th><th>{{ __('المستلِم') }}</th><th>{{ __('العنوان') }}</th><th>{{ __('التحصيل') }}</th><th>{{ __('النتيجة') }}</th></tr></thead>
        <tbody>
            @foreach ($r->shipments as $s)
                <tr>
                    <td class="num">{{ $loop->iteration }}</td>
                    <td><span class="num">{{ $s->number }}</span><div class="muted">{{ __(':n قطعة', ['n' => $s->pieces_count]) }}</div></td>
                    <td>{{ $s->receiver_name }}<div class="num">{{ $s->receiver_phone }}</div></td>
                    <td>{{ $s->receiver_city }}{{ $s->receiver_district ? '، '.$s->receiver_district : '' }} · <span class="num">{{ $s->receiver_national_address }}</span>@if ($s->receiver_address)<div class="muted">{{ $s->receiver_address }}</div>@endif</td>
                    <td class="num">{{ $s->cod_amount > 0 ? $money($s->cod_amount) : '—' }}</td>
                    <td>@if ($s->status === 'delivered') {{ __('سُلِّمت') }} @elseif ($s->status === 'failed') {{ __('تعذّر') }} @else <span class="box"></span> {{ __('سُلِّمت') }} &nbsp; <span class="box"></span> {{ __('تعذّر') }} @endif</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="sign"><div>{{ __('المندوب (الاسم والتوقيع)') }}</div><div>{{ __('مسؤول المحطة (الاسم والتوقيع)') }}</div></div>
@endcomponent
