<?php

namespace App\Support\Samples;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeAdvanceRecovery;
use App\Models\EosSettlement;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\Party;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\RentalContract;
use App\Models\RentalContractLine;
use App\Models\RentalItem;
use App\Models\RentalUnit;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * عيّنات الموارد البشرية والورشة في الذاكرة (لا يُحفظ منها شيء): سند السلفة، ومخالصة نهاية الخدمة، وقسائم الرواتب، وإيصال أمر الشغل، وعقد إيجار المعدات.
 * المنشأة وفرعها الأول حقيقيان، والموظف والعميل والمبالغ تجريبية.
 */
class HrSamples
{
    public static function view(string $doc, Establishment $est, User $user, string $format): View
    {
        $branch = Branch::where('establishment_id', $est->id)->orderBy('id')->first() ?? (new Branch)->forceFill(['name' => __('الفرع الرئيسي')]);

        return match ($doc) {
            'advance' => self::advance($est, $user, $branch),
            'eos' => self::eos($est, $user, $branch),
            'payslip' => self::payslip($est, $branch),
            'work_order' => self::workOrder($est, $user, $branch),
            'rental_contract' => self::rentalContract($est, $branch),
            default => abort(404),
        };
    }

    private static function id(): string
    {
        return Str::lower(Str::random(20));
    }

    private static function employee(Branch $branch, string $name, string $code, string $job, string $dept, string $idNumber, string $hire): Employee
    {
        $e = (new Employee)->forceFill(['public_id' => self::id(), 'name' => $name, 'code' => $code, 'job_title' => $job, 'id_number' => $idNumber,
            'nationality' => 'SA', 'hire_date' => $hire, 'iban' => 'SA0380000000608010167519', 'status' => 'active',
            'basic_salary' => 5000, 'housing_allowance' => 1250, 'transport_allowance' => 250, 'other_allowance' => 0]);

        return $e->setRelation('branch', $branch)->setRelation('department', (new Department)->forceFill(['name' => $dept]));
    }

    private static function main(Branch $branch): Employee
    {
        return self::employee($branch, __('أحمد عبدالله السالم'), 'E-0007', __('مشرف مبيعات'), __('المبيعات'), '1087654321', '2019-03-01');
    }

    private static function account(): FinancialAccount
    {
        return (new FinancialAccount)->forceFill(['name' => __('الصندوق الرئيسي')]);
    }

    private static function advance(Establishment $est, User $user, Branch $branch): View
    {
        $tz = config('app.display_timezone');
        $start = now($tz)->subMonth()->format('Y-m');
        $run = (new PayrollRun)->forceFill(['month' => $start, 'status' => 'paid']);
        $recovery = (new EmployeeAdvanceRecovery)->forceFill(['kind' => 'payroll', 'amount' => 500]);
        $recovery->setRelation('payrollItem', (new PayrollItem)->setRelation('run', $run));

        $a = (new EmployeeAdvance)->forceFill(['public_id' => self::id(), 'number' => 'ADV-2026-00012', 'status' => 'active',
            'issued_on' => now($tz)->subMonths(2)->format('Y-m-d'), 'amount' => 3000, 'installments' => 6, 'installment_amount' => 500,
            'start_month' => $start, 'reason' => __('ظرف عائلي طارئ'), 'created_at' => now()->subMonths(2)]);
        $a->setRelation('employee', self::main($branch))->setRelation('account', self::account())->setRelation('user', $user)
            ->setRelation('recoveries', collect([$recovery]));

        // جدول الأقساط كما يبنيه HrController::schedule
        $rows = [];
        $month = now($tz)->subMonth()->startOfMonth();
        for ($i = 1; $i <= 6; $i++) {
            $key = $month->format('Y-m');
            $rows[] = ['n' => $i, 'month' => $key, 'label' => PayrollRun::monthName($key), 'amount' => 500.0, 'paid' => $i === 1 ? 500.0 : 0.0];
            $month->addMonth();
        }

        return view('hr.advance-voucher', ['a' => $a, 'est' => $est, 'schedule' => $rows]);
    }

