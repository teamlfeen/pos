{{-- الواجهة الرئيسية (Hero) كما يصممها التاجر (TAS-2923): صورة خلفية بتعتيم، وعنوان ووصف وزر، وموضع النص والألوان والارتفاع.
     بلا صورة ولا لون تبقى الكتلة الداكنة القديمة (فاتحة في الوضع الداكن). الحواف والعرض من إعدادات البنرات --}}
@php
    use App\Services\StoreLook;
    $hero = $design['hero'];
    $it = StoreLook::introText($store, $intro);
    $img = $intro['image'];
    $bg = $intro['bg'];
    $fg = $intro['fg'] ?? ($bg && ! $img ? \App\Support\CustomTheme::onColor($bg) : ($img ? '#ffffff' : null));
    $plain = ! $img && ! $bg; // الكتلة الافتراضية: ألوان الوضعين من الأصناف
    $px = StoreLook::INTRO_PX[$intro['height']] ?? null;
    $style = collect([
        $bg ? 'background-color:'.$bg : null,
        $fg ? 'color:'.$fg : null,
        $px ? '--intro-m:'.$px[0].'px;--intro-d:'.$px[1].'px' : null,
    ])->filter()->implode(';');
    $titleSize = ['sm' => 'text-xl sm:text-3xl', 'md' => 'text-2xl sm:text-4xl', 'lg' => 'text-3xl sm:text-5xl'][$intro['title_size']];
    $link = $intro['link'] ?? \App\Support\StoreDomain::route('store.products', [$store->slug]);
@endphp
<div @class([
    'store-intro relative flex overflow-hidden',
    ['none' => 'rounded-none', 'sm' => 'rounded-lg', 'md' => 'rounded-2xl', 'lg' => 'rounded-3xl'][$hero['radius']],
    '-mx-4 lg:-mx-8 2xl:-mx-12' => $hero['width'] === 'full',
    'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $plain,
    'bg-slate-900' => $img && ! $bg,
    'min-h-[var(--intro-m)] sm:min-h-[var(--intro-d)]' => $px,
]) @if ($style) style="{{ $style }}" @endif data-intro data-intro-align="{{ $intro['align'] }}" data-intro-valign="{{ $intro['valign'] }}">
    @if ($img)
        <img src="{{ $store->bannerUrl($img) }}" alt="" class="absolute inset-0 h-full w-full object-cover" fetchpriority="high" data-intro-img>
        @if ($intro['overlay'])<span class="absolute inset-0 bg-black" style="opacity:{{ $intro['overlay'] / 100 }}" aria-hidden="true"></span>@endif
    @endif
    <div @class([
        'relative flex w-full flex-col p-6 sm:p-10 lg:p-14',
        'justify-start' => $intro['valign'] === 'top', 'justify-center' => $intro['valign'] === 'center', 'justify-end' => $intro['valign'] === 'bottom',
        'items-start text-start' => $intro['align'] === 'start', 'items-center text-center' => $intro['align'] === 'center', 'items-end text-end' => $intro['align'] === 'end',
    ])>
        <div @class(['max-w-2xl', '[text-shadow:0_1px_14px_rgb(0_0_0/.45)]' => $img])>
            <h1 @class(['font-extrabold leading-tight', $titleSize]) data-intro-title>{{ \App\Support\StoreMotion::title($it['title'], $intro['anim'] ?? 'none', (app()->isLocale('en') && filled($intro['words_en'] ?? null) ? $intro['words_en'] : ($intro['words'] ?? null))) }}</h1>
            @if ($it['text'])<p class="mt-2 text-sm opacity-85 sm:mt-3 sm:text-lg" data-intro-text>{{ $it['text'] }}</p>@endif
            @if ($it['cta'])
                <a href="{{ $link }}" @class(['mt-5 inline-flex rounded-full px-6 py-2.5 text-sm font-bold transition [text-shadow:none] hover:opacity-90 sm:text-base', 'bg-white text-slate-900 dark:bg-slate-900 dark:text-white' => $plain, 'bg-white text-slate-900' => ! $plain && ! $bg])
                   @if ($bg) style="background-color:{{ $fg }};color:{{ $bg }}" @endif @if (str_starts_with($link, 'http') && ! str_starts_with($link, $store->url())) target="_blank" rel="noopener" @endif data-intro-cta>{{ $it['cta'] }}</a>
            @endif
        </div>
    </div>
</div>
