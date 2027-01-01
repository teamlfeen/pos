@php use App\Models\Employee; @endphp
{{-- نافذة الموظف (إضافة/تعديل): openForm('dlg-employee') أو openForm('dlg-employee', values, url) --}}
<x-form-dialog id="dlg-employee" :label="__('موظف')" :action="route('hr.employees.store')" wide :tabs="true">
    <div class="fd-sec">{{ __('الأساسية') }}</div>
    <div><label class="label">{{ __('الاسم الكامل') }}</label><input name="name" class="input" required></div>
    <div><label class="label">{{ __('الاسم بالإنجليزية') }}</label><input name="name_en" class="input" dir="ltr"></div>
    <div><label class="label">{{ __('الجنسية') }}</label><select name="nationality" class="input" required>@foreach (Employee::NATIONALITIES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    <div class="grid grid-cols-2 gap-2">
        <div><label class="label">{{ __('الجنس') }}</label><select required name="gender" class="input">@foreach (Employee::GENDERS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('الحالة الاجتماعية') }}</label><select name="marital_status" class="input"><option value="">—</option>@foreach (Employee::MARITAL as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    </div>
    <div><label class="label">{{ __('تاريخ الميلاد') }}</label><input name="birth_date" type="date" class="input"></div>
    <div><label class="label">{{ __('الجوال') }}</label><input name="phone" class="input" dir="ltr" placeholder="05xxxxxxxx"></div>
    <div><label class="label">{{ __('البريد') }}</label><input name="email" type="email" class="input" dir="ltr"></div>
    <div><label class="label">{{ __('الرقم الوظيفي') }}</label><input name="code" class="input" dir="ltr" placeholder="{{ __('تلقائي') }}"></div>

    <div class="fd-sec">{{ __('الوظيفة') }}</div>
    <div><label class="label">{{ __('المسمى الوظيفي') }}</label><input name="job_title" class="input" placeholder="{{ __('مثال: كاشير، أمين مستودع') }}"></div>
    <div><label class="label">{{ __('نوع العقد') }}</label><select required name="employment_type" class="input">@foreach (Employee::EMPLOYMENT_TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    {{-- جهة العمل (الكفالة): خانتا الاسم والرقم تظهران وتتغير تسميتهما حسب النوع --}}
    <div class="sm:col-span-2"><label class="label">{{ __('جهة العمل (الكفالة)') }}</label><select name="employer_type" class="input" data-employer>@foreach (Employee::EMPLOYER_TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    <div class="hidden [form:has([data-employer]>[value=other\_cr]:checked)_&]:block [form:has([data-employer]>[value=hired]:checked)_&]:block [form:has([data-employer]>[value=other]:checked)_&]:block">
        <label class="label"><span class="hidden [form:has([data-employer]>[value=other\_cr]:checked)_&]:inline">{{ __('اسم المنشأة') }}</span><span class="hidden [form:has([data-employer]>[value=hired]:checked)_&]:inline">{{ __('الجهة المؤجِّرة (شركة الاستقدام أو التشغيل)') }}</span><span class="hidden [form:has([data-employer]>[value=other]:checked)_&]:inline">{{ __('التوضيح') }}</span></label>
        <input name="employer_name" class="input" maxlength="150">
    </div>
    <div class="hidden [form:has([data-employer]>[value=other\_cr]:checked)_&]:block [form:has([data-employer]>[value=hired]:checked)_&]:block [form:has([data-employer]>[value=freelance]:checked)_&]:block">
        <label class="label"><span class="hidden [form:has([data-employer]>[value=other\_cr]:checked)_&]:inline">{{ __('رقم السجل التجاري') }}</span><span class="hidden [form:has([data-employer]>[value=hired]:checked)_&]:inline">{{ __('رقم سجلها التجاري') }}</span><span class="hidden [form:has([data-employer]>[value=freelance]:checked)_&]:inline">{{ __('رقم وثيقة العمل الحر') }}</span></label>
        <input name="employer_cr" class="input" dir="ltr" maxlength="20" inputmode="numeric">
    </div>
    <div><label class="label">{{ __('الفرع') }}</label><select name="branch_id" class="input" required>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->code }} — {{ $b->name }}</option>@endforeach</select></div>
    <div><label class="label">{{ __('القسم') }}</label><select name="department_id" class="input"><option value="">—</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></div>
    <div><label class="label">{{ __('تاريخ المباشرة') }}</label><input name="hire_date" type="date" class="input" required value="{{ now(config('app.display_timezone'))->toDateString() }}"></div>
    <div><label class="label">{{ __('الحالة') }}</label><select required name="status" class="input">@foreach (Employee::STATUSES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    <div><label class="label">{{ __('تاريخ انتهاء الخدمة') }}</label><input name="end_date" type="date" class="input"></div>
    <div><label class="label">{{ __('سبب انتهاء الخدمة') }}</label><input name="end_reason" class="input" placeholder="{{ __('استقالة، انتهاء عقد…') }}"></div>
    {{-- ربط الموظف بمستخدم: حساب موجود غير مربوط، أو إنشاء حساب جديد ببريد ودور (تصله دعوة) (لمن يملك صلاحية المستخدمين) --}}
    <div class="sm:col-span-2"><label class="label">{{ __('حساب الدخول (للتطبيق وتسجيل الحضور)') }}</label><select name="user_id" class="input"><option value="">{{ __('بدون حساب') }}</option>@if ($roles->isNotEmpty())<option value="new">+ {{ __('إنشاء حساب دخول جديد') }}</option>@endif @foreach ($users as $usr)<option value="{{ $usr->id }}">{{ $usr->name }} — {{ $usr->email }}</option>@endforeach @isset($e)@if ($e->user)<option value="{{ $e->user->id }}">{{ $e->user->name }} — {{ $e->user->email }}</option>@endif @endisset</select></div>
    @if ($roles->isNotEmpty())
        <div class="hidden gap-3 rounded-xl border border-slate-200 p-3 sm:col-span-2 sm:grid-cols-2 dark:border-slate-700 [form:has(option[value=new]:checked)_&]:grid">
            <div><label class="label">{{ __('بريد الدخول') }}</label><input name="account_email" type="email" class="input" dir="ltr" autocomplete="off"></div>
            <div><label class="label">{{ __('الدور') }}</label><select name="account_role_id" class="input">@foreach ($roles as $r)<option value="{{ $r->id }}">{{ __($r->name) }}</option>@endforeach</select></div>
            <p class="text-xs text-slate-500 sm:col-span-2">{{ __('يُنشأ المستخدم باسم الموظف وجواله، ويُربط بفرعه، وتصله دعوة على بريده ليعيّن كلمة مروره بنفسه.') }}</p>
        </div>
    @endif

    <div class="fd-sec">{{ __('الهوية') }}</div>
    <div><label class="label">{{ __('نوع الهوية') }}</label><select required name="id_type" class="input">@foreach (Employee::ID_TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    <div><label class="label">{{ __('رقم الهوية / الإقامة') }}</label><input name="id_number" class="input" dir="ltr" inputmode="numeric" maxlength="10"></div>
    <div><label class="label">{{ __('انتهاء الهوية / الإقامة') }}</label><input name="id_expiry" type="date" class="input"></div>
    <div><label class="label">{{ __('المهنة في الإقامة') }}</label><input name="profession_on_iqama" class="input"></div>
    <div><label class="label">{{ __('رقم الجواز') }}</label><input name="passport_number" class="input" dir="ltr"></div>
    <div><label class="label">{{ __('انتهاء الجواز') }}</label><input name="passport_expiry" type="date" class="input"></div>
    <div><label class="label">{{ __('انتهاء رخصة العمل') }}</label><input name="work_permit_expiry" type="date" class="input"></div>
    <div></div>

    <div class="fd-sec">{{ __('التأمينات') }}</div>
    <div><label class="label">{{ __('شركة التأمين الطبي') }}</label><input name="insurance_provider" class="input" placeholder="{{ __('مثال: بوبا، التعاونية') }}"></div>
    <div class="grid grid-cols-2 gap-2">
        <div><label class="label">{{ __('الفئة') }}</label><select name="insurance_class" class="input"><option value="">—</option>@foreach (Employee::INSURANCE_CLASSES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('رقم البطاقة') }}</label><input name="insurance_number" class="input" dir="ltr"></div>
    </div>
    <div><label class="label">{{ __('انتهاء التأمين الطبي') }}</label><input name="insurance_expiry" type="date" class="input"></div>
    <div><label class="label">{{ __('رقم التأمينات (GOSI)') }}</label><input name="gosi_number" class="input" dir="ltr"></div>
    <label class="sm:col-span-2 flex items-center gap-2 text-sm"><input type="hidden" name="gosi_registered" value="0"><input type="checkbox" name="gosi_registered" value="1" checked> {{ __('مسجّل في التأمينات الاجتماعية (السعودي 9.75% من الأساسي+السكن على الموظف و11.75% على المنشأة، وغير السعودي 2% على المنشأة)') }}</label>

    <div class="fd-sec">{{ __('الراتب') }}</div>
    <div><label class="label">{{ __('الراتب الأساسي') }}</label><input name="basic_salary" type="number" step="0.01" min="0" class="input" required></div>
    <div><label class="label">{{ __('بدل السكن') }}</label><input name="housing_allowance" type="number" step="0.01" min="0" class="input" placeholder="0"></div>
    <div><label class="label">{{ __('بدل النقل') }}</label><input name="transport_allowance" type="number" step="0.01" min="0" class="input" placeholder="0"></div>
    <div><label class="label">{{ __('بدلات أخرى') }}</label><input name="other_allowance" type="number" step="0.01" min="0" class="input" placeholder="0"></div>
    <div><label class="label">{{ __('البنك') }}</label><input name="bank_name" class="input"></div>
    <div><label class="label">{{ __('الآيبان') }}</label><input name="iban" class="input" dir="ltr" placeholder="SA0000000000000000000000"></div>

    <div class="fd-sec">{{ __('الدوام') }}</div>
    <div class="grid grid-cols-2 gap-2">
        <div><label class="label">{{ __('بداية الدوام') }}</label><input name="shift_start" type="time" class="input" value="09:00" required></div>
        <div><label class="label">{{ __('نهاية الدوام') }}</label><input name="shift_end" type="time" class="input" value="17:00" required></div>
    </div>
    <div class="grid grid-cols-2 gap-2">
        <div><label class="label">{{ __('بداية الفترة الثانية') }}</label><input name="shift2_start" type="time" class="input"></div>
        <div><label class="label">{{ __('نهاية الفترة الثانية') }}</label><input name="shift2_end" type="time" class="input"></div>
        <p class="col-span-2 -mt-1 text-xs text-slate-500">{{ __('اختيارية للدوام المقسوم (صباحي ومسائي)، ويُحسب التأخير والإضافي لكل فترة.') }}</p>
    </div>
    @if (Employee::leaveBalanceEnabled(auth()->user()->establishment?->settings))
    <div><label class="label">{{ __('الإجازة السنوية (يوم)') }}</label><input name="annual_leave_days" type="number" min="21" max="60" class="input" value="21" required></div>
    @endif
    <div class="sm:col-span-2"><label class="label">{{ __('أيام الإجازة الأسبوعية') }}</label>
        <div class="flex flex-wrap gap-2">@foreach (Employee::DAYS as $n => $l)<label class="flex items-center gap-1.5 rounded-full border border-slate-200 px-3 py-1 text-sm dark:border-slate-700"><input type="checkbox" name="weekly_off[]" value="{{ $n }}" @checked($n === 5)> {{ __($l) }}</label>@endforeach</div>
    </div>
    <div class="sm:col-span-2"><label class="label">{{ __('ملاحظات') }}</label><textarea name="notes" rows="2" class="input"></textarea></div>
</x-form-dialog>
