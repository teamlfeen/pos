<?php

namespace App\Platform;

use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** حدود الباقة: الفروع والمستخدمون النشطون والصناديق. المنشأة بلا اشتراك = بلا حد */
class PlanLimits
{
    public function usage(int $establishmentId): array
    {
        $branchIds = DB::table('branches')->where('establishment_id', $establishmentId)->whereNull('deleted_at')->pluck('id');

        return [
            'branches' => $branchIds->count(),
            'users' => DB::table('users')->where('establishment_id', $establishmentId)->where('is_active', true)->count(),
            'registers' => DB::table('cash_registers')->whereIn('branch_id', $branchIds)->whereNull('deleted_at')->count(),
        ];
    }

    /** يرفض الإضافة إذا وصلت المنشأة إلى حد باقتها */
    public function assertCanAdd(int $establishmentId, string $key, string $field = 'name'): void
    {
        $sub = Subscription::query()->where('establishment_id', $establishmentId)->first();
        // التسعير حسب الخدمة (TAS-3498): لا حد يوقف العمل، وما يزيد على المشمول يُضاف إلى الفاتورة القادمة (ExtraCharges)
        if ($sub?->services) {
            return;
        }
        $plan = $sub?->plan;
        $max = $plan?->limit($key);
        if ($max === null || $this->usage($establishmentId)[$key] < $max) {
            return;
        }

        throw ValidationException::withMessages([
            $field => 'وصلت إلى حد باقة «'.$plan->name.'»: '.$max.' '.Plan::LIMIT_LABELS[$key].' على الأكثر. رقِّ الباقة من صفحة الاشتراك لإضافة المزيد.',
        ]);
    }
}
