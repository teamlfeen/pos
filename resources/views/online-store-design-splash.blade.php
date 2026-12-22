{{-- صفحات الترحيب (TAS-3838، طلب حسن): التاجر يصمم صفحة أو أكثر تظهر عند فتح المتجر — ترحيب بالهوية، أو إعلان عن منتج، أو غير ذلك.
     لكل صفحة صورة وصورة للجوال وشعار ونص وزر برابط أو منتج، والعام: اللون ومقاس الشعار والمدة والتكرار و«تخطي». مشتركة بين الجوال وسطح المكتب.
     الصفحات الاحتياطية مخفية ومعطّلة فلا تُرسل حتى يضيفها التاجر --}}
@php
    $L = \App\Services\StoreLook::class;
    $sp = $design['splash'];
    $spEst = $store->establishment;
    $spStoreLogo = $spEst->logoFill()['url'] ?? $spEst->logoUrl();
    $spBg = $L::splashColor($design, $spEst);
    $spFg = \App\Support\CustomTheme::onColor($spBg);
    $spRows = array_pad($sp['slides'], $L::SPLASH_MAX, null);
@endphp
<section class="card" data-splash-card>
    <input type="hidden" name="splash_form" value="1">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-base font-bold">{{ __('صفحات الترحيب') }}</h2>
        <label class="flex items-center gap-2 text-sm font-medium"><input type="hidden" name="splash[on]" value="0"><input type="checkbox" name="splash[on]" value="1" @checked($sp['on'])> {{ __('تظهر عند فتح المتجر') }}</label>
    </div>
    <p class="mt-1 text-xs text-slate-500">{{ __('صفحة أو أكثر تملأ الشاشة عند فتح المتجر: ترحيب بلون هويتك وشعارك، أو إعلان عن منتج، أو عرض. يتنقل الزائر بينها بالسحب، ثم تُغلق وحدها أو بزر «تخطي». وإعدادها واحد للجوال وسطح المكتب.') }}</p>

    {{-- معاينة الصفحات المحفوظة --}}
    <div class="mt-3 flex gap-2 overflow-x-auto rounded-xl bg-slate-100 p-3 dark:bg-slate-800/60" data-sp-thumbs>
        @foreach ($sp['slides'] as $i => $x)
            @php $img = $x['image'] ? $store->bannerUrl($x['image']) : null; $mark = $x['logo_image'] ? $store->bannerUrl($x['logo_image']) : $spStoreLogo; $cover = $img && $x['fit'] === 'cover'; @endphp
            <div class="relative grid aspect-[9/16] w-32 shrink-0 place-items-center overflow-hidden rounded-xl text-center sm:w-36" style="background:{{ $spBg }};color:{{ $cover ? '#fff' : $spFg }}" data-sp-thumb>
                @if ($img)<img src="{{ $img }}" alt="" @class(['absolute inset-0 h-full w-full', $cover ? 'object-cover' : 'object-contain'])>@endif
                @if ($cover && $x['overlay'])<span class="absolute inset-0 bg-gradient-to-t from-black/70 to-transparent"></span>@endif
                <div @class(['relative flex flex-col items-center gap-1 p-2', 'self-end' => $img])>
                    @if ($x['logo'])
                        @if ($mark)<img src="{{ $mark }}" alt="" class="max-h-10 w-16 object-contain">@else<span class="text-xs font-extrabold">{{ $store->title() }}</span>@endif
                    @endif
                    @if ($x['title'])<span class="line-clamp-2 text-[11px] font-bold leading-tight">{{ $x['title'] }}</span>@endif
                    @if ($x['cta'])<span class="rounded-full bg-white px-2 py-0.5 text-[10px] font-bold text-slate-900">{{ $x['cta'] }}</span>@endif
                </div>
                <span class="absolute start-1.5 top-1.5 rounded-full bg-black/40 px-1.5 text-[10px] text-white">{{ $i + 1 }}</span>
            </div>
        @endforeach
    </div>
    @if ($sp['on'])
        <a href="{{ $store->url() }}?splash=1" target="_blank" rel="noopener" class="mt-2 inline-flex text-xs font-semibold underline underline-offset-2" data-sp-preview>{{ __('شاهدها في المتجر') }}</a>
    @endif

    {{-- الصفحات --}}
    <div class="mt-4 space-y-3">
        @foreach ($spRows as $i => $x)
            @php
                $spare = $x === null;
                $x ??= ['image' => null, 'mobile_image' => null, 'logo_image' => null, 'fit' => 'cover', 'overlay' => true, 'logo' => false, 'title' => null, 'title_en' => null, 'text' => null, 'text_en' => null, 'cta' => null, 'cta_en' => null, 'product' => null, 'link' => null];
            @endphp
            <details class="rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-sp-slide @if ($spare) hidden data-sp-spare @endif @if ($i === 0) open @endif>
                <summary class="cursor-pointer text-sm font-semibold">{{ __('الصفحة :n', ['n' => $i + 1]) }}@if ($x['title'])<span class="font-normal text-slate-500"> — {{ $x['title'] }}</span>@endif</summary>
                <fieldset class="mt-3 grid gap-3 sm:grid-cols-2" @disabled($spare) data-sp-fields>
                    @foreach (['image' => ['file', 'remove_image', __('صورة الصفحة'), __('للإعلان عن منتج أو عرض. الأنسب صورة طولية للجوال وعرضية لسطح المكتب.')], 'mobile_image' => ['mobile_file', 'remove_mobile', __('صورة للجوال'), __('اختيارية: تظهر على الجوال بدل صورة الصفحة.')], 'logo_image' => ['logo_file', 'remove_logo', __('شعار خاص'), __('اختياري: بدل شعار المتجر. الأنسب PNG بخلفية شفافة.')]] as $k => [$f, $rm, $label, $hint])
                        <div>
                            <span class="label">{{ $label }}</span>
                            <div class="flex flex-wrap items-center gap-2">
                                <label class="btn btn-ghost !py-1.5 text-sm">{{ $x[$k] ? __('تغيير الصورة') : __('اختر صورة') }}<input type="file" name="splash[slides][{{ $i }}][{{ $f }}]" accept="image/jpeg,image/png,image/webp" class="sr-only"></label>
                                @if ($x[$k])
                                    <a href="{{ $store->bannerUrl($x[$k]) }}" target="_blank" rel="noopener" class="text-xs underline">{{ __('عرض') }}</a>
                                    <label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="splash[slides][{{ $i }}][{{ $rm }}]" value="1"> {{ __('حذف الصورة') }}</label>
                                @endif
                            </div>
                            <p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>
                        </div>
                    @endforeach
                    <div class="space-y-2">
                        <div>
                            <label class="label" for="sp-fit-{{ $i }}">{{ __('عرض الصورة') }}</label>
                            <select id="sp-fit-{{ $i }}" name="splash[slides][{{ $i }}][fit]" class="input">@foreach ($L::SPLASH_FITS as $v => $l)<option value="{{ $v }}" @selected($x['fit'] === $v)>{{ __($l) }}</option>@endforeach</select>
                        </div>
                        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="splash[slides][{{ $i }}][overlay]" value="0"><input type="checkbox" name="splash[slides][{{ $i }}][overlay]" value="1" @checked($x['overlay'])> {{ __('تعتيم الصورة تحت النص') }}</label>
                        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="splash[slides][{{ $i }}][logo]" value="0"><input type="checkbox" name="splash[slides][{{ $i }}][logo]" value="1" @checked($x['logo'])> {{ __('إظهار الشعار') }}</label>
                    </div>
                    @foreach (['title' => [__('العنوان'), 80], 'text' => [__('النص'), 200], 'cta' => [__('نص الزر'), 30]] as $k => [$label, $max])
                        <div>
                            <label class="label" for="sp-{{ $k }}-{{ $i }}">{{ $label }}</label>
                            <input id="sp-{{ $k }}-{{ $i }}" name="splash[slides][{{ $i }}][{{ $k }}]" value="{{ $x[$k] }}" maxlength="{{ $max }}" class="input" placeholder="{{ __('اختياري') }}">
                        </div>
                        <div>
                            <label class="label" for="sp-{{ $k }}-en-{{ $i }}">{{ $label }} ({{ __('بالإنجليزية') }})</label>
                            <input id="sp-{{ $k }}-en-{{ $i }}" name="splash[slides][{{ $i }}][{{ $k }}_en]" value="{{ $x[$k.'_en'] }}" maxlength="{{ $max }}" class="input" dir="ltr" placeholder="{{ __('اختياري') }}">
                        </div>
                    @endforeach
                    <div>
                        <label class="label" for="sp-product-{{ $i }}">{{ __('الزر يفتح منتجًا') }}</label>
                        <select id="sp-product-{{ $i }}" name="splash[slides][{{ $i }}][product]" class="input">
                            <option value="">{{ __('بلا منتج') }}</option>
                            @foreach ($products as $p)<option value="{{ $p['pid'] }}" @selected($x['product'] === $p['pid'])>{{ $p['name'] }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label" for="sp-link-{{ $i }}">{{ __('أو رابطًا') }}</label>
                        <input id="sp-link-{{ $i }}" name="splash[slides][{{ $i }}][link]" value="{{ $x['link'] }}" maxlength="300" class="input" dir="ltr" placeholder="https://…">
                    </div>
                    @if ($i > 0)
                        <label class="flex items-center gap-1.5 text-sm text-rose-600 sm:col-span-2"><input type="checkbox" name="splash[slides][{{ $i }}][remove]" value="1"> {{ __('حذف الصفحة') }}</label>
                    @endif
                </fieldset>
            </details>
        @endforeach
        <button type="button" class="btn btn-ghost text-sm" data-sp-add @if (count($sp['slides']) >= $L::SPLASH_MAX) hidden @endif>+ {{ __('إضافة صفحة') }}</button>
    </div>

    <div class="mt-4 grid gap-3 sm:grid-cols-2">
        <div>
            <label class="label" for="splash-seconds">{{ __('مدة كل صفحة') }}</label>
            <select id="splash-seconds" name="splash[seconds]" class="input">@foreach ($L::SPLASH_SECONDS as $s)<option value="{{ $s }}" @selected($sp['seconds'] === $s)>{{ $s === 0 ? __('حتى يغلقها الزائر') : ([2 => __('ثانيتان')][$s] ?? __(':n ثوانٍ', ['n' => $s])) }}</option>@endforeach</select>
        </div>
        <div>
            <label class="label" for="splash-every">{{ __('تظهر للزائر') }}</label>
            <select id="splash-every" name="splash[every]" class="input">@foreach ($L::SPLASH_EVERY as $k => $v)<option value="{{ $k }}" @selected($sp['every'] === $k)>{{ __($v) }}</option>@endforeach</select>
        </div>
        <fieldset>
            <legend class="label">{{ __('مقاس الشعار') }}</legend>
            <div class="flex flex-wrap gap-2">@foreach ($L::SPLASH_SIZES as $v => $l)<label class="chip"><input type="radio" name="splash[size]" value="{{ $v }}" class="sr-only" @checked($sp['size'] === $v)>{{ __($l) }}</label>@endforeach</div>
        </fieldset>
        <div class="space-y-2">
            @include('online-store-color-field', ['base' => 'splash', 'key' => 'bg', 'value' => $sp['bg'], 'label' => __('لون الخلفية'), 'default' => $spBg, 'auto' => __('لون المتجر')])
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="splash[skip]" value="0"><input type="checkbox" name="splash[skip]" value="1" @checked($sp['skip'])> {{ __('زر «تخطي»') }}</label>
        </div>
    </div>
</section>
<script>
    (() => {
        const card = document.querySelector('[data-splash-card]');
        const add = card.querySelector('[data-sp-add]');
        add.addEventListener('click', () => {
            const spare = card.querySelector('[data-sp-spare]');
            if (!spare) return;
            spare.hidden = false; spare.open = true; spare.removeAttribute('data-sp-spare');
            spare.querySelector('[data-sp-fields]').disabled = false;
            if (!card.querySelector('[data-sp-spare]')) add.hidden = true;
        });
    })();
</script>
