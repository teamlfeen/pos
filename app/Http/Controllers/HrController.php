<?php

namespace App\Http\Controllers;

use App\Models\AdvanceType;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeExitVisa;
use App\Models\EmployeeLeave;
use App\Models\FinancialAccount;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\AdvanceService;
use App\Services\DutyStatus;
use App\Services\EmployeeImport;
use App\Services\EndOfServiceService;
use App\Support\Spreadsheet;
use App\Services\HrService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** الموارد البشرية: الموظفين، الحضور والانصراف، الإجازات، مسيرات الرواتب */
class HrController extends Controller
{
    public function __construct(private readonly HrService $hr) {}

    private function tz(): string
    {
        return config('app.display_timezone');
    }

    /** الصلاحية الفرعية لكل مجموعة مسارات (مع صلاحية القسم hr) */
    private const ROUTE_PERMISSIONS = [
        'hr.employees.store' => 'hr-employees-manage', 'hr.employees.update' => 'hr-employees-manage', 'hr.settings' => 'hr-employees-manage', 'hr.exit-visas*' => 'hr-employees-manage',
        'hr.attendance*' => 'hr-attendance', 'hr.leaves*' => 'hr-leaves', 'hr.advance*' => 'hr-advances', 'hr.payroll*' => 'hr-payroll',
    ];

    private function guard(Request $request): User
    {
        $u = $request->user();
        abort_unless($u->can('hr'), 403);
        $route = (string) $request->route()?->getName();
        foreach (self::ROUTE_PERMISSIONS as $pattern => $permission) {
            if (\Illuminate\Support\Str::is($pattern, $route)) {
                abort_unless($u->can($permission), 403, __('هذا الجزء يحتاج صلاحية «:p».', ['p' => __(\App\Models\Role::CHILDREN['hr'][$permission])]));
            }
        }

        return $u;
    }

    private function own(Request $request, Employee $employee): void
    {
        $u = $this->guard($request);
        abort_unless($employee->establishment_id === $u->establishment_id && $u->branchIds()->contains($employee->branch_id), 404);
    }

