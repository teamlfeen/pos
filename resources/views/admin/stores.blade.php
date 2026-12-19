<x-layouts.admin title="المتاجر" :subtitle="__('عدد النتائج: :n', ['n' => $stores->count()])">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-store')">{{ __('إضافة متجر') }}</button>
    </x-slot:actions>
    @php $fmt = fn ($d) => $d?->timezone(config('app.display_timezone'))->format('Y-m-d'); @endphp
    <form method="GET" class="card mb-4 grid gap-3 sm:grid-cols-[1fr_auto_auto_auto_auto]">
        <input type="search" name="q" value="{{ $q }}" class="input" placeholder="{{ __('ابحث بالاسم أو البريد أو الجوال أو الرقم الضريبي') }}">
        <select name="plan" class="input" aria-label="{{ __('الباقة') }}">
            <option value="">{{ __('كل الباقات') }}</option>
            @foreach ($plans as $p)<option value="{{ $p->id }}" @selected(request('plan') == $p->id)>{{ $p->label() }}</option>@endforeach
        </select>
        <select name="state" class="input" aria-label="{{ __('الحالة') }}">
            <option value="">{{ __('كل الحالات') }}</option>
            @foreach (\App\Models\Subscription::STATES as $k => [$label]) <option value="{{ $k }}" @selected($state === $k)>{{ __($label) }}</option>@endforeach
            <option value="none" @selected($state === 'none')>{{ __('بلا اشتراك') }}</option>
        </select>
        <select name="legal" class="input" aria-label="{{ __('التوثيق') }}">
            <option value="">{{ __('كل حالات التوثيق') }}</option>
            <option value="pending" @selected(request('legal') === 'pending')>{{ __('توثيق قيد المراجعة') }}</option>
            <option value="sectors" @selected(request('legal') === 'sectors')>{{ __('طلبات فتح فئة نشاط') }}</option>
        </select>
        <button class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('تصفية') }}</button>
    </form>

    <div class="card overflow-x-auto p-0">
        <table class="table">
            <thead><tr><th>{{ __('المتجر') }}</th><th>{{ __('المالك') }}</th><th>{{ __('الباقة') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('ينتهي في') }}</th><th>{{ __('الفروع') }}</th><th>{{ __('المستخدمون') }}</th><th>{{ __('التسجيل') }}</th></tr></thead>
            <tbody>
            @forelse ($stores as $e)
                @php $sub = $e->subscription; $owner = $e->users->first(); @endphp
                <tr>
                    <td><a href="{{ route('admin.stores.show', $e) }}" class="font-medium hover:underline">{{ $e->name }}</a>@if ($e->is_demo)<span class="badge badge-warn ms-1" data-demo-badge>{{ __('تجريبية') }}</span>@endif @if ($e->legal_status === 'pending')<span class="badge ms-1 {{ $e->legalStateBadge() }}">{{ __('توثيق قيد المراجعة') }}</span>@endif @if ($e->sector_requests_count)<span class="badge ms-1 border border-slate-400 text-slate-700 dark:text-slate-300">{{ __('طلب فتح فئة') }}</span>@endif</td>
                    <td class="text-sm">{{ $owner?->name }}<div class="text-xs text-slate-500" dir="ltr">{{ $owner?->email }}</div></td>
                    <td>{{ $sub?->plan?->label() ?? '—' }}</td>
                    <td>@if ($sub)<span class="badge {{ $sub->stateBadge() }}">{{ $sub->stateLabel() }}</span>@else <span class="badge">{{ __('بلا اشتراك') }}</span> @endif</td>
                    <td><bdi>{{ $sub ? ($fmt($sub->endsOn()) ?? __('بلا نهاية')) : '—' }}</bdi></td>
                    <td class="tabular-nums">{{ $e->branches_count }}</td>
                    <td class="tabular-nums">{{ $e->users_count }}</td>
                    <td><bdi>{{ $fmt($e->created_at) }}</bdi></td>
                </tr>
            @empty
                <x-empty-row cols="8">{{ __('لا توجد متاجر مطابقة.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
    </div>

    <x-form-dialog id="dlg-store" :label="__('متجر')" :action="route('admin.stores.store')" :hint="__('ينشأ المتجر بفرع رئيسي وصندوق ومستخدم مالك.')">
        <div><label class="label">{{ __('اسم المتجر') }}</label><input name="store_name" class="input" required maxlength="120" dir="auto"></div>
        <div><label class="label">{{ __('الاسم باللغة الأخرى (اختياري)') }}</label><input name="store_name_other" class="input" maxlength="120" dir="auto"><p class="mt-1 text-xs text-slate-500">{{ __('يُحفظ الاسم المكتوب بحروف عربية اسمًا عربيًا، والمكتوب بحروف لاتينية اسمًا إنجليزيًا.') }}</p></div>
        <div><label class="label">{{ __('فئة النشاط') }}</label><select name="business_mode" class="input"><option value="retail">{{ __('التجزئة') }}</option><option value="restaurant">{{ __('المطاعم والمقاهي (طاولات ومطبخ)') }}</option><option value="courier">{{ __('الشحن والتوصيل (الشبكة والشحنات)') }}</option></select></div>
        <div><label class="label">{{ __('النشاط') }}</label>@include('partials.business-kind', ['mode' => 'retail'])</div>
        <div><label class="label">{{ __('اسم المالك') }}</label><input name="owner_name" class="input" required maxlength="120"></div>
        <div><label class="label">{{ __('الجوال') }}</label><input name="phone" class="input" dir="ltr" placeholder="05XXXXXXXX" maxlength="10"></div>
        <div><label class="label">{{ __('البريد الإلكتروني') }}</label><input name="email" type="email" class="input" dir="ltr" required></div>
        <div><label class="label">{{ __('كلمة المرور (اختياري)') }}</label><input name="password" class="input" dir="ltr" minlength="8" autocomplete="new-password" placeholder="{{ __('اتركها فارغة لترسل للمالك دعوة بالبريد') }}"></div>
        <div><label class="label">{{ __('الباقة') }}</label><select required name="plan_id" class="input">@foreach ($plans as $p)<option value="{{ $p->id }}" @selected($p->is_featured)>{{ $p->label() }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('الدورة') }}</label><select required name="cycle" class="input">@foreach (\App\Models\Subscription::CYCLES as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select></div>
        <div><label class="flex items-start gap-2 text-sm"><input type="checkbox" name="demo" value="1" class="mt-1" data-demo-toggle><span><span class="font-medium">{{ __('منشأة تجريبية') }}</span><span class="block text-xs text-slate-500">{{ __('للعروض والتجربة: الدفع في متجرها بوضع التجربة، واشتراكها بلا دفع، ولا تدخل في التسويات ولا في إحصاءات المنصة. يمكنك تحويلها إلى حقيقية أو حذفها لاحقًا.') }}</span></span></label></div>
        <div><label class="label">{{ __('مهلة قبل الدفع (أيام)') }}</label><input required name="trial_days" type="number" min="0" max="365" value="0" class="input"><p class="mt-1 text-xs text-slate-500">{{ __('0 = بانتظار الدفع (المهلة الافتراضية :n أيام).', ['n' => config('platform.payment_days')]) }}</p></div>
    </x-form-dialog>
</x-layouts.admin>
