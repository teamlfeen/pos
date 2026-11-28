<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\SalesTarget;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** تحديد هدف المبيعات الشهري لكل فرع من اللوحة */
class SalesTargetController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'targets' => ['required', 'array'],
            'targets.*' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);
        $user = $request->user();
        $allowed = Branch::where('establishment_id', $user->establishment_id)->whereIn('id', $user->branchIds())->pluck('id');

        foreach ($data['targets'] as $branchId => $amount) {
            abort_unless($allowed->contains((int) $branchId), 403);
            $key = ['branch_id' => (int) $branchId, 'month' => $data['month']];
            if ($amount === null || (float) $amount == 0) {
                SalesTarget::where($key)->delete();

                continue;
            }
            SalesTarget::updateOrCreate($key, ['establishment_id' => $user->establishment_id, 'amount' => $amount]);
        }

        return back()->with('status', __('تم حفظ هدف المبيعات لشهر :month.', ['month' => $data['month']]));
    }
}
