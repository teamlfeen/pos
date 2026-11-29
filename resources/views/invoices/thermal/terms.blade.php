    @if ($terms['thermal'] && $terms['terms'])
        <div style="font-size:0.9em"><b>الشروط والأحكام</b>
            @foreach ($terms['terms'] as $i => $t)<div style="margin-top:2px">{{ $i + 1 }}. @if ($t['title'])<b>{{ $t['title'] }}:</b> @endif{{ $t['text'] }}</div>@endforeach
        </div>
    @endif
