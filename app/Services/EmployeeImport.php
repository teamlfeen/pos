<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\DataImport;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;

/**
 * استيراد الموظفين وتصديرهم بنفس الأعمدة (الملف المصدَّر يُعاد استيراده للتحديث).
 * يُتعرَّف على الموظف الموجود برقمه الوظيفي أو رقم هويته أو جواله، والحقول الناقصة تأخذ قيمًا افتراضية مناسبة مع تنبيه.
 */
class EmployeeImport
{
    /** [العنوان، أسماء بديلة، مطلوب، مثال] — مثل DataImporter::FIELDS */
    public const FIELDS = [
        'code' => ['الرقم الوظيفي', ['رقم الموظف', 'employee code', 'employee no', 'emp no', 'code', 'الرمز', 'كود'], false, 'EMP-0001'],
        'name' => ['الاسم', ['اسم الموظف', 'الموظف', 'name', 'employee', 'employee name', 'full name'], true, 'خالد عبدالله'],
        'name_en' => ['الاسم بالإنجليزي', ['name en', 'english name', 'الاسم الانجليزي'], false, 'Khalid Abdullah'],
        'branch' => ['الفرع', ['branch', 'branch name', 'رمز الفرع'], false, ''],
        'department' => ['القسم', ['department', 'الإدارة', 'الادارة'], false, 'المبيعات'],
        'job_title' => ['المسمى الوظيفي', ['المسمى', 'الوظيفة', 'job title', 'position', 'title'], false, 'كاشير'],
        'gender' => ['الجنس', ['gender', 'sex'], false, 'ذكر'],
        'nationality' => ['الجنسية', ['nationality', 'الجنسيه'], false, 'سعودي'],
        'id_type' => ['نوع الهوية', ['id type', 'نوع الاثبات', 'نوع الإثبات'], false, 'هوية وطنية'],
        'id_number' => ['رقم الهوية', ['الهوية', 'رقم الإقامة', 'رقم الاقامة', 'الإقامة', 'id number', 'national id', 'iqama'], false, '1012345678'],
        'id_expiry' => ['انتهاء الهوية', ['انتهاء الإقامة', 'id expiry', 'iqama expiry'], false, ''],
        'birth_date' => ['تاريخ الميلاد', ['birth date', 'birthday', 'dob', 'الميلاد'], false, '1995-03-20'],
        'phone' => ['الجوال', ['رقم الجوال', 'الهاتف', 'phone', 'mobile', 'جوال'], false, '0551234567'],
        'email' => ['البريد', ['البريد الإلكتروني', 'email', 'e-mail', 'الايميل'], false, ''],
        'employment_type' => ['نوع العقد', ['نوع التوظيف', 'employment type', 'contract type'], false, 'دوام كامل'],
        'status' => ['الحالة', ['status', 'حالة الموظف'], false, 'على رأس العمل'],
        'hire_date' => ['تاريخ المباشرة', ['تاريخ التعيين', 'المباشرة', 'hire date', 'joining date', 'start date'], false, '2024-01-01'],
        'end_date' => ['تاريخ انتهاء الخدمة', ['end date', 'termination date'], false, ''],
        'basic_salary' => ['الراتب الأساسي', ['الراتب', 'الأساسي', 'basic salary', 'salary', 'basic'], false, '5000'],
        'housing_allowance' => ['بدل السكن', ['السكن', 'housing', 'housing allowance'], false, '1250'],
        'transport_allowance' => ['بدل النقل', ['النقل', 'المواصلات', 'transport', 'transport allowance'], false, '500'],
        'other_allowance' => ['بدلات أخرى', ['بدل آخر', 'other allowance', 'other allowances'], false, '0'],
        'bank_name' => ['البنك', ['اسم البنك', 'bank', 'bank name'], false, 'الراجحي'],
        'iban' => ['الآيبان', ['iban', 'رقم الآيبان', 'الايبان'], false, ''],
        'gosi_number' => ['رقم التأمينات', ['gosi', 'gosi number', 'التأمينات'], false, ''],
        'passport_number' => ['رقم الجواز', ['passport', 'passport number', 'الجواز'], false, ''],
        'passport_expiry' => ['انتهاء الجواز', ['passport expiry'], false, ''],
        'work_permit_expiry' => ['انتهاء رخصة العمل', ['work permit expiry', 'رخصة العمل'], false, ''],
        'annual_leave_days' => ['أيام الإجازة السنوية', ['الإجازة السنوية', 'annual leave', 'leave days'], false, '21'],
        'notes' => ['ملاحظات', ['notes', 'note', 'ملاحظة'], false, ''],
    ];

