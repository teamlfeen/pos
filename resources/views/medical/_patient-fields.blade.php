{{-- حقول ملف المريض (نافذة الإضافة والتعديل): البيانات، والهوية، والملف الطبي، والطوارئ. يحتاج $px بادئة للمعرّفات --}}
<div class="fd-sec">{{ __('البيانات') }}</div>
<div class="sm:col-span-2"><label class="label" for="{{ $px }}-name">{{ __('الاسم الكامل') }}</label><input id="{{ $px }}-name" name="name" class="input" required maxlength="120"></div>
<div><label class="label" for="{{ $px }}-phone">{{ __('الجوال') }}</label><input id="{{ $px }}-phone" name="phone" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx" maxlength="20"></div>
<div><label class="label" for="{{ $px }}-gender">{{ __('الجنس') }}</label><select id="{{ $px }}-gender" name="gender" class="input"><option value="">—</option>@foreach (\App\Models\Party::GENDERS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
<div><label class="label" for="{{ $px }}-birth">{{ __('تاريخ الميلاد') }}</label><input id="{{ $px }}-birth" name="birth_date" type="date" class="input" max="{{ now()->toDateString() }}"></div>
<div><label class="label" for="{{ $px }}-nat">{{ __('الجنسية') }}</label><input id="{{ $px }}-nat" name="nationality" class="input" maxlength="60"></div>
<div><label class="label" for="{{ $px }}-occ">{{ __('المهنة') }}</label><select id="{{ $px }}-occ" name="occupation" class="input"><option value="">—</option>@foreach (\App\Models\PatientProfile::OCCUPATIONS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
<div><label class="label" for="{{ $px }}-marital">{{ __('الحالة الاجتماعية') }}</label><select id="{{ $px }}-marital" name="marital" class="input"><option value="">—</option>@foreach (\App\Models\PatientProfile::MARITAL as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>

<div class="fd-sec">{{ __('الهوية') }}</div>
<div><label class="label" for="{{ $px }}-idtype">{{ __('نوع الهوية') }}</label><select id="{{ $px }}-idtype" name="id_type" class="input"><option value="">—</option>@foreach (\App\Models\PatientProfile::ID_TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
<div><label class="label" for="{{ $px }}-nid">{{ __('رقم الهوية') }}</label><input id="{{ $px }}-nid" name="national_id" class="input tabular-nums" dir="ltr" maxlength="20"></div>
<p class="text-xs text-slate-500 sm:col-span-2">{{ __('رقم الهوية ورقم عضوية التأمين يُرسلان مع مطالبات شركة التأمين.') }}</p>

<div class="fd-sec">{{ __('الملف الطبي') }}</div>
<div><label class="label" for="{{ $px }}-blood">{{ __('فصيلة الدم') }}</label><select id="{{ $px }}-blood" name="blood_type" class="input" dir="ltr"><option value="">—</option>@foreach (\App\Models\PatientProfile::BLOOD as $b)<option value="{{ $b }}">{{ $b }}</option>@endforeach</select></div>
<div class="sm:col-span-2"><label class="label" for="{{ $px }}-allergy">{{ __('الحساسية') }}</label><input id="{{ $px }}-allergy" name="allergies" class="input" maxlength="500" placeholder="{{ __('مثل: البنسلين، الفول السوداني') }}"></div>
<div class="sm:col-span-2"><label class="label" for="{{ $px }}-chronic">{{ __('الأمراض المزمنة') }}</label><input id="{{ $px }}-chronic" name="chronic" class="input" maxlength="500" placeholder="{{ __('مثل: السكري، ارتفاع ضغط الدم') }}"></div>
<div class="sm:col-span-2"><label class="label" for="{{ $px }}-meds">{{ __('الأدوية الحالية') }}</label><input id="{{ $px }}-meds" name="medications" class="input" maxlength="500"></div>
<div class="sm:col-span-2"><label class="label" for="{{ $px }}-notes">{{ __('ملاحظات') }}</label><textarea id="{{ $px }}-notes" name="notes" rows="3" class="input" maxlength="1000"></textarea></div>

<div class="fd-sec">{{ __('الطوارئ') }}</div>
<div><label class="label" for="{{ $px }}-ename">{{ __('اسم جهة الاتصال') }}</label><input id="{{ $px }}-ename" name="emergency_name" class="input" maxlength="120"></div>
<div><label class="label" for="{{ $px }}-ephone">{{ __('جوال جهة الاتصال') }}</label><input id="{{ $px }}-ephone" name="emergency_phone" class="input" dir="ltr" inputmode="tel" maxlength="20"></div>
