@php
    $D = \App\Wallet\CardDesign::class;
    $tpl = old('template', $design['template']);
    $fields = old('fields', $design['fields']);
    // ترتيب القائمة: الظاهر بترتيبه ثم المخفي
    $order = old('order', array_values(array_unique([...$design['fields'], ...array_keys($D::FIELDS)])));
    $places = old('places', $design['places']);
    $labels = old('labels', $design['labels']);
    $contacts = old('contacts', $design['contacts']);
    $custom = [
        'bg' => old('bg', $design['bg'] ?? $colors['bg']),
        'fg' => old('fg', $design['fg'] ?? $colors['fg']),
        'label' => old('label', $design['label'] ?? $colors['label']),
    ];
    $val = fn (string $k) => old($k, $design[$k]);
    $money = fn ($v) => number_format((float) $v, 2);
    $locale = app()->getLocale();
    $jsText = ['title' => __('بطاقة العميل'), 'back' => __('خلف البطاقة'), 'show' => __('اعرض الرمز عند الدفع لتُحتسب لك النقاط أو تستبدلها.'), 'poster' => __('شكل البطاقة في آيفون بنظام iOS 27 وما بعده.'), 'free' => __('قسائم مجانية'), 'stamps' => __('الأختام'), 'waiting' => __('طلبات بانتظارك'), 'employee' => __('الموظف'), 'employeeName' => auth()->user()->name, 'branch' => __('الفرع'), 'branchName' => __('الفرع الرئيسي')];
    $radio = fn (string $name, string $value, string $text, $current, bool $required = false) => '<label class="chip cursor-pointer"><input type="radio" name="'.$name.'" value="'.e($value).'" class="sr-only"'.($current === $value ? ' checked' : '').($required ? ' required' : '').'>'.e($text).'</label>';
