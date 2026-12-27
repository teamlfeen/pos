{{-- معالج ترحيب التاجر (TAS-2976): خطوة في كل صفحة، وشريط التقدّم، والتخطي، والعودة من «ابدأ هنا» --}}
@php
    $estLogo = \App\Support\InvoiceTerms::logoUri($est->settings['invoice']['logo'] ?? null);
    $keys = array_keys($steps);
    $num = array_search($step['key'], $keys, true) + 1;
    $addr = (array) ($branch?->address ?? []);
    $link = fn ($route, $params = []) => \Illuminate\Support\Facades\Route::has($route) && \App\Support\Addons::routeOn($est, $route) ? route($route, $params) : null;
@endphp
<x-layouts.app :title="__('ابدأ هنا')">
    <div class="mx-auto w-full min-w-0 max-w-4xl space-y-5" data-onboarding>
        {{-- الترحيب وشريط التقدّم --}}
        <div class="card min-w-0">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="text-xl font-bold">{{ __('مرحبًا :name، لنجهّز :store معًا', ['name' => \Illuminate\Support\Str::before(auth()->user()->name, ' '), 'store' => $est->brand_name ?: $est->name]) }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ __(':n خطوات قصيرة، وتستطيع تخطي أي خطوة والعودة إليها لاحقًا من «ابدأ هنا» في لوحة التحكم.', ['n' => count($steps)]) }}</p>
                </div>
                <a href="{{ route('dashboard') }}" class="btn btn-ghost shrink-0">{{ __('لوحة التحكم') }}</a>
            </div>
            <div class="mt-4 flex items-center gap-3">
                <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $progress['total'] }}" aria-valuenow="{{ $progress['done'] }}" aria-label="{{ __('تقدّم الإعداد') }}">
                    <div class="h-full rounded-full bg-slate-900 transition-all dark:bg-white" style="width: {{ $progress['percent'] }}%"></div>
                </div>
                <span class="shrink-0 text-sm font-semibold tabular-nums" data-progress>{{ __(':done من :total', ['done' => $progress['done'], 'total' => $progress['total']]) }}</span>
            </div>
            {{-- الخطوات: على الجوال أرقام، واسم الخطوة الحالية فقط --}}
            <ol class="mt-4 flex flex-wrap gap-1 lg:grid lg:grid-cols-7" aria-label="{{ __('خطوات الإعداد') }}">
                @foreach ($steps as $k => $s)
                    @php $current = $k === $step['key']; @endphp
                    <li>
                        <a href="{{ route('onboarding', $k) }}" @if ($current) aria-current="step" @endif data-step="{{ $k }}"
                            @class(['flex items-center gap-2 rounded-xl border px-2.5 py-2 text-xs transition lg:flex-col lg:text-center',
                                'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' => $current,
                                'border-slate-200 hover:border-slate-400 dark:border-slate-700 dark:hover:border-slate-500' => ! $current])>
                            <span @class(['grid size-6 shrink-0 place-items-center rounded-full text-[11px] font-bold',
                                'bg-white text-slate-900 dark:bg-slate-900 dark:text-white' => $current,
                                'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => ! $current && $s['done'],
                                'border border-dashed border-slate-400 text-slate-500' => ! $current && ! $s['done']])>
                                @if ($s['done'])<svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12l5 5 9-10"/></svg><span class="sr-only">{{ __('مكتملة') }}</span>@else{{ $loop->iteration }}@endif
                            </span>
                            <span @class(['font-medium', 'max-lg:sr-only' => ! $current])>{{ __($s['title']) }}</span>
                        </a>
                    </li>
                @endforeach
            </ol>
        </div>

        {{-- الخطوة الحالية --}}
        <section class="card min-w-0" aria-labelledby="step-title">
            <div class="flex items-start gap-3">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200"><x-icon :name="$step['icon']" class="size-6" /></span>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs font-medium text-slate-500">{{ __('الخطوة :n من :total', ['n' => $num, 'total' => count($steps)]) }}</span>
                        @if ($step['done'])<span class="badge badge-good">{{ __('مكتملة') }}</span>@elseif ($step['skipped'])<span class="badge">{{ __('تخطيتها') }}</span>@endif
                    </div>
                    <h3 id="step-title" class="mt-0.5 text-lg font-bold">{{ __($step['title']) }}</h3>
                    <p class="mt-1 text-sm text-slate-500">{{ __($step['hint'], ['places' => $places]) }}</p>
                </div>
            </div>

            <div class="mt-5">
                @switch($step['key'])
                    @case('activity')
                        <div class="grid gap-3 sm:grid-cols-2">
                            @foreach ($activities as $a)
                                <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-700">
                                    <div class="text-xs text-slate-500">{{ __(\App\Models\Activity::MODES[$a->mode] ?? '') }}</div>
                                    <div class="mt-0.5 font-bold">{{ __(\App\Models\Activity::kindLabel($a->kind) ?: $a->name) }}</div>
                                    @if ($a->is_primary && $activities->count() > 1)<span class="badge mt-2">{{ __('النشاط الرئيسي') }}</span>@endif
                                </div>
                            @endforeach
                        </div>
                        <ul class="mt-4 grid gap-2 text-sm sm:grid-cols-2">
                            <li class="flex items-center gap-2"><x-icon name="check" class="size-4 shrink-0" />{{ trans_choice('{0} لا تصنيفات بعد|{1} تصنيف واحد جاهز|{2} تصنيفان جاهزان|[3,10] :count تصنيفات جاهزة|[11,*] :count تصنيفًا جاهزًا', $categories->count(), ['count' => $categories->count()]) }}</li>
                            @if ($register && $firstSale === 'pos')<li class="flex items-center gap-2"><x-icon name="check" class="size-4 shrink-0" />{{ __('الصندوق «:name» في «:branch»', ['name' => $register->name, 'branch' => $branch->name]) }}</li>@endif
                            @if ($restaurant)<li class="flex items-center gap-2"><x-icon name="check" class="size-4 shrink-0" />{{ __('الطاولات وشاشة المطبخ جاهزة') }}</li>@endif
                            <li class="flex items-center gap-2"><x-icon name="check" class="size-4 shrink-0" />{{ __('الضريبة 15% ودليل الحسابات') }}</li>
                        </ul>
                        {{-- إضافات تناسب النشاط ولم تُفعّل بعد (TAS-2951) --}}
                        @php $sugg = \App\Support\AddonFit::suggestions(auth()->user()->establishment); @endphp
                        @if ($sugg && auth()->user()->can('settings'))
                            <div class="mt-5" data-addon-suggestions>
                                <div class="text-sm font-bold">{{ __('إضافات تناسب نشاطك') }}</div>
                                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                    @foreach ($sugg as $key)
                                        @php [$aName, $aDesc, , $aIcon] = \App\Support\Addons::ALL[$key]; @endphp
                                        <div class="flex items-start gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-addon-suggest="{{ $key }}">
                                            <svg class="mt-0.5 size-5 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $aIcon }}"/></svg>
                                            <div class="min-w-0 flex-1">
                                                <div class="text-sm font-semibold">{{ __($aName) }}</div>
                                                <p class="line-clamp-2 text-xs text-slate-500">{{ __($aDesc) }}</p>
                                            </div>
                                            @if (! \App\Support\Addons::isPaid($key))
                                                <form method="POST" action="{{ route('addons.update', $key) }}">@csrf @method('PUT')<input type="hidden" name="on" value="1"><button class="btn btn-ghost shrink-0 border border-slate-300 !px-3 !py-1 text-xs dark:border-slate-600">{{ __('تفعيل') }}</button></form>
                                            @else
                                                <a href="{{ route('addons.index', ['q' => __($aName)]) }}" class="shrink-0 text-xs underline">{{ __('الاشتراك') }}</a>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                        <div class="mt-4 flex flex-wrap gap-2">
                            @if ($u = $link('structure'))<a href="{{ $u }}" class="btn btn-ghost">{{ __('تعديل الأنشطة') }}</a>@endif
                            @if ($u = $link('addons.index'))<a href="{{ $u }}" class="btn btn-ghost">{{ __('الإضافات') }}</a>@endif
                        </div>
                        @break

                    @case('identity')
                        <form method="POST" action="{{ route('manage.establishment') }}" enctype="multipart/form-data" class="grid gap-4 sm:grid-cols-2" data-step-form>
                            @csrf @method('PUT')
                            <div><label class="label" for="ob-name">{{ __('اسم المنشأة') }}</label><input id="ob-name" name="name" class="input" required maxlength="255" value="{{ old('name', $est->name) }}">@error('name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
                            <div><label class="label" for="ob-brand">{{ __('اسم العلامة التجارية (اختياري)') }}</label><input id="ob-brand" name="brand_name" class="input" maxlength="120" value="{{ old('brand_name', $est->brand_name) }}"></div>
                            <div><label class="label" for="ob-name-en">{{ __('الاسم بالإنجليزي') }}</label><input id="ob-name-en" name="name_en" class="input" dir="ltr" maxlength="255" value="{{ old('name_en', $est->name_en) }}"></div>
                            @unless ($est->legal_type === 'freelance')<div><label class="label" for="ob-vat">{{ __('الرقم الضريبي (15 رقمًا)') }}</label><input id="ob-vat" name="vat_number" class="input" dir="ltr" inputmode="numeric" maxlength="15" value="{{ old('vat_number', $est->vat_number) }}">@error('vat_number')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>@endunless
                            {{-- الشعار بمحرر القص نفسه (resources/js/logo-editor.js) --}}
                            <div class="sm:col-span-2" data-logo-field><span class="label">{{ __('شعار المنشأة') }}</span>
                                <div class="flex flex-wrap items-center gap-3">
                                    <div class="flex h-28 w-56 max-w-full shrink-0 items-center justify-center overflow-hidden rounded-xl border border-dashed border-slate-300 p-2 dark:border-slate-600">
                                        <img data-logo-preview @if ($estLogo) src="{{ $estLogo }}" @else hidden @endif alt="{{ __('الشعار') }}" class="logo-img max-h-full max-w-full object-contain">
                                        <span data-logo-empty @if ($estLogo) hidden @endif class="text-xs text-slate-400">{{ __('لا يوجد شعار') }}</span>
                                    </div>
                                    <button type="button" class="btn btn-ghost" data-logo-pick>{{ $estLogo ? __('تغيير الشعار') : __('رفع الشعار') }}</button>
                                </div>
                                <input type="file" name="logo" accept="image/png,image/jpeg" class="hidden">
                                @error('logo')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                                <p class="mt-1 text-xs text-slate-500">{{ __('PNG أو JPG حتى 1 ميجابايت. يظهر في :places وبطاقة المحفظة.', ['places' => $places]) }}</p>
                            </div>
                            <div class="sm:col-span-2"><button class="btn btn-primary">{{ __('حفظ الهوية') }}</button></div>
                        </form>
                        @break

                    @case('branch')
                        @if ($branch)
                            <form method="POST" action="{{ route('manage.update', ['branch', $branch->id]) }}" class="grid gap-4 sm:grid-cols-2" data-step-form>
                                @csrf @method('PUT')
                                <input type="hidden" name="code" value="{{ $branch->code }}">
                                {{-- نموذج الفرع يعامل is_active خانة اختيار: غيابها يوقف الفرع --}}
                                <input type="hidden" name="is_active" value="{{ $branch->is_active ? 1 : 0 }}">
                                {{-- بقية العنوان الوطني تبقى كما هي (الحفظ يستبدل العنوان كله) --}}
                                @foreach (['building_number', 'additional_number', 'postal_code', 'short_address', 'note'] as $k)
                                    @if (filled($addr[$k] ?? null))<input type="hidden" name="address[{{ $k }}]" value="{{ $addr[$k] }}">@endif
                                @endforeach
                                <div><label class="label" for="ob-branch">{{ __('اسم الفرع') }}</label><input id="ob-branch" name="name" class="input" required maxlength="255" value="{{ old('name', $branch->name) }}"></div>
                                <div><label class="label" for="ob-phone">{{ __('جوال الفرع') }}</label><input id="ob-phone" name="phone" class="input" dir="ltr" inputmode="tel" maxlength="20" value="{{ old('phone', $branch->phone) }}"></div>
                                <div><label class="label" for="ob-city">{{ __('المدينة') }}</label><input id="ob-city" name="address[city]" class="input" maxlength="100" value="{{ old('address.city', $addr['city'] ?? '') }}"></div>
                                <div><label class="label" for="ob-district">{{ __('الحي') }}</label><input id="ob-district" name="address[district]" class="input" maxlength="100" value="{{ old('address.district', $addr['district'] ?? '') }}"></div>
                                <div><label class="label" for="ob-street">{{ __('الشارع') }}</label><input id="ob-street" name="address[street]" class="input" maxlength="150" value="{{ old('address.street', $addr['street'] ?? '') }}"></div>
                                <div><label class="label" for="ob-map">{{ __('الموقع على الخريطة') }}</label><input id="ob-map" name="map_url" class="input" dir="ltr" maxlength="500" placeholder="https://maps.app.goo.gl/…" value="{{ old('map_url', $branch->map_url) }}">@error('map_url')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
                                <div class="sm:col-span-2 flex flex-wrap items-center gap-2">
                                    <button class="btn btn-primary">{{ __('حفظ الفرع') }}</button>
                                    @if ($register && $firstSale === 'pos' && ($u = $link('registers')))<a href="{{ $u }}" class="btn btn-ghost">{{ __('الصندوق: :name', ['name' => $register->name]) }}</a>@endif
                                    @if ($u = $link('branches.index'))<a href="{{ $u }}" class="btn btn-ghost">{{ __('كل الفروع') }}</a>@endif
                                </div>
                            </form>
                        @endif
                        @break

                    @case('products')
                        @if ($productCount)
                            <div class="mb-4 rounded-xl border border-slate-200 p-4 dark:border-slate-700">
                                <div class="text-sm font-semibold">{{ trans_choice('{1} عندك صنف واحد|{2} عندك صنفان|[3,10] عندك :count أصناف|[11,*] عندك :count صنفًا', $productCount, ['count' => $productCount]) }}</div>
                                <ul class="mt-2 flex flex-wrap gap-2 text-sm">
                                    @foreach ($products as $p)<li class="badge">{{ $p->name }} · <bdi dir="ltr" class="tabular-nums">{{ number_format((float) $p->price, 2) }}</bdi></li>@endforeach
                                </ul>
                            </div>
                        @endif
                        @if ($libraries->isNotEmpty())
                            {{-- مكتبة المنتجات الجاهزة (TAS-2978): لا تُنسخ، وكل منتج يبحث عنه التاجر يُضاف بسعره المقترح --}}
                            <div class="mb-4 rounded-xl border border-slate-200 p-4 dark:border-slate-700" data-library-step>
                                <div class="text-sm font-semibold">{{ __('ابدأ بمكتبة منتجات جاهزة') }}</div>
                                <p class="mt-1 text-xs text-slate-500">{{ __('لا تُنسخ المنتجات إلى حسابك. ابحث عن أي منتج في نقطة البيع أو صفحة الأصناف، أو امسح باركوده، فيُضاف إلى أصنافك بسعره المقترح من السوق، وتعدّل السعر متى شئت.') }}</p>
                                {{-- مكتبة واحدة فقط (TAS-3697): المختارة وحدها، والبقية خلف «تغيير المكتبة» --}}
                                @php $chosenLib = $libraries->firstWhere('enabled', true); @endphp
                                <div class="mt-3 space-y-2">
                                    @if ($chosenLib)
                                        @include('partials.library-choice', ['lib' => $chosenLib])
                                        @if ($libraries->count() > 1)
                                            <details class="group" data-library-change>
                                                <summary class="btn btn-ghost !py-1.5 text-sm">{{ __('تغيير المكتبة') }}</summary>
                                                <div class="mt-2 space-y-2">
                                                    @foreach ($libraries->reject(fn ($l) => $l->id === $chosenLib->id) as $lib)
                                                        @include('partials.library-choice', ['lib' => $lib])
                                                    @endforeach
                                                </div>
                                            </details>
                                        @endif
                                    @else
                                        @foreach ($libraries as $lib)
                                            @include('partials.library-choice', ['lib' => $lib])
                                        @endforeach
                                    @endif
                                </div>
                            </div>
                        @endif
                        <form method="POST" action="{{ route('onboarding.products') }}" class="space-y-2" data-step-form data-quick-products>
                            @csrf
                            <div class="hidden grid-cols-12 gap-2 text-xs font-medium text-slate-500 sm:grid">
                                <span class="col-span-6">{{ __('اسم الصنف') }}</span><span class="col-span-3">{{ __('السعر') }}</span><span class="col-span-3">{{ __('التصنيف') }}</span>
                            </div>
                            @for ($i = 0; $i < 3; $i++)
                                <div class="grid grid-cols-12 gap-2 rounded-xl border border-slate-200 p-2 sm:border-0 sm:p-0 dark:border-slate-700" data-row>
                                    <input name="items[{{ $i }}][name]" class="input col-span-12 sm:col-span-6" maxlength="255" placeholder="{{ __('اسم الصنف') }}" aria-label="{{ __('اسم الصنف') }}" value="{{ old('items.'.$i.'.name') }}">
                                    <input name="items[{{ $i }}][price]" class="input col-span-5 sm:col-span-3" dir="ltr" inputmode="decimal" placeholder="0.00" aria-label="{{ __('السعر') }}" value="{{ old('items.'.$i.'.price') }}">
                                    <select name="items[{{ $i }}][category_id]" class="input col-span-7 sm:col-span-3" aria-label="{{ __('التصنيف') }}">
                                        <option value="">{{ __('بلا تصنيف') }}</option>
                                        @foreach ($categories as $c)<option value="{{ $c->id }}" @selected(old('items.'.$i.'.category_id') == $c->id)>{{ $c->name }}</option>@endforeach
                                    </select>
                                </div>
                            @endfor
                            @if ($errors->has('items') || $errors->has('items.*'))<p class="text-xs text-red-600">{{ $errors->first('items') ?: collect($errors->get('items.*'))->flatten()->first() }}</p>@endif
                            <div class="flex flex-wrap items-center gap-2 pt-1">
                                <button type="button" class="btn btn-ghost" data-add-row>{{ __('+ سطر آخر') }}</button>
                                <button class="btn btn-primary">{{ __('إضافة الأصناف') }}</button>
                            </div>
                            <p class="text-xs text-slate-500">{{ $est->prices_include_vat ? __('السعر شامل الضريبة.') : __('السعر قبل الضريبة.') }} {{ __('الصورة والباركود والمخزون تضيفها من صفحة المنتجات.') }}</p>
                        </form>
                        <div class="mt-5 grid gap-3 sm:grid-cols-3">
                            @foreach ([['imports.index', 'استيراد من ملف', 'Excel أو CSV بقالب جاهز', 'doc'], ['ai-assistants.index', 'بالمساعد الذكي', 'يضيف أصنافك وصورها من وصفك', 'M12 3l1.8 4.6L18 9l-4.2 1.4L12 15l-1.8-4.6L6 9l4.2-1.4z'], ['products', 'صفحة المنتجات', 'كل التفاصيل: الصور والمتغيرات والباركود', 'box']] as [$r, $t, $d, $ic])
                                @if ($u = $link($r))
                                    <a href="{{ $u }}" class="flex items-start gap-3 rounded-xl border border-slate-200 p-3 transition hover:border-slate-400 dark:border-slate-700 dark:hover:border-slate-500">
                                        <x-icon :name="$ic" class="mt-0.5 size-5 shrink-0" /><span class="min-w-0"><span class="block text-sm font-semibold">{{ __($t) }}</span><span class="block text-xs text-slate-500">{{ __($d) }}</span></span>
                                    </a>
                                @endif
                            @endforeach
                        </div>
                        @break

                    @case('payments')
                        <ul class="grid gap-3 sm:grid-cols-2">
                            {{-- المتجر السحابي: الدفع إلكتروني فقط، بلا نقد ولا جهاز شبكة --}}
                            @foreach ($cloud
                                ? [['البطاقات وآبل باي', 'مدى وفيزا وماستركارد وآبل باي في صفحة الدفع بمتجرك.', false], ['تابي وتمارا', 'التقسيط لعملاء متجرك بلا رسوم عليهم.', false], ['التحويل البنكي', 'يحوّل العميل المبلغ ويرفق الإيصال، وتؤكده أنت.', false], ['حسابك البنكي', 'الآيبان الذي تصلك عليه مبالغ الطلبات.', false]]
                                : [['النقد', 'جاهز في صندوقك من أول يوم.', true], ['الشبكة (مدى والبطاقات)', 'اربط جهاز الشبكة بالصندوق ليُسجَّل المبلغ تلقائيًا.', false], ['التحويل البنكي', 'أضف حسابك البنكي ورقم الآيبان، ويُطلب رقم التحويل عند البيع.', false], ['تابي وتمارا', 'اشترِ الآن وادفع لاحقًا من نقطة البيع.', false]] as [$t, $d, $ready])
                                <li class="flex items-start gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                                    <x-icon :name="$ready ? 'check' : 'wallet'" class="mt-0.5 size-5 shrink-0" />
                                    <span class="min-w-0"><span class="block text-sm font-semibold">{{ __($t) }}</span><span class="block text-xs text-slate-500">{{ __($d) }}</span></span>
                                </li>
                            @endforeach
                        </ul>
                        <div class="mt-4 flex flex-wrap gap-2">
                            @if ($cloud)
                                @if ($u = $link('online-stores.wallet'))<a href="{{ $u }}" class="btn btn-primary">{{ __('الدفع الإلكتروني في المتجر') }}</a>@endif
                                @if ($u = $link('accounts'))<a href="{{ $u }}" class="btn btn-ghost">{{ __('الحساب البنكي') }}</a>@endif
                            @else
                                @if ($u = $link('accounts'))<a href="{{ $u }}" class="btn btn-primary">{{ __('إعداد طرق الدفع') }}</a>@endif
                                @if ($u = $link('online-stores.wallet'))<a href="{{ $u }}" class="btn btn-ghost">{{ __('الدفع الإلكتروني في المتجر') }}</a>@endif
                            @endif
                        </div>
                        @break

                    @case('channel')
                        {{-- بطاقة لكل قناة اختارها التاجر (TAS-3921)، والقديمة بلا قنوات ترى الاثنتين كما كانت --}}
                        @php $showMenu = in_array('menu', $channels, true) || ($restaurant && $channels === []); $showStore = in_array('store', $channels, true) || ! $showMenu; @endphp
                        <div @class(['grid gap-3', 'sm:grid-cols-2' => $showMenu && $showStore])>
                            @if ($showMenu)
                                <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-700">
                                    <div class="font-bold">{{ __('المنيو الإلكتروني') }}</div>
                                    <p class="mt-1 text-sm text-slate-500">{{ __('منيو برمز QR على كل طاولة، يطلب منه الضيف ويصل الطلب إلى الكاشير والمطبخ.') }}</p>
                                    @if ($u = $link('menu-settings.design'))<a href="{{ $u }}" class="btn btn-primary mt-3">{{ __('تصميم المنيو') }}</a>@endif
                                </div>
                            @endif
                            @if ($showStore)
                            <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-700">
                                <div class="font-bold">{{ __('المتجر الإلكتروني') }}</div>
                                <p class="mt-1 text-sm text-slate-500">{{ $cloud ? __('متجر برابطك الخاص يتصل بمخزونك، وفيه الشحن والتوصيل والدفع الإلكتروني.') : __('متجر برابطك الخاص، يتصل بمخزونك وصندوقك، وفيه التوصيل والاستلام والدفع الإلكتروني.') }}</p>
                                @if ($u = $link('online-stores.index'))
                                    <a href="{{ $u }}" @class(['btn mt-3', 'btn-primary' => ! $showMenu, 'btn-ghost' => $showMenu])>{{ __('فتح المتجر') }}</a>
                                @elseif ($u = $link('addons.index'))
                                    <a href="{{ $u }}" class="btn btn-ghost mt-3">{{ __('فعّل إضافة المتجر الإلكتروني') }}</a>
                                @endif
                            </div>
                            @endif
                        </div>
                        @break

                    @case('sale')
                        @if ($medical ?? false)
                            {{-- المنشأة الطبية (BUG-4572): أول زيارة من الاستقبال --}}
                            <p class="text-sm">{{ __('من الاستقبال سجّل المريض بهويته وجواله، وافتح له زيارة عند الطبيب. فاتورة الزيارة تفصل حصة المريض عن حصة شركة التأمين.') }}</p>
                            <div class="mt-4 flex flex-wrap gap-2">
                                @if ($u = $link('medical.index'))<a href="{{ $u }}" class="btn btn-primary">{{ __('افتح الاستقبال') }}</a>@endif
                                @if ($u = $link('medical.setup.index'))<a href="{{ $u }}" class="btn btn-ghost">{{ __('العيادات والأطباء') }}</a>@endif
                            </div>
                            @break
                        @endif
                        @if ($firstSale === 'menu' && $branch)
                            {{-- المطعم السحابي: أول طلب من المنيو الإلكتروني، يصل إلى نقطة البيع وشاشة المطبخ (طلب حسن 06/12) --}}
                            <p class="text-sm">{{ __('شارك رابط منيوك في حساباتك وواتساب. كل طلب يصلك في نقطة البيع وشاشة المطبخ لتؤكده، وتُصدر فاتورته عند تسليمه.') }}</p>
                            <div class="mt-4 flex flex-wrap gap-2">
                                <a href="{{ $branch->menuUrl() }}" target="_blank" rel="noopener" class="btn btn-primary">{{ __('افتح منيوك') }} ↗</a>
                                @if ($u = $link('menu-settings.index'))<a href="{{ $u }}" class="btn btn-ghost">{{ __('طرق الطلب في المنيو') }}</a>@endif
                            </div>
                            @break
                        @endif
                        @if ($firstSale !== 'pos')
                            {{-- المتجر السحابي: أول بيع طلب من المتجر، يصل إلى «الطلبات الإلكترونية» --}}
                            <p class="text-sm">{{ __('شارك رابط متجرك في حساباتك وواتساب. كل طلب يصلك في «الطلبات الإلكترونية»، وتُصدر فاتورته عند تسليمه.') }}</p>
                            <div class="mt-4 flex flex-wrap gap-2">
                                @if ($store)<a href="{{ $store->url() }}" target="_blank" rel="noopener" class="btn btn-primary">{{ __('افتح متجرك') }} ↗</a>
                                @elseif ($u = $link('online-stores.index'))<a href="{{ $u }}" class="btn btn-primary">{{ __('أنشئ متجرك') }}</a>
                                @elseif ($u = $link('addons.index'))<a href="{{ $u }}" class="btn btn-primary">{{ __('فعّل إضافة المتجر الإلكتروني') }}</a>@endif
                                @if ($u = $link('online-orders.index'))<a href="{{ $u }}" class="btn btn-ghost">{{ __('الطلبات الإلكترونية') }}</a>@endif
                            </div>
                            @break
                        @endif
                        <p class="text-sm">{{ __('افتح نقطة البيع، واختر صنفًا، ثم اضغط «الدفع». الفاتورة الضريبية تُصدر وتُطبع مباشرة.') }}</p>
                        <div class="mt-4 flex flex-wrap gap-2">
                            @if ($u = $link('pos'))<a href="{{ $u }}" class="btn btn-primary">{{ __('افتح نقطة البيع') }}</a>@endif
                            @if ($u = $link('users.index'))<a href="{{ $u }}" class="btn btn-ghost">{{ __('أضف موظفيك') }}</a>@endif
                        </div>
                        @break
                @endswitch
            </div>

            {{-- التنقل بين الخطوات --}}
            <div class="mt-6 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-4 dark:border-slate-800">
                @if ($prev)<a href="{{ route('onboarding', $prev) }}" class="btn btn-ghost">{{ __('السابق') }}</a>@endif
                <span class="flex-1"></span>
                @unless ($step['done'])
                    <form method="POST" action="{{ route('onboarding.skip', $step['key']) }}">@csrf<button class="btn btn-ghost" data-skip>{{ __('تخطَّ الآن') }}</button></form>
                @endunless
                @if ($next)
                    <a href="{{ route('onboarding', $next) }}" class="btn btn-primary" data-next>{{ __('التالي') }}</a>
                @else
                    <a href="{{ route('dashboard') }}" class="btn btn-primary" data-next>{{ __('إنهاء') }}</a>
                @endif
            </div>
        </section>

        {{-- الإعداد بالذكاء الاصطناعي (TAS-3049): في كل خطوة لمن اختاره عند التسجيل، وفي خطوة المنتجات للجميع --}}
        @if (filled($est->settings['onboarding']['brief'] ?? null) || $step['key'] === 'products')
            @include('partials.ai-setup-prompt', ['class' => 'card min-w-0', 'connect' => true])
        @endif
    </div>

    <script>
        // «+ سطر آخر»: ينسخ آخر سطر فارغًا حتى 10 أسطر
        document.querySelector('[data-add-row]')?.addEventListener('click', (e) => {
            const form = e.target.closest('form'), rows = form.querySelectorAll('[data-row]');
            if (rows.length >= 10) { return; }
            const row = rows[rows.length - 1].cloneNode(true);
            row.querySelectorAll('input, select').forEach((el) => { el.name = el.name.replace(/\[\d+\]/, '[' + rows.length + ']'); el.value = ''; });
            rows[rows.length - 1].after(row);
            row.querySelector('input').focus();
            rows.length + 1 >= 10 && (e.target.hidden = true);
        });
    </script>
</x-layouts.app>