    private const DATES = ['id_expiry', 'birth_date', 'hire_date', 'end_date', 'passport_expiry', 'work_permit_expiry'];

    private const MONEY = ['basic_salary', 'housing_allowance', 'transport_allowance', 'other_allowance'];

    public static function context(DataImport $import): array
    {
        $user = User::find($import->user_id);
        $branchIds = $user ? $user->branchIds()->all() : [];

        return [
            'employees' => Employee::where('establishment_id', $import->establishment_id)->get(['id', 'code', 'name', 'id_number', 'phone', 'branch_id']),
            'branches' => Branch::whereIn('id', $branchIds)->orderBy('id')->get(['id', 'code', 'name']),
            'departments' => Department::whereIn('branch_id', $branchIds)->get(['id', 'name', 'branch_id']),
        ];
    }

    /** يطابق النص مع قائمة [مفتاح => عنوان] بالعنوان أو المفتاح، مع بدائل إنجليزية شائعة */
    private static function pick(string $v, array $options, array $extra = []): ?string
    {
        $n = mb_strtolower(trim($v));
        foreach ($options as $k => $label) {
            if ($n === mb_strtolower((string) $k) || $n === mb_strtolower($label)) {
                return (string) $k;
            }
        }

        return $extra[$n] ?? null;
    }