@endphp
<x-layouts.app :title="__('تصميم بطاقة العميل')">
    <x-slot:subtitle>{{ __('شكل بطاقة العميل في محافظ الجوال (Apple Wallet، Google Wallet) وفي صفحتها العامة. التصميم الجديد يصل إلى البطاقات المضافة إلى المحافظ تلقائيًا.') }}</x-slot:subtitle>
    <x-slot:actions>
        <a href="{{ route('loyalty.index') }}" class="btn btn-ghost">{{ __('برنامج الولاء') }}</a>
    </x-slot:actions>

    @unless ($enabled)
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950/50 dark:text-amber-200">{{ __('برنامج الولاء موقوف، فلا تظهر النقاط وقيمتها على البطاقة حتى تفعّله.') }}</div>
    @endunless

    <form method="POST" action="{{ route('loyalty.card.update') }}" enctype="multipart/form-data" id="cardForm" class="grid items-start gap-6 lg:grid-cols-5">
        @csrf @method('PUT')
        <div class="min-w-0 space-y-6 lg:col-span-3">
            {{-- القوالب الجاهزة ثم الألوان بحرية --}}
            <section class="card space-y-3">
                <div>
                    <div class="font-bold">{{ __('القالب والألوان') }}</div>
                    <p class="text-xs text-slate-500">{{ __('ابدأ بقالب جاهز ثم عدّل أي لون، فتتحول البطاقة إلى ألوانك.') }}</p>
                </div>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    @foreach ($D::TEMPLATES as $key => $t)
                        @php $p = $palettes[$key] ?? $custom; @endphp
                        <label class="cursor-pointer">
                            <input type="radio" name="template" value="{{ $key }}" required class="peer sr-only" @checked($tpl === $key)>
                            <span class="flex items-center gap-2 rounded-xl border border-slate-200 p-2 text-sm peer-checked:border-brand-600 peer-checked:ring-2 peer-checked:ring-brand-100 peer-focus-visible:ring-2 dark:border-slate-700">
                                <span class="flex h-9 w-14 shrink-0 flex-col justify-end gap-0.5 rounded-lg p-1.5" data-swatch="{{ $key }}" style="background: {{ $p['bg'] }}; box-shadow: inset 0 0 0 1px rgb(0 0 0 / .08)">
                                    <span class="block h-1 w-6 rounded" style="background: {{ $p['label'] }}"></span>
                                    <span class="block h-1.5 w-9 rounded" style="background: {{ $p['fg'] }}"></span>
                                </span>
                                <span class="min-w-0 font-medium leading-tight">{{ __($t['name']) }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                <div class="grid gap-3 border-t border-slate-200 pt-3 sm:grid-cols-2 dark:border-slate-800">
                    @foreach (['bg' => __('لون الخلفية'), 'fg' => __('لون النص'), 'label' => __('لون التسميات')] as $k => $l)
                        <label class="flex items-center gap-2 text-sm">
                            <input type="color" name="{{ $k }}" value="{{ $custom[$k] }}" data-color class="h-9 w-12 shrink-0 cursor-pointer rounded-lg border border-slate-300 bg-white p-0.5 dark:border-slate-700 dark:bg-slate-950">
                            <span class="font-medium">{{ $l }}</span>
                        </label>
                    @endforeach
                    <div class="flex items-center gap-2 text-sm">
                        <input type="color" name="title_color" value="{{ $val('title_color') ?? $custom['fg'] }}" @disabled(! $val('title_color')) class="h-9 w-12 shrink-0 cursor-pointer rounded-lg border border-slate-300 bg-white p-0.5 disabled:opacity-40 dark:border-slate-700 dark:bg-slate-950" aria-label="{{ __('لون العنوان') }}">
                        <label class="inline-flex items-center gap-2 font-medium"><input type="checkbox" id="titleColorOn" @checked($val('title_color'))> {{ __('لون خاص للعنوان') }}</label>
                    </div>
                    <p id="contrastWarn" class="hidden text-xs text-amber-700 sm:col-span-2 dark:text-amber-300">{{ __('بعض الألوان غير مقروءة على الخلفية، فسيُستخدم بدلها لون تلقائي.') }}</p>
                </div>
            </section>

            {{-- الخلفية --}}
            <section class="card space-y-3">
                <div class="font-bold">{{ __('الخلفية') }}</div>
                <div class="flex flex-wrap gap-2">
                    @foreach ($D::BACKGROUNDS as $k => $l){!! $radio('bg_style', $k, __($l), $val('bg_style')) !!}@endforeach
                </div>
                <label data-when-bg="gradient" class="flex items-center gap-2 text-sm">
                    <input type="color" name="bg2" value="{{ $val('bg2') ?? \App\Support\CustomTheme::mix($custom['bg'], '#000000', 0.35) }}" class="h-9 w-12 shrink-0 cursor-pointer rounded-lg border border-slate-300 bg-white p-0.5 dark:border-slate-700 dark:bg-slate-950">
                    <span class="font-medium">{{ __('اللون الثاني للتدرج') }}</span>
                </label>
                <div data-when-bg="image">
                    <input type="file" id="bg_file" name="bg_file" accept="image/png,image/jpeg,image/webp" class="input" aria-label="{{ __('صورة الخلفية') }}">
                    <p class="mt-1 text-xs text-slate-500">{{ __('صورة بنسبة البطاقة (مثل 1012×638)، وتُقص من الوسط، وتُغطّى بطبقة من لون الخلفية لتبقى الكتابة مقروءة.') }}</p>
                    @if ($design['bg_image'])
                        <label class="mt-2 inline-flex items-center gap-2 text-sm"><input type="checkbox" name="remove_bg" value="1"> {{ __('حذف صورة الخلفية') }}</label>
                    @endif
                </div>
                <p class="text-xs text-slate-500">{{ __('تطبيقا المحفظة يقبلان لون خلفية واحدًا، فيظهر فيهما اللون الأول، والتدرج في الشريط. أما الصورة فتظهر كاملة في الصفحة العامة، ولإظهارها في المحفظة ارفعها صورةً للشريط.') }}</p>
            </section>

            {{-- الشعار والعلامة والخط --}}
            <section class="card space-y-4">
                <div class="font-bold">{{ __('الشعار والعلامة') }}</div>
                <div>
                    <label class="label" for="logo_file">{{ __('شعار البطاقة') }}</label>
                    <input type="file" id="logo_file" name="logo_file" accept="image/png,image/jpeg,image/webp" class="input">
                    <p class="mt-1 text-xs text-slate-500">{{ $design['logo'] ? __('للبطاقة شعار خاص بها.') : __('بلا شعار خاص يُستخدم شعار المنشأة.') }} {{ __('PNG بخلفية شفافة أفضل.') }}</p>
                    @if ($design['logo'])
                        <label class="mt-2 inline-flex items-center gap-2 text-sm"><input type="checkbox" name="remove_logo" value="1"> {{ __('حذف الشعار الخاص والرجوع إلى شعار المنشأة') }}</label>
                    @endif
                </div>
                <div>
                    <input type="hidden" name="logo_plate" value="0">
                    <label class="inline-flex items-start gap-2 text-sm"><input type="checkbox" name="logo_plate" value="1" class="mt-1" @checked(old('logo_plate', $design['logo_plate']))>
                        <span><span class="font-medium">{{ __('لوحة بيضاء خلف الشعار الملوّن') }}</span><span class="block text-xs text-slate-500">{{ __('تُظهر الشعار الملوّن على البطاقة الداكنة. ألغها ليظهر الشعار كما رفعته بلا خلفية.') }}</span></span></label>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <div class="label">{{ __('مكان الشعار') }}</div>
                        <div class="flex flex-wrap gap-2">@foreach ($D::LOGO_PLACES as $k => $l){!! $radio('logo_place', $k, __($l), $val('logo_place')) !!}@endforeach</div>
                    </div>
                    <div>
                        <div class="label">{{ __('حجم الشعار') }}</div>
                        <div class="flex flex-wrap gap-2">@foreach ($D::LOGO_SIZES as $k => $l){!! $radio('logo_size', $k, __($l), $val('logo_size')) !!}@endforeach</div>
                    </div>
                </div>
                <p class="-mt-2 text-xs text-slate-500">{{ __('مكان الشعار وحجمه للصفحة العامة؛ فتطبيقا المحفظة يضعان الشعار في مكانه الثابت.') }}</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <input type="hidden" name="brand" value="0">
                        <label class="label inline-flex items-center gap-2"><input type="checkbox" name="brand" value="1" @checked($val('brand'))> {{ __('إظهار اسم العلامة') }}</label>
                        <input type="text" name="brand_text" value="{{ $val('brand_text') }}" maxlength="40" dir="auto" class="input" placeholder="{{ $store }}" aria-label="{{ __('اسم العلامة') }}">
                    </div>
                    {{-- هوية فرع للبطاقة (TAS-2971): تظهر فقط حين تمنح المنصة الميزة ويكون لفرع هوية فعّالة --}}
                    @if ($brandBranches->isNotEmpty() || $val('branch'))
                        <div>
                            <label class="label" for="card-branch">{{ __('هوية البطاقة') }}</label>
                            <select id="card-branch" name="branch" class="input">
                                <option value="">{{ __('هوية المنشأة') }}</option>
                                @foreach ($brandBranches as $b)<option value="{{ $b->id }}" @selected((int) $val('branch') === $b->id)>{{ \App\Support\BranchBrand::name($b, null, 'ar') }} · {{ $b->name }}</option>@endforeach
                            </select>
                            <p class="mt-1 text-xs text-slate-500">{{ __('اسم العلامة وشعارها على البطاقة من الفرع المختار. يظهر التغيير بعد الحفظ.') }}</p>
                        </div>
                    @endif
                    <div>
                        <label class="label" for="font">{{ __('الخط') }}</label>
                        <select id="font" name="font" class="input">
                            @foreach (\App\Support\CustomTheme::FONTS as $k => [$n])<option value="{{ $k }}" @selected($val('font') === $k)>{{ __($n) }}</option>@endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-500">{{ __('للصفحة العامة؛ وخط المحفظة يحدده الجوال.') }}</p>
                    </div>
                </div>
            </section>

            {{-- الشريط --}}
            <section class="card space-y-3">
                <div class="font-bold">{{ __('الشريط') }}</div>
                <div class="flex flex-wrap gap-2">@foreach ($D::STRIPS as $k => $l){!! $radio('strip', $k, __($l), $val('strip'), true) !!}@endforeach</div>
                <div id="stripUpload" @class(['hidden' => $val('strip') !== 'image'])>
                    <input type="file" id="strip_file" name="strip_file" accept="image/png,image/jpeg,image/webp" class="input" aria-label="{{ __('صورة الشريط') }}">
                    <p class="mt-1 text-xs text-slate-500">{{ __('صورة عريضة بنسبة 375×144 تقريبًا (مثل 1125×432)، وتُقص من الوسط.') }}</p>
                </div>
                <div>
                    <label class="label" for="strip_text">{{ __('النص على الشريط') }}</label>
                    <input type="text" id="strip_text" name="strip_text" value="{{ $val('strip_text') }}" maxlength="40" dir="auto" class="input" placeholder="{{ __('مثال: نقاطك في نادي القهوة') }}">
                    <p class="mt-1 text-xs text-slate-500">{{ __('يظهر على الشريط فوق الحقل الرئيسي بدل تسميته، أو وحده بخط كبير إن لم يكن هناك حقل رئيسي.') }}</p>
                </div>
            </section>

            {{-- أختام بطاقة الأختام (TAS-3805): تُرسم على وجه البطاقة بشكل يختاره التاجر --}}
            <section class="card space-y-3">
                <div class="font-bold">{{ __('الأختام') }}</div>
                <div class="flex flex-wrap gap-2">@foreach (\App\Wallet\Stamps::SHAPES as $k => $l){!! $radio('stamp', $k, __($l), $val('stamp')) !!}@endforeach</div>
                {{-- ختم من تصميم التاجر (TAS-3946): صورة للمكتمل، وأخرى اختيارية لغير المكتمل --}}
                <div data-when-stamp="image" class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="label" for="stamp_on_file">{{ __('صورة الختم المكتمل') }}</label>
                        <input type="file" id="stamp_on_file" name="stamp_on_file" accept="image/png,image/jpeg,image/webp" class="input">
                        <p class="mt-1 text-xs text-slate-500">{{ $design['stamp_on'] ? __('رُفعت صورة، وصورة جديدة تستبدلها.') : __('PNG مربعة بخلفية شفافة أفضل.') }}</p>
                    </div>
                    <div>
                        <label class="label" for="stamp_off_file">{{ __('صورة الختم غير المكتمل') }}</label>
                        <input type="file" id="stamp_off_file" name="stamp_off_file" accept="image/png,image/jpeg,image/webp" class="input">
                        <p class="mt-1 text-xs text-slate-500">{{ __('اختيارية، وبدونها تظهر صورة المكتمل باهتة.') }}</p>
                        @if ($design['stamp_off'])
                            <label class="mt-2 inline-flex items-center gap-2 text-sm"><input type="checkbox" name="remove_stamp_off" value="1"> {{ __('حذف صورة غير المكتمل') }}</label>
                        @endif
                    </div>
                </div>
                <p class="text-xs text-slate-500">{{ $sample['stamps'] ? __('تظهر أختام العميل على وجه البطاقة، وخانة الهدية بعدها، وتتحدث بعد كل زيارة.') : __('تظهر حين تضيف بطاقة أختام فعّالة من «برنامج الولاء ← أهداف الشراء وبطاقات الأختام».') }}</p>
            </section>

            {{-- الحقول: الظهور والترتيب والمكان والتسمية --}}
            <section class="card space-y-3">
                <div>
                    <div class="font-bold">{{ __('الحقول') }}</div>
                    <p class="text-xs text-slate-500">{{ __('اختر الحقول الظاهرة ورتّبها بالسهمين، وحدد مكان كل حقل وتسميته. في Apple Wallet: حقلان في الرأس، وحقل رئيسي واحد، وأربعة حقول ثانوية، والزائد ينتقل إلى المكان التالي.') }}</p>
                </div>
                <ol id="fieldRows" class="divide-y divide-slate-200 rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-800">
                    @foreach ($order as $k)
                        @continue(! isset($D::FIELDS[$k]))
                        <li class="grid items-center gap-2 p-2 sm:grid-cols-[auto_minmax(0,1fr)_auto]" data-row="{{ $k }}">
                            <input type="hidden" name="order[]" value="{{ $k }}">
                            <label class="flex min-w-0 items-center gap-2 text-sm font-medium">
                                <input type="checkbox" name="fields[]" value="{{ $k }}" @checked(in_array($k, $fields, true))>
                                <span class="truncate">{{ __($D::FIELDS[$k]) }}</span>
                            </label>
                            <div class="grid min-w-0 grid-cols-2 gap-2 sm:grid-cols-[minmax(9.5rem,1.3fr)_1fr_1fr]">
                                <select name="places[{{ $k }}]" class="input col-span-2 !py-1 text-sm sm:col-span-1" aria-label="{{ __('مكان الحقل') }}">
                                    @foreach ($D::PLACES as $pk => $pl)<option value="{{ $pk }}" @selected(($places[$k] ?? 'secondary') === $pk)>{{ __($pl) }}</option>@endforeach
                                </select>
                                <input type="text" name="labels[{{ $k }}][ar]" value="{{ $labels[$k]['ar'] ?? '' }}" maxlength="24" dir="rtl" class="input !py-1 text-sm" placeholder="{{ $D::FIELD_LABELS[$k] }}" aria-label="{{ __('التسمية بالعربية') }}">
                                <input type="text" name="labels[{{ $k }}][en]" value="{{ $labels[$k]['en'] ?? '' }}" maxlength="24" dir="ltr" style="direction: ltr" class="input !py-1 text-sm" placeholder="{{ __($D::FIELD_LABELS[$k], [], 'en') }}" aria-label="{{ __('التسمية بالإنجليزية') }}">
                            </div>
                            <div class="flex gap-1">
                                <button type="button" class="btn btn-ghost !px-2 !py-1" data-move="-1" aria-label="{{ __('أعلى') }}" title="{{ __('أعلى') }}">↑</button>
                                <button type="button" class="btn btn-ghost !px-2 !py-1" data-move="1" aria-label="{{ __('أسفل') }}" title="{{ __('أسفل') }}">↓</button>
                            </div>
                        </li>
                    @endforeach
                </ol>
                <p class="text-xs text-slate-500">{{ __('الرصيد هو المستحق للعميل لدى المتجر. والتسمية الفارغة تعني التسمية الافتراضية.') }}</p>
            </section>

            {{-- مركز خدمة العميل (TAS-3364) --}}
            <section class="card space-y-3">
                <div>
                    <div class="font-bold">{{ __('خدمة العميل في البطاقة') }}</div>
                    <p class="text-xs text-slate-500">{{ __('تتحدث البطاقة في محفظة العميل فور تغيّر حالة طلبه أو رصيده. اختر حقلي «آخر طلب وحالته» و«رصيد بطاقات الهدية والقسائم» من الحقول أعلاه.') }}</p>
                </div>
                <input type="hidden" name="links_set" value="1">
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="offer" value="1" class="mt-1" @checked(old('links_set') ? old('offer') : $design['offer'])>
                    <span><span class="font-medium">{{ __('اعرض البطاقة على العملاء') }}</span><span class="block text-xs text-slate-500">{{ __('زر «أضف بطاقتك إلى المحفظة» في حساب العميل بالمتجر، وفي الفاتورة، وبعد الدفع برابط.') }}</span></span>
                </label>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="links" value="1" class="mt-1" @checked(old('links_set') ? old('links') : $design['links'])>
                    <span><span class="font-medium">{{ __('روابط الخدمة خلف البطاقة') }}</span><span class="block text-xs text-slate-500">{{ __('تتبّع الطلب، والتواصل بشأنه، وطلباتي، وآخر فاتورة، وبطاقات الرصيد لإضافتها إلى المحفظة.') }}</span></span>
                </label>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="notify" value="1" class="mt-1" @checked(old('links_set') ? old('notify') : $design['notify'])>
                    <span><span class="font-medium">{{ __('إشعار على شاشة القفل') }}</span><span class="block text-xs text-slate-500">{{ __('رسالة قصيرة عند تغيّر حالة الطلب أو الرصيد، مثل: «طلبك #1024: جاهز».') }}</span></span>
                </label>
            </section>

            {{-- الرمز --}}
            <section class="card space-y-3">
                <div class="font-bold">{{ __('الرمز') }}</div>
                <div class="flex flex-wrap gap-2">@foreach ($D::BARCODES as $k => $l){!! $radio('barcode', $k, __($l), $val('barcode')) !!}@endforeach</div>
                <div data-when-code>
                    <div class="label">{{ __('النص تحت الرمز') }}</div>
                    <div class="flex flex-wrap gap-2">@foreach ($D::BARCODE_TEXTS as $k => $l){!! $radio('barcode_text', $k, __($l), $val('barcode_text')) !!}@endforeach</div>
                    <input type="text" name="barcode_custom" value="{{ $val('barcode_custom') }}" maxlength="40" dir="auto" data-when-custom class="input mt-2" placeholder="{{ __('مثال: امسح لتجمع النقاط') }}" aria-label="{{ __('النص تحت الرمز') }}">
                </div>
                <p class="text-xs text-slate-500">{{ __('بلا رمز لا يستطيع الكاشير مسح البطاقة، فيبحث عن العميل برقمه أو جواله.') }}</p>
            </section>

            {{-- النصوص --}}
            <section class="card grid gap-4">
                <div class="font-bold">{{ __('النصوص') }}</div>
                <div>
                    <label class="label" for="title">{{ __('عنوان البطاقة') }}</label>
                    <input type="text" id="title" name="title" value="{{ old('title', $design['title']) }}" maxlength="40" dir="auto" class="input" placeholder="{{ __('بطاقة العميل') }}">
                </div>
                <div>
                    <label class="label" for="footer">{{ __('نص التذييل') }}</label>
                    <textarea id="footer" name="footer" rows="2" maxlength="160" dir="auto" class="input" placeholder="{{ __('مثال: اجمع 1000 نقطة واحصل على قهوة مجانًا.') }}">{{ old('footer', $design['footer']) }}</textarea>
                    <p class="mt-1 text-xs text-slate-500">{{ __('يظهر خلف البطاقة في Apple Wallet، وأسفلها في Google Wallet والصفحة العامة.') }}</p>
                </div>
            </section>

            {{-- التواصل على ظهر البطاقة --}}
            <section class="card space-y-3">
                <div>
                    <div class="font-bold">{{ __('التواصل') }}</div>
                    <p class="text-xs text-slate-500">{{ __('روابط وأرقام تظهر خلف البطاقة في Apple Wallet، وروابط في Google Wallet، وأسفل الصفحة العامة.') }}</p>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($D::CONTACTS as $k => [$l, $type])
                        <div @class(['sm:col-span-2' => $k === 'address'])>
                            <label class="label" for="ct_{{ $k }}">{{ __($l) }}</label>
                            <input id="ct_{{ $k }}" name="contacts[{{ $k }}]" value="{{ $contacts[$k] ?? '' }}" @class(['input', 'text-start' => $type !== 'text']) dir="{{ $k === 'address' ? 'auto' : 'ltr' }}"
                                type="{{ ['url' => 'text', 'tel' => 'tel', 'email' => 'email'][$type] ?? 'text' }}" maxlength="{{ $k === 'address' ? 160 : 120 }}"
                                placeholder="{{ ['website' => 'example.com', 'phone' => '+9665XXXXXXXX', 'whatsapp' => '+9665XXXXXXXX', 'email' => 'hello@example.com', 'address' => __('الرياض، حي العليا'), 'instagram' => '@store', 'x' => '@store', 'tiktok' => '@store', 'snapchat' => 'store'][$k] }}">
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- بطاقة الموظف (TAS-3946): تتبع تصميم بطاقة العميل أو تصميمًا مستقلًا --}}
            @php $sv = fn (string $k) => old('staff_'.$k, $staff[$k]); $staffFollow = (string) (int) old('staff_follow', $staff['follow']); @endphp
            <section class="card space-y-3" id="staffCard">
                <div>
                    <div class="font-bold">{{ __('بطاقة الموظف') }}</div>
                    <p class="text-xs text-slate-500">{{ __('بطاقة طلبات الموظف في محفظته. شعار المتجر كبير في وسطها، والاسم بجانب الشعار.') }}</p>
                </div>
                <div class="flex flex-wrap gap-2">{!! $radio('staff_follow', '1', __('مثل بطاقة العميل'), $staffFollow) !!}{!! $radio('staff_follow', '0', __('تصميم مستقل'), $staffFollow) !!}</div>
                <div data-when-staff class="space-y-3 border-t border-slate-200 pt-3 dark:border-slate-800">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="label" for="staff_template">{{ __('القالب') }}</label>
                            <select id="staff_template" name="staff_template" class="input">
                                @foreach ($D::TEMPLATES as $key => $t)<option value="{{ $key }}" @selected($sv('template') === $key)>{{ __($t['name']) }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label class="label" for="staff_logo_file">{{ __('شعار بطاقة الموظف') }}</label>
                            <input type="file" id="staff_logo_file" name="staff_logo_file" accept="image/png,image/jpeg,image/webp" class="input">
                            <p class="mt-1 text-xs text-slate-500">{{ $staff['logo'] ? __('للبطاقة شعار خاص بها.') : __('بلا شعار خاص يُستخدم شعار بطاقة العميل.') }}</p>
                            @if ($staff['logo'])
                                <label class="mt-2 inline-flex items-center gap-2 text-sm"><input type="checkbox" name="remove_staff_logo" value="1"> {{ __('حذف الشعار الخاص') }}</label>
                            @endif
                        </div>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-3">
                        @foreach (['bg' => __('لون الخلفية'), 'fg' => __('لون النص'), 'label' => __('لون التسميات')] as $k => $l)
                            <label class="flex items-center gap-2 text-sm">
                                <input type="color" name="staff_{{ $k }}" value="{{ $sv($k) ?? $staffColors[$k] }}" data-staff-color class="h-9 w-12 shrink-0 cursor-pointer rounded-lg border border-slate-300 bg-white p-0.5 dark:border-slate-700 dark:bg-slate-950">
                                <span class="font-medium">{{ $l }}</span>
                            </label>
                        @endforeach
                    </div>
                    <div>
                        <input type="hidden" name="staff_logo_plate" value="0">
                        <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="staff_logo_plate" value="1" @checked($sv('logo_plate'))> {{ __('لوحة بيضاء خلف الشعار الملوّن') }}</label>
                    </div>
                </div>
            </section>

            <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ التصميم') }}</button></div>
        </div>

        {{-- المعاينة الحية: يبنيها السكربت من النموذج بالقواعد نفسها التي تبني بها الخادم البطاقة --}}
        <aside class="min-w-0 space-y-4 lg:sticky lg:top-4 lg:col-span-2" id="cardPreview">
            <div class="flex flex-wrap gap-1 rounded-2xl bg-slate-100 p-1 text-sm dark:bg-slate-800" role="tablist">
                @foreach (['apple' => 'Apple Wallet', ...($posterOn ? ['poster' => 'iOS 27'] : []), 'google' => 'Google Wallet', 'page' => __('الصفحة العامة'), 'staff' => __('بطاقة الموظف')] as $k => $l)
                    <button type="button" data-pv-tab="{{ $k }}" @class(['flex-1 whitespace-nowrap rounded-full px-3 py-1.5 font-medium', 'bg-white shadow-sm dark:bg-slate-950' => $loop->first])>{{ $l }}</button>
                @endforeach
            </div>
            <div data-pv="apple"></div>
            <div data-pv="poster" class="hidden"></div>
            <div data-pv="google" class="hidden"></div>
            <div data-pv="page" class="hidden"></div>
            <div data-pv="staff" class="hidden"></div>
            <p class="text-center text-xs text-slate-500">{!! __('معاينة تقريبية ببيانات :name. الشكل النهائي يحدده تطبيق المحفظة في الجوال.', ['name' => '<bdi>'.e($sample['name']).'</bdi>']) !!}</p>
        </aside>
    </form>

    <template id="qrSample">{!! \App\Support\Barcode::qrSvg($sample['code'], 96) !!}</template>
    <template id="barSample">{!! \App\Support\Barcode::code128Svg($sample['code'], 44) !!}</template>

    <script>
        (() => {
            const form = document.getElementById('cardForm'), pv = document.getElementById('cardPreview');
            const palettes = @json($palettes), store = @json($store), locale = @json($locale), dir = @json(\App\Support\Locales::dir());
            const T = @json($jsText);
            const defaults = @json(collect($D::FIELD_LABELS)->map(fn ($l) => __($l)));
            const contactLabels = @json(collect($D::CONTACTS)->map(fn ($c) => __($c[0])));
            const limits = @json($D::PLACE_LIMITS);
            const fonts = @json(collect(\App\Support\CustomTheme::FONTS)->map(fn ($f) => $f[1]));
            const sample = @json($sample);
            const storeLogo = @json($storeLogo), savedLogo = @json($logo), stampArt = @json($stampArt);
            let logo = savedLogo, stripImage = @json($stripImage), bgImage = @json($bgImage);
            // التصميم الحر (TAS-3946): صورتا الختم، وشعار بطاقة الموظف
            let stampOn = @json($stampOn), stampOff = @json($stampOff), staffLogo = @json($staffLogo);
            const savedStaffLogo = staffLogo;
            const qr = document.getElementById('qrSample').innerHTML, bar = document.getElementById('barSample').innerHTML;
            const lum = h => { const c = [1, 3, 5].map(i => parseInt(h.substr(i, 2), 16) / 255).map(v => v <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4); return .2126 * c[0] + .7152 * c[1] + .0722 * c[2]; };
            const contrast = (a, b) => { const [x, y] = [lum(a), lum(b)]; return (Math.max(x, y) + .05) / (Math.min(x, y) + .05); };
            const mix = (a, b, t) => '#' + [1, 3, 5].map(i => Math.round(parseInt(a.substr(i, 2), 16) * (1 - t) + parseInt(b.substr(i, 2), 16) * t).toString(16).padStart(2, '0')).join('');
            const rgba = (h, a) => `rgba(${[1, 3, 5].map(i => parseInt(h.substr(i, 2), 16)).join(',')},${a})`;
            const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
            const el = n => form.elements.namedItem(n);
            const val = n => form.querySelector(`[name="${n}"]:checked`)?.value;
            const text = n => (form.querySelector(`[name="${n}"]`)?.value || '').trim();
            const money = v => Number(v).toLocaleString('en', {minimumFractionDigits: 2, maximumFractionDigits: 2});

            // ألوان القالب، والمخصص بنفس قاعدة الخادم (CardDesign::colors)
            function colors() {
                const t = val('template');
                if (t !== 'custom') return palettes[t];
                const bg = el('bg').value, best = contrast('#ffffff', bg) >= contrast('#09090b', bg) ? '#ffffff' : '#09090b';
                const fg = contrast(el('fg').value, bg) >= 4.5 ? el('fg').value : best;
                const label = contrast(el('label').value, bg) >= 3 ? el('label').value : mix(fg, bg, .35);
                return {bg, fg, label};
            }

            // ألوان بطاقة الموظف المستقلة بالقاعدة نفسها (CardDesign::staffColors)
            function staffColors() {
                const t = el('staff_template').value;
                if (t !== 'custom') return palettes[t];
                const bg = el('staff_bg').value, best = contrast('#ffffff', bg) >= contrast('#09090b', bg) ? '#ffffff' : '#09090b';
                const fg = contrast(el('staff_fg').value, bg) >= 4.5 ? el('staff_fg').value : best;
                const label = contrast(el('staff_label').value, bg) >= 3 ? el('staff_label').value : mix(fg, bg, .35);
                return {bg, fg, label};
            }

            // الحقول بأماكنها كما في CardDesign::entries: الظاهر بالترتيب، والزائد عن حد المكان ينتقل إلى التالي
            function entries() {
                const out = {header: [], primary: [], secondary: [], back: []};
                const values = {points: sample.points, value: sample.value, tier: sample.tier, balance: sample.balance, name: sample.name, code: sample.code, order: sample.order, cards: sample.cards, cashback: sample.cashback, visits: sample.visits};
                const types = {points: 'int', value: 'money', balance: 'money', tier: 'text', name: 'text', code: 'text', order: 'text', cards: 'money', cashback: 'money', visits: 'text'};
                form.querySelectorAll('[data-row]').forEach(r => {
                    const f = r.dataset.row;
                    if (!r.querySelector('[name="fields[]"]').checked || values[f] == null) return;
                    let place = r.querySelector(`[name="places[${f}]"]`).value;
                    while (limits[place] !== undefined && out[place].length >= limits[place]) place = place === 'secondary' ? 'back' : 'secondary';
                    const own = text(`labels[${f}][${locale === 'en' ? 'en' : 'ar'}]`);
                    out[place].push({field: f, label: own || defaults[f], value: values[f], type: types[f]});
                });
                return out;
            }
            const shown = x => x.type === 'int' ? Number(x.value).toLocaleString('en') : x.type === 'money' ? `SAR ${money(x.value)}` : x.value;

            function contacts() {
                return Object.keys(contactLabels).map(k => ({k, label: contactLabels[k], v: text(`contacts[${k}]`)})).filter(c => c.v);
            }

            function code(size) {
                const kind = val('barcode'), t = val('barcode_text');
                if (kind === 'none') return '';
                const alt = t === 'none' ? '' : t === 'custom' ? (text('barcode_custom') || sample.code) : sample.code;
                return `<div class="inline-block rounded-lg bg-white p-2 text-center text-[10px] text-slate-700 ${size}">${kind !== 'qr' ? bar : qr}${alt ? `<div class="mt-0.5 ${alt === sample.code ? 'font-mono' : ''}" dir="auto">${esc(alt)}</div>` : ''}</div>`;
            }

            function render() {
                const c = colors(), strip = val('strip'), bgStyle = val('bg_style'), e = entries();
                const title = text('title') || T.title, footer = text('footer'), stripText = text('strip_text');
                const brand = form.querySelector('[name="brand"][type="checkbox"]').checked ? (text('brand_text') || store) : '';
                const titleColor = document.getElementById('titleColorOn').checked ? el('title_color').value : c.fg;
                const bg2 = el('bg2').value;
                document.getElementById('contrastWarn').classList.toggle('hidden', val('template') !== 'custom' || (c.fg === el('fg').value && c.label === el('label').value));
                document.getElementById('stripUpload').classList.toggle('hidden', strip !== 'image');
                form.querySelectorAll('[data-when-bg]').forEach(x => x.classList.toggle('hidden', x.dataset.whenBg !== bgStyle));
                form.querySelector('[data-when-code]').classList.toggle('hidden', val('barcode') === 'none');
                form.querySelectorAll('[data-when-stamp]').forEach(x => x.classList.toggle('hidden', x.dataset.whenStamp !== val('stamp')));
                form.querySelector('[data-when-staff]').classList.toggle('hidden', val('staff_follow') !== '0');
                form.querySelector('[data-when-custom]').classList.toggle('hidden', val('barcode_text') !== 'custom');
                el('title_color').disabled = !document.getElementById('titleColorOn').checked;
                const sw = form.querySelector('[data-swatch="custom"]');
                if (sw) { const k = val('template') === 'custom' ? c : {bg: el('bg').value, fg: el('fg').value, label: el('label').value}; sw.style.background = k.bg; sw.children[0].style.background = k.label; sw.children[1].style.background = k.fg; }

                // الشريط: نقش من لون البطاقة (أو بتدرج الخلفية)، أو صورة التاجر، أو لا شيء
                const stripBg = strip === 'image' && stripImage ? `center/cover no-repeat url("${stripImage}")`
                    : sample.stamps && bgStyle !== 'gradient' ? c.bg
                    : `repeating-linear-gradient(135deg, transparent 0 24px, ${rgba(c.fg, .05)} 24px 26px), linear-gradient(180deg, ${bgStyle === 'gradient' ? c.bg : mix(c.bg, c.fg, .12)}, ${bgStyle === 'gradient' ? bg2 : mix(c.bg, '#000000', .18)})`;
                const lbl = s => `<div class="text-[10px] font-semibold" style="color:${c.label}">${esc(s)}</div>`;
                const logoImg = cls => logo ? `<img src="${logo}" alt="" class="${cls} object-contain">` : '';
                const primary = e.primary[0];
                // الأختام بالقاعدة نفسها في الخادم (Stamps::draw): من اليمين، والممتلئ بلون النص، بلا خانة هدية
                const st = sample.stamps, shape = val('stamp') || 'auto';
                // أشكال الختم بالمسارات نفسها تقريبًا (مركزها 50،50 في مربع 100)
                const svg = {
                    check: '<path d="M30 51 44 66 72 34" fill="none" stroke="currentColor" stroke-width="9" stroke-linecap="round" stroke-linejoin="round"/>',
                    star: '<path d="M50 18 59 40 83 41 64 56 71 79 50 66 29 79 36 56 17 41 41 40Z" fill="currentColor"/>',
                    heart: '<path d="M50 80 21 51A16 16 0 0 1 50 30 16 16 0 0 1 79 51Z" fill="currentColor"/>',
                    cup: '<path d="M26 40h42l-4 32H30Z" fill="currentColor"/><path d="M68 46a10 10 0 0 1 0 20M20 79h54M38 22c-4 4 4 8 0 12M52 22c-4 4 4 8 0 12" fill="none" stroke="currentColor" stroke-width="5" stroke-linecap="round"/>',
                };
                // الأختام بالقاعدة نفسها في الخادم (Stamps::draw): من اليمين، والممتلئ بلون النص، وعدد الصفوف الذي يعطي أكبر ختم
                const stamps = (w, h) => {
                    if (!st) return '';
                    const slots = st.of;
                    let rows = 1, per = slots, cellPx = 0;
                    for (let r = 1; r <= Math.min(4, slots); r++) { const p = Math.ceil(slots / r), size = Math.min(w / p, h / r); if (size > cellPx) [rows, per, cellPx] = [r, p, size]; }
                    const d = Math.floor(cellPx * .8);
                    // خانة كل عمود عرض المساحة على عدد الأعمدة، وكل صف ارتفاعه على عدد الصفوف (TAS-3947، كالخادم)
                    const cw = w / per, ch = h / rows;
                    const cell = (i) => {
                        const on = i < st.have;
                        // صورة التاجر (TAS-3946): المكتمل، وغير المكتمل أو المكتمل باهتًا
                        if (shape === 'image' && stampOn) {
                            const s = Math.floor(cellPx * .9), src = on ? stampOn : (stampOff || stampOn);
                            return `<img src="${src}" alt="" style="width:${s}px;height:${s}px;object-fit:contain;${!on && !stampOff ? 'opacity:.3' : ''}">`;
                        }
                        // رسم النشاط (TAS-3944، BUG-5124): كبير بلا دائرة وعليه الشعار، والمكتسب بلون النص كاملًا وغير المكتسب باهت
                        if (shape === 'auto' && stampArt.real) {
                            // المقهى: الكوب الواقعي بالشعار كما يرسمه الخادم (TAS-3949)
                            return `<img src="${stampArt.real[on ? 0 : 1]}" alt="" style="height:${Math.floor(Math.min(ch * .86, cw * .9 / .74))}px">`;
                        }
                        if (shape === 'auto') {
                            const b = stampArt.box, mark = logo && b ? `<span style="position:absolute;left:${b[0]}%;top:${b[1]}%;width:${b[2]}%;height:${b[3]}%;background:${on ? c.bg : mix(c.bg, c.fg, .18)};-webkit-mask:url('${logo}') center/contain no-repeat;mask:url('${logo}') center/contain no-repeat"></span>` : '';
                            const s = Math.floor(cellPx * .94);
                            return `<span style="position:relative;display:block;width:${s}px;height:${s}px;color:${on ? c.fg : rgba(c.fg, .35)}"><svg viewBox="0 0 100 100" class="h-full w-full">${stampArt.svg}</svg>${mark}</span>`;
                        }
                        const tone = on ? c.bg : rgba(c.fg, .4);
                        const inner = shape === 'logo' && logo
                            ? `<span class="h-3/5 w-3/5" style="background:${tone};-webkit-mask:url('${logo}') center/contain no-repeat;mask:url('${logo}') center/contain no-repeat"></span>`
                            : `<svg viewBox="0 0 100 100" class="h-full w-full" style="color:${tone}">${svg[svg[shape] ? shape : 'check']}</svg>`;
                        return `<span class="flex items-center justify-center rounded-full" style="width:${d}px;height:${d}px;${on ? `background:${c.fg}` : `border:2px solid ${rgba(c.fg, .35)}`}">${inner}</span>`;
                    };
                    const cells = Array.from({length: slots}, (_, i) => `<div class="flex shrink-0 items-center justify-center" style="width:${cw}px">${cell(i)}</div>`);
                    const lines = Array.from({length: rows}, (_, r) => `<div class="flex justify-center" style="height:${ch}px">${cells.slice(r * per, (r + 1) * per).join('')}</div>`);
                    return `<div class="flex flex-col" dir="rtl">${lines.join('')}</div>`;
                };

                // Apple Wallet (storeCard كما يبنيه ApplePass بعد BUG-5124): الشعار والاسم بخط Cairo Bold في سطر واحد يسار الرأس،
                // والقيمة مقابلهما (حقول الرأس، أو الرئيسي إن لم يكن للرأس حقول، أو «الأختام 4/6»)، ثم الشريط، ثم الحقول، وبيانات العميل في الصف الأخير قبل الرمز
                const who = x => ['name', 'code'].includes(x.field);
                let aHead = [...e.header], aMain = [...e.primary], aRest = [...e.secondary];
                if (st) {
                    const visits = [...aMain, ...aRest].filter(x => x.field === 'visits').map(x => ({...x, label: T.stamps, value: `${Math.min(st.have, st.of)}/${st.of}`, type: 'text'}));
                    aHead = [...visits, ...aHead];
                    aRest = [{label: T.free, value: st.free ?? 0, type: 'int'}, ...[...aMain, ...aRest].filter(x => x.field !== 'visits')];
                    aMain = [];
                } else if (!aHead.length && aMain[0] && !stripText && !who(aMain[0])) {
                    aHead = [aMain.shift()];
                }
                aRest = aRest.slice(0, 4);
                const aVals = aRest.filter(x => !who(x)), aIds = aRest.filter(who);
                const rows = aIds.length && aVals.length <= 2 ? [aVals, aIds] : [aRest];
                const aMainOne = aMain[0];
                const plateOn = form.querySelector('[name="logo_plate"][type="checkbox"]').checked;
                const mark = (src, cls, bgc) => src ? `<span class="inline-flex shrink-0 items-center justify-center overflow-hidden ${plateOn && lum(bgc) < .3 ? 'rounded-md bg-white p-0.5' : ''}"><img src="${src}" alt="" class="${cls} object-contain"></span>` : '';
                const field = (x, cls = '') => `<div class="min-w-0 ${cls}">${lbl(x.label)}<div class="truncate text-sm"><bdi>${esc(shown(x))}</bdi></div></div>`;
                pv.querySelector('[data-pv="apple"]').innerHTML = `
                    <div class="mx-auto w-full max-w-[340px] overflow-hidden rounded-2xl shadow-xl ring-1 ring-black/10" style="background:${c.bg};color:${c.fg}" dir="ltr">
                        <div class="flex items-center justify-between gap-3 px-3 py-2.5">
                            <span class="flex min-w-0 items-center gap-2">${mark(logo, 'max-h-7 max-w-9', c.bg)}<span class="truncate text-[15px] font-bold" style="font-family:${fonts.cairo}" dir="auto">${esc(brand || '')}</span></span>
                            <span class="flex shrink-0 gap-3 text-right">${(brand ? [] : [{label: '', value: title, type: 'text'}]).concat(aHead).map(x => field(x, 'text-right')).join('')}</span>
                        </div>
                        <div class="relative w-full ${strip === 'none' && !st ? '' : 'aspect-[375/144]'}" style="background:${strip === 'none' && !st ? 'none' : stripBg}">
                            ${st ? `<div class="absolute inset-0 flex items-center justify-center">${stamps(300, 104)}</div>` : aMainOne || stripText ? `<div class="${strip === 'none' ? 'px-3 pb-1' : 'absolute inset-x-3 bottom-2'} text-start" dir="${dir}">${aMainOne ? lbl(stripText || aMainOne.label) + `<div class="text-3xl font-light tabular-nums"><bdi>${esc(shown(aMainOne))}</bdi></div>` : `<div class="text-2xl font-light" dir="auto">${esc(stripText)}</div>`}</div>` : ''}
                        </div>
                        ${rows.filter(r => r.length).map(r => `<div class="flex justify-between gap-3 px-3 pt-3 text-start" dir="${dir}">${r.map(x => field(x)).join('')}</div>`).join('')}
                        <div class="flex justify-center pb-4 pt-3">${code('')}</div>
                    </div>
                    ${backPanel(e, footer, title)}`;

                // بطاقة الموظف (TAS-3946): ألوان بطاقة العميل أو قالبها المستقل، والشعار والاسم في الرأس، و«طلبات بانتظارك» مقابلهما، والشعار كبير في الشريط
                const own = val('staff_follow') === '0';
                const sc = own ? staffColors() : c, sLogo = (own && staffLogo) || logo;
                const sPlate = own ? form.querySelector('[name="staff_logo_plate"][type="checkbox"]').checked : plateOn;
                pv.querySelector('[data-pv="staff"]').innerHTML = `
                    <div class="mx-auto w-full max-w-[340px] overflow-hidden rounded-2xl shadow-xl ring-1 ring-black/10" style="background:${sc.bg};color:${sc.fg}" dir="ltr">
                        <div class="flex items-center justify-between gap-3 px-3 py-2.5">
                            <span class="flex min-w-0 items-center gap-2">${sLogo ? `<span class="inline-flex shrink-0 ${sPlate && lum(sc.bg) < .3 ? 'rounded-md bg-white p-0.5' : ''}"><img src="${sLogo}" alt="" class="max-h-7 max-w-9 object-contain"></span>` : ''}<span class="truncate text-[15px] font-bold" style="font-family:${fonts.cairo}" dir="auto">${esc(store)}</span></span>
                            <span class="shrink-0 text-right"><div class="text-[10px] font-semibold" style="color:${sc.label}">${esc(T.waiting)}</div><div class="text-sm">2</div></span>
                        </div>
                        ${sLogo ? `<div class="flex aspect-[375/144] w-full items-center justify-center"><span class="inline-flex h-[76%] items-center justify-center ${sPlate && lum(sc.bg) < .3 ? 'rounded-2xl bg-white px-4' : ''}"><img src="${sLogo}" alt="" class="max-h-full max-w-[220px] object-contain"></span></div>` : ''}
                        <div class="flex justify-between gap-3 px-3 py-3 text-start" dir="${dir}">
                            <div><div class="text-[10px] font-semibold" style="color:${sc.label}">${esc(T.employee)}</div><div class="text-sm">${esc(T.employeeName)}</div></div>
                            <div><div class="text-[10px] font-semibold" style="color:${sc.label}">${esc(T.branch)}</div><div class="text-sm">${esc(T.branchName)}</div></div>
                        </div>
                    </div>`;

                // Apple Wallet في iOS 27 (Poster): وجه كامل بخلفية البطاقة، والشعار يسار الرأس والعلامة يمينه، والأختام أو الشعار كبيرًا في الأعلى،
                // والرمز في الوسط، وشريط معتم أسفلها فيه أول حقل (عدد الأختام إن وُجدت) ثم التذييل
                const pMain = [...(st ? [...e.primary, ...e.secondary].filter(x => x.field === 'visits') : []), ...e.primary, ...e.secondary].filter((x, i, a) => a.indexOf(x) === i);
                const posterBg = bgStyle === 'image' && bgImage ? `center/cover no-repeat url("${bgImage}") ${c.bg}` : bgStyle === 'gradient' ? `linear-gradient(180deg, ${c.bg}, ${bg2})` : c.bg;
                pv.querySelector('[data-pv="poster"]').innerHTML = `
                    <div class="relative mx-auto aspect-[358/448] w-full max-w-[300px] overflow-hidden rounded-3xl shadow-xl ring-1 ring-black/10" style="background:${posterBg};color:#fff" dir="ltr">
                        <div class="absolute inset-x-0 top-0 flex items-start justify-between gap-2 bg-gradient-to-b from-black/45 to-transparent px-4 pb-6 pt-3">
                            <span class="flex h-7 max-w-[42%] items-center">${logo ? `<img src="${logo}" alt="" class="max-h-7 max-w-full object-contain">` : ''}</span>
                            <span class="min-w-0 text-right" dir="auto"><span class="block text-[10px] opacity-80">${esc(brand ? title : '')}</span><span class="block truncate text-sm font-semibold">${esc(brand || title)}</span></span>
                        </div>
                        <div class="absolute inset-x-[10%] top-[13%] flex h-[33%] items-center justify-center">${st ? stamps(240, 124) : (logo ? `<img src="${logo}" alt="" class="max-h-[80%] max-w-[70%] object-contain">` : '')}</div>
                        ${val('barcode') !== 'none' ? `<div class="absolute left-1/2 top-[49%] w-[34%] -translate-x-1/2 rounded-xl bg-white p-1.5">${qr}</div>` : ''}
                        <div class="absolute inset-x-0 bottom-0 h-1/4 bg-black/35 px-4 pt-2 text-start backdrop-blur" dir="${dir}">
                            ${pMain[0] ? `<div class="text-[10px] opacity-80">${esc(pMain[0].label)}</div><div class="truncate text-lg font-semibold"><bdi>${esc(shown(pMain[0]))}</bdi></div>` : ''}
                            ${pMain[1] ? `<div class="truncate text-xs opacity-80"><bdi>${esc(shown(pMain[1]))}</bdi></div>` : ''}
                        </div>
                    </div>
                    <p class="mt-2 text-center text-xs text-slate-500">${esc(T.poster)}</p>
                    ${backPanel(e, footer, title)}`;

                // Google Wallet: الشعار والعلامة، ثم العنوان، ثم الرئيسي وحقل الرأس، ثم الحقول، ثم الرمز، والشريط صورة عريضة أسفلها
                const gTop = [primary && {...primary, label: stripText || primary.label}, e.header[0]].filter(Boolean);
                const gRest = [...e.header.slice(1), ...e.secondary, ...e.back];
                pv.querySelector('[data-pv="google"]').innerHTML = `
                    <div class="mx-auto w-full max-w-[340px] overflow-hidden rounded-3xl shadow-xl ring-1 ring-black/10" style="background:${c.bg};color:${c.fg}">
                        <div class="flex items-center gap-2 px-4 pt-4"><span class="flex h-8 w-8 items-center justify-center overflow-hidden rounded-full bg-white">${logoImg('max-h-7 max-w-7')}</span><span class="truncate text-sm">${esc(brand || store)}</span></div>
                        <div class="px-4 pb-2 pt-3 text-xl font-medium" dir="auto">${esc(title)}</div>
                        ${gTop.length ? `<div class="grid grid-cols-2 gap-3 px-4 py-2">${gTop.map(x => `<div><div class="text-xs opacity-80">${esc(x.label)}</div><div class="text-lg tabular-nums"><bdi>${esc(shown(x))}</bdi></div></div>`).join('')}</div>` : ''}
                        ${gRest.length ? `<div class="grid grid-cols-2 gap-3 px-4 py-2 text-sm">${gRest.map(x => `<div class="min-w-0"><div class="text-xs opacity-80">${esc(x.label)}</div><div class="truncate"><bdi>${esc(shown(x))}</bdi></div></div>`).join('')}</div>` : ''}
                        <div class="flex justify-center py-3">${code('rounded-xl')}</div>
                        ${footer ? `<div class="px-4 pb-3 text-xs opacity-90" dir="auto">${esc(footer)}</div>` : ''}
                        ${contacts().length ? `<div class="space-y-1 px-4 pb-3 text-xs">${contacts().map(x => `<div class="truncate underline decoration-dotted">${esc(x.label)} — <bdi>${esc(x.v)}</bdi></div>`).join('')}</div>` : ''}
                        ${strip === 'none' && !st ? '' : `<div class="relative aspect-[1032/336] w-full" style="background:${stripBg}">${st ? `<div class="absolute inset-0 flex items-center justify-center">${stamps(300, 80)}</div>` : ''}</div>`}
                    </div>`;

                // الصفحة العامة: الخلفية بلونها أو تدرجها أو صورتها، والشعار في مكانه وبحجمه، والخط
                const place = val('logo_place'), size = {sm: 'max-h-6 max-w-14', md: 'max-h-9 max-w-20', lg: 'max-h-12 max-w-28'}[val('logo_size')];
                const pageBg = bgStyle === 'gradient' ? `linear-gradient(135deg, ${c.bg}, ${bg2})`
                    : bgStyle === 'image' && bgImage ? `linear-gradient(${rgba(c.bg, .55)}, ${rgba(c.bg, .55)}), center/cover no-repeat url("${bgImage}") ${c.bg}` : c.bg;
                const pHead = `<div class="min-w-0 ${place === 'center' ? 'order-2' : ''}"><div class="text-lg font-bold leading-tight" dir="auto" style="color:${titleColor}">${esc(title)}</div>${brand ? `<div class="truncate text-xs opacity-80" dir="auto">${esc(brand)}</div>` : ''}</div>${logoImg(size + ' shrink-0')}`;
                pv.querySelector('[data-pv="page"]').innerHTML = `
                    <div class="mx-auto w-full max-w-[340px] space-y-3 rounded-2xl bg-slate-100 p-4 dark:bg-slate-950">
                        <div class="text-center text-sm font-semibold">${esc(store)}</div>
                        <div class="relative flex aspect-[1.586] flex-col rounded-2xl p-5 shadow-xl" style="background:${pageBg};color:${c.fg};font-family:${fonts[el('font').value]}">
                            ${strip !== 'none' && bgStyle !== 'image' ? `<div class="pointer-events-none absolute inset-0 rounded-2xl opacity-40" style="background:${stripBg}"></div>` : ''}
                            <div class="relative flex gap-2 ${place === 'center' ? 'flex-col items-center text-center' : 'items-start justify-between'} ${place === 'start' ? 'flex-row-reverse' : ''}">${pHead}</div>
                            ${e.header.length ? `<div class="relative mt-2 flex flex-wrap gap-1.5 text-xs ${place === 'center' ? 'justify-center' : ''}">${e.header.map(x => `<span class="rounded-full border border-current px-2 py-0.5"><span style="color:${c.label}">${esc(x.label)}</span> <b>${esc(shown(x))}</b></span>`).join('')}</div>` : ''}
                            <div class="relative mt-auto">${primary ? `<div class="text-xs" style="color:${c.label}">${esc(stripText || primary.label)}</div><div class="text-4xl font-bold tabular-nums"><bdi>${esc(shown(primary))}</bdi></div>` : stripText ? `<div class="text-2xl font-bold" dir="auto">${esc(stripText)}</div>` : ''}</div>
                        </div>
                        ${e.secondary.length ? `<div class="card grid grid-cols-2 gap-3 !p-3 text-sm">${e.secondary.map(x => `<div class="min-w-0"><div class="text-xs text-slate-500">${esc(x.label)}</div><div class="truncate font-semibold">${esc(shown(x))}</div></div>`).join('')}</div>` : ''}
                        ${val('barcode') !== 'none' ? `<div class="card flex flex-col items-center gap-2 !p-3 text-center">${code('rounded-xl')}<p class="text-xs text-slate-500">${esc(T.show)}</p></div>` : ''}
                        ${footer || e.back.length || contacts().length ? `<div class="card space-y-2 !p-3 text-sm">${footer ? `<p dir="auto">${esc(footer)}</p>` : ''}${e.back.map(x => `<div class="flex justify-between gap-3"><span class="text-slate-500">${esc(x.label)}</span><b>${esc(shown(x))}</b></div>`).join('')}${contacts().length ? `<div class="flex flex-wrap gap-1.5">${contacts().map(x => `<span class="chip !text-xs"><span class="text-slate-500">${esc(x.label)}</span> <bdi>${esc(x.v)}</bdi></span>`).join('')}</div>` : ''}</div>` : ''}
                    </div>`;
            }

            // خلف بطاقة Apple: الحقول المنقولة، والتذييل، وروابط التواصل
            function backPanel(e, footer, title) {
                const rows = [...e.back.map(x => [x.label, shown(x)]), ...(footer ? [[title, footer]] : []), ...contacts().map(x => [x.label, x.v])];
                if (!rows.length) return '';
                return `<div class="mx-auto mt-3 w-full max-w-[340px] rounded-2xl bg-white p-3 text-sm shadow ring-1 ring-black/5 dark:bg-slate-900">
                    <div class="mb-2 text-xs font-semibold text-slate-500">${esc(T.back)}</div>
                    ${rows.map(([l, v]) => `<div class="border-t border-slate-100 py-1.5 first:border-0 dark:border-slate-800"><div class="text-[11px] text-slate-500">${esc(l)}</div><div dir="auto" class="break-words">${esc(v)}</div></div>`).join('')}</div>`;
            }

            const preview = (input, set) => input?.addEventListener('change', () => {
                const f = input.files[0];
                if (f) { set(URL.createObjectURL(f)); render(); }
            });
            preview(el('logo_file'), u => logo = u);
            preview(el('strip_file'), u => { stripImage = u; form.querySelector('[name="strip"][value="image"]').checked = true; });
            preview(el('bg_file'), u => { bgImage = u; form.querySelector('[name="bg_style"][value="image"]').checked = true; });
            el('remove_logo')?.addEventListener('change', e => { logo = e.target.checked ? storeLogo : savedLogo; });
            preview(el('stamp_on_file'), u => { stampOn = u; form.querySelector('[name="stamp"][value="image"]').checked = true; });
            preview(el('stamp_off_file'), u => stampOff = u);
            el('remove_stamp_off')?.addEventListener('change', e => { stampOff = e.target.checked ? null : @json($stampOff); });
            preview(el('staff_logo_file'), u => staffLogo = u);
            el('remove_staff_logo')?.addEventListener('change', e => { staffLogo = e.target.checked ? null : savedStaffLogo; });
            el('staff_template').addEventListener('change', e => { const p = palettes[e.target.value]; if (p) ['bg', 'fg', 'label'].forEach(k => el('staff_' + k).value = p[k]); });
            form.querySelectorAll('[data-staff-color]').forEach(i => i.addEventListener('input', () => { el('staff_template').value = 'custom'; }));
            // اختيار قالب يملأ الألوان به، وتعديل أي لون يحوّل البطاقة إلى ألوانك
            form.querySelectorAll('[name="template"]').forEach(r => r.addEventListener('change', () => {
                const p = palettes[r.value];
                if (p) ['bg', 'fg', 'label'].forEach(k => el(k).value = p[k]);
            }));
            form.querySelectorAll('[data-color]').forEach(i => i.addEventListener('input', () => { form.querySelector('[name="template"][value="custom"]').checked = true; }));
            // ترتيب الحقول بالسهمين
            form.querySelectorAll('[data-move]').forEach(b => b.addEventListener('click', () => {
                const row = b.closest('[data-row]'), to = b.dataset.move === '-1' ? row.previousElementSibling : row.nextElementSibling?.nextElementSibling;
                if (b.dataset.move === '-1' && to) row.parentNode.insertBefore(row, to);
                if (b.dataset.move === '1' && row.nextElementSibling) row.parentNode.insertBefore(row, to || null);
                b.focus();
                render();
            }));
            form.addEventListener('input', render);
            form.addEventListener('change', render);
            pv.querySelectorAll('[data-pv-tab]').forEach(b => b.addEventListener('click', () => {
                pv.querySelectorAll('[data-pv-tab]').forEach(x => { x.classList.toggle('bg-white', x === b); x.classList.toggle('shadow-sm', x === b); x.classList.toggle('dark:bg-slate-950', x === b); });
                pv.querySelectorAll('[data-pv]').forEach(p => p.classList.toggle('hidden', p.dataset.pv !== b.dataset.pvTab));
            }));
            render();
        })();
    </script>
</x-layouts.app>
