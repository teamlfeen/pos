<x-layouts.admin title="الباقات والأسعار" subtitle="تظهر الباقات المفعلة في الصفحة الرئيسية وصفحة التسجيل بترتيبها.">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-plan', {is_active: true})">{{ __('إضافة باقة') }}</button>
    </x-slot:actions>
    @if ($unified = \App\Platform\ServicePricing::unified())
        <div class="card mb-4 text-sm" data-unified-note>{{ __('السعر الأساسي موحد لكل الأنشطة: :monthly ريال شهريًا، و:yearly للسنة الأولى، و:renewal لكل تجديد سنوي. هذه الباقات للاشتراكات القديمة فقط.', ['monthly' => (float) $unified['monthly'], 'yearly' => (float) $unified['yearly'], 'renewal' => (float) $unified['renewal']]) }} <a href="{{ route('admin.plans.services') }}" class="underline">{{ __('الخدمات الأساسية وأسعارها') }}</a></div>
    @endif
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($plans as $plan)
            <div class="card flex flex-col">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h2 class="font-bold">{{ $plan->label() }}</h2>
                        <p class="text-sm text-slate-500">{{ $plan->label('tagline') }}</p>
                    </div>
                    <div class="flex shrink-0 gap-1">
                        @if ($plan->is_featured)<span class="badge">{{ __('مميزة') }}</span>@endif
                        <span class="badge {{ $plan->is_active ? 'badge-good' : 'badge-bad' }}">{{ $plan->is_active ? __('مفعلة') : __('مخفية') }}</span>
                    </div>
                </div>
                <div class="mt-4 grid grid-cols-3 gap-2 text-sm">
                    <div class="rounded-lg bg-slate-100 p-2 dark:bg-slate-800">{{ __('شهري') }}<div class="font-bold"><bdi>{{ number_format($plan->price_monthly, 2) }}</bdi> <x-sar /></div></div>
                    <div class="rounded-lg bg-slate-100 p-2 dark:bg-slate-800">{{ __('سنوي') }}<div class="font-bold"><bdi>{{ number_format($plan->price_yearly, 2) }}</bdi> <x-sar /></div>@if ($plan->savingPct('yearly'))<div class="text-xs text-slate-500">−{{ $plan->savingPct('yearly') }}%</div>@endif</div>
                    <div class="rounded-lg bg-slate-100 p-2 dark:bg-slate-800">{{ __('سنتان') }}<div class="font-bold">@if ($plan->price_biennial > 0)<bdi>{{ number_format($plan->price_biennial, 2) }}</bdi> <x-sar />@else — @endif</div>@if ($plan->savingPct('biennial'))<div class="text-xs text-slate-500">−{{ $plan->savingPct('biennial') }}%</div>@endif</div>
                </div>
                @php $special = count($plan->sector_prices ?? []); @endphp
                <dl class="mt-3 grid gap-1 text-sm" data-plan-pricing>
                    <div class="flex justify-between gap-2"><dt class="text-slate-500">{{ __('النشاط الإضافي') }}</dt><dd>@if (\App\Platform\PlanPricing::extraUnit($plan, 'monthly') > 0 || \App\Platform\PlanPricing::extraUnit($plan, 'yearly') > 0)<bdi>{{ number_format(\App\Platform\PlanPricing::extraUnit($plan, 'monthly'), 2) }}</bdi> {{ __('/ شهريًا') }} · <bdi>{{ number_format(\App\Platform\PlanPricing::extraUnit($plan, 'yearly'), 2) }}</bdi> {{ __('/ سنويًا') }}@else{{ __('مشمول بلا رسوم') }}@endif</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-slate-500">{{ __('أسعار الفئات') }}</dt><dd>{{ $special ? trans_choice('{1} سعر خاص لفئة واحدة|{2} سعر خاص لفئتين|[3,10] سعر خاص لـ :count فئات|[11,*] سعر خاص لـ :count فئة', $special) : __('السعر الموحد لكل الفئات') }}</dd></div>
                    @foreach ($plan->sector_prices ?? [] as $sector => $row)
                        <div class="flex justify-between gap-2 ps-3 text-xs"><dt>{{ __($sectors[$sector]['label'] ?? $sector) }}</dt><dd>{{-- بترتيب المدد (MySQL يرتب مفاتيح JSON بطولها) --}}{!! collect(\App\Models\Subscription::CYCLES)->filter(fn ($l, $c) => isset($row[$c]))->map(fn ($l, $c) => '<bdi>'.number_format($row[$c], 2).'</bdi> '.e(__($l)))->implode(' · ') !!}</dd></div>
                    @endforeach
                </dl>
                <p class="mt-3 text-sm">
                    @foreach (\App\Models\Plan::LIMIT_LABELS as $key => $label){{ __($label) }}: <b>{{ $plan->limit($key) ?? __('بلا حد') }}</b>@if (! $loop->last) · @endif @endforeach
                </p>
                <ul class="mt-3 flex-1 list-disc space-y-1 ps-5 text-sm text-slate-600 dark:text-slate-400">
                    @foreach ($plan->label('features') ?? [] as $f)<li>{{ $f }}</li>@endforeach
                </ul>
                <div class="mt-4 flex items-center justify-between border-t border-slate-200 pt-3 text-sm dark:border-slate-800">
                    <span class="text-slate-500">{{ __('المشتركون: :n', ['n' => $plan->subscriptions_count]) }}</span>
                    <button type="button" class="btn btn-ghost" onclick="openForm('dlg-plan', {{ Js::from([...$plan->only('code', 'name', 'name_en', 'tagline', 'tagline_en', 'price_monthly', 'price_yearly', 'price_biennial', 'max_branches', 'max_users', 'max_registers', 'sort', 'is_active', 'is_featured'), 'features' => implode("\n", $plan->features ?? []), 'features_en' => implode("\n", $plan->features_en ?? []), ...$plan->only('extra_activity_monthly', 'extra_activity_yearly', 'extra_activity_biennial'), ...collect($plan->sector_prices ?? [])->flatMap(fn ($row, $sec) => collect($row)->mapWithKeys(fn ($v, $c) => ["sector_prices[$sec][$c]" => $v]))->all()]) }}, '{{ route('admin.plans.update', $plan) }}')">{{ __('تعديل') }}</button>
                </div>
            </div>
        @endforeach
    </div>

    <section class="card mt-6" data-price-log>
        <h2 class="font-bold">{{ __('سجل تغييرات الأسعار') }}</h2>
        @if ($changes->isEmpty())
            <p class="mt-2 text-sm text-slate-500">{{ __('لم تتغير الأسعار بعد.') }}</p>
        @else
            <div class="mt-3 overflow-x-auto">
                <table class="table text-sm">
                    <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('الباقة') }}</th><th>{{ __('التغيير') }}</th><th>{{ __('بواسطة') }}</th><th>{{ __('المشتركون المُشعرون') }}</th><th>{{ __('يبدأ عليهم') }}</th></tr></thead>
                    <tbody>
                        @foreach ($changes as $ch)
                            <tr>
                                <td class="whitespace-nowrap"><bdi>{{ $ch->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</bdi></td>
                                <td>{{ $ch->plan?->label() }}</td>
                                <td>@foreach ($ch->changes as $c)<div>{{ __($c['label']) }}: <bdi>{{ $c['from'] > 0 ? number_format($c['from'], 2) : '—' }}</bdi> {{ app()->getLocale() === 'ar' ? '←' : '→' }} <bdi>{{ $c['to'] > 0 ? number_format($c['to'], 2) : '—' }}</bdi></div>@endforeach</td>
                                <td>{{ $ch->admin?->name ?? '—' }}</td>
                                <td><bdi>{{ $ch->notified }}</bdi></td>
                                <td><bdi>{{ $ch->applies_from?->format('Y-m-d') ?? __('الدفعة القادمة') }}</bdi></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <x-form-dialog id="dlg-plan" :label="__('باقة')" :action="route('admin.plans.store')" wide :tabs="true">
        <div class="fd-sec">{{ __('البيانات') }}</div>
        <div><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required maxlength="60"></div>
        <div><label class="label">{{ __('الرمز') }}</label><input name="code" class="input" dir="ltr" required maxlength="30" pattern="[A-Za-z0-9_\-]+" placeholder="pro"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('الوصف المختصر') }}</label><input name="tagline" class="input" maxlength="160"></div>
        <div><label class="label">{{ __('الاسم بالإنجليزية') }}</label><input name="name_en" class="input" dir="ltr" maxlength="60" placeholder="Advanced"></div>
        <div><label class="label">{{ __('الوصف بالإنجليزية') }}</label><input name="tagline_en" class="input" dir="ltr" maxlength="160"></div>
        <div><label class="label">{{ __('الترتيب') }}</label><input name="sort" type="number" min="0" class="input"></div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1"> {{ __('مفعلة (تظهر في صفحة الأسعار)') }}</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_featured" value="1"> {{ __('مميزة («الأكثر طلبًا»)') }}</label>
        <div class="fd-sec">{{ __('الأسعار والحدود') }}</div>
        <div><label class="label">{{ __('السعر الشهري') }}</label><input name="price_monthly" type="number" step="0.01" min="0" class="input" required></div>
        <div><label class="label">{{ __('السعر السنوي') }}</label><input name="price_yearly" type="number" step="0.01" min="0" class="input" required></div>
        <div class="sm:col-span-2"><label class="label">{{ __('سعر السنتين') }}</label><input name="price_biennial" type="number" step="0.01" min="0" class="input"><p class="mt-1 text-xs text-slate-500">{{ __('يُدفع مرة واحدة لسنتين. 0 أو فارغ = لا تُعرض هذه المدة. اجعل سعر الشهر فيه أقل من السنوي.') }}</p></div>
        <div><label class="label">{{ __('حد الفروع') }}</label><input name="max_branches" type="number" min="1" class="input" placeholder="{{ __('بلا حد') }}"></div>
        <div><label class="label">{{ __('حد المستخدمين النشطين') }}</label><input name="max_users" type="number" min="1" class="input" placeholder="{{ __('بلا حد') }}"></div>
        <div><label class="label">{{ __('حد الصناديق') }}</label><input name="max_registers" type="number" min="1" class="input" placeholder="{{ __('بلا حد') }}"></div>
        {{-- السعر الأساسي موحد لكل الأنشطة (TAS-3635): لا أسعار خاصة للفئات ما دام مفعّلًا، والحفظ يزيل القديم منها --}}
        @unless (\App\Platform\ServicePricing::unified())
        <div class="fd-sec">{{ __('أسعار الفئات') }}</div>
        <p class="text-sm text-slate-500 sm:col-span-2">{{ __('السعر الموحد للباقة هو الأساس. اكتب سعرًا خاصًا لفئة نشاط إن أردت، ويُطبّق حسب فئة النشاط الرئيسي للمنشأة. الفارغ = سعر الباقة.') }}</p>
        <div class="overflow-x-auto sm:col-span-2" data-sector-prices>
            <table class="table text-sm">
                <thead><tr><th>{{ __('الفئة') }}</th>@foreach (\App\Models\Subscription::CYCLES as $c => $label)<th>{{ __($label) }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($sectors as $key => $sector)
                        <tr><td class="whitespace-nowrap">{{ __($sector['label']) }}</td>@foreach (\App\Models\Subscription::CYCLES as $c => $label)<td><input name="sector_prices[{{ $key }}][{{ $c }}]" type="number" step="0.01" min="0" class="input min-w-24" placeholder="{{ __('سعر الباقة') }}" aria-label="{{ __($sector['label']) }} — {{ __($label) }}"></td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endunless
        <div class="fd-sec">{{ __('النشاط الإضافي') }}</div>
        <p class="text-sm text-slate-500 sm:col-span-2">{{ __('النشاط الأول مشمول في سعر الباقة، وكل نشاط فعّال بعده يُضاف بهذا السعر. 0 = بلا رسوم.') }}</p>
        <div><label class="label">{{ __('شهريًا') }}</label><input name="extra_activity_monthly" type="number" step="0.01" min="0" class="input" placeholder="0"></div>
        <div><label class="label">{{ __('سنويًا') }}</label><input name="extra_activity_yearly" type="number" step="0.01" min="0" class="input" placeholder="0"></div>
        <div><label class="label">{{ __('كل سنتين') }}</label><input name="extra_activity_biennial" type="number" step="0.01" min="0" class="input" placeholder="0"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('عند تغيير أي سعر يُشعر المشتركون الذين يتغير سعرهم، ويبقى سعرهم الحالي حتى نهاية فترتهم وما لا يقل عن :days يومًا.', ['days' => \App\Platform\PlanPricing::NOTICE_DAYS]) }}</p>
        <div class="fd-sec">{{ __('المزايا') }}</div>
        <div class="sm:col-span-2"><label class="label">{{ __('المزايا (ميزة في كل سطر)') }}</label><textarea name="features" rows="6" class="input"></textarea></div>
        <div class="sm:col-span-2"><label class="label">{{ __('المزايا بالإنجليزية (اختياري، تظهر في الصفحة الإنجليزية)') }}</label><textarea name="features_en" rows="4" class="input" dir="ltr"></textarea></div>
    </x-form-dialog>
</x-layouts.admin>
