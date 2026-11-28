<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Employee;
use App\Services\HrService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** حضور الموظف من التطبيق: حالته اليوم وملخص الشهر، وتسجيل الحضور والانصراف */
class AttendanceController extends Controller
{
    public function __construct(private readonly HrService $hr) {}

    private function employee(Request $request): Employee
    {
        $employee = Employee::with('branch')->where('user_id', $request->user()->id)->first();
        abort_unless($employee, 404, __('حسابك غير مربوط بملف موظف. راجع الموارد البشرية.'));

        return $employee;
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->payload($this->employee($request))]);
    }

    public function punch(Request $request, string $action): JsonResponse
    {
        abort_unless(in_array($action, ['check-in', 'check-out'], true), 404);
        $employee = $this->employee($request);
        $this->hr->punch($employee, $action === 'check-in' ? 'in' : 'out', $request->user(), 'app');

        return response()->json(['data' => $this->payload($employee->fresh('branch'))]);
    }

    private function payload(Employee $e): array
    {
        $tz = config('app.display_timezone');
        $today = now($tz)->toDateString();
        $row = Attendance::where(['employee_id' => $e->id, 'date' => $today])->first();
        $month = $this->hr->calculate($e, now($tz)->format('Y-m'));
        $leave = $e->leaves()->where('status', 'approved')->where('starts_on', '<=', $today)->where('ends_on', '>=', $today)->first();
        $time = fn ($t) => $t?->copy()->timezone($tz)->format('H:i');

        return [
            'employee' => ['id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'job_title' => $e->job_title, 'branch' => $e->branch->only(['id', 'code', 'name']),
                'shift_start' => substr($e->shift_start, 0, 5), 'shift_end' => substr($e->shift_end, 0, 5), 'is_active' => $e->isActive()],
            'today' => [
                'date' => $today, 'is_off_day' => $e->isOffDay(now($tz)), 'leave' => $leave?->typeLabel(),
                'check_in' => $time($row?->check_in_at), 'check_out' => $time($row?->check_out_at),
                'late_minutes' => (int) $row?->late_minutes, 'worked_minutes' => (int) $row?->worked_minutes, 'overtime_minutes' => (int) $row?->overtime_minutes,
                'can_check_in' => $e->isActive() && ! $row?->check_in_at, 'can_check_out' => (bool) ($row?->check_in_at && ! $row->check_out_at),
            ],
            'month' => [
                'work_days' => $month['work_days'], 'present_days' => $month['present_days'], 'absent_days' => $month['absent_days'],
                'late_minutes' => $month['late_minutes'], 'overtime_minutes' => $month['overtime_minutes'],
            ],
            'leave_balance' => $e->leaveBalance()['balance'],
        ];
    }
}
