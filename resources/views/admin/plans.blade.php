<x-layouts.admin title="الباقات والأسعار" subtitle="تظهر الباقات المفعلة في الصفحة الرئيسية وصفحة التسجيل بترتيبها.">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-plan', {is_active: true})">{{ __('إضافة باقة') }}</button>
    </x-slot:actions>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($plans as $plan)
            <div class="card flex flex-col">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h2 class="font-bold">{{ $plan->name }} <span class="text-xs font-normal text-slate-500" dir="ltr">{{ $plan->code }}</span></h2>
                        <p class="text-sm text-slate-500">{{ $plan->tagline }}</p>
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
                <p class="mt-3 text-sm">
                    @foreach (\App\Models\Plan::LIMIT_LABELS as $key => $label){{ __($label) }}: <b>{{ $plan->limit($key) ?? __('بلا حد') }}</b>@if (! $loop->last) · @endif @endforeach
                </p>
                <ul class="mt-3 flex-1 list-disc space-y-1 ps-5 text-sm text-slate-600 dark:text-slate-400">
                    @foreach ($plan->features ?? [] as $f)<li>{{ $f }}</li>@endforeach
                </ul>
                <div class="mt-4 flex items-center justify-between border-t border-slate-200 pt-3 text-sm dark:border-slate-800">
                    <span class="text-slate-500">{{ __('المشتركون: :n', ['n' => $plan->subscriptions_count]) }}</span>
                    <button type="button" class="btn btn-ghost" onclick="openForm('dlg-plan', {{ Js::from([...$plan->only('code', 'name', 'name_en', 'tagline', 'tagline_en', 'price_monthly', 'price_yearly', 'price_biennial', 'max_branches', 'max_users', 'max_registers', 'sort', 'is_active', 'is_featured'), 'features' => implode("\n", $plan->features ?? []), 'features_en' => implode("\n", $plan->features_en ?? [])]) }}, '{{ route('admin.plans.update', $plan) }}')">{{ __('تعديل') }}</button>
                </div>
            </div>
        @endforeach
    </div>

    <x-form-dialog id="dlg-plan" :label="__('باقة')" :action="route('admin.plans.store')" wide :tabs="true">
        <div class="fd-sec">{{ __('البيانات') }}</div>
        <div><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required maxlength="60"></div>
        <div><label class="label">{{ __('الرمز') }}</label><input name="code" class="input" dir="ltr" required maxlength="30" pattern="[A-Za-z0-9_-]+" placeholder="pro"></div>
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
        <div class="fd-sec">{{ __('المزايا') }}</div>
        <div class="sm:col-span-2"><label class="label">{{ __('المزايا (ميزة في كل سطر)') }}</label><textarea name="features" rows="6" class="input"></textarea></div>
        <div class="sm:col-span-2"><label class="label">{{ __('المزايا بالإنجليزية (اختياري، تظهر في الصفحة الإنجليزية)') }}</label><textarea name="features_en" rows="4" class="input" dir="ltr"></textarea></div>
    </x-form-dialog>
</x-layouts.admin>
