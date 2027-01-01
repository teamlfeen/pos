{{-- أقسام المحرر المرئي قبل محتوى الصفحة وبعده (TAS-3757): صفحات المنتج والقسم والسلة.
     في معاينة المحرر يُحاط كل قسم ومحتوى الصفحة نفسه بعنصر يعرّفه لشريط أدوات المحرر --}}
@php
    $tb = $themeBlocks ?? [];
    $tsEdit = (bool) \App\Services\StoreThemes::editing();
@endphp
@unless (\App\Models\OnlineStore::embedded())
    @if ($at === 'after' && $tsEdit)</div>@endif
    @if (! empty($tb[$at]))
        <div @class(['flex flex-col gap-6', 'mb-8' => $at === 'before', 'mt-10' => $at === 'after']) data-theme-blocks="{{ $at }}">
            @foreach ($tb[$at] as $key => $b)
                @if ($tsEdit)<div data-ts="{{ $key }}" style="display:contents">@endif
                @include('store.block', ['b' => $b, 'h' => 'h2', 'preview' => $tsEdit, 'loyalty' => $tb['loyalty'] ?? null])
                @if ($tsEdit)</div>@endif
            @endforeach
        </div>
    @endif
    @if ($at === 'before' && $tsEdit)<div data-ts="main" style="display:contents">@endif
@endunless
