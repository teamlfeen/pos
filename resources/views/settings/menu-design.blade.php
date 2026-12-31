{{-- تصميم المنيو الإلكتروني (TAS-2963): قالب جاهز ثم تعديله، بمعاينة حية للجوال والكمبيوتر، للمنيو العام أو لفرع --}}
@php
    use App\Support\MenuDesign;
    use App\Support\CustomTheme;
    $d = $design;
    $locked = $branch && ! $custom;
    $sys = CustomTheme::DEFAULTS;
    $sysColor = ['bg' => 'background', 'card' => 'surface', 'text' => 'text', 'accent' => 'primary'];
    $seg = 'flex cursor-pointer items-center justify-center rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900';
    $opt = 'flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-800 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white';
@endphp
<x-layouts.app :title="__('تصميم المنيو')">
    <x-slot:subtitle>{{ __('اختر قالبًا ثم عدّل الغلاف والألوان والخطوط وشكل الأقسام والأصناف، وشاهد النتيجة مباشرة على الجوال والكمبيوتر.') }}</x-slot:subtitle>
    <x-slot:actions>
        @if ($branches->isNotEmpty())
            <form method="GET" class="flex items-center gap-2">
                <label class="sr-only" for="dBranch">{{ __('المنيو') }}</label>
                <select id="dBranch" name="branch" class="input !py-1.5" onchange="this.form.submit()" data-design-target>
                    <option value="default" @selected(! $branch)>{{ __('تصميم المنيو العام') }}</option>
                    @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($b->id === $branch?->id)>{{ $b->name }}</option>@endforeach
                </select>
            </form>
        @endif
        <a href="{{ route('menu-settings.index', $branch ? ['branch' => $branch->id] : []) }}" class="btn btn-ghost">{{ __('المنيو الإلكتروني') }}</a>
        @if ($preview)<a href="{{ $preview->menuUrl() }}" target="_blank" rel="noopener" class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('فتح المنيو') }} ↗</a>@endif
    </x-slot:actions>

    @if (! $preview)
        <div class="card text-center text-slate-500">{{ __('لا يوجد فرع نشاطه مطعم أو مقهى بعد. فعّل نشاط المطعم لفرع لتصمم منيوه.') }}</div>
    @else
    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_27rem]">
        <form method="POST" action="{{ route('menu-settings.design.save') }}" enctype="multipart/form-data" class="min-w-0 space-y-4" id="designForm" data-design-form>
            @csrf @method('PUT')
            <input type="hidden" name="branch" value="{{ $branch?->id ?? 'default' }}">

            @if ($branch)
                <section class="card space-y-3">
                    <h2 class="font-bold">{{ __('تصميم منيو «:b»', ['b' => $branch->name]) }}</h2>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label class="{{ $opt }}"><input type="radio" name="mode_follow" value="default" class="mt-1" @checked(! $custom) data-follow>
                            <span><b class="block">{{ __('يتبع تصميم المنيو العام') }}</b><span class="text-sm text-slate-500">{{ __('أي تعديل في التصميم العام يظهر في هذا الفرع.') }}</span></span></label>
                        <label class="{{ $opt }}"><input type="radio" name="mode_follow" value="custom" class="mt-1" @checked($custom) data-follow>
                            <span><b class="block">{{ __('تصميم خاص بالفرع') }}</b><span class="text-sm text-slate-500">{{ __('يبدأ من التصميم العام، وتعديله لا يغيّر الفروع الأخرى.') }}</span></span></label>
                    </div>
                </section>
            @elseif ($branches->count() > 1)
                <p class="rounded-xl border border-slate-200 px-4 py-3 text-sm text-slate-600 dark:border-slate-800 dark:text-slate-300">{{ __('يظهر هذا التصميم في منيو كل فرع ورموز طاولاته، إلا الفرع الذي له تصميم خاص. الفروع التي تتبعه: :b', ['b' => $following ? implode(__('، '), $following) : __('لا يوجد')]) }}</p>
            @endif

            <fieldset class="min-w-0 space-y-4 disabled:opacity-60" data-design-body @disabled($locked)>
                {{-- القوالب --}}
                <section class="card space-y-3">
                    <h2 class="font-bold">{{ __('القالب') }}</h2>
                    <p class="text-sm text-slate-500">{{ __('اختيار قالب يغيّر الألوان والخطوط والشكل، ويبقي صورة الغلاف ونصوصه. ثم عدّل ما تريد.') }}</p>
                    <div class="grid gap-3 sm:grid-cols-2 2xl:grid-cols-3" role="radiogroup">
                        @foreach (MenuDesign::TEMPLATES as $k => $name)
                            @php $pl = $presets[$k]['light']; $pd = $presets[$k]['dark']; @endphp
                            <label class="{{ $opt }}" data-template-card="{{ $k }}">
                                <input type="radio" name="template" required value="{{ $k }}" class="mt-1" @checked($d['template'] === $k) data-template>
                                <span class="min-w-0 flex-1">
                                    <span class="mb-2 flex gap-1" aria-hidden="true">
                                        @foreach (['bg', 'card', 'accent'] as $ck)<span class="size-5 rounded-full border border-slate-300 dark:border-slate-600" style="background: {{ ($presets[$k]['mode'] === 'dark' ? $pd : $pl)[$ck] ?? $sys[$presets[$k]['mode'] === 'dark' ? 'dark' : 'light'][$sysColor[$ck]] }}"></span>@endforeach
                                    </span>
                                    <b class="block">{{ __($name) }}</b>
                                    <span class="text-xs text-slate-500">{{ __(MenuDesign::TEMPLATE_HINTS[$k]) }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </section>

                {{-- الغلاف --}}
                <section class="card space-y-3">
                    <div class="flex items-center gap-3">
                        <h2 class="flex-1 font-bold">{{ __('الغلاف') }}</h2>
                        <input type="hidden" name="cover[on]" value="0">
                        <label class="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" name="cover[on]" value="1" @checked($d['cover']['on']) data-cover-on> {{ __('إظهار الغلاف') }}</label>
                    </div>
                    <div class="space-y-3" data-cover-fields>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="space-y-1.5">
                                <label class="label" for="cImage">{{ __('صورة الغلاف') }}</label>
                                @if ($media['image'])
                                    <div class="flex items-center gap-2" data-media="image"><img src="{{ $media['image'] }}" alt="" class="h-12 w-20 rounded-lg object-cover"><label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="cover_image_remove" value="1" data-remove="image"> {{ __('حذف') }}</label></div>
                                @endif
                                <input id="cImage" type="file" name="cover_image" accept="image/jpeg,image/png,image/webp" class="input" data-file="image" data-crop="1600x900,1600x600" data-crop-shape="rounded" data-crop-title="{{ __('قص صورة الغلاف') }}">
                                <p class="text-xs text-slate-500">{{ __('المقاس المقترح 1600×900 (أو شريط عريض 1600×600). بعد الاختيار تقصّها وتحرّكها داخل الإطار. JPG أو PNG أو WebP حتى :n ميجابايت.', ['n' => MenuDesign::IMAGE_KB / 1024]) }}</p>
                            </div>
                            <div class="space-y-1.5">
                                <label class="label" for="cVideo">{{ __('فيديو قصير (اختياري)') }}</label>
                                @if ($media['video'])
                                    <div class="flex items-center gap-2" data-media="video"><video src="{{ $media['video'] }}" muted class="h-12 w-20 rounded-lg object-cover"></video><label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="cover_video_remove" value="1" data-remove="video"> {{ __('حذف') }}</label></div>
                                @endif
                                <input id="cVideo" type="file" name="cover_video" accept="video/mp4,video/webm" class="input" data-file="video">
                                <p class="text-xs text-slate-500">{{ __('MP4 أو WebM حتى :n ميجابايت، يعمل بلا صوت ويتكرر. والصورة تظهر حتى يبدأ.', ['n' => MenuDesign::VIDEO_KB / 1024]) }}</p>
                            </div>
                        </div>
                        <div><span class="label">{{ __('شكل الغلاف') }}</span>
                            <div class="grid gap-2 sm:grid-cols-2">@foreach (MenuDesign::COVER_STYLES as $k => $n)<label class="{{ $seg }}"><input type="radio" name="cover[style]" value="{{ $k }}" class="sr-only" @checked($d['cover']['style'] === $k)>{{ __($n) }}</label>@endforeach</div>
                            <p class="mt-1 text-xs text-slate-500">{{ __('«على خلفية الصفحة» يعرض الاسم بخطه الزخرفي فوق الأصناف بلا صورة، مثل المنيو المطبوع.') }}</p></div>
                        <div class="flex flex-wrap gap-x-5 gap-y-2">
                            <input type="hidden" name="cover[logo]" value="0">
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="cover[logo]" value="1" @checked($d['cover']['logo'])> {{ __('الشعار في وسط الغلاف') }}</label>
                            <input type="hidden" name="cover[spaced]" value="0">
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="cover[spaced]" value="1" @checked($d['cover']['spaced'])> {{ __('العبارة في الغلاف بحروف متباعدة بين خطين') }}</label>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2" data-cover-look>
                            <div><span class="label">{{ __('إظهار الاسم') }}</span>
                                <div class="grid grid-cols-3 gap-2">@foreach (MenuDesign::COVER_NAMES as $k => $n)<label class="{{ $seg }}"><input type="radio" name="cover[name]" value="{{ $k }}" class="sr-only" @checked($d['cover']['name'] === $k)>{{ __(is_array($n) ? $n[0] : $n) }}</label>@endforeach</div></div>
                            <div><span class="label">{{ __('حجم الشعار') }}</span>
                                <div class="grid grid-cols-3 gap-2">@foreach (MenuDesign::LOGO_SIZES as $k => $n)<label class="{{ $seg }}"><input type="radio" name="cover[logo_size]" value="{{ $k }}" class="sr-only" @checked($d['cover']['logo_size'] === $k)>{{ __(is_array($n) ? $n[0] : $n) }}</label>@endforeach</div></div>
                            <div><span class="label">{{ __('إطار الشعار') }}</span>
                                <div class="grid grid-cols-3 gap-2">@foreach (MenuDesign::LOGO_FRAMES as $k => $n)<label class="{{ $seg }}"><input type="radio" name="cover[logo_frame]" value="{{ $k }}" class="sr-only" @checked($d['cover']['logo_frame'] === $k)>{{ __(is_array($n) ? $n[0] : $n) }}</label>@endforeach</div></div>
                            <div><span class="label">{{ __('محاذاة المحتوى') }}</span>
                                <div class="grid grid-cols-2 gap-2">@foreach (MenuDesign::COVER_ALIGNS as $k => $n)<label class="{{ $seg }}"><input type="radio" name="cover[align]" value="{{ $k }}" class="sr-only" @checked($d['cover']['align'] === $k)>{{ __(is_array($n) ? $n[0] : $n) }}</label>@endforeach</div></div>
                            <div><span class="label">{{ __('صورة الغلاف') }}</span>
                                <div class="grid grid-cols-2 gap-2">@foreach (MenuDesign::COVER_FITS as $k => $n)<label class="{{ $seg }}"><input type="radio" name="cover[fit]" value="{{ $k }}" class="sr-only" @checked($d['cover']['fit'] === $k)>{{ __(is_array($n) ? $n[0] : $n) }}</label>@endforeach</div></div>
                        </div>
                        <p class="text-xs text-slate-500">{{ __('«تلقائي» يخفي الاسم حين يظهر الشعار ولم تكتب اسمًا للغلاف، لأن الشعار يحمل الاسم غالبًا. و«بلا إطار» يعرض الشعار بنسبته الأصلية بلا خلفية ولا قص (يُفضّل PNG بخلفية شفافة).') }}</p>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div><label class="label" for="cTitle">{{ __('الاسم على الغلاف') }}</label><input id="cTitle" name="cover[title]" class="input" maxlength="{{ MenuDesign::TEXT_MAX }}" value="{{ $d['cover']['title'] }}" placeholder="{{ auth()->user()->establishment->displayBrand() }}"></div>
                            <div><label class="label" for="cTitleEn">{{ __('الاسم بالإنجليزية') }}</label><input id="cTitleEn" name="cover[title_en]" class="input" dir="ltr" maxlength="{{ MenuDesign::TEXT_MAX }}" value="{{ $d['cover']['title_en'] }}"></div>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div><span class="label">{{ __('ارتفاع الغلاف') }}</span>
                                <div class="grid grid-cols-3 gap-2">@foreach (MenuDesign::COVER_HEIGHTS as $k => [$n])<label class="{{ $seg }}"><input type="radio" name="cover[height]" required value="{{ $k }}" class="sr-only" @checked($d['cover']['height'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                            <div><label class="label" for="cOverlay">{{ __('تعتيم الصورة') }} <span class="tabular-nums text-slate-500" data-overlay-out>{{ $d['cover']['overlay'] }}%</span></label>
                                <input id="cOverlay" type="range" name="cover[overlay]" required min="0" max="80" step="10" value="{{ $d['cover']['overlay'] }}" class="w-full" oninput="this.form.querySelector('[data-overlay-out]').textContent = this.value + '%'"></div>
                        </div>
                    </div>
                </section>

                {{-- العبارة (TAS-3392): نصها ومكانها وشكلها، مستقلة عن الغلاف --}}
                <section class="card space-y-4" data-tagline-section>
                    <h2 class="font-bold">{{ __('العبارة') }}</h2>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label class="label" for="cLine">{{ __('العبارة') }}</label><input id="cLine" name="cover[tagline]" class="input" maxlength="{{ MenuDesign::TAGLINE_MAX }}" value="{{ $d['cover']['tagline'] }}" placeholder="{{ __('مثال: نكهات البيت منذ 1998') }}"></div>
                        <div><label class="label" for="cLineEn">{{ __('العبارة بالإنجليزية') }}</label><input id="cLineEn" name="cover[tagline_en]" class="input" dir="ltr" maxlength="{{ MenuDesign::TAGLINE_MAX }}" value="{{ $d['cover']['tagline_en'] }}"></div>
                    </div>
                    <div><span class="label">{{ __('مكان العبارة') }}</span>
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-5" data-tagline-pos>@foreach (MenuDesign::TAGLINE_POS as $k => $n)<label class="{{ $seg }} !px-2 text-center"><input type="radio" name="tagline[pos]" value="{{ $k }}" class="sr-only" @checked($d['tagline']['pos'] === $k)>{{ __($n) }}</label>@endforeach</div>
                        <p class="mt-1 text-xs text-slate-500">{{ __('«تلقائي» يضعها في الغلاف إن كان فيه شعار أو اسم أو صورة، وإلا شريطًا أعلى الصفحة. و«في الغلاف» تحتاج إظهار الغلاف.') }}</p></div>
                    <div class="grid gap-3 sm:grid-cols-2" data-tagline-look>
                        <div><span class="label">{{ __('شكل الشريط') }}</span>
                            <div class="grid grid-cols-2 gap-2">@foreach (MenuDesign::TAGLINE_STYLES as $k => $n)<label class="{{ $seg }} !px-2 text-center"><input type="radio" name="tagline[style]" value="{{ $k }}" class="sr-only" @checked($d['tagline']['style'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                        <div><span class="label">{{ __('عرض الشريط') }}</span>
                            <div class="grid grid-cols-2 gap-2">@foreach (MenuDesign::TAGLINE_SHAPES as $k => $n)<label class="{{ $seg }} !px-2 text-center"><input type="radio" name="tagline[shape]" value="{{ $k }}" class="sr-only" @checked($d['tagline']['shape'] === $k)>{{ __($n) }}</label>@endforeach</div>
                            <input type="hidden" name="tagline[icon]" value="0">
                            <label class="mt-3 flex items-center gap-2 text-sm"><input type="checkbox" name="tagline[icon]" value="1" @checked($d['tagline']['icon'])> {{ __('نجمة قبل العبارة') }}</label></div>
                    </div>
                </section>

                {{-- الألوان والخطوط --}}
                <section class="card space-y-4">
                    <h2 class="font-bold">{{ __('الألوان والخطوط') }}</h2>
                    <div><span class="label">{{ __('وضع العرض') }}</span>
                        <div class="grid gap-2 sm:grid-cols-3">@foreach (MenuDesign::MODES as $k => $n)<label class="{{ $seg }}"><input type="radio" name="mode" required value="{{ $k }}" class="sr-only" @checked($d['mode'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach (['light' => __('الوضع الفاتح'), 'dark' => __('الوضع الداكن')] as $m => $mLabel)
                            <div class="space-y-2 rounded-xl border border-slate-200 p-3 dark:border-slate-800" data-colors="{{ $m }}">
                                <b class="block text-sm">{{ $mLabel }}</b>
                                @foreach (MenuDesign::COLORS as $k => $cLabel)
                                    <div class="flex min-h-9 items-center gap-3 text-sm" data-color-field>
                                        <span class="min-w-24 flex-1 text-slate-600 dark:text-slate-300">{{ __($cLabel) }}</span>
                                        <label class="flex items-center gap-1.5"><input type="checkbox" name="{{ $m }}[{{ $k }}_on]" value="1" @checked($d[$m][$k]) data-color-on> {{ __('مخصص') }}</label>
                                        <input type="color" name="{{ $m }}[{{ $k }}]" value="{{ $d[$m][$k] ?? $sys[$m][$sysColor[$k]] }}" class="h-8 w-12 cursor-pointer rounded-lg border border-slate-300 bg-white p-0.5 dark:border-slate-600 dark:bg-slate-900" aria-label="{{ $mLabel }}: {{ __($cLabel) }}" data-color-input @if (! $d[$m][$k]) hidden @endif>
                                        <span class="w-12 text-xs text-slate-400" data-color-auto @if ($d[$m][$k]) hidden @endif>{{ __('تلقائي') }}</span>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                    <div class="hidden rounded-xl border border-amber-400 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-500/60 dark:bg-amber-500/10 dark:text-amber-200" role="status" data-contrast></div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label class="label" for="dFontTitle">{{ __('خط اسم المنيو') }}</label>
                            <select id="dFontTitle" name="font_title" class="input"><option value="">{{ __('مثل خط العناوين') }}</option>@foreach (MenuDesign::headFonts() as $k => [$n])<option value="{{ $k }}" @selected($d['font_title'] === $k)>{{ __($n) }}</option>@endforeach</select></div>
                        <div><label class="label" for="dFontHead">{{ __('خط العناوين') }}</label>
                            <select id="dFontHead" name="font_head" required class="input">@foreach (MenuDesign::headFonts() as $k => [$n])<option value="{{ $k }}" @selected($d['font_head'] === $k)>{{ __($n) }}</option>@endforeach</select></div>
                        <div><label class="label" for="dFont">{{ __('خط النص') }}</label>
                            <select id="dFont" name="font" required class="input">@foreach (CustomTheme::FONTS as $k => [$n])<option value="{{ $k }}" @selected($d['font'] === $k)>{{ __($n) }}</option>@endforeach</select></div>
                        <div><span class="label">{{ __('زوايا البطاقات') }}</span>
                            <div class="grid grid-cols-5 gap-1.5">@foreach (MenuDesign::RADII as $k => [$n])<label class="{{ $seg }} !px-1"><input type="radio" name="radius" required value="{{ $k }}" class="sr-only" @checked($d['radius'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                        <div><span class="label">{{ __('ظل البطاقات') }}</span>
                            <div class="grid grid-cols-3 gap-1.5">@foreach (MenuDesign::SHADOWS as $k => [$n])<label class="{{ $seg }}"><input type="radio" name="shadow" required value="{{ $k }}" class="sr-only" @checked($d['shadow'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                    </div>
                </section>

                {{-- الأزرار والحقول (TAS-3392): مثل تصميم المتجر الإلكتروني --}}
                <section class="card space-y-4" data-ui-section>
                    <h2 class="font-bold">{{ __('الأزرار والحقول') }}</h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div><span class="label">{{ __('شكل الأزرار') }}</span>
                            <div class="grid grid-cols-3 gap-2">@foreach (MenuDesign::BUTTON_SHAPES as $k => $n)<label class="{{ $seg }} !px-2 text-center"><input type="radio" name="ui[buttons]" value="{{ $k }}" class="sr-only" @checked($d['ui']['buttons'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                        <div><span class="label">{{ __('نمط الأزرار الأساسية') }}</span>
                            <div class="grid grid-cols-3 gap-2">@foreach (MenuDesign::BUTTON_STYLES as $k => $n)<label class="{{ $seg }} !px-2 text-center"><input type="radio" name="ui[btn_style]" value="{{ $k }}" class="sr-only" @checked($d['ui']['btn_style'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                        <div><span class="label">{{ __('شرائح الأقسام') }}</span>
                            <div class="grid grid-cols-3 gap-2">@foreach (MenuDesign::CHIP_STYLES as $k => $n)<label class="{{ $seg }} !px-2 text-center"><input type="radio" name="ui[chips]" value="{{ $k }}" class="sr-only" @checked($d['ui']['chips'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                        <div><span class="label">{{ __('حقول الإدخال (الجوال والاسم ورمز التحقق)') }}</span>
                            <div class="grid grid-cols-3 gap-2">@foreach (MenuDesign::FIELD_STYLES as $k => $n)<label class="{{ $seg }} !px-2 text-center"><input type="radio" name="ui[fields]" value="{{ $k }}" class="sr-only" @checked($d['ui']['fields'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                        <div class="sm:col-span-2"><span class="label">{{ __('زر اللغة') }}</span>
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">@foreach (MenuDesign::LANG_STYLES as $k => $n)<label class="{{ $seg }} !px-2 text-center"><input type="radio" name="ui[lang]" value="{{ $k }}" class="sr-only" @checked($d['ui']['lang'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                    </div>
                    <p class="text-xs text-slate-500">{{ __('زر السلة العائم يبقى بلون العلامة ليبقى واضحًا. وزر الدخول يظهر في الشريط العلوي حين تختاره في «الشريط العلوي» ويكون حساب العميل مفعّلًا.') }}</p>
                </section>

                {{-- شكل الأقسام والأصناف --}}
                <section class="card space-y-4">
                    <h2 class="font-bold">{{ __('شكل الأقسام والأصناف') }}</h2>
                    <div><span class="label">{{ __('الأقسام') }}</span>
                        <div class="grid gap-2 sm:grid-cols-3">@foreach (MenuDesign::CATS as $k => $n)<label class="{{ $seg }}"><input type="radio" name="cats" required value="{{ $k }}" class="sr-only" @checked($d['cats'] === $k)>{{ __($n) }}</label>@endforeach</div>
                        <p class="mt-1 text-xs text-slate-500">{{ __('القائمة الجانبية تظهر على الشاشات الواسعة، وعلى الجوال شرائح أعلى القائمة.') }}</p></div>
                    <div><span class="label">{{ __('الصنف') }}</span>
                        <div class="grid gap-2 sm:grid-cols-2 2xl:grid-cols-4">@foreach (MenuDesign::ITEMS as $k => $n)<label class="{{ $seg }}"><input type="radio" name="items" required value="{{ $k }}" class="sr-only" @checked($d['items'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <fieldset class="space-y-1.5"><legend class="label">{{ __('يظهر على الصنف') }}</legend>
                            @foreach (MenuDesign::SHOW as $k => $n)<input type="hidden" name="show[{{ $k }}]" value="0"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="show[{{ $k }}]" value="1" @checked($d['show'][$k])> {{ __($n) }}</label>@endforeach
                        </fieldset>
                        <fieldset class="space-y-1.5"><legend class="label">{{ __('الشارات') }}</legend>
                            @foreach (MenuDesign::BADGES as $k => $n)<input type="hidden" name="badges[{{ $k }}]" value="0"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="badges[{{ $k }}]" value="1" @checked($d['badges'][$k])> {{ __($n) }}</label>@endforeach
                            <p class="text-xs text-slate-500">{{ __('«جديد» و«حار» وغيرهما من وسوم الصنف في صفحته، و«الأكثر طلبًا» من مبيعات الفرع تلقائيًا.') }}</p>
                        </fieldset>
                    </div>
                    {{-- نص سطر العملة أسفل المنيو (TAS-3680): الفارغ يعرض النص التلقائي حسب الضريبة --}}
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div><label class="label" for="pnText">{{ __('نص سطر العملة') }}</label><input id="pnText" name="price_note[text]" class="input" maxlength="{{ MenuDesign::PRICE_NOTE_MAX }}" value="{{ $d['price_note']['text'] }}" placeholder="{{ $priceNoteAuto['ar'] }}"></div>
                        <div><label class="label" for="pnTextEn">{{ __('نص سطر العملة بالإنجليزية') }}</label><input id="pnTextEn" name="price_note[text_en]" class="input" dir="ltr" maxlength="{{ MenuDesign::PRICE_NOTE_MAX }}" value="{{ $d['price_note']['text_en'] }}" placeholder="{{ $priceNoteAuto['en'] }}"></div>
                        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('يظهر أسفل المنيو عند تفعيل «سطر العملة والضريبة أسفل المنيو». اتركه فارغًا ليظهر النص التلقائي حسب تسجيلك في ضريبة القيمة المضافة.') }}</p>
                    </div>
                </section>

                {{-- المنيو الإبداعي (TAS-2973): صورة الصنف وشارة السعر --}}
                <section class="card space-y-4">
                    <h2 class="font-bold">{{ __('صورة الصنف والسعر') }}</h2>
                    <div><span class="label">{{ __('إطار الصورة') }}</span>
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">@foreach (MenuDesign::FRAMES as $k => $n)<label class="{{ $seg }} flex-col gap-1.5"><input type="radio" name="art[frame]" value="{{ $k }}" class="sr-only" @checked($d['art']['frame'] === $k)><span @class(['block border-2 border-current opacity-70', 'h-8 w-7' => $k !== 'circle', 'size-7 rounded-full' => $k === 'circle', 'rounded-t-full rounded-b-md' => $k === 'arch', 'rounded-lg' => $k === 'rounded']) aria-hidden="true"></span>{{ __($n) }}</label>@endforeach</div></div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div><span class="label">{{ __('شكل السعر') }}</span>
                            <div class="grid grid-cols-2 gap-2">@foreach (MenuDesign::PRICES as $k => $n)<label class="{{ $seg }}"><input type="radio" name="art[price]" value="{{ $k }}" class="sr-only" @checked($d['art']['price'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                        <div><span class="label">{{ __('مكان السعر') }}</span>
                            <div class="grid grid-cols-2 gap-2">@foreach (MenuDesign::PRICE_POS as $k => $n)<label class="{{ $seg }}"><input type="radio" name="art[price_pos]" value="{{ $k }}" class="sr-only" @checked($d['art']['price_pos'] === $k) @if (in_array($k, ['start', 'end'], true)) data-price-corner @endif>{{ __($n) }}</label>@endforeach</div>
                            <p class="mt-1 text-xs text-slate-500" data-price-corner-note>{{ __('زاوية الصورة للأشكال (وردة، دائرة، شريط). والسعر النصي فيها يبقى مقابل زر الإضافة.') }}</p></div>
                        {{-- حجم السعر وعملته (TAS-3638) --}}
                        <div><span class="label">{{ __('حجم السعر') }}</span>
                            <div class="grid grid-cols-3 gap-2">@foreach (MenuDesign::PRICE_SIZES as $k => $n)<label class="{{ $seg }} text-center"><input type="radio" name="art[price_size]" value="{{ $k }}" class="sr-only" @checked($d['art']['price_size'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                        <div><span class="label">{{ __('العملة') }}</span>
                            <div class="grid grid-cols-3 gap-2">@foreach (MenuDesign::PRICE_CURRENCY as $k => $n)<label class="{{ $seg }} !px-1 text-center text-xs"><input type="radio" name="art[price_cur]" value="{{ $k }}" class="sr-only" @checked($d['art']['price_cur'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                    </div>
                    <div><span class="label">{{ __('البطاقة') }}</span>
                        <div class="grid gap-2 sm:grid-cols-2">@foreach (MenuDesign::CARD_STYLES as $k => $n)<label class="{{ $seg }}"><input type="radio" name="art[card]" value="{{ $k }}" class="sr-only" @checked($d['art']['card'] === $k)>{{ __($n) }}</label>@endforeach</div>
                        <p class="mt-1 text-xs text-slate-500">{{ __('الإطار والشارة والبطاقة تظهر حين يكون شكل الصنف «بطاقة بصورة» أو «صورة كبيرة».') }}</p></div>
                    {{-- بطاقة الصنف (TAS-3166) --}}
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div><span class="label">{{ __('صورة البطاقة') }}</span>
                            <div class="grid grid-cols-2 gap-2">@foreach (MenuDesign::CARD_IMAGES as $k => $n)<label class="{{ $seg }} !px-2 text-center"><input type="radio" name="art[image]" value="{{ $k }}" class="sr-only" @checked($d['art']['image'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                        <div><span class="label">{{ __('زر الإضافة') }}</span>
                            <div class="grid grid-cols-2 gap-2">@foreach (MenuDesign::ADD_POS as $k => $n)<label class="{{ $seg }} !px-2 text-center"><input type="radio" name="art[add_pos]" value="{{ $k }}" class="sr-only" @checked($d['art']['add_pos'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                    </div>
                    <fieldset class="space-y-1.5">
                        @foreach (['name2' => __('الاسم بالإنجليزية تحت الاسم العربي (والعكس في المنيو الإنجليزي)'), 'icons' => __('أيقونة الصنف بجانب اسمه'), 'strokes' => __('لمسات زخرفية صغيرة حول الصور')] as $k => $n)
                            <input type="hidden" name="art[{{ $k }}]" value="0"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="art[{{ $k }}]" value="1" @checked($d['art'][$k])> {{ $n }}</label>
                        @endforeach
                        <p class="text-xs text-slate-500">{!! __('تختار أيقونة كل صنف من نافذته في :link (قسم «قائمة الطعام»).', ['link' => '<a class="underline" href="'.e(route('products')).'">'.e(__('المنتجات')).'</a>']) !!}</p>
                    </fieldset>
                </section>

                {{-- الخلفية والزخارف --}}
                <section class="card space-y-4">
                    <h2 class="font-bold">{{ __('الخلفية والزخارف') }}</h2>
                    <div><span class="label">{{ __('خلفية الصفحة') }}</span>
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">@foreach (MenuDesign::BACKGROUNDS as $k => $n)<label class="{{ $seg }}"><input type="radio" name="bg[kind]" value="{{ $k }}" class="sr-only" @checked($d['bg']['kind'] === $k) data-bg-kind>{{ __($n) }}</label>@endforeach</div></div>
                    <div class="space-y-1.5" data-bg-image>
                        <label class="label" for="bgImage">{{ __('صورة الخلفية') }}</label>
                        @if ($media['bg'])
                            <div class="flex items-center gap-2"><img src="{{ $media['bg'] }}" alt="" class="h-12 w-20 rounded-lg object-cover"><label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="bg_image_remove" value="1"> {{ __('حذف') }}</label></div>
                        @endif
                        <input id="bgImage" type="file" name="bg_image" accept="image/jpeg,image/png,image/webp" class="input" data-file="bg" data-crop="1080x1920,1920x1080" data-crop-title="{{ __('قص صورة الخلفية') }}">
                        <p class="text-xs text-slate-500">{{ __('المقاس المقترح 1080×1920 للجوال أو 1920×1080 للكمبيوتر. تظهر خلف المنيو بطبقة من لون الخلفية حتى يبقى النص واضحًا.') }}</p>
                    </div>
                    <div><span class="label">{{ __('زخرفة أعلى المنيو') }}</span>
                        <div class="grid grid-cols-4 gap-2 sm:grid-cols-8">@foreach (\App\Support\MenuArt::TOP as $k => $v)<label class="{{ $seg }} h-14 flex-col !px-1 text-xs" title="{{ __($v[0]) }}"><input type="radio" name="decor[top]" value="{{ $k }}" class="sr-only" @checked($d['decor']['top'] === $k)>@if ($k === 'none'){{ __($v[0]) }}@else{{ \App\Support\MenuArt::top($k, 'h-6 w-full') }}<span class="sr-only">{{ __($v[0]) }}</span>@endif</label>@endforeach</div></div>
                    <div><span class="label">{{ __('زخرفة أسفل الصفحة') }}</span>
                        <div class="grid grid-cols-3 gap-2 sm:grid-cols-6">@foreach (\App\Support\MenuArt::BOTTOM as $k => $n)<label class="{{ $seg }} !px-1 text-xs"><input type="radio" name="decor[bottom]" value="{{ $k }}" class="sr-only" @checked($d['decor']['bottom'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                </section>

                {{-- شريط المزايا --}}
                <section class="card space-y-3">
                    <div class="flex items-center gap-3">
                        <h2 class="flex-1 font-bold">{{ __('شريط المزايا') }}</h2>
                        <input type="hidden" name="features[on]" value="0">
                        <label class="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" name="features[on]" value="1" @checked($d['features']['on']) data-features-on> {{ __('إظهار الشريط') }}</label>
                    </div>
                    <p class="text-sm text-slate-500">{{ __('حتى :n مزايا لكل منها أيقونة ونص قصير، مثل «محضّر منزليًا» أو «توصيل سريع». الميزة بلا نص لا تظهر.', ['n' => MenuDesign::FEATURES_MAX]) }}</p>
                    <div class="space-y-2" data-features>
                        @for ($i = 0; $i < MenuDesign::FEATURES_MAX; $i++)
                            @php $fi = $d['features']['items'][$i] ?? ['icon' => 'star', 'text' => null, 'text_en' => null, 'image' => null]; $fImg = MenuDesign::mediaUrl($fi['image'] ?? null); @endphp
                            <div class="grid grid-cols-[auto_minmax(0,1fr)] items-center gap-2 sm:grid-cols-[auto_9rem_minmax(0,1fr)_minmax(0,1fr)]" data-feature>
                                <button type="button" class="relative grid size-9 place-items-center overflow-hidden rounded-lg border border-slate-200 hover:border-slate-400 focus-visible:ring-2 dark:border-slate-700 dark:hover:border-slate-500" data-icon-pick aria-label="{{ __('اختر أيقونة الميزة :n', ['n' => $i + 1]) }}" title="{{ __('اختر الأيقونة') }}"><span data-feature-ico>{{ \App\Support\MenuArt::icon($fi['icon'], 'size-5') }}</span><img src="{{ $fImg }}" alt="" class="absolute inset-0 size-full bg-white object-contain p-0.5 dark:bg-slate-900" data-feature-img @if (! $fImg) hidden @endif></button>
                                <select name="features[items][{{ $i }}][icon]" class="input" aria-label="{{ __('أيقونة الميزة :n', ['n' => $i + 1]) }}" data-feature-icon>@foreach (\App\Support\MenuArt::ICONS as $k => [$n])<option value="{{ $k }}" @selected($fi['icon'] === $k)>{{ __($n) }}</option>@endforeach @if (\App\Support\IconLibrary::has($fi['icon']))<option value="{{ $fi['icon'] }}" selected>{{ \App\Support\IconLibrary::name($fi['icon']) }}</option>@endif</select>
                                <input name="features[items][{{ $i }}][text]" class="input max-sm:col-span-2" maxlength="{{ MenuDesign::FEATURE_MAX }}" value="{{ $fi['text'] }}" placeholder="{{ __('الميزة :n', ['n' => $i + 1]) }}" aria-label="{{ __('نص الميزة :n', ['n' => $i + 1]) }}">
                                <input name="features[items][{{ $i }}][text_en]" class="input max-sm:col-span-2" dir="ltr" maxlength="{{ MenuDesign::FEATURE_MAX }}" value="{{ $fi['text_en'] }}" placeholder="{{ __('بالإنجليزية') }}" aria-label="{{ __('نص الميزة :n بالإنجليزية', ['n' => $i + 1]) }}">
                                <div class="col-span-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs sm:col-span-3 sm:col-start-2">
                                    <input type="hidden" name="features[items][{{ $i }}][image]" value="{{ $fi['image'] ?? '' }}">
                                    <label class="btn btn-ghost !px-2.5 !py-1 text-xs"><input type="file" name="features_image[{{ $i }}]" accept="image/jpeg,image/png,image/webp" class="sr-only" data-feature-file data-crop="256x256" data-crop-shape="rounded" data-crop-clear="auto" data-crop-contain data-crop-title="{{ __('صورة الميزة :n', ['n' => $i + 1]) }}">{{ __('صورة بدل الأيقونة') }}</label>
                                    <label class="flex items-center gap-1.5" @if (! $fImg) hidden @endif data-feature-remove><input type="checkbox" name="features_image_remove[{{ $i }}]" value="1"> {{ __('حذف الصورة') }}</label>
                                </div>
                            </div>
                        @endfor
                    </div>
                    <p class="text-xs text-slate-500">{{ __('الصورة مربعة 256×256 وتُزال خلفيتها تلقائيًا، فتظهر مكان الأيقونة.') }}</p>
                    {{-- تنسيق الشريط (TAS-3123) --}}
                    @php $fs = $d['features']['style']; @endphp
                    <div class="space-y-3 border-t border-slate-200 pt-3 dark:border-slate-800" data-features-style>
                        <h3 class="text-sm font-bold">{{ __('تنسيق الشريط') }}</h3>
                        <div><span class="label">{{ __('شكل الشريط') }}</span>
                            @php $ftThumb = ['tint' => 'border-current/25 bg-current/15', 'color' => 'border-transparent bg-current/40', 'border' => 'border-current/60', 'none' => 'border-transparent']; @endphp
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">@foreach (MenuDesign::FEATURE_BG as $k => $n)<label class="{{ $seg }} flex-col gap-1.5 !px-2 text-center text-xs"><input type="radio" name="features[style][bg]" value="{{ $k }}" class="sr-only" @checked($fs['bg'] === $k) data-ft-bg><span class="flex h-6 w-16 items-center justify-around rounded-full border px-1.5 {{ $ftThumb[$k] }}" aria-hidden="true">@for ($j = 0; $j < 3; $j++)<span class="size-2 rounded-full bg-current"></span>@endfor</span>{{ __($n) }}</label>@endforeach</div>
                            <div class="mt-2 flex items-center gap-3 text-sm" data-ft-bg-color @if ($fs['bg'] !== 'color') hidden @endif>
                                <label for="ftBg" class="text-slate-600 dark:text-slate-300">{{ __('لون الخلفية') }}</label>
                                <input id="ftBg" type="color" name="features[style][bg_color]" value="{{ $fs['bg_color'] ?? '#ffffff' }}" class="h-8 w-12 cursor-pointer rounded-lg border border-slate-300 bg-white p-0.5 dark:border-slate-600 dark:bg-slate-900">
                            </div></div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div><span class="label">{{ __('الزوايا') }}</span>
                                <div class="grid grid-cols-3 gap-2">@foreach (MenuDesign::FEATURE_SHAPES as $k => $n)<label class="{{ $seg }} !px-1 text-xs"><input type="radio" name="features[style][shape]" value="{{ $k }}" class="sr-only" @checked($fs['shape'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                            <div><span class="label">{{ __('حجم الأيقونة') }}</span>
                                <div class="grid grid-cols-3 gap-2">@foreach (MenuDesign::FEATURE_ICON_SIZES as $k => [$n])<label class="{{ $seg }} !px-1 text-xs"><input type="radio" name="features[style][icon_size]" value="{{ $k }}" class="sr-only" @checked($fs['icon_size'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div><label class="label" for="ftRow">{{ __('عدد المزايا في الصف') }}</label>
                                <select id="ftRow" name="features[style][per_row]" class="input">@foreach (MenuDesign::FEATURE_ROWS as $k => $n)<option value="{{ $k }}" @selected($fs['per_row'] === (string) $k)>{{ __($n) }}</option>@endforeach</select></div>
                            <div class="flex items-end"><input type="hidden" name="features[style][dividers]" value="0">
                                <label class="flex min-h-10 items-center gap-2 text-sm"><input type="checkbox" name="features[style][dividers]" value="1" @checked($fs['dividers'])> {{ __('فواصل بين المزايا') }}</label></div>
                        </div>
                        <div class="grid gap-x-4 gap-y-2 sm:grid-cols-2">
                            @foreach (['icon_color' => 'لون الأيقونات', 'text_color' => 'لون النص'] as $k => $cLabel)
                                <div class="flex min-h-9 items-center gap-3 text-sm" data-color-field>
                                    <span class="min-w-24 flex-1 text-slate-600 dark:text-slate-300">{{ __($cLabel) }}</span>
                                    <label class="flex items-center gap-1.5"><input type="checkbox" name="features[style][{{ $k }}_on]" value="1" @checked($fs[$k]) data-color-on> {{ __('مخصص') }}</label>
                                    <input type="color" name="features[style][{{ $k }}]" value="{{ $fs[$k] ?? '#18181b' }}" class="h-8 w-12 cursor-pointer rounded-lg border border-slate-300 bg-white p-0.5 dark:border-slate-600 dark:bg-slate-900" aria-label="{{ __($cLabel) }}" data-color-input @if (! $fs[$k]) hidden @endif>
                                    <span class="w-12 text-xs text-slate-400" data-color-auto @if ($fs[$k]) hidden @endif>{{ __('تلقائي') }}</span>
                                </div>
                            @endforeach
                        </div>
                        <div><span class="label">{{ __('موضع الشريط') }}</span>
                            <div class="flex flex-wrap gap-2"><button type="button" class="btn btn-ghost !py-1.5 text-sm" data-ft-pos="top">{{ __('أعلى المنيو') }}</button><button type="button" class="btn btn-ghost !py-1.5 text-sm" data-ft-pos="bottom">{{ __('أسفل المنيو') }}</button></div>
                            <p class="mt-1 text-xs text-slate-500">{{ __('أو رتّبه بين الأقسام من «ترتيب الصفحة».') }}</p></div>
                        <p class="text-xs text-slate-500">{{ __('الألوان المخصصة تُطبَّق في الوضعين الفاتح والداكن، وبلا اختيار تتبع ألوان المنيو.') }}</p>
                    </div>
                </section>

                {{-- شكل الصفحة والشريط العلوي والتبويبات (TAS-3157، ووسّعته TAS-3166) --}}
                @php
                    // معاينة مصغرة لكل نمط: رأس، ثم شكل الأصناف
                    $thumbs = [
                        'page' => '<rect x="4" y="4" width="32" height="6" rx="1.5"/><rect x="4" y="14" width="22" height="3" rx="1"/><rect x="28" y="13" width="8" height="8" rx="1.5"/><rect x="4" y="25" width="22" height="3" rx="1"/><rect x="28" y="24" width="8" height="8" rx="1.5"/><rect x="4" y="36" width="22" height="3" rx="1"/><rect x="28" y="35" width="8" height="8" rx="1.5"/>',
                        'app' => '<rect x="4" y="4" width="32" height="6" rx="1.5"/><rect x="4" y="13" width="9" height="9" rx="2"/><rect x="15.5" y="13" width="9" height="9" rx="2"/><rect x="27" y="13" width="9" height="9" rx="2"/><rect x="4" y="25" width="15" height="14" rx="2"/><rect x="21" y="25" width="15" height="14" rx="2"/><rect x="0" y="48" width="40" height="8"/>',
                        'grid' => '<rect x="4" y="4" width="32" height="5" rx="1.5"/><rect x="4" y="12" width="15" height="15" rx="2"/><rect x="21" y="12" width="15" height="15" rx="2"/><rect x="4" y="30" width="15" height="15" rx="2"/><rect x="21" y="30" width="15" height="15" rx="2"/>',
                        'compact' => '<rect x="4" y="4" width="32" height="5" rx="1.5"/>'.collect(range(0, 6))->map(fn ($i) => '<rect x="4" y="'.(13 + $i * 6).'" width="4" height="4" rx="1"/><rect x="10" y="'.(14 + $i * 6).'" width="18" height="2" rx="1"/><rect x="31" y="'.(14 + $i * 6).'" width="5" height="2" rx="1"/>')->implode(''),
                        'cards' => '<rect x="4" y="4" width="32" height="5" rx="1.5"/><rect x="4" y="13" width="12" height="3" rx="1"/><rect x="4" y="18" width="14" height="12" rx="2"/><rect x="20" y="18" width="14" height="12" rx="2"/><rect x="36" y="18" width="6" height="12" rx="2"/><rect x="4" y="34" width="12" height="3" rx="1"/><rect x="4" y="39" width="14" height="12" rx="2"/><rect x="20" y="39" width="14" height="12" rx="2"/><rect x="36" y="39" width="6" height="12" rx="2"/>',
                        'magazine' => '<rect x="4" y="4" width="32" height="5" rx="1.5"/><rect x="4" y="12" width="18" height="14" rx="2"/><rect x="25" y="14" width="11" height="3" rx="1"/><rect x="25" y="19" width="9" height="2" rx="1"/><rect x="18" y="30" width="18" height="14" rx="2"/><rect x="4" y="32" width="11" height="3" rx="1"/><rect x="4" y="37" width="9" height="2" rx="1"/>',
                    ];
                @endphp
                <section class="card space-y-5" data-layout-box>
                    <h2 class="font-bold">{{ __('شكل الصفحة والتنقل') }}</h2>
                    <div><span class="label">{{ __('شكل الصفحة') }}</span>
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                            @foreach (MenuDesign::LAYOUTS as $k => $n)
                                <label class="flex cursor-pointer flex-col items-center gap-1.5 rounded-xl border border-slate-200 p-2.5 text-center text-sm has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white" title="{{ __(MenuDesign::LAYOUT_HINTS[$k]) }}">
                                    <input type="radio" name="layout" value="{{ $k }}" class="sr-only" @checked($d['layout'] === $k) data-layout>
                                    <svg viewBox="0 0 40 56" class="h-16 w-12 rounded-md border border-slate-200 fill-slate-300 dark:border-slate-700 dark:fill-slate-600" aria-hidden="true">{!! $thumbs[$k] !!}</svg>
                                    <span class="font-semibold leading-tight">{{ __($n) }}</span>
                                    <span class="text-[11px] leading-snug text-slate-500">{{ __(MenuDesign::LAYOUT_HINTS[$k]) }}</span>
                                </label>
                            @endforeach
                        </div>
                        <p class="mt-1 text-xs text-slate-500">{{ __('اختيار النمط يضبط شكل الأصناف والأقسام وبطاقة الصنف، ويمكنك تغييرها بعده.') }}</p></div>

                    <div class="grid gap-5 lg:grid-cols-2">
                        <div><span class="label">{{ __('الشريط العلوي') }}</span>
                            <input type="hidden" name="header[set]" value="1">
                            <ol class="space-y-1.5" data-sortable="header">
                                @foreach ([...$d['header']['items'], ...array_diff(array_keys(MenuDesign::HEADER_ITEMS), $d['header']['items'])] as $k)
                                    <li class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-1.5 text-sm dark:border-slate-700" data-sort-item="{{ $k }}">
                                        <label class="flex flex-1 items-center gap-2"><input type="checkbox" name="header[items][]" value="{{ $k }}" class="size-4" @checked(in_array($k, $d['header']['items'], true))>{{ __(MenuDesign::HEADER_ITEMS[$k]) }}</label>
                                        <button type="button" class="grid size-7 place-items-center rounded-lg hover:bg-slate-100 disabled:opacity-30 dark:hover:bg-slate-800" data-sort-move="-1" aria-label="{{ __('تحريك :b للأعلى', ['b' => __(MenuDesign::HEADER_ITEMS[$k])]) }}">↑</button>
                                        <button type="button" class="grid size-7 place-items-center rounded-lg hover:bg-slate-100 disabled:opacity-30 dark:hover:bg-slate-800" data-sort-move="1" aria-label="{{ __('تحريك :b للأسفل', ['b' => __(MenuDesign::HEADER_ITEMS[$k])]) }}">↓</button>
                                    </li>
                                @endforeach
                            </ol>
                            <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4" data-header-style>@foreach (MenuDesign::HEADER_STYLES as $k => $n)<label class="{{ $seg }} !px-2 text-center"><input type="radio" name="header[style]" value="{{ $k }}" class="sr-only" @checked($d['header']['style'] === $k)>{{ __($n) }}</label>@endforeach</div>
                            <div class="mt-2 flex flex-wrap items-center gap-x-5 gap-y-2 rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-800" data-header-custom @if ($d['header']['style'] !== 'custom') hidden @endif>
                                <label class="flex items-center gap-2">{{ __('الخلفية') }} <input type="color" name="header[bg]" value="{{ $d['header']['bg'] ?? '#1e5aa0' }}" class="h-8 w-12 cursor-pointer rounded-lg border border-slate-300 bg-white p-0.5 dark:border-slate-600 dark:bg-slate-900"></label>
                                <label class="flex items-center gap-2"><input type="checkbox" name="header[text_on]" value="1" @checked($d['header']['text'])> {{ __('لون النص') }}</label>
                                <input type="color" name="header[text]" value="{{ $d['header']['text'] ?? '#ffffff' }}" class="h-8 w-12 cursor-pointer rounded-lg border border-slate-300 bg-white p-0.5 dark:border-slate-600 dark:bg-slate-900" aria-label="{{ __('لون نص الشريط') }}">
                                <span class="text-xs text-slate-500">{{ __('بلا لون للنص يُختار الأبيض أو الأسود حسب الخلفية.') }}</span>
                            </div>
                            <span class="label mt-3">{{ __('إطار الشعار في الشريط') }}</span>
                            <div class="grid gap-2 sm:grid-cols-3" data-header-logo-frame>@foreach (MenuDesign::HEADER_LOGO_FRAMES as $k => $n)<label class="{{ $seg }} !px-2 text-center"><input type="radio" name="header[logo_frame]" value="{{ $k }}" class="sr-only" @checked($d['header']['logo_frame'] === $k)>{{ __($n) }}</label>@endforeach</div>
                            <p class="mt-1 text-xs text-slate-500">{{ __('الترتيب من بداية الشريط. طريقة الطلب والسلة تظهران حين يكون الطلب مفعّلًا في الفرع، والنقاط في نمط تطبيقات الطلب فقط، و«شفاف فوق الغلاف» يحتاج غلافًا بصورة أو لون.') }}</p></div>

                        <div><span class="label">{{ __('التبويبات السفلية') }}</span>
                            <ol class="space-y-1.5" data-sortable="tabs">
                                @foreach ([...$d['tabs'], ...array_diff(array_keys(MenuDesign::TABS), $d['tabs'])] as $k)
                                    <li class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-1.5 text-sm dark:border-slate-700" data-sort-item="{{ $k }}">
                                        @if ($k === 'home')<input type="hidden" name="tabs[]" value="home">@endif
                                        <label class="flex flex-1 items-center gap-2"><input type="checkbox" @if ($k !== 'home') name="tabs[]" @endif value="{{ $k }}" class="size-4" @checked(in_array($k, $d['tabs'], true)) @disabled($k === 'home')>{{ __(MenuDesign::TABS[$k]) }}</label>
                                        <select name="tab_icons[{{ $k }}]" class="hidden" data-tab-icon data-tab-name="{{ __(MenuDesign::TABS[$k]) }}"><option value="{{ $d['tab_icons'][$k] }}" selected>{{ $d['tab_icons'][$k] }}</option></select>
                                        <button type="button" class="grid size-8 place-items-center rounded-lg border border-slate-200 hover:border-slate-400 dark:border-slate-700" data-tab-icon-pick aria-label="{{ __('أيقونة :t', ['t' => __(MenuDesign::TABS[$k])]) }}"><span data-tab-ico>{{ \App\Support\MenuArt::icon($d['tab_icons'][$k], 'size-5') }}</span></button>
                                        <button type="button" class="grid size-7 place-items-center rounded-lg hover:bg-slate-100 disabled:opacity-30 dark:hover:bg-slate-800" data-sort-move="-1" aria-label="{{ __('تحريك :b للأعلى', ['b' => __(MenuDesign::TABS[$k])]) }}">↑</button>
                                        <button type="button" class="grid size-7 place-items-center rounded-lg hover:bg-slate-100 disabled:opacity-30 dark:hover:bg-slate-800" data-sort-move="1" aria-label="{{ __('تحريك :b للأسفل', ['b' => __(MenuDesign::TABS[$k])]) }}">↓</button>
                                    </li>
                                @endforeach
                            </ol>
                            <div class="mt-2 grid gap-2 sm:grid-cols-3">@foreach (MenuDesign::TABS_STYLES as $k => $n)<label class="{{ $seg }} !px-2 text-center"><input type="radio" name="tabs_style" value="{{ $k }}" class="sr-only" @checked($d['tabs_style'] === $k)>{{ __($n) }}</label>@endforeach</div>
                            <p class="mt-1 text-xs text-slate-500">{{ __('تظهر في نمط تطبيقات الطلب. «النقاط» يظهر فقط حين يكون برنامج الولاء مفعّلًا. ودخول العميل للطلب تختاره من إعدادات طرق الطلب.') }}</p></div>

                        {{-- الشريط السفلي (TAS-3412): خيارات شريط المتجر الإلكتروني نفسها، والمعاينة تتحدث مع كل تغيير --}}
                        @php $bn = $d['bottomnav']; $range = 'w-full accent-slate-900 dark:accent-white'; @endphp
                        <div data-bottomnav-settings><span class="label">{{ __('شكل الشريط السفلي') }}</span>
                            <div class="grid grid-cols-2 gap-2">@foreach (\App\Models\OnlineStore::NAV_STYLES as $k => $n)<label class="{{ $seg }} !px-2 text-center"><input type="radio" name="bottomnav[style]" value="{{ $k }}" class="sr-only" @checked($bn['style'] === $k)>{{ __($n) }}</label>@endforeach</div>
                            <p class="mt-1 text-xs text-slate-500">{{ __('الزجاجي عائم فوق الصفحة يُظهر ما خلفه مموّهًا، وعدم الشفافية فيه حتى :max%. وعلى الأجهزة التي لا تدعم التمويه تصير خلفيته شبه معتمة ليبقى مقروءًا.', ['max' => MenuDesign::GLASS_OPACITY_MAX]) }}</p>
                            <span class="label mt-3">{{ __('إبراز التبويب النشط') }}</span>
                            <div class="grid grid-cols-2 gap-2">@foreach (\App\Models\OnlineStore::NAV_ACTIVE as $k => $n)<label class="{{ $seg }} !px-2 text-center"><input type="radio" name="bottomnav[active]" value="{{ $k }}" class="sr-only" @checked($bn['active'] === $k)>{{ __($n) }}</label>@endforeach</div>
                            <span class="label mt-3">{{ __('الزر الأوسط') }}</span>
                            <div class="grid grid-cols-3 gap-2">@foreach (MenuDesign::NAV_CENTER as $k => $n)<label class="{{ $seg }} !px-2 text-center"><input type="radio" name="bottomnav[center]" value="{{ $k }}" class="sr-only" @checked($bn['center'] === $k)>{{ __($n) }}</label>@endforeach</div>
                            <label class="mt-2 flex items-center gap-2 text-sm"><input type="hidden" name="bottomnav[raised]" value="0"><input type="checkbox" name="bottomnav[raised]" value="1" class="size-4" @checked($bn['raised'])> {{ __('زر بارز فوق الشريط') }}</label>
                            <div class="mt-3 grid gap-3">
                                <div><span class="label">{{ __('الارتفاع') }}</span><select name="bottomnav[height]" class="input">@foreach (\App\Models\OnlineStore::NAV_HEIGHTS as $k => $n)<option value="{{ $k }}" @selected($bn['height'] === $k)>{{ __($n) }}</option>@endforeach</select></div>
                                <div><span class="label">{{ __('حجم الأيقونات') }}</span><select name="bottomnav[icon_size]" class="input">@foreach (\App\Models\OnlineStore::NAV_ICON_SIZES as $k => $n)<option value="{{ $k }}" @selected($bn['icon_size'] === $k)>{{ __($n) }}</option>@endforeach</select></div>
                                <div><span class="label">{{ __('الظل') }}</span><select name="bottomnav[shadow]" class="input">@foreach (\App\Models\OnlineStore::NAV_SHADOWS as $k => $n)<option value="{{ $k }}" @selected($bn['shadow'] === $k)>{{ __($n) }}</option>@endforeach</select></div>
                            </div>
                            <div class="mt-3 grid gap-3">
                                <label class="text-sm">{{ __('عدم الشفافية') }} <b data-range-out>{{ $bn['opacity'] }}%</b><input type="range" name="bottomnav[opacity]" min="30" max="100" step="2" value="{{ $bn['opacity'] }}" class="{{ $range }}" data-range data-unit="%"></label>
                                <label class="text-sm">{{ __('استدارة الزوايا') }} <b data-range-out>{{ $bn['radius'] }}px</b><input type="range" name="bottomnav[radius]" min="0" max="32" value="{{ $bn['radius'] }}" class="{{ $range }}" data-range data-unit="px"></label>
                                <label class="text-sm">{{ __('المسافة من الحواف') }} <b data-range-out>{{ $bn['inset'] }}px</b><input type="range" name="bottomnav[inset]" min="0" max="32" value="{{ $bn['inset'] }}" class="{{ $range }}" data-range data-unit="px"></label>
                            </div>
                            <label class="mt-2 flex items-center gap-2 text-sm"><input type="hidden" name="bottomnav[border]" value="0"><input type="checkbox" name="bottomnav[border]" value="1" class="size-4" @checked($bn['border'])> {{ __('حد حول الشريط') }}</label>
                            <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm">
                                @foreach (['bg' => [__('الخلفية'), '#ffffff'], 'accent' => [__('لون النشط'), '#111111'], 'fg' => [__('لون الأيقونات'), '#64748b']] as $k => [$n, $def])
                                    <span class="flex items-center gap-2"><label class="flex items-center gap-1.5"><input type="checkbox" name="bottomnav[{{ $k }}_on]" value="1" @checked($bn[$k]) data-color-on> {{ $n }}</label>
                                        <input type="color" name="bottomnav[{{ $k }}]" value="{{ $bn[$k] ?? $def }}" class="h-8 w-12 cursor-pointer rounded-lg border border-slate-300 bg-white p-0.5 dark:border-slate-600 dark:bg-slate-900" aria-label="{{ $n }}"></span>
                                @endforeach
                            </div>
                            <p class="mt-1 text-xs text-slate-500">{{ __('بلا لون مخصص يأخذ الشريط ألوان المنيو في الفاتح والداكن.') }}</p>
                            <span class="label mt-3">{{ __('أسماء التبويبات') }}</span>
                            <div class="space-y-2">
                                @foreach (MenuDesign::TABS as $k => $n)
                                    <div class="grid grid-cols-[4.5rem_1fr_1fr] items-center gap-2 text-sm"><span class="truncate text-slate-500">{{ __($n) }}</span>
                                        <input name="bottomnav[names][{{ $k }}][ar]" value="{{ $bn['names'][$k]['ar'] ?? '' }}" class="input" maxlength="{{ MenuDesign::NAV_LABEL_MAX }}" placeholder="{{ $n }}" aria-label="{{ __('اسم :t بالعربية', ['t' => __($n)]) }}">
                                        <input name="bottomnav[names][{{ $k }}][en]" value="{{ $bn['names'][$k]['en'] ?? '' }}" class="input" dir="ltr" lang="en" maxlength="{{ MenuDesign::NAV_LABEL_MAX }}" placeholder="{{ \Illuminate\Support\Facades\Lang::get($n, [], 'en') }}" aria-label="{{ __('اسم :t بالإنجليزية', ['t' => __($n)]) }}"></div>
                                @endforeach
                            </div>
                            <p class="mt-1 text-xs text-slate-500">{{ __('اتركه فارغًا ليظهر الاسم الافتراضي. والشريط لا يغطي آخر الصفحة، فتبقى أزرار الإضافة ظاهرة.') }}</p></div>
                    </div>
                </section>

                {{-- الشعار والتنقل والتواصل (TAS-3046) --}}
                <section class="card space-y-4" data-identity>
                    <h2 class="font-bold">{{ __('الشعار والتنقل والتواصل') }}</h2>
                    <div><span class="label">{{ __('شعار المنيو') }}</span>
                        <div class="grid gap-2 sm:grid-cols-2">@foreach (MenuDesign::LOGO_SOURCES as $k => $n)<label class="{{ $seg }}"><input type="radio" name="logo[src]" value="{{ $k }}" class="sr-only" @checked($d['logo']['src'] === $k) data-logo-src>{{ __($n) }}</label>@endforeach</div>
                        <div class="mt-2 space-y-2" data-logo-own @if ($d['logo']['src'] !== 'own') hidden @endif>
                            @if ($media['logo'])
                                <div class="flex items-center gap-2"><img src="{{ $media['logo'] }}" alt="" class="size-12 rounded-xl border border-slate-200 bg-white object-contain p-0.5 dark:border-slate-700"><label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="logo_image_remove" value="1"> {{ __('حذف') }}</label></div>
                            @endif
                            <label class="sr-only" for="lImage">{{ __('شعار المنيو') }}</label>
                            <input id="lImage" type="file" name="logo_image" accept="image/jpeg,image/png,image/webp" class="input" data-file="logo" data-crop="512x512" data-crop-shape="rounded" data-crop-clear="auto" data-crop-contain data-crop-title="{{ __('قص الشعار') }}">
                        </div>
                        <p class="mt-1 text-xs text-slate-500">{{ __('المقاس المقترح 512×512. بعد الاختيار تقصّه وتُزال خلفيته تلقائيًا مع معاينة قبل وبعد، ويمكنك الرجوع إلى الأصل. يظهر في رأس المنيو وأيقونة الصفحة وصورة المشاركة، وإن كان للفرع هوية خاصة فشعارها يتقدم.') }}</p>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div><span class="label">{{ __('عرض الأقسام') }}</span>
                            <div class="grid gap-2">@foreach (MenuDesign::CAT_MODES as $k => $n)<label class="{{ $seg }}"><input type="radio" name="cats_mode" value="{{ $k }}" class="sr-only" @checked($d['cats_mode'] === $k)>{{ __($n) }}</label>@endforeach</div>
                            <p class="mt-1 text-xs text-slate-500">{{ __('في «القسم المختار وحده» يرى الزبون أصناف القسم الذي يضغط شريحته فقط.') }}</p></div>
                        <div><span class="label">{{ __('اختيار طريقة الطلب') }}</span>
                            <div class="grid gap-2" data-ways-pos>@foreach (MenuDesign::WAYS_POS as $k => $n)<label class="{{ $seg }}"><input type="radio" name="ways_pos" value="{{ $k }}" class="sr-only" @checked($d['ways_pos'] === $k)>{{ __($n) }}</label>@endforeach</div>
                            <p class="mt-1 text-xs text-slate-500">{{ __('في «تُختار عند إتمام الطلب» يختار الزبون الطريقة (محلي، استلام، توصيل…) عند إرسال الطلب، أو من الشريط العلوي إن أضفتها إليه.') }}</p></div>
                        <div><span class="label">{{ __('أيقونة بطاقة الطريقة') }}</span>
                            <div class="grid gap-2">@foreach (MenuDesign::WAYS_ICON as $k => $n)<label class="{{ $seg }}"><input type="radio" name="ways_icon" value="{{ $k }}" class="sr-only" @checked($d['ways_icon'] === $k)>{{ __($n) }}</label>@endforeach</div>
                            <p class="mt-1 text-xs text-slate-500">{{ __('«في الصفحة» تعرض الطريقة قائمة منسدلة في الشريط العلوي (الافتراضي)، وإن أزلتها من الشريط صارت بطاقات في الصفحة تحت الاسم والشعار.') }}</p></div>
                        <div><span class="label">{{ __('موضع البحث') }}</span>
                            <div class="grid gap-2">@foreach (MenuDesign::SEARCH_POS as $k => $n)<label class="{{ $seg }}"><input type="radio" name="search" value="{{ $k }}" class="sr-only" @checked($d['search'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                        <div><span class="label">{{ __('زر + على الصنف') }}</span>
                            <div class="grid gap-2">@foreach (MenuDesign::ADD_BUTTONS as $k => $n)<label class="{{ $seg }}"><input type="radio" name="add_button" value="{{ $k }}" class="sr-only" @checked($d['add_button'] === $k)>{{ __($n) }}</label>@endforeach</div>
                            <p class="mt-1 text-xs text-slate-500">{{ __('الضغط على الصنف نفسه يفتح صوره ووصفه دائمًا. والصنف الذي فيه خيار إجباري تُفتح نافذته ليختار الزبون.') }}</p></div>
                    </div>
                    {{-- عبارة حقل البحث (TAS-3682) --}}
                    @php $sh = $d['search_hint']; @endphp
                    <div data-search-hint><span class="label">{{ __('عبارة حقل البحث') }}</span>
                        <div class="grid gap-2 sm:grid-cols-3">@foreach (MenuDesign::SEARCH_HINT_MODES as $k => $n)<label class="{{ $seg }}"><input type="radio" name="search_hint[mode]" value="{{ $k }}" class="sr-only" @checked($sh['mode'] === $k)>{{ __($n) }}</label>@endforeach</div>
                        <div class="mt-3 grid gap-3 sm:grid-cols-2" data-sh="fixed">
                            <div><label class="label" for="shText">{{ __('العبارة') }}</label><input id="shText" name="search_hint[text]" class="input" maxlength="{{ MenuDesign::SEARCH_HINT_MAX }}" value="{{ $sh['text'] }}" placeholder="{{ __('مثال: ابحث عن الكوكيز المفضل لك') }}"></div>
                            <div><label class="label" for="shTextEn">{{ __('العبارة بالإنجليزية') }}</label><input id="shTextEn" name="search_hint[text_en]" class="input" dir="ltr" maxlength="{{ MenuDesign::SEARCH_HINT_MAX }}" value="{{ $sh['text_en'] }}" placeholder="Search for your favourite cookie"></div>
                        </div>
                        <div class="mt-3 space-y-3" data-sh="rotate">
                            <div class="grid gap-2 sm:grid-cols-2">@foreach (MenuDesign::SEARCH_HINT_SOURCES as $k => $n)<label class="{{ $seg }}"><input type="radio" name="search_hint[source]" value="{{ $k }}" class="sr-only" @checked($sh['source'] === $k)>{{ __($n) }}</label>@endforeach</div>
                            <div class="grid gap-3 sm:grid-cols-2" data-sh-src="custom">
                                <fieldset class="space-y-1.5"><legend class="label">{{ __('العبارات (حتى :n)', ['n' => MenuDesign::SEARCH_HINT_COUNT]) }}</legend>
                                    @for ($i = 0; $i < MenuDesign::SEARCH_HINT_COUNT; $i++)<input name="search_hint[phrases][]" class="input !py-1.5 text-sm" maxlength="{{ MenuDesign::SEARCH_HINT_MAX }}" value="{{ $sh['phrases'][$i] ?? '' }}" aria-label="{{ __('العبارة :n', ['n' => $i + 1]) }}" @if ($i === 0) placeholder="{{ __('مثال: ابحث عن بكج مكس…') }}" @elseif ($i === 1) placeholder="{{ __('مثال: جرّب كوكيز ماتشا…') }}" @endif>@endfor
                                </fieldset>
                                <fieldset class="space-y-1.5"><legend class="label">{{ __('العبارات بالإنجليزية') }}</legend>
                                    @for ($i = 0; $i < MenuDesign::SEARCH_HINT_COUNT; $i++)<input name="search_hint[phrases_en][]" class="input !py-1.5 text-sm" dir="ltr" maxlength="{{ MenuDesign::SEARCH_HINT_MAX }}" value="{{ $sh['phrases_en'][$i] ?? '' }}" aria-label="{{ __('العبارة بالإنجليزية :n', ['n' => $i + 1]) }}" @if ($i === 0) placeholder="Search for a mix box…" @elseif ($i === 1) placeholder="Try matcha cookies…" @endif>@endfor
                                </fieldset>
                            </div>
                            <p class="text-xs text-slate-500" data-sh-src="popular">{{ __('تتبدّل العبارة بين «جرّب» وأسماء الأصناف الأكثر طلبًا في الفرع، بلغة الصفحة.') }}</p>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div><span class="label">{{ __('شكل الحركة') }}</span><div class="grid grid-cols-2 gap-2">@foreach (MenuDesign::SEARCH_HINT_EFFECTS as $k => $n)<label class="{{ $seg }} !px-2 text-center"><input type="radio" name="search_hint[effect]" value="{{ $k }}" class="sr-only" @checked($sh['effect'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                                <div><label class="label" for="shSpeed">{{ __('السرعة') }}</label><select id="shSpeed" name="search_hint[speed]" class="input">@foreach (MenuDesign::SEARCH_HINT_SPEEDS as $k => $n)<option value="{{ $k }}" @selected($sh['speed'] === $k)>{{ __($n) }}</option>@endforeach</select></div>
                            </div>
                        </div>
                        <p class="mt-1 text-xs text-slate-500">{{ __('تتوقف الحركة حين يضغط الزبون على الحقل أو يكتب فيه، وتبقى العبارة الأولى ثابتة لمن فعّل تقليل الحركة في جهازه. والنص الفارغ بلغة يعرض العبارة الافتراضية.') }}</p>
                    </div>
                    <div><span class="label">{{ __('أيقونات التواصل') }}</span>
                        <div class="grid gap-2 sm:grid-cols-3">@foreach (MenuDesign::CONTACT_POS as $k => $n)<label class="{{ $seg }}"><input type="radio" name="contact[pos]" value="{{ $k }}" class="sr-only" @checked($d['contact']['pos'] === $k)>{{ __($n) }}</label>@endforeach</div>
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">@foreach (MenuDesign::CONTACT_STYLES as $k => $n)<label class="{{ $seg }}"><input type="radio" name="contact[style]" value="{{ $k }}" class="sr-only" @checked($d['contact']['style'] === $k)>{{ __($n) }}</label>@endforeach</div>
                        <p class="mt-1 text-xs text-slate-500">{{ __('اكتب الرقم أو اسم الحساب أو الرابط، ويظهر ما تكتبه فقط أيقونةً واضحة.') }}</p>
                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                            @foreach (MenuDesign::CONTACTS as $k => [$label, $type])
                                <div><label class="label inline-flex items-center gap-1.5" for="ct-{{ $k }}">@include('store.social-icon', ['icon' => $k, 'class' => 'size-3.5']){{ __($label) }}</label>
                                    <input id="ct-{{ $k }}" name="contact[{{ $k }}]" value="{{ old('contact.'.$k, $d['contact'][$k]) }}" class="input" dir="ltr" maxlength="200" @if ($type === 'tel') type="tel" inputmode="tel" @endif
                                        placeholder="{{ match ($type) { 'tel' => $k === 'phone' && $preview?->phone ? $preview->phone : '05xxxxxxxx', 'url' => 'https://…', default => __('اسم الحساب') } }}">
                                    @error('contact.'.$k)<p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>@enderror</div>
                            @endforeach
                        </div>
                        <input type="hidden" name="contact[map]" value="0">
                        <label class="mt-3 flex items-center gap-2 text-sm"><input type="checkbox" name="contact[map]" value="1" @checked($d['contact']['map'])> {{ __('أيقونة موقع الفرع على الخريطة') }}</label>
                        <p class="mt-1 text-xs text-slate-500">{{ __('الاتصال بلا رقم يأخذ رقم الفرع.') }}</p>
                    </div>
                </section>

                {{-- النص الحر وترتيب الصفحة --}}
                <section class="card space-y-4">
                    <h2 class="font-bold">{{ __('ترتيب الصفحة') }}</h2>
                    <p class="text-sm text-slate-500">{{ __('رتّب كتل المنيو بالأسهم. الغلاف في الأعلى والزخرفة السفلية في النهاية دائمًا، والكتلة غير المفعّلة لا تظهر.') }}</p>
                    <ol class="space-y-1.5" data-order>
                        @foreach ($d['order'] as $k)
                            <li class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-700" data-block="{{ $k }}">
                                <input type="hidden" name="order[]" value="{{ $k }}">
                                <span class="flex-1 font-semibold">{{ __(MenuDesign::BLOCKS[$k]) }}</span>
                                <button type="button" class="grid size-8 place-items-center rounded-lg hover:bg-slate-100 disabled:opacity-30 dark:hover:bg-slate-800" data-move="-1" aria-label="{{ __('تحريك :b للأعلى', ['b' => __(MenuDesign::BLOCKS[$k])]) }}">↑</button>
                                <button type="button" class="grid size-8 place-items-center rounded-lg hover:bg-slate-100 disabled:opacity-30 dark:hover:bg-slate-800" data-move="1" aria-label="{{ __('تحريك :b للأسفل', ['b' => __(MenuDesign::BLOCKS[$k])]) }}">↓</button>
                            </li>
                        @endforeach
                    </ol>
                    {{-- كتل الرئيسية كمتجر الجوال (TAS-3166): أسلوب العرض، وشرائح الصور، والعروض المختارة --}}
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach (MenuDesign::STYLED_BLOCKS as $blk)
                            <div><span class="label">{{ __('أسلوب «:b»', ['b' => __(MenuDesign::BLOCKS[$blk])]) }}</span>
                                <div class="grid grid-cols-3 gap-1.5">@foreach (MenuDesign::BLOCK_STYLES as $k => $n)<label class="{{ $seg }} !px-1 text-center text-xs"><input type="radio" name="block_style[{{ $blk }}]" value="{{ $k }}" class="sr-only" @checked($d['block_style'][$blk] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                        @endforeach
                    </div>
                    <div class="space-y-2" data-slides>
                        <span class="label">{{ __('شرائح الصور') }}</span>
                        @if ($d['slides']['items'])
                            <div class="grid grid-cols-3 gap-2 sm:grid-cols-6">
                                @foreach ($d['slides']['items'] as $i => $sl)
                                    <div class="space-y-1">
                                        <input type="hidden" name="slides[items][{{ $i }}][image]" value="{{ $sl['image'] }}">
                                        @if ($u = MenuDesign::mediaUrl($sl['image']))<img src="{{ $u }}" alt="" class="aspect-video w-full rounded-lg border border-slate-200 object-cover dark:border-slate-700">@endif
                                        <label class="flex items-center gap-1 text-xs"><input type="checkbox" name="slides[items][{{ $i }}][remove]" value="1"> {{ __('حذف') }}</label>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                        <label class="sr-only" for="slidesAdd">{{ __('أضف شرائح') }}</label>
                        <input id="slidesAdd" type="file" name="slides_add[]" multiple accept="image/jpeg,image/png,image/webp" class="input" data-slides-add>
                        <div class="grid gap-2 sm:grid-cols-3">@foreach (MenuDesign::SLIDE_SHAPES as $k => $n)<label class="{{ $seg }} !px-2 text-center"><input type="radio" name="slides[shape]" value="{{ $k }}" class="sr-only" @checked($d['slides']['shape'] === $k)>{{ __($n) }}</label>@endforeach</div>
                        <p class="text-xs text-slate-500">{{ __('حتى :n صور للعروض والإعلانات، تتبدل تلقائيًا. المقاس المقترح 1600×700. تظهر الصور الجديدة في المعاينة بعد الحفظ.', ['n' => MenuDesign::SLIDES_MAX]) }}</p>
                    </div>
                    <div class="space-y-2" data-offers>
                        <span class="label">{{ __('العروض المختارة') }}</span>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div><label class="label" for="ofTitle">{{ __('العنوان') }}</label><input id="ofTitle" name="offers[title]" value="{{ $d['offers']['title'] }}" class="input" maxlength="{{ MenuDesign::TEXT_MAX }}" placeholder="{{ __('العروض') }}"></div>
                            <div><label class="label" for="ofTitleEn">{{ __('العنوان بالإنجليزية') }}</label><input id="ofTitleEn" name="offers[title_en]" value="{{ $d['offers']['title_en'] }}" class="input" dir="ltr" maxlength="{{ MenuDesign::TEXT_MAX }}" placeholder="Offers"></div>
                        </div>
                        <input type="hidden" name="offers[set]" value="1">
                        <input type="search" class="input" placeholder="{{ __('ابحث عن صنف') }}" aria-label="{{ __('ابحث عن صنف للعروض') }}" data-offers-q>
                        <div class="max-h-52 space-y-1 overflow-y-auto rounded-xl border border-slate-200 p-2 dark:border-slate-700" data-offers-list>
                            @foreach (collect($offerProducts)->sortBy(fn ($p) => in_array($p['id'], $d['offers']['ids'], true) ? array_search($p['id'], $d['offers']['ids'], true) : 1e6) as $op)
                                <label class="flex items-center gap-2 rounded-lg px-2 py-1 text-sm hover:bg-slate-50 dark:hover:bg-slate-800/60" data-offer-name="{{ mb_strtolower($op['name']) }}"><input type="checkbox" name="offers[ids][]" value="{{ $op['id'] }}" class="size-4" @checked(in_array($op['id'], $d['offers']['ids'], true))>{{ $op['name'] }}</label>
                            @endforeach
                        </div>
                        <p class="text-xs text-slate-500">{{ __('حتى :n صنفًا تظهر في كتلة «العروض المختارة» بأسلوبها، وتضعها في الصفحة من الترتيب أعلاه.', ['n' => MenuDesign::OFFERS_MAX]) }}</p>
                    </div>
                    {{-- «اصنع علبتك» (TAS-4283): أصناف قسم واحد على سير أو فاترينة، يسحبها الزبون إلى وعاء ثم يضيفه إلى السلة؛ مكانه من الترتيب أعلاه --}}
                    @php $bd = $d['builder']; $SB = \App\Services\StorePageBlocks::class; @endphp
                    <div class="space-y-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-builder-set>
                        <span class="label">{{ __('اصنع علبتك') }}</span>
                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            <div><label class="label" for="bdCat">{{ __('القسم') }}</label>
                                <select id="bdCat" name="builder[category]" class="input"><option value="">{{ __('بلا (لا تظهر الكتلة)') }}</option>@foreach ($builderCats as $id => $n)<option value="{{ $id }}" @selected($bd['category'] === $id)>{{ $n }}</option>@endforeach</select></div>
                            <div><label class="label" for="bdTitle">{{ __('العنوان') }}</label><input id="bdTitle" name="builder[title]" value="{{ $bd['title'] }}" class="input" maxlength="{{ MenuDesign::TEXT_MAX }}" placeholder="{{ __('اصنع علبتك') }}"></div>
                            <div><label class="label" for="bdTitleEn">{{ __('العنوان بالإنجليزية') }}</label><input id="bdTitleEn" name="builder[title_en]" value="{{ $bd['title_en'] }}" class="input" dir="ltr" maxlength="{{ MenuDesign::TEXT_MAX }}" placeholder="Build your box"></div>
                            <div class="sm:col-span-2 lg:col-span-3 grid gap-3 sm:grid-cols-2">
                                <div><label class="label" for="bdText">{{ __('الوصف') }}</label><input id="bdText" name="builder[text]" value="{{ $bd['text'] }}" class="input" maxlength="{{ MenuDesign::BUILDER_TEXT_MAX }}"></div>
                                <div><label class="label" for="bdTextEn">{{ __('الوصف بالإنجليزية') }}</label><input id="bdTextEn" name="builder[text_en]" value="{{ $bd['text_en'] }}" class="input" dir="ltr" maxlength="{{ MenuDesign::BUILDER_TEXT_MAX }}"></div>
                            </div>
                            <div><label class="label" for="bdStage">{{ __('ترتيب القسم') }}</label><select id="bdStage" name="builder[stage]" class="input">@foreach ($SB::BUILDER_STAGES as $k => $n)<option value="{{ $k }}" @selected($bd['stage'] === $k)>{{ __($n) }}</option>@endforeach</select></div>
                            <div><label class="label" for="bdShape">{{ __('شكل الوعاء') }}</label><select id="bdShape" name="builder[shape]" class="input">@foreach ($SB::BUILDER_SHAPES as $k => $n)<option value="{{ $k }}" @selected($bd['shape'] === $k)>{{ __($n) }}</option>@endforeach</select></div>
                            <div><label class="label" for="bdTill">{{ __('عرض المجموع') }}</label><select id="bdTill" name="builder[till]" class="input">@foreach ($SB::BUILDER_TILLS as $k => $n)<option value="{{ $k }}" @selected($bd['till'] === $k)>{{ __($n) }}</option>@endforeach</select></div>
                            <div><label class="label" for="bdSlots">{{ __('خانات الوعاء') }}</label><select id="bdSlots" name="builder[slots]" class="input" dir="ltr">@foreach ($SB::BUILDER_SLOTS as $k)<option value="{{ $k }}" @selected($bd['slots'] === $k)>{{ $k }}</option>@endforeach</select></div>
                            <div class="sm:col-span-2"><span class="label">{{ __('تُضاف إلى السلة') }}</span><div class="grid gap-2 sm:grid-cols-2">@foreach ($SB::BUILDER_FILLS as $k => $n)<label class="{{ $seg }} !px-2 text-center"><input type="radio" name="builder[fill]" value="{{ $k }}" class="sr-only" @checked($bd['fill'] === $k)>{{ __($n) }}</label>@endforeach</div></div>
                        </div>
                        <p class="text-xs text-slate-500">{{ __('تظهر أصناف القسم التي تُضاف مباشرة (بلا خيارات شراء ولا إضافات إجبارية)، حتى 12 صنفًا. يسحبها الزبون إلى الوعاء أو يضغط عليها، ثم يضيف الوعاء كله إلى السلة.') }}</p>
                    </div>
                    {{-- «الأكثر طلبًا» (TAS-3636): مكانه، ومصدر أصنافه، وعددها، وعنوانه؛ وإظهاره وعلامته من «العرض» و«الشارات» --}}
                    @php $pp = $d['popular']; @endphp
                    <div class="space-y-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-popular>
                        <span class="label">{{ __('الأكثر طلبًا') }}</span>
                        {{-- طريقة العرض (طلب حسن 20/12): أول قسم بين الأقسام افتراضيًا، أو كتلة مستقلة مكانها من الأزرار --}}
                        <div class="grid gap-2 sm:grid-cols-2">@foreach (MenuDesign::POPULAR_AS as $k => $n)<label class="{{ $seg }} !px-2 text-center text-sm"><input type="radio" name="popular[as]" value="{{ $k }}" class="sr-only" @checked($pp['as'] === $k)>{{ __($n) }}</label>@endforeach</div>
                        <div class="flex flex-wrap items-center gap-2 text-sm" data-popular-place @if ($pp['as'] !== 'block') hidden @endif>
                            <span class="text-slate-500">{{ __('مكانه:') }}</span>
                            <button type="button" class="btn btn-ghost border border-slate-300 !py-1 dark:border-slate-700" data-popular-pos="top">{{ __('أعلى الصفحة') }}</button>
                            <button type="button" class="btn btn-ghost border border-slate-300 !py-1 dark:border-slate-700" data-popular-pos="before">{{ __('قبل الأصناف مباشرة') }}</button>
                            <button type="button" class="btn btn-ghost border border-slate-300 !py-1 dark:border-slate-700" data-popular-pos="bottom">{{ __('بعد الأصناف') }}</button>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-3">
                            <div><label class="label" for="ppTitle">{{ __('العنوان') }}</label><input id="ppTitle" name="popular[title]" value="{{ $pp['title'] }}" class="input" maxlength="{{ MenuDesign::TEXT_MAX }}" placeholder="{{ __('الأكثر طلبًا') }}"></div>
                            <div><label class="label" for="ppTitleEn">{{ __('العنوان بالإنجليزية') }}</label><input id="ppTitleEn" name="popular[title_en]" value="{{ $pp['title_en'] }}" class="input" dir="ltr" maxlength="{{ MenuDesign::TEXT_MAX }}" placeholder="Most ordered"></div>
                            <div><label class="label" for="ppLimit">{{ __('عدد الأصناف') }}</label><input id="ppLimit" type="number" min="1" max="{{ MenuDesign::POPULAR_MAX }}" name="popular[limit]" value="{{ $pp['limit'] }}" class="input" dir="ltr" inputmode="numeric"></div>
                        </div>
                        <div class="grid gap-2 sm:grid-cols-2">@foreach (MenuDesign::POPULAR_SOURCES as $k => $n)<label class="{{ $seg }} !px-2 text-center text-sm"><input type="radio" name="popular[source]" value="{{ $k }}" class="sr-only" @checked($pp['source'] === $k)>{{ __($n) }}</label>@endforeach</div>
                        <div class="space-y-2" data-popular-pick @if ($pp['source'] !== 'manual') hidden @endif>
                            <input type="search" class="input" placeholder="{{ __('ابحث عن صنف') }}" aria-label="{{ __('ابحث عن صنف للأكثر طلبًا') }}" data-popular-q>
                            <div class="max-h-52 space-y-1 overflow-y-auto rounded-xl border border-slate-200 p-2 dark:border-slate-700" data-popular-list>
                                @foreach (collect($offerProducts)->sortBy(fn ($p) => in_array($p['id'], $pp['ids'], true) ? array_search($p['id'], $pp['ids'], true) : 1e6) as $op)
                                    <label class="flex items-center gap-2 rounded-lg px-2 py-1 text-sm hover:bg-slate-50 dark:hover:bg-slate-800/60" data-popular-name="{{ mb_strtolower($op['name']) }}"><input type="checkbox" name="popular[ids][]" value="{{ $op['id'] }}" class="size-4" @checked(in_array($op['id'], $pp['ids'], true))> {{ $op['name'] }}</label>
                                @endforeach
                            </div>
                        </div>
                        <p class="text-xs text-slate-500">{{ __('التلقائي يعرض أكثر الأصناف مبيعًا في الفرع آخر 30 يومًا، واليدوي يعرض ما تختاره بالترتيب. والنافد لا يظهر. إظهار القسم من «يظهر على الصنف»، وعلامته على البطاقات من «الشارات».') }}</p>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label class="label" for="nText">{{ __('النص الحر') }}</label><textarea id="nText" name="note[text]" rows="2" class="input" maxlength="{{ MenuDesign::NOTE_MAX }}" placeholder="{{ __('مثال: نخبز كل صباح بكميات محدودة') }}">{{ $d['note']['text'] }}</textarea></div>
                        <div><label class="label" for="nTextEn">{{ __('النص الحر بالإنجليزية') }}</label><textarea id="nTextEn" name="note[text_en]" rows="2" class="input" dir="ltr" maxlength="{{ MenuDesign::NOTE_MAX }}">{{ $d['note']['text_en'] }}</textarea></div>
                    </div>
                </section>
            </fieldset>

            <div class="sticky bottom-0 z-10 -mx-1 flex flex-wrap items-center gap-2 border-t border-slate-200 bg-slate-50/95 px-1 py-3 backdrop-blur dark:border-slate-800 dark:bg-slate-950/95">
                <button class="btn btn-primary">{{ __('حفظ التصميم') }}</button>
                <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" data-undo disabled>↶ {{ __('تراجع') }}</button>
                <button type="button" class="btn btn-ghost" data-reset-template>{{ __('العودة إلى القالب') }}</button>
                <button type="button" class="btn btn-ghost xl:hidden" onclick="document.getElementById('designPreview').scrollIntoView({behavior: 'smooth'})">{{ __('المعاينة') }}</button>
            </div>
        </form>

        {{-- اختيار أيقونة الميزة من شبكة بدل القائمة النصية --}}
        <dialog id="iconPicker" class="m-auto w-full max-w-md rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/50 max-sm:mb-0 max-sm:max-w-none max-sm:rounded-b-none dark:bg-slate-900 dark:text-slate-100" aria-labelledby="iconPickerTitle">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                <h3 id="iconPickerTitle" class="font-bold">{{ __('اختر الأيقونة') }}</h3>
                <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            </div>
            <div class="max-h-[65dvh] overflow-y-auto p-4">
            <input type="search" class="input" placeholder="{{ __('ابحث بالاسم: دراجة نارية، عنب، مكرونة…') }}" aria-label="{{ __('ابحث عن أيقونة') }}" data-icon-q>
            <p class="mt-1 text-xs text-slate-500">{{ __('أكثر من 6000 أيقونة بالعربية والإنجليزية.') }}</p>
            <div class="mt-3 grid grid-cols-4 gap-2 sm:grid-cols-5" data-icon-results hidden></div>
            <p class="mt-3 hidden py-3 text-center text-sm text-slate-500" data-icon-empty>{{ __('لا توجد أيقونة بهذا الاسم. جرّب كلمة أخرى أو بالإنجليزية.') }}</p>
            <h4 class="mb-2 mt-4 text-xs font-semibold text-slate-500" data-icon-own>{{ __('أيقونات المنيو') }}</h4>
            <div class="grid grid-cols-4 gap-2 sm:grid-cols-5" data-icon-grid>
                @foreach (\App\Support\MenuArt::ICONS as $k => [$n])
                    <button type="button" data-pick="{{ $k }}" class="flex flex-col items-center gap-1 rounded-xl border border-slate-200 px-1 py-2.5 text-[11px] leading-tight hover:border-slate-400 aria-pressed:border-slate-900 aria-pressed:bg-slate-900 aria-pressed:text-white dark:border-slate-700 dark:aria-pressed:border-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900">{{ \App\Support\MenuArt::icon($k, 'size-6') }}<span class="line-clamp-1">{{ __($n) }}</span></button>
                @endforeach
            </div>
            </div>
        </dialog>

        {{-- المعاينة الحية: تتحدث مع كل تعديل قبل الحفظ --}}
        <aside id="designPreview" class="card space-y-3 xl:sticky xl:top-[calc(var(--stick2,0px)+1rem)] xl:self-start">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="flex-1 font-bold">{{ __('المعاينة') }}</h2>
                <div class="flex rounded-lg border border-slate-200 p-0.5 text-sm dark:border-slate-700" role="group" aria-label="{{ __('الجهاز') }}">
                    <button type="button" class="rounded-md px-2.5 py-1 font-semibold aria-pressed:bg-slate-900 aria-pressed:text-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900" data-device="phone" aria-pressed="true">{{ __('جوال') }}</button>
                    <button type="button" class="rounded-md px-2.5 py-1 font-semibold aria-pressed:bg-slate-900 aria-pressed:text-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900" data-device="desktop" aria-pressed="false">{{ __('كمبيوتر') }}</button>
                </div>
                <div class="flex rounded-lg border border-slate-200 p-0.5 text-sm dark:border-slate-700" role="group" aria-label="{{ __('اللغة') }}">
                    <button type="button" class="rounded-md px-2.5 py-1 font-semibold aria-pressed:bg-slate-900 aria-pressed:text-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900" data-lang="ar" aria-pressed="{{ app()->getLocale() === 'ar' ? 'true' : 'false' }}">عربي</button>
                    <button type="button" class="rounded-md px-2.5 py-1 font-semibold aria-pressed:bg-slate-900 aria-pressed:text-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900" data-lang="en" aria-pressed="{{ app()->getLocale() === 'en' ? 'true' : 'false' }}">EN</button>
                </div>
                <button type="button" class="rounded-lg border border-slate-200 px-2.5 py-1 text-sm dark:border-slate-700" data-preview-dark aria-pressed="false" aria-label="{{ __('معاينة الوضع الداكن') }}">◐</button>
            </div>
            <div class="relative overflow-hidden rounded-xl border border-slate-200 bg-slate-100 dark:border-slate-800 dark:bg-slate-900" data-frame-box>
                <iframe title="{{ __('معاينة المنيو') }}" class="origin-top-left bg-white rtl:origin-top-right" data-design-frame tabindex="-1"></iframe>
                <div class="pointer-events-none absolute inset-0 hidden place-items-center bg-white/50 text-sm font-semibold dark:bg-slate-900/50" data-frame-busy>{{ __('يتحدّث…') }}</div>
            </div>
            <p class="text-xs text-slate-500">{{ __('المعاينة من منيو «:b»، والطلب منها متوقف.', ['b' => $preview->name]) }}</p>
        </aside>
    </div>

    <script>
        (() => {
            const form = document.getElementById('designForm'), frame = document.querySelector('[data-design-frame]'), box = document.querySelector('[data-frame-box]');
            const PRESETS = @js($presets), ICONS = @js(collect(\App\Support\MenuArt::ICONS)->keys()->merge(collect($d['features']['items'] ?? [])->pluck('icon')->filter(fn ($k) => \App\Support\IconLibrary::has($k)))->merge(array_values($d['tab_icons']))->merge(array_values(MenuDesign::TAB_ICONS))->unique()->mapWithKeys(fn ($k) => [$k => (string) \App\Support\MenuArt::icon($k, 'size-5')])->all()), URL_ICONS = @js(route('icons.search', [], false)), URL_PREVIEW = @js(route('menu-settings.design.preview', [], false));
            const SIZES = {phone: [390, 780], desktop: [1280, 860]}, LAYOUT_SETS = @js(MenuDesign::LAYOUT_SETS), OFFERS_MAX = {{ MenuDesign::OFFERS_MAX }};
            let device = 'phone', lang = @js(app()->getLocale()), dark = false, timer = null, seq = 0;
            const files = {image: null, video: null, bg: null, logo: null}, featureFiles = {};

            // الحجم: يُصغَّر الإطار ليملأ عرض المعاينة
            function fit() {
                const [w, h] = SIZES[device], scale = Math.min(1, box.clientWidth / w);
                Object.assign(frame.style, {width: w + 'px', height: h + 'px', transform: `scale(${scale})`});
                box.style.height = Math.round(h * scale) + 'px';
            }
            async function refresh() {
                const n = ++seq, fd = new FormData(form);
                fd.delete('cover_image'); fd.delete('cover_video'); fd.delete('bg_image'); fd.delete('logo_image'); fd.delete('slides_add[]'); [...fd.keys()].filter(k => k.startsWith('features_image[')).forEach(k => fd.delete(k)); fd.delete('_method'); fd.set('lang', lang);
                document.querySelector('[data-frame-busy]').classList.replace('hidden', 'grid');
                try {
                    const r = await fetch(URL_PREVIEW, {method: 'POST', body: fd, headers: {Accept: 'text/html'}});
                    if (n !== seq) return;
                    if (!r.ok) { const e = await r.json().catch(() => null); window.toast?.(e?.message || @js(__('تعذّرت المعاينة.')), 'error'); return; }
                    frame.srcdoc = await r.text();
                } finally { if (n === seq) document.querySelector('[data-frame-busy]').classList.replace('grid', 'hidden'); }
            }
            const later = () => { clearTimeout(timer); timer = setTimeout(refresh, 350); };
            // بعد التحميل: الوضع الداكن للمعاينة، والملف المختار قبل الحفظ يظهر في الغلاف
            frame.addEventListener('load', () => {
                const doc = frame.contentDocument; if (!doc) return;
                if (doc.body.dataset.menuDesign && form.querySelector('[name=mode]:checked')?.value === 'toggle') doc.documentElement.classList.toggle('dark', dark);
                const cover = doc.querySelector('[data-menu-cover]');
                if (cover && (files.image || files.video)) {
                    cover.querySelectorAll('video, img.md-bg').forEach(e => e.remove());
                    const el = doc.createElement(files.video ? 'video' : 'img');
                    if (files.video) Object.assign(el, {src: files.video, autoplay: true, muted: true, loop: true, playsInline: true}); else Object.assign(el, {src: files.image, className: 'md-bg'});
                    cover.prepend(el);
                    cover.classList.add('text-white'); cover.classList.remove('bg-brand-600', 'text-on-brand');
                }
                // الشعار والخلفية وصور المزايا المختارة قبل الحفظ (TAS-3123)
                if (files.logo && form.querySelector('[data-logo-src]:checked')?.value === 'own') {
                    // منيو بلا شعار محفوظ يعرض الحرف الأول، فيحل محله الشعار المقصوص (مراجعة TAS-3123)
                    doc.querySelectorAll('[data-menu-logo-initial]').forEach(d => { const im = doc.createElement('img'); Object.assign(im, {src: files.logo, alt: '', className: d.dataset.menuLogoInitial}); im.dataset.menuLogo = ''; d.replaceWith(im); });
                    doc.querySelectorAll('[data-menu-logo]').forEach(i => { i.src = files.logo; });
                }
                if (files.bg && form.querySelector('[data-bg-kind]:checked')?.value === 'image') doc.head.insertAdjacentHTML('beforeend', `<style>body.md{background:url('${files.bg}') center/cover fixed}</style>`);
                const shown = [...form.querySelectorAll('[data-feature]')].map((f, i) => f.querySelector('[name$="[text]"]').value.trim() ? i : null).filter(i => i !== null);
                doc.querySelectorAll('[data-menu-features] > *').forEach((cell, k) => {
                    const url = featureFiles[shown[k]], ico = cell.querySelector('svg, img'); if (!url || !ico) return;
                    const im = doc.createElement('img'); Object.assign(im, {src: url, alt: '', className: ico.getAttribute('class').replace('md-icon', '') + ' object-contain'}); ico.replaceWith(im);
                });
                if (files.logo && form.querySelector('[data-logo-src]:checked')?.value === 'own') doc.querySelectorAll('[data-menu-logo]').forEach(i => { i.src = files.logo; });
                if (files.bg && form.querySelector('[data-bg-kind]:checked')?.value === 'image') doc.body.style.background = `url('${files.bg}') center/cover fixed`;
                doc.querySelectorAll('a[href]').forEach(a => a.addEventListener('click', e => { if (!a.getAttribute('href').startsWith('#')) e.preventDefault(); }));
            });

            // حقول الألوان: «مخصص» يُظهر المنتقي، وإلا «تلقائي»
            const paintColor = f => { const on = f.querySelector('[data-color-on]').checked; f.querySelector('[data-color-input]').hidden = !on; f.querySelector('[data-color-auto]').hidden = on; };
            form.querySelectorAll('[data-color-field]').forEach(f => { paintColor(f); f.querySelector('[data-color-on]').addEventListener('change', () => paintColor(f)); });
            const paintCover = () => form.querySelector('[data-cover-fields]').classList.toggle('opacity-50', !form.querySelector('[data-cover-on]').checked);
            form.querySelector('[data-cover-on]').addEventListener('change', paintCover); paintCover();
            // اللون المخصص للشريط العلوي يظهر مع اختياره (TAS-3392)
            const paintHdr = () => { form.querySelector('[data-header-custom]').hidden = form.querySelector('[name="header[style]"]:checked')?.value !== 'custom'; };
            form.querySelectorAll('[name="header[style]"]').forEach(r => r.addEventListener('change', paintHdr));
            // شكل الشريط يخص العبارة شريطًا فقط
            // عبارة البحث (TAS-3682): حقول النمط المختار فقط
            const paintHint = () => {
                const box = form.querySelector('[data-search-hint]'), mode = box.querySelector('[name="search_hint[mode]"]:checked')?.value, src = box.querySelector('[name="search_hint[source]"]:checked')?.value;
                box.querySelectorAll('[data-sh]').forEach(e => e.hidden = e.dataset.sh !== mode);
                box.querySelectorAll('[data-sh-src]').forEach(e => e.hidden = e.dataset.shSrc !== src);
            };
            form.querySelectorAll('[name="search_hint[mode]"], [name="search_hint[source]"]').forEach(r => r.addEventListener('change', paintHint));
            paintHint();
            const paintTag = () => { const p = form.querySelector('[name="tagline[pos]"]:checked')?.value; form.querySelector('[data-tagline-look]').classList.toggle('opacity-50', p === 'off' || p === 'cover' || p === 'header'); };
            form.querySelectorAll('[name="tagline[pos]"]').forEach(r => r.addEventListener('change', paintTag)); paintTag();

            // قيم المنزلقات بجانب أسمائها
            const paintRange = r => { r.closest('label').querySelector('[data-range-out]').textContent = r.value + r.dataset.unit; };
            form.querySelectorAll('[data-range]').forEach(r => r.addEventListener('input', () => paintRange(r)));
            // الزجاجي (TAS-3681): الخادم يحد عدم الشفافية فيه بـ {{ MenuDesign::GLASS_OPACITY_MAX }}%، واختياره من شكل معتم يبدأ بـ {{ MenuDesign::GLASS_OPACITY }}% ليظهر المحتوى خلفه
            const navOp = form.querySelector('[name="bottomnav[opacity]"]');
            form.querySelectorAll('[name="bottomnav[style]"]').forEach(r => r.addEventListener('change', () => {
                const glass = r.value === 'glass';
                if (glass && +navOp.value > {{ MenuDesign::GLASS_OPACITY_MAX }}) navOp.value = {{ MenuDesign::GLASS_OPACITY }};
                else if (!glass && +navOp.value === {{ MenuDesign::GLASS_OPACITY }}) navOp.value = {{ MenuDesign::BOTTOMNAV['opacity'] }};
                paintRange(navOp);
            }));

            // القالب: يملأ الحقول بإعداداته، ونصوص الغلاف ووسائطه تبقى
            const set = (name, v) => form.querySelectorAll(`[name="${name}"]`).forEach(el => {
                if (el.type === 'radio') el.checked = el.value === String(v);
                else if (el.type === 'checkbox') el.checked = !!v;
                else if (el.type !== 'hidden') el.value = v ?? '';
            });
            const orderBox = form.querySelector('[data-order]');
            const paintOrder = () => [...orderBox.children].forEach((li, i, all) => { li.querySelector('[data-move="-1"]').disabled = i === 0; li.querySelector('[data-move="1"]').disabled = i === all.length - 1; });
            const setOrder = keys => { keys.forEach(k => orderBox.append(orderBox.querySelector(`[data-block="${k}"]`))); paintOrder(); };
            const paintIcons = () => form.querySelectorAll('[data-feature]').forEach(f => { f.querySelector('[data-feature-ico]').innerHTML = ICONS[f.querySelector('[data-feature-icon]').value] || ''; });
            const applyPreset = key => {
                const p = PRESETS[key];
                ['mode', 'font', 'font_head', 'font_title', 'radius', 'shadow', 'cats', 'items'].forEach(k => set(k, p[k]));
                ['frame', 'card', 'price', 'price_pos', 'price_size', 'price_cur', 'name2', 'icons', 'strokes', 'image', 'add_pos'].forEach(k => set(`art[${k}]`, p.art[k]));
                set('layout', p.layout);
                ['top', 'bottom'].forEach(k => set(`decor[${k}]`, p.decor[k]));
                set('bg[kind]', p.bg.kind); set('features[on]', p.features.on); ['style', 'spaced'].forEach(k => set(`cover[${k}]`, p.cover[k]));
                // المزايا الفارغة تُملأ بنماذج القالب، وما كتبه التاجر يبقى
                const empty = [...form.querySelectorAll('[name$="[text]"][name^="features"]')].every(i => !i.value.trim());
                if (empty) p.features.items.forEach((f, i) => { set(`features[items][${i}][icon]`, f.icon); set(`features[items][${i}][text]`, f.text); set(`features[items][${i}][text_en]`, f.text_en); });
                setOrder(p.order); paintIcons();
                ['light', 'dark'].forEach(m => Object.entries(p[m]).forEach(([k, v]) => {
                    set(`${m}[${k}_on]`, v); if (v) set(`${m}[${k}]`, v);
                    paintColor(form.querySelector(`[name="${m}[${k}]"]`).closest('[data-color-field]'));
                }));
                ['on', 'logo', 'height', 'overlay'].forEach(k => set(`cover[${k}]`, p.cover[k]));
                form.querySelector('[data-overlay-out]').textContent = p.cover.overlay + '%';
                Object.entries(p.show).forEach(([k, v]) => set(`show[${k}]`, v));
                Object.entries(p.badges).forEach(([k, v]) => set(`badges[${k}]`, v));
                // شكل الشريط السفلي من القالب، والأسماء التي كتبها التاجر تبقى (TAS-3412)
                ['style', 'active', 'center', 'raised', 'height', 'icon_size', 'shadow', 'opacity', 'radius', 'inset', 'border'].forEach(k => set(`bottomnav[${k}]`, p.bottomnav[k]));
                ['bg', 'accent', 'fg'].forEach(k => { set(`bottomnav[${k}_on]`, p.bottomnav[k]); if (p.bottomnav[k]) set(`bottomnav[${k}]`, p.bottomnav[k]); });
                form.querySelectorAll('[data-range]').forEach(paintRange);
                paintCover(); contrast();
            };
            form.querySelectorAll('[data-template]').forEach(r => r.addEventListener('change', () => { snap(); applyPreset(r.value); settle(); refresh(); }));
            document.querySelector('[data-reset-template]').addEventListener('click', () => { snap(); applyPreset(form.querySelector('[data-template]:checked').value); settle(); refresh(); });

            // نمط الصفحة (TAS-3166): يضبط شكل الأصناف والأقسام وبطاقة الصنف، ويبقى للتاجر تغييرها
            form.querySelectorAll('[data-layout]').forEach(r => r.addEventListener('change', () => {
                const p = LAYOUT_SETS[r.value] || {};
                ['cats', 'items'].forEach(k => { if (p[k]) set(k, p[k]); });
                Object.entries(p.art || {}).forEach(([k, v]) => set(`art[${k}]`, v));
                if (r.value === 'app' && form.querySelector('[name=search]:checked')?.value === 'off') set('search', 'header');
                settle();
            }));
            // ترتيب عناصر الشريط العلوي والتبويبات بالأسهم
            const paintSort = list => [...list.children].forEach((li, i, all) => { li.querySelector('[data-sort-move="-1"]').disabled = i === 0; li.querySelector('[data-sort-move="1"]').disabled = i === all.length - 1; });
            form.querySelectorAll('[data-sortable]').forEach(list => {
                paintSort(list);
                list.addEventListener('click', e => {
                    const b = e.target.closest('[data-sort-move]'); if (!b) return;
                    snap(); const li = b.closest('li');
                    if (b.dataset.sortMove === '-1') li.previousElementSibling?.before(li); else li.nextElementSibling?.after(li);
                    paintSort(list); settle(); b.disabled ? li.querySelector('[data-sort-move]:not(:disabled)')?.focus() : b.focus(); later();
                });
            });
            // العروض المختارة: بحث بالاسم، وحد أقصى للأصناف
            const offersQ = form.querySelector('[data-offers-q]');
            offersQ?.addEventListener('input', () => { const q = offersQ.value.trim().toLowerCase(); form.querySelectorAll('[data-offer-name]').forEach(l => { l.hidden = q !== '' && !l.dataset.offerName.includes(q); }); });
            form.querySelector('[data-offers-list]')?.addEventListener('change', e => {
                if (e.target.checked && form.querySelectorAll('[name="offers[ids][]"]:checked').length > OFFERS_MAX) { e.target.checked = false; window.toast?.(@js(__('العروض المختارة حتى :n صنفًا.', ['n' => MenuDesign::OFFERS_MAX])), 'warning'); }
            });

            // ترتيب الكتل بالأسهم
            orderBox.addEventListener('click', e => {
                const b = e.target.closest('[data-move]'); if (!b) return;
                snap(); const li = b.closest('li');
                if (b.dataset.move === '-1') li.previousElementSibling?.before(li); else li.nextElementSibling?.after(li);
                paintOrder(); settle(); b.disabled ? li.querySelector('[data-move]:not(:disabled)')?.focus() : b.focus(); later();
            });
            paintOrder();
            form.querySelectorAll('[data-feature-icon]').forEach(s => s.addEventListener('change', paintIcons));
            const picker = document.getElementById('iconPicker');
            let pickFor = null;
            // البحث في مكتبة الأيقونات بالاسم (#47)، والنتائج أزرار data-pick كأيقونات المنيو
            const iq = picker.querySelector('[data-icon-q]'), iRes = picker.querySelector('[data-icon-results]'), iEmpty = picker.querySelector('[data-icon-empty]');
            const findIcons = (q, best = false) => fetch(`${URL_ICONS}?for=menu&q=${encodeURIComponent(q)}${best ? '&best=1' : ''}`, {headers: {Accept: 'application/json'}}).then(r => r.ok ? r.json() : {icons: []}).then(j => j.icons || []).catch(() => []);
            // يضيف الأيقونة إلى القائمة وخريطة الرسم ثم يختارها
            const useIcon = (sel, icon) => {
                ICONS[icon.key] ||= icon.svg.replace('size-6', 'size-5');
                if (![...sel.options].some(o => o.value === icon.key)) sel.add(new Option(icon.name, icon.key));
                sel.value = icon.key;
                sel.dispatchEvent(new Event('change', {bubbles: true}));
            };
            let found = {}, iTimer = null, iSeq = 0;
            const runSearch = async () => {
                const q = iq.value.trim(), n = ++iSeq;
                if (q.length < 2) { iRes.hidden = true; iEmpty.classList.add('hidden'); return; }
                const icons = await findIcons(q);
                if (n !== iSeq) return;
                found = Object.fromEntries(icons.map(i => [i.key, i]));
                iRes.replaceChildren(...icons.map(i => {
                    const b = document.createElement('button');
                    b.type = 'button'; b.dataset.pick = i.key; b.title = i.name;
                    b.className = picker.querySelector('[data-icon-grid] [data-pick]').className;
                    b.setAttribute('aria-pressed', String(pickFor?.value === i.key));
                    b.innerHTML = i.svg; const t = document.createElement('span'); t.className = 'line-clamp-1'; t.textContent = i.name; b.append(t);
                    return b;
                }));
                iRes.hidden = !icons.length; iEmpty.classList.toggle('hidden', !!icons.length);
            };
            iq.addEventListener('input', () => { clearTimeout(iTimer); iTimer = setTimeout(runSearch, 250); });
            iq.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(iTimer); runSearch(); } });
            form.querySelectorAll('[data-icon-pick]').forEach(b => b.addEventListener('click', () => {
                const row = b.closest('[data-feature]');
                pickFor = row.querySelector('[data-feature-icon]');
                picker.querySelectorAll('[data-icon-grid] [data-pick]').forEach(o => o.setAttribute('aria-pressed', o.dataset.pick === pickFor.value));
                // الأيقونات المناسبة لاسم الميزة أولًا
                iq.value = row.querySelector('input[name$="[text]"]').value.trim();
                runSearch();
                picker.showModal();
            }));
            // أيقونة التبويب من مكتبة الأيقونات (TAS-3166)
            form.querySelectorAll('[data-tab-icon-pick]').forEach(b => b.addEventListener('click', () => {
                const li = b.closest('li'); pickFor = li.querySelector('[data-tab-icon]');
                picker.querySelectorAll('[data-icon-grid] [data-pick]').forEach(o => o.setAttribute('aria-pressed', o.dataset.pick === pickFor.value));
                iq.value = pickFor.dataset.tabName; runSearch(); picker.showModal();
            }));
            form.querySelectorAll('[data-tab-icon]').forEach(sel => sel.addEventListener('change', () => {
                if (![...sel.options].some(o => o.value === sel.value)) sel.add(new Option(sel.value, sel.value));
                sel.closest('li').querySelector('[data-tab-ico]').innerHTML = ICONS[sel.value] || '';
            }));
            picker.addEventListener('click', e => {
                const o = e.target.closest('[data-pick]');
                if (!o || !pickFor) return;
                if (found[o.dataset.pick]) useIcon(pickFor, found[o.dataset.pick]);
                else { if (![...pickFor.options].some(x => x.value === o.dataset.pick)) pickFor.add(new Option(o.dataset.pick, o.dataset.pick)); pickFor.value = o.dataset.pick; pickFor.dispatchEvent(new Event('change', {bubbles: true})); }
                pickFor.dataset.manual = '1';
                picker.close();
            });
            // الأيقونة تأتي حسب اسم الميزة ما لم يخترها التاجر بنفسه
            form.querySelectorAll('[data-feature]').forEach(row => {
                const sel = row.querySelector('[data-feature-icon]'), text = row.querySelector('input[name$="[text]"]');
                sel.addEventListener('input', () => { sel.dataset.manual = '1'; });
                if (text.value.trim() && sel.value !== 'star') sel.dataset.manual = '1';
                text.addEventListener('change', async () => {
                    if (sel.dataset.manual === '1' || text.value.trim().length < 2) return;
                    const [icon] = await findIcons(text.value.trim(), true);
                    if (icon) { snap(); useIcon(sel, icon); settle(); later(); }
                });
            });

            // التراجع: لقطة من الحقول قبل كل تعديل (حتى 30)
            const undoBtn = document.querySelector('[data-undo]'), history = [];
            const state = () => ({fields: [...form.elements].filter(el => el.name && el.type !== 'file' && el.type !== 'hidden' || el.name === 'order[]').map(el => [el, el.type === 'checkbox' || el.type === 'radio' ? el.checked : el.value]), order: [...orderBox.children].map(li => li.dataset.block)});
            let last = state();
            function snap() { history.push(last); if (history.length > 30) history.shift(); undoBtn.disabled = false; }
            const settle = () => { last = state(); };
            undoBtn.addEventListener('click', () => {
                const s = history.pop(); if (!s) return;
                s.fields.forEach(([el, v]) => { if (el.type === 'checkbox' || el.type === 'radio') el.checked = v; else if (el.name !== 'order[]') el.value = v; });
                setOrder(s.order); paintIcons(); paintCover(); paintLogo(); paintFtBg(); form.querySelectorAll('[data-color-field]').forEach(paintColor); contrast();
                form.querySelector('[data-overlay-out]').textContent = form.querySelector('[name="cover[overlay]"]').value + '%';
                last = state(); undoBtn.disabled = !history.length; refresh();
            });

            // تحذير التباين: النص على الخلفية والبطاقات، ولون التمييز على الخلفية (WCAG)
            const SYS = @js(collect(['light', 'dark'])->mapWithKeys(fn ($m) => [$m => collect($sysColor)->map(fn ($t) => $sys[$m][$t])])->all());
            const lum = hex => { const c = [1, 3, 5].map(i => parseInt(hex.slice(i, i + 2), 16) / 255).map(v => v <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4); return .2126 * c[0] + .7152 * c[1] + .0722 * c[2]; };
            const ratio = (a, b) => { const [x, y] = [lum(a), lum(b)].sort((m, n) => n - m); return (x + .05) / (y + .05); };
            const colorOf = (m, k) => form.querySelector(`[name="${m}[${k}_on]"]`).checked ? form.querySelector(`[name="${m}[${k}]"]`).value : SYS[m][k];
            function contrast() {
                const box = form.querySelector('[data-contrast]'), mode = form.querySelector('[name=mode]:checked')?.value, out = [];
                const labels = {light: @js(__('الوضع الفاتح')), dark: @js(__('الوضع الداكن'))};
                (mode === 'toggle' ? ['light', 'dark'] : [mode]).forEach(m => {
                    if (ratio(colorOf(m, 'text'), colorOf(m, 'bg')) < 4.5) out.push(`${labels[m]}: ${@js(__('النص صعب القراءة على الخلفية'))}`);
                    if (ratio(colorOf(m, 'text'), colorOf(m, 'card')) < 4.5) out.push(`${labels[m]}: ${@js(__('النص صعب القراءة على البطاقات'))}`);
                    if (ratio(colorOf(m, 'accent'), colorOf(m, 'bg')) < 3) out.push(`${labels[m]}: ${@js(__('لون التمييز (الأسعار) باهت على الخلفية'))}`);
                });
                box.innerHTML = out.length ? `<b class="block">${@js(__('تنبيه التباين'))}</b>` + out.map(t => `<span class="block">• ${t}</span>`).join('') : '';
                box.classList.toggle('hidden', !out.length);
            }
            form.addEventListener('input', e => { if (e.target.closest('[data-colors]') || e.target.name === 'mode') contrast(); });
            form.addEventListener('change', e => { if (e.target.closest('[data-colors]') || e.target.name === 'mode') contrast(); });
            contrast();
            // لقطة التراجع: قبل أول تعديل في كل حقل نصي، ومع كل اختيار
            form.addEventListener('focusin', e => { if (e.target.matches('input:not([type=checkbox]):not([type=radio]):not([type=file]), textarea, select')) settle(); });
            form.addEventListener('change', e => { if (!e.target.matches('[type=file], [data-template]')) { snap(); settle(); } }, true);
            form.querySelectorAll('[data-file]').forEach(inp => inp.addEventListener('change', () => {
                const k = inp.dataset.file; if (files[k]) URL.revokeObjectURL(files[k]);
                files[k] = inp.files[0] ? URL.createObjectURL(inp.files[0]) : null;
                if (inp.files[0] && k === 'logo') set('logo[src]', 'own');
                else if (inp.files[0] && k === 'bg') set('bg[kind]', 'image');
                else if (inp.files[0]) set('cover[on]', 1), paintCover();
                refresh();
            }));
            // صورة الميزة: تظهر في الصف وفي المعاينة قبل الحفظ
            form.querySelectorAll('[data-feature-file]').forEach(inp => inp.addEventListener('change', () => {
                const row = inp.closest('[data-feature]'), i = [...form.querySelectorAll('[data-feature]')].indexOf(row);
                if (featureFiles[i]) URL.revokeObjectURL(featureFiles[i]);
                featureFiles[i] = inp.files[0] ? URL.createObjectURL(inp.files[0]) : null;
                if (featureFiles[i]) { const im = row.querySelector('[data-feature-img]'); im.src = featureFiles[i]; im.hidden = false; row.querySelector('[data-feature-remove]').hidden = false; row.querySelector('[name^="features_image_remove"]').checked = false; }
                refresh();
            }));
            form.querySelectorAll('[name^="features_image_remove"]').forEach(c => c.addEventListener('change', () => { c.closest('[data-feature]').querySelector('[data-feature-img]').hidden = c.checked; }));
            const paintFtBg = () => { form.querySelector('[data-ft-bg-color]').hidden = form.querySelector('[data-ft-bg]:checked')?.value !== 'color'; };
            form.querySelectorAll('[data-ft-bg]').forEach(r => r.addEventListener('change', paintFtBg));
            // موضع الشريط: أول الصفحة أو آخرها في «ترتيب الصفحة»
            form.querySelectorAll('[data-ft-pos]').forEach(b => b.addEventListener('click', () => {
                const li = orderBox.querySelector('[data-block="features"]');
                b.dataset.ftPos === 'top' ? orderBox.prepend(li) : orderBox.append(li);
                set('features[on]', 1); paintOrder(); snap(); settle(); later();
                window.toast?.(b.dataset.ftPos === 'top' ? @js(__('نُقل الشريط إلى أعلى المنيو.')) : @js(__('نُقل الشريط إلى أسفل المنيو.')), 'success');
            }));
            // «الأكثر طلبًا» (TAS-3636): مكانه في «ترتيب الصفحة» (أعلاها، أو قبل الأصناف، أو بعدها)، واختيار أصنافه يدويًا
            form.querySelectorAll('[data-popular-pos]').forEach(b => b.addEventListener('click', () => {
                snap();
                const li = orderBox.querySelector('[data-block="popular"]'), menu = orderBox.querySelector('[data-block="menu"]'), pos = b.dataset.popularPos;
                pos === 'top' ? orderBox.prepend(li) : pos === 'before' ? menu.before(li) : menu.after(li);
                set('show[popular_row]', 1); paintOrder(); settle(); later();
                window.toast?.({top: @js(__('نُقل «الأكثر طلبًا» إلى أعلى الصفحة.')), before: @js(__('نُقل «الأكثر طلبًا» قبل الأصناف.')), bottom: @js(__('نُقل «الأكثر طلبًا» بعد الأصناف.'))}[pos], 'success');
            }));
            // زاوية الصورة للسعر بشكل فقط: النص يظهر الملاحظة
            const paintPriceNote = () => { form.querySelector('[data-price-corner-note]').hidden = form.querySelector('[name="art[price]"]:checked')?.value !== 'plain'; };
            form.querySelectorAll('[name="art[price]"]').forEach(r => r.addEventListener('change', paintPriceNote)); paintPriceNote();
            const paintPopular = () => { form.querySelector('[data-popular-pick]').hidden = form.querySelector('[name="popular[source]"]:checked')?.value !== 'manual'; form.querySelector('[data-popular-place]').hidden = form.querySelector('[name="popular[as]"]:checked')?.value !== 'block'; };
            form.querySelectorAll('[name="popular[source]"], [name="popular[as]"]').forEach(r => r.addEventListener('change', paintPopular));
            const popularQ = form.querySelector('[data-popular-q]');
            popularQ?.addEventListener('input', () => { const q = popularQ.value.trim().toLowerCase(); form.querySelectorAll('[data-popular-name]').forEach(l => { l.hidden = q !== '' && !l.dataset.popularName.includes(q); }); });
            form.querySelector('[data-popular-list]')?.addEventListener('change', e => {
                if (e.target.checked && form.querySelectorAll('[name="popular[ids][]"]:checked').length > {{ MenuDesign::POPULAR_MAX }}) { e.target.checked = false; window.toast?.(@js(__('«الأكثر طلبًا» حتى :n صنفًا.', ['n' => MenuDesign::POPULAR_MAX])), 'warning'); }
            });
            form.addEventListener('input', e => { if (!e.target.matches('[type=file], [data-offers-q], [data-popular-q]')) later(); });
            form.addEventListener('change', e => { if (!e.target.matches('[type=file], [data-template]')) later(); });
            // الشعار الخاص: حقل الرفع يظهر عند اختياره
            const paintLogo = () => { form.querySelector('[data-logo-own]').hidden = form.querySelector('[data-logo-src]:checked')?.value !== 'own'; };
            form.querySelectorAll('[data-logo-src]').forEach(r => r.addEventListener('change', paintLogo));
            form.querySelectorAll('[data-follow]').forEach(r => r.addEventListener('change', () => { form.querySelector('[data-design-body]').disabled = r.value === 'default' && r.checked; }));

            document.querySelectorAll('[data-device]').forEach(b => b.addEventListener('click', () => {
                device = b.dataset.device; document.querySelectorAll('[data-device]').forEach(x => x.setAttribute('aria-pressed', x === b)); fit();
            }));
            document.querySelectorAll('[data-lang]').forEach(b => b.addEventListener('click', () => {
                lang = b.dataset.lang; document.querySelectorAll('[data-lang]').forEach(x => x.setAttribute('aria-pressed', x === b)); refresh();
            }));
            document.querySelector('[data-preview-dark]').addEventListener('click', e => {
                dark = !dark; e.currentTarget.setAttribute('aria-pressed', dark);
                if (form.querySelector('[name=mode]:checked')?.value === 'toggle') frame.contentDocument?.documentElement.classList.toggle('dark', dark);
            });
            new ResizeObserver(fit).observe(box.parentElement); fit(); refresh();
        })();
    </script>
    @endif
</x-layouts.app>