    private static function eos(Establishment $est, User $user, Branch $branch): View
    {
        $e = self::main($branch);
        $end = now(config('app.display_timezone'))->startOfDay();
        $days = (int) $e->hire_date->diffInDays($end);
        $years = $days / 365;
        $wage = 6500.0;
        $full = round(min($years, 5) * $wage / 2 + max(0, $years - 5) * $wage, 2);
        $leave = round(12.5 * $wage / 30, 2);
        $net = round($full + $leave - 1000, 2);

        $s = (new EosSettlement)->forceFill(['public_id' => self::id(), 'number' => 'EOS-2026-00003', 'status' => 'paid', 'reason' => 'contract_end',
            'end_date' => $end->format('Y-m-d'), 'service_days' => $days, 'wage' => $wage, 'full_award' => $full, 'ratio' => 1, 'award' => $full,
            'leave_days' => 12.5, 'leave_amount' => $leave, 'other_dues' => 0, 'advance_deduction' => 1000, 'other_deductions' => 0, 'net' => $net,
            'notes' => __('هذه مخالصة عيّنة لمعاينة القالب.'), 'created_at' => now()]);
        $s->setRelation('employee', $e)->setRelation('account', self::account())->setRelation('user', $user);

        return view('hr.eos-voucher', ['s' => $s, 'e' => $e, 'est' => $est]);
    }

    private static function payslip(Establishment $est, Branch $branch): View
    {
        $tz = config('app.display_timezone');
        $run = (new PayrollRun)->forceFill(['public_id' => self::id(), 'number' => 'PR-'.now($tz)->format('Y-m'), 'month' => now($tz)->format('Y-m'),
            'status' => 'paid', 'paid_at' => now()]);

        $make = function (Employee $e, array $v) use ($run) {
            $i = (new PayrollItem)->forceFill($v + ['public_id' => self::id(), 'basic' => 5000, 'housing' => 1250, 'transport' => 250, 'other_allowance' => 0,
                'overtime_amount' => 0, 'additions' => 0, 'additions_note' => null, 'absence_deduction' => 0, 'late_deduction' => 0, 'gosi_employee' => 0,
                'other_deductions' => 0, 'deductions_note' => null, 'advance_deduction' => 0, 'work_days' => 26, 'present_days' => 26, 'absent_days' => 0,
                'unpaid_leave_days' => 0, 'late_minutes' => 0, 'overtime_minutes' => 0]);
            $i->gross = round((float) $i->basic + (float) $i->housing + (float) $i->transport + (float) $i->other_allowance + (float) $i->overtime_amount + (float) $i->additions, 2);
            $i->net = round((float) $i->gross - $i->deductions(), 2);

            return $i->setRelation('employee', $e)->setRelation('run', $run);
        };

        $items = collect([
            $make(self::main($branch), ['gosi_employee' => 487.50, 'advance_deduction' => 500, 'late_minutes' => 35, 'late_deduction' => 18.23, 'present_days' => 25, 'absent_days' => 1, 'absence_deduction' => 250]),
            $make(self::employee($branch, __('سارة محمد القحطاني'), 'E-0012', __('محاسبة'), __('المالية'), '1098765432', '2022-06-15'),
                ['basic' => 4200, 'housing' => 1050, 'transport' => 300, 'gosi_employee' => 409.50, 'overtime_minutes' => 240, 'overtime_amount' => 210]),
        ]);

        return view('hr.payslips', ['run' => $run, 'items' => $items, 'est' => $est]);
    }

