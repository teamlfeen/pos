<x-layouts.admin title="المتاجر" :subtitle="'عدد النتائج: '.$stores->count()">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-store')">إضافة متجر</button>
    </x-slot:actions>
    @php $fmt = fn ($d) => $d?->timezone(config('app.display_timezone'))->format('Y-m-d'); @endphp
    <form method="GET" class="card mb-4 grid gap-3 sm:grid-cols-[1fr_auto_auto_auto_auto]">
        <input type="search" name="q" value="{{ $q }}" class="input" placeholder="ابحث بالاسم أو البريد أو الجوال أو الرقم الضريبي">
        <select name="plan" class="input" aria-label="الباقة">
            <option value="">كل الباقات</option>
            @foreach ($plans as $p)<option value="{{ $p->id }}" @selected(request('plan') == $p->id)>{{ $p->name }}</option>@endforeach
        </select>
        <select name="state" class="input" aria-label="الحالة">
            <option value="">كل الحالات</option>
            @foreach (\App\Models\Subscription::STATES as $k => [$label]) <option value="{{ $k }}" @selected($state === $k)>{{ $label }}</option>@endforeach
            <option value="none" @selected($state === 'none')>بلا اشتراك</option>
        </select>
        <select name="legal" class="input" aria-label="التوثيق">
            <option value="">كل حالات التوثيق</option>
            <option value="pending" @selected(request('legal') === 'pending')>توثيق قيد المراجعة</option>
        </select>
        <button class="btn btn-ghost border border-slate-300 dark:border-slate-700">تصفية</button>
    </form>

    <div class="card overflow-x-auto p-0">
        <table class="table">
            <thead><tr><th>المتجر</th><th>المالك</th><th>الباقة</th><th>الحالة</th><th>ينتهي في</th><th>الفروع</th><th>المستخدمون</th><th>التسجيل</th></tr></thead>
            <tbody>
            @forelse ($stores as $e)
                @php $sub = $e->subscription; $owner = $e->users->first(); @endphp
                <tr>
                    <td><a href="{{ route('admin.stores.show', $e) }}" class="font-medium hover:underline">{{ $e->name }}</a>@if ($e->legal_status === 'pending')<span class="badge ms-1 {{ $e->legalStateBadge() }}">توثيق قيد المراجعة</span>@endif</td>
                    <td class="text-sm">{{ $owner?->name }}<div class="text-xs text-slate-500" dir="ltr">{{ $owner?->email }}</div></td>
                    <td>{{ $sub?->plan?->name ?? '—' }}</td>
                    <td>@if ($sub)<span class="badge {{ $sub->stateBadge() }}">{{ $sub->stateLabel() }}</span>@else <span class="badge">بلا اشتراك</span> @endif</td>
                    <td><bdi>{{ $sub ? ($fmt($sub->endsOn()) ?? 'بلا نهاية') : '—' }}</bdi></td>
                    <td class="tabular-nums">{{ $e->branches_count }}</td>
                    <td class="tabular-nums">{{ $e->users_count }}</td>
                    <td><bdi>{{ $fmt($e->created_at) }}</bdi></td>
                </tr>
            @empty
                <tr><td colspan="8" class="py-8 text-center text-slate-500">لا توجد متاجر مطابقة.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <x-form-dialog id="dlg-store" label="متجر" :action="route('admin.stores.store')" hint="ينشأ المتجر بفرع رئيسي وصندوق ومستخدم مالك.">
        <div><label class="label">اسم المتجر</label><input name="store_name" class="input" required maxlength="120" dir="auto"></div>
        <div><label class="label">الاسم باللغة الأخرى (اختياري)</label><input name="store_name_other" class="input" maxlength="120" dir="auto"><p class="mt-1 text-xs text-slate-500">يُحفظ الاسم المكتوب بحروف عربية اسمًا عربيًا، والمكتوب بحروف لاتينية اسمًا إنجليزيًا.</p></div>
        <div><label class="label">فئة النشاط</label><select name="business_mode" class="input"><option value="retail">التجزئة</option><option value="restaurant">المطاعم والمقاهي (طاولات ومطبخ)</option></select></div>
        <div><label class="label">النشاط</label>@include('partials.business-kind', ['mode' => 'retail'])</div>
        <div><label class="label">اسم المالك</label><input name="owner_name" class="input" required maxlength="120"></div>
        <div><label class="label">الجوال</label><input name="phone" class="input" dir="ltr" placeholder="05XXXXXXXX" maxlength="10"></div>
        <div><label class="label">البريد الإلكتروني</label><input name="email" type="email" class="input" dir="ltr" required></div>
        <div><label class="label">كلمة المرور (اختياري)</label><input name="password" class="input" dir="ltr" minlength="8" autocomplete="new-password" placeholder="اتركها فارغة لترسل للمالك دعوة بالبريد"></div>
        <div><label class="label">الباقة</label><select required name="plan_id" class="input">@foreach ($plans as $p)<option value="{{ $p->id }}" @selected($p->is_featured)>{{ $p->name }}</option>@endforeach</select></div>
        <div><label class="label">الدورة</label><select required name="cycle" class="input">@foreach (\App\Models\Subscription::CYCLES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
        <div><label class="label">مهلة قبل الدفع (أيام)</label><input required name="trial_days" type="number" min="0" max="365" value="0" class="input"><p class="mt-1 text-xs text-slate-500">0 = بانتظار الدفع (المهلة الافتراضية {{ config('platform.payment_days') }} أيام).</p></div>
    </x-form-dialog>
</x-layouts.admin>
