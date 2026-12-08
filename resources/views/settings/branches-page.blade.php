@php
    use App\Models\OnlineStore;
    use App\Services\BranchMenu;
    // إعداد صفحة الفروع العامة (TAS-3204): النشر والرابط، والفروع الظاهرة وبيانات كل فرع، والنبذة وحسابات التواصل
    // نطاق الخرائط (maps.lfeen.com/b/، TAS-3206) حين يُضبط، وإلا ‎/b/‎ على نطاق المنصة
    $host = \App\Support\Brand::host('maps') ? \App\Support\Brand::host('maps').'/'.\App\Support\Brand::MAPS_BRANCHES.'/' : rtrim(preg_replace('#^https?://#', '', url('/')), '/').'/b/';
    $hidden = $settings['hidden'];
    $missing = fn (array $r) => array_keys(array_filter(['الهاتف' => ! $r['model']->phone, 'واتساب' => ! $r['model']->whatsapp, 'العنوان' => ! $r['address'], 'الموقع على الخريطة' => ! $r['map']]));
@endphp
<x-layouts.app :title="__('صفحة الفروع')">
    <x-slot:subtitle>{{ __('صفحة عامة بأسلوب المتجر الإلكتروني تعرض فروعك على الخريطة مع الاتصال وواتساب والاتجاهات وساعات الدوام، وتناسب المنشأة التي لها فروع وليس لها متجر إلكتروني.') }}</x-slot:subtitle>

    {{-- الحالة والرابط ورمز QR --}}
    <div class="card mb-6 !p-4" data-status>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <h2 class="font-bold">{{ __('حالة الصفحة') }}</h2>
                    <span @class(['badge', 'badge-good' => $enabled]) data-state>{{ $enabled ? __('منشورة') : __('غير منشورة') }}</span>
                </div>
                @if ($url)
                    <div class="mt-2 flex max-w-xl items-center gap-2">
                        <input id="bpUrl" class="input !py-1.5 text-sm" dir="ltr" value="{{ $url }}" readonly>
                        <button type="button" class="btn btn-ghost shrink-0 !py-1.5" onclick="navigator.clipboard.writeText(document.getElementById('bpUrl').value).then(() => toast(@js(__('نُسخ الرابط')), 'success'))">{{ __('نسخ') }}</button>
                    </div>
                @else
                    <p class="mt-1 text-sm text-slate-500">{{ __('اختر رابط الصفحة واحفظ، ثم فعّل النشر حين تكون جاهزة.') }}</p>
                @endif
            </div>
            @if ($url)
                <div class="flex flex-wrap gap-2">
                    <a href="{{ $enabled ? $url : \App\Services\BranchesPage::previewUrl($est) }}" target="_blank" rel="noopener" class="btn btn-ghost" data-open>{{ $enabled ? __('فتح الصفحة') : __('معاينة') }}</a>
                    <a href="{{ route('branches-page.qr', [$est->branches_slug, 'download' => 1]) }}" class="btn btn-ghost" data-qr>{{ __('تنزيل رمز QR') }}</a>
                    <a href="{{ route('branches-page.poster', $est->branches_slug) }}" target="_blank" rel="noopener" class="btn btn-ghost" data-poster>{{ __('ملصق للطباعة') }}</a>
                </div>
            @endif
        </div>
        @if ($store)
            <p class="mt-3 text-sm text-slate-500">{{ __('للمنشأة متجر إلكتروني مفتوح، فيظهر في الصفحة زر «تسوّق أونلاين». وفي المتجر نفسه صفحة «مواقع الفروع».') }}</p>
        @endif
    </div>

    <form method="POST" action="{{ route('branches-page-settings.update') }}" class="space-y-6" data-settings>
        @csrf @method('PUT')
        <div class="card !p-4">
            <h2 class="font-bold">{{ __('النشر والرابط') }}</h2>
            <label class="mt-3 flex items-start gap-3 text-sm">
                <input type="hidden" name="on" value="0"><input type="checkbox" name="on" value="1" class="mt-0.5 size-5 shrink-0" @checked(old('on', $settings['on']))>
                <span><span class="font-semibold">{{ __('نشر الصفحة') }}</span><span class="block text-slate-500">{{ __('قبل النشر تراها أنت فقط وأنت مسجّل الدخول.') }}</span></span>
            </label>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="label" for="bp-slug">{{ __('رابط الصفحة') }}</label>
                    <div class="flex items-center overflow-hidden rounded-xl border border-slate-300 focus-within:ring-2 focus-within:ring-slate-900 dark:border-slate-700 dark:focus-within:ring-white" dir="ltr">
                        <span class="shrink-0 bg-slate-100 px-3 py-2 text-sm text-slate-500 dark:bg-slate-800">{{ $host }}</span>
                        <input id="bp-slug" name="branches_slug" class="min-w-0 flex-1 border-0 bg-transparent px-2 py-2 text-sm focus:ring-0" value="{{ old('branches_slug', $slug) }}" required maxlength="{{ \App\Services\BranchesPage::MAX }}" placeholder="my-brand" autocomplete="off" autocapitalize="off" spellcheck="false">
                    </div>
                    @error('branches_slug')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                    <p class="mt-1 text-xs text-slate-500">{{ __('أحرف إنجليزية صغيرة وأرقام وشرطة. إذا غيّرته فلن يعمل الرابط القديم.') }}</p>
                </div>
                <div>
                    <label class="label" for="bp-title">{{ __('الاسم الظاهر') }}</label>
                    <input id="bp-title" name="title" class="input" maxlength="80" value="{{ old('title', $settings['title']) }}" placeholder="{{ filled($est->brand_name) || filled($est->brand_name_en) ? $est->displayBrand() : __('اسم علامتك التجارية') }}">
                    @error('title')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                    <p class="mt-1 text-xs text-slate-500">{{ __('اتركه فارغًا لتظهر العلامة التجارية. ولا يظهر الاسم القانوني للمنشأة في الصفحة.') }}</p>
                </div>
                <div>
                    <label class="label" for="bp-about">{{ __('نبذة') }}</label>
                    <textarea id="bp-about" name="about" class="input" rows="2" maxlength="{{ \App\Services\BranchesPage::ABOUT_MAX }}" placeholder="{{ __('سطر قصير يعرّف بنشاطك') }}">{{ old('about', $settings['about']) }}</textarea>
                </div>
                <div>
                    <label class="label" for="bp-about-en">{{ __('نبذة بالإنجليزية') }}</label>
                    <textarea id="bp-about-en" name="about_en" class="input" rows="2" dir="ltr" maxlength="{{ \App\Services\BranchesPage::ABOUT_MAX }}">{{ old('about_en', $settings['about_en']) }}</textarea>
                </div>
                <div>
                    <label class="label" for="bp-view">{{ __('طريقة العرض') }}</label>
                    <select id="bp-view" name="view" class="input" required>
                        @foreach (OnlineStore::BRANCH_VIEWS as $k => $l)<option value="{{ $k }}" @selected(old('view', $settings['view']) === $k)>{{ __($l) }}</option>@endforeach
                    </select>
                    <p class="mt-1 text-xs text-slate-500">{{ __('تظهر الخريطة حين يكون مفتاح خرائط Google مضبوطًا في المنصة، وإلا تظهر القائمة فقط.') }}</p>
                </div>
                <div>
                    <label class="label" for="bp-wa">{{ __('رسالة واتساب الجاهزة') }}</label>
                    <input id="bp-wa" name="wa_text" class="input" maxlength="{{ \App\Services\BranchesPage::ABOUT_MAX }}" value="{{ old('wa_text', $settings['wa_text']) }}" placeholder="{{ __(OnlineStore::BRANCH_WA_TEXT) }}">
                    <p class="mt-1 text-xs text-slate-500">{{ __('يُستبدل {store} بالاسم الظاهر و{branch} باسم الفرع.') }}</p>
                </div>
            </div>
        </div>

        {{-- شكل الصفحة (TAS-3217): عنوان القائمة، وعلامة الفرع، ونمط الخريطة، ورمز QR، والبحث --}}
        <div class="card !p-4" data-look>
            <h2 class="font-bold">{{ __('شكل الصفحة') }}</h2>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="label" for="bp-heading">{{ __('عنوان القائمة') }}</label>
                    <input id="bp-heading" name="heading" class="input" maxlength="60" value="{{ old('heading', $settings['heading']) }}" placeholder="{{ __('فروعنا') }}">
                </div>
                <div>
                    <label class="label" for="bp-heading-en">{{ __('عنوان القائمة بالإنجليزية') }}</label>
                    <input id="bp-heading-en" name="heading_en" class="input" dir="ltr" maxlength="60" value="{{ old('heading_en', $settings['heading_en']) }}" placeholder="Our branches">
                </div>
                <div>
                    <label class="label" for="bp-pin">{{ __('علامة الفرع على الخريطة') }}</label>
                    <select id="bp-pin" name="pin" class="input" required>
                        @foreach (\App\Services\BranchesPage::PINS as $k => $l)<option value="{{ $k }}" @selected(old('pin', $settings['pin']) === $k)>{{ __($l) }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="bp-map-type">{{ __('نمط الخريطة') }}</label>
                    <select id="bp-map-type" name="map_type" class="input" required>
                        @foreach (\App\Services\BranchesPage::MAP_TYPES as $k => $l)<option value="{{ $k }}" @selected(old('map_type', $settings['map_type']) === $k)>{{ __($l) }}</option>@endforeach
                    </select>
                    <p class="mt-1 text-xs text-slate-500">{{ __('النمط الذي تفتح عليه الخريطة، ويستطيع الزائر تغييره.') }}</p>
                </div>
            </div>
            <div class="mt-4 space-y-3">
                <label class="flex items-start gap-3 text-sm">
                    <input type="hidden" name="qr" value="0"><input type="checkbox" name="qr" value="1" class="mt-0.5 size-5 shrink-0" @checked(old('qr', $settings['qr']))>
                    <span><span class="font-semibold">{{ __('رمز QR على الخريطة') }}</span><span class="block text-slate-500">{{ __('اعرض الصفحة على شاشة في المحل، فيمسح العملاء الرمز ويفتحونها بجوالاتهم. ومنه أيضًا ملصق جاهز للطباعة.') }}</span></span>
                </label>
                <label class="flex items-start gap-3 text-sm">
                    <input type="hidden" name="filters" value="0"><input type="checkbox" name="filters" value="1" class="mt-0.5 size-5 shrink-0" @checked(old('filters', $settings['filters']))>
                    <span><span class="font-semibold">{{ __('البحث وتصفية المدن') }}</span><span class="block text-slate-500">{{ __('يظهر حين يكون للمنشأة أكثر من ثلاثة فروع أو أكثر من مدينة.') }}</span></span>
                </label>
            </div>
        </div>

        {{-- الفروع الظاهرة وبيانات كل فرع --}}
        <div class="card !p-0" data-branches-table>
            <div class="flex flex-wrap items-center justify-between gap-2 p-4">
                <div>
                    <h2 class="font-bold">{{ __('الفروع الظاهرة') }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ __('يظهر في الصفحة الفرع المفعّل المختار فقط، ويظهر الفرع الجديد تلقائيًا. تُعدَّل بيانات الفرع (الهاتف وواتساب والعنوان والموقع) من صفحة الفروع.') }}</p>
                </div>
                <a href="{{ route('branches.index') }}" class="btn btn-ghost shrink-0">{{ __('بيانات الفروع') }}</a>
            </div>
            @if ($branches->isEmpty())
                <p class="border-t border-slate-100 p-4 text-sm text-slate-500 dark:border-slate-800">{{ __('لا توجد فروع مفعّلة يمكن عرضها.') }}</p>
            @else
                <div class="overflow-x-auto border-t border-slate-100 dark:border-slate-800">
                    <table class="table w-full text-sm">
                        <thead><tr><th class="w-10"><span class="sr-only">{{ __('ظاهر') }}</span></th><th>{{ __('الفرع') }}</th><th class="hidden sm:table-cell">{{ __('بيانات ناقصة') }}</th><th class="hidden sm:table-cell">{{ __('ساعات الدوام') }}</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($branches as $r)
                                @php $b = $r['model']; $h = $r['hours']; $gaps = $missing($r); @endphp
                                <tr data-row="{{ $b->public_id }}">
                                    <td><input type="checkbox" name="shown[]" value="{{ $b->id }}" class="size-4" aria-label="{{ __('إظهار :b', ['b' => $b->name]) }}" @checked(in_array($b->id, old('shown', array_diff($branches->pluck('model.id')->all(), $hidden)), false))></td>
                                    <td><div class="font-semibold">{{ $b->name }}</div>@if ($b->phone)<div class="text-xs text-slate-500" dir="ltr" style="text-align:start">{{ $b->phone }}</div>@endif
                                        <div class="mt-1 space-y-1 text-xs text-slate-500 sm:hidden">
                                            <div>{{ $h['on'] ? BranchMenu::hoursText($b) : __('ساعات الدوام غير محددة') }}</div>
                                            @if ($gaps)<div class="flex flex-wrap gap-1">@foreach ($gaps as $g)<span class="badge badge-warn">{{ __($g) }}</span>@endforeach</div>@endif
                                        </div>
                                    </td>
                                    <td class="hidden sm:table-cell">
                                        @if ($gaps)
                                            <div class="flex flex-wrap gap-1">@foreach ($gaps as $g)<span class="badge badge-warn">{{ __($g) }}</span>@endforeach</div>
                                        @else
                                            <span class="text-xs text-slate-500">{{ __('مكتملة') }}</span>
                                        @endif
                                    </td>
                                    <td class="hidden text-xs sm:table-cell">{{ $h['on'] ? BranchMenu::hoursText($b) : __('غير محددة') }}</td>
                                    <td class="whitespace-nowrap text-end">
                                        <button type="button" class="btn btn-ghost !px-2.5 !py-1 text-xs" onclick="openForm('dlg-hours', @js(['on' => $h['on'] ? '1' : '0', '_periods' => json_encode($h['periods']), 'days' => $h['days']]), @js(route('branches-page-settings.hours', $b)))" data-hours-btn>{{ __('الدوام') }}</button>
                                        @if ($url)<a href="{{ route('branches-page.branch.qr', [$est->branches_slug, $b->public_id, 'download' => 1]) }}" class="btn btn-ghost !px-2.5 !py-1 text-xs" data-branch-qr>{{ __('QR') }}</a>@endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($cloud)
                <p class="border-t border-slate-100 p-4 text-xs text-slate-500 dark:border-slate-800">{{ __('لا تظهر الفروع السحابية (:n) لأنه ليس لها محل يزوره العميل.', ['n' => $cloud]) }}</p>
            @endif
        </div>

        {{-- التواصل في تذييل الصفحة --}}
        <div class="card !p-4">
            <h2 class="font-bold">{{ __('حسابات التواصل') }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ __('تظهر في تذييل الصفحة، ولا يظهر إلا ما تكتبه.') }}</p>
            <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach (OnlineStore::SOCIALS as $k => $l)
                    <div>
                        <label class="label" for="bp-s-{{ $k }}">{{ __($l) }}</label>
                        <input id="bp-s-{{ $k }}" name="social[{{ $k }}]" type="url" class="input" dir="ltr" maxlength="300" placeholder="&#x200E;https://&#x200E;" value="{{ old('social.'.$k, $settings['social'][$k]) }}">
                        @error('social.'.$k)<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <div>
                    <label class="label" for="bp-web">{{ __('الموقع الإلكتروني') }}</label>
                    <input id="bp-web" name="website" type="url" class="input" dir="ltr" maxlength="300" placeholder="&#x200E;https://&#x200E;" value="{{ old('website', $settings['website']) }}">
                </div>
                <div>
                    <label class="label" for="bp-mail">{{ __('البريد الإلكتروني') }}</label>
                    <input id="bp-mail" name="email" type="email" class="input" dir="ltr" maxlength="120" value="{{ old('email', $settings['email']) }}">
                </div>
            </div>
        </div>
        <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
    </form>

    <x-form-dialog id="dlg-hours" :label="__('ساعات الدوام')" :action="route('branches-page-settings.update')" :title="__('ساعات دوام الفرع')" :hint="__('تظهر في صفحة الفروع وفي مواقع الفروع بالمتجر والمنيو.')">
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="on" value="0"><input type="checkbox" name="on" value="1" class="size-4"> {{ __('للفرع ساعات دوام محددة') }}</label>
        @include('partials.hours-periods', ['name' => 'periods', 'periods' => BranchMenu::EMPTY['hours']['periods'], 'sync' => true, 'id' => 'h'])
        <div class="sm:col-span-2">
            <span class="label">{{ __('أيام العمل') }}</span>
            <div class="flex flex-wrap gap-1.5">
                @foreach (BranchMenu::DAYS as $i => $d)
                    <label class="flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1.5 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-slate-100"><input type="checkbox" name="days[]" value="{{ $i }}" class="rounded"> {{ __($d) }}</label>
                @endforeach
            </div>
        </div>
    </x-form-dialog>
</x-layouts.app>