    private static function workOrder(Establishment $est, User $user, Branch $branch): View
    {
        // إيصال أمر الشغل يطبع تلقائيًا عند فتحه بلا ?tpl، والمعاينة لا تطبع
        if (! request()->has('tpl')) {
            request()->query->set('tpl', '');
        }
        $party = (new Party)->forceFill(['name' => __('شركة الأفق التجارية'), 'phone' => '0501234567']);
        $order = (new WorkOrder)->forceFill(['public_id' => self::id(), 'number' => 'WO-2026-00042', 'status' => 'new', 'kind' => 'device', 'queue_no' => 7,
            'item' => __('جوال سامسونج Galaxy S23'), 'identifier' => 'IMEI 356789104523671',
            'problem' => __('الشاشة لا تستجيب للّمس بعد سقوط الجهاز، والبطارية تفرغ بسرعة.'),
            'intake' => ['accessories' => [__('الشاحن'), __('الغطاء الخلفي')], 'condition' => __('خدش خفيف في الزاوية العلوية')],
            'tasks' => [
                ['type' => 'fault', 'text' => __('فحص الشاشة واللوحة الأم')],
                ['type' => 'repair', 'text' => __('استبدال الشاشة بقطعة أصلية')],
                ['type' => 'repair', 'text' => __('استبدال البطارية')],
                ['type' => 'addition', 'text' => __('تركيب لاصقة حماية زجاجية')],
            ],
            'notes' => __('هذا أمر شغل عيّنة لمعاينة القالب.'), 'estimate' => 850, 'promised_on' => now()->addDays(3)->format('Y-m-d'), 'created_at' => now()]);
        $order->setRelation('party', $party)->setRelation('branch', $branch)->setRelation('location', null)->setRelation('technician', $user)
            ->setRelation('user', $user)->setRelation('deposits', collect())->setRelation('photos', collect());
        $s = \App\Support\WorkOrderPrint::settings($est);

        return view('work-orders.print', ['order' => $order, 'est' => $est, 's' => $s, 'h' => \App\Support\WorkOrderPrint::head($order, $est, $s)]);
    }

    private static function rentalContract(Establishment $est, Branch $branch): View
    {
        if (! request()->has('tpl')) {
            request()->query->set('tpl', '');
        }
        $party = (new Party)->forceFill(['name' => __('مؤسسة البناء الحديث للمقاولات'), 'phone' => '0551234567', 'cr_number' => '1010123456']);
        $start = now()->startOfHour();
        $line = function (string $name, ?string $serial, int $qty, string $breakdown, float $amount, float $deposit) {
            $l = (new RentalContractLine)->forceFill(['quantity' => $qty, 'breakdown' => $breakdown, 'amount' => $amount, 'deposit' => $deposit]);

            return $l->setRelation('item', (new RentalItem)->forceFill(['name' => $name]))->setRelation('unit', $serial ? (new RentalUnit)->forceFill(['serial' => $serial]) : null);
        };
        $c = (new RentalContract)->forceFill(['public_id' => self::id(), 'number' => 'RC-2026-00018', 'status' => 'reserved', 'fulfilment' => 'delivery',
            'delivery_address' => __('حي النرجس، شارع الأمير محمد بن سلمان، الرياض'), 'starts_at' => $start, 'ends_at' => $start->copy()->addDays(10), 'created_at' => now(),
            'rent_total' => 3270, 'discount' => 170, 'delivery_fee' => 250, 'security_amount' => 4500, 'down_payment' => 1000,
            'notes' => __('هذا عقد عيّنة لمعاينة القالب.')]);
        $c->setRelation('party', $party)->setRelation('branch', $branch)->setRelation('invoice', null)->setRelation('lines', collect([
            $line(__('مولد كهربائي 20 كيلوواط'), 'GEN-0007', 1, 'week:1|day:3', 1650, 2500),
            $line(__('سقالة حديد 2م'), null, 40, 'week:1|day:3', 1200, 1600),
            $line(__('خلاطة خرسانة'), 'MIX-0002', 1, 'week:1|day:3', 420, 400),
        ]));

        return view('rentals.print', ['c' => $c, 'est' => $est, 'terms' => \App\Services\Rentals::settings($est)['terms']]);
    }
}
