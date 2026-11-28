{{-- بنود شروط الفاتورة مرقّمة (إعدادات المنشأة ← الفاتورة المطبوعة) --}}
<table class="terms">
    @unless ($noHead ?? false)<tr><td colspan="2" class="terms-h">الشروط والأحكام <span class="en">Terms &amp; Conditions</span></td></tr>@endunless
    <tr><td colspan="2" style="padding:2px"></td></tr>
    @foreach ($terms['terms'] as $i => $t)
        <tr>
            <td class="n">{{ $i + 1 }}.</td>
            <td>@if ($t['title'])<b>{{ $t['title'] }}:</b> @endif{{ $t['text'] }}</td>
        </tr>
    @endforeach
    <tr><td colspan="2" style="padding:2px"></td></tr>
</table>
