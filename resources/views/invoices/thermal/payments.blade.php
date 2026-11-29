    <table>
        @foreach ($invoice->payments as $p)
            <tr><td>{{ $methods[$p->method] ?? $p->method }}@if ($p->terminal) <span dir="ltr">TID {{ $p->terminal->terminal_id }}</span>@endif @if ($p->giftCard)<br><span dir="ltr" style="font-size:.9em">{{ $p->giftLabel() }}</span>@endif</td><td class="n">{!! $amt($p->amount) !!}</td></tr>
        @endforeach
        @if ((float) $invoice->change_due > 0)<tr><td>الباقي</td><td class="n">{!! $amt($invoice->change_due) !!}</td></tr>@endif
        @if ($loyalty && $on('loyalty'))
            <tr><td colspan="2" style="padding-top:3px">نقاط الولاء: @if ($loyalty['used']){{ $loyalty['used'] < 0 ? 'مستخدمة' : 'مُرجعة' }} {{ number_format(abs($loyalty['used'])) }} · @endif @if ($loyalty['earned']){{ $loyalty['earned'] > 0 ? 'مكتسبة' : 'ملغاة' }} <bdi dir="ltr">{{ number_format(abs($loyalty['earned'])) }}</bdi> · @endif الرصيد <span dir="ltr">{{ number_format($loyalty['balance']) }}</span></td></tr>
        @endif
    </table>
