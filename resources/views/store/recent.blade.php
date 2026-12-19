{{-- «شوهدت مؤخرًا» (TAS-2936): البطاقات فقط، ويضعها السكربت في صفّها بصفحة المنتج والرئيسية --}}
@foreach ($tiles as $t)<div class="w-44 shrink-0 snap-start sm:w-auto">@include('store.card', ['t' => $t])</div>@endforeach
