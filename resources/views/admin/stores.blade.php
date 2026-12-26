<x-layouts.admin title="المتاجر" :subtitle="__('عدد النتائج: :n', ['n' => $stores->count()])">
    <x-slot:beside><x-admin.store-scope /></x-slot:beside>
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-store')">{{ __('إضافة متجر') }}</button>
    </x-slot:actions>
    @php
        $fmt = fn ($d) => $d?->timezone(config('app.display_timezone'))->format('Y-m-d');
        // تبويبات الحالة بعددها (TAS-3877): الكل ثم حالات الاشتراك الموجودة فعلًا، ثم «بلا اشتراك»
        $stateTabs = collect(\App\Models\Subscription::STATES)->map(fn ($v) => $v[0])->put('none', 'بلا اشتراك')
            ->filter(fn ($label, $key) => ($stateCounts[$key] ?? 0) > 0 || $state === $key);
        $keep = array_filter(request()->only('q', 'plan', 'legal'));
    @endphp
    <nav class="mb-3 flex flex-wrap gap-2" aria-label="{{ __('حالة الاشتراك') }}" data-state-tabs>
        <a href="{{ route('admin.stores.index', $keep) }}" @class(['chip', 'chip-on' => ! $state])>{{ __('الكل') }} <span class="tab-count">{{ $stateCounts->sum() }}</span></a>
        @foreach ($stateTabs as $key => $label)
            <a href="{{ route('admin.stores.index', $keep + ['state' => $key]) }}" @class(['chip', 'chip-on' => $state === $key]) data-state-tab="{{ $key }}">{{ __($label) }} <span class="tab-count">{{ $stateCounts[$key] ?? 0 }}</span></a>
        @endforeach
    </nav>
    <x-filter-bar :search="__('ابحث بالاسم أو البريد أو الجوال أو الرقم الضريبي')" :keep="['state' => $state]">
        <div class="w-full sm:w-48"><label class="label !text-xs">{{ __('الباقة') }}</label>
            <select name="plan" class="input">
                <option value="">{{ __('كل الباقات') }}</option>
                @foreach ($plans as $p)<option value="{{ $p->id }}" @selected(request('plan') == $p->id)>{{ $p->label() }}</option>@endforeach
            </select>
        </div>
        <div class="w-full sm:w-56"><label class="label !text-xs">{{ __('التوثيق') }}</label>
            <select name="legal" class="input">
                <option value="">{{ __('كل حالات التوثيق') }}</option>
                <option value="pending" @selected(request('legal') === 'pending')>{{ __('توثيق قيد المراجعة') }}</option>
                <option value="sectors" @selected(request('legal') === 'sectors')>{{ __('طلبات فتح فئة نشاط') }}</option>
            </select>
        </div>
    </x-filter-bar>

    <div class="card overflow-x-auto p-0">
        <table class="table" data-stores-table>
            <thead><tr><th>{{ __('المتجر') }}</th><th class="hidden md:table-cell">{{ __('المالك') }}</th><th class="hidden lg:table-cell">{{ __('الباقة') }}</th><th>{{ __('الحالة') }}</th><th class="hidden sm:table-cell">{{ __('ينتهي في') }}</th><th class="hidden xl:table-cell">{{ __('الفروع') }}</th><th class="hidden xl:table-cell">{{ __('المستخدمون') }}</th><th class="hidden lg:table-cell">{{ __('التسجيل') }}</th></tr></thead>
            <tbody>
            @forelse ($stores as $e)
                @php $sub = $e->subscription; $owner = $e->users->first(); @endphp
                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                    <td class="py-3">
                        <div class="flex items-center gap-3">
                            <span @class(['grid size-9 shrink-0 place-items-center rounded-xl text-sm font-bold', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => ! $e->is_demo, 'border-2 border-dashed border-slate-400 text-slate-500' => $e->is_demo]) aria-hidden="true">{{ mb_substr($e->name, 0, 1) }}</span>
                            <span class="min-w-0">
                                <a href="{{ route('admin.stores.show', $e) }}" class="font-semibold hover:underline">{{ $e->name }}</a>
                                <span class="mt-0.5 flex flex-wrap gap-1">
                                    @if ($e->is_demo)<span class="badge border border-dashed border-slate-400 text-slate-600 dark:text-slate-300" data-demo-badge>{{ __('تجريبية') }}</span>@endif
                                    @if ($e->legal_status === 'pending')<span class="badge {{ $e->legalStateBadge() }}">{{ __('توثيق قيد المراجعة') }}</span>@endif
                                    @if ($e->sector_requests_count)<span class="badge border border-slate-400 text-slate-700 dark:text-slate-300">{{ __('طلب فتح فئة') }}</span>@endif
                                    <span class="text-xs text-slate-500 md:hidden">{{ $owner?->name }}</span>
                                </span>
                            </span>
                        </div>
                    </td>
                    <td class="hidden text-sm md:table-cell">{{ $owner?->name }}<div class="text-xs text-slate-500" dir="ltr">{{ $owner?->email }}</div></td>
                    <td class="hidden lg:table-cell">{{ $sub?->plan?->label() ?? '—' }}</td>
                    <td>@if ($sub)<span class="badge whitespace-nowrap {{ $sub->stateBadge() }}">{{ $sub->stateLabel() }}</span>@else <span class="badge whitespace-nowrap">{{ __('بلا اشتراك') }}</span> @endif</td>
                    <td class="hidden whitespace-nowrap sm:table-cell"><bdi>{{ $sub ? ($fmt($sub->endsOn()) ?? __('بلا نهاية')) : '—' }}</bdi></td>
                    <td class="hidden tabular-nums xl:table-cell">{{ $e->branches_count }}</td>
                    <td class="hidden tabular-nums xl:table-cell">{{ $e->users_count }}</td>
                    <td class="hidden whitespace-nowrap lg:table-cell"><bdi>{{ $fmt($e->created_at) }}</bdi></td>
                </tr>
            @empty
                <x-empty-row cols="8" :filtered="$q !== '' || $state || request()->filled('plan') || request()->filled('legal')">{{ \App\Platform\StoreScope::current() === 'demo' ? __('لا توجد متاجر تجريبية. أنشئ متجرًا تجريبيًا أو رابط معاينة لتظهر هنا.') : __('لا توجد متاجر بعد. تظهر هنا المتاجر بعد تسجيلها أو إضافتها.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
    </div>

    <x-form-dialog id="dlg-store" :label="__('متجر')" :action="route('admin.stores.store')" :hint="__('ينشأ المتجر بفرعه الأول وقنواته ومستخدم مالك.')">
        <div><label class="label">{{ __('اسم المتجر') }}</label><input name="store_name" class="input" required maxlength="120" dir="auto"></div>
        <div><label class="label">{{ __('الاسم باللغة الأخرى (اختياري)') }}</label><input name="store_name_other" class="input" maxlength="120" dir="auto"><p class="mt-1 text-xs text-slate-500">{{ __('يُحفظ الاسم المكتوب بحروف عربية اسمًا عربيًا، والمكتوب بحروف لاتينية اسمًا إنجليزيًا.') }}</p></div>
        <div><label class="label">{{ __('فئة النشاط') }}</label><select name="business_mode" class="input"><option value="retail">{{ __('التجزئة') }}</option><option value="restaurant">{{ __('المطاعم والمقاهي (طاولات ومطبخ)') }}</option><option value="courier">{{ __('الشحن والتوصيل (الشبكة والشحنات)') }}</option></select></div>
        <div><label class="label">{{ __('النشاط') }}</label>@include('partials.business-kind', ['mode' => 'retail'])</div>
        {{-- «أين تبيع؟» كما في التسجيل (TAS-3921): قنوات الفرع الأول، وبلا محل يكون الفرع سحابيًا بلا صندوق ظاهر --}}
        <fieldset class="sm:col-span-2"><legend class="label">{{ __('أين تبيع؟') }}</legend>
            <div class="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                @foreach (['shop' => 'محل (نقطة بيع)', 'store' => 'متجر إلكتروني', 'menu' => 'منيو إلكتروني'] as $ch => $chLabel)
                    <label class="flex items-center gap-2"><input type="checkbox" name="channels[]" value="{{ $ch }}" @checked($ch === 'shop')> {{ __($chLabel) }}</label>
                @endforeach
            </div>
        </fieldset>
        <div><label class="label">{{ __('اسم المالك') }}</label><input name="owner_name" class="input" required maxlength="120"></div>
        <div><label class="label">{{ __('الجوال') }}</label><input name="phone" class="input" dir="ltr" placeholder="05XXXXXXXX" maxlength="10"></div>
        <div><label class="label">{{ __('البريد الإلكتروني') }}</label><input name="email" type="email" class="input" dir="ltr" required></div>
        <div><label class="label">{{ __('كلمة المرور (اختياري)') }}</label><input name="password" class="input" dir="ltr" minlength="8" autocomplete="new-password" placeholder="{{ __('اتركها فارغة لترسل للمالك دعوة بالبريد') }}"></div>
        <div><label class="label">{{ __('الباقة') }}</label><select required name="plan_id" class="input">@foreach ($plans as $p)<option value="{{ $p->id }}" @selected($p->is_featured)>{{ $p->label() }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('الدورة') }}</label><select required name="cycle" class="input">@foreach (\App\Models\Subscription::CYCLES as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select></div>
        <div><label class="flex items-start gap-2 text-sm"><input type="checkbox" name="demo" value="1" class="mt-1" data-demo-toggle @checked(\App\Platform\StoreScope::current() === 'demo')><span><span class="font-medium">{{ __('منشأة تجريبية') }}</span><span class="block text-xs text-slate-500">{{ __('للعروض والتجربة: الدفع في متجرها بوضع التجربة، واشتراكها بلا دفع، ولا تدخل في التسويات ولا في إحصاءات المنصة. يمكنك تحويلها إلى حقيقية أو حذفها لاحقًا.') }}</span></span></label></div>
        <div><label class="label">{{ __('مهلة قبل الدفع (أيام)') }}</label><input required name="trial_days" type="number" min="0" max="365" value="0" class="input"><p class="mt-1 text-xs text-slate-500">{{ __('0 = بانتظار الدفع (المهلة الافتراضية :n أيام).', ['n' => config('platform.payment_days')]) }}</p></div>
    </x-form-dialog>
</x-layouts.admin>
