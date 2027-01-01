    <table>
        @foreach ($invoice->payments as $p)
            @php $slip = $p->cardSlip(); @endphp
            <tr><td>{{ $p->methodLabel($methods) }}@if ($p->terminal) <span dir="ltr">TID {{ $p->terminal->terminal_id }}</span>@endif @if ($p->giftCard)<br><span dir="ltr" style="font-size:.9em">{{ $p->giftLabel() }}</span>@endif
                @if ($refs = $p->onlineRefs())<br><span style="font-size:.9em">{{ $refs }}</span>@endif
                {{-- رقم الموافقة والبطاقة تلقائيًا من نتيجة جهاز الشبكة أو مما أدخله الكاشير (TAS-3113) --}}
                @if ($slip && ($slip['approval'] || $slip['pan']))<br><span style="font-size:.9em">@if ($slip['approval'])رقم الموافقة <b dir="ltr">{{ $slip['approval'] }}</b>@endif @if ($slip['pan'])<span dir="ltr">{{ trim($slip['scheme'].' '.$slip['pan']) }}</span>@endif</span>@endif</td><td class="n">{!! $amt($invoice->tendered($p)) !!}</td></tr>
        @endforeach
        @if ((float) $invoice->change_due > 0)<tr><td>الباقي</td><td class="n">{!! $amt($invoice->change_due) !!}</td></tr>@endif
        @if ($loyalty && $on('loyalty'))
            <tr><td colspan="2" style="padding-top:3px">نقاط الولاء: @if ($loyalty['used']){{ $loyalty['used'] < 0 ? 'مستخدمة' : 'مُرجعة' }} {{ number_format(abs($loyalty['used'])) }} · @endif @if ($loyalty['earned']){{ $loyalty['earned'] > 0 ? 'مكتسبة' : 'ملغاة' }} <bdi dir="ltr">{{ number_format(abs($loyalty['earned'])) }}</bdi> · @endif الرصيد <span dir="ltr">{{ number_format($loyalty['balance']) }}</span></td></tr>
        @endif
        @if ($on('loyalty'))
            @foreach ($visits ?? [] as $v)
                <tr><td colspan="2" style="padding-top:3px">{{ $v['name'] ?: 'بطاقة الزيارات' }}: <bdi dir="ltr">{{ $v['into'] }}/{{ $v['goal'] }}</bdi> زيارة · المكافأة {{ $v['reward'] }}</td></tr>
            @endforeach
        @endif
        @if (($cashback ?? null) && $on('loyalty'))
            <tr><td colspan="2" style="padding-top:3px">كاش باك: @if ($cashback['used']){{ $cashback['used'] < 0 ? 'مستعمل' : 'مُرجع' }} <bdi dir="ltr">{{ number_format(abs($cashback['used']), 2) }}</bdi> · @endif @if ($cashback['earned']){{ $cashback['earned'] > 0 ? 'مكتسب' : 'ملغى' }} <bdi dir="ltr">{{ number_format(abs($cashback['earned']), 2) }}</bdi> · @endif الرصيد <span dir="ltr">{{ number_format($cashback['balance'], 2) }}</span></td></tr>
        @endif
    </table>