    private function scope(User $u)
    {
        return Employee::where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds());
    }

    // ── الموظفين ──

    public function index(Request $request): View|Response
    {
        $u = $this->guard($request);
        $q = trim((string) $request->query('q'));
        $today = now($this->tz())->toDateString();
        $all = $this->scope($u)->with('exitVisas')->get();
        $active = $all->where('status', 'active');
        $duty = DutyStatus::for($all);
        $dutyCounts = collect($duty)->countBy('key');
        $alerts = $active->map(fn ($e) => [$e, $e->documentAlerts()])->filter(fn ($x) => $x[1])->values();
        $status = (string) $request->query('status', 'active');
        // فلتر الجنسية: الجنسيات الموجودة فعلًا بين الموظفين (بحسب فلتر الحالة الوظيفية) وعدد كل منها، والأكثر أولًا
        $nationalities = ($status === 'all' ? $all : $all->where('status', $status))->countBy('nationality')
            ->sortDesc()->map(fn ($n, $code) => ['label' => __(Employee::NATIONALITIES[$code] ?? $code), 'count' => $n]);
        $nationality = (string) $request->query('nationality');
        $dutyKey = (string) $request->query('duty');

        $employees = $this->scope($u)->with('branch', 'department')
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('name', 'like', "%{$q}%")->orWhere('code', $q)->orWhere('id_number', $q)->orWhere('phone', 'like', "%{$q}%")->orWhere('job_title', 'like', "%{$q}%")))
            ->when($request->integer('branch'), fn ($w, $v) => $w->where('branch_id', $v))
            ->when($request->integer('department'), fn ($w, $v) => $w->where('department_id', $v))
            ->when($status !== 'all', fn ($w) => $w->where('status', $status))
            ->when($nationality === 'saudi', fn ($w) => $w->where('nationality', 'SA'))
            ->when($nationality === 'foreign', fn ($w) => $w->where('nationality', '!=', 'SA'))
            ->when(isset(Employee::NATIONALITIES[$nationality]), fn ($w) => $w->where('nationality', $nationality))
            ->when(isset(DutyStatus::STATES[$dutyKey]), fn ($w) => $w->whereIn('id', array_keys(array_filter($duty, fn ($d) => $d['key'] === $dutyKey))))
            ->when($request->query('docs') === 'expiring', fn ($w) => $w->whereIn('id', $alerts->map(fn ($x) => $x[0]->id)))
            ->orderBy('code');
        // التصدير بنفس الفلتر وبأعمدة الاستيراد، فيُعدَّل الملف ويُعاد استيراده
        if ($format = Spreadsheet::format($request->query('export'))) {
            return Spreadsheet::download('employees-'.now($this->tz())->format('Y-m-d'), array_column(EmployeeImport::FIELDS, 0),
                $employees->get()->map(fn ($e) => EmployeeImport::row($e)), $format, __('الموظفين'));
        }
        $employees = $employees->paginate(25)->withQueryString();

        return view('hr.index', [
            'employees' => $employees,
            'stats' => [
                'active' => $active->count(),
                'saudi' => $active->where('nationality', 'SA')->count(),
                'on_leave' => $dutyCounts['leave'] ?? 0,
                'abroad' => $dutyCounts['abroad'] ?? 0,
                'alerts' => $alerts->count(),
                'payroll' => round($active->sum(fn ($e) => $e->gross()), 2),
                'present' => Attendance::whereIn('employee_id', $active->pluck('id'))->where('date', $today)->whereNotNull('check_in_at')->count(),
            ],
            'alerts' => $alerts->sortBy(fn ($x) => min(array_column($x[1], 2)))->take(8),
            'duty' => $duty,
            'dutyCounts' => $dutyCounts,
            'nationalities' => $nationalities,
            'hrSettings' => ['leave_balance' => Employee::leaveBalanceEnabled($u->establishment->settings)],
        ] + $this->formData($u));
    }

    private function formData(User $u): array
    {
        return [
            'branches' => Branch::whereIn('id', $u->branchIds())->orderBy('code')->get(['id', 'public_id', 'code', 'name']),
            'departments' => Department::whereIn('branch_id', $u->branchIds())->orderBy('name')->get(['id', 'name', 'branch_id']),
            'users' => User::where('establishment_id', $u->establishment_id)->whereNotIn('id', Employee::whereNotNull('user_id')->pluck('user_id'))->orderBy('name')->get(['id', 'public_id', 'name', 'email']),
            // إنشاء حساب دخول من ملف الموظف لمن يملك صلاحية المستخدمين
            'roles' => $u->can('users') ? \App\Models\Role::where('establishment_id', $u->establishment_id)->orderBy('name')->get(['id', 'public_id', 'name']) : collect(),
        ];
    }

    public function show(Request $request, Employee $employee): View
    {
        $this->own($request, $employee);
        if ($request->header('X-Peek')) { // نافذة التفاصيل المنبثقة من القائمة
            return view('hr._peek', ['e' => $employee->load('branch', 'department', 'user', 'exitVisas'), 'balance' => $employee->leaveBalance(), 'duty' => DutyStatus::forOne($employee),
                'advance' => (float) EmployeeAdvance::where('employee_id', $employee->id)->get()->sum(fn ($a) => $a->remaining())]);
        }
        $month = $this->month($request->query('month'));
        [$start, $end] = $this->hr->monthRange($month);
        $rows = $employee->attendances()->with('punches')->whereBetween('date', [$start->toDateString(), $end->toDateString()])->get()->keyBy(fn ($a) => $a->date->toDateString());
        $leaves = $employee->leaves()->latest('starts_on')->get();

        return view('hr.employee', [
            'e' => $employee->load('branch', 'department', 'user', 'exitVisas'),
            'duty' => DutyStatus::forOne($employee),
            'month' => $month,
            'days' => collect(CarbonPeriod::create($start, $end))->map(fn ($d) => [$d, $rows[$d->toDateString()] ?? null,
                $leaves->first(fn ($l) => $l->status === 'approved' && $l->starts_on->toDateString() <= $d->toDateString() && $l->ends_on->toDateString() >= $d->toDateString())]),
            'summary' => $this->hr->calculate($employee, $month),
            'trackingStart' => Attendance::where('establishment_id', $employee->establishment_id)->min('date'),
            'leaves' => $leaves,
            'balance' => $employee->leaveBalance(),
            'eos' => [$employee->endOfService(), $employee->endOfService(true)],
            'eosBalance' => app(EndOfServiceService::class)->balance($employee),
            'slips' => PayrollItem::with('run')->where('employee_id', $employee->id)->latest('id')->take(12)->get(),
            'advances' => EmployeeAdvance::with('recoveries.payrollItem.run')->where('employee_id', $employee->id)->latest('issued_on')->latest('id')->get(),
            'accounts' => $this->accounts($request->user()),
        ] + $this->formData($request->user()));
    }

    public function store(Request $request): RedirectResponse
    {
        $u = $this->guard($request);
        $account = $this->newAccount($request, $u);
        $data = $this->validated($request, $u);
        $employee = DB::transaction(function () use ($data, $u, $account) {
            $employee = Employee::create($data + ['establishment_id' => $u->establishment_id, 'code' => $data['code'] ?? Employee::nextCode($u->establishment_id)]);
            $employee->joinPrimaryDepartment();
            $this->createAccount($employee, $account);

            return $employee;
        });
        $invited = $this->inviteAccount($employee, $account, $u);

        return redirect()->route('hr.employees.show', $employee)->with('status', $invited
            ? __('تمت إضافة الموظف :name، وأُرسلت دعوة الدخول إلى :email.', ['name' => $employee->name, 'email' => $account['email']])
            : __('تمت إضافة الموظف :name.', ['name' => $employee->name]));
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $this->own($request, $employee);
        $account = $this->newAccount($request, $request->user());
        $data = $this->validated($request, $request->user(), $employee);
        DB::transaction(function () use ($employee, $data, $account) {
            $employee->update($data);
            $employee->joinPrimaryDepartment();
            $this->createAccount($employee, $account);
        });
        $this->inviteAccount($employee, $account, $request->user());

        return back()->with('status', $account ? __('تم تحديث بيانات الموظف، وأُرسلت دعوة الدخول إلى :email.', ['email' => $account['email']]) : __('تم تحديث بيانات الموظف.'));
    }

    /**
     * «إنشاء حساب دخول جديد» في نافذة الموظف (user_id=new): بريد وكلمة مرور ودور، والاسم والجوال والفرع من ملف الموظف.
     *
     * @return array{email: string, role_id: int}|null
     */
    private function newAccount(Request $request, User $u): ?array
    {
        if ($request->input('user_id') !== 'new') {
            return null;
        }
        abort_unless($u->can('users'), 403);
        $request->merge(['user_id' => null]);
        $data = $request->validate([
            'account_email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'account_role_id' => ['required', Rule::exists('roles', 'id')->where('establishment_id', $u->establishment_id)],
        ], [], ['account_email' => __('بريد الدخول'), 'account_role_id' => __('الدور')]);
        app(\App\Platform\PlanLimits::class)->assertCanAdd($u->establishment_id, 'users', 'account_email');

        return ['email' => mb_strtolower($data['account_email']), 'role_id' => (int) $data['account_role_id']];
    }

    private function inviteAccount(Employee $employee, ?array $account, User $by): bool
    {
        if (! $account || ! ($user = $employee->fresh()->user)) {
            return false;
        }
        \App\Services\UserInvitation::send($user, $by);

        return true;
    }

    private function createAccount(Employee $employee, ?array $account): void
    {
        if (! $account) {
            return;
        }
        $phone = preg_match('/^(\+?966|0)?5\d{8}$/', (string) $employee->phone) ? $employee->phone : null;
        // بلا كلمة مرور: تصله دعوة بالبريد بعد الحفظ (inviteAccount)
        $user = \App\Services\UserInvitation::create($account + ['name' => $employee->name, 'phone' => $phone, 'establishment_id' => $employee->establishment_id, 'role' => 'staff', 'is_active' => true]);
        $user->branches()->sync([$employee->branch_id]);
        $employee->update(['user_id' => $user->id]);
    }

    private function validated(Request $request, User $u, ?Employee $employee = null): array
    {
        $est = $u->establishment_id;
        if ($request->filled('iban')) {
            $request->merge(['iban' => strtoupper(preg_replace('/\s+/', '', (string) $request->input('iban')))]);
        }
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:20', Rule::unique('employees')->where('establishment_id', $est)->ignore($employee?->id)],
            'name' => ['required', 'string', 'max:150'],
            'name_en' => ['nullable', 'string', 'max:150'],
            'gender' => ['required', Rule::in(array_keys(Employee::GENDERS))],
            'nationality' => ['required', Rule::in(array_keys(Employee::NATIONALITIES))],
            'birth_date' => ['nullable', 'date', 'before:-15 years'],
            'marital_status' => ['nullable', Rule::in(array_keys(Employee::MARITAL))],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\s-]{5,30}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'job_title' => ['nullable', 'string', 'max:100'],
            'branch_id' => ['required', 'integer', Rule::in($u->branchIds()->all())],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->whereIn('branch_id', $u->branchIds()->all())],
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('establishment_id', $est), Rule::unique('employees', 'user_id')->ignore($employee?->id)],
            'employment_type' => ['required', Rule::in(array_keys(Employee::EMPLOYMENT_TYPES))],
            'employer_type' => ['nullable', Rule::in(array_keys(Employee::EMPLOYER_TYPES))],
            'employer_name' => ['nullable', 'string', 'max:150', Rule::requiredIf(in_array($request->input('employer_type'), ['other_cr', 'hired', 'other'], true))],
            'employer_cr' => ['nullable', 'string', 'max:20'],
            'status' => ['required', Rule::in(array_keys(Employee::STATUSES))],
            'hire_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:hire_date', 'required_if:status,terminated'],
            'end_reason' => ['nullable', 'string', 'max:255'],
            'id_type' => ['required', Rule::in(array_keys(Employee::ID_TYPES))],
            'id_number' => ['nullable', 'digits:10', Rule::unique('employees')->where('establishment_id', $est)->ignore($employee?->id)],
            'id_expiry' => ['nullable', 'date'],
            'profession_on_iqama' => ['nullable', 'string', 'max:100'],
            'passport_number' => ['nullable', 'string', 'max:20', 'alpha_num'],
            'passport_expiry' => ['nullable', 'date'],
            'work_permit_expiry' => ['nullable', 'date'],
            'insurance_provider' => ['nullable', 'string', 'max:100'],
            'insurance_class' => ['nullable', Rule::in(array_keys(Employee::INSURANCE_CLASSES))],
            'insurance_number' => ['nullable', 'string', 'max:40'],
            'insurance_expiry' => ['nullable', 'date'],
            'gosi_number' => ['nullable', 'string', 'max:20'],
            'gosi_registered' => ['boolean'],
            'basic_salary' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'housing_allowance' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'transport_allowance' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'other_allowance' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'iban' => ['nullable', 'regex:/^SA\d{22}$/'],
            'annual_leave_days' => [Employee::leaveBalanceEnabled($u->establishment->settings) ? 'required' : 'nullable', 'integer', 'min:21', 'max:60'],
            'shift_start' => ['required', 'date_format:H:i'],
            'shift_end' => ['required', 'date_format:H:i', 'different:shift_start'],
            'shift2_start' => ['nullable', 'date_format:H:i', 'required_with:shift2_end'],
            'shift2_end' => ['nullable', 'date_format:H:i', 'required_with:shift2_start', 'different:shift2_start'],
            'weekly_off' => ['nullable', 'array'],
            'weekly_off.*' => ['integer', 'between:1,7'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'employer_name.required' => __('اكتب اسم جهة العمل.'),
            'iban' => __('الآيبان يبدأ بـ SA ويليه 22 رقمًا.'),
            'id_number.digits' => __('رقم الهوية/الإقامة 10 أرقام.'),
            'birth_date.before' => __('عمر الموظف أقل من 15 سنة.'),
            'end_date.required_if' => __('اكتب تاريخ انتهاء الخدمة.'),
            'annual_leave_days.min' => __('الإجازة السنوية 21 يومًا على الأقل (نظام العمل).'),
            'shift2_start.required_with' => __('اكتب بداية الفترة الثانية.'),
            'shift2_end.required_with' => __('اكتب نهاية الفترة الثانية.'),
        ]);
        if (! empty($data['shift2_start'])) {
            $periods = (new Employee(['shift_start' => $data['shift_start'], 'shift_end' => $data['shift_end'], 'shift2_start' => $data['shift2_start'], 'shift2_end' => $data['shift2_end']]))->shiftPeriods(now());
            if ($periods[0][0]->diffInMinutes($periods[1][1]) > 24 * 60) {
                throw ValidationException::withMessages(['shift2_start' => __('الفترة الثانية تتداخل مع الأولى؛ تبدأ بعد نهايتها.')]);
            }
        }
        if (! empty($data['department_id'])) {
            $deptBranch = Department::whereKey($data['department_id'])->value('branch_id');
            abort_if($deptBranch && (int) $deptBranch !== (int) $data['branch_id'], 422, __('القسم من فرع آخر.'));
        }
        // خانتا جهة العمل تُحفظان فقط إذا كانت الجهة تستخدمهما
        $data['employer_type'] ??= 'establishment';
        [$nameLabel, $crLabel] = Employee::EMPLOYER_FIELDS[$data['employer_type']] ?? [null, null];
        $data['employer_name'] = $nameLabel ? ($data['employer_name'] ?? null) : null;
        $data['employer_cr'] = $crLabel ? ($data['employer_cr'] ?? null) : null;
        foreach (['housing_allowance', 'transport_allowance', 'other_allowance'] as $k) {
            $data[$k] = $data[$k] ?? 0;
        }

        if (! isset($data['annual_leave_days'])) {
            unset($data['annual_leave_days']); // رصيد الإجازات غير متابَع: يبقى الاستحقاق الحالي (21 افتراضيًا)
        }
        if (empty($data['code'])) {
            unset($data['code']); // الإضافة: رقم تلقائي، والتعديل: يبقى الرقم الحالي
        }

        return $data + ['gosi_registered' => $request->boolean('gosi_registered'), 'weekly_off' => array_values(array_map('intval', $data['weekly_off'] ?? []))];
    }

    // ── إعدادات الموظفين ──

    public function settings(Request $request): RedirectResponse
    {
        $u = $this->guard($request);
        $data = $request->validate(['leave_balance' => ['required', 'boolean']]);
        $est = $u->establishment;
        $settings = $est->settings ?? [];
        $settings['hr'] = ['leave_balance' => (bool) $data['leave_balance']] + ($settings['hr'] ?? []);
        $est->update(['settings' => $settings]);

        return back()->with('status', $data['leave_balance'] ? __('رصيد الإجازات مفعّل: تُخصم الإجازة السنوية من رصيد كل موظف.') : __('رصيد الإجازات موقوف: لا يُفرض حد على الإجازة السنوية ولا يُخصم منها.'));
    }

    // ── تأشيرة الخروج والعودة ──

    private function ownVisa(Request $request, EmployeeExitVisa $visa): Employee
    {
        $this->own($request, $visa->employee);

        return $visa->employee;
    }

    private function visaData(Request $request): array
    {
        return $request->validate([
            'type' => ['required', Rule::in(array_keys(EmployeeExitVisa::TYPES))],
            'number' => ['nullable', 'string', 'max:30'],
            'issued_on' => ['nullable', 'date'],
            'departs_on' => ['nullable', 'date', 'after_or_equal:issued_on'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:730'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'departs_on.after_or_equal' => __('تاريخ الخروج قبل تاريخ إصدار التأشيرة.'),
            'duration_days.max' => __('مدة التأشيرة لا تتجاوز 730 يومًا.'),
        ]);
    }

    public function storeExitVisa(Request $request, Employee $employee): RedirectResponse
    {
        $u = $this->guard($request);
        $this->own($request, $employee);
        $data = $this->visaData($request);
        if ($employee->exitVisas()->open()->exists()) {
            throw ValidationException::withMessages(['number' => __('لدى الموظف تأشيرة خروج وعودة قائمة؛ سجّل عودته منها أو ألغها أولًا.')]);
        }
        $employee->exitVisas()->create($data + ['establishment_id' => $employee->establishment_id, 'created_by' => $u->id]);

        return redirect(route('hr.employees.show', $employee).'#tab-info')->with('status', __('سُجّلت تأشيرة الخروج والعودة لـ:name.', ['name' => $employee->name]));
    }

    public function updateExitVisa(Request $request, EmployeeExitVisa $visa): RedirectResponse
    {
        $this->guard($request);
        $employee = $this->ownVisa($request, $visa);
        $visa->update($this->visaData($request));

        return redirect(route('hr.employees.show', $employee).'#tab-info')->with('status', __('حُفظت تأشيرة الخروج والعودة.'));
    }

    public function exitVisaAction(Request $request, EmployeeExitVisa $visa, string $action): RedirectResponse
    {
        $this->guard($request);
        $employee = $this->ownVisa($request, $visa);
        abort_unless($visa->returned_on === null && $visa->cancelled_at === null, 422, __('التأشيرة منتهية مسبقًا.'));
        if ($action === 'cancel') {
            abort_if($visa->departs_on && $visa->departs_on->toDateString() <= now($this->tz())->toDateString(), 422, __('غادر الموظف بهذه التأشيرة؛ سجّل عودته بدل إلغائها.'));
            $visa->update(['cancelled_at' => now()]);

            return back()->with('status', __('أُلغيت تأشيرة الخروج والعودة.'));
        }
        $data = $request->validate(['returned_on' => ['required', 'date', 'before_or_equal:today']]);
        if (! $visa->departs_on || $data['returned_on'] < $visa->departs_on->toDateString()) {
            throw ValidationException::withMessages(['returned_on' => __('تاريخ العودة قبل تاريخ الخروج.')]);
        }
        $visa->update(['returned_on' => $data['returned_on']]);

        return back()->with('status', __('سُجّلت عودة :name.', ['name' => $employee->name]));
    }

    // ── الحضور ──

    public function attendance(Request $request): View
    {
        $u = $this->guard($request);
        $date = $request->date('date', 'Y-m-d')?->toDateString() ?? now($this->tz())->toDateString();
        $branch = $request->integer('branch') ?: null;
        $employees = $this->scope($u)->where('status', 'active')->where('hire_date', '<=', $date)
            ->when($branch, fn ($w) => $w->where('branch_id', $branch))->with('branch', 'department')->orderBy('code')->get();
        $rows = Attendance::with('punches')->whereIn('employee_id', $employees->pluck('id'))->where('date', $date)->get()->keyBy('employee_id');
        $leaves = EmployeeLeave::whereIn('employee_id', $employees->pluck('id'))->where('status', 'approved')
            ->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->get()->keyBy('employee_id');
        $abroad = EmployeeExitVisa::whereIn('employee_id', $employees->pluck('id'))->abroadOn($date)->get()->keyBy('employee_id');
        $day = Carbon::parse($date, $this->tz());
        $working = $employees->reject(fn ($e) => $e->isOffDay($day) || isset($leaves[$e->id]) || isset($abroad[$e->id]));

        return view('hr.attendance', [
            'date' => $date, 'day' => $day, 'isToday' => $date === now($this->tz())->toDateString(),
            'employees' => $employees, 'rows' => $rows, 'leaves' => $leaves, 'abroad' => $abroad,
            'stats' => [
                'expected' => $working->count(),
                'present' => $working->filter(fn ($e) => isset($rows[$e->id]))->count(),
                'late' => $rows->where('late_minutes', '>', 0)->count(),
                'absent' => $working->reject(fn ($e) => isset($rows[$e->id]))->count(),
                'leave' => $leaves->count() + $abroad->keys()->diff($leaves->keys())->count(),
            ],
        ] + $this->formData($u));
    }

    public function punch(Request $request, Employee $employee): RedirectResponse
    {
        $this->own($request, $employee);
        $action = $request->validate(['action' => ['required', Rule::in(['in', 'out'])]])['action'];
        $this->hr->punch($employee, $action, $request->user());

        return back()->with('status', __($action === 'in' ? 'تم تسجيل حضور :name.' : 'تم تسجيل انصراف :name.', ['name' => $employee->name]));
    }

    public function saveDay(Request $request, Employee $employee): RedirectResponse
    {
        $this->own($request, $employee);
        $data = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            'periods' => ['nullable', 'array', 'max:'.HrService::MAX_PERIODS],
            'periods.*.in' => ['nullable', 'date_format:H:i'],
            'periods.*.out' => ['nullable', 'date_format:H:i'],
            'in' => ['nullable', 'date_format:H:i'], // الصيغة القديمة: فترة واحدة
            'out' => ['nullable', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $periods = $data['periods'] ?? [['in' => $data['in'] ?? null, 'out' => $data['out'] ?? null]];
        $this->hr->saveDay($employee, Carbon::parse($data['date'])->toDateString(), $periods, $data['note'] ?? null, $request->user());

        return back()->with('status', __('تم حفظ دوام :name.', ['name' => $employee->name]));
    }

    // ── الإجازات ──

    public function leaves(Request $request): View
    {
        $u = $this->guard($request);
        $ids = $this->scope($u)->pluck('id');

        return view('hr.leaves', [
            'leaves' => EmployeeLeave::with('employee.branch', 'decider')->whereIn('employee_id', $ids)
                ->when($request->query('status'), fn ($w, $v) => $w->where('status', $v))
                ->when($request->query('type'), fn ($w, $v) => $w->where('type', $v))
                ->orderByRaw("status = 'pending' desc")->latest('starts_on')->paginate(25)->withQueryString(),
            'pending' => EmployeeLeave::whereIn('employee_id', $ids)->where('status', 'pending')->count(),
            'employeesList' => $this->scope($u)->where('status', 'active')->orderBy('name')->get(['id', 'public_id', 'name', 'code']),
        ]);
    }

    public function storeLeave(Request $request): RedirectResponse
    {
        $u = $this->guard($request);
        $data = $request->validate([
            'employee_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(array_keys(EmployeeLeave::TYPES))],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:500'],
            'approve' => ['boolean'],
        ]);
        $employee = $this->scope($u)->findOrFail($data['employee_id']);
        $this->hr->requestLeave($employee, $data, $u);

        return back()->with('status', __('تم تسجيل إجازة :name.', ['name' => $employee->name]));
    }

    public function decideLeave(Request $request, EmployeeLeave $leave, string $decision): RedirectResponse
    {
        abort_unless(in_array($decision, ['approved', 'rejected', 'cancelled'], true), 404);
        $this->own($request, $leave->employee);
        $this->hr->decideLeave($leave, $decision, $request->user(), $request->input('note'));

        return back()->with('status', __('الإجازة: :status.', ['status' => __(EmployeeLeave::STATUSES[$decision])]));
    }

    // ── الرواتب ──

    public function payroll(Request $request): View
    {
        $u = $this->guard($request);

        return view('hr.payroll', [
            'runs' => PayrollRun::with('branch')->withCount('items')->where('establishment_id', $u->establishment_id)
                ->where(fn ($w) => $w->whereNull('branch_id')->orWhereIn('branch_id', $u->branchIds()))->latest('month')->latest('id')->paginate(20),
            'branches' => Branch::whereIn('id', $u->branchIds())->orderBy('code')->get(['id', 'public_id', 'code', 'name']),
            'defaultMonth' => now($this->tz())->format('Y-m'),
        ]);
    }

    public function generatePayroll(Request $request): RedirectResponse
    {
        $u = $this->guard($request);
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'branch_id' => ['nullable', 'integer', Rule::in($u->branchIds()->all())],
        ]);
        abort_if(empty($data['branch_id']) && ! $u->isOwner() && $u->branchIds()->count() !== Branch::where('establishment_id', $u->establishment_id)->count(), 403, __('اختر فرعك.'));
        $run = $this->hr->generatePayroll($u->establishment_id, $data['month'], $data['branch_id'] ?? null, $u);

        return redirect()->route('hr.payroll.show', $run)->with('status', __('تم إنشاء مسير :month.', ['month' => $run->monthLabel()]));
    }

    private function ownRun(Request $request, PayrollRun $run): User
    {
        $u = $this->guard($request);
        abort_unless($run->establishment_id === $u->establishment_id && (! $run->branch_id || $u->branchIds()->contains($run->branch_id)), 404);

        return $u;
    }

    public function showPayroll(Request $request, PayrollRun $run): View
    {
        $u = $this->ownRun($request, $run);

        return view('hr.payroll-run', [
            'run' => $run->load('branch', 'account'),
            'items' => $run->items()->with('employee.branch', 'employee.department')->get()->sortBy('employee.code'),
            'accounts' => FinancialAccount::where('establishment_id', $u->establishment_id)->selectable()->where('is_active', true)->orderBy('type')->orderBy('name')->get(),
        ]);
    }

    public function adjustItem(Request $request, PayrollItem $item): RedirectResponse
    {
        $this->ownRun($request, $item->run);
        $data = $request->validate([
            'additions' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'additions_note' => ['nullable', 'string', 'max:255'],
            'other_deductions' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'deductions_note' => ['nullable', 'string', 'max:255'],
        ]);
        $this->hr->adjust($item, $data);

        return back()->with('status', __('تم تحديث راتب :name.', ['name' => $item->employee->name]));
    }

    public function payrollAction(Request $request, PayrollRun $run, string $action): RedirectResponse
    {
        $u = $this->ownRun($request, $run);
        if ($action === 'delete') {
            abort_unless($run->status === 'draft', 422, __('لا يمكن حذف مسير معتمد.'));
            $run->delete();

            return redirect()->route('hr.payroll')->with('status', __('تم حذف المسودة.'));
        }
        match ($action) {
            'recalculate' => $this->hr->recalculate($run),
            'approve' => $this->hr->approve($run, $u),
            'pay' => $this->hr->pay($run, (int) $request->validate(['financial_account_id' => ['required', 'integer']])['financial_account_id'], $u),
            default => abort(404),
        };

        return back()->with('status', ['recalculate' => __('تمت إعادة الحساب.'), 'approve' => __('تم اعتماد المسير.'), 'pay' => __('تم صرف الرواتب وتسجيلها في حركة الحساب.')][$action]);
    }

    // ── السلف ──

    private function accounts(User $u)
    {
        return FinancialAccount::where('establishment_id', $u->establishment_id)->selectable()->where('is_active', true)->orderBy('type')->orderBy('name')->get();
    }

    private function ownAdvance(Request $request, EmployeeAdvance $advance): User
    {
        $u = $this->guard($request);
        abort_unless($advance->establishment_id === $u->establishment_id && $u->branchIds()->contains($advance->branch_id), 404);

        return $u;
    }

    public function advances(Request $request): View
    {
        $u = $this->guard($request);
        $status = $request->query('status', 'active');
        $base = EmployeeAdvance::where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds());
        $open = (clone $base)->where('status', 'active')->with('recoveries.payrollItem.run')->get();
        $month = now($this->tz())->format('Y-m');

        return view('hr.advances', [
            'advances' => (clone $base)->with(['employee.branch', 'recoveries.payrollItem.run', 'account', 'type'])
                ->when(array_key_exists($status, EmployeeAdvance::STATUSES), fn ($q) => $q->where('status', $status))
                ->when($request->integer('employee'), fn ($q, $v) => $q->where('employee_id', $v))
                ->latest('issued_on')->latest('id')->paginate(25)->withQueryString(),
            'stats' => [
                'outstanding' => round($open->sum(fn ($a) => $a->remaining()), 2),
                'count' => $open->count(),
                'employees' => $open->pluck('employee_id')->unique()->count(),
                'this_month' => round((float) (clone $base)->where('status', '!=', 'cancelled')->where('issued_on', '>=', $month.'-01')->sum('amount'), 2),
                'due_month' => round($open->filter(fn ($a) => $a->start_month <= $month)->sum(fn ($a) => min((float) $a->installment_amount, $a->remaining())), 2),
            ],
            'status' => $status,
            'employees' => $this->scope($u)->where('status', '!=', 'terminated')->orderBy('name')->get(['id', 'public_id', 'code', 'name', 'status']),
            'accounts' => $this->accounts($u),
        ]);
    }

    public function storeAdvance(Request $request, AdvanceService $advances): RedirectResponse
    {
        $u = $this->guard($request);
        $data = $request->validate([
            'employee_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'installments' => ['required', 'integer', 'min:1', 'max:'.AdvanceService::MAX_INSTALLMENTS],
            'start_month' => ['required', 'date_format:Y-m'],
            'issued_on' => ['nullable', 'date', 'before_or_equal:'.now($this->tz())->toDateString()],
            'financial_account_id' => ['required', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
            // إجباري متى كانت للموظف أنواع سلف متاحة (القائمة تظهر في النافذة حينها)
            'advance_type_id' => [Rule::requiredIf(fn () => AdvanceType::availableTo($u)->isNotEmpty()), 'nullable', 'integer'],
        ], [], ['amount' => __('المبلغ'), 'installments' => __('عدد الأقساط'), 'start_month' => __('شهر أول قسط'), 'financial_account_id' => __('الحساب'), 'advance_type_id' => __('نوع السلفة')]);
        $employee = $this->scope($u)->findOrFail($data['employee_id']);
        $advance = $advances->issue($employee, $data, $u);

        return back()->with('status', __('صُرفت السلفة :number لـ:name بمبلغ :amount على :installments قسط.', ['number' => $advance->number, 'name' => $employee->name, 'amount' => number_format((float) $advance->amount, 2), 'installments' => $advance->installments]));
    }

    /** أنواع السلف: إضافة وتعديل (صلاحية السلف الاستثنائية) */
    public function saveAdvanceType(Request $request, ?AdvanceType $type = null): RedirectResponse
    {
        $u = $this->guard($request);
        abort_unless($u->can('advance-special'), 403);
        abort_if($type && $type->establishment_id !== $u->establishment_id, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('advance_types')->where('establishment_id', $u->establishment_id)->ignore($type?->id)],
            'mode' => ['required', Rule::in(array_keys(AdvanceType::MODES))],
            'max_installments' => ['nullable', 'integer', 'min:1', 'max:'.AdvanceService::MAX_INSTALLMENTS],
            'max_amount' => ['nullable', 'numeric', 'min:1', 'max:1000000'],
            'max_salary_percent' => ['nullable', 'numeric', 'min:1', 'max:1000'],
            'manager_only' => ['boolean'], 'is_active' => ['boolean'],
        ], [], ['name' => __('الاسم'), 'mode' => __('طريقة الاستقطاع'), 'max_installments' => __('أقصى عدد أقساط'), 'max_amount' => __('أقصى مبلغ'), 'max_salary_percent' => __('الحد من الراتب')]);
        $data += ['manager_only' => false, 'is_active' => false];
        $type ? $type->update($data) : AdvanceType::create($data + ['establishment_id' => $u->establishment_id, 'is_active' => true,
            'sort' => (int) AdvanceType::where('establishment_id', $u->establishment_id)->max('sort') + 1]);

        return back()->with('status', __('حُفظ نوع السلفة «:name».', ['name' => $data['name']]));
    }

    public function repayAdvance(Request $request, EmployeeAdvance $advance, AdvanceService $advances): RedirectResponse
    {
        $u = $this->ownAdvance($request, $advance);
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0.01'], 'financial_account_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:120']]);
        $advances->repay($advance, (float) $data['amount'], (int) $data['financial_account_id'], $u, $data['note'] ?? null);

        return back()->with('status', __('سُجّل سداد :amount من السلفة :number.', ['amount' => number_format((float) $data['amount'], 2), 'number' => $advance->number]));
    }

    public function cancelAdvance(Request $request, EmployeeAdvance $advance, AdvanceService $advances): RedirectResponse
    {
        $u = $this->ownAdvance($request, $advance);
        $advances->cancel($advance, $u);

        return back()->with('status', __('أُلغيت السلفة :number وأُعيد المبلغ إلى الحساب.', ['number' => $advance->number]));
    }

    public function advanceVoucher(Request $request, EmployeeAdvance $advance): View
    {
        $this->ownAdvance($request, $advance);
        $advance->load('employee.branch', 'employee.department', 'account', 'user', 'recoveries.payrollItem.run');

        return view('hr.advance-voucher', ['a' => $advance, 'est' => $request->user()->establishment, 'schedule' => $this->schedule($advance)]);
    }

    /** جدول الأقساط المتوقع (الشهر، القسط، المسدد فعلًا) */
    private function schedule(EmployeeAdvance $a): array
    {
        $rows = [];
        $left = (float) $a->amount;
        $month = Carbon::createFromFormat('Y-m-d', $a->start_month.'-01', $this->tz());
        for ($i = 1; $i <= $a->installments && $left > 0.004; $i++) {
            $part = $i === $a->installments ? round($left, 2) : min($left, (float) $a->installment_amount);
            $key = $month->format('Y-m');
            $paid = $a->recoveries->filter(fn ($r) => $r->kind === 'payroll' && $r->payrollItem?->run?->month === $key)->sum(fn ($r) => (float) $r->amount);
            $rows[] = ['n' => $i, 'month' => $key, 'label' => PayrollRun::monthName($key), 'amount' => round($part, 2), 'paid' => round($paid, 2)];
            $left = round($left - $part, 2);
            $month->addMonth();
        }

        return $rows;
    }

    /** قسائم الرواتب للطباعة (A4، قسيمتين بالصفحة) */
    public function slips(Request $request, PayrollRun $run): View
    {
        $this->ownRun($request, $run);

        return view('hr.payslips', [
            'run' => $run,
            'items' => $run->items()->with('employee.branch', 'employee.department')->get()->sortBy('employee.code')
                ->when($request->integer('employee'), fn ($c, $v) => $c->where('employee_id', $v)),
            'est' => $request->user()->establishment,
        ]);
    }

    private function month(?string $m): string
    {
        return $m && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) ? $m : now($this->tz())->format('Y-m');
    }
}
