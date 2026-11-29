<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeExitVisa;
use App\Models\EmployeeLeave;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * حالة دوام الموظف في يوم (منفصلة عن حالته الوظيفية): خارج المملكة، في إجازة، مداوم، انصرف، راحة، غائب، لم يبدأ دوامه.
 * تُحسب من تأشيرات الخروج والعودة والإجازات المعتمدة والحضور والإجازة الأسبوعية، ولا تُخزَّن.
 */
class DutyStatus
{
    /** [الاسم، لون الشارة] بترتيب الفلتر */
    public const STATES = [
        'present' => ['مداوم', 'badge-good'], 'left' => ['انصرف', 'badge-good'], 'not_yet' => ['لم يبدأ دوامه', ''],
        'absent' => ['غائب', 'badge-bad'], 'leave' => ['في إجازة', 'badge-warn'], 'abroad' => ['خارج المملكة', 'badge-warn'], 'off' => ['راحة أسبوعية', ''],
    ];

    /**
     * حالة كل موظف على رأس العمل: [employee_id => ['key' => …, 'label' => …, 'badge' => …, 'note' => ?string]]
     * ومن ليس على رأس العمل (أو لم يباشر بعد) لا حالة دوام له.
     *
     * @param  Collection<int, Employee>  $employees
     */
    public static function for(Collection $employees, ?Carbon $now = null): array
    {
        $tz = config('app.display_timezone');
        $now ??= now($tz);
        $date = $now->toDateString();
        $active = $employees->filter(fn ($e) => $e->status === 'active' && $e->hire_date->toDateString() <= $date);
        if ($active->isEmpty()) {
            return [];
        }
        $ids = $active->pluck('id');
        $visas = EmployeeExitVisa::whereIn('employee_id', $ids)->abroadOn($date)->get()->keyBy('employee_id');
        $leaves = EmployeeLeave::whereIn('employee_id', $ids)->where('status', 'approved')
            ->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->get()->keyBy('employee_id');
        $rows = Attendance::whereIn('employee_id', $ids)->where('date', $date)->get()->keyBy('employee_id');
        // منشأة لا تسجّل الحضور أصلًا: من يومه يوم عمل يُعدّ مداومًا (لا يُوصف بالغياب)
        $tracking = Attendance::whereIn('establishment_id', $active->pluck('establishment_id')->unique())->exists();

        $out = [];
        foreach ($active as $e) {
            [$key, $note] = match (true) {
                isset($visas[$e->id]) => ['abroad', __('العودة المتوقعة :date', ['date' => $visas[$e->id]->return_by->format('Y-m-d')])],
                isset($leaves[$e->id]) => ['leave', __('إجازة :type', ['type' => $leaves[$e->id]->typeLabel()])],
                isset($rows[$e->id]) && $rows[$e->id]->check_in_at => [$rows[$e->id]->check_out_at ? 'left' : 'present', null],
                $e->isOffDay($now) => ['off', null],
                ! $tracking => ['present', null],
                $now->lt(($e->shiftPeriods($now)[0][0] ?? $now)) => ['not_yet', null],
                default => ['absent', null],
            };
            $out[$e->id] = ['key' => $key, 'label' => __(self::STATES[$key][0]), 'badge' => self::STATES[$key][1], 'note' => $note];
        }

        return $out;
    }

    public static function forOne(Employee $employee): ?array
    {
        return self::for(collect([$employee]))[$employee->id] ?? null;
    }
}
