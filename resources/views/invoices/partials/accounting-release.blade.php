{{-- أوامر الفسح في نسخة المحاسبة: لكل مكان صرف رقم الورقة وأصنافها وحالة التسليم. $thermal للإيصال الحراري --}}
@php
    use App\Support\InvoiceView as V;
    $slips = $invoice->releaseSlips()->get()->keyBy('location_id');
    $tz = config('app.display_timezone');
@endphp
@if ($releaseGroups->isNotEmpty())
    @if ($thermal)
        <hr>
        <div class="c b">أوامر الفسح</div>
        @foreach ($releaseGroups as $g)
            @php $slip = $slips[$g['location']->id] ?? null; @endphp
            <div style="margin-top:4px"><b>{{ $g['location']->name }}</b>@if ($g['location']->branch) · {{ $g['location']->branch->name }}@endif</div>
            <div style="font-size:.9em">رقم الورقة: <span dir="ltr">{{ $slip?->number ?? 'لم تُطبع' }}</span> · {{ $slip?->delivered_at ? 'سُلّمت '.$slip->delivered_at->timezone($tz)->format('Y-m-d H:i') : 'لم تُسلَّم' }}</div>
            <table>
                @foreach ($g['items'] as $r)
                    <tr><td>{{ $r['item']->name }}</td><td class="n">{{ V::qty($r['quantity']) }}</td></tr>
                @endforeach
            </table>
        @endforeach
    @else
        <div class="rule"></div>
        <div style="font-weight:bold;color:#09090b;margin-bottom:4px">أوامر الفسح <span class="muted" style="font-weight:normal">Release orders</span></div>
        <table class="items">
            <thead><tr><th>مكان الصرف</th><th>رقم الورقة</th><th>الأصناف</th><th>التسليم</th></tr></thead>
            <tbody>
                @foreach ($releaseGroups as $g)
                    @php $slip = $slips[$g['location']->id] ?? null; @endphp
                    <tr>
                        <td><b>{{ $g['location']->name }}</b>@if ($g['location']->branch)<div class="muted">{{ $g['location']->branch->name }}</div>@endif</td>
                        <td class="mono" style="text-align:right">{{ $slip?->number ?? '—' }}</td>
                        <td>@foreach ($g['items'] as $r)<div>{{ $r['item']->name }} × {{ V::qty($r['quantity']) }}</div>@endforeach</td>
                        <td>@if ($slip?->delivered_at){{ $slip->delivered_at->timezone($tz)->format('Y-m-d H:i') }}@if ($slip->received_by)<div class="muted">المستلم: {{ $slip->received_by }}</div>@endif @else<span class="muted">لم تُسلَّم</span>@endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endif
