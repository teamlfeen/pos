{{-- نافذة عضو النادي (TAS-3620): فرد دائمًا بلا عنوان، وفيها الهوية والجنسية وصورة الوجه والفرع المتاح والحالة وجهة العمل --}}
@php
    $u = auth()->user();
    $mBranches = \App\Models\Branch::whereIn('id', $u->branchIds())->orderBy('name')->get(['id', 'name']);
    $mGroups = \App\Models\CustomerGroup::with('priceList:id,name,adjust_pct,is_active')->where('establishment_id', $u->establishment_id)->orderBy('name')->get();
@endphp
<x-form-dialog id="dlg-customer" :label="__('عضو')" :action="route('parties.store')" :hint="__('الاسم والجوال يكفيان للحفظ، والباقي يكتمل عند الاستقبال.')" wide tabs side multipart>
    <input type="hidden" name="role" value="customer">
    <input type="hidden" name="is_customer" value="1">
    <input type="hidden" name="member" value="1">
    <input type="hidden" name="kind" value="individual">

    <div class="fd-sec">{{ __('البيانات') }}</div>
    <div class="sm:col-span-2"><label class="label" for="md-name">{{ __('الاسم') }}</label><input id="md-name" name="name" class="input" required autofocus></div>
    <div><label class="label" for="md-phone">{{ __('الجوال') }}</label><input id="md-phone" name="phone" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx"></div>
    @if (session('phone_owner'))
        <label class="flex items-start gap-2 rounded-xl border border-slate-300 bg-slate-50 p-3 text-sm sm:col-span-2 dark:border-slate-700 dark:bg-slate-800/60"><input type="checkbox" name="move_phone" value="1" class="mt-0.5 size-4 shrink-0"><span>{{ __('انقل الرقم إلى هذا الطرف: يُحذف من «:name» ويُسجَّل النقل في ملاحظاته بالتاريخ واسمك.', ['name' => session('phone_owner')]) }}</span></label>
    @endif
    <div><label class="label" for="md-email">{{ __('البريد') }}</label><input id="md-email" name="email" type="email" class="input" dir="ltr" placeholder="name@mail.com"></div>
    <div><label class="label" for="md-gender">{{ __('الجنس') }}</label><select id="md-gender" name="gender" class="input"><option value="">—</option>@foreach (\App\Models\Party::GENDERS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    <div><label class="label" for="md-bd">{{ __('تاريخ الميلاد') }}</label><input id="md-bd" name="birth_date" type="date" class="input" max="{{ now(config('app.display_timezone'))->subDay()->toDateString() }}"></div>
    <div><label class="label" for="md-code">{{ __('الرمز') }}</label><input id="md-code" name="code" class="input cursor-not-allowed bg-slate-50 text-slate-500 dark:bg-slate-800/60" dir="ltr" readonly tabindex="-1" placeholder="{{ __('يُولَّد تلقائيًا') }}"></div>

    <div class="fd-sec">{{ __('الهوية والصورة') }}</div>
    <div><label class="label" for="md-nid">{{ __('الهوية / الإقامة') }}</label><input id="md-nid" name="national_id" class="input" dir="ltr" inputmode="numeric" maxlength="10" placeholder="1xxxxxxxxx"></div>
    <div><label class="label" for="md-nat">{{ __('الجنسية') }}</label><select id="md-nat" name="nationality" class="input"><option value="">—</option>@foreach (\App\Models\Employee::NATIONALITIES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    <div class="sm:col-span-2"><label class="label" for="md-photo">{{ __('صورة الوجه') }}</label><input id="md-photo" name="photo" type="file" accept="image/*" capture="user" class="input"><p class="mt-1 text-xs text-slate-500">{{ __('تظهر لموظف الاستقبال ليطابق الداخل بصاحب العضوية. صورة واضحة للوجه من الأمام. اتركها فارغة للإبقاء على الحالية.') }}</p></div>
    <label class="fd-check sm:col-span-2"><input type="hidden" name="remove_photo" value="0"><input type="checkbox" name="remove_photo" value="1"><span>{{ __('حذف الصورة الحالية') }}</span></label>

    <div class="fd-sec">{{ __('العضوية') }}</div>
    <div class="sm:col-span-2">
        <span class="label">{{ __('الحالة') }}</span>
        <div class="grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800" role="radiogroup" aria-label="{{ __('الحالة') }}">
            <label class="pk-seg"><input type="radio" name="is_lead" value="0" class="sr-only" checked><span>{{ __('عميل مؤكد') }}</span></label>
            <label class="pk-seg"><input type="radio" name="is_lead" value="1" class="sr-only"><span>{{ __('عميل محتمل') }}</span></label>
        </div>
        <p class="mt-1 text-xs text-slate-500">{{ __('المحتمل: زار النادي أو سأل ولم يشترك بعد، فيظهر في متابعة المبيعات.') }}</p>
    </div>
    <div><label class="label" for="md-branch">{{ __('الفرع المتاح له') }}</label><select id="md-branch" name="branch_id" class="input"><option value="">{{ __('كل الفروع') }}</option>@foreach ($mBranches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
    <div>
        <label class="label" for="md-employer">{{ __('جهة العمل') }}</label>
        <select id="md-employer" name="customer_group_id" class="input"><option value="">{{ __('— بدون —') }}</option>@foreach ($mGroups as $g)<option value="{{ $g->id }}">{{ $g->name }}@if ($g->priceList?->is_active && $g->priceList->adjust_pct < 0) · {{ __('خصم :pct%', ['pct' => rtrim(rtrim(number_format(abs($g->priceList->adjust_pct), 2), '0'), '.')]) }}@endif</option>@endforeach</select>
        <p class="mt-1 text-xs text-slate-500">{{ __('خصم الجهة يُطبّق تلقائيًا عند بيع اشتراكه من الاستقبال. الجهات وخصوماتها من «الباقات والإعدادات».') }}</p>
    </div>
    <div class="sm:col-span-2"><label class="label" for="md-notes">{{ __('ملاحظات') }}</label><textarea id="md-notes" name="notes" rows="2" class="input" placeholder="{{ __('حالة صحية، أو هدف تدريبي… تظهر للموظفين فقط') }}"></textarea></div>
    @include('partials.custom-fields', ['entity' => 'customer'])
</x-form-dialog>
