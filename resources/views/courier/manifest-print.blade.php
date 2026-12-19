{{-- طباعة كشف التحميل (TAS-3370، المرحلة 3): الشحنات بقطعها ووزنها، وخانة لعلامة الاستلام، وتوقيع المُسلِّم والمستلم --}}
@php
    $tz = config('app.display_timezone');
    $kg = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
@endphp
@component('courier._print', ['title' => __('الكشف :number', ['number' => $m->number])])
    <div class="head">
        <div><div class="brand">{{ $m->establishment->displayName() }}</div><div class="title">{{ __('كشف تحميل') }} <span class="num">{{ $m->number }}</span></div></div>
        <div>{!! \App\Support\Barcode::code128Svg($m->number, 40, 1.3) !!}</div>
    </div>
    <div class="meta">
        <div><div class="muted">{{ __('من') }}</div>{{ $m->from->displayName() }}</div>
        <div><div class="muted">{{ __('إلى') }}</div>{{ $m->to->displayName() }}</div>
        <div><div class="muted">{{ __('المركبة والسائق') }}</div>{{ collect([$m->vehicle, $m->driver_name])->filter()->implode(' · ') ?: '—' }}</div>
        <div><div class="muted">{{ __('أُرسل') }}</div><span class="num">{{ ($m->dispatched_at ?? $m->created_at)->timezone($tz)->format('Y-m-d H:i') }}</span></div>
    </div>
    <table>
        <thead><tr><th>#</th><th>{{ __('البوليصة') }}</th><th>{{ __('المستلِم') }}</th><th>{{ __('الوجهة') }}</th><th>{{ __('القطع') }}</th><th>{{ __('الوزن') }}</th><th>{{ __('وصلت') }}</th></tr></thead>
        <tbody>
            @foreach ($m->shipments as $s)
                <tr>
                    <td class="num">{{ $loop->iteration }}</td>
                    <td class="num">{{ $s->number }}</td>
                    <td>{{ $s->receiver_name }}</td>
                    <td>{{ $s->receiver_city }} · {{ $s->methodLabel() }}</td>
                    <td class="num">{{ $s->pieces_count }}</td>
                    <td class="num">{{ $kg($s->chargeable_weight) }} {{ __('كجم') }}</td>
                    <td>@if ($s->pivot->received_at) ✓ @else <span class="box"></span> @endif</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="muted">{{ __(':n شحنة، و:p قطعة، و:w كجم.', ['n' => $m->shipments->count(), 'p' => $m->shipments->sum('pieces_count'), 'w' => $kg($m->shipments->sum('chargeable_weight'))]) }}</p>
    <div class="sign"><div>{{ __('سلّمه (الاسم والتوقيع)') }}</div><div>{{ __('استلمه (الاسم والتوقيع)') }}</div></div>
@endcomponent