    public function analyze(array $raw, array $ctx, DataImport $import): array
    {
        $msg = $warn = $data = [];
        $name = trim($raw['name'] ?? '');
        $code = trim($raw['code'] ?? '');
        $idNumber = ($raw['id_number'] ?? '') !== '' ? DataImporter::digitsOf($raw['id_number']) : '';
        $phone = '';
        if (($raw['phone'] ?? '') !== '') {
            $phone = preg_replace('/^(00966|966)/', '0', DataImporter::digitsOf($raw['phone']));
            $phone = preg_match('/^5\d{8}$/', $phone) ? '0'.$phone : $phone;
            if (! preg_match('/^0\d{8,9}$/', $phone)) {
                $warn[] = 'الجوال «'.$raw['phone'].'» غير صحيح — يُضاف بدون جوال.';
                $phone = '';
            }
        }
        $list = $ctx['employees'];
        $existing = ($code !== '' ? $list->first(fn ($e) => mb_strtolower($e->code) === mb_strtolower($code)) : null)
            ?? ($idNumber !== '' ? $list->firstWhere('id_number', $idNumber) : null)
            ?? ($phone !== '' ? $list->firstWhere('phone', $phone) : null);
        $base = ['label' => $name ?: ($existing->name ?? ''), 'key' => $code ?: ($idNumber ?: ($phone ?: null)), 'id' => $existing?->id];
        if ($existing && $import->mode !== 'upsert') {
            return $base + ['action' => 'skip', 'messages' => ['موجود مسبقًا ('.$existing->code.' · '.$existing->name.') — اختر «تحديث الموجود» لتعديله.'], 'warnings' => [], 'data' => []];
        }
        if ($existing && ! $ctx['branches']->contains('id', $existing->branch_id)) {
            return $base + ['action' => 'error', 'messages' => ['الموظف في فرع ليس لك صلاحية عليه.'], 'warnings' => [], 'data' => []];
        }

        if ($name !== '') {
            $data['name'] = mb_substr($name, 0, 150);
        } elseif (! $existing) {
            $msg[] = 'الاسم مطلوب.';
        }
        if ($code !== '' && ! $existing) {
            $data['code'] = mb_substr($code, 0, 20);
        }
        foreach (['name_en' => 150, 'job_title' => 100, 'bank_name' => 100, 'gosi_number' => 20, 'notes' => 1000] as $k => $max) {
            if (($raw[$k] ?? '') !== '') {
                $data[$k] = mb_substr(trim($raw[$k]), 0, $max);
            }
        }
        if ($phone !== '') {
            $data['phone'] = $phone;
        }
        if (($raw['email'] ?? '') !== '') {
            filter_var(trim($raw['email']), FILTER_VALIDATE_EMAIL) ? $data['email'] = mb_strtolower(trim($raw['email'])) : $warn[] = 'البريد «'.$raw['email'].'» غير صحيح — تم تجاهله.';
        }
        if (($raw['passport_number'] ?? '') !== '') {
            $data['passport_number'] = mb_substr(preg_replace('/[^A-Za-z0-9]/', '', $raw['passport_number']), 0, 20);
        }

        // الفرع: بالاسم أو الرمز، وإلا الفرع الأول (أو فرع الموظف الحالي)
        $branch = null;
        if (($raw['branch'] ?? '') !== '') {
            $b = mb_strtolower(trim($raw['branch']));
            $branch = $ctx['branches']->first(fn ($x) => mb_strtolower($x->name) === $b || mb_strtolower((string) $x->code) === $b);
            if (! $branch) {
                $msg[] = 'الفرع «'.$raw['branch'].'» غير موجود (الفروع: '.$ctx['branches']->pluck('name')->implode('، ').').';
            }
        }
        $branchId = $branch?->id ?? $existing?->branch_id ?? $ctx['branches']->first()?->id;
        if (! $branchId) {
            $msg[] = 'لا يوجد فرع متاح لك.';
        }
        if ($branch || ! $existing) {
            $data['branch_id'] = $branchId;
            if (! $branch && ! $existing && $branchId && $ctx['branches']->count() > 1) {
                $warn[] = 'بلا فرع — يُضاف إلى «'.$ctx['branches']->firstWhere('id', $branchId)->name.'».';
            }
        }
        if (($raw['department'] ?? '') !== '') {
            $dept = mb_substr(trim($raw['department']), 0, 100);
            $found = $ctx['departments']->first(fn ($d) => (int) $d->branch_id === (int) $branchId && mb_strtolower($d->name) === mb_strtolower($dept));
            if ($found) {
                $data['department_id'] = $found->id;
            } else {
                $data['_department'] = $dept;
                $warn[] = 'القسم «'.$dept.'» جديد — يُضاف للفرع.';
            }
        }

        $choice = function (string $field, array $options, array $extra, string $label) use ($raw, &$msg): ?string {
            if (($raw[$field] ?? '') === '') {
                return null;
            }
            $v = self::pick($raw[$field], $options, $extra);
            if ($v === null) {
                $msg[] = $label.' «'.$raw[$field].'» غير معروف (الخيارات: '.implode('، ', $options).').';
            }

            return $v;
        };
        if ($v = $choice('gender', Employee::GENDERS, ['m' => 'male', 'f' => 'female', 'ذكر' => 'male', 'انثى' => 'female'], 'الجنس')) {
            $data['gender'] = $v;
        }
        if ($v = $choice('nationality', Employee::NATIONALITIES, ['saudi' => 'SA', 'ksa' => 'SA', 'السعودية' => 'SA', 'سعودية' => 'SA', 'مصرية' => 'EG', 'egyptian' => 'EG', 'indian' => 'IN', 'pakistani' => 'PK', 'filipino' => 'PH', 'yemeni' => 'YE', 'sudanese' => 'SD'], 'الجنسية')) {
            $data['nationality'] = $v;
        }
        if ($v = $choice('id_type', Employee::ID_TYPES, ['هوية' => 'national_id', 'اقامة' => 'iqama', 'national id' => 'national_id'], 'نوع الهوية')) {
            $data['id_type'] = $v;
        }
        if ($v = $choice('employment_type', Employee::EMPLOYMENT_TYPES, ['full time' => 'full_time', 'part time' => 'part_time', 'دوام جزئى' => 'part_time', 'عقد' => 'contract'], 'نوع العقد')) {
            $data['employment_type'] = $v;
        }
        if ($v = $choice('status', Employee::STATUSES, ['active' => 'active', 'نشط' => 'active', 'terminated' => 'terminated', 'منتهي' => 'terminated', 'suspended' => 'suspended'], 'الحالة')) {
            $data['status'] = $v;
        }
        if (! $existing) {
            $data['nationality'] ??= 'SA';
            $data['gender'] ??= 'male';
            $data['employment_type'] ??= 'full_time';
            $data['status'] ??= 'active';
            // الهوية الوطنية للسعودي، والإقامة لغيره
            $data['id_type'] ??= $data['nationality'] === 'SA' ? 'national_id' : (in_array($data['nationality'], ['AE', 'KW', 'BH', 'QA', 'OM'], true) ? 'gcc' : 'iqama');
        }
        if ($idNumber !== '') {
            if (preg_match('/^\d{10}$/', $idNumber)) {
                $other = $list->first(fn ($e) => $e->id_number === $idNumber && $e->id !== $existing?->id);
                $other ? $msg[] = 'رقم الهوية مسجل للموظف '.$other->code.' · '.$other->name.'.' : $data['id_number'] = $idNumber;
            } else {
                $msg[] = 'رقم الهوية/الإقامة «'.$raw['id_number'].'» يجب أن يكون 10 أرقام.';
            }
        }
        if (($raw['iban'] ?? '') !== '') {
            $iban = strtoupper(preg_replace('/\s+/', '', $raw['iban']));
            preg_match('/^SA\d{22}$/', $iban) ? $data['iban'] = $iban : $warn[] = 'الآيبان «'.$raw['iban'].'» غير صحيح (SA ثم 22 رقمًا) — تم تجاهله.';
        }
        foreach (self::DATES as $k) {
            if (($raw[$k] ?? '') === '') {
                continue;
            }
            $d = DataImporter::date($raw[$k]);
            $d === 'invalid' ? $msg[] = self::FIELDS[$k][0].' «'.$raw[$k].'» ليس تاريخًا صحيحًا.' : $data[$k] = $d;
        }
        if (! $existing && empty($data['hire_date'])) {
            $data['hire_date'] = now(config('app.display_timezone'))->toDateString();
            $warn[] = 'بلا تاريخ مباشرة — يُسجَّل اليوم.';
        }
        if (($data['status'] ?? null) === 'terminated' && empty($data['end_date'])) {
            $msg[] = 'اكتب تاريخ انتهاء الخدمة للموظف المنتهية خدمته.';
        }
        foreach (self::MONEY as $k) {
            if (($raw[$k] ?? '') === '') {
                continue;
            }
            $n = DataImporter::number($raw[$k]);
            $n === null || $n < 0 ? $msg[] = self::FIELDS[$k][0].' «'.$raw[$k].'» ليس مبلغًا صحيحًا.' : $data[$k] = round($n, 2);
        }
        if (! $existing && ! isset($data['basic_salary'])) {
            $data['basic_salary'] = 0;
            $warn[] = 'بلا راتب أساسي — يُسجَّل صفرًا، عدّله من ملف الموظف.';
        }
        if (($raw['annual_leave_days'] ?? '') !== '') {
            $n = (int) DataImporter::number($raw['annual_leave_days']);
            $n >= 21 && $n <= 60 ? $data['annual_leave_days'] = $n : $warn[] = 'الإجازة السنوية «'.$raw['annual_leave_days'].'» خارج 21–60 يومًا — تُحسب 21.';
        }
        $unique = array_merge($code !== '' ? ['code:'.mb_strtolower($code)] : [], $idNumber !== '' ? ['id:'.$idNumber] : [], $phone !== '' ? ['phone:'.$phone] : []);

        return $base + ['action' => $msg ? 'error' : ($existing ? 'update' : 'create'), 'messages' => $msg, 'warnings' => $warn, 'data' => $data, 'unique' => $unique];
    }

