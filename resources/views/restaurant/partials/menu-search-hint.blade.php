{{-- عبارة حقل البحث (TAS-3682): placeholder بالعبارة الأولى، والعبارات المتحركة في data-hints يبدّلها سكربت المنيو.
     aria-label ثابت بالعبارة الافتراضية لقارئ الشاشة --}}
@php $sh = \App\Support\MenuDesign::searchHint($d, $en, $searchNames ?? [], $default); @endphp
placeholder="{{ $sh['first'] }}" aria-label="{{ $default }}" @if ($sh['list']) data-hints="{{ json_encode($sh['list'], JSON_UNESCAPED_UNICODE) }}" data-hint-fx="{{ $sh['effect'] }}" data-hint-ms="{{ $sh['ms'] }}" @endif