    public function save(array $r, DataImport $import): int
    {
        $d = $r['data'];
        $estId = $import->establishment_id;
        unset($d['custom']);
        if (isset($d['_department'])) {
            $branchId = $d['branch_id'] ?? Employee::whereKey($r['id'])->value('branch_id');
            $dept = Department::where('branch_id', $branchId)->where('name', $d['_department'])->first()
                ?? Department::create(['branch_id' => $branchId, 'name' => $d['_department'], 'code' => 'D'.str_pad((string) (Department::where('branch_id', $branchId)->count() + 1), 2, '0', STR_PAD_LEFT)]);
            $d['department_id'] = $dept->id;
            unset($d['_department']);
        }
        if ($r['action'] === 'update') {
            $e = Employee::where('establishment_id', $estId)->findOrFail($r['id']);
            $e->update($d);

            return $e->id;
        }

        return Employee::create($d + [
            'establishment_id' => $estId,
            'code' => $d['code'] ?? Employee::nextCode($estId),
            'weekly_off' => [5],
        ])->id;
    }

    /** صف التصدير بنفس ترتيب FIELDS حتى يُعاد استيراده */
    public static function row(Employee $e): array
    {
        $date = fn ($v) => $v?->toDateString() ?? '';

        return [
            $e->code, $e->name, $e->name_en, $e->branch?->name, $e->department?->name, $e->job_title,
            Employee::GENDERS[$e->gender] ?? $e->gender, Employee::NATIONALITIES[$e->nationality] ?? $e->nationality, Employee::ID_TYPES[$e->id_type] ?? $e->id_type,
            $e->id_number, $date($e->id_expiry), $date($e->birth_date), $e->phone, $e->email,
            Employee::EMPLOYMENT_TYPES[$e->employment_type] ?? $e->employment_type, Employee::STATUSES[$e->status] ?? $e->status,
            $date($e->hire_date), $date($e->end_date),
            (float) $e->basic_salary, (float) $e->housing_allowance, (float) $e->transport_allowance, (float) $e->other_allowance,
            $e->bank_name, $e->iban, $e->gosi_number, $e->passport_number, $date($e->passport_expiry), $date($e->work_permit_expiry),
            $e->annual_leave_days, $e->notes,
        ];
    }
}
